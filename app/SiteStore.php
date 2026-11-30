<?php

declare(strict_types=1);

class SiteStoreException extends RuntimeException
{
}

/** Thrown when a draft changed since the editor loaded it (e.g. two tabs open). */
final class SiteStoreConflict extends SiteStoreException
{
}

/**
 * JSON storage for a self-service site: one draft, one published copy, and a short
 * history of past publishes for rollback.
 *
 * Safety properties, all enforced here so callers cannot get them wrong:
 * - The directory must be outside the web root; the constructor refuses otherwise.
 * - Writes are atomic (temp file + rename), so a reader never sees half a file.
 * - Mutations hold an exclusive lock, so concurrent saves cannot interleave.
 * - Reads are size- and depth-limited, and a corrupt published file falls back to
 *   the newest valid history entry instead of breaking the live page.
 * - No caller-supplied string ever becomes part of a path except history ids, which
 *   must match a strict pattern.
 *
 * Every publish (and rollback) is also recorded in history, so the newest history entry
 * is always a copy of what is live — that is what the corrupt-file fallback relies on.
 *
 * Each file is an envelope: ['format' => 1, 'revision' => ..., 'saved_at' => ..., 'site' => [...]].
 * The store does not judge what is inside 'site' — validating that against the block
 * schemas is the caller's job, before calling saveDraft().
 */
final class SiteStore
{
    private const FORMAT = 1;
    private const MAX_BYTES = 1_048_576;
    private const MAX_DEPTH = 32;
    private const HISTORY_KEEP = 20;
    // A zero-padded sequence number: sorts in publish order even if the server clock
    // jumps, and the time of each publish is in the envelope's saved_at anyway.
    private const HISTORY_ID = '/^\d{10}$/';

    private string $dir;

    /** @param list<string> $webRoots directories the data must never live under */
    public function __construct(string $dir, array $webRoots)
    {
        if ($dir === '' || !str_starts_with($dir, '/')) {
            throw new SiteStoreException('Data directory must be an absolute path.');
        }

        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new SiteStoreException('Cannot create data directory.');
        }

        $real = realpath($dir);
        if ($real === false || !is_writable($real)) {
            throw new SiteStoreException('Data directory is not writable.');
        }

        foreach ($webRoots as $root) {
            $rootReal = $root !== '' ? realpath($root) : false;
            if ($rootReal !== false && ($real === $rootReal || str_starts_with($real . '/', rtrim($rootReal, '/') . '/'))) {
                throw new SiteStoreException('Data directory must not be inside the web root.');
            }
        }

