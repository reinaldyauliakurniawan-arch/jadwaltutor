<?php
defined('APP') || exit;
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = attempt_login(input('username'), (string) ($_POST['password'] ?? ''));
    if ($error === null) {
        redirect('/');
    }
}
$flash = take_flash();
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · Just Speak Tutor Hub</title>
<link rel="icon" href="<?= e(asset('brand/favicon.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
</head>
<body class="auth-page">
<main class="auth-card">
  <div class="logo">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="<?= e(asset('brand/logo-just-speak-white.png')) ?>">
      <img src="<?= e(asset('brand/logo-just-speak.png')) ?>" alt="Just Speak" width="237" height="80">
    </picture>
  </div>
  <h1 class="h2">Masuk ke Tutor Hub</h1>
  <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></div><?php endif ?>
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif ?>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <label class="field"><span>Username</span><input name="username" required maxlength="50" autocomplete="username" autofocus value="<?= e(input('username')) ?>"></label>
    <label class="field"><span>Password</span><input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn btn-primary">Masuk</button>
  </form>
  <p class="small muted">Lupa password? Minta admin untuk meresetnya.</p>
</main>
</body>
</html>
