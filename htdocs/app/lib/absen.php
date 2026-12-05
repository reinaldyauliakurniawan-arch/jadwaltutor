<?php
defined('APP') || exit;

// Absensi tutor per pertemuan + rekap gaji.
// Satu pertemuan (kelas + nomor pertemuan) hanya bisa ditandatangani satu kali: dijaga UNIQUE uq_meeting di DB.
// Periode gaji 26 s.d. 25: periode '2026-12' = 26 Nov – 25 Des 2026. Periode terkunci membekukan fee & status bayar.

const ATT_STATUS = ['present' => 'Hadir', 'permitted' => 'Izin', 'absent' => 'Absen'];
const TUTOR_UNPAID = 'Ditandai tutor: pertemuan ini tidak dibayar';
const PAY_TYPE_LABEL = ['per_meeting' => 'Freelance', 'salaried' => 'Gaji tetap', 'guest' => 'Tamu'];

/** Badge jenis tutor (Freelance / Gaji tetap / Tamu) untuk tabel admin. */
function pay_type_badge(string $type): string
{
    return '<span class="badge ' . ['per_meeting' => '', 'salaried' => 'badge-pindah', 'guest' => 'badge-pengganti'][$type] . '">' . e(PAY_TYPE_LABEL[$type]) . '</span>';
}
const PAY_LABEL = ['paid' => 'Dibayar', 'salaried' => 'Gaji tetap', 'unpaid' => 'Tidak dibayar', 'no_rate' => 'Tarif belum diisi', 'external' => 'Dibayar di spreadsheet'];

// ---------------------------------------------------------------- periode

/** Periode gaji (YYYY-MM) yang memuat $date: tanggal 26 ke atas masuk bulan berikutnya. */
function period_of(string $date): string
{
    $t = strtotime($date);
    return (int) date('j', $t) >= 26 ? date('Y-m', strtotime(date('Y-m-01', $t) . ' +1 month')) : date('Y-m', $t);
}

/** [tanggal awal, tanggal akhir] periode. */
function period_range(string $period): array
{
    $end = $period . '-25';
    return [date('Y-m-26', strtotime($period . '-01 -1 month')), $end];
}

function is_period(mixed $p): bool
{
    return is_string($p) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p) === 1;
}

/** "Des 2026 (26 Nov – 25 Des)" */
function period_label(string $period): string
{
    [$from, $to] = period_range($period);
    $m = fn (string $d) => MONTHS[(int) date('n', strtotime($d)) - 1];
    return $m($to) . ' ' . date('Y', strtotime($to)) . ' (26 ' . $m($from) . ' – 25 ' . $m($to) . ')';
}

function period_locked(string $period): bool
{
    return (bool) val('SELECT 1 FROM payroll_periods WHERE period = ?', [$period]);
}

/** Periode terbuka pertama mulai dari periode tanggal itu (absen susulan admin setelah periode dikunci). */
function open_period_for(string $date): string
{
    $p = period_of($date);
    while (period_locked($p)) {
        $p = date('Y-m', strtotime($p . '-01 +1 month'));
    }
    return $p;
}

// ---------------------------------------------------------------- paket pertemuan

function class_packages(int $classId): array
{
    return rows('SELECT k.*, p.code AS program_code, p.name AS program_name, u.name AS creator_name FROM class_packages k
        JOIN programs p ON p.id = k.program_id JOIN users u ON u.id = k.created_by WHERE k.class_session_id = ? ORDER BY k.id', [$classId]);
}

/** Total pertemuan paket (null = belum ada paket). */
function package_total(array $packages): ?int
{
    return $packages ? array_sum(array_column($packages, 'meetings')) : null;
}

/** Program dan status "di luar paket" untuk pertemuan nomor $no. */
function program_for_meeting(array $class, array $packages, int $no): array
{
    $end = 0;
    foreach ($packages as $k) {
        $end += (int) $k['meetings'];
        if ($no <= $end) {
            return [(int) $k['program_id'], false];
        }
    }
    return [$packages ? (int) end($packages)['program_id'] : (int) $class['program_id'], (bool) $packages];
}

function add_package(array $actor, int $classId, int $programId, int $meetings, string $notes): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    $errors = [];
    if ($meetings < 1 || $meetings > 500) {
        $errors[] = err('meetings', 'Jumlah pertemuan 1–500.');
    }
    if (!val('SELECT 1 FROM programs WHERE id = ? AND is_active = 1', [$programId])) {
        $errors[] = err('program_id', 'Pilih program yang aktif.');
    }
    if (mb_strlen($notes) > 255) {
        $errors[] = err('notes', 'Catatan maksimal 255 karakter.');
    }
    if ($errors) {
        throw new Invalid($errors);
    }
    tx(function () use ($actor, $classId, $programId, $meetings, $notes) {
        $c = row('SELECT * FROM class_sessions WHERE id = ? FOR UPDATE', [$classId]) ?? throw new Invalid(['Kelas tidak ditemukan.']);
        $first = !val('SELECT 1 FROM class_packages WHERE class_session_id = ?', [$classId]);
        insert('class_packages', ['class_session_id' => $classId, 'program_id' => $programId, 'meetings' => $meetings, 'notes' => $notes ?: null, 'created_by' => $actor['id']]);
        q('UPDATE class_sessions SET program_id = ? WHERE id = ?', [$programId, $classId]);
        $code = val('SELECT code FROM programs WHERE id = ?', [$programId]);
        $text = actor_label($actor) . ($first ? ' mengisi paket awal' : ' memperpanjang') . " kelas {$c['name']}: +$meetings pertemuan ($code)" . ($notes ? " · $notes" : '');
        audit('create', 'class_package', (string) $classId, $text, null, ['program' => $code, 'meetings' => $meetings], null);
        // Pertemuan yang tadinya di luar paket kini tercakup.
        $packages = class_packages($classId);
        foreach (rows('SELECT a.id, a.meeting_no, a.period FROM attendances a WHERE a.class_session_id = ? AND a.is_extra = 1', [$classId]) as $a) {
            if (!period_locked($a['period'])) {
                [$pid, $extra] = program_for_meeting($c, $packages, (int) $a['meeting_no']);
                q('UPDATE attendances SET program_id = ?, is_extra = ? WHERE id = ?', [$pid, (int) $extra, $a['id']]);
            }
        }
    });
}

