<?php
defined('APP') || exit;

// Pemuat data bersama + perhitungan pertemuan (pertemuan tidak disimpan, dihitung saat dibutuhkan).

const SCHEDULE_SELECT = "SELECT s.id, s.class_session_id, s.classroom_id, s.day, s.time_block, s.tutor_id, s.valid_from, s.valid_to,
    c.name AS class_name, c.cell_label, c.class_type, c.status AS class_status, ct.code AS type_code, p.code AS program_code, p.id AS program_id,
    r.name AS room_name, r.kind AS room_kind, u.name AS tutor_name,
    (SELECT GROUP_CONCAT(st.name ORDER BY st.name SEPARATOR ', ') FROM class_session_student x JOIN students st ON st.id = x.student_id WHERE x.class_session_id = c.id) AS students
    FROM schedules s
    JOIN class_sessions c ON c.id = s.class_session_id
    JOIN class_types ct ON ct.value = c.class_type
    JOIN programs p ON p.id = c.program_id
    JOIN classrooms r ON r.id = s.classroom_id
    JOIN tutors t ON t.id = s.tutor_id
    JOIN users u ON u.id = t.user_id";

const BOOKING_SELECT = "SELECT b.*, r.name AS room_name, r.kind AS room_kind, u.name AS tutor_name, cu.name AS creator_name,
    c.name AS class_name, c.cell_label, ct.code AS type_code, p.code AS program_code,
    sk.date AS skip_date, sk.time_block AS skip_time_block,
    (SELECT GROUP_CONCAT(st.name ORDER BY st.name SEPARATOR ', ') FROM class_session_student x JOIN students st ON st.id = x.student_id WHERE x.class_session_id = c.id) AS students,
    (SELECT rp.id FROM room_bookings rp WHERE rp.replaces_skip_id = b.id LIMIT 1) AS replacement_id
    FROM room_bookings b
    JOIN classrooms r ON r.id = b.classroom_id
    JOIN users cu ON cu.id = b.created_by
    LEFT JOIN tutors t ON t.id = b.tutor_id
    LEFT JOIN users u ON u.id = t.user_id
    LEFT JOIN class_sessions c ON c.id = b.class_session_id
    LEFT JOIN class_types ct ON ct.value = c.class_type
    LEFT JOIN programs p ON p.id = c.program_id
    LEFT JOIN room_bookings sk ON sk.id = b.replaces_skip_id";

/** Jadwal yang masa berlakunya menyentuh [from, to]. $extra = klausa AND tambahan. */
function load_schedules(string $from, string $to, string $extra = '', array $params = []): array
{
    return rows(SCHEDULE_SELECT . ' WHERE s.valid_from <= ? AND (s.valid_to IS NULL OR s.valid_to >= ?)' . $extra . ' ORDER BY s.time_block, c.name', [$to, $from, ...$params]);
}

function load_bookings(string $from, string $to, string $extra = '', array $params = []): array
{
    return rows(BOOKING_SELECT . ' WHERE b.date BETWEEN ? AND ?' . $extra . ' ORDER BY b.date, b.time_block', [$from, $to, ...$params]);
}

/** Tanggal-tanggal di [from, to] yang jatuh pada $day dan masuk masa berlaku [vf, vt]. */
function schedule_dates(string $day, string $vf, ?string $vt, string $from, string $to): array
{
    $start = max($from, $vf);
    $end = $vt === null ? $to : min($to, $vt);
    if ($start > $end) {
        return [];
    }
    $offset = (array_search($day, DAYS, true) - ((int) date('N', strtotime($start)) - 1) + 7) % 7;
    $out = [];
    for ($d = add_days($start, $offset); $d <= $end; $d = add_days($d, 7)) {
        $out[] = $d;
    }
    return $out;
}

/**
 * Semua pertemuan & booking di [from, to].
 * status: attend (dikonfirmasi) | skip (belum konfirmasi; ruangan boleh dibooking) | libur | postpone (reguler)
 *         · pengganti | pindah (pengganti postpone) · booking (sekali pakai tanpa kelas).
 * $confirmations: baris meeting_confirmations (load_confirmations).
 * held = dihitung sebagai pertemuan terlaksana (9.2).
 */
