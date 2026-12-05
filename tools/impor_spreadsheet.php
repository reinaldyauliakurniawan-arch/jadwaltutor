<?php
// Bangun rencana impor absensi spreadsheet (Absen Private/Reguler/B2B + tab Log) untuk halaman Master data → Impor spreadsheet.
// Pakai: php -d memory_limit=3G tools/impor_spreadsheet.php source > source/rencana_impor.json
// Folder source/ berisi data siswa dan pemetaan_tab_kelas.txt (tab | id kelas, "a+b" digabung, BARU, BARU AKTIF, LEWATI): jangan di-commit. Pencocokan ke database dilakukan di server saat impor.

const GO_LIVE_PERIOD_START = '2026-11-26'; // awal periode gaji pertama di aplikasi ('2026-12')
const STALE_BEFORE = '2026-10-26';         // tanpa tanda tangan sejak tanggal ini = kelas lama
const SKIP_SHEETS = '/^(DO NOT EDIT THIS|Daftar nama tutor.*|\d+|Private Ala Carte)$/i';
const TUTOR_ALIAS = [ // nama di spreadsheet => users.name di schedulejs
    'Daka Ramadhan' => 'Daka Ramadhan', 'Sandrina Wahyuning Dias' => 'Sandrina WD', 'Sandrina WD' => 'Sandrina WD',
    'Dewi Indah Purnama Sari' => 'Dewi Indah', 'Dewi Indah' => 'Dewi Indah', 'Luftiah Nur Annisa' => 'Luftiah Nur Annisa',
    'Novita Anistiya' => 'Novita Anistiya', 'Ayu Martiana Septias' => 'Ayu Tyas', 'Chiara Adellia Chantika' => 'Chiara', 'Chiara' => 'Chiara',
    'Nadia Putri Partussia' => 'Nadia Partussia', 'Reinaldy Aulia Kurniawan' => 'Reinaldy Aulia Kurniawan', 'Dian Chesa Khatami' => 'Dian Chesa',
    'Raya Febriyan Syaifullah' => 'Raya Febriyan Syaifullah', 'Rasyiq Zahi Nugraha' => 'Rasyiq Zahi', 'Adira Salsabila Kirani' => 'Adira Salsabila Kirani',
    'Adira Salsabila' => 'Adira Salsabila Kirani', 'Fifi Afiyah' => 'Fifi Afiyah', 'Fifi Afiyah Ramadita Hermawan' => 'Fifi Afiyah', 'Ali Yaasin' => 'Ali Yasin',
    'Ali Yasin' => 'Ali Yasin', 'Dhanissa Alifia Indrawan' => 'Dhanissa Indrawan', 'Khanza Az Zahra' => 'Khanza Az Zahra',
    'Salsabila Firdaus' => 'Salsabila Firdaus', 'Salsabila' => 'Salsabila Firdaus', 'Qorrie Aina' => 'Qorie', 'Rafayfa Chayyira Meysun' => 'Rafayfa Chayyira',
    'Nazaha Wafaqrana Azumar' => 'Nazaha Wafaqrana Azumar', 'Ade Bonita' => 'Ade Bonita', 'Azizah Shofura Ramadhani' => 'Azizah Shofura Ramadhani',
    'Muhammad Chairi Farrel' => 'Muhammad Chairi Farrel', 'Tiur Paulina Manik' => 'Tiur Paulina Manik', 'Shine Rahma Dilla' => 'Shine Rahma Dilla',
    'Fadlan Satria' => 'Fadlan Satria', 'Kisti Tri Yanti' => 'Kisti Tri yanti', 'Arif Rahmansyah' => 'Arif Rahmansyah', 'Avika Tio Ananda' => 'Avika Tio Ananda',
    'Rizal Alamsyah' => 'Rizal Alamsyah', 'Heriyanto' => 'Heriyanto',
];
const NEW_TUTORS = [['name' => 'Heriyanto', 'pay_type' => 'guest']];