/** Ganti program satu paket; pertemuan paket itu di periode yang belum dikunci ikut pindah program (tarifnya ikut). */
function set_package_program(array $actor, int $packageId, int $programId): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    if (!val('SELECT 1 FROM programs WHERE id = ? AND is_active = 1', [$programId])) {
        throw new Invalid([err('program_id', 'Pilih program yang aktif.')]);
    }
    tx(function () use ($actor, $packageId, $programId) {
        $k = row('SELECT * FROM class_packages WHERE id = ? FOR UPDATE', [$packageId]) ?? throw new Invalid(['Paket tidak ditemukan.']);
        if ((int) $k['program_id'] === $programId) {
            return;
        }
        $c = row('SELECT * FROM class_sessions WHERE id = ? FOR UPDATE', [$k['class_session_id']]);
        q('UPDATE class_packages SET program_id = ? WHERE id = ?', [$programId, $packageId]);
        $packages = class_packages((int) $c['id']);
        if ((int) end($packages)['id'] === $packageId) {
            q('UPDATE class_sessions SET program_id = ? WHERE id = ?', [$programId, $c['id']]);
        }
        $moved = 0;
        foreach (rows('SELECT id, meeting_no, period, program_id FROM attendances WHERE class_session_id = ?', [$c['id']]) as $a) {
            [$pid, $extra] = program_for_meeting($c, $packages, (int) $a['meeting_no']);
            if (!period_locked($a['period']) && (int) $a['program_id'] !== $pid) {
                q('UPDATE attendances SET program_id = ?, is_extra = ? WHERE id = ?', [$pid, (int) $extra, $a['id']]);
                $moved++;
            }
        }
        [$from, $to] = [val('SELECT code FROM programs WHERE id = ?', [$k['program_id']]), val('SELECT code FROM programs WHERE id = ?', [$programId])];
        audit('update', 'class_package', (string) $c['id'], actor_label($actor) . " mengganti program paket kelas {$c['name']}: $from → $to ($moved pertemuan ikut pindah)", ['program' => $from], ['program' => $to, 'attendances' => $moved], null);
    });
}

function set_meetings_before(array $actor, int $classId, int $n): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    if ($n < 0 || $n > 500) {
        throw new Invalid([err('meetings_before', 'Isi 0–500.')]);
    }
    tx(function () use ($actor, $classId, $n) {
        $c = row('SELECT * FROM class_sessions WHERE id = ? FOR UPDATE', [$classId]) ?? throw new Invalid(['Kelas tidak ditemukan.']);
        if ($used = val('SELECT MIN(meeting_no) FROM attendances WHERE class_session_id = ? AND meeting_no <= ?', [$classId, $n])) {
            throw new Invalid([err('meetings_before', "Pertemuan ke-$used sudah ditandatangani di aplikasi; angka ini harus di bawahnya.")]);
        }
        if ((int) $c['meetings_before'] === $n) {
            return;
        }
        q('UPDATE class_sessions SET meetings_before = ? WHERE id = ?', [$n, $classId]);
        audit('update', 'class_session', (string) $classId, actor_label($actor) . " mengubah jumlah pertemuan sebelum aplikasi kelas {$c['name']} menjadi $n", ['meetings_before' => (int) $c['meetings_before']], ['meetings_before' => $n], null);
    });
}

// ---------------------------------------------------------------- tanda tangan

