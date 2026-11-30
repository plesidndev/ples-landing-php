<?php render('admin/head', ['site' => $site, 'title' => 'Masuk']); ?>
</head>
<body class="auth">
<main class="auth-card">
    <img src="/images/global/ples-connect-logo.png" alt="Ples+ Connect" width="1200" height="626" class="auth-logo">
    <h1>Atur halamanmu</h1>
    <form method="post" action="/configuration/login">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required autofocus>
        <?php if ($error): ?><p class="field-error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <button type="submit" class="btn btn-primary">Masuk</button>
    </form>
    <p class="auth-help">Lupa password? Hubungi tim Ples+.</p>
</main>
</body>
</html>
