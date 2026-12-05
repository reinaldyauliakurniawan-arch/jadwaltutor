<?php
defined('APP') || exit;
$user = current_user();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hash = val('SELECT password FROM users WHERE id = ?', [$user['id']]);
    $new = (string) ($_POST['new'] ?? '');
    if (!password_verify((string) ($_POST['current'] ?? ''), $hash)) {
        $error = 'Password lama salah.';
    } elseif ($msg = password_error($new, (string) ($_POST['confirm'] ?? ''))) {
        $error = $msg;
    } elseif (password_verify($new, $hash)) {
        $error = 'Password baru harus berbeda dari password lama.';
    } else {
        tx(function () use ($user, $new) {
            q('UPDATE users SET password = ?, must_change_password = 0 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            audit('password_change', 'user', (string) $user['id'], actor_label($user) . ' mengganti password', null, null, $user['tutor_id']);
        });
        session_regenerate_id(true);
        flash('success', 'Password berhasil diganti.');
        redirect('/');
    }
}
render('password', ['title' => 'Ganti password', 'error' => $error, 'forced' => (bool) $user['must_change_password']]);
