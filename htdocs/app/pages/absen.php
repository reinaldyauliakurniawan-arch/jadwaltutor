<?php
defined('APP') || exit;
$user = current_user();
$tid = $user['tutor_id'] ?? 0;

$classes = rows("SELECT c.id, c.name, c.meetings_before, ct.label AS type_label, p.code AS program_code,
    (SELECT GROUP_CONCAT(DISTINCT u.name ORDER BY u.name SEPARATOR ', ') FROM class_session_tutor x JOIN tutors t ON t.id = x.tutor_id JOIN users u ON u.id = t.user_id WHERE x.class_session_id = c.id) AS tutors,
    (SELECT GROUP_CONCAT(st.name ORDER BY st.name SEPARATOR ', ') FROM class_session_student x JOIN students st ON st.id = x.student_id WHERE x.class_session_id = c.id) AS students,
    (SELECT MAX(a.meeting_no) FROM attendances a WHERE a.class_session_id = c.id) AS last_no,
    (SELECT MAX(a.date) FROM attendances a WHERE a.class_session_id = c.id) AS last_date,
    (SELECT SUM(k.meetings) FROM class_packages k WHERE k.class_session_id = c.id) AS total,
    EXISTS (SELECT 1 FROM class_session_tutor x WHERE x.class_session_id = c.id AND x.tutor_id = ?) AS mine,
    (SELECT GROUP_CONCAT(s.time_block ORDER BY s.time_block SEPARATOR ', ') FROM schedules s WHERE s.class_session_id = c.id AND s.day = ? AND s.valid_from <= CURDATE() AND (s.valid_to IS NULL OR s.valid_to >= CURDATE())) AS today_slots
    FROM class_sessions c JOIN programs p ON p.id = c.program_id JOIN class_types ct ON ct.value = c.class_type
    WHERE c.status = 'active' ORDER BY c.name", [$tid, day_of(today())]);

$mine = array_filter($classes, fn ($c) => $c['mine']);
usort($mine, fn ($a, $b) => [$a['today_slots'] === null, $a['today_slots'], $a['name']] <=> [$b['today_slots'] === null, $b['today_slots'], $b['name']]);

render('absen', [
    'title' => 'Absen',
    'mine' => $mine,
    'classes' => $classes,
    'isTutor' => $user['role'] === 'tutor',
]);
