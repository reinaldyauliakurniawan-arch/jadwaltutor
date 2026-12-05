<?php
defined('APP') || exit;

// Aturan bisnis (bagian 6). Fungsi check_* murni; fungsi lain membaca/menulis DB dalam satu transaksi.
// Setiap pelanggaran memblokir penyimpanan; semua pelanggaran dikembalikan sekaligus lewat Invalid.

class Forbidden extends Exception
{
}

function err(string $field, string $msg): array
{
    return ['field' => $field, 'msg' => $msg];
}

function set_list(mixed $v): array
{
    if (is_array($v)) {
        return array_values($v);
    }
    return ($v === null || $v === '') ? [] : explode(',', $v);
}

function can_act_for_tutor(array $actor, ?int $tutorId): bool
{
    return $actor['role'] === 'admin' || ($tutorId !== null && $actor['tutor_id'] === $tutorId);
}

// ---------------------------------------------------------------- 6.5 Preferensi

/** Aturan cocok jika SEMUA kondisi yang diisi terpenuhi (minimal satu kondisi). */
function rule_matches(array $rule, ?string $tutorGender, array $cls): bool
{
    $students = $cls['students'];
    $n = count($students);
    $conditions = 0;
    if ($levels = set_list($rule['education_levels'] ?? null)) {
        $conditions++;
        if (!array_intersect($levels, array_column($students, 'education_level'))) {
            return false;
        }
    }
    if ($g = $rule['gender_condition'] ?? null) {
        $conditions++;
        // Lawan jenis hanya jika gender tutor dan siswa sama-sama diketahui.
        $opposite = count(array_filter($students, fn ($s) => $tutorGender !== null && $s['gender'] !== null && $s['gender'] !== $tutorGender));
        if ($g === 'any_opposite' ? $opposite === 0 : ($n === 0 || $opposite !== $n)) {
            return false;
        }
    }
    $min = $rule['min_students'] ?? null;
    $max = $rule['max_students'] ?? null;
    if ($min !== null || $max !== null) {
        $conditions++;
        if (($min !== null && $n < (int) $min) || ($max !== null && $n > (int) $max)) {
            return false;
        }
    }
    if ($types = set_list($rule['class_types'] ?? null)) {
        $conditions++;
        if (!in_array($cls['class_type'], $types, true)) {
            return false;
        }
    }
    return $conditions > 0;
}

/**
 * Pesan pelanggaran preferensi tutor oleh sebuah kelas.
 * $tutor: name, gender, programs (list id), rules. $cls: program_id, program_code, class_type, students (gender, education_level).
 */
function pref_violations(array $tutor, array $cls): array
{
    $out = [];
    if ($tutor['programs'] && !in_array((int) $cls['program_id'], array_map('intval', $tutor['programs']), true)) {
        $out[] = "{$tutor['name']} tidak memilih program {$cls['program_code']} di preferensinya.";
    }
    foreach ($tutor['rules'] as $r) {
        if (rule_matches($r, $tutor['gender'], $cls)) {
            $out[] = "{$tutor['name']} menolak kelas ini: \"{$r['reason']}\".";
        }
    }
    return $out;
}

/** Kalimat aturan, mis. "Tolak kelas jika ada minimal satu siswa lawan jenis dan jumlah siswa maksimal 1." */
function rule_sentence(array $r): string
{
    $parts = [];
    if ($levels = set_list($r['education_levels'] ?? null)) {
        $parts[] = 'ada siswa jenjang ' . implode(' atau ', $levels);
    }
    if ($g = $r['gender_condition'] ?? null) {
        $parts[] = $g === 'any_opposite' ? 'ada minimal satu siswa lawan jenis' : 'semua siswa lawan jenis';
    }
    $min = $r['min_students'] ?? null;
    $max = $r['max_students'] ?? null;
    if ($min !== null && $max !== null) {
        $parts[] = $min == $max ? "jumlah siswa tepat $min" : "jumlah siswa $min sampai $max";
    } elseif ($min !== null) {
        $parts[] = "jumlah siswa minimal $min";
    } elseif ($max !== null) {
        $parts[] = "jumlah siswa maksimal $max";
    }
    if ($types = set_list($r['class_types'] ?? null)) {
        $parts[] = 'jenis kelas ' . implode(' atau ', array_map(fn ($t) => class_types()[$t]['label'] ?? $t, $types));
    }
    $last = array_pop($parts);
    return 'Tolak kelas jika ' . ($parts ? implode(', ', $parts) . ' dan ' : '') . $last . '.';
}

/** Bersihkan & validasi input aturan. Mengembalikan [rule, errors]. */
function parse_rule(array $in): array
{
    $errors = [];
    $levels = array_values(array_intersect(LEVELS, set_list($in['education_levels'] ?? [])));
    $types = array_values(array_intersect(CLASS_TYPES, set_list($in['class_types'] ?? [])));
    $gender = in_array($in['gender_condition'] ?? '', ['any_opposite', 'all_opposite'], true) ? $in['gender_condition'] : null;
    $num = function (string $k) use ($in, &$errors) {
        $v = trim((string) ($in[$k] ?? ''));
        if ($v === '') {
            return null;
        }
        if (!ctype_digit($v) || (int) $v < 1 || (int) $v > 50) {
            $errors[] = err($k, 'Jumlah siswa harus angka 1–50.');
            return null;
        }
        return (int) $v;
    };
    $min = $num('min_students');
    $max = $num('max_students');
    if ($min !== null && $max !== null && $min > $max) {
        $errors[] = err('max_students', 'Jumlah maksimum tidak boleh lebih kecil dari minimum.');
    }
    $reason = trim((string) ($in['reason'] ?? ''));
    if ($reason === '' || mb_strlen($reason) > 255) {
        $errors[] = err('reason', 'Alasan wajib diisi (maks 255 karakter).');
    }
    if (!$levels && !$types && !$gender && $min === null && $max === null) {
        $errors[] = err('conditions', 'Isi minimal satu kondisi.');
    }
    return [[
        'education_levels' => $levels ? implode(',', $levels) : null,
        'gender_condition' => $gender,
        'min_students' => $min,
        'max_students' => $max,
        'class_types' => $types ? implode(',', $types) : null,
        'reason' => $reason,
    ], $errors];
}

/** Profil preferensi beberapa tutor: [id => name, gender, status, notes, programs, rules]. */
function tutor_profiles(array $tutorIds): array
{
    if (!$tutorIds) {
        return [];
    }
    $in = in_list($tutorIds);
    $out = [];
    foreach (rows("SELECT t.id, u.name, t.gender, t.status, t.pay_type, t.preference_notes FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.id IN ($in)", $tutorIds) as $t) {
        $out[(int) $t['id']] = $t + ['programs' => [], 'rules' => []];
    }
    foreach (rows("SELECT tutor_id, program_id FROM tutor_program_preferences WHERE tutor_id IN ($in)", $tutorIds) as $p) {
        $out[(int) $p['tutor_id']]['programs'][] = (int) $p['program_id'];
    }
    foreach (rows("SELECT * FROM tutor_preference_rules WHERE tutor_id IN ($in) ORDER BY id", $tutorIds) as $r) {
        $out[(int) $r['tutor_id']]['rules'][] = $r;
    }
    return $out;
}