/** Tutor (id) yang dijadwalkan mengajar kelas ini pada tanggal itu. */
function scheduled_tutors(int $classId, string $date): array
{
    return array_map('intval', array_column(rows('SELECT tutor_id, time_block FROM schedules WHERE class_session_id = ? AND day = ? AND valid_from <= ? AND (valid_to IS NULL OR valid_to >= ?) ORDER BY time_block',
        [$classId, day_of($date), $date, $date]), 'tutor_id'));
}

/**
 * Tutor yang digantikan, atau null. Pengganti = penanda tangan bukan tutor kelas ini sama sekali
 * (kelas tim yang bergantian hari tidak dihitung pengganti). Yang digantikan: tutor terjadwal hari itu, atau tutor kelas pertama.
 */
function replaced_tutor(int $classId, string $date, int $tutorId): ?int
{
    $pool = array_map('intval', array_column(rows('SELECT tutor_id FROM class_session_tutor WHERE class_session_id = ? ORDER BY tutor_id', [$classId]), 'tutor_id'));
    if (!$pool || in_array($tutorId, $pool, true)) {
        return null;
    }
    return scheduled_tutors($classId, $date)[0] ?? $pool[0];
}

/** Telat = diisi lebih dari 1×24 jam setelah pertemuan selesai (jam selesai jadwal hari itu; tanpa jadwal: akhir hari). */
function is_late_sign(int $classId, string $date, int $signedAt): bool
{
    $tb = val('SELECT MAX(time_block) FROM schedules WHERE class_session_id = ? AND day = ? AND valid_from <= ? AND (valid_to IS NULL OR valid_to >= ?)', [$classId, day_of($date), $date, $date]);
    $end = strtotime($date . ' ' . ($tb ? slot_end($tb) : '23:59'));
    return $signedAt > $end + 86400;
}

function next_meeting_no(int $classId, int $before): int
{
    $used = array_map('intval', array_column(rows('SELECT meeting_no FROM attendances WHERE class_session_id = ? AND meeting_no > ? ORDER BY meeting_no', [$classId, $before]), 'meeting_no'));
    $n = $before + 1;
    foreach ($used as $u) {
        if ($u !== $n) {
            break;
        }
        $n++;
    }
    return $n;
}

/** Siswa yang boleh dicatat di kelas: siswa kelas sekarang + siswa yang pernah tercatat di absensinya. */
function class_roster(int $classId): array
{
    return rows('SELECT st.id, st.name FROM students st WHERE st.id IN (
        SELECT student_id FROM class_session_student WHERE class_session_id = ?
        UNION SELECT s.student_id FROM attendance_students s JOIN attendances a ON a.id = s.attendance_id WHERE a.class_session_id = ?) ORDER BY st.name', [$classId, $classId]);
}

/** "12:present+gse, 13:absent" (urut id) untuk audit. */
function students_text(array $students): string
{
    ksort($students);
    return implode(', ', array_map(fn ($id, $s) => "$id:{$s['status']}" . ($s['gse'] ? '+gse' : ''), array_keys($students), $students));
}

/** Validasi input tanda tangan; mengembalikan [students rows siap simpan, errors]. */
function parse_attendance_students(int $classId, array $status, array $gse): array
{
    $roster = array_column(class_roster($classId), 'name', 'id');
    $out = [];
    foreach ($status as $sid => $st) {
        if (!isset($roster[(int) $sid]) || !isset(ATT_STATUS[$st])) {
            throw new Invalid([err('students', 'Data kehadiran siswa tidak valid. Muat ulang halaman.')]);
        }
        $out[(int) $sid] = ['status' => $st, 'gse' => !empty($gse[$sid]) && $st === 'present' ? 1 : 0];
    }
    if ($roster && count($out) !== count($roster)) {
        throw new Invalid([err('students', 'Isi kehadiran semua siswa (Hadir / Izin / Absen).')]);
    }
    return $out;
}

/**
 * Tanda tangan satu pertemuan.
 * $in: date, material, status[student_id], gse[student_id], same_day (1 = sengaja 2 pertemuan sehari),
 *      tutor_id & meeting_no (hanya admin).
 */
