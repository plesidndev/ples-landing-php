<?php

declare(strict_types=1);

/** The message is safe to show the artist as is. */
final class UploadException extends RuntimeException
{
}

/**
 * Accepts an image from an artist and stores it as files the site can serve.
 *
 * The uploaded bytes are never served. Every image is decoded and re-encoded with GD,
 * which drops anything that is not pixels: EXIF (including GPS location from phone
 * photos), embedded scripts, and polyglot payloads. The server chooses the filename, so
 * neither the client's filename nor its claimed type is used for anything.
 *
 * Output follows the repo's image rules and the naming responsive_img() expects:
 *   img-<random>.jpg|png        full size, long edge capped at MAX_EDGE
 *   img-<random>.webp           full-size WebP (when GD supports it)
 *   img-<random>-<w>.jpg|png    and .webp, for each width in WIDTHS below the full size
 * Opaque images become JPEG; PNG is kept only when some pixel is actually transparent.
 */
final class ImageUploader
{
    public const MAX_BYTES = 15 * 1024 * 1024;
    private const MAX_PIXELS = 24_000_000;
    private const MAX_EDGE = 2400;
    private const WIDTHS = [480, 768, 1200, 1600];
    private const QUOTA_BYTES = 500 * 1024 * 1024;
    private const JPEG_QUALITY = 82;
    private const WEBP_QUALITY = 80;
    private const NAME = '/^img-[a-f0-9]{16}(-\d+)?\.(jpg|png|webp)$/';

    private string $dir;

