<?php
defined('APP') || exit;
// JSON: ruangan yang lolos validasi booking/pengganti (6.4 / 6.6 B) untuk tanggal + slot.
$user = current_user();
$tutorId = is_admin() ? (input_int('tutor_id') ?: null) : $user['tutor_id'];
$base = ['date' => input('date'), 'time_block' => norm_slot(input('time_block')), 'tutor_id' => $tutorId, 'replacement' => input('replacement') === '1'];
$ok = [];
$common = null;
foreach (rows('SELECT id, name FROM classrooms WHERE is_active = 1 ORDER BY name') as $r) {
    $errors = check_booking(['classroom_id' => (int) $r['id']] + $base, is_admin());
    if (!$errors) {
        $ok[] = $r;
    }
    $common = $common === null ? $errors : array_values(array_intersect($common, $errors));
}
json_out(['rooms' => $ok, 'errors' => $ok ? [] : ($common ?? [])]);