function sign_meeting(array $actor, int $classId, array $in): int
{
    return tx(function () use ($actor, $classId, $in) {
        $c = row('SELECT * FROM class_sessions WHERE id = ? FOR UPDATE', [$classId]) ?? throw new Invalid(['Kelas tidak ditemukan.']);
        $isAdmin = $actor['role'] === 'admin';
        $tutorId = $isAdmin ? (int) ($in['tutor_id'] ?? 0) : (int) $actor['tutor_id'];
        $date = (string) ($in['date'] ?? '');
        $material = trim((string) ($in['material'] ?? ''));
        $errors = [];
        if (!$tutorId || !val("SELECT 1 FROM tutors WHERE id = ? AND status = 'active'", [$tutorId])) {
            $errors[] = err('tutor_id', 'Pilih tutor yang mengajar.');
        }
        if (!is_date($date)) {
            $errors[] = err('date', 'Tanggal tidak valid.');
        } elseif ($date > today()) {
            $errors[] = err('date', 'Tanggal pertemuan belum terjadi. Tanda tangan setelah kelas berlangsung.');
        } elseif ($date < $c['start_date'] && !$isAdmin) {
            $errors[] = err('date', 'Tanggal sebelum kelas dimulai (' . fmt_date($c['start_date']) . ').');
        } elseif ($c['end_date'] && $date > $c['end_date']) {
            $errors[] = err('date', 'Kelas sudah selesai per ' . fmt_date($c['end_date']) . '.');
        }
        if (mb_strlen($material) > 255) {
            $errors[] = err('material', 'Materi maksimal 255 karakter.');
        }
        if ($errors) {
            throw new Invalid($errors);
        }
        $period = period_of($date);
        if (period_locked($period)) {
            if (!$isAdmin) {
                throw new Invalid([err('date', 'Periode gaji ' . period_label($period) . ' sudah dikunci admin. Hubungi admin untuk absen susulan.')]);
            }
            $period = open_period_for($date);
        }
        if (empty($in['same_day']) && ($no = val('SELECT meeting_no FROM attendances WHERE class_session_id = ? AND date = ?', [$classId, $date]))) {
            throw new Invalid([err('same_day', "Kelas ini sudah punya pertemuan ke-$no pada " . fmt_date($date) . '. Centang "Memang 2 pertemuan di hari yang sama" jika benar.')]);
        }
        $students = parse_attendance_students($classId, (array) ($in['status'] ?? []), (array) ($in['gse'] ?? []));
        $before = (int) $c['meetings_before'];
        $no = ($isAdmin && !empty($in['meeting_no'])) ? (int) $in['meeting_no'] : next_meeting_no($classId, $before);
        if ($no <= $before) {
            throw new Invalid([err('meeting_no', "Pertemuan 1–$before tercatat sebelum aplikasi dipakai.")]);
        }
        $packages = class_packages($classId);
        [$programId, $extra] = program_for_meeting($c, $packages, $no);
        $replaced = replaced_tutor($classId, $date, $tutorId);
        try {
            $id = insert('attendances', [
                'class_session_id' => $classId, 'meeting_no' => $no, 'date' => $date, 'period' => $period, 'tutor_id' => $tutorId,
                'replaced_tutor_id' => $replaced, 'program_id' => $programId, 'material' => $material ?: null,
                'is_late' => (int) is_late_sign($classId, $date, time()), 'is_extra' => (int) $extra, 'signed_by' => $actor['id'],
                'unpaid_reason' => empty($in['unpaid']) ? null : TUTOR_UNPAID, 'unpaid_by' => empty($in['unpaid']) ? null : $actor['id'],
            ]);
        } catch (PDOException $e) {
            if (is_duplicate_key($e)) {
                throw new Invalid([err('meeting_no', "Pertemuan ke-$no kelas ini sudah ditandatangani. Muat ulang halaman.")]);
            }
            throw $e;
        }
        foreach ($students as $sid => $s) {
            insert('attendance_students', ['attendance_id' => $id, 'student_id' => $sid, ...$s]);
        }
        $tutorName = val('SELECT u.name FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$tutorId]);
        $text = actor_label($actor) . " menandatangani pertemuan ke-$no kelas {$c['name']} " . fmt_date($date) . ($isAdmin ? " atas nama $tutorName" : '')
            . ($replaced ? ' (pengganti ' . val('SELECT u.name FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$replaced]) . ')' : '');
        audit('create', 'attendance', (string) $id, $text . (empty($in['unpaid']) ? '' : ' · tidak dibayar'), null, ['meeting_no' => $no, 'date' => $date, 'tutor' => $tutorName, 'material' => $material ?: null, 'students' => students_text($students), 'unpaid' => !empty($in['unpaid'])], $tutorId);
        if ($replaced) {
            notify([tutor_user_id($replaced)], 'Digantikan: ' . $c['name'], "$tutorName menandatangani pertemuan ke-$no kelas {$c['name']} " . fmt_date($date) . ' menggantikan Anda. Lapor admin jika ini keliru.', '/absen/' . $classId);
        }
        if ($extra) {
            notify(admin_user_ids(), 'Di luar paket: ' . $c['name'], "Pertemuan ke-$no kelas {$c['name']} melebihi paket. Perpanjang paket jika siswa lanjut.", '/absen/' . $classId);
        }
        return $id;
    });
}

/** Absensi yang boleh diubah: milik tutor itu (atau admin) dan periodenya belum dikunci. */
function lock_attendance(array $actor, int $id): array
{
    $a = row('SELECT a.*, c.name AS class_name FROM attendances a JOIN class_sessions c ON c.id = a.class_session_id WHERE a.id = ? FOR UPDATE', [$id]) ?? throw new Invalid(['Absensi tidak ditemukan.']);
    if (!can_act_for_tutor($actor, (int) $a['tutor_id'])) {
        throw new Forbidden();
    }
    if (period_locked($a['period'])) {
        throw new Invalid(['Periode gaji ' . period_label($a['period']) . ' sudah dikunci. Hubungi admin.']);
    }
    return $a;
}

/** Ubah tanggal, materi, dan kehadiran siswa pertemuan yang sudah ditandatangani. */
function update_attendance(array $actor, int $id, array $in): void
{
    tx(function () use ($actor, $id, $in) {
        $a = lock_attendance($actor, $id);
        $date = (string) ($in['date'] ?? '');
        $material = trim((string) ($in['material'] ?? ''));
        if (!is_date($date) || $date > today()) {
            throw new Invalid([err('date', 'Tanggal tidak valid atau belum terjadi.')]);
        }
        if (mb_strlen($material) > 255) {
            throw new Invalid([err('material', 'Materi maksimal 255 karakter.')]);
        }
        $period = $a['period'];
        if ($date !== $a['date']) {
            $period = period_of($date);
            if (period_locked($period)) {
                throw new Invalid([err('date', 'Periode gaji tanggal itu sudah dikunci.')]);
            }
        }
        $students = parse_attendance_students((int) $a['class_session_id'], (array) ($in['status'] ?? []), (array) ($in['gse'] ?? []));
        $oldStudents = array_column(rows('SELECT student_id, status, gse FROM attendance_students WHERE attendance_id = ?', [$id]), null, 'student_id');
        $replaced = replaced_tutor((int) $a['class_session_id'], $date, (int) $a['tutor_id']);
        $late = (int) is_late_sign((int) $a['class_session_id'], $date, strtotime($a['created_at']));
        [$reason, $by] = [$a['unpaid_reason'], $a['unpaid_by']];
        if ($actor['role'] !== 'admin' && !empty($in['unpaid']) !== ($reason !== null)) {
            if ($reason !== null && $by && val('SELECT role FROM users WHERE id = ?', [$by]) === 'admin') {
                throw new Invalid([err('unpaid', 'Pertemuan ini ditandai tidak dibayar oleh admin. Hubungi admin untuk mengubahnya.')]);
            }
            [$reason, $by] = empty($in['unpaid']) ? [null, null] : [TUTOR_UNPAID, $actor['id']];
        }
        q('UPDATE attendances SET date = ?, period = ?, material = ?, replaced_tutor_id = ?, is_late = ?, unpaid_reason = ?, unpaid_by = ? WHERE id = ?', [$date, $period, $material ?: null, $replaced, $late, $reason, $by, $id]);
        q('DELETE FROM attendance_students WHERE attendance_id = ?', [$id]);
        foreach ($students as $sid => $s) {
            insert('attendance_students', ['attendance_id' => $id, 'student_id' => $sid, ...$s]);
        }
        $old = ['date' => $a['date'], 'material' => $a['material'], 'students' => students_text($oldStudents), 'unpaid_reason' => $a['unpaid_reason']];
        $new = ['date' => $date, 'material' => $material ?: null, 'students' => students_text($students), 'unpaid_reason' => $reason];
        [$b, $af] = diff_cols($old, $new);
        if ($af) {
            audit('update', 'attendance', (string) $id, actor_label($actor) . " mengubah absensi pertemuan ke-{$a['meeting_no']} kelas {$a['class_name']}", $b, $af, (int) $a['tutor_id']);
        }
    });
}

function cancel_attendance(array $actor, int $id): void
{
    tx(function () use ($actor, $id) {
        $a = lock_attendance($actor, $id);
        q('DELETE FROM attendances WHERE id = ?', [$id]);
        audit('delete', 'attendance', (string) $id, actor_label($actor) . " membatalkan tanda tangan pertemuan ke-{$a['meeting_no']} kelas {$a['class_name']} " . fmt_date($a['date']),
            ['meeting_no' => (int) $a['meeting_no'], 'date' => $a['date'], 'tutor_id' => (int) $a['tutor_id']], null, (int) $a['tutor_id']);
        if ($actor['role'] === 'admin') {
            notify([tutor_user_id((int) $a['tutor_id'])], 'Tanda tangan dibatalkan: ' . $a['class_name'], actor_label($actor) . " membatalkan tanda tangan Anda di pertemuan ke-{$a['meeting_no']} " . fmt_date($a['date']) . '.', '/absen/' . $a['class_session_id']);
        }
    });
}

/** Admin menandai pertemuan tidak dibayar (alasan wajib) atau mengembalikannya (alasan kosong). */
function set_unpaid(array $actor, int $id, string $reason): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    $reason = trim($reason);
    if (mb_strlen($reason) > 255) {
        throw new Invalid(['Alasan maksimal 255 karakter.']);
    }
    tx(function () use ($actor, $id, $reason) {
        $a = lock_attendance($actor, $id);
        if ((string) $a['unpaid_reason'] === $reason) {
            return;
        }
        q('UPDATE attendances SET unpaid_reason = ?, unpaid_by = ? WHERE id = ?', [$reason ?: null, $reason ? $actor['id'] : null, $id]);
        $text = actor_label($actor) . ($reason ? " menandai tidak dibayar: pertemuan ke-{$a['meeting_no']} kelas {$a['class_name']} · $reason" : " mengembalikan status dibayar pertemuan ke-{$a['meeting_no']} kelas {$a['class_name']}");
        audit('update', 'attendance', (string) $id, $text, ['unpaid_reason' => $a['unpaid_reason']], ['unpaid_reason' => $reason ?: null], (int) $a['tutor_id']);
        notify([tutor_user_id((int) $a['tutor_id'])], $reason ? 'Pertemuan tidak dibayar' : 'Pertemuan dibayar kembali', $text, '/absen/riwayat');
    });
}

/** Fee manual satu pertemuan (tutor tamu / bayaran khusus). Kosong = kembali ke tarif. */
function set_fee_override(array $actor, int $id, string $fee): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    $fee = trim(str_replace(['.', ' ', 'Rp'], '', $fee));
    if ($fee !== '' && (!ctype_digit($fee) || strlen($fee) > 9)) {
        throw new Invalid([err('fee_override', 'Fee manual harus angka rupiah, mis. 150000.')]);
    }
    if ($fee !== '' && (int) $fee === 0) {
        throw new Invalid([err('fee_override', 'Fee manual tidak boleh 0. Kalau pertemuan ini tidak dibayar, isi alasan tidak dibayar.')]);
    }
    $value = $fee === '' ? null : (float) $fee;
    tx(function () use ($actor, $id, $value) {
        $a = lock_attendance($actor, $id);
        if (($a['fee_override'] === null ? null : (float) $a['fee_override']) === $value) {
            return;
        }
        q('UPDATE attendances SET fee_override = ? WHERE id = ?', [$value, $id]);
        $text = actor_label($actor) . ($value === null ? ' menghapus fee manual' : ' mengisi fee manual Rp' . fmt_num($value, 0)) . " pertemuan ke-{$a['meeting_no']} kelas {$a['class_name']}";
        audit('update', 'attendance', (string) $id, $text, ['fee_override' => $a['fee_override']], ['fee_override' => $value], (int) $a['tutor_id']);
    });
}

