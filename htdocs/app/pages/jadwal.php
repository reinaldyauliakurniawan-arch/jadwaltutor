<?php
defined('APP') || exit;
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = ['week' => input('week'), 'tutor' => input('tutor')];
    try {
        $rep = input('with_replacement') === '1' ? ['date' => input('rep_date'), 'time_block' => input('rep_time_block'), 'classroom_id' => input_int('rep_classroom_id') ?? 0] : null;
        match (input('action')) {
            'skip' => create_skip($user, input_int('schedule_id') ?? 0, input('date'), input('skip_kind'), input('notes'), $rep),
            'replacement' => create_replacement($user, input_int('skip_id') ?? 0, $rep ?? []),
            'cancel' => cancel_booking($user, input_int('booking_id') ?? 0),
            'attend' => confirm_meeting($user, input_int('schedule_id') ?? 0, input('date'), parse_needs(input_array('needs'), input('needs_other'))),
            'unattend' => unconfirm_meeting($user, input_int('schedule_id') ?? 0, input('date')),
            default => abort(400, 'Aksi tidak dikenal.'),
        };
        flash('success', match (input('action')) {
            'skip' => input('skip_kind') === 'libur' ? 'Pertemuan ditandai Libur.' : 'Pertemuan ditandai Postpone.',
            'replacement' => 'Pertemuan pengganti dijadwalkan.',
            'attend' => 'Kelas dikonfirmasi Attend.',
            'unattend' => 'Pertemuan kembali ke Skip; ruangannya bisa dibooking orang lain.',
            default => 'Dibatalkan.',
        });
    } catch (Invalid $e) {
        flash_errors(error_msgs($e->errors));
    }
    redirect('/jadwal', $back);
}

$tutors = is_admin() ? tutor_options(false) : [];
$tutorId = is_admin() ? (input_int('tutor') ?? (int) ($tutors[0]['id'] ?? 0)) : $user['tutor_id'];
$week = week_start(is_date(input('week')) ? input('week') : today());
$end = add_days($week, 6);

$schedules = load_schedules($week, $end, ' AND s.tutor_id = ?', [$tutorId]);
$scheduleIds = array_column($schedules, 'id');
$bookings = load_bookings($week, $end, ' AND (b.tutor_id = ? OR b.schedule_id IN (' . in_list($scheduleIds) . '))', [$tutorId, ...$scheduleIds]);
$byDate = [];
$confirmations = load_confirmations($week, $end, ' AND mc.schedule_id IN (' . in_list($scheduleIds) . ')', $scheduleIds);
foreach (meetings($schedules, $bookings, $week, $end, $confirmations) as $m) {
    $byDate[$m['date']][] = $m;
}
[$errors] = take_errors();

render('jadwal', [
    'title' => is_admin() ? 'Jadwal tutor' : 'Jadwal saya',
    'tutors' => $tutors,
    'tutorId' => $tutorId,
    'week' => $week,
    'byDate' => $byDate,
    'postpones' => $tutorId ? unscheduled_postpones($tutorId) : [],
    'slots' => time_blocks(),
    'errors' => $errors,
]);