    public function __construct(string $dir)
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create uploads directory.');
        }

        $real = realpath($dir);
        if ($real === false || !is_writable($real)) {
            throw new RuntimeException('Uploads directory is not writable.');
        }

        $this->dir = $real;
        $this->protect();

        // Leftovers from a write interrupted between encode and rename.
        foreach (glob($this->dir . '/.tmp-*') ?: [] as $tmp) {
            if (filemtime($tmp) < time() - 300) {
                @unlink($tmp);
            }
        }
    }

    /**
     * Stores one entry of $_FILES.
     *
     * @return array{src: string, width: int, height: int}
     */
    public function fromUpload(mixed $file): array
    {
        if (!is_array($file) || !is_int($file['error'] ?? null) || !is_string($file['tmp_name'] ?? null)) {
            throw new UploadException('Tidak ada file yang diupload.');
        }

        switch ($file['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                throw new UploadException('File terlalu besar. Maksimal ' . self::MAX_BYTES / 1024 / 1024 . ' MB.');
            case UPLOAD_ERR_NO_FILE:
                throw new UploadException('Tidak ada file yang diupload.');
            default:
                throw new UploadException('Upload gagal, coba lagi.');
        }

        // Guards against a forged $_FILES entry pointing at a file already on the server.
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new UploadException('Upload gagal, coba lagi.');
        }

        return $this->store($file['tmp_name']);
    }

    /**
     * Decodes, normalises and writes an image from a local path.
     *
     * @return array{src: string, width: int, height: int}
     */
    public function store(string $path): array
    {
        $size = @filesize($path);
        if ($size === false || $size === 0) {
            throw new UploadException('File kosong atau tidak terbaca.');
        }
        if ($size > self::MAX_BYTES) {
            throw new UploadException('File terlalu besar. Maksimal ' . self::MAX_BYTES / 1024 / 1024 . ' MB.');
        }
        if ($this->usedBytes() + $size * 2 > self::QUOTA_BYTES) {
            throw new UploadException('Ruang penyimpanan gambar penuh. Hapus gambar yang tidak dipakai lalu publish ulang.');
        }

        // Read from the header only: dimensions are checked before anything is decoded,
        // so a small file claiming enormous dimensions cannot exhaust memory.
        $info = @getimagesize($path);
        $type = $info[2] ?? null;
        if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new UploadException('Format tidak didukung. Gunakan JPG, PNG, atau WebP.');
        }

        [$width, $height] = [(int) $info[0], (int) $info[1]];
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw new UploadException('Resolusi gambar terlalu besar. Maksimal sekitar 24 megapiksel.');
        }
        $this->ensureMemory($width * $height);

        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
        };
        if (!$image instanceof GdImage) {
            // Includes animated WebP, which GD cannot decode.
            throw new UploadException('Gambar rusak atau tidak bisa dibaca.');
        }

        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        if ($type === IMAGETYPE_JPEG) {
            $image = $this->orient($image, $path);
        }

        $longEdge = max(imagesx($image), imagesy($image));
        if ($longEdge > self::MAX_EDGE) {
            $image = $this->resize($image, (int) round(imagesx($image) * self::MAX_EDGE / $longEdge));
        }

        $ext = $type !== IMAGETYPE_JPEG && $this->hasTransparency($image) ? 'png' : 'jpg';
        $stem = 'img-' . bin2hex(random_bytes(8));
        $finalWidth = imagesx($image);

        $written = [];
        try {
            $written[] = $this->write($image, $stem . '.' . $ext, $ext);
            if ($this->webp()) {
                $written[] = $this->write($image, $stem . '.webp', 'webp');
            }
            foreach (self::WIDTHS as $w) {
                if ($w >= $finalWidth) {
                    break;
                }
                $resized = $this->resize($image, $w);
                $written[] = $this->write($resized, $stem . '-' . $w . '.' . $ext, $ext);
                if ($this->webp()) {
                    $written[] = $this->write($resized, $stem . '-' . $w . '.webp', 'webp');
                }
            }
        } catch (Throwable $e) {
            foreach ($written as $file) {
                @unlink($file);
            }
            throw $e instanceof UploadException ? $e : new UploadException('Gambar gagal disimpan, coba lagi.');
        }

        return ['src' => '/uploads/' . $stem . '.' . $ext, 'width' => $finalWidth, 'height' => imagesy($image)];
    }

    /**
     * Deletes uploads no longer referenced by any stored document. Recent files are kept
     * so an image uploaded into an unsaved form is not removed before it is saved.
     *
     * @param list<string> $referenced src paths such as "/uploads/img-….jpg"
     * @return int number of images removed
     */
    public function prune(array $referenced, int $graceSeconds = 86400): int
    {
        $keep = [];
        foreach ($referenced as $src) {
            $keep[pathinfo($src, PATHINFO_FILENAME)] = true;
        }

        $removed = [];
        foreach (scandir($this->dir) ?: [] as $name) {
            if (!preg_match(self::NAME, $name)) {
                continue;
            }

            $stem = substr($name, 0, 20);
            $file = $this->dir . '/' . $name;
            if (!isset($keep[$stem]) && filemtime($file) < time() - $graceSeconds) {
                @unlink($file);
                $removed[$stem] = true;
            }
        }

        return count($removed);
    }

    private function write(GdImage $image, string $name, string $format): string
    {
        $target = $this->dir . '/' . $name;
        $tmp = $this->dir . '/.tmp-' . bin2hex(random_bytes(8));

        imagesavealpha($image, true);
        $ok = match ($format) {
            'jpg' => imagejpeg($image, $tmp, self::JPEG_QUALITY),
            'png' => imagepng($image, $tmp, 9),
            'webp' => imagewebp($image, $tmp, self::WEBP_QUALITY),
        };

        if (!$ok || !@chmod($tmp, 0644) || !rename($tmp, $target)) {
            @unlink($tmp);
            throw new UploadException('Gambar gagal disimpan, coba lagi.');
        }

        return $target;
    }

    private function resize(GdImage $source, int $width): GdImage
    {
        $height = max(1, (int) round(imagesy($source) * $width / imagesx($source)));
        $target = imagecreatetruecolor($width, $height);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        return $target;
    }

    /**
     * An alpha channel is not the same as transparency: photos often carry one that is
     * fully opaque. Checks the pixels themselves, on a thumbnail so it stays fast.
     */
    private function hasTransparency(GdImage $image): bool
    {
        $probe = imagesx($image) > 256 ? $this->resize($image, 256) : $image;
        for ($y = 0, $h = imagesy($probe); $y < $h; $y++) {
            for ($x = 0, $w = imagesx($probe); $x < $w; $x++) {
                if ((imagecolorat($probe, $x, $y) >> 24) & 0x7F) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Phones store rotation as an EXIF flag; re-encoding drops EXIF, so apply it first. */
    private function orient(GdImage $image, string $path): GdImage
    {
        $orientation = function_exists('exif_read_data') ? (int) (@exif_read_data($path)['Orientation'] ?? 1) : 1;

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };

        return $angle !== 0 ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }

    private function ensureMemory(int $pixels): void
    {
        // Decoded truecolor costs ~5 bytes a pixel; resized copies and headroom double it.
        $needed = $pixels * 10 + memory_get_usage();
        $limit = $this->bytes((string) ini_get('memory_limit'));
        if ($limit !== -1 && $limit < $needed) {
            @ini_set('memory_limit', (string) (int) ceil($needed / 1048576 + 32) . 'M');
            $limit = $this->bytes((string) ini_get('memory_limit'));
            if ($limit !== -1 && $limit < $needed) {
                throw new UploadException('Resolusi gambar terlalu besar untuk server. Coba gambar yang lebih kecil.');
            }
        }
    }

    private function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1073741824,
            'm' => $number * 1048576,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function webp(): bool
    {
        static $supported = null;

        return $supported ??= function_exists('imagewebp') && (gd_info()['WebP Support'] ?? false);
    }

    private function usedBytes(): int
    {
        $total = 0;
        foreach (scandir($this->dir) ?: [] as $name) {
            if (preg_match(self::NAME, $name)) {
                $total += (int) filesize($this->dir . '/' . $name);
            }
        }

        return $total;
    }

    /**
     * Defence in depth for a directory inside the web root. Uploaded files are always
     * re-encoded images with server-chosen names, but if anything else ever lands here,
     * Apache serves only those image names and runs nothing.
     */
    private function protect(): void
    {
        $htaccess = $this->dir . '/.htaccess';
        if (is_file($htaccess)) {
            return;
        }

        @file_put_contents($htaccess, <<<'HTACCESS'
            # Written by ImageUploader. Only generated image names are served; nothing runs.
            Options -Indexes -ExecCGI
            RemoveHandler .php .phtml .phar .php3 .php4 .php5 .php7 .php8 .pht .cgi .pl .py
            RemoveType .php .phtml .phar .php3 .php4 .php5 .php7 .php8 .pht
            Require all denied
            <FilesMatch "^img-[a-f0-9]{16}(-[0-9]+)?\.(jpg|png|webp)$">
                Require all granted
            </FilesMatch>

            HTACCESS);
    }
}
