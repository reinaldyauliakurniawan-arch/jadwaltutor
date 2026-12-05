<?php
defined('APP') || exit;
require APP_DIR . '/views/_class_parts.php';
$user = current_user();
$id = (int) $params[0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = input('action');
    try {
        match ($action) {
            'info' => update_class_info($user, $id, input('name'), input('cell_label'), input('notes')),
            'schedule' => change_schedule($user, $id, input_int('tutor_id') ?? 0, parse_rows(input_array('rows')), input('from')),
            'students' => update_class_students($user, $id, input_ids('students')),
            // Tanggal selesai = hari ini (kelas yang belum mulai: tanggal mulainya).
            'finish' => finish_class($user, $id, max(today(), (string) val('SELECT start_date FROM class_sessions WHERE id = ?', [$id]))),
            default => abort(400, 'Aksi tidak dikenal.'),
        };
        flash('success', ['info' => 'Data kelas disimpan.', 'schedule' => 'Jadwal kelas disimpan.', 'students' => 'Siswa kelas disimpan.', 'finish' => 'Kelas diselesaikan.'][$action]);
    } catch (Invalid $e) {
        flash_errors($e->errors, ['action' => $action, 'rows' => parse_rows(input_array('rows')), 'tutor_id' => input_int('tutor_id'), 'from' => input('from'), 'students' => input_ids('students')]);
    }
    redirect('/kelas/' . $id);
}

$class = row('SELECT c.*, p.code AS program_code, p.name AS program_name, ct.code AS type_code, ct.label AS type_label
    FROM class_sessions c JOIN programs p ON p.id = c.program_id JOIN class_types ct ON ct.value = c.class_type WHERE c.id = ?', [$id]) ?? abort(404);
$history = rows('SELECT s.*, r.name AS room_name, u.name AS tutor_name FROM schedules s JOIN classrooms r ON r.id = s.classroom_id
    JOIN tutors t ON t.id = s.tutor_id JOIN users u ON u.id = t.user_id WHERE s.class_session_id = ? ORDER BY s.valid_from DESC, FIELD(s.day,' . in_list(DAYS) . '), s.time_block', [$id, ...DAYS]);
$current = array_values(array_filter($history, fn ($s) => $s['valid_to'] === null));
$exceptions = rows(BOOKING_SELECT . ' WHERE b.schedule_id IN (SELECT id FROM schedules WHERE class_session_id = ?) OR b.class_session_id = ? ORDER BY b.date DESC, b.time_block', [$id, $id]);
$students = rows('SELECT st.* FROM class_session_student x JOIN students st ON st.id = x.student_id WHERE x.class_session_id = ? ORDER BY st.name', [$id]);
[$errors, $old] = take_errors();

render('kelas_detail', [
    'title' => 'Kelas ' . $class['name'],
    'class' => $class,
    'history' => $history,
    'current' => $current,
    'exceptions' => $exceptions,
    'students' => $students,
    'errors' => $errors,
    'old' => $old,
    'refs' => class_form_refs(),
]);