function xlsx_read(string $file, ?string $only = null): array
{
    $z = new ZipArchive();
    $z->open($file) === true || throw new RuntimeException("Tidak bisa membuka $file");
    $shared = [];
    if (($xml = $z->getFromName('xl/sharedStrings.xml')) !== false) {
        $r = new XMLReader();
        $r->XML($xml);
        $cur = null;
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->name === 'si') {
                $cur = '';
            } elseif ($r->nodeType === XMLReader::ELEMENT && $r->name === 't' && $cur !== null) {
                $cur .= $r->readString();
            } elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->name === 'si') {
                $shared[] = $cur;
                $cur = null;
            }
        }
    }
    $target = [];
    foreach (simplexml_load_string($z->getFromName('xl/_rels/workbook.xml.rels'))->Relationship as $rel) {
        $target[(string) $rel['Id']] = (string) $rel['Target'];
    }
    $out = [];
    foreach (simplexml_load_string($z->getFromName('xl/workbook.xml'))->sheets->sheet as $s) {
        $name = trim((string) $s['name']);
        if ($only !== null && !preg_match($only, $name)) {
            continue;
        }
        $rid = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        $r = new XMLReader();
        $r->XML($z->getFromName('xl/' . ltrim(preg_replace('#^/?xl/#', '', $target[$rid]), '/')));
        $rows = [];
        $ref = $type = $val = null;
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->name === 'c') {
                [$ref, $type, $val] = [$r->isEmptyElement ? null : $r->getAttribute('r'), $r->getAttribute('t'), null];
            } elseif ($r->nodeType === XMLReader::ELEMENT && ($r->name === 'v' || $r->name === 't') && $ref) {
                $val = $r->readString();
            } elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->name === 'c' && $ref) {
                if ($val !== null && $val !== '') {
                    preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
                    $col = 0;
                    foreach (str_split($m[1]) as $ch) {
                        $col = $col * 26 + ord($ch) - 64;
                    }
                    $rows[(int) $m[2] - 1][$col - 1] = match ($type) {
                        's' => $shared[(int) $val] ?? '',
                        'b' => $val === '1' ? 'TRUE' : 'FALSE',
                        default => $val,
                    };
                }
                $ref = null;
            }
        }
        ksort($rows);
        $out[$name] = $rows;
    }
    return $out;
}

/** Serial Excel / "d/m/yyyy" / "d/m/yy" / ISO -> Y-m-d, atau '' kalau tidak terbaca. */
function to_date(string $v): string
{
    $v = trim($v);
    if (is_numeric($v)) {
        return gmdate('Y-m-d', (int) round(((float) $v - 25569) * 86400));
    }
    if (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $v)) {
        return $v;
    }
    if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{2}|\d{4})$#', $v, $m) && checkdate((int) $m[2], (int) $m[1], (int) (strlen($m[3]) === 2 ? "20$m[3]" : $m[3]))) {
        return sprintf('%04d-%02d-%02d', strlen($m[3]) === 2 ? "20$m[3]" : $m[3], $m[2], $m[1]);
    }
    return '';
}

function to_datetime(string $v): string
{
    return is_numeric($v) ? gmdate('Y-m-d H:i:s', (int) round(((float) $v - 25569) * 86400)) : '';
}

function summarize_tab(array $g): array
{
    $cell = fn ($r, $c) => trim((string) ($g[$r][$c] ?? ''));
    $find = function (int $col, string $label) use ($g) {
        foreach ($g as $i => $r) {
            if (trim((string) ($r[$col] ?? '')) === $label) {
                return $i;
            }
        }
        return null;
    };
    [$hr, $dr, $mr, $sr] = [$find(2, 'Nomor Hp'), $find(2, 'Tanggal'), $find(0, 'Material'), $find(0, "Teacher's Sign")];
    $after = function (string $label) use ($g) {
        foreach (array_slice($g, 0, 6, true) as $r) {
            foreach ($r as $i => $v) {
                if (trim((string) $v) === $label) {
                    return array_values(array_filter(array_map(fn ($x) => trim((string) ($r[$x] ?? '')), range($i + 1, $i + 4)), 'strlen'));
                }
            }
        }
        return [];
    };
    $students = [];
    if ($hr !== null && $mr !== null) {
        foreach ($g as $r => $row) {
            // Lewati baris contoh dan teks tempelan (undangan Zoom dsb.) di kolom nama.
            if ($r > $hr && $r < $mr && ($n = $cell($r, 1)) !== '' && !preg_match('/^Dummy\d+$/i', $n) && !preg_match('#https?:|[:•@]|^[^a-z]*$|\#ERROR|^\d|zoom|meeting chat|join (by|instructions)|one tap#i', $n) && mb_strlen($n) <= 60) {
                $students[$r] = preg_replace(['/\s+/', '/[\s,\-]+$/'], [' ', ''], $n);
            }
        }
    }
    $meetings = [];
    if ($hr !== null) {
        foreach ($g[$hr] as $c => $lab) {
            $lab = trim((string) $lab);
            if ($c < 3 || $lab === '' || $lab === 'GSE' || str_starts_with($lab, 'Persentase')) {
                continue;
            }
            $gse = trim((string) ($g[$hr][$c + 1] ?? '')) === 'GSE' ? $c + 1 : null;
            $meetings[] = [
                'col' => $c + 1, // 1-based, sama dengan "--N" di Log
                'label' => $lab,
                'date' => $dr !== null ? $cell($dr, $c) : '',
                'sign' => $sr !== null ? $cell($sr, $c) : '',
                'material' => $mr !== null ? $cell($mr, $c) : '',
                'present' => array_values(array_filter($students, fn ($r) => $cell($r, $c) === 'TRUE', ARRAY_FILTER_USE_KEY)),
                'gse' => $gse ? array_values(array_filter($students, fn ($r) => $cell($r, $gse) === 'TRUE', ARRAY_FILTER_USE_KEY)) : [],
            ];
        }
    }
    return [
        'tutors' => array_values(array_filter(array_slice($after('Tutor :'), 0, 4), fn ($x) => !in_array($x, ['Meetings', 'Purpose:'], true) && !is_numeric($x))),
        'kelas' => $after('Kelas :')[0] ?? '',
        'total' => $after('Meetings')[0] ?? '',
        'students' => array_values(array_unique($students)),
        'meetings' => $meetings,
    ];
}