function meetings(array $schedules, array $bookings, string $from, string $to, array $confirmations = []): array
{
    $confirmed = [];
    foreach ($confirmations as $c) {
        $confirmed[$c['schedule_id'] . '|' . $c['date']] = $c;
    }
    $skips = [];
    foreach ($bookings as $b) {
        if ($b['type'] === 'regular_skip') {
            $skips[$b['schedule_id'] . '|' . $b['date']] = $b;
        }
    }
    $out = [];
    foreach ($schedules as $s) {
        foreach (schedule_dates($s['day'], $s['valid_from'], $s['valid_to'], $from, $to) as $d) {
            $skip = $skips[$s['id'] . '|' . $d] ?? null;
            $conf = $skip ? null : ($confirmed[$s['id'] . '|' . $d] ?? null);
            $out[] = [
                'date' => $d, 'time_block' => $s['time_block'], 'kind' => 'regular',
                'status' => $skip ? $skip['skip_kind'] : ($conf ? 'attend' : 'skip'), 'held' => !$skip, 'confirmation' => $conf,
                'tutor_id' => (int) $s['tutor_id'], 'classroom_id' => (int) $s['classroom_id'],
                'class_session_id' => (int) $s['class_session_id'],
                'schedule' => $s, 'skip' => $skip, 'booking' => null,
            ];
        }
    }
    foreach ($bookings as $b) {
        if ($b['type'] !== 'temporary' || $b['date'] < $from || $b['date'] > $to) {
            continue;
        }
        $isClass = $b['class_session_id'] !== null;
        $moved = $isClass && $b['skip_date'] === $b['date'] && $b['skip_time_block'] === $b['time_block'];
        $out[] = [
            'date' => $b['date'], 'time_block' => $b['time_block'], 'kind' => $isClass ? 'replacement' : 'booking',
            'status' => $isClass ? ($moved ? 'pindah' : 'pengganti') : 'booking', 'held' => $isClass,
            'tutor_id' => $b['tutor_id'] === null ? null : (int) $b['tutor_id'], 'classroom_id' => (int) $b['classroom_id'],
            'class_session_id' => $isClass ? (int) $b['class_session_id'] : null,
            'schedule' => null, 'skip' => null, 'booking' => $b, 'confirmation' => null,
        ];
    }
    usort($out, fn ($a, $b) => [$a['date'], $a['time_block']] <=> [$b['date'], $b['time_block']]);
    return $out;
}

/** Konfirmasi Attend di [from, to] (dengan nama pengonfirmasi). */
function load_confirmations(string $from, string $to, string $extra = '', array $params = []): array
{
    return rows('SELECT mc.*, u.name AS confirmer_name FROM meeting_confirmations mc JOIN users u ON u.id = mc.confirmed_by WHERE mc.date BETWEEN ? AND ?' . $extra, [$from, $to, ...$params]);
}

/** Versi availability yang berlaku pada $datetime dari daftar versi satu sel. */
function availability_at(array $versions, string $datetime): string
{
    foreach ($versions as $v) {
        if ($v['valid_from'] <= $datetime && ($v['valid_to'] === null || $datetime < $v['valid_to'])) {
            return $v['status'];
        }
    }
    return '';
}

function time_blocks(bool $activeOnly = true): array
{
    return rows('SELECT * FROM time_blocks' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, time_block');
}

function class_types(): array
{
    static $types = null;
    return $types ??= array_column(rows('SELECT * FROM class_types'), null, 'value');
}

/** Postpone yang belum punya pertemuan pengganti. */
function unscheduled_postpones(?int $tutorId = null): array
{
    return rows(BOOKING_SELECT . " WHERE b.type = 'regular_skip' AND b.skip_kind = 'postpone'
        AND NOT EXISTS (SELECT 1 FROM room_bookings x WHERE x.replaces_skip_id = b.id)" . ($tutorId ? ' AND b.tutor_id = ?' : '') . ' ORDER BY b.date', $tutorId ? [$tutorId] : []);
}

/** Nama kelas untuk skip (skip menyimpan schedule_id, bukan class_session_id). */
function schedule_info(int $scheduleId): ?array
{
    return row(SCHEDULE_SELECT . ' WHERE s.id = ?', [$scheduleId]);
}

function tutor_options(bool $activeOnly = true): array
{
    return rows("SELECT t.id, u.name, t.gender, t.status, t.preference_notes FROM tutors t JOIN users u ON u.id = t.user_id" . ($activeOnly ? " WHERE t.status = 'active'" : '') . ' ORDER BY u.name');
}
