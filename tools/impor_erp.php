<?php
// Rencana impor program, tarif tutor, dan tutor gaji tetap dari database ERP (erpjsv2) lokal.
// Pakai: php tools/impor_erp.php [host] [user] [pass] > source/rencana_erp.json
// Unggah hasilnya di Master data → Impor spreadsheet → Impor tarif ERP. Tarif 0 di ERP = tidak mengajar program itu (dilewati).

const ERP_TO_EXISTING = ['EDC Regular' => 'EDC', 'Speedy English' => 'SPD', 'B2B Class' => 'B2B']; // program ERP yang sudah ada di schedulejs
const ERP_TUTOR_ALIAS = [ // nama ERP => users.name di schedulejs (yang tidak tercantum: dicari dengan nama yang sama persis)
    'Sandrina Wahyuning Dias' => 'Sandrina WD', 'Dewi Indah Purnama Sari' => 'Dewi Indah', 'Ayu Martiana Septias' => 'Ayu Tyas',
    'Chiara Adellia Chantika' => 'Chiara', 'Nadia Putri Partussia' => 'Nadia Partussia', 'Dian Chesa Khatami' => 'Dian Chesa',
    'Rasyiq Zahi Nugraha' => 'Rasyiq Zahi', 'Fifi Afiyah Ramadita Hermawan' => 'Fifi Afiyah', 'Ali Yaasin' => 'Ali Yasin',
    'Dhanissa Alifia Indrawan' => 'Dhanissa Indrawan', 'Qorrie Aina' => 'Qorie', 'Rafayfa Chayyira Meysun' => 'Rafayfa Chayyira',
    'Kisti Tri Yanti' => 'Kisti Tri yanti', 'Hasyika Nabilla Maharani' => 'Hasyika', 'Lathifa Puan Azizah' => 'Lathifa Puan',
    'Maharani Wahyu Tantri' => 'Maharani Tantri', 'Sabrina Octariani' => 'Sabrina', 'Sugesti Aprilia' => 'Gesti',
    'Tiara Ika Putri Christianingrum' => 'Tiara (Rara)',
];

/** Kode program pendek dari nama paket ERP, mis. "ESP IELTS Plus 2 Person" -> "IELP2". */
function erp_code(string $name): string
{
    $n = strtolower($name);
    $people = preg_match('/(\d+) person/', $n, $m) ? $m[1] : '';
    $tier = match (true) {
        str_contains($n, 'premium') => 'PR', str_contains($n, 'plus') => 'P', str_contains($n, 'flash') => 'F', default => '',
    };
    $base = match (true) {
        str_starts_with($n, 'vip') => 'VIP' . (str_contains($n, 'ielts') ? 'IE' : (str_contains($n, 'scholar') ? 'SCH' : '')),
        str_contains($n, 'ielts') => 'IEL',
        str_starts_with($n, 'esp online') => 'ESPON',
        str_starts_with($n, 'esp') => 'ESP',
        str_starts_with($n, 'scholarship') => 'SCH',
        str_starts_with($n, 'student exchange') => 'SEP' . (str_contains($n, 'online') ? 'ON' : 'OFF'),
        str_starts_with($n, 'edc reguler 5') => 'EDC5B',
        str_starts_with($n, 'edc elementary') => 'EDCEL',
        str_starts_with($n, 'edc pre') => 'EDCPI',
        str_starts_with($n, 'edc intermediate') => 'EDCIN',
        str_starts_with($n, 'edc advance') => 'EDCADV',
        str_starts_with($n, 'speaking express') => 'SPX',
        str_starts_with($n, 'speaking ala') => 'SPALC',
        str_starts_with($n, 'collaborative') => 'COLLAB',
        str_starts_with($n, 'jgts') => 'JGTS',
        str_starts_with($n, 'proofread') => 'PROOF',
        $n === 'jhs' => 'JHS',
        default => strtoupper(preg_replace('/[^a-z0-9]/', '', implode('', array_map(fn ($w) => $w[0], preg_split('/\s+/', $n))))),
    };
    $meetings = preg_match('/(\d+) pertemuan/', $n, $m) ? $m[1] : '';
    return substr($base . $tier . $meetings . ($meetings !== '' && $people === '1' ? '' : $people), 0, 10);
}

$pdo = new PDO('mysql:host=' . ($argv[1] ?? '127.0.0.1') . ';dbname=erpjsv2;charset=utf8mb4', $argv[2] ?? 'root', $argv[3] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
// Program yang dipakai di tarif (data uji tanpa tarif seperti "nulla impedit" ikut tersaring).
$programs = $pdo->query('SELECT p.id, p.name, p.total_meetings FROM programs p WHERE EXISTS (SELECT 1 FROM tutor_rates r WHERE r.program_id = p.id AND r.rate > 0) ORDER BY p.id')->fetchAll();
$codes = [];
$out = ['programs' => [], 'rates' => [], 'salaried' => []];
foreach ($programs as $p) {
    $code = ERP_TO_EXISTING[$p['name']] ?? erp_code($p['name']);
    for ($i = 2; isset($codes[$code]); $i++) {
        $code = substr(erp_code($p['name']), 0, 9) . $i; // nama ERP dobel (mis. Student Exchange 12x & 24x)
    }
    $codes[$code] = $p['id'];
    $out['programs'][] = ['code' => $code, 'name' => mb_substr($p['name'] . (in_array($p['name'], array_column($programs, 'name')) && count(array_keys(array_column($programs, 'name'), $p['name'])) > 1 ? " {$p['total_meetings']}x" : ''), 0, 100), 'existing' => isset(ERP_TO_EXISTING[$p['name']])];
}
$codeOf = array_flip($codes);
foreach ($pdo->query('SELECT u.name AS tutor, r.program_id, r.rate FROM tutor_rates r JOIN tutors t ON t.id = r.tutor_id JOIN users u ON u.id = t.user_id WHERE r.rate > 0 ORDER BY u.name, r.program_id') as $r) {
    if (isset($codeOf[$r['program_id']])) {
        $out['rates'][] = ['tutor' => ERP_TUTOR_ALIAS[$r['tutor']] ?? $r['tutor'], 'program' => $codeOf[$r['program_id']], 'rate' => (int) $r['rate']];
    }
}
foreach ($pdo->query("SELECT u.name, t.salaried_since, t.salaried_until FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.employment_type = 'permanent'") as $t) {
    $out['salaried'][] = ['tutor' => ERP_TUTOR_ALIAS[$t['name']] ?? $t['name'], 'since' => $t['salaried_since'], 'until' => $t['salaried_until']];
}
fwrite(STDERR, count($out['programs']) . ' program, ' . count($out['rates']) . ' tarif, ' . count($out['salaried']) . " gaji tetap\n");
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
