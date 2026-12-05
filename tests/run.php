<?php
// Runner test tanpa Composer: php tests/run.php
// Butuh MySQL/MariaDB lokal; DB test dibuat ulang dari schema.sql setiap run.
// Kredensial bisa diubah lewat env: TEST_DB_HOST, TEST_DB_USER, TEST_DB_PASS, TEST_DB_NAME.

define('APP', true);
define('DB_HOST', getenv('TEST_DB_HOST') ?: '127.0.0.1');
define('DB_USER', getenv('TEST_DB_USER') ?: 'root');
define('DB_PASS', getenv('TEST_DB_PASS') ?: '');
define('DB_NAME', getenv('TEST_DB_NAME') ?: 'jstutor_test');
define('APP_DEBUG', true);
define('BASE_PATH', '');

$root = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS `' . DB_NAME . '`');
$root->exec('CREATE DATABASE `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

require __DIR__ . '/../htdocs/app/bootstrap.php';
ini_set('display_errors', '1');
ini_set('log_errors', '0');

foreach (preg_split('/;\s*$/m', file_get_contents(APP_DIR . '/sql/schema.sql')) as $stmt) {
    if (trim($stmt) !== '') {
        db()->exec($stmt);
    }
}

ob_start(); // tahan output agar header dianggap belum terkirim (attempt_login memanggil session_regenerate_id)
session_start(); // attempt_login() memakai sesi
require __DIR__ . '/helpers.php';

$files = $argv[1] ?? null ? [__DIR__ . '/' . $argv[1] . '_test.php'] : glob(__DIR__ . '/*_test.php');
foreach ($files as $f) {
    require $f;
}

$failed = run_tests();
ob_end_flush();
exit($failed ? 1 : 0);
