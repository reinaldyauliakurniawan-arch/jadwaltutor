<?php
defined('APP') || exit;
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (input('action') === 'all') {
        q('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [$user['id']]);
        redirect('/notifikasi');
    }
    $n = row('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [input_int('id') ?? 0, $user['id']]) ?? abort(404);
    q('UPDATE notifications SET read_at = COALESCE(read_at, NOW()) WHERE id = ?', [$n['id']]);
    // url disimpan sebagai path internal; diurai ulang supaya tidak bisa jadi open redirect.
    $target = parse_url($n['url'] ?? '/notifikasi');
    parse_str($target['query'] ?? '', $query);
    redirect('/' . ltrim($target['path'] ?? 'notifikasi', '/'), $query);
}

render('notifikasi', [
    'title' => 'Notifikasi',
    'items' => rows('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$user['id']]),
]);
