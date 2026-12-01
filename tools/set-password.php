<?php

declare(strict_types=1);

/**
 * Sets the /configuration password for this domain. Run on the server over SSH:
 *
 *   php tools/set-password.php             # type a password (hidden)
 *   php tools/set-password.php --generate  # print a random one to send the artist
 *
 * Changing the password signs out every open admin session. There is no way to set
 * the first password from the web, by design: see AdminAuth.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('APP_PATH', dirname(__DIR__) . '/app');
require APP_PATH . '/admin/AdminAuth.php';

$fileEnvironment = is_file(APP_PATH . '/environment.php') ? require APP_PATH . '/environment.php' : [];
$dataDir = getenv('PLES_DATA_DIR') ?: ($fileEnvironment['data_dir'] ?? '') ?: dirname(APP_PATH) . '/storage';

if (in_array('--generate', $argv, true)) {
    // 16 characters from an alphabet without look-alikes (0/O, 1/l/I), ~94 bits.
    $alphabet = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $password = '';
    for ($i = 0; $i < 16; $i++) {
        $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
} else {
    $ask = static function (string $prompt): string {
        fwrite(STDOUT, $prompt);
        $tty = stream_isatty(STDIN);
        if ($tty) {
            shell_exec('stty -echo');
        }
        $line = rtrim((string) fgets(STDIN), "\r\n");
        if ($tty) {
            shell_exec('stty echo');
            fwrite(STDOUT, "\n");
        }

        return $line;
    };

    $password = $ask('Password baru: ');
    if (($problem = AdminAuth::passwordProblem($password)) !== null) {
        fwrite(STDERR, $problem . "\n");
        exit(1);
    }
    if ($ask('Ulangi password: ') !== $password) {
        fwrite(STDERR, "Password tidak sama.\n");
        exit(1);
    }
}

(new AdminAuth($dataDir, false))->setPassword($password);

echo "Password disimpan di $dataDir/auth/password.json. Semua sesi admin lama sudah keluar.\n";
if (in_array('--generate', $argv, true)) {
    echo "Password: $password\n";
}