/**
 * Tanggal yang hari & bulannya tertukar di spreadsheet (8/6 maksudnya 6 Agustus): ditukar kalau tanggal aslinya jauh
 * dari pertemuan di sekitarnya (±2 nomor) sedangkan hasil tukarnya masuk rentang itu.
 */
function fix_swapped_dates(array &$meetings, array &$warn): void
{
    $orig = array_column($meetings, 'date');
    foreach ($meetings as $i => &$m) {
        $near = [];
        foreach ($meetings as $j => $o) {
            if ($j !== $i && $m['no'] !== null && $o['no'] !== null && abs($o['no'] - $m['no']) <= 2) {
                $near[] = $orig[$j];
            }
        }
        if (!$near) {
            continue;
        }
        [$lo, $hi] = [date('Y-m-d', strtotime(min($near) . ' -40 days')), date('Y-m-d', strtotime(max($near) . ' +40 days'))];
        if ($m['date'] >= $lo && $m['date'] <= $hi) {
            continue;
        }
        [$y, $mo, $d] = array_map('intval', explode('-', $m['date']));
        $swap = $d <= 12 && checkdate($d, $mo, $y) ? sprintf('%04d-%02d-%02d', $y, $d, $mo) : '';
        if ($swap !== '' && $swap >= $lo && $swap <= $hi && $swap <= date('Y-m-d')) {
            $warn[] = "pertemuan {$m['no']}: tanggal {$m['date']} diduga tertukar hari/bulan, dipakai $swap";
            $m['date'] = $swap;
        } else {
            $warn[] = "pertemuan {$m['no']}: tanggal {$m['date']} janggal dibanding pertemuan di sekitarnya (" . min($near) . ' s.d. ' . max($near) . '), tetap dipakai';
        }
    }
    unset($m);
}

function program_code(string $file, string $kelas): string
{
    return match (true) {
        str_contains($file, 'B2B') => 'B2B',
        (bool) preg_match('/ielts/i', $kelas) => 'IELTS',
        (bool) preg_match('/toefl/i', $kelas) => 'TOEFL',
        (bool) preg_match('/^sch/i', $kelas) => 'SCH',
        str_contains($file, 'Reguler') => 'EDC',
        default => 'ESP',
    };
}

// ---------------------------------------------------------------- baca sumber
$dir = rtrim($argv[1] ?? 'source', '/\\');
$today = date('Y-m-d');
$tabs = [];
foreach (['Absen Private.xlsx', 'Absen Reguler.xlsx', 'Absen B2B.xlsx'] as $f) {
    foreach (xlsx_read("$dir/$f") as $name => $g) {
        if (!preg_match(SKIP_SHEETS, $name)) {
            $tabs[$name] = ['file' => $f] + summarize_tab($g);
        }
    }
}
$map = [];
foreach (file("$dir/pemetaan_tab_kelas.txt", FILE_IGNORE_NEW_LINES) as $l) {
    if (trim($l) !== '' && $l[0] !== '#') {
        $c = array_map('trim', explode('|', $l));
        $map[$c[0]] = $c[1]; // "BARU AKTIF" = kelas baru yang aktif walau belum/jarang diabsen
    }
}

