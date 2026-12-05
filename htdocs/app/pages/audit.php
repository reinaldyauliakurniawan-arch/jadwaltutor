<?php
defined('APP') || exit;
$user = current_user();

$f = [
    'from' => is_date(input('from')) ? input('from') : '',
    'to' => is_date(input('to')) ? input('to') : '',
    'actor' => input_int('actor'),
    'tutor' => input_int('tutor'),
    'entity' => input('entity'),
    'action' => input('action'),
];
$where = ' WHERE 1 = 1';
$params = [];
if (!is_admin()) {
    // Tutor hanya melihat entri yang menyangkut dirinya.
    $where .= ' AND (subject_tutor_id = ? OR user_id = ?)';
    array_push($params, $user['tutor_id'], $user['id']);
}
foreach ([['from', 'created_at >= ?', fn ($v) => "$v 00:00:00"], ['to', 'created_at <= ?', fn ($v) => "$v 23:59:59.999"], ['actor', 'user_id = ?', null], ['tutor', 'subject_tutor_id = ?', null], ['entity', 'entity_type = ?', null], ['action', 'action = ?', null]] as [$k, $sql, $map]) {
    if ($f[$k] !== '' && $f[$k] !== null) {
        $where .= " AND $sql";
        $params[] = $map ? $map($f[$k]) : $f[$k];
    }
}

if (input('csv') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="audit-log-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['id', 'waktu', 'pelaku', 'peran', 'aksi', 'entitas', 'id entitas', 'tutor terdampak', 'ringkasan', 'perubahan', 'ip']);
    $st = q("SELECT * FROM audit_logs$where ORDER BY id DESC", $params);
    while ($r = $st->fetch()) {
        // Netralkan formula spreadsheet (=, +, -, @) di kolom teks bebas.
        $safe = fn ($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v;
        fputcsv($out, [$r['id'], $r['created_at'], $safe($r['user_name']), $r['user_role'], $r['action'], $r['entity_type'], $r['entity_id'], $r['subject_tutor_id'], $safe($r['summary']), $safe($r['changes']), $r['ip']]);
    }
    exit;
}

$verify = null;
if (is_admin() && input('verify') === '1') {
    $verify = audit_verify();
}

$page = max(1, input_int('page') ?? 1);
$total = (int) val("SELECT COUNT(*) FROM audit_logs$where", $params);
$items = rows("SELECT * FROM audit_logs$where ORDER BY id DESC LIMIT 50 OFFSET " . (($page - 1) * 50), $params);

render('audit', [
    'title' => is_admin() ? 'Audit log' : 'Riwayat perubahan',
    'f' => $f,
    'items' => $items,
    'page' => $page,
    'pages' => max(1, (int) ceil($total / 50)),
    'total' => $total,
    'verify' => $verify,
    'actors' => is_admin() ? rows('SELECT id, name FROM users ORDER BY name') : [],
    'tutors' => is_admin() ? tutor_options(false) : [],
    'entities' => is_admin() ? array_column(rows('SELECT DISTINCT entity_type FROM audit_logs ORDER BY entity_type'), 'entity_type') : [],
    'actions' => is_admin() ? array_column(rows('SELECT DISTINCT action FROM audit_logs ORDER BY action'), 'action') : [],
]);
