<?php
defined('APP') || exit;
$user = current_user();
$tid = input_int('tutor_id');
$pending = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = input('action');
    try {
        if ($action === 'pay_type') {
            $warn = save_pay_type($user, $tid ?? 0, input('pay_type'), input('salaried_since'), input('salaried_until'));
            $warn ? flash('warn', 'Jenis tutor disimpan. ' . $warn) : flash('success', 'Jenis tutor disimpan.');
            redirect('/tarif', ['tutor_id' => $tid]);
        }
        if ($action === 'rate') {
            $pid = input_int('program_id') ?? 0;
            $rate = input('rate');
            $from = input('valid_from');
            $value = (float) str_replace(['.', ' ', 'Rp'], '', $rate);
            // Tarif mundur yang mengubah pertemuan di periode terbuka: tampilkan dampaknya dulu, simpan setelah dikonfirmasi.
            if (input('confirm') !== '1' && is_date($from) && $from <= today()) {
                [$n, $delta] = rate_change_impact($tid ?? 0, $pid, $value, $from);
                if ($n > 0 && abs($delta) > 0.001) {
                    $pending = ['program_id' => $pid, 'rate' => $rate, 'valid_from' => $from, 'n' => $n, 'delta' => $delta];
                }
            }
            if (!$pending) {
                save_rate($user, $tid ?? 0, $pid, $rate, $from);
                flash('success', 'Tarif disimpan.');
                redirect('/tarif', ['tutor_id' => $tid]);
            }
        }
    } catch (Invalid $e) {
        flash('error', implode(' ', error_msgs($e->errors)));
        redirect('/tarif', ['tutor_id' => $tid]);
    }
}

$tutors = rows("SELECT t.id, u.name, t.status, t.pay_type, t.salaried_since, t.salaried_until,
    (SELECT COUNT(DISTINCT r.program_id) FROM tutor_rates r WHERE r.tutor_id = t.id) AS rate_count
    FROM tutors t JOIN users u ON u.id = t.user_id ORDER BY t.status, u.name");
$tutor = $tid ? (array_values(array_filter($tutors, fn ($t) => (int) $t['id'] === $tid))[0] ?? abort(404)) : null;

$programs = [];
$history = [];
if ($tutor) {
    $rates = load_rates([$tid])[$tid] ?? [];
    $today = today();
    foreach (rows('SELECT id, code, name, is_active FROM programs ORDER BY is_active DESC, name') as $p) {
        $list = $rates[$p['id']] ?? [];
        $current = $nextChange = null;
        foreach ($list as $r) {
            if ($r['valid_from'] <= $today) {
                $current = $r;
            } elseif (!$nextChange) {
                $nextChange = $r;
            }
        }
        if ($p['is_active'] || $list) {
            $programs[] = $p + ['current' => $current, 'next' => $nextChange];
        }
    }
    $history = rows('SELECT r.*, p.code, u.name AS creator FROM tutor_rates r JOIN programs p ON p.id = r.program_id LEFT JOIN users u ON u.id = r.created_by
        WHERE r.tutor_id = ? ORDER BY r.created_at DESC, r.id DESC LIMIT 50', [$tid]);
}

render('tarif', [
    'title' => $tutor ? 'Tarif · ' . $tutor['name'] : 'Tarif tutor',
    'tutors' => $tutors,
    'tutor' => $tutor,
    'programs' => $programs,
    'history' => $history,
    'pending' => $pending,
    'programNames' => array_column(rows('SELECT id, name FROM programs'), 'name', 'id'),
]);
