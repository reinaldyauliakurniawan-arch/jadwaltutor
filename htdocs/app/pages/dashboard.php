<?php
defined('APP') || exit;

$today = today();
$presets = ['minggu' => 'Minggu ini', '4minggu' => '4 minggu terakhir', 'bulan' => 'Bulan ini', '3bulan' => '3 bulan terakhir', '12bulan' => '12 bulan terakhir', 'khusus' => 'Rentang khusus'];
$preset = isset($presets[input('range')]) ? input('range') : '4minggu';
$error = null;
[$from, $to] = match ($preset) {
    'minggu' => [week_start($today), add_days(week_start($today), 6)],
    'bulan' => [date('Y-m-01'), date('Y-m-t')],
    '3bulan' => [add_days($today, -90), $today],
    '12bulan' => [date('Y-m-d', strtotime('-1 year +1 day')), $today],
    'khusus' => [input('from'), input('to')],
    default => [add_days($today, -27), $today],
};
if ($preset === 'khusus' && (!is_date($from) || !is_date($to) || $from > $to || (strtotime($to) - strtotime($from)) / 86400 + 1 > 366)) {
    $error = 'Rentang khusus tidak valid (tanggal awal ≤ akhir, maksimal 366 hari). Menampilkan 4 minggu terakhir.';
    [$preset, $from, $to] = ['4minggu', add_days($today, -27), $today];
}
$days = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
$prevTo = add_days($from, -1);
$prevFrom = add_days($from, -$days);
$bucket = $days <= 92 ? 'week' : 'month';

// 6 query untuk rentang ini + rentang sebelumnya sekaligus; sisanya dihitung di PHP.
$data = load_metric_data($prevFrom, $to);
$cur = compute_metrics($data, $from, $to, $bucket);
$prev = compute_metrics($data, $prevFrom, $prevTo, $bucket);
$unscheduled = count(array_filter($data['bookings'], fn ($b) => (int) $b['unscheduled'] === 1));

$order = input('order') === 'asc' ? 'asc' : 'desc';
$ranking = array_values($cur['tutors']);
usort($ranking, function ($a, $b) use ($order) {
    if (($a['occ'] === null) !== ($b['occ'] === null)) {
        return $a['occ'] === null ? 1 : -1;
    }
    return $order === 'asc' ? [$a['occ'], $a['name']] <=> [$b['occ'], $b['name']] : [$b['occ'], $a['name']] <=> [$a['occ'], $b['name']];
});
$rooms = array_values($cur['rooms']);
usort($rooms, fn ($a, $b) => [$b['occ'] ?? -1, $a['name']] <=> [$a['occ'] ?? -1, $b['name']]);

render('dashboard', [
    'title' => 'Dashboard',
    'presets' => $presets,
    'preset' => $preset,
    'from' => $from,
    'to' => $to,
    'bucket' => $bucket,
    'error' => $error,
    'cur' => $cur,
    'prev' => $prev,
    'unscheduled' => $unscheduled,
    'ranking' => $ranking,
    'rooms' => $rooms,
    'order' => $order,
    'future' => $to > $today,
    'postpones' => input('postpone') === '1' ? unscheduled_postpones() : null,
]);