/** Form admin "status bayar": fee manual + alasan tidak dibayar, disimpan bersama. */
function adjust_pay(array $actor, int $id, string $fee, string $reason): void
{
    tx(function () use ($actor, $id, $fee, $reason) {
        set_fee_override($actor, $id, $fee);
        set_unpaid($actor, $id, $reason);
    });
}

// ---------------------------------------------------------------- tarif & fee

/** Semua versi tarif tutor-tutor ini: [tutor_id][program_id] = list (valid_from naik). */
function load_rates(array $tutorIds): array
{
    $out = [];
    foreach (rows('SELECT * FROM tutor_rates WHERE tutor_id IN (' . in_list($tutorIds) . ') ORDER BY valid_from', $tutorIds) as $r) {
        $out[(int) $r['tutor_id']][(int) $r['program_id']][] = $r;
    }
    return $out;
}

function rate_at(array $rates, int $tutorId, int $programId, string $date): ?float
{
    $rate = null;
    foreach ($rates[$tutorId][$programId] ?? [] as $r) {
        if ($r['valid_from'] <= $date) {
            $rate = (float) $r['rate'];
        }
    }
    return $rate;
}

function is_salaried(array $tutor, string $date): bool
{
    return $tutor['pay_type'] === 'salaried' && ($tutor['salaried_since'] === null || $tutor['salaried_since'] <= $date)
        && ($tutor['salaried_until'] === null || $date <= $tutor['salaried_until']);
}

