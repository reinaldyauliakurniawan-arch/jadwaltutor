<?php
defined('APP') || exit;
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tutorId = input_int('tutor_id') ?? 0;
    $cells = array_filter(input_array('cells'), 'is_string');
    try {
        $changes = save_availability($user, $tutorId, $cells);
        flash('success', $changes ? count($changes) . ' sel availability disimpan.' : 'Tidak ada perubahan.');
        redirect('/availability');
    } catch (Invalid $e) {
        flash_errors(error_msgs($e->errors));
        redirect('/availability', ['edit' => $tutorId]);
    }
}

[$errors] = take_errors();
$asOf = is_admin() && is_date(input('tanggal')) ? input('tanggal') : null;
$editId = $asOf ? null : input_int('edit');
if ($editId !== null && !can_act_for_tutor($user, $editId)) {
    abort(403);
}

$today = today();
$wStart = week_start($today);
$wEnd = add_days($wStart, 6);
$ref = $asOf ?? $today;

// 5 query: tutor, slot, availability, jadwal, booking minggu ini.
$tutors = rows("SELECT t.id, u.name FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.status = 'active' AND t.pay_type <> 'guest' ORDER BY u.name");
$slots = time_blocks();
if ($asOf) {
    $availRows = rows('SELECT tutor_id, day, time_block, status, valid_from, valid_to FROM tutor_availability WHERE valid_from <= ? AND (valid_to IS NULL OR valid_to > ?)', [$asOf . ' 23:59:59', $asOf . ' 00:00:00']);
} else {
    $availRows = rows('SELECT tutor_id, day, time_block, status, valid_from, valid_to FROM tutor_availability WHERE valid_to IS NULL');
}
$schedules = load_schedules(min($wStart, $ref), max($wEnd, $ref));
$bookings = load_bookings($wStart, $wEnd);

$versions = [];
foreach ($availRows as $a) {
    $versions[$a['tutor_id']][$a['day'] . '|' . $a['time_block']][] = $a;
}
$cells = [];
foreach ($versions as $tid => $byCell) {
    foreach ($byCell as $key => $vs) {
        $at = $asOf ? $asOf . ' ' . slot_start(explode('|', $key)[1]) . ':00' : null;
        $cells[$tid][$key] = $asOf ? availability_at($vs, $at) : $vs[0]['status'];
    }
}
$classes = [];
foreach ($schedules as $s) {
    $valid = $asOf ? ($s['valid_from'] <= $asOf && ($s['valid_to'] === null || $s['valid_to'] >= $asOf)) : ($s['valid_to'] === null || $s['valid_to'] >= $today);
    if ($valid) {
        $classes[$s['tutor_id']][$s['day'] . '|' . $s['time_block']] = $s;
    }
}
$filledThisWeek = [];
foreach (meetings($schedules, $bookings, $wStart, $wEnd) as $m) {
    if ($m['held'] && $m['tutor_id']) {
        $filledThisWeek[$m['tutor_id']] = ($filledThisWeek[$m['tutor_id']] ?? 0) + 1;
    }
}
$programs = $types = [];
foreach ($classes as $byCell) {
    foreach ($byCell as $s) {
        $programs[$s['program_code']] = true;
        $types[$s['class_type']] = $s['type_code'];
    }
}
ksort($programs);

// Kolom: per hari, slot standar dulu lalu slot tambahan ("+").
$standard = array_values(array_filter($slots, fn ($s) => $s['is_standard']));
$extra = array_values(array_filter($slots, fn ($s) => !$s['is_standard']));
$columns = [];
foreach (DAYS as $di => $day) {
    foreach ($standard as $i => $s) {
        $columns[] = ['day' => $day, 'di' => $di, 'tb' => $s['time_block'], 'label' => (string) ($i + 1), 'extra' => false, 'first' => $i === 0];
    }
    foreach ($extra as $i => $s) {
        $columns[] = ['day' => $day, 'di' => $di, 'tb' => $s['time_block'], 'label' => '+' . ($i + 1), 'extra' => true, 'first' => !$standard && $i === 0];
    }
}

render('availability', compact('tutors', 'slots', 'standard', 'extra', 'columns', 'cells', 'classes', 'filledThisWeek', 'programs', 'types', 'editId', 'asOf', 'errors') + ['title' => 'Availability tutor']);
