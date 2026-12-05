<?php
defined('APP') || exit;
// Impor absensi spreadsheet (sekali jalan saat go-live). Rencana dibuat tools/impor_spreadsheet.php,
// diunggah di Master data → Impor spreadsheet, lalu dijalankan per tab (satu transaksi per tab, urut).

const IMPORT_PLACEHOLDER = '/\(grup\)|\bdkk\b|^(EL|IN|PI|JHS|RU|EIBOS|Advance|IN New|IELTS club|Bloomly)( \d+)?$|^(YP|YP2|BS|YBM)\b/i';

const IMPORT_RATE_FROM = '2025-01-01';

/** Siswa sementara: nama grup/"dkk", atau sama dengan nama kelas (mis. kelas institusi yang siswanya dicatat dengan nama kelas). */
function import_placeholder(string $student, string $className): bool
{
    return (bool) preg_match(IMPORT_PLACEHOLDER, $student) || import_norm($student) === import_norm($className);
}

function import_meta(): ?array
{
    $b = val("SELECT body FROM import_tabs WHERE tab = '#meta'");
    return $b === null ? null : json_decode($b, true);
}

/** Simpan rencana; tab yang sudah selesai tidak ditimpa. */
function import_upload(array $actor, string $json): int
{
    $plan = json_decode($json, true);
    if (!is_array($plan) || !isset($plan['tabs'], $plan['tutor_alias'], $plan['current_period']) || !is_period($plan['current_period'])) {
        throw new Invalid(['File bukan rencana impor yang valid (buat dengan tools/impor_spreadsheet.php).']);
    }
    return tx(function () use ($actor, $plan) {
        $tabs = $plan['tabs'];
        unset($plan['tabs']);
        $save = fn (string $tab, int $ord, array $body) => q("INSERT INTO import_tabs (tab, ord, body) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE ord = IF(status = 'done', ord, VALUES(ord)), body = IF(status = 'done', body, VALUES(body)), status = IF(status = 'done', status, 'pending')",
            [$tab, $ord, json_encode($body, JSON_UNESCAPED_UNICODE)]);
        $save('#meta', 0, $plan);
        foreach ($tabs as $i => $t) {
            $save($t['tab'], $i + 1, $t);
        }
        audit('import', 'import_plan', null, actor_label($actor) . ' mengunggah rencana impor spreadsheet: ' . count($tabs) . ' tab', null, null, null);
        return count($tabs);
    });
}

/** Jalankan tab yang belum selesai, berurutan, sampai batas waktu. Berhenti di tab pertama yang gagal. */
function import_run(array $actor, float $seconds = 15): array
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    $meta = import_meta() ?? throw new Invalid(['Belum ada rencana impor.']);
    $start = microtime(true);
    $done = 0;
    foreach (rows("SELECT tab, body FROM import_tabs WHERE tab <> '#meta' AND status <> 'done' ORDER BY ord") as $r) {
        if (microtime(true) - $start > $seconds) {
            break;
        }
        try {
            [$classId, $report] = tx(fn () => import_tab($actor, $meta, json_decode($r['body'], true)));
            q("UPDATE import_tabs SET status = 'done', class_session_id = ?, report = ?, done_at = NOW() WHERE tab = ?", [$classId, implode("\n", $report), $r['tab']]);
            $done++;
        } catch (Invalid $e) {
            q("UPDATE import_tabs SET status = 'failed', report = ? WHERE tab = ?", [implode("\n", error_msgs($e->errors)), $r['tab']]);
            return [$done, $r['tab']];
        }
    }
    return [$done, null];
}