        $this->dir = $real;
        $this->ensureLayout();
    }

    /** The draft, or the published site when no draft exists yet. */
    public function draft(): ?array
    {
        return $this->read($this->path('draft'))['site'] ?? $this->published();
    }

    public function draftRevision(): ?string
    {
        return $this->read($this->path('draft'))['revision'] ?? null;
    }

    /** What visitors see. Never throws: a broken file degrades to the last good publish. */
    public function published(): ?array
    {
        $envelope = $this->read($this->path('published'));
        if ($envelope !== null) {
            return $envelope['site'];
        }

        foreach ($this->historyIds() as $id) {
            $envelope = $this->read($this->historyPath($id));
            if ($envelope !== null) {
                return $envelope['site'];
            }
        }

        return null;
    }

    public function publishedAt(): ?string
    {
        return $this->read($this->path('published'))['saved_at'] ?? null;
    }

    /**
     * Saves the draft and returns its new revision. Pass the revision the editor
     * loaded to refuse overwriting a newer save from another tab.
     */
    public function saveDraft(array $site, ?string $expectedRevision = null): string
    {
        return $this->locked(function () use ($site, $expectedRevision): string {
            if ($expectedRevision !== null) {
                $current = $this->read($this->path('draft'))['revision'] ?? null;
                if ($current !== null && !hash_equals($current, $expectedRevision)) {
                    throw new SiteStoreConflict('The draft was changed elsewhere. Reload before saving.');
                }
            }

            return $this->write($this->path('draft'), $site);
        });
    }

    /** Copies the draft live, keeping the previous live version in history. */
    public function publish(): void
    {
        $this->locked(function (): void {
            $draft = $this->read($this->path('draft'));
            if ($draft === null) {
                throw new SiteStoreException('There is no draft to publish.');
            }

            $this->write($this->path('published'), $draft['site']);
            $this->record($draft['site']);
        });
    }

    /**
     * Every stored site (draft, live, history), for finding which uploads are still used.
     *
     * @return list<array>
     */
    public function documents(): array
    {
        $docs = [];
        foreach ([$this->path('draft'), $this->path('published'), ...array_map($this->historyPath(...), $this->historyIds())] as $file) {
            $envelope = $this->read($file);
            if ($envelope !== null) {
                $docs[] = $envelope['site'];
            }
        }

        return $docs;
    }

    /** @return list<array{id: string, saved_at: string}> newest first */
    public function history(): array
    {
        $entries = [];
        foreach ($this->historyIds() as $id) {
            $envelope = $this->read($this->historyPath($id));
            if ($envelope !== null) {
                $entries[] = ['id' => $id, 'saved_at' => $envelope['saved_at']];
            }
        }

        return $entries;
    }

    /** Restores a past publish to both live and draft, recorded in history as a new publish. */
    public function rollback(string $id): void
    {
        if (!preg_match(self::HISTORY_ID, $id)) {
            throw new SiteStoreException('Unknown version.');
        }

        $this->locked(function () use ($id): void {
            $envelope = $this->read($this->historyPath($id));
            if ($envelope === null) {
                throw new SiteStoreException('Unknown version.');
            }

            $this->write($this->path('published'), $envelope['site']);
            $this->write($this->path('draft'), $envelope['site']);
            $this->record($envelope['site']);
        });
    }

    /** Called under the lock, so the next sequence number cannot be taken twice. */
    private function record(array $site): void
    {
        $id = sprintf('%010d', (int) ($this->historyIds()[0] ?? 0) + 1);

        $this->write($this->historyPath($id), $site);

        foreach (array_slice($this->historyIds(), self::HISTORY_KEEP) as $old) {
            @unlink($this->historyPath($old));
        }
    }

    /** @return list<string> newest first */
    private function historyIds(): array
    {
        $ids = [];
        foreach (scandir($this->dir . '/history') ?: [] as $name) {
            $id = substr($name, 0, -5);
            if (str_ends_with($name, '.json') && preg_match(self::HISTORY_ID, $id)) {
                $ids[] = $id;
            }
        }
        rsort($ids, SORT_STRING);

        return $ids;
    }

    private function path(string $name): string
    {
        return $this->dir . '/' . $name . '.json';
    }

    private function historyPath(string $id): string
    {
        return $this->dir . '/history/' . $id . '.json';
    }

    /** @return array{format: int, revision: string, saved_at: string, site: array}|null */
    private function read(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }

        $size = filesize($file);
        if ($size === false || $size > self::MAX_BYTES) {
            error_log('SiteStore: refusing oversized or unreadable ' . basename($file));
            return null;
        }

        try {
            $envelope = json_decode((string) file_get_contents($file), true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            error_log('SiteStore: corrupt ' . basename($file) . ': ' . $e->getMessage());
            return null;
        }

        if (!is_array($envelope) || ($envelope['format'] ?? null) !== self::FORMAT
            || !is_string($envelope['revision'] ?? null) || !is_string($envelope['saved_at'] ?? null)
            || !is_array($envelope['site'] ?? null)) {
            error_log('SiteStore: unexpected structure in ' . basename($file));
            return null;
        }

        return $envelope;
    }

    private function write(string $file, array $site, ?string $savedAt = null): string
    {
        $revision = bin2hex(random_bytes(8));
        $envelope = ['format' => self::FORMAT, 'revision' => $revision, 'saved_at' => $savedAt ?? gmdate('c'), 'site' => $site];

        try {
            $json = json_encode($envelope, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR, self::MAX_DEPTH);
        } catch (JsonException $e) {
            throw new SiteStoreException('Site data cannot be stored: ' . $e->getMessage(), 0, $e);
        }

        if (strlen($json) > self::MAX_BYTES) {
            throw new SiteStoreException('Site data is too large.');
        }

        // Same directory as the target so rename() stays atomic on one filesystem.
        $tmp = dirname($file) . '/.tmp-' . bin2hex(random_bytes(8));
        $handle = @fopen($tmp, 'xb');
        if ($handle === false) {
            throw new SiteStoreException('Cannot write site data.');
        }

        try {
            @chmod($tmp, 0600);
            $ok = fwrite($handle, $json) === strlen($json) && fflush($handle);
            if ($ok && function_exists('fsync')) {
                $ok = fsync($handle);
            }
        } finally {
            fclose($handle);
        }

        if (!$ok || !rename($tmp, $file)) {
            @unlink($tmp);
            throw new SiteStoreException('Cannot write site data.');
        }

        return $revision;
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function locked(callable $fn): mixed
    {
        $handle = fopen($this->dir . '/.lock', 'c');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new SiteStoreException('Cannot lock site data.');
        }

        try {
            return $fn();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function ensureLayout(): void
    {
        if (!is_dir($this->dir . '/history') && !@mkdir($this->dir . '/history', 0700) && !is_dir($this->dir . '/history')) {
            throw new SiteStoreException('Cannot create history directory.');
        }

        // Defence in depth: the constructor already refuses a web-root location, but if the
        // directory is ever copied somewhere public, Apache still will not serve it.
        $htaccess = $this->dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\n");
        }

        // Leftovers from a write interrupted between fopen and rename.
        foreach ([$this->dir, $this->dir . '/history'] as $dir) {
            foreach (glob($dir . '/.tmp-*') ?: [] as $tmp) {
                if (filemtime($tmp) < time() - 300) {
                    @unlink($tmp);
                }
            }
        }
    }
}
