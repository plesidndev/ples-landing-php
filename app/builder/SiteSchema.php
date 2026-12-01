<?php

declare(strict_types=1);

/**
 * Turns whatever the admin form sends into a site document that only contains known
 * keys and well-formed values, according to app/builder/config.php.
 *
 * sanitize() never throws on bad input. It returns:
 * - the cleaned document, safe to store and to render (invalid values are dropped or
 *   reset, never kept, so the draft preview cannot render a javascript: link);
 * - errors, keyed by field path ("blocks.2.props.youtube"), which block publishing;
 * - warnings, which do not (e.g. low text contrast).
 *
 * Rendering also runs the stored document through sanitize(), so a hand-edited file
 * or a document saved under an older schema still renders safely.
 */
final class SiteSchema
{
    // Uploaded files only, in the exact form ImageUploader names them (its full-size
    // JPEG or PNG; the WebP and width variants are found by responsive_img()).
    private const IMAGE_PATH = '#^/uploads/img-[a-f0-9]{16}\.(jpg|png)$#';
    private const BLOCK_ID = '/^[a-z0-9]{8}$/';
    private const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** @var array<string, string> */
    private array $errors = [];

    /** @param array{themes: array, sections: array, blocks: array, max_blocks: int} $config */
    public function __construct(private array $config, private array $dspBrands)
    {
    }

    public static function load(): self
    {
        return new self(require __DIR__ . '/config.php', require dirname(__DIR__) . '/dsp-brands.php');
    }

    public function config(): array
    {
        return $this->config;
    }

    public function brands(): array
    {
        return $this->dspBrands;
    }

    /** @return array{0: array, 1: array<string, string>, 2: array<string, string>} */
    public function sanitize(mixed $input): array
    {
        $this->errors = [];
        $input = is_array($input) ? $input : [];

        $site = [];
        foreach ($this->config['sections'] as $key => $section) {
            $site[$key] = $this->fields($section['fields'], $input[$key] ?? null, $key);
        }

        $rawBlocks = is_array($input['blocks'] ?? null) ? array_values($input['blocks']) : [];
        if (count($rawBlocks) > $this->config['max_blocks']) {
            $this->errors['blocks'] = 'Maksimal ' . $this->config['max_blocks'] . ' blok.';
            $rawBlocks = array_slice($rawBlocks, 0, $this->config['max_blocks']);
        }

        $site['blocks'] = [];
        $ids = [];
        foreach ($rawBlocks as $raw) {
            $type = is_array($raw) ? ($raw['type'] ?? null) : null;
            // Unknown types are dropped rather than errored: they can only come from a
            // tampered request or a block type that was since removed.
            if (!is_string($type) || !isset($this->config['blocks'][$type])) {
                continue;
            }

            $id = $raw['id'] ?? null;
            if (!is_string($id) || !preg_match(self::BLOCK_ID, $id) || isset($ids[$id])) {
                $id = bin2hex(random_bytes(4));
            }
            $ids[$id] = true;

            $path = 'blocks.' . count($site['blocks']);
            $site['blocks'][] = [
                'id' => $id,
                'type' => $type,
                'props' => $this->fields($this->config['blocks'][$type]['fields'], $raw['props'] ?? null, $path . '.props'),
            ];
        }

        return [$site, $this->errors, $this->warnings($site)];
    }

    /** A document with every section at its defaults and no blocks. */
    public function empty(): array
    {
        [$site] = $this->sanitize([]);
        $this->errors = [];

        return $site;
    }

    public function theme(array $site): array
    {
        return $this->config['themes'][$site['theme']['preset']];
    }

    /**
     * Every uploaded image a document refers to, for ImageUploader::prune().
     *
     * @return list<string>
     */
    public static function images(array $doc): array
    {
        $found = [];
        array_walk_recursive($doc, static function (mixed $value) use (&$found): void {
            if (is_string($value) && preg_match(self::IMAGE_PATH, $value)) {
                $found[$value] = true;
            }
        });

        return array_keys($found);
    }

