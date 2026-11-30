<?php

declare(strict_types=1);

/**
 * Fills the local self-service store with a sample page, for working on the builder
 * before the admin exists. Copies NYAM NYAM CHEESE images into public/uploads/demo-*.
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

$environment = ['data_dir' => getenv('PLES_DATA_DIR') ?: APP_PATH . '/../storage'];
$preset = $argv[1] ?? 'glass';

$uploads = public_path('/uploads');
is_dir($uploads) || mkdir($uploads, 0755, true);
$copies = [
    'demo-hero.jpg' => '/images/nyamnyamcheese/hero.jpg',
    'demo-wordmark.png' => '/images/nyamnyamcheese/wordmark.png',
    'demo-background.jpg' => '/images/nyamnyamcheese/background.jpg',
];
foreach (glob(public_path('/images/nyamnyamcheese/photo-*.png')) ?: [] as $i => $photo) {
    $copies['demo-photo-' . ($i + 1) . '.png'] = substr($photo, strlen(public_path('')));
}
foreach ($copies as $target => $source) {
    copy(public_path($source), $uploads . '/' . $target);
}

$doc = [
    'profile' => ['name' => 'NYAM NYAM CHEESE', 'release' => 'Demo Release', 'description' => 'Halaman contoh self-service Ples+ Connect.', 'genre' => 'Rock'],
    'hero' => ['image' => '/uploads/demo-hero.jpg', 'image_alt' => 'Band berdiri di gudang', 'focus' => 'bottom', 'wordmark' => $preset === 'glass' ? '/uploads/demo-wordmark.png' : ''],
    'theme' => ['preset' => $preset, 'background_color' => '', 'background_image' => $preset === 'glass' ? '/uploads/demo-background.jpg' : ''],
    'blocks' => [
        ['type' => 'release', 'props' => ['title' => 'Demo Release', 'date' => '2026-12-01']],
        ['type' => 'video', 'props' => ['youtube' => 'https://www.youtube.com/watch?v=55aHwmwNxTU', 'title' => 'NYAM NYAM CHEESE — Demo']],
        ['type' => 'links', 'props' => ['heading' => 'Dengarkan sekarang', 'platforms' => [
            'spotify' => ['href' => 'https://open.spotify.com/track/demo', 'active' => true],
            'apple-music' => ['href' => 'https://music.apple.com/id/album/demo', 'active' => true],
        ]]],
        ['type' => 'text', 'props' => ['heading' => 'Tentang', 'body' => "Paragraf pertama.\nBaris kedua 🎸\n\nParagraf kedua."]],
        ['type' => 'gallery', 'props' => ['photos' => array_map(
            static fn (string $name): array => ['image' => '/uploads/' . $name, 'alt' => 'Foto band'],
            array_values(array_filter(array_keys($copies), static fn (string $n): bool => str_starts_with($n, 'demo-photo-'))),
        )]],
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
echo "Published demo page ($preset). Run: ./run.sh builder\n";
