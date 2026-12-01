<?php

declare(strict_types=1);

/**
 * Fills the local self-service store with a sample page, for working on the builder
 * before the admin exists. NYAM NYAM CHEESE images go through ImageUploader exactly
 * as an artist's upload would, into public/uploads/.
 *
 *   php tools/builder-demo.php [glass|solid|light]
 *   ./run.sh builder
 *
 * Local only: it writes to <repo>/storage unless PLES_DATA_DIR says otherwise.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('APP_PATH', dirname(__DIR__) . '/app');
require APP_PATH . '/helpers.php';
require APP_PATH . '/SiteStore.php';
require APP_PATH . '/builder/site.php';

$environment = [
    'data_dir' => getenv('PLES_DATA_DIR') ?: dirname(APP_PATH) . '/storage',
    'uploads_dir' => getenv('PLES_UPLOADS_DIR') ?: dirname(APP_PATH) . '/public/uploads',
];
$preset = $argv[1] ?? 'glass';

$upload = static fn (string $source): string => image_uploader()->store(public_path($source))['src'];
$hero = $upload('/images/nyamnyamcheese/hero.jpg');
$wordmark = $upload('/images/nyamnyamcheese/wordmark.png');
$background = $upload('/images/nyamnyamcheese/background.jpg');
$photos = array_map(static fn (string $file): string => $upload(substr($file, strlen(public_path('')))),
    glob(public_path('/images/nyamnyamcheese/photo-*.png')) ?: []);

$doc = [
    'profile' => ['name' => 'NYAM NYAM CHEESE', 'release' => 'Demo Release', 'description' => 'Halaman contoh self-service Ples+ Connect.', 'genre' => 'Rock'],
    'hero' => ['image' => $hero, 'image_alt' => 'Band berdiri di gudang', 'focus' => 'bottom', 'wordmark' => $preset === 'glass' ? $wordmark : ''],
    'theme' => ['preset' => $preset, 'background_color' => '', 'background_image' => $preset === 'glass' ? $background : ''],
    'blocks' => [
        ['type' => 'release', 'props' => ['title' => 'Demo Release', 'date' => '2026-12-01']],
        ['type' => 'video', 'props' => ['youtube' => 'https://www.youtube.com/watch?v=55aHwmwNxTU', 'title' => 'NYAM NYAM CHEESE — Demo']],
        ['type' => 'links', 'props' => ['heading' => 'Dengarkan sekarang', 'platforms' => [
            'spotify' => ['href' => 'https://open.spotify.com/track/demo', 'active' => true],
            'apple-music' => ['href' => 'https://music.apple.com/id/album/demo', 'active' => true],
        ]]],
        ['type' => 'card', 'props' => ['elements' => [
            ['type' => 'heading', 'props' => ['text' => 'Single baru', 'size' => 's']],
            ['type' => 'heading', 'props' => ['text' => 'SIALAN', 'size' => 'xl', 'font' => 'display']],
            ['type' => 'date', 'props' => ['date' => '2026-12-12', 'size' => 'l']],
            ['type' => 'image', 'props' => ['image' => $photos[0] ?? $hero, 'alt' => 'Cover single']],
            ['type' => 'dsp', 'props' => ['cta' => 'presave', 'platforms' => [
                'spotify' => ['href' => 'https://open.spotify.com/prerelease/demo', 'active' => true],
                'apple-music' => ['href' => 'https://music.apple.com/id/album/demo', 'active' => true],
            ]]],
            ['type' => 'button', 'props' => ['label' => 'Tonton teaser', 'url' => 'https://youtu.be/55aHwmwNxTU', 'style' => 'outline']],
        ]]],
        ['type' => 'text', 'props' => ['heading' => 'Tentang', 'body' => "Paragraf pertama.\nBaris kedua 🎸\n\nParagraf kedua."]],
        ['type' => 'gallery', 'props' => ['photos' => array_map(static fn (string $src): array => ['image' => $src, 'alt' => 'Foto band'], $photos)]],
    ],
];

[$site, $errors, $warnings] = SiteSchema::load()->sanitize($doc);
foreach ($errors + $warnings as $path => $message) {
    fwrite(STDERR, "$path: $message\n");
}
if ($errors !== []) {
    exit(1);
}

$store = site_store();
$store->saveDraft($site);
$store->publish();

// Each run uploads fresh copies. Same cleanup as publishing in the admin: anything the
// draft, live page or history still uses is kept, and so is anything from the last day.
prune_uploads($store);
echo "Published demo page ($preset). Run: ./run.sh builder\n";
