<?php
defined('APP') || exit;
require APP_DIR . '/views/_class_parts.php';
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = class_post_input();
    try {
        $id = create_class($user, $in);
        flash('success', 'Kelas ' . $in['name'] . ' dibuat.');
        redirect('/kelas/' . $id);
    } catch (Invalid $e) {
        flash_errors($e->errors, $in);
        redirect('/kelas/baru');
    }
}

[$errors, $old] = take_errors();
render('kelas_form', [
    'title' => 'Buat kelas',
    'errors' => $errors,
    'old' => $old + ['start_date' => today(), 'students' => [], 'rows' => [], 'class_type' => 'private'],
    'programs' => rows('SELECT id, code, name FROM programs WHERE is_active = 1 ORDER BY code'),
    'refs' => class_form_refs(),
]);