/** Kelas aktif yang diajar tutor (jadwal masih berlaku), lengkap dengan siswa. */
function active_classes_of_tutor(int $tutorId): array
{
    $classes = rows("SELECT DISTINCT c.id, c.name, c.program_id, c.class_type, p.code AS program_code
        FROM schedules s JOIN class_sessions c ON c.id = s.class_session_id JOIN programs p ON p.id = c.program_id
        WHERE s.tutor_id = ? AND c.status = 'active' AND (s.valid_to IS NULL OR s.valid_to >= CURDATE())", [$tutorId]);
    return attach_students($classes);
}

function attach_students(array $classes): array
{
    $ids = array_column($classes, 'id');
    $by = [];
    foreach (rows('SELECT x.class_session_id, st.id, st.name, st.gender, st.education_level FROM class_session_student x JOIN students st ON st.id = x.student_id WHERE x.class_session_id IN (' . in_list($ids) . ')', $ids) as $s) {
        $by[$s['class_session_id']][] = $s;
    }
    foreach ($classes as &$c) {
        $c['students'] = $by[$c['id']] ?? [];
    }
    return $classes;
}

/** Blokir dua arah: preferensi baru tutor tidak boleh dilanggar kelas aktif yang ia ajar. */
function pref_conflicts(array $profile): array
{
    $errors = [];
    foreach (active_classes_of_tutor((int) $profile['id']) as $c) {
        foreach (pref_violations($profile, $c) as $v) {
            $errors[] = "Tidak bisa disimpan: kelas aktif \"{$c['name']}\" akan melanggar aturan ini (" . rtrim($v, '.') . '). Kelas itu perlu dipindah ke tutor lain dulu oleh admin.';
        }
    }
    return $errors;
}

function lock_tutor(int $tutorId): array
{
    $p = tutor_profiles([$tutorId])[$tutorId] ?? throw new Invalid(['Tutor tidak ditemukan.']);
    q('SELECT id FROM tutors WHERE id = ? FOR UPDATE', [$tutorId]);
    return $p;
}

function save_program_prefs(array $actor, int $tutorId, array $programIds): void
{
    if (!can_act_for_tutor($actor, $tutorId)) {
        throw new Forbidden();
    }
    tx(function () use ($actor, $tutorId, $programIds) {
        $p = lock_tutor($tutorId);
        $valid = array_map('intval', array_column(rows('SELECT id FROM programs WHERE is_active = 1 AND id IN (' . in_list($programIds) . ')', $programIds), 'id'));
        sort($valid);
        $before = $p['programs'];
        sort($before);
        if ($valid === $before) {
            return;
        }
        $p['programs'] = $valid;
        if ($e = pref_conflicts($p)) {
            throw new Invalid($e);
        }
        q('DELETE FROM tutor_program_preferences WHERE tutor_id = ?', [$tutorId]);
        foreach ($valid as $id) {
            insert('tutor_program_preferences', ['tutor_id' => $tutorId, 'program_id' => $id]);
        }
        $codes = fn ($ids) => $ids ? implode(', ', array_column(rows('SELECT code FROM programs WHERE id IN (' . in_list($ids) . ') ORDER BY code', $ids), 'code')) : 'semua program';
        audit('update', 'tutor_program_preferences', (string) $tutorId, actor_label($actor) . " mengubah preferensi program {$p['name']}: " . $codes($before) . ' → ' . $codes($valid), ['programs' => $codes($before)], ['programs' => $codes($valid)], $tutorId);
        notify_pref_change($actor, $tutorId, 'preferensi program');
    });
}

function save_rule(array $actor, int $tutorId, ?int $ruleId, array $input): void
{
    if (!can_act_for_tutor($actor, $tutorId)) {
        throw new Forbidden();
    }
    [$rule, $errors] = parse_rule($input);
    if ($errors) {
        throw new Invalid($errors);
    }
    tx(function () use ($actor, $tutorId, $ruleId, $rule) {
        $p = lock_tutor($tutorId);
        $old = null;
        if ($ruleId) {
            $old = row('SELECT * FROM tutor_preference_rules WHERE id = ? AND tutor_id = ?', [$ruleId, $tutorId]) ?? throw new Invalid(['Aturan tidak ditemukan.']);
            $p['rules'] = array_values(array_filter($p['rules'], fn ($r) => (int) $r['id'] !== $ruleId));
        } elseif (count($p['rules']) >= 20) {
            throw new Invalid(['Maksimal 20 aturan per tutor.']);
        }
        $p['rules'][] = $rule;
        if ($e = pref_conflicts($p)) {
            throw new Invalid($e);
        }
        if ($ruleId) {
            q('UPDATE tutor_preference_rules SET education_levels = ?, gender_condition = ?, min_students = ?, max_students = ?, class_types = ?, reason = ? WHERE id = ?', [...array_values($rule), $ruleId]);
            [$b, $a] = diff_cols($old, $rule);
            audit('update', 'tutor_preference_rule', (string) $ruleId, actor_label($actor) . " mengubah aturan preferensi {$p['name']}: " . rule_sentence($rule), $b, $a, $tutorId);
        } else {
            $id = insert('tutor_preference_rules', $rule + ['tutor_id' => $tutorId]);
            audit('create', 'tutor_preference_rule', (string) $id, actor_label($actor) . " menambah aturan preferensi {$p['name']}: " . rule_sentence($rule), null, $rule, $tutorId);
        }
        notify_pref_change($actor, $tutorId, 'aturan preferensi');
    });
}

function delete_rule(array $actor, int $ruleId): void
{
    tx(function () use ($actor, $ruleId) {
        $r = row('SELECT * FROM tutor_preference_rules WHERE id = ? FOR UPDATE', [$ruleId]) ?? throw new Invalid(['Aturan tidak ditemukan.']);
        $tutorId = (int) $r['tutor_id'];
        if (!can_act_for_tutor($actor, $tutorId)) {
            throw new Forbidden();
        }
        $name = val('SELECT u.name FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$tutorId]);
        q('DELETE FROM tutor_preference_rules WHERE id = ?', [$ruleId]);
        audit('delete', 'tutor_preference_rule', (string) $ruleId, actor_label($actor) . " menghapus aturan preferensi $name: " . rule_sentence($r), array_diff_key($r, array_flip(['created_at', 'updated_at'])), null, $tutorId);
        notify_pref_change($actor, $tutorId, 'aturan preferensi');
    });
}

function save_pref_notes(array $actor, int $tutorId, string $notes): void
{
    if (!can_act_for_tutor($actor, $tutorId)) {
        throw new Forbidden();
    }
    if (mb_strlen($notes) > 2000) {
        throw new Invalid([err('preference_notes', 'Catatan maksimal 2000 karakter.')]);
    }
    tx(function () use ($actor, $tutorId, $notes) {
        $p = lock_tutor($tutorId);
        $notes = $notes === '' ? null : $notes;
        if ((string) $p['preference_notes'] === (string) $notes) {
            return;
        }
        q('UPDATE tutors SET preference_notes = ? WHERE id = ?', [$notes, $tutorId]);
        audit('update', 'tutor_preference_notes', (string) $tutorId, actor_label($actor) . " mengubah catatan preferensi {$p['name']}", ['preference_notes' => $p['preference_notes']], ['preference_notes' => $notes], $tutorId);
        notify_pref_change($actor, $tutorId, 'catatan preferensi');
    });
}

function notify_pref_change(array $actor, int $tutorId, string $what): void
{
    if ($actor['role'] === 'admin') {
        notify([tutor_user_id($tutorId)], 'Preferensi kamu diubah admin', actor_label($actor) . " mengubah $what kamu.", '/preferensi');
    }
}

// ---------------------------------------------------------------- 6.1 Availability berversi

/**
 * Simpan perubahan availability satu tutor. $cells: ["Senin|09:00-10:30" => available|not_available|""].
 * Mengembalikan daftar sel yang berubah. Dilempar Invalid jika ada sel yang terblokir (tidak ada yang tersimpan).
 */
function save_availability(array $actor, int $tutorId, array $cells): array
{
    if (!can_act_for_tutor($actor, $tutorId)) {
        throw new Forbidden();
    }
    return tx(function () use ($actor, $tutorId, $cells) {
        $tutor = row('SELECT t.id, u.name FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.id = ? FOR UPDATE', [$tutorId]) ?? throw new Invalid(['Tutor tidak ditemukan.']);
        $active = array_flip(array_column(time_blocks(), 'time_block'));
        $current = [];
        foreach (rows('SELECT id, day, time_block, status FROM tutor_availability WHERE tutor_id = ? AND valid_to IS NULL', [$tutorId]) as $r) {
            $current[$r['day'] . '|' . $r['time_block']] = $r;
        }
        $changes = [];
        foreach ($cells as $key => $status) {
            [$day, $tb] = array_pad(explode('|', (string) $key, 2), 2, '');
            if (!in_array($day, DAYS, true) || !isset($active[$tb]) || !in_array($status, ['', 'available', 'not_available'], true)) {
                throw new Invalid(['Data availability tidak valid.']);
            }
            $before = $current[$key]['status'] ?? '';
            if ($before !== $status) {
                $changes[] = ['day' => $day, 'time_block' => $tb, 'before' => $before, 'after' => $status];
            }
        }
        if (!$changes) {
            return [];
        }
        $taught = [];
        foreach (rows("SELECT s.day, s.time_block, c.name FROM schedules s JOIN class_sessions c ON c.id = s.class_session_id
            WHERE s.tutor_id = ? AND (s.valid_to IS NULL OR s.valid_to >= CURDATE())", [$tutorId]) as $s) {
            $taught[$s['day'] . '|' . $s['time_block']] = $s['name'];
        }
        $errors = [];
        foreach ($changes as $c) {
            if ($c['after'] !== 'available' && isset($taught[$c['day'] . '|' . $c['time_block']])) {
                $who = $actor['tutor_id'] === $tutorId ? 'Kamu masih' : $tutor['name'] . ' masih';
                $errors[] = "$who mengajar {$taught[$c['day'] . '|' . $c['time_block']]} di {$c['day']} {$c['time_block']}. Minta admin memindahkan kelas dulu.";
            }
        }
        if ($errors) {
            throw new Invalid($errors);
        }
        $now = date('Y-m-d H:i:s');
        $b = $a = [];
        foreach ($changes as $c) {
            $key = $c['day'] . '|' . $c['time_block'];
            if (isset($current[$key])) {
                q('UPDATE tutor_availability SET valid_to = ? WHERE id = ?', [$now, $current[$key]['id']]);
            }
            if ($c['after'] !== '') {
                insert('tutor_availability', ['tutor_id' => $tutorId, 'day' => $c['day'], 'time_block' => $c['time_block'], 'status' => $c['after'], 'valid_from' => $now, 'created_by' => $actor['id']]);
            }
            $label = "{$c['day']} {$c['time_block']}";
            $b[$label] = $c['before'] ?: null;
            $a[$label] = $c['after'] ?: null;
        }
        $desc = implode('; ', array_map(fn ($c) => "{$c['day']} {$c['time_block']} " . AVAIL_LABEL[$c['before']] . ' → ' . AVAIL_LABEL[$c['after']], $changes));
        audit('update', 'tutor_availability', (string) $tutorId, actor_label($actor) . " mengubah availability {$tutor['name']}: $desc", $b, $a, $tutorId);
        if ($actor['role'] === 'admin') {
            notify([tutor_user_id($tutorId)], 'Availability kamu diubah admin', actor_label($actor) . " mengubah availability kamu: $desc", '/availability');
        }
        return $changes;
    });
}

// ---------------------------------------------------------------- 6.2 / 6.6 A Kelas & jadwal

function student_count_error(string $type, int $n): ?string
{
    return match (true) {
        $n < 1 => 'Kelas harus punya minimal 1 siswa.',
        $type === 'private' && $n !== 1 => 'Kelas private harus tepat 1 siswa.',
        $type === 'semi-private' && ($n < 2 || $n > 3) => 'Kelas semi-private harus 2–3 siswa.',
        $type === 'group' && $n < 2 => 'Kelas group minimal 2 siswa.',
        default => null,
    };
}

/**
 * Muat semua data yang dibutuhkan check_class untuk input kelas & daftar tutor kandidat.
 * $in: id (null untuk kelas baru), program_id, class_type, students (id), rows (day, time_block, classroom_id), from.
 */
function class_context(array $in, array $tutorIds, bool $lock): array
{
    $tbs = array_values(array_unique(array_column($in['rows'], 'time_block')));
    $roomIds = array_values(array_unique(array_map('intval', array_column($in['rows'], 'classroom_id'))));
    $studentIds = $in['students'];
    $own = (int) ($in['id'] ?? 0);
    sort($tutorIds);
    sort($roomIds);
    if ($lock) {
        q('SELECT id FROM tutors WHERE id IN (' . in_list($tutorIds) . ') ORDER BY id FOR UPDATE', $tutorIds);
        q('SELECT id FROM classrooms WHERE id IN (' . in_list($roomIds) . ') ORDER BY id FOR UPDATE', $roomIds);
    }
    $avail = [];
    foreach (rows('SELECT tutor_id, day, time_block, status FROM tutor_availability WHERE valid_to IS NULL AND tutor_id IN (' . in_list($tutorIds) . ')', $tutorIds) as $a) {
        $avail[$a['tutor_id']][$a['day'] . '|' . $a['time_block']] = $a['status'];
    }
    $others = rows('SELECT s.id, s.class_session_id, s.classroom_id, s.tutor_id, s.day, s.time_block, c.name AS class_name
        FROM schedules s JOIN class_sessions c ON c.id = s.class_session_id
        WHERE (s.valid_to IS NULL OR s.valid_to >= ?) AND s.class_session_id <> ? AND s.time_block IN (' . in_list($tbs) . ')', [$in['from'], $own, ...$tbs]);
    $studentClasses = [];
    foreach (rows('SELECT class_session_id, student_id FROM class_session_student WHERE class_session_id <> ? AND student_id IN (' . in_list($studentIds) . ')', [$own, ...$studentIds]) as $x) {
        $studentClasses[$x['student_id']][] = (int) $x['class_session_id'];
    }
    return [
        'time_blocks' => array_column(time_blocks(false), 'is_active', 'time_block'),
        'tutors' => tutor_profiles($tutorIds),
        'availability' => $avail,
        'rooms' => array_column(rows('SELECT * FROM classrooms WHERE id IN (' . in_list($roomIds) . ')', $roomIds), null, 'id'),
        'students' => array_column(rows('SELECT id, name, gender, education_level FROM students WHERE id IN (' . in_list($studentIds) . ')', $studentIds), null, 'id'),
        'program' => row('SELECT id, code FROM programs WHERE id = ?', [$in['program_id']]),
        'others' => $others,
        'student_classes' => $studentClasses,
        'bookings' => rows("SELECT classroom_id, tutor_id, date, time_block FROM room_bookings WHERE type = 'temporary' AND date >= ?
            AND (class_session_id IS NULL OR class_session_id <> ?) AND time_block IN (" . in_list($tbs) . ')', [$in['from'], $own, ...$tbs]),
    ];
}

/** Aturan 6.6 A1–A9 + batas siswa per jenis, untuk satu tutor. Fungsi murni atas $ctx. */
function check_class(array $ctx, array $in, int $tutorId): array
{
    $errors = [];
    $tutor = $ctx['tutors'][$tutorId] ?? null;
    if (!$tutor) {
        return [err('tutor_id', 'Pilih tutor.')];
    }
    $name = $tutor['name'];
    if ($tutor['status'] !== 'active') {
        $errors[] = err('tutor_id', "$name tidak aktif.");
    }
    $students = [];
    foreach ($in['students'] as $sid) {
        isset($ctx['students'][$sid]) ? $students[] = $ctx['students'][$sid] : $errors[] = err('students', 'Siswa tidak ditemukan.');
    }
    if ($msg = student_count_error($in['class_type'], count($in['students']))) {
        $errors[] = err('students', $msg);
    }
    if (count($in['rows']) < 1 || count($in['rows']) > 7) {
        $errors[] = err('rows', 'Kelas harus punya 1 sampai 7 jadwal mingguan.');
    }
    $seen = [];
    foreach ($in['rows'] as $i => $r) {
        $f = "rows.$i";
        $day = $r['day'];
        $tb = $r['time_block'];
        $slot = "$day $tb";
        if (!in_array($day, DAYS, true) || empty($ctx['time_blocks'][$tb])) {
            $errors[] = err($f, "Baris jadwal " . ($i + 1) . ': hari atau slot tidak valid/aktif.');
            continue;
        }
        $room = $ctx['rooms'][$r['classroom_id']] ?? null;
        // Rekomendasi (6.7) boleh tanpa ruangan: cek ruangan dilewati, cek tutor & siswa tetap jalan.
        $noRoom = !$r['classroom_id'] && !empty($in['room_optional']);
        if (!$noRoom && (!$room || !$room['is_active'])) {
            $errors[] = err($f, "$slot: ruangan tidak valid atau tidak aktif.");
            continue;
        }
        $room ??= ['id' => 0, 'name' => '', 'kind' => '', 'capacity' => 0];
        if (isset($seen["$day|$tb"])) {
            $errors[] = err($f, "$slot: ada dua jadwal di hari dan slot yang sama.");
        }
        $seen["$day|$tb"] = true;
        $status = $ctx['availability'][$tutorId]["$day|$tb"] ?? '';
        if ($status !== 'available' && $tutor['pay_type'] !== 'guest') { // tutor tamu tidak mengisi availability
            $errors[] = err($f, $status === 'not_available' ? "$name tidak bersedia di $slot." : "$name belum menandai Tersedia di $slot.");
        }
        foreach ($ctx['others'] as $o) {
            if ($o['day'] !== $day || $o['time_block'] !== $tb) {
                continue;
            }
            if ((int) $o['tutor_id'] === $tutorId) {
                $errors[] = err($f, "$slot: $name sudah mengajar kelas \"{$o['class_name']}\".");
            }
            if ($room['kind'] === 'physical' && (int) $o['classroom_id'] === (int) $room['id']) {
                $errors[] = err($f, "$slot: Ruang {$room['name']} sudah dipakai kelas \"{$o['class_name']}\".");
            }
            foreach ($students as $st) {
                if (in_array((int) $o['class_session_id'], $ctx['student_classes'][$st['id']] ?? [], true)) {
                    $errors[] = err($f, "$slot: siswa {$st['name']} sudah ada di kelas \"{$o['class_name']}\".");
                }
            }
        }
        foreach ($ctx['bookings'] as $b) {
            if ($b['time_block'] !== $tb || day_of($b['date']) !== $day) {
                continue;
            }
            if ($room['kind'] === 'physical' && (int) $b['classroom_id'] === (int) $room['id']) {
                $errors[] = err($f, "$slot: Ruang {$room['name']} sudah dibooking pada " . fmt_date($b['date']) . '.');
            } elseif ((int) $b['tutor_id'] === $tutorId) {
                $errors[] = err($f, "$slot: $name punya booking ruangan pada " . fmt_date($b['date']) . '.');
            }
        }
        if ($room['kind'] === 'physical' && (int) $room['capacity'] < count($in['students'])) {
            $errors[] = err($f, "$slot: kapasitas Ruang {$room['name']} ({$room['capacity']}) kurang dari jumlah siswa.");
        }
    }
    if ($ctx['program']) {
        $cls = ['program_id' => $ctx['program']['id'], 'program_code' => $ctx['program']['code'], 'class_type' => $in['class_type'], 'students' => $students];
        foreach (pref_violations($tutor, $cls) as $v) {
            $errors[] = err('tutor_id', $v);
        }
    }
    return array_values(array_unique($errors, SORT_REGULAR));
}

/** Normalisasi baris jadwal dari form. */
function parse_rows(array $raw): array
{
    $out = [];
    foreach ($raw as $r) {
        if (!is_array($r) || (($r['day'] ?? '') === '' && ($r['time_block'] ?? '') === '')) {
            continue;
        }
        $out[] = ['day' => (string) ($r['day'] ?? ''), 'time_block' => norm_slot((string) ($r['time_block'] ?? '')), 'classroom_id' => (int) ($r['classroom_id'] ?? 0)];
    }
    return $out;
}

/** Validasi data dasar kelas (bukan bentrok). */
function class_field_errors(array $in, ?int $ownId): array
{
    $errors = [];
    if ($in['name'] === '' || mb_strlen($in['name']) > 100) {
        $errors[] = err('name', 'Nama kelas wajib diisi (maks 100 karakter).');
    } elseif (val('SELECT id FROM class_sessions WHERE name = ? AND id <> ?', [$in['name'], (int) $ownId])) {
        $errors[] = err('name', 'Nama kelas sudah dipakai.');
    }
    if (!val('SELECT id FROM programs WHERE id = ? AND is_active = 1', [$in['program_id']])) {
        $errors[] = err('program_id', 'Pilih program.');
    }
    if (!in_array($in['class_type'], CLASS_TYPES, true)) {
        $errors[] = err('class_type', 'Pilih jenis kelas.');
    }
    if (!is_date($in['start_date'])) {
        $errors[] = err('start_date', 'Tanggal mulai tidak valid.');
    }
    if (mb_strlen($in['cell_label']) > 20) {
        $errors[] = err('cell_label', 'Label sel maksimal 20 karakter.');
    }
    if (mb_strlen($in['notes']) > 2000) {
        $errors[] = err('notes', 'Catatan maksimal 2000 karakter.');
    }
    return $errors;
}

/** Buat kelas baru. $in: name, program_id, class_type, start_date, students, tutor_id, rows, cell_label, notes. */
function create_class(array $actor, array $in): int
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    if ($e = class_field_errors($in, null)) {
        throw new Invalid($e);
    }
    return tx(function () use ($actor, $in) {
        $check = ['id' => null, 'from' => $in['start_date']] + $in;
        $ctx = class_context($check, [(int) $in['tutor_id']], true);
        if ($e = check_class($ctx, $check, (int) $in['tutor_id'])) {
            throw new Invalid($e);
        }
        try {
            $id = insert('class_sessions', [
                'name' => $in['name'], 'program_id' => $in['program_id'], 'class_type' => $in['class_type'],
                'start_date' => $in['start_date'], 'cell_label' => $in['cell_label'] ?: null, 'notes' => $in['notes'] ?: null,
                'created_by' => $actor['id'],
            ]);
        } catch (PDOException $ex) {
            throw is_duplicate_key($ex) ? new Invalid([err('name', 'Nama kelas sudah dipakai.')]) : $ex;
        }
        foreach ($in['students'] as $sid) {
            insert('class_session_student', ['class_session_id' => $id, 'student_id' => $sid]);
        }
        foreach ($in['rows'] as $r) {
            insert('schedules', ['class_session_id' => $id, 'classroom_id' => $r['classroom_id'], 'day' => $r['day'], 'time_block' => $r['time_block'], 'tutor_id' => $in['tutor_id'], 'valid_from' => $in['start_date']]);
        }
        sync_class_tutors($id);
        $tutorName = $ctx['tutors'][(int) $in['tutor_id']]['name'];
        audit('create', 'class_session', (string) $id, actor_label($actor) . " membuat kelas {$in['name']} (tutor $tutorName, " . rows_text($in['rows'], $ctx['rooms']) . ')', null, [
            'name' => $in['name'], 'program_id' => $in['program_id'], 'class_type' => $in['class_type'], 'start_date' => $in['start_date'],
            'students' => $in['students'], 'tutor_id' => $in['tutor_id'], 'schedules' => $in['rows'], 'cell_label' => $in['cell_label'] ?: null,
        ], (int) $in['tutor_id']);
        notify([tutor_user_id((int) $in['tutor_id'])], 'Kelas baru: ' . $in['name'], 'Kamu mengajar kelas ' . $in['name'] . ' mulai ' . fmt_date($in['start_date']) . ': ' . rows_text($in['rows'], $ctx['rooms']) . '.', '/jadwal');
        return $id;
    });
}

function rows_text(array $rows, array $rooms): string
{
    return implode(', ', array_map(fn ($r) => "{$r['day']} {$r['time_block']} " . ($rooms[$r['classroom_id']]['name'] ?? ''), $rows));
}

/** class_session_tutor = tutor dari jadwal yang masih berlaku (sama dengan ERP). */
function sync_class_tutors(int $classId): void
{
    q('DELETE FROM class_session_tutor WHERE class_session_id = ?', [$classId]);
    q('INSERT INTO class_session_tutor (class_session_id, tutor_id) SELECT DISTINCT class_session_id, tutor_id FROM schedules
        WHERE class_session_id = ? AND (valid_to IS NULL OR valid_to >= CURDATE())', [$classId]);
}

/** Hapus skip (dan penggantinya) serta pengganti milik kelas yang tanggalnya memenuhi $cond. Mengembalikan baris yang dihapus. */
function delete_class_bookings(string $where, array $params): array
{
    $gone = rows("SELECT * FROM room_bookings b WHERE $where", $params);
    $ids = array_column($gone, 'id');
    if ($ids) {
        $replacements = rows('SELECT * FROM room_bookings WHERE replaces_skip_id IN (' . in_list($ids) . ')', $ids);
        $gone = array_merge($gone, array_filter($replacements, fn ($r) => !in_array($r['id'], $ids)));
        q('DELETE FROM room_bookings WHERE replaces_skip_id IN (' . in_list($ids) . ')', $ids);
        q('DELETE FROM room_bookings WHERE id IN (' . in_list($ids) . ')', $ids);
    }
    return array_map(fn ($b) => array_intersect_key($b, array_flip(['id', 'type', 'skip_kind', 'date', 'time_block', 'classroom_id', 'notes'])), $gone);
}

function load_class(int $id): array
{
    return row('SELECT * FROM class_sessions WHERE id = ? FOR UPDATE', [$id]) ?? throw new Invalid(['Kelas tidak ditemukan.']);
}

function current_rows(int $classId): array
{
    return rows('SELECT * FROM schedules WHERE class_session_id = ? AND valid_to IS NULL ORDER BY FIELD(day,' . in_list(DAYS) . '), time_block', [$classId, ...DAYS]);
}

function class_student_ids(int $classId): array
{
    return array_map('intval', array_column(rows('SELECT student_id FROM class_session_student WHERE class_session_id = ?', [$classId]), 'student_id'));
}

/**
 * Ubah jadwal/tutor kelas berjalan mulai tanggal berlaku $from. Baris yang sama persis dipertahankan;
 * baris lain ditutup (valid_to = from - 1) dan baris baru dibuat (valid_from = from).
 */
function change_schedule(array $actor, int $classId, int $tutorId, array $newRows, string $from): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    tx(function () use ($actor, $classId, $tutorId, $newRows, $from) {
        $c = load_class($classId);
        if ($c['status'] !== 'active') {
            throw new Invalid(['Kelas yang sudah selesai tidak bisa diubah.']);
        }
        $old = current_rows($classId);
        $minFrom = max([$c['start_date'], ...array_column($old, 'valid_from')]);
        if (!is_date($from) || $from < $minFrom) {
            throw new Invalid([err('from', 'Tanggal berlaku minimal ' . fmt_date($minFrom) . '.')]);
        }
        $in = ['id' => $classId, 'program_id' => $c['program_id'], 'class_type' => $c['class_type'], 'students' => class_student_ids($classId), 'rows' => $newRows, 'from' => $from];
        $oldTutors = array_unique(array_map('intval', array_column($old, 'tutor_id')));
        $ctx = class_context($in, array_unique([$tutorId, ...$oldTutors]), true);
        if ($e = check_class($ctx, $in, $tutorId)) {
            throw new Invalid($e);
        }
        $key = fn ($r, $t) => "{$r['day']}|{$r['time_block']}|{$r['classroom_id']}|$t";
        $newKeys = array_map(fn ($r) => $key($r, $tutorId), $newRows);
        $oldKeys = array_map(fn ($r) => $key($r, $r['tutor_id']), $old);
        $closed = array_values(array_filter($old, fn ($r) => !in_array($key($r, $r['tutor_id']), $newKeys, true)));
        $added = array_values(array_filter($newRows, fn ($r) => !in_array($key($r, $tutorId), $oldKeys, true)));
        if (!$closed && !$added) {
            return;
        }
        $deleted = [];
        foreach ($closed as $r) {
            $deleted = array_merge($deleted, delete_class_bookings("b.schedule_id = ? AND b.date >= ?", [$r['id'], $from]));
            q('DELETE FROM meeting_confirmations WHERE schedule_id = ? AND date >= ?', [$r['id'], $from]);
            if ($r['valid_from'] >= $from) {
                q('DELETE FROM schedules WHERE id = ?', [$r['id']]);
            } else {
                q('UPDATE schedules SET valid_to = ? WHERE id = ?', [add_days($from, -1), $r['id']]);
            }
        }
        foreach ($added as $r) {
            insert('schedules', ['class_session_id' => $classId, 'classroom_id' => $r['classroom_id'], 'day' => $r['day'], 'time_block' => $r['time_block'], 'tutor_id' => $tutorId, 'valid_from' => $from]);
        }
        sync_class_tutors($classId);
        $rooms = array_column(rows('SELECT id, name FROM classrooms'), null, 'id');
        $tutorName = $ctx['tutors'][$tutorId]['name'];
        $oldTutorNames = implode(', ', array_map(fn ($t) => $ctx['tutors'][$t]['name'], $oldTutors));
        $summary = actor_label($actor) . " mengubah jadwal kelas {$c['name']} mulai " . fmt_date($from) . ': ' . ($closed ? rows_text($closed, $rooms) . " ($oldTutorNames)" : '-') . ' → ' . rows_text($newRows, $rooms) . " ($tutorName)";
        audit('update', 'schedule', (string) $classId, $summary,
            ['schedules' => array_map(fn ($r) => array_intersect_key($r, array_flip(['id', 'day', 'time_block', 'classroom_id', 'tutor_id', 'valid_from'])), $closed)],
            ['schedules' => $added, 'tutor_id' => $tutorId, 'from' => $from, 'deleted_bookings' => $deleted], $tutorId);
        $userIds = array_map('tutor_user_id', array_unique([$tutorId, ...$oldTutors]));
        notify($userIds, 'Jadwal kelas ' . $c['name'] . ' berubah', 'Mulai ' . fmt_date($from) . ': ' . rows_text($newRows, $rooms) . " (tutor $tutorName).", '/jadwal');
    });
}

/** Ubah daftar siswa kelas aktif (divalidasi ulang terhadap jadwal yang berlaku). */
function update_class_students(array $actor, int $classId, array $studentIds): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    tx(function () use ($actor, $classId, $studentIds) {
        $c = load_class($classId);
        if ($c['status'] !== 'active') {
            throw new Invalid(['Kelas yang sudah selesai tidak bisa diubah.']);
        }
        $before = class_student_ids($classId);
        sort($before);
        sort($studentIds);
        if ($before === $studentIds) {
            return;
        }
        $rows = current_rows($classId);
        $tutorId = (int) ($rows[0]['tutor_id'] ?? 0);
        $in = ['id' => $classId, 'program_id' => $c['program_id'], 'class_type' => $c['class_type'], 'students' => $studentIds, 'rows' => $rows, 'from' => max(today(), $c['start_date'])];
        $ctx = class_context($in, [$tutorId], true);
        if ($e = check_class($ctx, $in, $tutorId)) {
            throw new Invalid($e);
        }
        q('DELETE FROM class_session_student WHERE class_session_id = ?', [$classId]);
        foreach ($studentIds as $sid) {
            insert('class_session_student', ['class_session_id' => $classId, 'student_id' => $sid]);
        }
        $names = fn ($ids) => implode(', ', array_column(rows('SELECT name FROM students WHERE id IN (' . in_list($ids) . ') ORDER BY name', $ids), 'name'));
        audit('update', 'class_session_student', (string) $classId, actor_label($actor) . " mengubah siswa kelas {$c['name']}: " . $names($before) . ' → ' . $names($studentIds), ['students' => $names($before)], ['students' => $names($studentIds)], $tutorId ?: null);
    });
}

/** Selesaikan kelas pada $endDate: jadwal ditutup, skip & pengganti setelah tanggal itu dihapus. */
function finish_class(array $actor, int $classId, string $endDate): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    tx(function () use ($actor, $classId, $endDate) {
        $c = load_class($classId);
        if ($c['status'] !== 'active') {
            throw new Invalid(['Kelas ini sudah selesai.']);
        }
        if (!is_date($endDate) || $endDate < $c['start_date']) {
            throw new Invalid([err('end_date', 'Tanggal selesai minimal sama dengan tanggal mulai (' . fmt_date($c['start_date']) . ').')]);
        }
        $deleted = delete_class_bookings('(b.schedule_id IN (SELECT id FROM schedules WHERE class_session_id = ?) OR b.class_session_id = ?) AND b.date > ?', [$classId, $classId, $endDate]);
        q('DELETE mc FROM meeting_confirmations mc JOIN schedules s ON s.id = mc.schedule_id WHERE s.class_session_id = ? AND mc.date > ?', [$classId, $endDate]);
        $tutorIds = array_unique(array_map('intval', array_column(rows('SELECT tutor_id FROM schedules WHERE class_session_id = ? AND (valid_to IS NULL OR valid_to > ?)', [$classId, $endDate]), 'tutor_id')));
        q('DELETE FROM schedules WHERE class_session_id = ? AND valid_from > ? AND NOT EXISTS (SELECT 1 FROM room_bookings b WHERE b.schedule_id = schedules.id)', [$classId, $endDate]);
        q('UPDATE schedules SET valid_to = ? WHERE class_session_id = ? AND (valid_to IS NULL OR valid_to > ?)', [$endDate, $classId, $endDate]);
        q("UPDATE class_sessions SET status = 'inactive', end_date = ? WHERE id = ?", [$endDate, $classId]);
        sync_class_tutors($classId);
        audit('update', 'class_session', (string) $classId, actor_label($actor) . " menyelesaikan kelas {$c['name']} per " . fmt_date($endDate) . ($deleted ? ' (' . count($deleted) . ' Libur/Postpone/pengganti dihapus)' : ''),
            ['status' => 'active', 'end_date' => null], ['status' => 'inactive', 'end_date' => $endDate, 'deleted_bookings' => $deleted], $tutorIds[0] ?? null);
        notify(array_map('tutor_user_id', $tutorIds), 'Kelas ' . $c['name'] . ' selesai', 'Kelas ' . $c['name'] . ' diselesaikan per ' . fmt_date($endDate) . '. Slot kamu terbuka kembali.', '/jadwal');
    });
}

/** 6.7: tutor aktif yang lolos A1–A8, urut occupancy 4 minggu terakhir terendah. */
function recommend_tutors(array $in): array
{
    $tutors = array_map('intval', array_column(rows("SELECT id FROM tutors WHERE status = 'active' AND pay_type <> 'guest'"), 'id'));
    if (!$tutors || !$in['rows']) {
        return ['fit' => [], 'unfit' => []];
    }
    $ctx = class_context($in, $tutors, false);
    $occ = tutor_occupancy_recent();
    $fit = $unfit = [];
    foreach ($tutors as $t) {
        $errors = array_values(array_filter(check_class($ctx, $in, $t), fn ($e) => $e['field'] !== 'students' && $e['field'] !== 'rows'));
        $item = ['id' => $t, 'name' => $ctx['tutors'][$t]['name'], 'notes' => $ctx['tutors'][$t]['preference_notes'], 'occupancy' => $occ[$t] ?? null];
        if ($errors) {
            $unfit[] = $item + ['reason' => $errors[0]['msg']];
        } else {
            $fit[] = $item;
        }
    }
    usort($fit, fn ($a, $b) => [$a['occupancy'] ?? -1, $a['name']] <=> [$b['occupancy'] ?? -1, $b['name']]);
    usort($unfit, fn ($a, $b) => strcmp($a['name'], $b['name']));
    return ['fit' => $fit, 'unfit' => $unfit];
}

/** Siswa diubah: gender/jenjang baru tidak boleh melanggar preferensi tutor kelas aktif mana pun. */
function student_change_conflicts(int $studentId, ?string $gender, ?string $level): array
{
    $classes = attach_students(rows("SELECT DISTINCT c.id, c.name, c.program_id, c.class_type, p.code AS program_code
        FROM class_session_student x JOIN class_sessions c ON c.id = x.class_session_id JOIN programs p ON p.id = c.program_id
        WHERE x.student_id = ? AND c.status = 'active'", [$studentId]));
    $errors = [];
    foreach ($classes as $c) {
        foreach ($c['students'] as &$s) {
            if ((int) $s['id'] === $studentId) {
                $s['gender'] = $gender;
                $s['education_level'] = $level;
            }
        }
        unset($s);
        $tutorIds = array_map('intval', array_column(rows('SELECT DISTINCT tutor_id FROM schedules WHERE class_session_id = ? AND (valid_to IS NULL OR valid_to >= CURDATE())', [$c['id']]), 'tutor_id'));
        foreach (tutor_profiles($tutorIds) as $t) {
            foreach (pref_violations($t, $c) as $v) {
                $errors[] = "Kelas \"{$c['name']}\": $v";
            }
        }
    }
    return $errors;
}

// ---------------------------------------------------------------- 6.3 / 6.4 Skip, pengganti, booking

/**
 * Validasi booking temporary (6.4) dan pertemuan pengganti (6.6 B).
 * $b: classroom_id, date, time_block, tutor_id (nullable), replacement (bool). $allowPast untuk admin mencatat pengganti lampau.
 */
function check_booking(array $b, bool $allowPast = false): array
{
    $errors = [];
    $date = $b['date'];
    $tb = $b['time_block'];
    if (!is_date($date)) {
        return ['Tanggal tidak valid.'];
    }
    if (!is_slot($tb) || !val('SELECT 1 FROM time_blocks WHERE time_block = ? AND is_active = 1', [$tb])) {
        return ['Slot tidak valid.'];
    }
    $room = row('SELECT * FROM classrooms WHERE id = ? AND is_active = 1', [$b['classroom_id']]);
    if (!$room) {
        return ['Ruangan tidak valid.'];
    }
    if (!$allowPast && slot_past($date, $tb)) {
        $errors[] = 'Slot ini sudah lewat dan tidak bisa dibooking.';
    }
    $when = day_of($date) . ' ' . fmt_date($date) . " $tb";
    if (val("SELECT 1 FROM room_bookings WHERE classroom_id = ? AND date = ? AND time_block = ? AND type = 'temporary'", [$room['id'], $date, $tb])) {
        $errors[] = "Ruang {$room['name']} sudah dibooking pada $when.";
    }
    $tutorId = $b['tutor_id'] ? (int) $b['tutor_id'] : 0;
    $regular = rows("SELECT s.id, s.classroom_id, s.tutor_id, c.name,
        EXISTS (SELECT 1 FROM meeting_confirmations mc WHERE mc.schedule_id = s.id AND mc.date = ?) AS confirmed
        FROM schedules s JOIN class_sessions c ON c.id = s.class_session_id
        WHERE s.day = ? AND s.time_block = ? AND s.valid_from <= ? AND (s.valid_to IS NULL OR s.valid_to >= ?)
        AND (s.classroom_id = ? OR s.tutor_id = ?)
        AND NOT EXISTS (SELECT 1 FROM room_bookings k WHERE k.schedule_id = s.id AND k.date = ? AND k.type = 'regular_skip')",
        [$date, day_of($date), $tb, $date, $date, $room['id'], $tutorId, $date]);
    foreach ($regular as $s) {
        if ((int) $s['tutor_id'] === $tutorId) {
            $errors[] = "Tutor sudah punya pertemuan kelas \"{$s['name']}\" pada $when.";
        } elseif ($s['confirmed'] && $room['kind'] === 'physical') {
            // Pertemuan yang belum Attend (Skip) tidak mengunci ruangan; ruangan online/di luar boleh dipakai bersamaan.
            $errors[] = "Ruang {$room['name']} sudah dikonfirmasi Attend oleh kelas \"{$s['name']}\" pada $when.";
        }
    }
    if ($tutorId) {
        $t = row('SELECT u.name, t.status FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$tutorId]);
        if (!$t || $t['status'] !== 'active') {
            $errors[] = 'Tutor tidak valid atau tidak aktif.';
        }
        if (val("SELECT 1 FROM room_bookings WHERE tutor_id = ? AND date = ? AND time_block = ? AND type = 'temporary' AND classroom_id <> ?", [$tutorId, $date, $tb, $room['id']])) {
            $errors[] = "Tutor sudah punya booking lain pada $when.";
        }
        if (!empty($b['replacement']) && $t) {
            $versions = rows('SELECT status, valid_from, valid_to FROM tutor_availability WHERE tutor_id = ? AND day = ? AND time_block = ?', [$tutorId, day_of($date), $tb]);
            if (availability_at($versions, $date . ' ' . slot_start($tb) . ':00') !== 'available') {
                $errors[] = "{$t['name']} tidak bersedia di " . day_of($date) . " $tb.";
            }
        }
    }
    return $errors;
}

function booking_label(array $b): string
{
    return fmt_date($b['date']) . ' ' . $b['time_block'];
}

/** Booking ruangan sekali pakai. $in: classroom_id, date, time_block, tutor_id (admin saja), notes. */
function create_booking(array $actor, array $in): int
{
    $tutorId = $actor['role'] === 'tutor' ? $actor['tutor_id'] : ($in['tutor_id'] ?: null);
    $notes = trim((string) ($in['notes'] ?? ''));
    if (mb_strlen($notes) > 255) {
        throw new Invalid(['Catatan maksimal 255 karakter.']);
    }
    $needs = $in['needs'] ?? null;
    return tx(function () use ($actor, $in, $tutorId, $notes, $needs) {
        q('SELECT id FROM classrooms WHERE id = ? FOR UPDATE', [$in['classroom_id']]);
        if ($tutorId) {
            q('SELECT id FROM tutors WHERE id = ? FOR UPDATE', [$tutorId]);
        }
        $b = ['classroom_id' => (int) $in['classroom_id'], 'date' => $in['date'], 'time_block' => $in['time_block'], 'tutor_id' => $tutorId];
        if ($e = check_booking($b)) {
            throw new Invalid($e);
        }
        try {
            $id = insert('room_bookings', $b + ['type' => 'temporary', 'created_by' => $actor['id'], 'notes' => $notes ?: null, 'needs' => $needs]);
        } catch (PDOException $ex) {
            throw is_duplicate_key($ex) ? new Invalid(['Slot ini baru saja dibooking orang lain.']) : $ex;
        }
        $room = val('SELECT name FROM classrooms WHERE id = ?', [$b['classroom_id']]);
        $text = actor_label($actor) . " booking Ruang $room " . booking_label($b) . ($notes ? " ($notes)" : '') . ($needs ? " · butuh: $needs" : '');
        audit('create', 'room_booking', (string) $id, $text, null, $b + ['notes' => $notes ?: null], $tutorId);
        notify_booking_event($actor, $tutorId, 'Booking ruangan baru', $text, '/ruangan?date=' . $b['date']);
        return $id;
    });
}

/** Libur/Postpone satu pertemuan, opsional langsung dengan pengganti ($rep: date, time_block, classroom_id). */
function create_skip(array $actor, int $scheduleId, string $date, string $kind, string $reason, ?array $rep = null): int
{
    if (!in_array($kind, ['libur', 'postpone'], true)) {
        throw new Invalid(['Jenis tidak valid.']);
    }
    $reason = trim($reason);
    if ($reason === '' || mb_strlen($reason) > 255) {
        throw new Invalid([err('notes', 'Alasan wajib diisi (maks 255 karakter).')]);
    }
    if (!is_date($date)) {
        throw new Invalid(['Tanggal tidak valid.']);
    }
    return tx(function () use ($actor, $scheduleId, $date, $kind, $reason, $rep) {
        $s = row('SELECT s.*, c.name AS class_name FROM schedules s JOIN class_sessions c ON c.id = s.class_session_id WHERE s.id = ? FOR UPDATE', [$scheduleId]) ?? throw new Invalid(['Jadwal tidak ditemukan.']);
        if (!can_act_for_tutor($actor, (int) $s['tutor_id'])) {
            throw new Forbidden();
        }
        if ($date < $s['valid_from'] || ($s['valid_to'] !== null && $date > $s['valid_to']) || day_of($date) !== $s['day']) {
            throw new Invalid(['Tidak ada pertemuan kelas ini pada tanggal tersebut.']);
        }
        if ($actor['role'] !== 'admin' && slot_past($date, $s['time_block'])) {
            throw new Invalid(['Pertemuan ini sudah lewat.']);
        }
        if (val("SELECT 1 FROM room_bookings WHERE schedule_id = ? AND date = ? AND type = 'regular_skip'", [$scheduleId, $date])) {
            throw new Invalid(['Pertemuan ini sudah ditandai Libur/Postpone.']);
        }
        try {
            $id = insert('room_bookings', [
                'classroom_id' => $s['classroom_id'], 'schedule_id' => $scheduleId, 'date' => $date, 'time_block' => $s['time_block'],
                'type' => 'regular_skip', 'skip_kind' => $kind, 'tutor_id' => $s['tutor_id'], 'created_by' => $actor['id'], 'notes' => $reason,
            ]);
        } catch (PDOException $ex) {
            throw is_duplicate_key($ex) ? new Invalid(['Pertemuan ini baru saja di-skip oleh orang lain.']) : $ex;
        }
        q('DELETE FROM meeting_confirmations WHERE schedule_id = ? AND date = ?', [$scheduleId, $date]);
        $label = $kind === 'libur' ? 'Libur' : 'Postpone';
        $text = actor_label($actor) . " menandai $label kelas {$s['class_name']} " . fmt_date($date) . " {$s['time_block']}: $reason";
        audit('create', 'room_booking', (string) $id, $text, null, ['type' => 'regular_skip', 'skip_kind' => $kind, 'schedule_id' => $scheduleId, 'date' => $date, 'time_block' => $s['time_block'], 'notes' => $reason], (int) $s['tutor_id']);
        notify_booking_event($actor, (int) $s['tutor_id'], "$label: {$s['class_name']}", $text, '/jadwal?week=' . week_start($date) . '&tutor=' . $s['tutor_id']);
        if ($kind === 'postpone' && $rep) {
            create_replacement($actor, $id, $rep);
        }
        return $id;
    });
}

/** Pertemuan pengganti untuk sebuah Postpone ("Jadwalkan ulang"). */
function create_replacement(array $actor, int $skipId, array $rep): int
{
    return tx(function () use ($actor, $skipId, $rep) {
        $skip = row("SELECT b.*, s.class_session_id AS cs_id, c.name AS class_name FROM room_bookings b JOIN schedules s ON s.id = b.schedule_id
            JOIN class_sessions c ON c.id = s.class_session_id WHERE b.id = ? AND b.type = 'regular_skip' FOR UPDATE", [$skipId]) ?? throw new Invalid(['Postpone tidak ditemukan.']);
        $tutorId = (int) $skip['tutor_id'];
        if (!can_act_for_tutor($actor, $tutorId)) {
            throw new Forbidden();
        }
        if ($skip['skip_kind'] !== 'postpone') {
            throw new Invalid(['Hanya Postpone yang bisa dijadwalkan ulang.']);
        }
        if (val('SELECT 1 FROM room_bookings WHERE replaces_skip_id = ?', [$skipId])) {
            throw new Invalid(['Postpone ini sudah punya pertemuan pengganti.']);
        }
        q('SELECT id FROM classrooms WHERE id = ? FOR UPDATE', [(int) $rep['classroom_id']]);
        $b = ['classroom_id' => (int) $rep['classroom_id'], 'date' => (string) $rep['date'], 'time_block' => norm_slot((string) $rep['time_block']), 'tutor_id' => $tutorId, 'replacement' => true];
        if ($e = check_booking($b, $actor['role'] === 'admin')) {
            throw new Invalid(array_map(fn ($m) => "Pengganti: $m", $e));
        }
        unset($b['replacement']);
        try {
            $id = insert('room_bookings', $b + ['type' => 'temporary', 'class_session_id' => $skip['cs_id'], 'replaces_skip_id' => $skipId, 'created_by' => $actor['id'], 'notes' => $skip['notes']]);
        } catch (PDOException $ex) {
            throw is_duplicate_key($ex) ? new Invalid(['Slot ini baru saja dibooking orang lain.']) : $ex;
        }
        $room = val('SELECT name FROM classrooms WHERE id = ?', [$b['classroom_id']]);
        $text = actor_label($actor) . " menjadwalkan pengganti kelas {$skip['class_name']} (" . booking_label($skip) . ") ke " . booking_label($b) . " Ruang $room";
        audit('create', 'room_booking', (string) $id, $text, null, $b + ['class_session_id' => $skip['cs_id'], 'replaces_skip_id' => $skipId], $tutorId);
        notify_booking_event($actor, $tutorId, 'Pertemuan pengganti: ' . $skip['class_name'], $text, '/jadwal?week=' . week_start($b['date']) . '&tutor=' . $tutorId);
        return $id;
    });
}

/** Batalkan booking / skip. Membatalkan skip ikut menghapus penggantinya. */
function cancel_booking(array $actor, int $id): void
{
    tx(function () use ($actor, $id) {
        $b = row('SELECT b.*, r.name AS room_name FROM room_bookings b JOIN classrooms r ON r.id = b.classroom_id WHERE b.id = ? FOR UPDATE', [$id]) ?? throw new Invalid(['Data tidak ditemukan.']);
        $isSkip = $b['type'] === 'regular_skip';
        if ($actor['role'] !== 'admin') {
            $own = $isSkip ? (int) $b['created_by'] === $actor['id'] : ($b['tutor_id'] !== null && (int) $b['tutor_id'] === $actor['tutor_id']);
            if (!$own) {
                throw new Forbidden();
            }
            if (slot_past($b['date'], $b['time_block'])) {
                throw new Invalid(['Jadwal yang sudah lewat tidak bisa dibatalkan.']);
            }
        }
        $deleted = delete_class_bookings('b.id = ?', [$id]);
        $what = $isSkip ? ($b['skip_kind'] === 'libur' ? 'Libur' : 'Postpone') : ($b['class_session_id'] ? 'pertemuan pengganti' : 'booking');
        $text = actor_label($actor) . " membatalkan $what Ruang {$b['room_name']} " . booking_label($b) . (count($deleted) > 1 ? ' beserta penggantinya' : '');
        audit('delete', 'room_booking', (string) $id, $text, ['bookings' => $deleted], null, $b['tutor_id'] ? (int) $b['tutor_id'] : null);
        notify_booking_event($actor, $b['tutor_id'] ? (int) $b['tutor_id'] : null, ucfirst($what) . ' dibatalkan', $text, '/jadwal?week=' . week_start($b['date']));
    });
}

/** Ubah nama, label sel, dan catatan kelas (tidak memengaruhi bentrok). */
function update_class_info(array $actor, int $classId, string $name, string $cellLabel, string $notes): void
{
    if ($actor['role'] !== 'admin') {
        throw new Forbidden();
    }
    tx(function () use ($actor, $classId, $name, $cellLabel, $notes) {
        $c = load_class($classId);
        $errors = array_values(array_filter(
            class_field_errors(['name' => $name, 'program_id' => $c['program_id'], 'class_type' => $c['class_type'], 'start_date' => $c['start_date'], 'cell_label' => $cellLabel, 'notes' => $notes], $classId),
            fn ($e) => in_array($e['field'], ['name', 'cell_label', 'notes'], true)
        ));
        if ($errors) {
            throw new Invalid($errors);
        }
        $new = ['name' => $name, 'cell_label' => $cellLabel === '' ? null : $cellLabel, 'notes' => $notes === '' ? null : $notes];
        [$b, $a] = diff_cols($c, $new);
        if (!$a) {
            return;
        }
        q('UPDATE class_sessions SET name = ?, cell_label = ?, notes = ? WHERE id = ?', [...array_values($new), $classId]);
        audit('update', 'class_session', (string) $classId, actor_label($actor) . " mengubah data kelas {$c['name']}" . ($name !== $c['name'] ? " → $name" : ''), $b, $a, null);
    });
}

// ---------------------------------------------------------------- Master slot

/** Slot tambahan: format HH:MM-HH:MM dan tidak tumpang-tindih dengan slot lain. $others = daftar time_block lain. */
function time_block_errors(string $tb, array $others): array
{
    if (!is_slot($tb)) {
        return ['Format slot harus HH:MM-HH:MM dengan jam mulai sebelum jam selesai.'];
    }
    foreach ($others as $o) {
        if (slots_overlap($tb, $o)) {
            return ["Slot $tb tumpang-tindih dengan slot $o."];
        }
    }
    return [];
}

/** Slot sudah dipakai di availability, jadwal, atau booking (jam tidak boleh diubah lagi). */
function time_block_used(string $tb): bool
{
    return (bool) val('SELECT 1 FROM tutor_availability WHERE time_block = ? UNION SELECT 1 FROM schedules WHERE time_block = ? UNION SELECT 1 FROM room_bookings WHERE time_block = ? LIMIT 1', [$tb, $tb, $tb]);
}

// ---------------------------------------------------------------- Konfirmasi Attend & kebutuhan kelas

const NEEDS = ['Proyektor', 'Sound/speaker', 'TV', 'Papan tulis & spidol'];

/** Kebutuhan dari checkbox (daftar tetap) + teks lain; null jika kosong. */
function parse_needs(array $items, string $other): ?string
{
    $list = array_values(array_intersect(NEEDS, $items));
    $other = trim($other);
    if ($other !== '') {
        $list[] = $other;
    }
    $text = implode(', ', $list);
    if (mb_strlen($text) > 255) {
        throw new Invalid([err('needs', 'Kebutuhan maksimal 255 karakter.')]);
    }
    return $text === '' ? null : $text;
}

/** Pertemuan reguler (jadwal + tanggal) yang valid, dikunci; tutor hanya miliknya & belum lewat. */
function lock_meeting(array $actor, int $scheduleId, string $date): array
{
    if (!is_date($date)) {
        throw new Invalid(['Tanggal tidak valid.']);
    }
    $s = row('SELECT s.*, c.name AS class_name, r.name AS room_name FROM schedules s
        JOIN class_sessions c ON c.id = s.class_session_id JOIN classrooms r ON r.id = s.classroom_id WHERE s.id = ? FOR UPDATE', [$scheduleId]) ?? throw new Invalid(['Jadwal tidak ditemukan.']);
    if (!can_act_for_tutor($actor, (int) $s['tutor_id'])) {
        throw new Forbidden();
    }
    if ($date < $s['valid_from'] || ($s['valid_to'] !== null && $date > $s['valid_to']) || day_of($date) !== $s['day']) {
        throw new Invalid(['Tidak ada pertemuan kelas ini pada tanggal tersebut.']);
    }
    if ($actor['role'] !== 'admin' && slot_past($date, $s['time_block'])) {
        throw new Invalid(['Pertemuan ini sudah lewat.']);
    }
    return $s;
}

/** Konfirmasi Attend (atau ubah kebutuhan). Ditolak jika ruangan sudah dibooking orang lain saat masih Skip. */
function confirm_meeting(array $actor, int $scheduleId, string $date, ?string $needs): void
{
    tx(function () use ($actor, $scheduleId, $date, $needs) {
        $s = lock_meeting($actor, $scheduleId, $date);
        q('SELECT id FROM classrooms WHERE id = ? FOR UPDATE', [$s['classroom_id']]);
        if (val("SELECT 1 FROM room_bookings WHERE schedule_id = ? AND date = ? AND type = 'regular_skip'", [$scheduleId, $date])) {
            throw new Invalid(['Pertemuan ini ditandai Libur/Postpone. Batalkan dulu sebelum konfirmasi Attend.']);
        }
        $taken = row("SELECT b.notes, COALESCE(tu.name, cu.name) AS who FROM room_bookings b JOIN users cu ON cu.id = b.created_by
            LEFT JOIN tutors t ON t.id = b.tutor_id LEFT JOIN users tu ON tu.id = t.user_id
            WHERE b.classroom_id = ? AND b.date = ? AND b.time_block = ? AND b.type = 'temporary' AND (b.class_session_id IS NULL OR b.class_session_id <> ?)",
            [$s['classroom_id'], $date, $s['time_block'], $s['class_session_id']]);
        if ($taken) {
            throw new Invalid(["Ruang {$s['room_name']} sudah dibooking {$taken['who']}" . ($taken['notes'] ? " ({$taken['notes']})" : '') . ' pada ' . fmt_date($date) . " {$s['time_block']}. Pakai Postpone untuk pindah ke ruangan lain."]);
        }
        $old = row('SELECT * FROM meeting_confirmations WHERE schedule_id = ? AND date = ?', [$scheduleId, $date]);
        if ($old) {
            if ((string) $old['needs'] === (string) $needs) {
                return;
            }
            q('UPDATE meeting_confirmations SET needs = ?, confirmed_by = ? WHERE id = ?', [$needs, $actor['id'], $old['id']]);
        } else {
            insert('meeting_confirmations', ['schedule_id' => $scheduleId, 'date' => $date, 'needs' => $needs, 'confirmed_by' => $actor['id']]);
        }
        $text = actor_label($actor) . ($old ? ' mengubah kebutuhan' : ' mengonfirmasi Attend') . " kelas {$s['class_name']} " . fmt_date($date) . " {$s['time_block']}" . ($needs ? " · butuh: $needs" : '');
        audit($old ? 'update' : 'create', 'meeting_confirmation', "$scheduleId|$date", $text, $old ? ['needs' => $old['needs']] : null, ['status' => 'attend', 'needs' => $needs], (int) $s['tutor_id']);
        if ($actor['role'] === 'admin') {
            notify([tutor_user_id((int) $s['tutor_id'])], 'Attend: ' . $s['class_name'], $text, '/jadwal?week=' . week_start($date));
        }
    });
}

/** Kembalikan pertemuan ke Skip (ruangan boleh dibooking orang lain lagi). */
function unconfirm_meeting(array $actor, int $scheduleId, string $date): void
{
    tx(function () use ($actor, $scheduleId, $date) {
        $s = lock_meeting($actor, $scheduleId, $date);
        $old = row('SELECT * FROM meeting_confirmations WHERE schedule_id = ? AND date = ?', [$scheduleId, $date]);
        if (!$old) {
            return;
        }
        q('DELETE FROM meeting_confirmations WHERE id = ?', [$old['id']]);
        $text = actor_label($actor) . " mengubah kelas {$s['class_name']} " . fmt_date($date) . " {$s['time_block']} kembali ke Skip";
        audit('delete', 'meeting_confirmation', "$scheduleId|$date", $text, ['status' => 'attend', 'needs' => $old['needs']], ['status' => 'skip'], (int) $s['tutor_id']);
        if ($actor['role'] === 'admin') {
            notify([tutor_user_id((int) $s['tutor_id'])], 'Skip: ' . $s['class_name'], $text, '/jadwal?week=' . week_start($date));
        }
    });
}
