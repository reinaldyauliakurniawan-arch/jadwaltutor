<?php
defined('APP') || exit;

// Dashboard occupancy (bagian 9). load_metric_data = 6 query; compute_metrics murni.

function load_metric_data(string $from, string $to): array
{
    return [
        'tutors' => array_column(rows("SELECT t.id, u.name FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.status = 'active' AND t.pay_type <> 'guest' ORDER BY u.name"), 'name', 'id'),
        'time_blocks' => rows('SELECT * FROM time_blocks'),
        'rooms' => array_column(rows("SELECT id, name, kind FROM classrooms WHERE kind = 'physical' AND is_active = 1 ORDER BY name"), null, 'id'),
        'schedules' => rows('SELECT id, class_session_id, classroom_id, tutor_id, day, time_block, valid_from, valid_to FROM schedules
            WHERE valid_from <= ? AND (valid_to IS NULL OR valid_to >= ?)', [$to, $from]),
        // Termasuk semua Postpone tanpa pengganti (untuk kartu ringkasan), apa pun tanggalnya.
        'bookings' => rows("SELECT b.id, b.classroom_id, b.schedule_id, b.class_session_id, b.replaces_skip_id, b.date, b.time_block, b.type, b.skip_kind, b.tutor_id,
            sk.date AS skip_date, sk.time_block AS skip_time_block,
            (b.type = 'regular_skip' AND b.skip_kind = 'postpone' AND NOT EXISTS (SELECT 1 FROM room_bookings x WHERE x.replaces_skip_id = b.id)) AS unscheduled
            FROM room_bookings b LEFT JOIN room_bookings sk ON sk.id = b.replaces_skip_id
            WHERE b.date BETWEEN ? AND ? OR (b.type = 'regular_skip' AND b.skip_kind = 'postpone' AND NOT EXISTS (SELECT 1 FROM room_bookings x WHERE x.replaces_skip_id = b.id))", [$from, $to]),
        'availability' => rows("SELECT tutor_id, day, time_block, valid_from, valid_to FROM tutor_availability
            WHERE status = 'available' AND valid_from <= ? AND (valid_to IS NULL OR valid_to > ?)", [$to . ' 23:59:59', $from . ' 00:00:00']),
    ];
}

function pct(int $num, int $den): ?float
{
    return $den === 0 ? null : $num / $den * 100;
}

/**
 * Occupancy tutor: |T| / |A ∪ T|. Occupancy ruangan: |U| / (H × S + |U di slot tambahan|).
 * $bucket: 'week' | 'month' untuk tren.
 */
function compute_metrics(array $data, string $from, string $to, string $bucket = 'week'): array
{
    $tutors = $data['tutors'];
    $rooms = $data['rooms'];
    $standard = [];
    foreach ($data['time_blocks'] as $tb) {
        if ($tb['is_standard'] && $tb['is_active']) {
            $standard[$tb['time_block']] = true;
        }
    }
    $S = count($standard);

    $T = $A = $U = [];
    $held = 0;
    foreach (meetings($data['schedules'], $data['bookings'], $from, $to) as $m) {
        $key = $m['date'] . '|' . $m['time_block'];
        if ($m['held']) {
            $held++;
            if ($m['tutor_id'] !== null && isset($tutors[$m['tutor_id']])) {
                $T[$m['tutor_id']][$key] = true;
            }
        }
        if (($m['held'] || $m['kind'] === 'booking') && isset($rooms[$m['classroom_id']])) {
            $U[$m['classroom_id']][$key] = true;
        }
    }
    foreach ($data['availability'] as $v) {
        if (!isset($tutors[$v['tutor_id']])) {
            continue;
        }
        $vt = $v['valid_to'] === null ? null : substr($v['valid_to'], 0, 10);
        foreach (schedule_dates($v['day'], substr($v['valid_from'], 0, 10), $vt, $from, $to) as $d) {
            $at = $d . ' ' . slot_start($v['time_block']) . ':00';
            if ($v['valid_from'] <= $at && ($v['valid_to'] === null || $at < $v['valid_to'])) {
                $A[$v['tutor_id']][$d . '|' . $v['time_block']] = true;
            }
        }
    }

    $bucketOf = fn (string $d) => $bucket === 'week' ? week_start($d) : substr($d, 0, 7) . '-01';
    $buckets = [];
    for ($d = $from; $d <= $to; $d = add_days($d, 1)) {
        $b = $bucketOf($d);
        $buckets[$b] ??= ['start' => $b, 'days' => 0, 'tn' => 0, 'td' => 0, 'rn' => 0, 'rextra' => 0];
        $buckets[$b]['days']++;
    }

    $tutorRows = [];
    $sumT = $sumD = 0;
    foreach ($tutors as $id => $name) {
        $t = $T[$id] ?? [];
        $a = $A[$id] ?? [];
        $union = $a + $t;
        foreach ($union as $key => $_) {
            $b = $bucketOf(substr($key, 0, 10));
            $buckets[$b]['td']++;
            if (isset($t[$key])) {
                $buckets[$b]['tn']++;
            }
        }
        $tutorRows[$id] = ['id' => $id, 'name' => $name, 'available' => count($a), 'held' => count($t), 'denom' => count($union), 'occ' => pct(count($t), count($union))];
        $sumT += count($t);
        $sumD += count($union);
    }

    $H = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
    $roomRows = [];
    $sumU = $sumR = 0;
    foreach ($rooms as $id => $r) {
        $u = $U[$id] ?? [];
        $extra = 0;
        foreach ($u as $key => $_) {
            $b = $bucketOf(substr($key, 0, 10));
            $buckets[$b]['rn']++;
            if (!isset($standard[substr($key, 11)])) {
                $extra++;
                $buckets[$b]['rextra']++;
            }
        }
        $cap = $H * $S + $extra;
        $roomRows[$id] = ['id' => $id, 'name' => $r['name'], 'used' => count($u), 'capacity' => $cap, 'occ' => pct(count($u), $cap)];
        $sumU += count($u);
        $sumR += $cap;
    }

    $trend = [];
    foreach ($buckets as $b) {
        $trend[] = [
            'start' => $b['start'],
            'tutor' => pct($b['tn'], $b['td']),
            'room' => pct($b['rn'], $b['days'] * $S * count($rooms) + $b['rextra']),
        ];
    }

    return [
        'tutors' => $tutorRows,
        'rooms' => $roomRows,
        'tutor_occ' => pct($sumT, $sumD),
        'room_occ' => pct($sumU, $sumR),
        'held' => $held,
        'tutor_count' => count($tutors),
        'trend' => $trend,
    ];
}

/** Occupancy 4 minggu terakhir per tutor aktif (rekomendasi 6.7). */
function tutor_occupancy_recent(): array
{
    $to = today();
    $from = add_days($to, -27);
    return array_column(compute_metrics(load_metric_data($from, $to), $from, $to)['tutors'], 'occ', 'id');
}