/** users.name di schedulejs untuk nama di spreadsheet -> tutor; tutor baru di rencana dibuat bila belum ada. */
function import_tutor(array $actor, array $meta, string $name, array &$report): array
{
    $target = $meta['tutor_alias'][$name] ?? throw new Invalid(["Nama tutor \"$name\" tidak ada di daftar alias rencana."]);
    $t = row('SELECT t.id, t.user_id FROM tutors t JOIN users u ON u.id = t.user_id WHERE u.name = ?', [$target]);
    if ($t) {
        return $t;
    }
    $new = array_values(array_filter($meta['new_tutors'] ?? [], fn ($n) => $n['name'] === $target))[0] ?? throw new Invalid(["Tutor \"$target\" tidak ditemukan di schedulejs."]);
    $base = trim(preg_replace('/[^a-z0-9]+/', '.', strtolower($target)), '.');
    $username = $base;
    for ($i = 2; val('SELECT 1 FROM users WHERE username = ?', [$username]); $i++) {
        $username = "$base$i";
    }
    [$uid] = create_account($actor, $target, $username, 'tutor');
    $tid = insert('tutors', ['user_id' => $uid, 'pay_type' => in_array($new['pay_type'], ['per_meeting', 'salaried', 'guest'], true) ? $new['pay_type'] : 'per_meeting']);
    audit('create', 'tutor', (string) $tid, actor_label($actor) . " menambah tutor $target (" . PAY_TYPE_LABEL[$new['pay_type']] . ') dari impor spreadsheet', null, ['username' => $username], $tid);
    $report[] = "Tutor baru: $target (" . PAY_TYPE_LABEL[$new['pay_type']] . ", username $username). Reset password di halaman tutor untuk memberikan akunnya.";
    return ['id' => $tid, 'user_id' => $uid];
}

function import_norm(string $s): string
{
    return trim(preg_replace('/\s+/', ' ', mb_strtolower($s)));
}

/** Nama sama, atau satu adalah awalan kata dari yang lain ("Bima" = "Bima Sakti Pratama"). */
function import_same_student(string $a, string $b): bool
{
    [$a, $b] = [import_norm($a), import_norm($b)];
    return $a === $b || str_starts_with("$b ", "$a ") || str_starts_with("$a ", "$b ");
}

/** Satukan kelas lain ke kelas utama: jadwal, booking, tutor, siswa pindah; kelas lain dinonaktifkan. */
function import_merge(array $actor, array $main, int $otherId, string $tab, array &$report): void
{
    $o = load_class($otherId);
    if (val('SELECT 1 FROM attendances WHERE class_session_id = ?', [$otherId])) {
        throw new Invalid(["Kelas {$o['name']} sudah punya absensi; tidak bisa digabung otomatis."]);
    }
    q('UPDATE schedules SET class_session_id = ? WHERE class_session_id = ?', [$main['id'], $otherId]);
    q('UPDATE room_bookings SET class_session_id = ? WHERE class_session_id = ?', [$main['id'], $otherId]);
    q('INSERT IGNORE INTO class_session_student (class_session_id, student_id) SELECT ?, student_id FROM class_session_student WHERE class_session_id = ?', [$main['id'], $otherId]);
    q('DELETE FROM class_session_student WHERE class_session_id = ?', [$otherId]);
    q('DELETE FROM class_session_tutor WHERE class_session_id = ?', [$otherId]);
    $note = trim(($o['notes'] ?? '') . "\nDigabung ke kelas \"{$main['name']}\" saat impor spreadsheet (tab $tab).");
    q("UPDATE class_sessions SET status = 'inactive', end_date = COALESCE(end_date, CURDATE()), notes = ? WHERE id = ?", [$note, $otherId]);
    audit('update', 'class_session', (string) $otherId, actor_label($actor) . " menggabungkan kelas {$o['name']} ke {$main['name']} (impor spreadsheet)", ['status' => $o['status']], ['status' => 'inactive', 'merged_into' => (int) $main['id']], null);
    $report[] = "Kelas \"{$o['name']}\" (#$otherId) digabung ke kelas ini lalu dinonaktifkan.";
}

/**
 * Kode paket ERP dari jenis kelas di tab, jumlah pertemuan paket, dan jumlah siswa (kode dari tools/impor_erp.php),
 * mis. ESP 20x 1 siswa = ESPPR1 (ESP Premium 1 person). Null = tidak ada paket ERP yang cocok.
 */