// Log: "Tab--kolom" => baris. Yang aneh dilewati dan dilaporkan (kata user).
$log = $logSkip = [];
foreach (array_slice(xlsx_read("$dir/Attendance Log Records.xlsx", '/^Log$/')['Log'], 1) as $r) {
    $id = trim((string) ($r[5] ?? ''));
    $date = to_date((string) ($r[1] ?? ''));
    $why = match (true) {
        !preg_match('/^(.+)--(\d+)$/', $id) => 'ID baris tidak terbaca',
        $date === '' => 'tanggal pertemuan kosong/tidak terbaca',
        $date > $today => "tanggal pertemuan di masa depan ($date)",
        isset($log[$id]) => 'baris dobel',
        default => null,
    };
    $row = ['id' => $id, 'date' => $date, 'logged_at' => to_datetime((string) $r[0]), 'tutor' => trim((string) ($r[4] ?? '')), 'note' => trim((string) ($r[6] ?? ''))];
    if ($why) {
        $logSkip[$id] = $row + ['reason' => $why];
    } else {
        $log[$id] = $row;
    }
}

// ---------------------------------------------------------------- per tab
$plan = ['generated_at' => date('c'), 'current_period' => '2026-12', 'tutor_alias' => TUTOR_ALIAS, 'new_tutors' => NEW_TUTORS, 'tabs' => [], 'skipped' => [], 'log_skipped' => array_values($logSkip)];
$usedLog = [];
$byTarget = [];
foreach ($tabs + array_fill_keys(array_keys(array_diff_key($map, $tabs)), null) as $name => $t) {
    $target = $map[$name] ?? 'BARU';
    $forceActive = $target === 'BARU AKTIF';
    $target = $forceActive ? 'BARU' : $target;
    if ($target === 'LEWATI') {
        $plan['skipped'][] = ['tab' => $name, 'reason' => 'dilewati di pemetaan'];
        continue;
    }
    $t ??= ['file' => '', 'tutors' => [], 'kelas' => '', 'total' => '', 'students' => [], 'meetings' => []]; // tab hilang/kosong: hanya dari Log
    $warn = [];
    $meetings = [];
    foreach ($t['meetings'] as $m) {
        $key = "$name--{$m['col']}";
        if ($m['sign'] === '' && !isset($log[$key])) {
            continue;
        }
        if (isset($logSkip[$key])) {
            continue; // dilaporkan di log_skipped
        }
        $l = $log[$key] ?? null;
        $usedLog[$key] = true;
        $date = $l['date'] ?? to_date($m['date']);
        if ($date === '') {
            $warn[] = "pertemuan {$m['label']} ditandatangani tanpa tanggal: dilewati";
            continue;
        }
        if ($date > $today) {
            $warn[] = "pertemuan {$m['label']} bertanggal $date (masa depan): dilewati";
            continue;
        }
        if ($l && to_date($m['date']) !== '' && to_date($m['date']) !== $l['date']) {
            $warn[] = "pertemuan {$m['label']}: tanggal tab " . to_date($m['date']) . " beda dengan Log {$l['date']}, dipakai tanggal Log";
        }
        $meetings[] = [
            'no' => (int) $m['label'], 'date' => $date, 'tutor' => $l['tutor'] ?? $m['sign'], 'material' => mb_substr($m['material'], 0, 255),
            'present' => $m['present'], 'gse' => $m['gse'], 'logged_at' => $l['logged_at'] ?? null, 'current' => $l !== null,
        ];
    }
    // Baris Log tanpa kolom bertanda tangan di tab (tab hilang/kosong): nomor pertemuan ditentukan saat impor.
    foreach ($log as $key => $l) {
        if (!isset($usedLog[$key]) && preg_replace('/--\d+$/', '', $key) === $name) {
            $usedLog[$key] = true;
            $meetings[] = ['no' => null, 'date' => $l['date'], 'tutor' => $l['tutor'], 'material' => '', 'present' => [], 'gse' => [], 'logged_at' => $l['logged_at'], 'current' => true];
            $warn[] = "pertemuan {$l['date']} hanya ada di Log ($key): tanpa daftar hadir siswa, nomor pertemuan = nomor kosong berikutnya";
        }
    }
    fix_swapped_dates($meetings, $warn);
    foreach ($meetings as &$m) {
        if (!$m['current'] && $m['date'] >= GO_LIVE_PERIOD_START) {
            $m['current'] = true;
            $warn[] = "pertemuan {$m['no']} ({$m['date']}) ditandatangani di tab tapi tidak ada di Log: tetap masuk gaji Desember";
        }
    }
    unset($m);
    if ($target === 'BARU' && !$t['students'] && !$meetings) {
        $plan['skipped'][] = ['tab' => $name, 'reason' => 'tab kosong: tanpa siswa dan tanpa absen'];
        continue;
    }
    $signed = array_filter($meetings, fn ($m) => $m['no'] !== null);
    $nos = array_column($signed, 'no');
    $dates = array_column($meetings, 'date');
    $total = is_numeric($t['total']) ? (int) $t['total'] : 0;
    $entry = [
        'tab' => $name, 'file' => $t['file'], 'target' => $target === 'BARU' ? [] : array_map('intval', explode('+', $target)),
        'program_code' => program_code($t['file'], $t['kelas']),
        'class_type' => $t['file'] === 'Absen Private.xlsx' ? (count($t['students']) <= 1 ? 'private' : (count($t['students']) <= 3 ? 'semi-private' : 'group')) : 'group',
        'tutors' => array_values(array_filter($t['tutors'], fn ($x) => isset(TUTOR_ALIAS[$x]))),
        'students' => $t['students'], 'total' => $total,
        'first_no' => $nos ? min($nos) : 1, 'last_no' => $nos ? max($nos) : 0,
        'first_date' => $dates ? min($dates) : null, 'last_date' => $dates ? max($dates) : null,
        'finished' => $total > 0 && count($signed) >= $total, 'force_active' => $forceActive,
        'meetings' => $meetings, 'warnings' => $warn,
    ];
    foreach ($meetings as $m) {
        if (!isset(TUTOR_ALIAS[$m['tutor']])) {
            $entry['warnings'][] = "nama tutor \"{$m['tutor']}\" tidak dikenal";
        }
    }
    $byTarget[$target === 'BARU' ? "BARU:$name" : $target][] = $entry;
}