    /** "2026-12-01" → "1 Desember 2026". */
    public static function dateLabel(string $iso): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $iso));

        return $d . ' ' . self::MONTHS[$m - 1] . ' ' . $y;
    }

    private function fields(array $defs, mixed $raw, string $path): array
    {
        $raw = is_array($raw) ? $raw : [];
        $out = [];
        foreach ($defs as $name => $def) {
            $out[$name] = $this->field($def, $raw[$name] ?? null, $path . '.' . $name);
        }

        return $out;
    }

    private function field(array $def, mixed $value, string $path): mixed
    {
        $required = (bool) ($def['required'] ?? false);

        switch ($def['type']) {
            case 'text':
            case 'textarea':
                $text = $this->text($value, $def['type'] === 'textarea');
                if ($value === null && isset($def['default'])) {
                    $text = $def['default'];
                }
                $max = $def['max'] ?? 200;
                if (mb_strlen($text) > $max) {
                    $this->errors[$path] = 'Maksimal ' . $max . ' karakter.';
                    $text = mb_substr($text, 0, $max);
                }

                return $this->requireFilled($text, $required, $path);

            case 'url':
                return $this->requireFilled($this->url($value, null, $path), $required, $path);

            case 'youtube':
                $raw = $this->text($value, false);
                $id = $this->youtubeId($raw);
                if ($raw !== '' && $id === '') {
                    $this->errors[$path] = 'Link YouTube tidak dikenali.';
                }

                return $this->requireFilled($id, $required, $path);

            case 'image':
                $src = is_string($value) ? $value : '';
                if ($src !== '' && !preg_match(self::IMAGE_PATH, $src)) {
                    $this->errors[$path] = 'Gambar tidak valid, upload ulang.';
                    $src = '';
                }

                return $this->requireFilled($src, $required, $path, 'Gambar wajib diupload.');

            case 'color':
                $color = is_string($value) ? strtolower(trim($value)) : '';
                if ($color !== '' && !preg_match('/^#[0-9a-f]{6}$/', $color)) {
                    $this->errors[$path] = 'Warna harus berformat #RRGGBB.';
                    $color = '';
                }

                return $this->requireFilled($color, $required, $path);

            case 'date':
                $date = is_string($value) ? trim($value) : '';
                $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if ($date !== '' && ($parsed === false || $parsed->format('Y-m-d') !== $date)) {
                    $this->errors[$path] = 'Tanggal tidak valid.';
                    $date = '';
                }

                return $this->requireFilled($date, $required, $path);

            case 'select':
                $options = $def['options'] === 'themes' ? $this->config['themes'] : $def['options'];
                $default = $def['default'] ?? array_key_first($options);
                if ($value === null || $value === '') {
                    return $default;
                }
                if (!is_string($value) || !array_key_exists($value, $options)) {
                    $this->errors[$path] = 'Pilihan tidak valid.';

                    return $default;
                }

                return $value;

            case 'platforms':
                return $this->platforms($value, $required, $path);

            case 'elements':
                return $this->elements($def, $value, $required, $path);

            case 'list':
                $items = is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
                $max = $def['max'] ?? 10;
                if (count($items) > $max) {
                    $this->errors[$path] = 'Maksimal ' . $max . ' item.';
                    $items = array_slice($items, 0, $max);
                }
                if ($required && $items === []) {
                    $this->errors[$path] = 'Tambahkan minimal satu item.';
                }

                $out = [];
                foreach ($items as $i => $item) {
                    $out[] = $this->fields($def['fields'], $item, $path . '.' . $i);
                }

                return $out;
        }

        throw new LogicException('Unknown field type: ' . $def['type']);
    }

    /** @return list<array{id: string, type: string, props: array}> */
    private function elements(array $def, mixed $value, bool $required, string $path): array
    {
        $items = is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
        $max = $def['max'] ?? 10;
        if (count($items) > $max) {
            $this->errors[$path] = 'Maksimal ' . $max . ' elemen.';
            $items = array_slice($items, 0, $max);
        }

        $out = [];
        $ids = [];
        foreach ($items as $item) {
            $type = $item['type'] ?? null;
            // Same rule as blocks: an unknown element type can only be tampering or removed.
            if (!is_string($type) || !isset($def['elements'][$type])) {
                continue;
            }

            $id = $item['id'] ?? null;
            if (!is_string($id) || !preg_match(self::BLOCK_ID, $id) || isset($ids[$id])) {
                $id = bin2hex(random_bytes(4));
            }
            $ids[$id] = true;

            $out[] = [
                'id' => $id,
                'type' => $type,
                'props' => $this->fields($def['elements'][$type]['fields'], $item['props'] ?? null, $path . '.' . count($out) . '.props'),
            ];
        }

        if ($required && $out === [] && !isset($this->errors[$path])) {
            $this->errors[$path] = 'Tambahkan minimal satu elemen.';
        }

        return $out;
    }

    /** @return array<string, array{href: string, active: bool}> keyed in $dspBrands order */
    private function platforms(mixed $value, bool $required, string $path): array
    {
        $value = is_array($value) ? $value : [];
        $out = [];
        $anyActive = false;

        foreach ($this->dspBrands as $id => $brand) {
            $raw = is_array($value[$id] ?? null) ? $value[$id] : [];
            $href = $this->url($raw['href'] ?? null, $brand['hosts'], $path . '.' . $id . '.href', $brand['name']);
            $active = filter_var($raw['active'] ?? false, FILTER_VALIDATE_BOOL) && $href !== '';
            $out[$id] = ['href' => $href, 'active' => $active];
            $anyActive = $anyActive || $active;
        }

        if ($required && !$anyActive) {
            $this->errors[$path] = 'Aktifkan minimal satu platform.';
        }

        return $out;
    }

    /** @param list<string>|null $hosts */
    private function url(mixed $value, ?array $hosts, string $path, string $platform = ''): string
    {
        $url = $this->text($value, false);
        if ($url === '') {
            return '';
        }

        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if (strlen($url) > 500 || !in_array($scheme, ['http', 'https'], true) || $host === ''
            || isset($parts['user']) || isset($parts['pass']) || preg_match('/\s/', $url)) {
            $this->errors[$path] = 'Link tidak valid. Salin link lengkap yang diawali https://';

            return '';
        }

        if ($hosts !== null && !in_array($host, $hosts, true)) {
            $this->errors[$path] = 'Ini bukan link ' . $platform . '.';

            return '';
        }

        return $url;
    }

    private function youtubeId(string $raw): string
    {
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $raw)) {
            return $raw;
        }

        $parts = parse_url($raw);
        $host = preg_replace('/^(www|m|music)\./', '', strtolower($parts['host'] ?? '')) ?? '';
        $path = $parts['path'] ?? '';

        if ($host === 'youtu.be') {
            $candidate = explode('/', trim($path, '/'))[0];
        } elseif ($host === 'youtube.com' || $host === 'youtube-nocookie.com') {
            parse_str($parts['query'] ?? '', $query);
            $candidate = is_string($query['v'] ?? null)
                ? $query['v']
                : (preg_match('#^/(embed|shorts|live|v)/([^/?]+)#', $path, $m) ? $m[2] : '');
        } else {
            return '';
        }

        return preg_match('/^[A-Za-z0-9_-]{11}$/', $candidate) ? $candidate : '';
    }

    /** Valid UTF-8, no control characters; newlines kept only for multi-line fields. */
    private function text(mixed $value, bool $multiline): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return '';
        }

        $text = (string) $value;
        if (!mb_check_encoding($text, 'UTF-8')) {
            return '';
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Control/format characters go, except newlines where allowed and the zero-width
        // joiner that composite emoji depend on.
        $text = preg_replace($multiline ? '/[^\P{C}\n\x{200D}]/u' : '/[^\P{C}\x{200D}]/u', '', $text) ?? '';
        if ($multiline) {
            $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        }

        return trim($text);
    }

    private function requireFilled(string $value, bool $required, string $path, string $message = 'Wajib diisi.'): string
    {
        if ($required && $value === '' && !isset($this->errors[$path])) {
            $this->errors[$path] = $message;
        }

        return $value;
    }

    /** @return array<string, string> */
    private function warnings(array $site): array
    {
        $theme = $this->config['themes'][$site['theme']['preset']];
        $background = $site['theme']['background_color'] !== '' ? $site['theme']['background_color'] : $theme['background'];

        // Only meaningful without a background image, where the colour is what text sits on.
        if ($site['theme']['background_image'] === '' && self::contrast($theme['vars']['text'], $background) < 4.5) {
            return ['theme.background_color' => 'Teks bisa sulit dibaca di warna ini. Coba warna yang lebih ' . ($theme['vars']['text'] === '#ffffff' ? 'gelap' : 'terang') . '.'];
        }

        return [];
    }

    private static function contrast(string $a, string $b): float
    {
        $luminance = static function (string $hex): float {
            $channels = array_map(static function (string $c): float {
                $c = hexdec($c) / 255;

                return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            }, str_split(substr($hex, 1), 2));

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };

        [$l1, $l2] = [$luminance($a), $luminance($b)];

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }
}
