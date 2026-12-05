<?php
// Migrasi dari "SISTEM JADWAL TERPADU.xlsx" ke database app. MENGHAPUS SEMUA DATA LAMA.
// Pakai: php tools/import_excel.php "source/SISTEM JADWAL TERPADU.xlsx" [--yes]
// Kredensial DB dari htdocs/config.php. Laporan ditulis ke docs/LAPORAN_MIGRASI.md.

define('APP', true);
require __DIR__ . '/../htdocs/app/bootstrap.php';

const ADMIN_PASSWORD = 'admin123';
const TUTOR_PASSWORD = 'tutor123';
const SKIP_TUTOR_ROWS = ['tutor', 'shine']; // baris contoh/duplikat di akhir sheet Jadwal Utama
const DAY_SHEETS = ['MONDAY' => 'Senin', 'TUESDAY' => 'Selasa', 'WEDNESDAY' => 'Rabu', 'THURSDAY' => 'Kamis', 'FRIDAY' => 'Jumat', 'SATURDAY' => 'Sabtu'];
const ROOMS = [
    'harvard' => ['Harvard', 'physical'], 'stanford' => ['Stanford', 'physical'], 'cambridge' => ['Cambridge', 'physical'],
    'queensland' => ['Queensland', 'physical'], 'sydney' => ['Sydney', 'physical'], 'melbourne' => ['Melbourne', 'physical'],
    'boston (urgent only)' => ['Boston (urgent only)', 'physical'], 'other class' => ['Other class', 'offsite'], 'other class/online' => ['Other class', 'offsite'],
];

$file = $argv[1] ?? '';
if (!is_file($file)) {
    exit("File tidak ditemukan: $file\n");
}
if (!in_array('--yes', $argv, true)) {
    echo 'Database ' . DB_NAME . ' di ' . DB_HOST . " akan DIKOSONGKAN lalu diisi dari Excel. Ketik YA untuk lanjut: ";
    if (trim(fgets(STDIN)) !== 'YA') {
        exit("Dibatalkan.\n");
    }
}

/** Baca sheet xlsx menjadi [nomorBaris => [kolom => nilai]]. */
function read_sheets(string $file): array
{
    $z = new ZipArchive();
    $z->open($file) === true || exit("Tidak bisa membuka xlsx.\n");
    $shared = [];
    if (($x = $z->getFromName('xl/sharedStrings.xml')) !== false) {
        foreach (simplexml_load_string($x)->si as $si) {
            $t = isset($si->t) ? (string) $si->t : '';
            foreach ($si->r as $r) {
                $t .= (string) $r->t;
            }
            $shared[] = $t;
        }
    }
    $rels = [];
    foreach (simplexml_load_string($z->getFromName('xl/_rels/workbook.xml.rels'))->Relationship as $r) {
        $rels[(string) $r['Id']] = 'xl/' . ltrim(str_replace('/xl/', '', (string) $r['Target']), '/');
    }
    $out = [];
    foreach (simplexml_load_string($z->getFromName('xl/workbook.xml'))->sheets->sheet as $s) {
        $rid = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        $rows = [];
        foreach (simplexml_load_string($z->getFromName($rels[$rid]))->sheetData->row as $row) {
            foreach ($row->c as $c) {
                $v = (string) $c->v;
                $t = (string) $c['t'];
                $v = $t === 's' ? ($shared[(int) $v] ?? '') : ($t === 'inlineStr' ? (string) $c->is->t : $v);
                if (trim($v) !== '') {
                    $rows[(int) $row['r']][preg_replace('/\d+/', '', (string) $c['r'])] = trim(preg_replace('/\s+/', ' ', $v));
                }
            }
        }
        $out[(string) $s['name']] = $rows;
    }
    return $out;
}

function col_index(string $col): int
{
    $n = 0;
    foreach (str_split($col) as $ch) {
        $n = $n * 26 + ord($ch) - 64;
    }
    return $n - 1;
}

function key_of(string $s): string
{
    return mb_strtolower(trim(preg_replace('/\s+/', ' ', rtrim($s, "'"))));
}

