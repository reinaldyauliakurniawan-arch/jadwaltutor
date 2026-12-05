<?php
defined('APP') || exit;
$user = current_user();
$period = is_period(input('period')) ? input('period') : period_of(today());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = input('action');
    try {
        match ($action) {
            'lock' => lock_period($user, $period),
            'unlock' => unlock_period($user, $period),
            'unpaid' => adjust_pay($user, input_int('attendance_id') ?? 0, input('fee_override'), input('reason')),
            default => abort(400, 'Aksi tidak dikenal.'),
        };
        flash('success', ['lock' => 'Periode dikunci. Fee dibekukan.', 'unlock' => 'Kunci periode dibuka. Fee dihitung ulang dari tarif.', 'unpaid' => 'Status bayar disimpan.'][$action]);
    } catch (Invalid $e) {
        flash('error', implode(' ', error_msgs($e->errors)));
    }
    redirect('/rekap', array_filter(['period' => $period, 'view' => input('view'), 'tutor_id' => input('tutor_id'), 'program_id' => input('program_id'), 'flag' => input('flag')]));
}

$f = ['tutor_id' => input_int('tutor_id'), 'program_id' => input_int('program_id'), 'flag' => input('flag'), 'q' => trim(input('q'))];
$where = ' WHERE a.period = ?';
$args = [$period];
if ($f['tutor_id']) {
    $where .= ' AND a.tutor_id = ?';
    $args[] = $f['tutor_id'];
}
if ($f['program_id']) {
    $where .= ' AND a.program_id = ?';
    $args[] = $f['program_id'];
}
if ($f['q'] !== '') {
    $where .= ' AND c.name LIKE ?';
    $args[] = '%' . $f['q'] . '%';
}
$atts = with_fees(rows(ATT_SELECT . $where . ' ORDER BY u.name, a.date, c.name, a.meeting_no', $args));
$FLAGS = [
    'pengganti' => ['Pengganti', fn ($a) => $a['replaced_tutor_id'] !== null],
    'telat' => ['Telat', fn ($a) => (bool) $a['is_late']],
    'extra' => ['Di luar paket', fn ($a) => (bool) $a['is_extra']],
    'unpaid' => ['Tidak dibayar', fn ($a) => $a['pay_status'] === 'unpaid'],
    'salaried' => ['Gaji tetap', fn ($a) => $a['pay_status'] === 'salaried'],
    'manual' => ['Fee manual', fn ($a) => $a['fee_override'] !== null && $a['pay_status'] === 'paid'],
    'no_rate' => ['Tarif belum diisi', fn ($a) => $a['pay_status'] === 'no_rate'],
];
$flagCounts = array_map(fn ($def) => count(array_filter($atts, $def[1])), $FLAGS);
if (isset($FLAGS[$f['flag']])) {
    $atts = array_values(array_filter($atts, $FLAGS[$f['flag']][1]));
}

if (input('export') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rekap-absen-' . $period . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel membaca UTF-8
    $cell = fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;
    fputcsv($out, ['Tanggal pertemuan', 'Kelas', 'Pertemuan ke', 'Jenis kelas', 'Program', 'Nama tutor', 'Menggantikan', 'Status bayar', 'Fee', 'Fee manual', 'Telat', 'Di luar paket', 'Alasan tidak dibayar', 'Materi', 'Siswa hadir', 'Diisi pada'], ';');
    foreach ($atts as $a) {
        fputcsv($out, array_map($cell, [$a['date'], $a['class_name'], $a['meeting_no'], class_types()[$a['class_type']]['label'] ?? $a['class_type'], $a['program_name'], $a['tutor_name'], $a['replaced_name'] ?? '',
            PAY_LABEL[$a['pay_status']], (int) $a['fee'], $a['fee_override'] !== null ? 'Ya' : '', $a['is_late'] ? 'Ya' : '', $a['is_extra'] ? 'Ya' : '', $a['unpaid_reason'] ?? '', $a['material'] ?? '', $a['present_count'] . '/' . $a['student_count'], $a['created_at']]), ';');
    }
    exit;
}

$known = array_column(rows('SELECT DISTINCT period FROM attendances UNION SELECT period FROM payroll_periods'), 'period');
$periods = [];
for ($i = -1; $i < 12; $i++) {
    $periods[] = date('Y-m', strtotime(period_of(today()) . "-01 -$i month"));
}
$periods = array_unique(array_merge($periods, $known, [$period]));
rsort($periods);
$lockRow = row('SELECT pp.*, u.name FROM payroll_periods pp JOIN users u ON u.id = pp.locked_by WHERE pp.period = ?', [$period]);

render('rekap', [
    'title' => 'Rekap gaji',
    'period' => $period,
    'periods' => $periods,
    'f' => $f,
    'tab' => input('view') === 'detail' ? 'detail' : 'ringkasan',
    'atts' => $atts,
    'summary' => rekap_summary($atts),
    'FLAGS' => $FLAGS,
    'flagCounts' => $flagCounts,
    'lockRow' => $lockRow,
    'canLock' => today() >= period_range($period)[1],
    'tutors' => tutor_options(false),
    'programs' => rows('SELECT id, code, name FROM programs ORDER BY name'),
]);
