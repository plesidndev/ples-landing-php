<?php

declare(strict_types=1);

/**
 * /configuration for self-service (builder) domains. Included by public/index.php with
 * $site, $environment and $path in scope; never reached on hand-built artist domains.
 *
 *   GET  /configuration            login, or the editor
 *   POST /configuration/login      form post, redirects back (PRG)
 *   POST /configuration/logout
 *   GET  /configuration/preview    the draft, rendered like the live page (for the iframe)
 *   GET  /configuration/api/draft  editor state
 *   POST /configuration/api/draft  autosave {site, revision}
 *   POST /configuration/api/upload multipart "file"
 *   POST /configuration/api/publish
 *   POST /configuration/api/rollback {id}
 *   POST /configuration/api/password {current, new}
 *
 * Every POST needs the session CSRF token (form field or X-CSRF-Token header).
 */

require __DIR__ . '/AdminAuth.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');

$auth = new AdminAuth($environment['data_dir'], str_starts_with($site['url'], 'https://'));
$auth->start();

$route = substr($path, strlen('/configuration')) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$client = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$store = site_store();
$schema = SiteSchema::load();

$json = static function (int $status, array|object $body): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    exit;
};

$page = static function (string $view, array $data = []) use ($site): never {
    // The admin's own pages run no inline script and load nothing from elsewhere.
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; "
        . "connect-src 'self'; frame-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('X-Frame-Options: DENY');
    header('Content-Type: text/html; charset=utf-8');
    render('admin/' . $view, $data + ['site' => $site]);
    exit;
};

$redirect = static function () use ($site): never {
    http_response_code(303);
    header('Location: ' . $site['url'] . '/configuration');
    exit;
};

$postToken = static fn (): string => (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf'] ?? '');

/** Editor state: always the sanitised draft, so the form shows exactly what is stored. */
$state = static function () use ($store, $schema): array {
    [$doc, $errors, $warnings] = $schema->sanitize($store->draft() ?? $schema->empty());

    return [
        'site' => $doc,
        'revision' => $store->draftRevision(),
        'errors' => (object) $errors,
        'warnings' => (object) $warnings,
        'published_at' => $store->publishedAt(),
        'unpublished' => $store->draftRevision() !== null && $store->draft() !== $store->published(),
        'history' => $store->history(),
    ];
};

// ---- Pages and form posts -------------------------------------------------------

if ($route === '/' && $method === 'GET') {
    if (!$auth->enabled()) {
        $page('disabled');
    }
    if (!$auth->user()) {
        $error = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        $page('login', ['csrf' => $auth->csrf(), 'error' => $error]);
    }

    $limits = array_filter([ImageUploader::MAX_BYTES, ini_bytes('upload_max_filesize'), ini_bytes('post_max_size')], static fn (int $b): bool => $b > 0);
    $page('editor', [
        'csrf' => $auth->csrf(),
        'client' => [
            'sections' => $schema->config()['sections'],
            'blocks' => $schema->config()['blocks'],
            'maxBlocks' => $schema->config()['max_blocks'],
            'themes' => array_map(static fn (array $t): array => ['label' => $t['label'], 'background' => $t['background']], $schema->config()['themes']),
            'brands' => array_map(static fn (array $b): array => ['name' => $b['name'], 'icon' => $b['icon']], $schema->brands()),
            'maxUpload' => min($limits),
            'siteUrl' => $site['url'],
            'csrf' => $auth->csrf(),
        ],
    ]);
}

if ($route === '/login' && $method === 'POST') {
    if (!$auth->verifyRequest($postToken(), $site['url'])) {
        $_SESSION['flash'] = 'Sesi kedaluwarsa, coba lagi.';
        $redirect();
    }
    $error = $auth->login((string) ($_POST['password'] ?? ''), $client);
    if ($error !== null) {
        $_SESSION['flash'] = $error;
    }
    $redirect();
}

if ($route === '/logout' && $method === 'POST') {
    if ($auth->verifyRequest($postToken(), $site['url'])) {
        $auth->logout();
    }
    $redirect();
}

if ($route === '/preview' && $method === 'GET') {
    if (!$auth->user()) {
        http_response_code(403);
        exit;
    }

    $previewSite = builder_site($store->draft(), $site);
    $previewSite['url'] = $site['url'];
    ob_start();
    render($previewSite['view'], ['site' => $previewSite]);
    $content = (string) ob_get_clean();

    // Same layout as the live page, minus analytics and indexing.
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'");
    render('layout', ['site' => $previewSite, 'content' => $content, 'robots' => 'noindex, nofollow',
        'environment' => ['ga_id' => '', 'google_site_verification' => ''] + $environment]);
    exit;
}

// ---- JSON API -------------------------------------------------------------------

if (!str_starts_with($route, '/api/')) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Not Found\n");
}