function import_guess_package(string $family, int $total, int $students): ?string
{
    $tier = [6 => 'F', 10 => 'P', 20 => 'PR'][$total] ?? null;
    return match (true) {
        $family === 'ESP' && $students === 1 && $total === 8 => 'ESPF8',
        $family === 'ESP' && $students === 1 && $total === 24 => 'ESPPR24',
        $tier === null || $students < 1 => null,
        $family === 'ESP' && $students <= 4 => "ESP$tier$students",
        $family === 'IELTS' && $students <= 2 => "IEL$tier$students",
        $family === 'SCH' && $students === 1 => "SCH$tier",
        default => null,
    };
}

/** @return array{0:int,1:list<string>} [id kelas, laporan] */
function import_tab(array $actor, array $meta, array $t): array
{
    $report = [];
    $tutors = [];
    $tutor = function (string $name) use ($actor, $meta, &$report, &$tutors) {
        return $tutors[$name] ??= import_tutor($actor, $meta, $name, $report);
    };
    $dates = array_column($t['meetings'], 'date');
    $lastDate = $dates ? max($dates) : null;

    // ---- kelas
    if ($t['target']) {
        $main = load_class($t['target'][0]);
        foreach (array_slice($t['target'], 1) as $other) {
            if (val('SELECT 1 FROM class_sessions WHERE id = ?', [$other]) && !str_contains((string) val('SELECT notes FROM class_sessions WHERE id = ?', [$other]), "Digabung ke kelas")) {
                import_merge($actor, $main, (int) $other, $t['tab'], $report);
                $merged = true;
            }
        }
        sync_class_tutors((int) $main['id']);
        if (!empty($merged) && $main['name'] !== $t['tab'] && !val('SELECT 1 FROM class_sessions WHERE name = ?', [$t['tab']])) {
            q('UPDATE class_sessions SET name = ? WHERE id = ?', [$t['tab'], $main['id']]);
            audit('update', 'class_session', (string) $main['id'], actor_label($actor) . " mengganti nama kelas {$main['name']} menjadi {$t['tab']} (gabungan, impor spreadsheet)", ['name' => $main['name']], ['name' => $t['tab']], null);
            $report[] = "Nama kelas \"{$main['name']}\" diganti \"{$t['tab']}\".";
        }
    } else {
        $programId = val('SELECT id FROM programs WHERE code = ?', [$t['program_code']]) ?? throw new Invalid(["Program {$t['program_code']} tidak ada."]);
        $name = mb_substr($t['tab'], 0, 90);
        if (val('SELECT 1 FROM class_sessions WHERE name = ?', [$name])) {
            $name .= ' (spreadsheet)';
        }
        $inactive = $t['status'] === 'inactive';
        $startDate = $dates ? min($dates) : today();
        $id = insert('class_sessions', ['name' => $name, 'program_id' => $programId, 'class_type' => $t['class_type'], 'status' => $inactive ? 'inactive' : 'active',
            'start_date' => $startDate, 'end_date' => $inactive ? ($lastDate ?? $startDate) : null, 'notes' => "Dibuat dari impor spreadsheet (tab {$t['tab']}, {$t['file']}).", 'created_by' => $actor['id']]);
        foreach ($t['tutors'] as $n) {
            q('INSERT IGNORE INTO class_session_tutor (class_session_id, tutor_id) VALUES (?, ?)', [$id, $tutor($n)['id']]);
        }
        audit('create', 'class_session', (string) $id, actor_label($actor) . " membuat kelas $name dari impor spreadsheet", null, ['program' => $t['program_code'], 'status' => $inactive ? 'inactive' : 'active'], null);
        $main = load_class($id);
        $report[] = 'Kelas baru' . ($inactive ? ' (tidak aktif)' : ' (aktif, jadwal & ruangan belum diisi)') . ": $name.";
    }
    $classId = (int) $main['id'];

    // ---- siswa
    // Urutan pencocokan: nama sama/awalan kata di kelas ini → sisa satu lawan satu (nama panggilan, mis. "Ayu" = "Rahayu ...")
    // → siswa lain yang namanya persis sama → siswa baru.
    $targetIds = $t['target'] ?: [$classId];
    $roster = array_values(array_filter(rows('SELECT s.id, s.name FROM class_session_student cs JOIN students s ON s.id = cs.student_id WHERE cs.class_session_id = ?', [$classId]),
        fn ($r) => !import_placeholder($r['name'], $main['name']) && !import_placeholder($r['name'], $t['tab'])));
    // Kelas gabungan bisa membawa dua data siswa bernama sama: satukan ke yang id-nya terkecil.
    $byName = [];
    foreach ($roster as $r) {
        $twin = array_filter(array_keys($byName), fn ($k) => $k === import_norm($r['name']) || (mb_strlen($k) >= 5 && levenshtein($k, import_norm($r['name'])) === 1)); // salah ketik satu huruf, mis. "Bimma"/"Bima"
        if ($twin) {
            q('DELETE FROM class_session_student WHERE class_session_id = ? AND student_id = ?', [$classId, $r['id']]);
            $report[] = "Siswa \"{$r['name']}\" (#{$r['id']}) dobel dengan \"{$byName[reset($twin)]['name']}\": yang dobel dikeluarkan dari kelas.";
            continue;
        }
        $byName[import_norm($r['name'])] = $r;
    }
    $roster = array_values($byName);
    $pair = [];
    foreach ($t['students'] as $n) {
        $hit = array_values(array_filter($roster, fn ($r) => import_same_student($r['name'], $n)));
        if (count($hit) === 1) {
            $pair[$n] = $hit[0];
        }
    }
    // Nama panggilan yang terkandung di nama lengkap ("Sakti" di "Bima Sakti Pratama"), hanya kalau satu-satunya.
    foreach ($roster as $r) {
        $nick = import_norm($r['name']);
        if (in_array($r['id'], array_column($pair, 'id')) || mb_strlen($nick) < 4) {
            continue;
        }
        $hit = array_values(array_filter($t['students'], fn ($n) => !isset($pair[$n]) && str_contains(import_norm($n), $nick)));
        if (count($hit) === 1) {
            $pair[$hit[0]] = $r;
            $report[] = "Siswa \"{$r['name']}\" dianggap orang yang sama dengan \"{$hit[0]}\" di tab.";
        }
    }
    $freeTab = array_values(array_diff($t['students'], array_keys($pair)));
    $freeRoster = array_values(array_filter($roster, fn ($r) => !in_array($r['id'], array_column($pair, 'id'))));
    if (count($freeTab) === 1 && count($freeRoster) === 1) {
        $pair[$freeTab[0]] = $freeRoster[0];
        $report[] = "Siswa \"{$freeRoster[0]['name']}\" dianggap orang yang sama dengan \"{$freeTab[0]}\" di tab.";
    }
    $sid = [];
    foreach ($t['students'] as $n) {
        if ($s = $pair[$n] ?? null) {
            if ($s['name'] !== $n && mb_strlen($n) >= mb_strlen($s['name'])) {
                $elsewhere = val("SELECT COUNT(*) FROM class_session_student cs JOIN class_sessions c ON c.id = cs.class_session_id AND c.status = 'active' WHERE cs.student_id = ? AND cs.class_session_id NOT IN (" . in_list($targetIds) . ')', [$s['id'], ...$targetIds]);
                if ($elsewhere) {
                    // Satu data siswa dipakai kelas aktif lain (bisa anak lain bernama sama): jangan diganti, buat data sendiri untuk kelas ini.
                    $new = insert('students', ['name' => mb_substr($n, 0, 100), 'is_active' => $main['status'] === 'active' ? 1 : 0]);
                    audit('create', 'student', (string) $new, actor_label($actor) . " menambah siswa $n (impor spreadsheet)", null, ['name' => $n], null);
                    q('DELETE FROM class_session_student WHERE class_session_id = ? AND student_id = ?', [$classId, $s['id']]);
                    q('INSERT INTO class_session_student (class_session_id, student_id) VALUES (?, ?)', [$classId, $new]);
                    $report[] = "Siswa \"{$s['name']}\" juga dipakai kelas lain: untuk kelas ini dibuat siswa \"$n\".";
                    $s = ['id' => $new, 'name' => $n];
                } else {
                    q('UPDATE students SET name = ? WHERE id = ?', [mb_substr($n, 0, 100), $s['id']]);
                    audit('update', 'student', (string) $s['id'], actor_label($actor) . " mengganti nama siswa {$s['name']} menjadi $n (impor spreadsheet)", ['name' => $s['name']], ['name' => $n], null);
                    $report[] = "Nama siswa \"{$s['name']}\" diganti \"$n\".";
                }
            }
        } else {
            $same = rows('SELECT id, name FROM students WHERE name = ?', [$n]);
            if (count($same) === 1) {
                $s = $same[0];
                if ($s['name'] !== $n) { // nama persis sama tidak dilaporkan (siswa B2B yang sama di beberapa tab)
                    $report[] = "Siswa \"$n\" memakai data siswa yang sudah ada \"{$s['name']}\" (#{$s['id']}).";
                }
            } else {
                $s = ['id' => insert('students', ['name' => mb_substr($n, 0, 100), 'is_active' => $main['status'] === 'active' ? 1 : 0]), 'name' => $n];
                audit('create', 'student', (string) $s['id'], actor_label($actor) . " menambah siswa $n (impor spreadsheet)", null, ['name' => $n], null);
            }
            q('INSERT IGNORE INTO class_session_student (class_session_id, student_id) VALUES (?, ?)', [$classId, $s['id']]);
        }
        $sid[$n] = (int) $s['id'];
    }
    if ($t['students']) {
        foreach (rows('SELECT s.id, s.name FROM class_session_student cs JOIN students s ON s.id = cs.student_id WHERE cs.class_session_id = ?', [$classId]) as $r) {
            if (in_array((int) $r['id'], $sid, true)) {
                continue;
            }
            if (import_placeholder($r['name'], $main['name']) || import_placeholder($r['name'], $t['tab'])) {
                q('DELETE FROM class_session_student WHERE class_session_id = ? AND student_id = ?', [$classId, $r['id']]);
                $report[] = "Siswa sementara \"{$r['name']}\" dikeluarkan dari kelas (diganti nama siswa asli).";
            } else {
                $report[] = "Siswa \"{$r['name']}\" ada di schedulejs tapi tidak ada di tab: dibiarkan, cek manual.";
            }
        }
    }

    // ---- paket & pertemuan sebelum aplikasi
    if ($t['package']) {
        // Jenis kelas di tab lebih bisa dipercaya daripada program kelas di schedulejs (banyak yang masih "ESP" sementara).
        $programId = (int) (val('SELECT id FROM programs WHERE code = ? AND is_active = 1', [$t['program_code']]) ?? $main['program_id']);
        if (in_array($t['program_code'], ['ESP', 'IELTS', 'SCH'], true)) {
            $code = import_guess_package($t['program_code'], (int) $t['total'], count($t['students']));
            $guess = $code ? val('SELECT id FROM programs WHERE code = ? AND is_active = 1', [$code]) : null;
            if ($guess) {
                $programId = (int) $guess;
                $report[] = "Paket ERP ditebak: " . val('SELECT name FROM programs WHERE id = ?', [$guess]) . " ($code).";
            } else {
                $report[] = "PAKET ERP BELUM DITENTUKAN: {$t['program_code']}, {$t['total']} pertemuan, " . count($t['students']) . ' siswa' . ($code ? " (program $code belum diimpor dari ERP)" : '') . '. Ganti program paket di halaman absen kelas.';
            }
        }
        insert('class_packages', ['class_session_id' => $classId, 'program_id' => $programId, 'meetings' => $t['package'], 'notes' => "Impor spreadsheet: tab {$t['tab']}", 'created_by' => $actor['id']]);
        q('UPDATE class_sessions SET program_id = ? WHERE id = ?', [$programId, $classId]); // program kelas = program paket terakhir
        $main['program_id'] = $programId;
        audit('create', 'class_package', (string) $classId, actor_label($actor) . " mengisi paket kelas {$main['name']} dari impor spreadsheet: +{$t['package']} pertemuan", null, ['meetings' => $t['package'], 'program_id' => $programId], null);
    }
    if ($t['meetings_before'] !== null) {
        q('UPDATE class_sessions SET meetings_before = ? WHERE id = ?', [$t['meetings_before'], $classId]);
        $main['meetings_before'] = $t['meetings_before'];
        $report[] = "Pertemuan 1–{$t['meetings_before']} tidak ada di tab: dicatat sebagai pertemuan sebelum aplikasi.";
    }

    // ---- absensi
    $packages = class_packages($classId);
    $periods = [];
    $n = 0;
    foreach ($t['meetings'] as $m) {
        $no = $m['no'] ?? next_meeting_no($classId, (int) $main['meetings_before']);
        if (val('SELECT 1 FROM attendances WHERE class_session_id = ? AND meeting_no = ?', [$classId, $no])) {
            $report[] = "Pertemuan ke-$no ({$m['date']}) sudah ada di aplikasi: dilewati.";
            continue;
        }
        $tu = $tutor($m['tutor']);
        [$programId, $extra] = program_for_meeting($main, $packages, $no);
        $period = $m['current'] ? $meta['current_period'] : period_of($m['date']);
        if (!$m['current'] && $period >= $meta['current_period']) {
            throw new Invalid(["Pertemuan {$m['date']} tidak ada di Log tetapi jatuh di periode berjalan."]);
        }
        $attId = insert('attendances', [
            'class_session_id' => $classId, 'meeting_no' => $no, 'date' => $m['date'], 'period' => $period, 'tutor_id' => $tu['id'],
            'replaced_tutor_id' => replaced_tutor($classId, $m['date'], (int) $tu['id']), 'program_id' => $programId, 'material' => $m['material'] !== '' ? $m['material'] : null,
            'is_late' => $m['current'] && $m['logged_at'] ? (int) is_late_sign($classId, $m['date'], strtotime($m['logged_at'])) : 0, 'is_extra' => (int) $extra,
            'fee' => $m['current'] ? null : 0, 'pay_status' => $m['current'] ? null : 'external', 'signed_by' => $tu['user_id'],
            'created_at' => $m['logged_at'] ?? $m['date'] . ' 23:59:00',
        ]);
        $vals = [];
        foreach ($m['no'] === null ? [] : $sid as $name => $id) { // baris Log tanpa kolom di tab: daftar hadir tidak diketahui
            array_push($vals, $attId, $id, in_array($name, $m['present'], true) ? 'present' : 'absent', (int) in_array($name, $m['gse'], true));
        }
        if ($vals) {
            q('INSERT INTO attendance_students (attendance_id, student_id, status, gse) VALUES ' . implode(',', array_fill(0, count($vals) / 4, '(?,?,?,?)')), $vals);
        }
        if (!$m['current']) {
            $periods[$period] = true;
        }
        $n++;
    }
    foreach (array_keys($periods) as $p) {
        q('INSERT IGNORE INTO payroll_periods (period, locked_at, locked_by) VALUES (?, NOW(), ?)', [$p, $actor['id']]);
    }

    // ---- status
    if ($t['target'] && $t['status'] === 'inactive') {
        $c = load_class($classId);
        if ($c['status'] === 'active') {
            finish_class($actor, $classId, max($lastDate ?? today(), $c['start_date']));
            $report[] = 'Semua pertemuan paket sudah terisi: kelas diselesaikan per ' . fmt_date(max($lastDate ?? today(), $c['start_date'])) . '.';
        }
    }
    $report = array_merge($report, array_map(fn ($w) => "Catatan tab: $w", $t['warnings']));
    $current = count(array_filter($t['meetings'], fn ($m) => $m['current']));
    audit('import', 'class_session', (string) $classId, actor_label($actor) . " mengimpor absensi tab {$t['tab']}: $n pertemuan ($current periode berjalan), " . count($sid) . ' siswa', null, ['tab' => $t['tab'], 'meetings' => $n], null);
    array_unshift($report, "$n pertemuan diimpor ($current masuk gaji " . period_label($meta['current_period']) . '), ' . count($sid) . ' siswa.');
    return [$classId, $report];
}