/**
 * Lengkapi baris absensi dengan fee & pay_status. Periode terkunci memakai nilai beku;
 * periode terbuka dihitung dari tarif yang berlaku pada tanggal pertemuan.
 */
function with_fees(array $atts): array
{
    $tutorIds = array_values(array_unique(array_map(fn ($a) => (int) $a['tutor_id'], $atts)));
    $rates = load_rates($tutorIds);
    $tutors = array_column(rows('SELECT id, pay_type, salaried_since, salaried_until FROM tutors WHERE id IN (' . in_list($tutorIds) . ')', $tutorIds), null, 'id');
    foreach ($atts as &$a) {
        if ($a['pay_status'] !== null) {
            $a['fee'] = (float) $a['fee'];
            continue;
        }
        if ($a['unpaid_reason'] !== null) {
            [$a['fee'], $a['pay_status']] = [0.0, 'unpaid'];
        } elseif ($a['fee_override'] !== null) {
            [$a['fee'], $a['pay_status']] = [(float) $a['fee_override'], 'paid'];
        } elseif (is_salaried($tutors[$a['tutor_id']], $a['date'])) {
            [$a['fee'], $a['pay_status']] = [0.0, 'salaried'];
        } else {
            $r = rate_at($rates, (int) $a['tutor_id'], (int) $a['program_id'], $a['date']);
            [$a['fee'], $a['pay_status']] = $r === null ? [0.0, 'no_rate'] : [$r, 'paid'];
        }
    }
    return $atts;
}

