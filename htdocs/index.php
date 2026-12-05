<?php
// php -S (development): biarkan server bawaan melayani file statis.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

define('APP', true);
require __DIR__ . '/app/bootstrap.php';

set_exception_handler(function (Throwable $e) {
    if ($e instanceof Forbidden) {
        abort(403);
    }
    error_log($e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    abort(500, APP_DEBUG ? $e->getMessage() : null);
});

start_session();

$path = '/' . trim(substr(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen(BASE_PATH)), '/');

// pola => [file halaman, akses: guest | user | admin | tutor]
$routes = [
    '#^/$#' => ['home', 'user'],
    '#^/login$#' => ['login', 'guest'],
    '#^/logout$#' => ['logout', 'user'],
    '#^/password$#' => ['password', 'user'],
    '#^/availability$#' => ['availability', 'user'],
    '#^/jadwal$#' => ['jadwal', 'user'],
    '#^/ruangan$#' => ['ruangan', 'user'],
    '#^/ruangan/kosong$#' => ['ruangan_kosong', 'user'],
    '#^/preferensi$#' => ['preferensi', 'user'],
    '#^/absen$#' => ['absen', 'user'],
    '#^/absen/riwayat$#' => ['absen_riwayat', 'user'],
    '#^/absen/(\d+)$#' => ['absen_kelas', 'user'],
    '#^/rekap$#' => ['rekap', 'admin'],
    '#^/tarif$#' => ['tarif', 'admin'],
    '#^/kelas$#' => ['kelas', 'admin'],
    '#^/kelas/baru$#' => ['kelas_form', 'admin'],
    '#^/kelas/rekomendasi$#' => ['kelas_rekomendasi', 'admin'],
    '#^/kelas/(\d+)$#' => ['kelas_detail', 'admin'],
    '#^/tutor$#' => ['tutor', 'admin'],
    '#^/tutor/(\d+)$#' => ['tutor_detail', 'admin'],
    '#^/siswa$#' => ['siswa', 'admin'],
    '#^/master$#' => ['master', 'admin'],
    '#^/pengguna$#' => ['pengguna', 'admin'],
    '#^/audit$#' => ['audit', 'user'],
    '#^/dashboard$#' => ['dashboard', 'admin'],
    '#^/notifikasi$#' => ['notifikasi', 'user'],
];

$page = null;
$params = [];
foreach ($routes as $pattern => [$file, $access]) {
    if (preg_match($pattern, $path, $m)) {
        $page = $file;
        $params = array_slice($m, 1);
        break;
    }
}
if ($page === null) {
    abort(404);
}

$user = current_user();
if ($access === 'guest') {
    if ($user) {
        redirect('/');
    }
} else {
    if (!$user) {
        redirect('/login');
    }
    if ($user['must_change_password'] && !in_array($page, ['password', 'logout'], true)) {
        redirect('/password');
    }
    if (($access === 'admin' && $user['role'] !== 'admin') || ($access === 'tutor' && $user['role'] !== 'tutor')) {
        abort(403);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
}

require APP_DIR . '/pages/' . $page . '.php';
