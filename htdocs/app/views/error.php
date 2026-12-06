<?php
defined('APP') || exit;
/** @var int $code @var string $title @var string $msg */
?>
<!doctype html>
<html lang="id"<?= theme_attr() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · Just Speak Tutor Hub</title>
<link rel="icon" href="<?= e(asset('brand/favicon.png')) ?>">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
</head>
<body class="auth-page">
<main class="auth-card">
  <p class="muted"><?= (int) $code ?></p>
  <h1><?= e($title) ?></h1>
  <p><?= e($msg) ?></p>
  <p><a class="btn btn-primary" href="<?= e(url('/')) ?>">Kembali ke beranda</a></p>
</main>
</body>
</html>
