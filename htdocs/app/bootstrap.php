<?php
defined('APP') || exit;

const APP_DIR = __DIR__;
define('APP_ROOT', dirname(__DIR__));

date_default_timezone_set('Asia/Jakarta');
mb_internal_encoding('UTF-8');

if (!defined('DB_HOST')) {
    if (!is_file(APP_ROOT . '/config.php')) {
        http_response_code(500);
        exit('config.php belum dibuat. Salin config.sample.php menjadi config.php lalu isi kredensial database.');
    }
    require APP_ROOT . '/config.php';
}
defined('APP_DEBUG') || define('APP_DEBUG', false);
// Base path dihitung dari lokasi index.php, supaya app jalan di root domain maupun subfolder.
defined('BASE_PATH') || define('BASE_PATH', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/'));

ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_DIR . '/logs/error.log');
error_reporting(E_ALL);

require APP_DIR . '/views/icons.php';
foreach (['db', 'format', 'audit', 'notify', 'auth', 'view', 'data', 'rules', 'metrics', 'absen', 'impor'] as $lib) {
    require APP_DIR . '/lib/' . $lib . '.php';
}