function nice_name(string $s): string
{
    $s = trim(rtrim($s, "'"));
    return $s === mb_strtolower($s) ? mb_convert_case($s, MB_CASE_TITLE) : $s;
}

$sheets = read_sheets($file);
$report = ['skipped' => [], 'conflicts' => [], 'notes' => [], 'postpone' => [], 'similar' => [], 'odd' => []];

// ---------------------------------------------------------------- 1. Baca tutor & availability
$tutors = [];
foreach ($sheets['Jadwal Utama'] as $r => $cells) {
    if ($r < 3 || empty($cells['A'])) {
        continue;
    }
    $name = $cells['A'];
    if (in_array(key_of($name), SKIP_TUTOR_ROWS, true)) {
        $report['skipped'][] = "Baris $r Jadwal Utama \"$name\" (baris contoh/duplikat) tidak diimpor.";
        continue;
    }
    $avail = [];
    foreach ($cells as $col => $v) {
        $i = col_index($col) - 2; // kolom C = Senin slot 1
        if ($i < 0 || $i >= 36) {
            continue;
        }
        $status = str_starts_with(strtoupper($v), 'GA BISA') ? 'not_available'
            : (preg_match('/^(BISA|NGAJAR|ONLINE)/i', $v) ? 'available' : null);
        if ($status) {
            $avail[DAYS[intdiv($i, 6)] . '|' . STANDARD_SLOTS[$i % 6]] = $status;
        }
    }
    $tutors[key_of($name)] = ['name' => $name, 'pref' => $cells['B'] ?? null, 'avail' => $avail];
}

// ---------------------------------------------------------------- 2. Baca jadwal per hari
$entries = [];
foreach (DAY_SHEETS as $sheet => $day) {
    $room = null;
    foreach ($sheets[$sheet] as $r => $c) {
        if (($c['B'] ?? '') === 'time') {
            $room = ROOMS[key_of($c['A'] ?? '')] ?? null;
            if (!$room) {
                $report['skipped'][] = "$sheet baris $r: ruangan \"" . ($c['A'] ?? '') . '" tidak dikenal.';
            }
            continue;
        }
        if (empty($c['C']) || !$room) {
            continue;
        }
        $tb = norm_slot($c['B'] ?? '');
        if (!in_array($tb, STANDARD_SLOTS, true)) {
            $report['skipped'][] = "$sheet baris $r: slot \"{$c['B']}\" tidak dikenal.";
            continue;
        }
        if (!isset($tutors[key_of($c['C'])])) {
            $report['skipped'][] = "$sheet baris $r: tutor \"{$c['C']}\" tidak ada di Jadwal Utama.";
            continue;
        }
        $entries[] = ['day' => $day, 'room' => $room[0], 'tb' => $tb, 'tutor' => key_of($c['C']), 'student' => $c['D'] ?? '(tanpa nama)',
            'jenis' => strtolower($c['F'] ?? ''), 'status' => $c['G'] ?? '', 'note' => $c['H'] ?? '', 'ref' => "$sheet baris $r"];
    }
}

// ---------------------------------------------------------------- 3. Kelompokkan jadi kelas (tutor + siswa/label)
$classes = [];
foreach ($entries as $e) {
    $group = $e['jenis'] === 'reguler';
    $label = $group ? trim(preg_replace('/\s+class$/i', '', $e['student'])) : $e['student'];
    $key = $e['tutor'] . '|' . key_of($label);
    $classes[$key] ??= ['tutor' => $e['tutor'], 'label' => $label, 'group' => false, 'online' => false, 'rows' => [], 'notes' => []];
    $classes[$key]['group'] = $classes[$key]['group'] || $group;
    $classes[$key]['online'] = $classes[$key]['online'] || $e['jenis'] === 'online';
    $dup = array_filter($classes[$key]['rows'], fn ($x) => $x['day'] === $e['day'] && $x['tb'] === $e['tb']);
    if ($dup) {
        $report['conflicts'][] = "{$e['ref']}: kelas \"$label\" ({$tutors[$e['tutor']]['name']}) tercatat dua kali di {$e['day']} {$e['tb']} (" . reset($dup)['room'] . " & {$e['room']}); hanya " . reset($dup)['room'] . ' yang diimpor.';
        continue;
    }
    $classes[$key]['rows'][] = $e;
    if ($e['note'] !== '') {
        $classes[$key]['notes'][] = "{$e['day']} {$e['tb']}: {$e['note']}";
    }
    if (stripos($e['status'], 'postpone') !== false) {
        $report['postpone'][] = "{$e['ref']}: \"{$e['student']}\" ({$tutors[$e['tutor']]['name']}) {$e['day']} {$e['tb']} berstatus Postpone di Excel (pengecualian minggu itu saja, tidak diimpor sebagai Postpone).";
    }
}