if (!$auth->user()) {
    $json(401, ['error' => 'Sesi berakhir. Muat ulang halaman lalu login lagi.']);
}
if ($method === 'POST' && !$auth->verifyRequest($postToken(), $site['url'])) {
    $json(403, ['error' => 'Sesi kedaluwarsa. Muat ulang halaman.']);
}

$body = static function () use ($json): array {
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > 1_200_000) {
        $json(413, ['error' => 'Data terlalu besar.']);
    }
    try {
        $data = json_decode((string) file_get_contents('php://input', false, null, 0, 1_200_000), true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        $json(400, ['error' => 'Data tidak valid.']);
    }

    return is_array($data) ? $data : [];
};

try {
    switch ($method . ' ' . $route) {
        case 'GET /api/draft':
            $json(200, $state());

        case 'POST /api/draft':
            $input = $body();
            [$doc, $errors, $warnings] = $schema->sanitize($input['site'] ?? null);
            $revision = is_string($input['revision'] ?? null) ? $input['revision'] : null;
            try {
                $newRevision = $store->saveDraft($doc, $revision);
            } catch (SiteStoreConflict) {
                $json(409, ['error' => 'Halaman ini diubah di tab atau perangkat lain. Muat ulang untuk melihat versi terbaru.']);
            }
            $json(200, ['revision' => $newRevision, 'errors' => (object) $errors, 'warnings' => (object) $warnings, 'unpublished' => $doc !== $store->published()]);

        case 'POST /api/upload':
            if (($_FILES ?? []) === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                // PHP discards the whole body when it exceeds post_max_size.
                $json(413, ['error' => 'File terlalu besar untuk server.']);
            }
            try {
                $json(200, image_uploader()->fromUpload($_FILES['file'] ?? null));
            } catch (UploadException $e) {
                $json(422, ['error' => $e->getMessage()]);
            }

        case 'POST /api/publish':
            if ($store->draftRevision() === null) {
                $json(422, ['error' => 'Belum ada perubahan untuk dipublish.']);
            }
            [, $errors] = $schema->sanitize($store->draft());
            if ($errors !== []) {
                $json(422, ['error' => 'Masih ada ' . count($errors) . ' isian yang perlu diperbaiki.', 'errors' => (object) $errors]);
            }
            $store->publish();
            prune_uploads($store);
            $json(200, $state());

        case 'POST /api/rollback':
            $store->rollback((string) ($body()['id'] ?? ''));
            $json(200, $state());

        case 'POST /api/password':
            $input = $body();
            $error = $auth->changePassword((string) ($input['current'] ?? ''), (string) ($input['new'] ?? ''), $client);
            $error === null ? $json(200, ['ok' => true, 'csrf' => $auth->csrf()]) : $json(422, ['error' => $error]);
    }
} catch (SiteStoreException $e) {
    $json(422, ['error' => $e->getMessage() === 'Unknown version.' ? 'Versi tidak ditemukan.' : 'Data gagal disimpan, coba lagi.']);
} catch (Throwable $e) {
    error_log('configuration: ' . $e::class . ': ' . $e->getMessage());
    $json(500, ['error' => 'Terjadi kesalahan di server, coba lagi.']);
}

$json(404, ['error' => 'Tidak ditemukan.']);