/** Dampak perubahan tarif ke absensi periode terbuka: [jumlah pertemuan, selisih total]. */
function rate_change_impact(int $tutorId, int $programId, float $rate, string $from): array
{
    $next = val('SELECT MIN(valid_from) FROM tutor_rates WHERE tutor_id = ? AND program_id = ? AND valid_from > ?', [$tutorId, $programId, $from]);
    $atts = with_fees(rows('SELECT a.* FROM attendances a WHERE a.tutor_id = ? AND a.program_id = ? AND a.date >= ?' . ($next ? ' AND a.date < ?' : '')
        . ' AND a.pay_status IS NULL AND a.fee_override IS NULL', array_filter([$tutorId, $programId, $from, $next])));
    $n = 0;
    $delta = 0.0;
    foreach ($atts as $a) {
        if (in_array($a['pay_status'], ['paid', 'no_rate'], true)) {
            $n++;
            $delta += $rate - $a['fee'];
        }
    }
    return [$n, $delta];
}

function save_rate(array $actor, int $tutorId, int $programId, string $rate, string $from): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    $value = str_replace(['.', ' ', 'Rp'], '', $rate);
    $errors = [];
    if (!preg_match('/^\d{1,9}$/', $value)) {
        $errors[] = err('rate', 'Tarif berupa angka rupiah tanpa koma, mis. 60000.');
    }
    if (!is_date($from)) {
        $errors[] = err('valid_from', 'Tanggal berlaku tidak valid.');
    }
    if (!val('SELECT 1 FROM programs WHERE id = ?', [$programId]) || !val('SELECT 1 FROM tutors WHERE id = ?', [$tutorId])) {
        $errors[] = err('program_id', 'Tutor atau program tidak ditemukan.');
    }
    if ($errors) {
        throw new Invalid($errors);
    }
    tx(function () use ($actor, $tutorId, $programId, $value, $from) {
        $old = row('SELECT * FROM tutor_rates WHERE tutor_id = ? AND program_id = ? AND valid_from = ? FOR UPDATE', [$tutorId, $programId, $from]);
        if ($old && (float) $old['rate'] === (float) $value) {
            return;
        }
        if ($old) {
            q('UPDATE tutor_rates SET rate = ?, created_by = ? WHERE id = ?', [$value, $actor['id'], $old['id']]);
        } else {
            insert('tutor_rates', ['tutor_id' => $tutorId, 'program_id' => $programId, 'rate' => $value, 'valid_from' => $from, 'created_by' => $actor['id']]);
        }
        $who = val('SELECT u.name FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$tutorId]);
        $code = val('SELECT code FROM programs WHERE id = ?', [$programId]);
        audit($old ? 'update' : 'create', 'tutor_rate', "$tutorId|$programId|$from", actor_label($actor) . " mengubah tarif $who untuk $code menjadi Rp" . fmt_num((float) $value, 0) . ' berlaku ' . fmt_date($from),
            $old ? ['rate' => (float) $old['rate']] : null, ['rate' => (float) $value, 'valid_from' => $from], $tutorId);
    });
}

/** @return string|null peringatan untuk admin */
function save_pay_type(array $actor, int $tutorId, string $type, string $since, string $until): ?string
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    $errors = [];
    if (!in_array($type, ['per_meeting', 'salaried', 'guest'], true)) {
        $errors[] = err('pay_type', 'Pilih jenis gaji.');
    }
    foreach (['salaried_since' => $since, 'salaried_until' => $until] as $f => $d) {
        if ($d !== '' && !is_date($d)) {
            $errors[] = err($f, 'Tanggal tidak valid.');
        }
    }
    if ($since !== '' && $until !== '' && $until < $since) {
        $errors[] = err('salaried_until', 'Tanggal selesai sebelum tanggal mulai.');
    }
    if ($errors) {
        throw new Invalid($errors);
    }
    $new = ['pay_type' => $type, 'salaried_since' => $type === 'salaried' ? ($since ?: null) : null, 'salaried_until' => $type === 'salaried' ? ($until ?: null) : null];
    return tx(function () use ($actor, $tutorId, $new) {
        $t = row('SELECT t.pay_type, t.salaried_since, t.salaried_until, u.name FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.id = ? FOR UPDATE', [$tutorId]) ?? throw new Invalid(['Tutor tidak ditemukan.']);
        [$b, $a] = diff_cols(array_intersect_key($t, $new), $new);
        if (!$a) {
            return null;
        }
        q('UPDATE tutors SET pay_type = ?, salaried_since = ?, salaried_until = ? WHERE id = ?', [...array_values($new), $tutorId]);
        audit('update', 'tutor', (string) $tutorId, actor_label($actor) . " mengubah jenis tutor {$t['name']} menjadi " . PAY_TYPE_LABEL[$new['pay_type']], $b, $a, $tutorId);
        $n = $t['pay_type'] === 'guest' && $new['pay_type'] !== 'guest' ? count(active_classes_of_tutor($tutorId)) : 0;
        return $n ? "{$t['name']} masih mengajar $n kelas aktif yang dijadwalkan tanpa availability. Isi availability-nya dulu sebelum mengubah jadwal kelas itu, kalau tidak perubahan jadwal akan ditolak." : null;
    });
}

