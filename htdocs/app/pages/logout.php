<?php
defined('APP') || exit;
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort(405, 'Gunakan tombol Keluar.');
}
logout();
redirect('/login');