// Bentrok tutor/ruangan (tetap diimpor, dilaporkan)
$byTutor = $byRoom = [];
foreach ($classes as $c) {
    foreach ($c['rows'] as $e) {
        $byTutor["{$e['tutor']}|{$e['day']}|{$e['tb']}"][] = "{$c['label']} di {$e['room']}";
        $byRoom["{$e['room']}|{$e['day']}|{$e['tb']}"][] = "{$c['label']} ({$tutors[$e['tutor']]['name']})";
    }
}
foreach ($byTutor as $k => $v) {
    if (count($v) > 1) {
        [$t, $d, $tb] = explode('|', $k);
        $report['conflicts'][] = "Tutor {$tutors[$t]['name']} mengajar dua kelas di $d $tb: " . implode(', ', $v) . '.';
    }
}
foreach ($byRoom as $k => $v) {
    [$room, $d, $tb] = explode('|', $k);
    if (count($v) > 1 && $room !== 'Other class') {
        $report['conflicts'][] = "Ruang $room dipakai dua kelas di $d $tb: " . implode(', ', $v) . '.';
    }
}

// ---------------------------------------------------------------- 4. Kosongkan DB & isi ulang
$db = db();
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (array_column(rows('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()'), 't') as $t) {
    if ($t !== 'migrations') {
        $db->exec("TRUNCATE TABLE `$t`");
    }
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');
// Pastikan migrasi 001 (kolom boleh kosong) sudah berlaku.
if (val("SELECT IS_NULLABLE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'students' AND column_name = 'gender'") === 'NO') {
    foreach (preg_split('/;\s*$/m', file_get_contents(APP_DIR . '/sql/migrations/001_profil_boleh_kosong.sql')) as $stmt) {
        if (trim(preg_replace('/^--.*$/m', '', $stmt)) !== '') {
            $db->exec($stmt);
        }
    }
}
$db->exec("INSERT IGNORE INTO migrations (filename) VALUES ('001_profil_boleh_kosong.sql')");

tx(function () use ($tutors, $classes, &$report) {
    $now = date('Y-m-d H:i:s');
    $start = week_start(today());

    // Master: slot standar, jenis kelas, program, ruangan dari Excel.
    foreach (STANDARD_SLOTS as $i => $tb) {
        insert('time_blocks', ['time_block' => $tb, 'is_standard' => 1, 'sort_order' => $i + 1]);
    }
    foreach ([['private', 'P', 'Private'], ['semi-private', 'SP', 'Semi-private'], ['group', 'G', 'Group']] as [$v, $code, $label]) {
        insert('class_types', ['value' => $v, 'code' => $code, 'label' => $label]);
    }
    foreach ([['IELTS', 'IELTS'], ['TOEFL', 'TOEFL'], ['GE', 'General English']] as [$code, $name]) {
        insert('programs', ['code' => $code, 'name' => $name]);
    }
    $tbd = insert('programs', ['code' => 'TBD', 'name' => 'Belum ditentukan']);
    $rooms = [];
    foreach (ROOMS as [$name, $kind]) {
        $rooms[$name] ??= insert('classrooms', ['name' => $name, 'capacity' => 6, 'kind' => $kind]);
    }

    $adminId = insert('users', ['name' => 'Admin', 'username' => 'admin', 'password' => password_hash(ADMIN_PASSWORD, PASSWORD_DEFAULT), 'role' => 'admin', 'must_change_password' => 0]);
    audit_actor(['id' => $adminId, 'name' => 'Admin', 'role' => 'admin', 'tutor_id' => null]);

    // Tutor + akun + availability.
    $tutorHash = password_hash(TUTOR_PASSWORD, PASSWORD_DEFAULT);
    $usernames = [];
    $tutorIds = [];
    foreach ($tutors as $key => $t) {
        $parts = preg_split('/\s+/', preg_replace('/[^a-z0-9 ]/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $t['name']))));
        $u = $parts[0];
        for ($i = 1; isset($usernames[$u]) || strlen($u) < 3; $i++) {
            $u = isset($parts[$i]) ? $u . '.' . $parts[$i] : $parts[0] . $i;
        }
        $usernames[$u] = true;
        $uid = insert('users', ['name' => $t['name'], 'username' => $u, 'password' => $tutorHash, 'role' => 'tutor', 'must_change_password' => 0]);
        $tid = insert('tutors', ['user_id' => $uid, 'gender' => null, 'preference_notes' => $t['pref'] ? 'Dari Excel (preferensi selain EDC): ' . $t['pref'] : null]);
        $tutorIds[$key] = $tid;
        foreach ($t['avail'] as $cell => $status) {
            [$day, $tb] = explode('|', $cell);
            insert('tutor_availability', ['tutor_id' => $tid, 'day' => $day, 'time_block' => $tb, 'status' => $status, 'valid_from' => $now, 'created_by' => $adminId]);
        }
        $tutors[$key]['username'] = $u;
    }

    // Siswa (unik tanpa beda huruf besar/kecil) + kelas + jadwal.
    $students = [];
    $studentId = function (string $name) use (&$students) {
        $k = key_of($name);
        return $students[$k] ??= ['id' => insert('students', ['name' => mb_substr(nice_name($name), 0, 100), 'gender' => null, 'education_level' => null]), 'name' => nice_name($name)];
    };
    $names = [];
    foreach ($classes as $c) {
        $tutorName = $tutors[$c['tutor']]['name'];
        if ($c['group']) {
            $ids = [$studentId($c['label'] . ' (grup)')['id']];
            $type = 'group';
        } else {
            $parts = array_values(array_filter(array_map('trim', preg_split('/\s*(?:,|&|\bdan\b)\s*/i', $c['label']))));
            $ids = array_values(array_unique(array_map(fn ($p) => $studentId($p)['id'], $parts)));
            $type = count($ids) === 1 ? 'private' : (count($ids) <= 3 ? 'semi-private' : 'group');
            if (str_contains($c['label'], ' - ') || preg_match('/\bdkk\b/i', $c['label'])) {
                $report['odd'][] = "Nama siswa \"{$c['label']}\" ($tutorName) diimpor apa adanya; cek apakah ini nama siswa sebenarnya.";
            }
        }
        $base = mb_substr(nice_name($c['label']) . ' - ' . explode(' ', $tutorName)[0], 0, 95);
        $name = $base;
        for ($i = 2; isset($names[mb_strtolower($name)]); $i++) {
            $name = "$base $i";
        }
        $names[mb_strtolower($name)] = true;
        $notes = array_merge($c['online'] ? ['Kelas online (dari Excel).'] : [], $c['group'] ? ['Siswa asli belum diisi; siswa penanda "' . $c['label'] . ' (grup)".'] : [], $c['notes']);
        $cid = insert('class_sessions', [
            'name' => $name, 'program_id' => $tbd, 'class_type' => $type, 'start_date' => $start,
            'cell_label' => $c['group'] ? mb_substr($c['label'], 0, 20) : null, 'notes' => $notes ? implode("\n", $notes) : null, 'created_by' => audit_actor()['id'],
        ]);
        foreach ($ids as $sid) {
            insert('class_session_student', ['class_session_id' => $cid, 'student_id' => $sid]);
        }
        foreach ($c['rows'] as $e) {
            insert('schedules', ['class_session_id' => $cid, 'classroom_id' => $rooms[$e['room']], 'day' => $e['day'], 'time_block' => $e['tb'], 'tutor_id' => $tutorIds[$c['tutor']], 'valid_from' => $start]);
        }
        sync_class_tutors($cid);
    }

    // Nama siswa yang mirip (kemungkinan orang yang sama, beda ejaan).
    $list = array_values($students);
    for ($i = 0; $i < count($list); $i++) {
        for ($j = $i + 1; $j < count($list); $j++) {
            $a = mb_strtolower($list[$i]['name']);
            $b = mb_strtolower($list[$j]['name']);
            $len = min(strlen($a), strlen($b));
            $d = levenshtein($a, $b);
            // Mirip = beda 1 huruf, atau beda 2 huruf dengan awal & akhir sama (Noval/Nauval), atau salah satu awalan yang lain (Rizky/Rizky Cipta).
            $similar = ($len >= 5 && ($d === 1 || ($d === 2 && $a[0] === $b[0] && substr($a, -1) === substr($b, -1))))
                || str_starts_with($a, $b . ' ') || str_starts_with($b, $a . ' ');
            if ($similar && !str_contains($a, '(grup)')) {
                $report['similar'][] = "\"{$list[$i]['name']}\" dan \"{$list[$j]['name']}\"";
            }
        }
    }

    $summary = sprintf('Migrasi dari Excel: %d tutor, %d siswa, %d kelas, %d ruangan (data lama dihapus)', count($tutors), count($students), count($classes), count(array_unique(array_column(ROOMS, 0))));
    audit('import', 'database', null, $summary, null, ['tutors' => count($tutors), 'students' => count($students), 'classes' => count($classes)], null);
    $report['summary'] = $summary;
    $report['users'] = array_map(fn ($t) => "| {$t['name']} | `{$t['username']}` |", $tutors);
});

// ---------------------------------------------------------------- 5. Laporan
$md = "# Laporan migrasi Excel → Tutor Hub\n\n" . date('j M Y H:i') . " · sumber: `" . basename($file) . "`\n\n**{$report['summary']}.**\n\n"
    . "Password awal: admin `admin` / `" . ADMIN_PASSWORD . "`, semua tutor `" . TUTOR_PASSWORD . "` (ganti setelah go-live). Kelas mulai berlaku " . fmt_date(week_start(today())) . ".\n\n"
    . "## Perlu dilengkapi admin\n\n- Gender semua tutor dan siswa, serta jenjang siswa: **Belum diisi** (tidak ada di Excel).\n"
    . "- Program semua kelas: **TBD (Belum ditentukan)**; ganti lewat data kelas.\n- Kelas reguler memakai siswa penanda \"<label> (grup)\"; ganti dengan siswa asli lewat Kelas → Ubah siswa.\n"
    . "- Kapasitas ruangan diisi 6 (tebakan); sesuaikan di Master data.\n- Catatan preferensi tutor dari kolom PREFERENCES masuk ke catatan bebas; preferensi program belum diisi.\n";
foreach (['conflicts' => 'Bentrok (diimpor apa adanya, mohon dibereskan)', 'postpone' => 'Status Postpone di Excel', 'similar' => 'Nama siswa mirip (mungkin orang yang sama)', 'odd' => 'Nama siswa yang perlu dicek', 'skipped' => 'Tidak diimpor'] as $k => $title) {
    if ($report[$k]) {
        $md .= "\n## $title\n\n" . implode("\n", array_map(fn ($l) => "- $l", array_unique($report[$k]))) . "\n";
    }
}
$md .= "\n## Akun tutor\n\n| Nama | Username |\n| --- | --- |\n" . implode("\n", $report['users']) . "\n";
file_put_contents(__DIR__ . '/../docs/LAPORAN_MIGRASI.md', $md);
echo $report['summary'], "\nLaporan: docs/LAPORAN_MIGRASI.md\n";
