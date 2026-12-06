<?php
defined('APP') || exit;
/** @var string $content @var array $user @var string $title */
$path = '/' . trim(substr(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen(BASE_PATH)), '/');
$menu = $user['role'] === 'admin'
    ? [
        ['/dashboard', 'Dashboard', 'dashboard'], ['/absen', 'Absen', 'clipboard-check'], ['/rekap', 'Rekap gaji', 'wallet'], ['/tarif', 'Tarif tutor', 'tag'], ['/availability', 'Availability', 'calendar-check'], ['/jadwal', 'Jadwal', 'calendar'],
        ['/ruangan', 'Booking ruangan', 'door'], ['/kelas', 'Kelas', 'book'], ['/tutor', 'Tutor', 'users'], ['/siswa', 'Siswa', 'cap'],
        ['/master', 'Master data', 'database'], ['/pengguna', 'Pengguna', 'user'], ['/audit', 'Audit log', 'history'],
    ]
    : [
        ['/absen', 'Absen', 'clipboard-check'], ['/jadwal', 'Jadwal saya', 'calendar'], ['/availability', 'Availability', 'calendar-check'], ['/ruangan', 'Booking ruangan', 'door'],
        ['/preferensi', 'Preferensi', 'sliders'], ['/audit', 'Riwayat perubahan', 'history'],
    ];
if (($user['pay_type'] ?? '') === 'guest') {
    $menu = array_values(array_filter($menu, fn ($m) => $m[0] !== '/availability')); // tutor tamu tidak mengisi availability
}
$unread = unread_count($user['id']);
$flash = take_flash();
$secret = take_secret();
?>
<!doctype html>
<html lang="id"<?= ($_COOKIE['nav'] ?? '') === 'c' ? ' class="nav-collapsed"' : '' ?><?= theme_attr() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · Just Speak Tutor Hub</title>
<link rel="icon" href="<?= e(asset('brand/favicon.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<script src="<?= e(asset('app.js')) ?>" defer></script>
</head>
<body data-base="<?= e(BASE_PATH) ?>" data-csrf="<?= e(csrf_token()) ?>">
<?= icon_sprite() ?>
<a class="sr-only" href="#main">Langsung ke konten</a>
<div class="shell">
  <nav class="sidebar" id="sidebar" aria-label="Menu utama">
    <a class="logo" href="<?= e(url('/')) ?>">
      <span class="logo-full"><?= brand_logo(95, 32) ?></span>
      <img class="logo-mark" src="<?= e(asset('brand/logomark.png')) ?>" alt="Just Speak" width="32" height="32">
    </a>
    <ul class="nav">
      <?php foreach ($menu as [$href, $label, $ic]): ?>
        <li><a href="<?= e(url($href)) ?>" title="<?= e($label) ?>"<?= str_starts_with($path, $href) ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span class="nav-label"><?= e($label) ?></span></a></li>
      <?php endforeach ?>
    </ul>
  </nav>
  <div class="nav-backdrop" hidden></div>
  <div class="main">
    <header class="topbar">
      <button type="button" class="btn btn-icon menu-toggle" aria-controls="sidebar" aria-expanded="false" aria-label="Menu"><?= icon('menu') ?></button>
      <a class="mobile-logo" href="<?= e(url('/')) ?>"><img src="<?= e(asset('brand/logomark.png')) ?>" alt="Just Speak" width="32" height="32"></a>
      <h1><?= e($title) ?></h1>
      <button type="button" class="btn btn-icon theme-toggle" data-theme-toggle>
        <span class="when-light"><?= icon('moon') ?><span class="tip">Ganti ke mode gelap</span></span>
        <span class="when-dark"><?= icon('sun') ?><span class="tip">Ganti ke mode terang</span></span>
      </button>
      <a class="btn btn-icon bell" href="<?= e(url('/notifikasi')) ?>" aria-label="Notifikasi<?= $unread ? ", $unread belum dibaca" : '' ?>">
        <?= icon('bell') ?><?php if ($unread): ?><span class="count" aria-hidden="true"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif ?>
      </a>
      <details class="account">
        <summary class="btn btn-sm" aria-label="Menu akun"><?= icon('user') ?><span class="nowrap"><?= e($user['name']) ?></span></summary>
        <div class="menu-pop">
          <p class="small muted menu-meta"><?= $user['role'] === 'admin' ? 'Admin' : 'Tutor' ?> · <?= e($user['username']) ?></p>
          <a href="<?= e(url('/password')) ?>"><?= icon('key') ?>Ganti password</a>
          <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf_field() ?><button><?= icon('logout') ?>Keluar</button></form>
        </div>
      </details>
    </header>
    <main class="content" id="main">
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></div>
      <?php endif ?>
      <?php if ($secret): ?>
        <div class="alert alert-warn" role="alert">Password sementara untuk <strong><?= e($secret['who']) ?></strong>: <span class="secret"><?= e($secret['password']) ?></span><br>Catat dan berikan langsung. Password ini tidak akan ditampilkan lagi; pemilik akun wajib menggantinya saat login.</div>
      <?php endif ?>
      <?= $content ?>
    </main>
  </div>
</div>
</body>
</html>
