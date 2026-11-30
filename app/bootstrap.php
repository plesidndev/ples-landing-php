<?php

declare(strict_types=1);

define('APP_PATH', __DIR__);
require APP_PATH . '/helpers.php';
require APP_PATH . '/SiteStore.php';
require APP_PATH . '/builder/site.php';

$artists = require APP_PATH . '/artists.php';
$host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '') ?? '');
// www.lili.plesconnect.app must resolve to the same artist as the apex so it can be
// redirected there, rather than falling through to the noindex default site.
$host = preg_replace('/^www\./', '', $host) ?? $host;
// Derived from artists.php so a new artist cannot be added without its hostname.
$hostMap = [];
foreach ($artists as $id => $artist) {
    if ($id === 'default' || $id === 'builder') {
        continue;
    }
    $artistHost = strtolower((string) parse_url($artist['default_url'], PHP_URL_HOST));
    if ($artistHost !== '') {
        $hostMap[$artistHost] = $id;
    }
}

$fileEnvironment = is_file(APP_PATH . '/environment.php')
    ? require APP_PATH . '/environment.php'
    : [];

$configuredArtist = getenv('ARTIST_ID') ?: ($fileEnvironment['artist_id'] ?? '') ?: ($hostMap[$host] ?? 'default');
$artistId = array_key_exists($configuredArtist, $artists) ? $configuredArtist : 'default';
$site = $artists[$artistId];
$site['url'] = rtrim(getenv('SITE_URL') ?: ($fileEnvironment['site_url'] ?? '') ?: $site['default_url'], '/');

// Other artists, used by the hub page to list them. Excludes the current site, so an
// artist page would never link to itself if this is ever reused there.
$site['siblings'] = [];
foreach ($artists as $siblingId => $sibling) {
    if ($siblingId === 'default' || $siblingId === 'builder' || $siblingId === $artistId) {
        continue;
    }

    $site['siblings'][] = [
        'name' => $sibling['name'],
        'release' => $sibling['release'],
        'url' => $sibling['default_url'],
    ];
}

$environment = [
    'ga_id' => getenv('GA_ID') ?: ($fileEnvironment['ga_id'] ?? ''),
    'google_site_verification' => getenv('GOOGLE_SITE_VERIFICATION') ?: ($fileEnvironment['google_site_verification'] ?? ''),
    // Self-service site data. Must be outside the web root; SiteStore refuses otherwise.
    'data_dir' => getenv('PLES_DATA_DIR') ?: ($fileEnvironment['data_dir'] ?? '') ?: dirname(APP_PATH) . '/storage',
    // Uploaded images. Must be inside the directory the web server actually serves, which
    // on Hostinger is public_html rather than the repo's public/.
    'uploads_dir' => getenv('PLES_UPLOADS_DIR') ?: ($fileEnvironment['uploads_dir'] ?? '')
        ?: (($_SERVER['DOCUMENT_ROOT'] ?? '') !== '' ? rtrim($_SERVER['DOCUMENT_ROOT'], '/') : dirname(APP_PATH) . '/public') . '/uploads',
];

// A self-service domain has no default_url in artists.php, so its canonical URL comes
// from environment.php (site_url), or failing that the host it is being served on.
if ($artistId === 'builder') {
    if ($site['url'] === '') {
        $site['url'] = 'https://' . $host;
    }
    $site = builder_site(site_store()->published(), $site);
    $site['last_modified'] = site_store()->publishedAt();
}