// Paket, offset nomor, pertemuan sebelum aplikasi, dan status: dihitung per kelas tujuan (beberapa tab = beberapa paket).
foreach ($byTarget as $entries) {
    usort($entries, fn ($a, $b) => [$a['first_date'] ?? '9999', $a['tab']] <=> [$b['first_date'] ?? '9999', $b['tab']]);
    $end = 0;
    foreach ($entries as $i => $e) {
        // Tab lanjutan yang mulai dari nomor 1 lagi digeser setelah paket sebelumnya.
        $offset = $i > 0 && $e['first_no'] <= $end ? $end : 0;
        foreach ($e['meetings'] as &$m) {
            $m['no'] = $m['no'] === null ? null : $m['no'] + $offset;
        }
        unset($m);
        $start = $e['first_no'] + $offset;
        $e['meetings_before'] = $i === 0 && $start > 1 ? $start - 1 : null;
        $newEnd = max($start - 1 + max($e['total'], 1), $e['last_no'] + $offset, $end + 1);
        $e['package'] = $e['file'] === '' ? null : $newEnd - $end; // tab hilang: tidak ada info paket
        $end = $newEnd;
        $last = $i === count($entries) - 1;
        $stale = $e['last_date'] !== null && $e['last_date'] < STALE_BEFORE;
        $e['status'] = match (true) {
            !$last => 'keep',
            $e['force_active'] => 'active',
            $e['finished'] => 'inactive',
            (bool) $e['target'] => 'keep', // kelas yang sudah ada di schedulejs: jadwal production yang menentukan aktif/tidak
            (bool) preg_match('/^trial/i', $e['tab']) || $stale || $e['last_date'] === null => 'inactive', // trial, kelas lama, tab tanpa absen
            default => 'active',
        };
        $e['order'] = $i;
        unset($e['first_date'], $e['first_no'], $e['last_no'], $e['force_active']);
        $plan['tabs'][] = $e;
    }
}
foreach (array_diff_key($log, $usedLog) as $key => $l) {
    $plan['log_skipped'][] = $l + ['reason' => 'tab tidak ditemukan dan tidak ada di pemetaan'];
}

$sum = ['tab' => count($plan['tabs']), 'baru' => count(array_filter($plan['tabs'], fn ($e) => !$e['target'])), 'lewati' => count($plan['skipped']),
    'pertemuan' => array_sum(array_map(fn ($e) => count($e['meetings']), $plan['tabs'])),
    'desember' => array_sum(array_map(fn ($e) => count(array_filter($e['meetings'], fn ($m) => $m['current'])), $plan['tabs'])),
    'log_dilewati' => count($plan['log_skipped'])];
fwrite(STDERR, json_encode($sum) . "\n");
echo json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
