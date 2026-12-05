<?php
defined('APP') || exit;
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = ['name' => input('name'), 'username' => strtolower(input('username')), 'gender' => input('gender'), 'persona' => input('persona'), 'guest' => input('guest') === '1'];
    $errors = [];
    if ($in['name'] === '' || mb_strlen($in['name']) > 100) {
        $errors[] = err('name', 'Nama wajib diisi (maks 100 karakter).');
    }
    if ($m = username_error($in['username'])) {
        $errors[] = err('username', $m);
    }
    if (!in_array($in['gender'], ['L', 'P'], true)) {
        $errors[] = err('gender', 'Pilih gender.');
    }
    if (mb_strlen($in['persona']) > 20) {
        $errors[] = err('persona', 'Persona maksimal 20 karakter.');
    }
    if ($errors) {
        flash_errors($errors, $in);
        redirect('/tutor');
    }
    try {
        [$tutorId, $password] = tx(function () use ($user, $in) {
            [$uid, $password] = create_account($user, $in['name'], $in['username'], 'tutor');
            $tid = insert('tutors', ['user_id' => $uid, 'gender' => $in['gender'], 'persona' => $in['persona'] ?: null, 'pay_type' => $in['guest'] ? 'guest' : 'per_meeting']);
            audit('create', 'tutor', (string) $tid, actor_label($user) . " menambah tutor {$in['name']}", null, ['gender' => $in['gender'], 'persona' => $in['persona'] ?: null, 'pay_type' => $in['guest'] ? 'guest' : 'per_meeting'], $tid);
            return [$tid, $password];
        });
    } catch (PDOException $e) {
        if (!is_duplicate_key($e)) {
            throw $e;
        }
        flash_errors([err('username', 'Username sudah dipakai.')], $in);
        redirect('/tutor');
    }
    flash('success', 'Tutor ' . $in['name'] . ' ditambahkan.');
    flash_secret($in['name'] . ' (' . $in['username'] . ')', $password);
    redirect('/tutor/' . $tutorId);
}

[$errors, $old] = take_errors();
$tutors = rows("SELECT t.*, u.name, u.username, u.is_active AS account_active,
    (SELECT COUNT(*) FROM tutor_program_preferences p WHERE p.tutor_id = t.id) AS n_programs,
    (SELECT COUNT(DISTINCT s.class_session_id) FROM schedules s JOIN class_sessions c ON c.id = s.class_session_id WHERE s.tutor_id = t.id AND c.status = 'active' AND (s.valid_to IS NULL OR s.valid_to >= CURDATE())) AS n_classes
    FROM tutors t JOIN users u ON u.id = t.user_id ORDER BY t.status, u.name");
render('tutor', ['title' => 'Tutor', 'tutors' => $tutors, 'errors' => $errors, 'old' => $old, 'occ' => tutor_occupancy_recent()]);