// ---------------------------------------------------------------- rekap & kunci periode

const ATT_SELECT = "SELECT a.*, c.name AS class_name, c.class_type, p.code AS program_code, p.name AS program_name,
    u.name AS tutor_name, ru.name AS replaced_name, su.name AS signer_name, (SELECT role FROM users WHERE id = a.unpaid_by) AS unpaid_by_role,
    (SELECT COUNT(*) FROM attendance_students s WHERE s.attendance_id = a.id AND s.status = 'present') AS present_count,
    (SELECT COUNT(*) FROM attendance_students s WHERE s.attendance_id = a.id) AS student_count
    FROM attendances a
    JOIN class_sessions c ON c.id = a.class_session_id
    JOIN programs p ON p.id = a.program_id
    JOIN tutors t ON t.id = a.tutor_id JOIN users u ON u.id = t.user_id
    LEFT JOIN tutors rt ON rt.id = a.replaced_tutor_id LEFT JOIN users ru ON ru.id = rt.user_id
    JOIN users su ON su.id = a.signed_by";

function lock_period(array $actor, string $period): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    tx(function () use ($actor, $period) {
        if (val('SELECT 1 FROM payroll_periods WHERE period = ? FOR UPDATE', [$period])) {
            return;
        }
        if (today() < period_range($period)[1]) {
            throw new Invalid(['Periode baru bisa dikunci mulai tanggal ' . fmt_date(period_range($period)[1]) . '.']);
        }
        $atts = with_fees(rows('SELECT a.* FROM attendances a WHERE a.period = ? FOR UPDATE', [$period]));
        $missing = array_filter($atts, fn ($a) => $a['pay_status'] === 'no_rate');
        if ($missing) {
            throw new Invalid([count($missing) . ' pertemuan belum punya tarif. Isi tarifnya di halaman Tarif atau isi fee manual di Detail pertemuan.']);
        }
        foreach ($atts as $a) {
            q('UPDATE attendances SET fee = ?, pay_status = ? WHERE id = ?', [$a['fee'], $a['pay_status'], $a['id']]);
        }
        insert('payroll_periods', ['period' => $period, 'locked_at' => date('Y-m-d H:i:s'), 'locked_by' => $actor['id']]);
        $total = array_sum(array_column($atts, 'fee'));
        audit('lock', 'payroll_period', $period, actor_label($actor) . ' mengunci periode gaji ' . period_label($period) . ': ' . count($atts) . ' pertemuan, Rp' . fmt_num($total, 0), null, ['meetings' => count($atts), 'total' => $total], null);
    });
}

function unlock_period(array $actor, string $period): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    tx(function () use ($actor, $period) {
        if (!val('SELECT 1 FROM payroll_periods WHERE period = ? FOR UPDATE', [$period])) {
            return;
        }
        q('DELETE FROM payroll_periods WHERE period = ?', [$period]);
        q('UPDATE attendances SET fee = NULL, pay_status = NULL WHERE period = ?', [$period]);
        audit('unlock', 'payroll_period', $period, actor_label($actor) . ' membuka kunci periode gaji ' . period_label($period) . ' (fee dihitung ulang dari tarif)', null, null, null);
    });
}

/** Ringkasan per tutor × program: [tutor_id => [name, pay_type, programs => [code => [n, fee]], n, total, flags]]. */
function rekap_summary(array $atts): array
{
    $out = [];
    foreach ($atts as $a) {
        $t = &$out[$a['tutor_id']];
        $t['name'] ??= $a['tutor_name'];
        $t['n'] = ($t['n'] ?? 0) + 1;
        $t['total'] = ($t['total'] ?? 0) + $a['fee'];
        $p = &$t['programs'][$a['program_code']];
        $p['n'] = ($p['n'] ?? 0) + 1;
        $p['fee'] = ($p['fee'] ?? 0) + $a['fee'];
        $t['status'][$a['pay_status']] = ($t['status'][$a['pay_status']] ?? 0) + 1;
        unset($t, $p);
    }
    uasort($out, fn ($a, $b) => strcmp($a['name'], $b['name']));
    return $out;
}
