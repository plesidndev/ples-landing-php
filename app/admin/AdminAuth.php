<?php

declare(strict_types=1);

/**
 * Login for /configuration: one password per domain, held as a hash in the data
 * directory (outside the web root), never in the repository.
 *
 * - No password on file means the admin is disabled. The first password is set by
 *   the Ples team with tools/set-password.php, so nobody can claim a fresh domain
 *   by being first to open /configuration.
 * - Sessions live in <data_dir>/sessions with a strict, HttpOnly, SameSite=Strict
 *   cookie scoped to /configuration, and end when the password changes.
 * - Failed logins are limited per client and globally, so guessing is slow even
 *   from many addresses.
 * - Every state-changing request needs the session's CSRF token and a same-origin
 *   Origin header.
 */
final class AdminAuth
{
    public const MIN_PASSWORD = 10;
    private const COOKIE = 'ples_admin';
    private const IDLE_SECONDS = 12 * 3600;
    private const ABSOLUTE_SECONDS = 7 * 86400;
    private const CLIENT_FAILURES = 5;
    private const GLOBAL_FAILURES = 50;
    private const WINDOW_SECONDS = 900;

    private string $dir;

    public function __construct(string $dataDir, private bool $secure)
    {
        $this->dir = rtrim($dataDir, '/') . '/auth';
        foreach ([$this->dir, $this->dir . '/sessions'] as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
                throw new RuntimeException('Cannot create auth directory.');
            }
        }
    }

    public function enabled(): bool
    {
        return $this->passwordHash() !== null;
    }

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string) self::IDLE_SECONDS);
        // Some hosts disable session GC (probability 0); this directory is ours to clean.
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        session_save_path($this->dir . '/sessions');
        session_name(self::COOKIE);
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/configuration', 'secure' => $this->secure,
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        session_start();

        $now = time();
        if ($this->user() && (
            $now - ($_SESSION['seen_at'] ?? 0) > self::IDLE_SECONDS
            || $now - ($_SESSION['login_at'] ?? 0) > self::ABSOLUTE_SECONDS
            || !hash_equals($_SESSION['password'] ?? '', $this->passwordFingerprint())
        )) {
            $_SESSION = [];
            session_regenerate_id(true);
        }

        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        if ($this->user()) {
            $_SESSION['seen_at'] = $now;
        }
    }

    public function user(): bool
    {
        return ($_SESSION['auth'] ?? false) === true;
    }

    public function csrf(): string
    {
        return $_SESSION['csrf'] ?? '';
    }

    /**
     * True when the request carries this session's token and, if the browser sent one,
     * an Origin matching the site. SameSite=Strict already blocks cross-site cookies;
     * this is the second lock.
     */
    public function verifyRequest(string $token, string $siteUrl): bool
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin !== '' && strtolower(rtrim($origin, '/')) !== strtolower(rtrim($siteUrl, '/'))) {
            return false;
        }

        return $this->csrf() !== '' && hash_equals($this->csrf(), $token);
    }

    /** @return string|null an error to show, or null on success */
    public function login(string $password, string $client): ?string
    {
        $hash = $this->passwordHash();
        if ($hash === null) {
            return 'Admin belum diaktifkan.';
        }

        $wait = $this->lockedFor($client);
        if ($wait > 0) {
            return 'Terlalu banyak percobaan. Coba lagi dalam ' . (int) ceil($wait / 60) . ' menit.';
        }

        if (!password_verify($password, $hash)) {
            $this->recordFailure($client);

            return 'Password salah.';
        }

        $this->clearFailures($client);
        session_regenerate_id(true);
        $_SESSION = [
            'auth' => true, 'login_at' => time(), 'seen_at' => time(),
            'password' => $this->passwordFingerprint(), 'csrf' => bin2hex(random_bytes(32)),
        ];

        return null;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        setcookie(self::COOKIE, '', [
            'expires' => time() - 3600, 'path' => '/configuration', 'secure' => $this->secure,
            'httponly' => true, 'samesite' => 'Strict',
        ]);
    }

    /** @return string|null an error to show, or null on success */
    public function changePassword(string $current, string $new, string $client): ?string
    {
        $wait = $this->lockedFor($client);
        if ($wait > 0) {
            return 'Terlalu banyak percobaan. Coba lagi dalam ' . (int) ceil($wait / 60) . ' menit.';
        }

        $hash = $this->passwordHash();
        if ($hash === null || !password_verify($current, $hash)) {
            $this->recordFailure($client);

            return 'Password lama salah.';
        }

        $error = self::passwordProblem($new);
        if ($error !== null) {
            return $error;
        }

        $this->setPassword($new);
        // Ends every other session; this one continues under the new password.
        session_regenerate_id(true);
        $_SESSION['password'] = $this->passwordFingerprint();

        return null;
    }

    public static function passwordProblem(string $password): ?string
    {
        if (mb_strlen($password) < self::MIN_PASSWORD) {
            return 'Password minimal ' . self::MIN_PASSWORD . ' karakter.';
        }
        if (strlen($password) > 72) {
            // bcrypt ignores everything after 72 bytes.
            return 'Password maksimal 72 karakter.';
        }

        return null;
    }

    public function setPassword(string $password): void
    {
        $json = json_encode(['hash' => password_hash($password, PASSWORD_DEFAULT), 'updated_at' => gmdate('c')]);
        $tmp = $this->dir . '/.tmp-' . bin2hex(random_bytes(8));
        if (file_put_contents($tmp, $json) === false || !chmod($tmp, 0600) || !rename($tmp, $this->dir . '/password.json')) {
            @unlink($tmp);
            throw new RuntimeException('Cannot store password.');
        }
    }

    private function passwordHash(): ?string
    {
        $file = $this->dir . '/password.json';
        if (!is_file($file)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($file), true);

        return is_string($data['hash'] ?? null) && $data['hash'] !== '' ? $data['hash'] : null;
    }

    private function passwordFingerprint(): string
    {
        return hash('sha256', $this->passwordHash() ?? '');
    }

    /** Seconds until this client may try again, 0 when it may try now. */
    private function lockedFor(string $client): int
    {
        return $this->withAttempts(function (array &$attempts) use ($client): int {
            $now = time();
            $mine = array_filter($attempts[$this->clientKey($client)] ?? [], static fn (int $t): bool => $t > $now - self::WINDOW_SECONDS);
            $all = array_filter($attempts['*'] ?? [], static fn (int $t): bool => $t > $now - self::WINDOW_SECONDS);

            if (count($mine) >= self::CLIENT_FAILURES) {
                return min($mine) + self::WINDOW_SECONDS - $now;
            }
            if (count($all) >= self::GLOBAL_FAILURES) {
                return min($all) + self::WINDOW_SECONDS - $now;
            }

            return 0;
        });
    }

    private function recordFailure(string $client): void
    {
        $this->withAttempts(function (array &$attempts) use ($client): void {
            $now = time();
            foreach ([$this->clientKey($client), '*'] as $key) {
                $attempts[$key] = array_values(array_filter($attempts[$key] ?? [], static fn (int $t): bool => $t > $now - self::WINDOW_SECONDS));
                $attempts[$key][] = $now;
            }
            // Forget clients whose failures have all expired, so the file stays small.
            $attempts = array_filter($attempts, static fn (array $times): bool => $times !== [] && max($times) > $now - self::WINDOW_SECONDS);
        });
    }

    private function clearFailures(string $client): void
    {
        $this->withAttempts(function (array &$attempts) use ($client): void {
            unset($attempts[$this->clientKey($client)]);
        });
    }

    /** Client addresses are stored hashed: the file only needs to tell them apart. */
    private function clientKey(string $client): string
    {
        return substr(hash('sha256', $client . '|' . $this->dir), 0, 32);
    }

    /**
     * @template T
     * @param callable(array<string, list<int>>&): T $fn
     * @return T
     */
    private function withAttempts(callable $fn): mixed
    {
        $handle = fopen($this->dir . '/attempts.json', 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new RuntimeException('Cannot open login attempts.');
        }

        try {
            $attempts = json_decode((string) stream_get_contents($handle), true);
            $attempts = is_array($attempts) ? $attempts : [];
            $result = $fn($attempts);

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($attempts));
            fflush($handle);

            return $result;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
