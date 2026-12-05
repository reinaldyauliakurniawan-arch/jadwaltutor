<?php
defined('APP') || exit;

$status = input('status', 'active');
$f = ['status' => in_array($status, ['active', 'inactive', 'all'], true) ? $status : 'active', 'program' => input_int('program'), 'tutor' => input_int('tutor'), 'q' => input('q')];
$where = '';
$params = [];
if (in_array($f['status'], ['active', 'inactive'], true)) {
    $where .= ' AND c.status = ?';
    $params[] = $f['status'];
}
if ($f['program']) {
    $where .= ' AND c.program_id = ?';
    $params[] = $f['program'];
}
if ($f['tutor']) {
    $where .= ' AND EXISTS (SELECT 1 FROM schedules s WHERE s.class_session_id = c.id AND s.tutor_id = ?)';
    $params[] = $f['tutor'];
}
if ($f['q'] !== '') {
    $where .= ' AND c.name LIKE ?';
    $params[] = '%' . addcslashes($f['q'], '%_\\') . '%';
}
$classes = rows("SELECT c.*, p.code AS program_code, ct.code AS type_code, ct.label AS type_label,
    (SELECT COUNT(*) FROM class_session_student x WHERE x.class_session_id = c.id) AS n_students,
    (SELECT GROUP_CONCAT(CONCAT(s.day, ' ', s.time_block, ' ', r.name) ORDER BY FIELD(s.day, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'), s.time_block SEPARATOR ' · ')
       FROM schedules s JOIN classrooms r ON r.id = s.classroom_id WHERE s.class_session_id = c.id AND (s.valid_to IS NULL OR s.valid_to >= LEAST(CURDATE(), COALESCE(c.end_date, CURDATE())))) AS sched,
    (SELECT u.name FROM schedules s JOIN tutors t ON t.id = s.tutor_id JOIN users u ON u.id = t.user_id WHERE s.class_session_id = c.id ORDER BY s.valid_from DESC, s.id DESC LIMIT 1) AS tutor_name
    FROM class_sessions c JOIN programs p ON p.id = c.program_id JOIN class_types ct ON ct.value = c.class_type
    WHERE 1 = 1$where ORDER BY c.status, " . ($f['status'] === 'inactive' ? 'c.end_date DESC, ' : '') . 'c.name', $params);
$counts = array_column(rows('SELECT status, COUNT(*) AS n FROM class_sessions GROUP BY status'), 'n', 'status');

render('kelas', [
    'title' => 'Kelas',
    'classes' => $classes,
    'counts' => $counts,
    'f' => $f,
    'programs' => rows('SELECT id, code FROM programs ORDER BY code'),
    'tutors' => tutor_options(false),
]);
