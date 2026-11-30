<?php
$isArtist = $site['id'] !== 'default';
$isError ??= false;
// Indexability is its own switch: the hub can become indexable without also turning on
// the MusicGroup/MusicRecording schema, which $isArtist still gates.
$robots ??= $site['indexable']
    ? 'index, follow, max-image-preview:large, max-video-preview:-1, max-snippet:-1'
    : ($site['crawlable'] ? 'noindex, follow' : 'noindex, nofollow');
$title ??= $site['title'];

$schema = [];
if ($isArtist && !$isError) {
    $artistNode = [
        '@context' => 'https://schema.org', '@type' => 'MusicGroup',
        '@id' => $site['url'] . '#artist', 'name' => $site['name'], 'url' => $site['url'],
        'image' => absolute_url($site['og_image']),
    ];
    if ($site['genre'] !== '') {
        $artistNode['genre'] = $site['genre'];
    }
    if ($site['artist_same_as'] !== []) {
        $artistNode['sameAs'] = $site['artist_same_as'];
    }
    $schema[] = $artistNode;

    // A recording without a title is invalid structured data, so it waits for one.
    if ($site['release'] !== '') $schema[] = [
        '@context' => 'https://schema.org', '@type' => 'MusicRecording',
        '@id' => $site['url'] . '#recording', 'name' => $site['release'], 'url' => $site['url'],
        'image' => absolute_url($site['og_image']), 'inLanguage' => 'id',
        'byArtist' => ['@id' => $site['url'] . '#artist'],
        'sameAs' => $site['same_as'],
    ];

    foreach ($site['videos'] ?? (isset($site['feature_video']) ? [$site['feature_video'], $site['video']] : [$site['video']]) as $video) {
        if ($video['id'] === '') {
            continue;
        }
        $videoNode = [
            '@context' => 'https://schema.org', '@type' => 'VideoObject',
            'name' => $video['title'], 'description' => $video['description'] ?? $site['description'],
            'thumbnailUrl' => $video['thumbnail_url'] ?? ('https://i.ytimg.com/vi/' . $video['id'] . '/maxresdefault.jpg'),
            'embedUrl' => 'https://www.youtube-nocookie.com/embed/' . $video['id'],
            'contentUrl' => 'https://www.youtube.com/watch?v=' . $video['id'],
        ];
        // Google needs uploadDate for video rich results; omitted until a real date is known.
        if (($video['upload_date'] ?? '') !== '') {
            $videoNode['uploadDate'] = $video['upload_date'];
        }
        $schema[] = $videoNode;
    }
}
?>
<!doctype html>
<html lang="id" class="h-full antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <meta name="description" content="<?= e($site['description']) ?>">
    <meta name="theme-color" content="<?= e($site['theme_color']) ?>">
    <meta name="robots" content="<?= e($robots) ?>">
    <link rel="canonical" href="<?= e($site['url']) ?>">
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    <link rel="manifest" href="/manifest.webmanifest">
    <?php $hasPhotoCarousel = str_contains($content, 'data-photo-carousel'); ?>
    <?php if ($hasPhotoCarousel): ?>
        <link rel="stylesheet" href="<?= e(asset_url('/assets/vendor/swiper/swiper-bundle.min.css')) ?>">
    <?php endif; ?>
    <?php $css = inline_css(); ?>
    <?php if ($css !== ''): ?>
        <style><?= $css ?></style>
    <?php else: ?>
        <link rel="stylesheet" href="<?= e(asset_url('/assets/app.css')) ?>">
    <?php endif; ?>
    <?php if (!$isError && $site['lcp_image'] !== '' && $site['lcp_image_desktop'] !== ''): ?>
        <?= preload_image($site['lcp_image'], '100vw', '(max-width: 767px)') ?>
        <?= preload_image($site['lcp_image_desktop'], '50vw', '(min-width: 768px)') ?>
    <?php elseif (!$isError && $site['lcp_image'] !== ''): ?>
        <?= preload_image($site['lcp_image'], '(min-width: 768px) 50vw, 100vw') ?>
    <?php endif; ?>
    <?php if ($isArtist && $site['video']['id'] !== ''): ?>
        <link rel="preconnect" href="https://www.youtube-nocookie.com" crossorigin>
    <?php endif; ?>
    <?php if ($environment['ga_id'] !== ''): ?>
        <link rel="preconnect" href="https://www.googletagmanager.com" crossorigin>
    <?php endif; ?>
    <meta property="og:type" content="website">
    <meta property="og:locale" content="<?= e($site['locale']) ?>">
    <meta property="og:url" content="<?= e($site['url']) ?>">
    <meta property="og:site_name" content="Ples+ Connect">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($site['description']) ?>">
    <meta property="og:image" content="<?= e(absolute_url($site['og_image'])) ?>">
    <meta property="og:image:width" content="<?= e($site['og_size'][0]) ?>">
    <meta property="og:image:height" content="<?= e($site['og_size'][1]) ?>">
    <meta property="og:image:alt" content="<?= e($site['og_image_alt']) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($title) ?>">
    <meta name="twitter:description" content="<?= e($site['description']) ?>">
    <meta name="twitter:image" content="<?= e(absolute_url($site['og_image'])) ?>">
    <meta name="twitter:image:alt" content="<?= e($site['og_image_alt']) ?>">
    <?php if ($environment['google_site_verification'] !== ''): ?>
        <meta name="google-site-verification" content="<?= e($environment['google_site_verification']) ?>">
    <?php endif; ?>
    <?php if ($hasPhotoCarousel): ?>
        <script src="<?= e(asset_url('/assets/vendor/swiper/swiper-bundle.min.js')) ?>" defer></script>
    <?php endif; ?>
    <script src="<?= e(asset_url('/assets/app.js')) ?>" defer></script>
    <?php foreach ($schema as $node): ?>
        <script type="application/ld+json"><?= json_script($node) ?></script>
    <?php endforeach; ?>
    <?php if ($environment['ga_id'] !== ''): ?>
        <script async src="https://www.googletagmanager.com/gtag/js?id=<?= rawurlencode($environment['ga_id']) ?>"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config',<?= json_encode($environment['ga_id']) ?>);</script>
    <?php endif; ?>
</head>
<body class="flex min-h-full flex-col bg-black">
<?= $content ?>
</body>
</html>
