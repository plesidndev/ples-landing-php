<?php render('admin/head', ['site' => $site, 'title' => 'Atur halaman']); ?>
    <script src="<?= e(asset_url('/assets/vendor/sortablejs/Sortable.min.js')) ?>" defer></script>
    <script src="<?= e(asset_url('/assets/admin.js')) ?>" defer></script>
</head>
<body class="editor" data-view="edit">
<script type="application/json" id="admin-config"><?= json_script($client) ?></script>

<header class="topbar">
    <img src="/images/global/ples-connect-logo.png" alt="Ples+ Connect" width="1200" height="626" class="topbar-logo">
    <p class="save-status" data-save-status aria-live="polite"></p>
    <div class="topbar-actions">
        <a class="btn btn-ghost" href="/" target="_blank" rel="noopener">Lihat halaman</a>
        <button type="button" class="btn btn-primary" data-publish>Publish</button>
        <details class="menu">
            <summary class="btn btn-ghost" aria-label="Menu lainnya">⋯</summary>
            <div class="menu-panel">
                <button type="button" data-open="history">Riwayat publish</button>
                <button type="button" data-open="password">Ganti password</button>
                <form method="post" action="/configuration/logout">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <button type="submit">Keluar</button>
                </form>
            </div>
        </details>
    </div>
</header>

<p class="banner" data-banner hidden role="alert"></p>

<nav class="view-tabs" aria-label="Tampilan">
    <button type="button" data-view-tab="edit" aria-pressed="true">Edit</button>
    <button type="button" data-view-tab="preview" aria-pressed="false">Preview</button>
</nav>

<div class="workspace">
    <section class="form-pane" aria-label="Pengaturan halaman">
        <div data-sections></div>
        <h2 class="pane-heading">Blok</h2>
        <p class="pane-help">Tarik ⠿ untuk mengubah urutan.</p>
        <ol class="blocks" data-blocks></ol>
        <div class="add-block">
            <label for="add-block">Tambah blok</label>
            <div class="add-block-row">
                <select id="add-block" data-add-type></select>
                <button type="button" class="btn" data-add-block>Tambah</button>
            </div>
        </div>
    </section>

    <section class="preview-pane" aria-label="Preview">
        <div class="preview-toolbar">
            <button type="button" data-device="mobile" aria-pressed="true">Mobile</button>
            <button type="button" data-device="desktop" aria-pressed="false">Desktop</button>
        </div>
        <div class="preview-stage" data-preview-stage>
            <iframe title="Preview halaman" src="/configuration/preview" data-preview></iframe>
        </div>
    </section>
</div>

<dialog data-dialog="history">
    <h2>Riwayat publish</h2>
    <p class="pane-help">Kembalikan halaman ke versi sebelumnya. Versi yang sedang live tetap tersimpan di riwayat.</p>
    <ol class="history" data-history></ol>
    <form method="dialog"><button class="btn">Tutup</button></form>
</dialog>

<dialog data-dialog="password">
    <h2>Ganti password</h2>
    <form data-password-form>
        <label for="pw-current">Password lama</label>
        <input id="pw-current" name="current" type="password" autocomplete="current-password" required>
        <label for="pw-new">Password baru</label>
        <input id="pw-new" name="new" type="password" autocomplete="new-password" minlength="10" maxlength="72" required>
        <label for="pw-confirm">Ulangi password baru</label>
        <input id="pw-confirm" name="confirm" type="password" autocomplete="new-password" required>
        <p class="field-error" data-password-error role="alert"></p>
        <div class="dialog-actions">
            <button type="button" class="btn" data-close>Batal</button>
            <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
    </form>
</dialog>
</body>
</html>
