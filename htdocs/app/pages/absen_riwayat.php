<?php
defined('APP') || exit;
$user = current_user();
// Admin melihat riwayat tutor lewat Rekap gaji; halaman ini untuk tutor sendiri.
if ($user['role'] !== 'tutor') {
    redirect('/rekap');
}
$period = is_period(input('period')) ? input('period') : period_of(today());
$atts = with_fees(rows(ATT_SELECT . ' WHERE a.tutor_id = ? AND a.period = ? ORDER BY a.date DESC, a.meeting_no DESC', [$user['tutor_id'], $period]));
$periods = array_column(rows('SELECT DISTINCT period FROM attendances WHERE tutor_id = ? ORDER BY period DESC', [$user['tutor_id']]), 'period');
if (!in_array($period, $periods, true)) {
    array_unshift($periods, $period);
}

render('absen_riwayat', [
    'title' => 'Riwayat absen saya',
    'period' => $period,
    'periods' => $periods,
    'atts' => $atts,
    'locked' => period_locked($period),
]);