/**
 * Impor program, tarif tutor, dan tutor gaji tetap dari rencana tools/impor_erp.php. Bisa diulang:
 * program yang kodenya sudah ada tidak diubah, tarif pada tanggal berlaku yang sama ditimpa.
 * @return list<string> laporan
 */
function import_erp(array $actor, string $json): array
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    $plan = json_decode($json, true);
    if (!is_array($plan) || !isset($plan['programs'], $plan['rates'], $plan['salaried'])) {
        throw new Invalid(['File bukan rencana tarif ERP yang valid (buat dengan tools/impor_erp.php).']);
    }
    // Berlaku jauh ke belakang: pertemuan lama yang telat ditandatangani masuk periode berjalan tapi bertanggal lama;
    // periode lama sudah terkunci dengan fee beku, jadi tidak ikut berubah.
    $from = IMPORT_RATE_FROM;
    return tx(function () use ($actor, $plan, $from) {
        $report = [];
        $newPrograms = 0;
        foreach ($plan['programs'] as $p) {
            if (!preg_match('/^[A-Z0-9]{1,10}$/', $p['code'])) {
                throw new Invalid(["Kode program {$p['code']} tidak valid."]);
            }
            if (!val('SELECT 1 FROM programs WHERE code = ?', [$p['code']])) {
                $id = insert('programs', ['code' => $p['code'], 'name' => mb_substr($p['name'], 0, 100), 'is_active' => 1]);
                audit('create', 'program', (string) $id, actor_label($actor) . " menambah program {$p['code']} ({$p['name']}) dari ERP", null, ['code' => $p['code'], 'name' => $p['name']], null);
                $newPrograms++;
            }
        }
        $programs = array_column(rows('SELECT id, code FROM programs'), 'id', 'code');
        $tutors = array_column(rows('SELECT t.id, u.name FROM tutors t JOIN users u ON u.id = t.user_id'), 'id', 'name');
        $missing = [];
        $n = 0;
        foreach ($plan['rates'] as $r) {
            if (!isset($tutors[$r['tutor']])) {
                $missing[$r['tutor']] = true;
                continue;
            }
            q('INSERT INTO tutor_rates (tutor_id, program_id, rate, valid_from, created_by) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE rate = VALUES(rate), created_by = VALUES(created_by)',
                [$tutors[$r['tutor']], $programs[$r['program']] ?? throw new Invalid(["Program {$r['program']} tidak ada."]), (int) $r['rate'], $from, $actor['id']]);
            $n++;
        }
        foreach ($plan['salaried'] as $s) {
            if (!isset($tutors[$s['tutor']])) {
                $missing[$s['tutor']] = true;
                continue;
            }
            q("UPDATE tutors SET pay_type = 'salaried', salaried_since = ?, salaried_until = ? WHERE id = ?", [$s['since'], $s['until'], $tutors[$s['tutor']]]);
            $report[] = "{$s['tutor']}: gaji tetap" . ($s['since'] ? ' sejak ' . fmt_date($s['since']) : '') . '.';
        }
        audit('import', 'tutor_rate', null, actor_label($actor) . " mengimpor tarif ERP: $newPrograms program baru, $n tarif berlaku " . fmt_date($from), null, ['programs' => $newPrograms, 'rates' => $n], null);
        array_unshift($report, "$newPrograms program baru, $n tarif tutor berlaku sejak " . fmt_date($from) . '.');
        if ($missing) {
            $report[] = 'Tutor ERP yang tidak ada di schedulejs (tarifnya dilewati): ' . implode(', ', array_keys($missing)) . '.';
        }
        return $report;
    });
}
