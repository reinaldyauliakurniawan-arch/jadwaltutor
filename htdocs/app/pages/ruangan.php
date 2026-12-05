<?php
defined('APP') || exit;
$user = current_user();
$date = is_date(input('date')) ? input('date') : today();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (input('action') === 'cancel') {
            cancel_booking($user, input_int('booking_id') ?? 0);
            flash('success', 'Booking dibatalkan.');
        } elseif (input('action') === 'attend') {
            confirm_meeting($user, input_int('schedule_id') ?? 0, $date, parse_needs(input_array('needs'), input('needs_other')));
            flash('success', 'Kelas dikonfirmasi Attend.');
        } elseif (input('action') === 'unattend') {
            unconfirm_meeting($user, input_int('schedule_id') ?? 0, $date);
            flash('success', 'Pertemuan kembali ke Skip; ruangannya bisa dibooking.');
        } else {
            create_booking($user, ['classroom_id' => input_int('classroom_id') ?? 0, 'date' => $date, 'time_block' => norm_slot(input('time_block')), 'tutor_id' => input_int('tutor_id'), 'notes' => input('notes'), 'needs' => parse_needs(input_array('needs'), input('needs_other'))]);
            flash('success', 'Ruangan berhasil dibooking.' . ($user['role'] === 'tutor' ? ' Admin sudah diberi tahu.' : ''));
        }
    } catch (Invalid $e) {
        flash_errors(error_msgs($e->errors));
    }
    redirect('/ruangan', ['date' => $date]);
}

$rooms = rows('SELECT id, name, kind, capacity FROM classrooms WHERE is_active = 1 ORDER BY kind, name');
$slots = time_blocks();
$schedules = load_schedules($date, $date, ' AND s.day = ?', [day_of($date)]);
$bookings = load_bookings($date, $date);

// [room][slot] => isi sel
$grid = [];
foreach (meetings($schedules, $bookings, $date, $date, load_confirmations($date, $date)) as $m) {
    $grid[$m['classroom_id']][$m['time_block']][] = $m;
}
[$errors] = take_errors();
render('ruangan', compact('date', 'rooms', 'slots', 'grid', 'errors') + ['title' => 'Booking ruangan', 'tutors' => is_admin() ? tutor_options() : []]);
