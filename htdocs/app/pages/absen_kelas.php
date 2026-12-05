<?php
defined('APP') || exit;
$user = current_user();
$id = (int) $params[0];
$isAdmin = $user['role'] === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = input('action');
    $attId = input_int('attendance_id') ?? 0;
    $in = ['date' => input('date'), 'material' => input('material'), 'status' => input_array('status'), 'gse' => input_array('gse'),
        'same_day' => input('same_day'), 'unpaid' => input('unpaid'), 'tutor_id' => input_int('tutor_id'), 'meeting_no' => input_int('meeting_no')];
    try {
        $msg = match ($action) {
            'sign' => 'Tanda tangan pertemuan ke-' . val('SELECT meeting_no FROM attendances WHERE id = ?', [sign_meeting($user, $id, $in)]) . ' tersimpan.',
            'update' => (update_attendance($user, $attId, $in) ?? 'Perubahan absen disimpan.'),
            'cancel' => (cancel_attendance($user, $attId) ?? 'Tanda tangan dibatalkan.'),
            'unpaid' => (adjust_pay($user, $attId, input('fee_override'), input('reason')) ?? 'Status bayar disimpan.'),
            'package_program' => (set_package_program($user, input_int('package_id') ?? 0, input_int('program_id') ?? 0) ?? 'Program paket diganti.'),
            'package' => (add_package($user, $id, input_int('program_id') ?? 0, input_int('meetings') ?? 0, input('notes')) ?? 'Paket pertemuan ditambahkan.'),
            'before' => (set_meetings_before($user, $id, input_int('meetings_before') ?? -1) ?? 'Jumlah pertemuan sebelum aplikasi disimpan.'),
            default => abort(400, 'Aksi tidak dikenal.'),
        };
        flash('success', $msg);
        redirect('/absen/' . $id);
    } catch (Invalid $e) {
        flash_errors($e->errors, ['action' => $action, 'attendance_id' => $attId] + $in + ['program_id' => input_int('program_id'), 'meetings' => input('meetings'), 'notes' => input('notes'), 'reason' => input('reason'), 'fee_override' => input('fee_override')]);
        redirect('/absen/' . $id, in_array($action, ['update', 'unpaid'], true) ? ['edit' => $attId] : []);
    }
}

$class = row('SELECT c.*, p.code AS program_code, p.name AS program_name, ct.label AS type_label FROM class_sessions c
    JOIN programs p ON p.id = c.program_id JOIN class_types ct ON ct.value = c.class_type WHERE c.id = ?', [$id]) ?? abort(404);
$schedules = rows('SELECT s.day, s.time_block, r.name AS room_name, u.name AS tutor_name FROM schedules s JOIN classrooms r ON r.id = s.classroom_id
    JOIN tutors t ON t.id = s.tutor_id JOIN users u ON u.id = t.user_id
    WHERE s.class_session_id = ? AND s.valid_from <= CURDATE() AND (s.valid_to IS NULL OR s.valid_to >= CURDATE()) ORDER BY FIELD(s.day,' . in_list(DAYS) . '), s.time_block', [$id, ...DAYS]);
$tutorNames = array_column(rows('SELECT u.name FROM class_session_tutor x JOIN tutors t ON t.id = x.tutor_id JOIN users u ON u.id = t.user_id WHERE x.class_session_id = ? ORDER BY u.name', [$id]), 'name');
$packages = class_packages($id);
$roster = class_roster($id);
$atts = rows(ATT_SELECT . ' WHERE a.class_session_id = ? ORDER BY a.meeting_no', [$id]);
$marks = [];
foreach (rows('SELECT s.* FROM attendance_students s JOIN attendances a ON a.id = s.attendance_id WHERE a.class_session_id = ?', [$id]) as $m) {
    $marks[$m['attendance_id']][$m['student_id']] = $m;
}
$byNo = array_column($atts, null, 'meeting_no');
$before = (int) $class['meetings_before'];
$nextNo = next_meeting_no($id, $before);
$total = package_total($packages);
$lastCol = max($nextNo, $total ?? 0, $atts ? (int) end($atts)['meeting_no'] : 0);

$edit = null;
if ($editId = input_int('edit')) {
    $edit = array_values(array_filter($atts, fn ($a) => (int) $a['id'] === $editId))[0] ?? null;
    if ($edit && (!can_act_for_tutor($user, (int) $edit['tutor_id']) || period_locked($edit['period']))) {
        $edit = null;
    }
}
[$errors, $old] = take_errors();

render('absen_kelas', [
    'title' => 'Absen · ' . $class['name'],
    'class' => $class,
    'schedules' => $schedules,
    'tutorNames' => $tutorNames,
    'packages' => $packages,
    'roster' => $roster,
    'atts' => $atts,
    'byNo' => $byNo,
    'marks' => $marks,
    'before' => $before,
    'nextNo' => $nextNo,
    'total' => $total,
    'lastCol' => $lastCol,
    'edit' => $edit,
    'errors' => $errors,
    'old' => $old,
    'isAdmin' => $isAdmin,
    'user' => $user,
    'tutors' => $isAdmin ? tutor_options() : [],
    'programs' => $isAdmin ? rows('SELECT id, code, name FROM programs WHERE is_active = 1 ORDER BY name') : [],
    'locked' => array_fill_keys(array_column(rows('SELECT period FROM payroll_periods'), 'period'), true),
]);
