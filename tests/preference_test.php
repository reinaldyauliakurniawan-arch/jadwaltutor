<?php

function cls(string $type, array $students, int $programId = 1): array
{
    return ['program_id' => $programId, 'program_code' => 'IELTS', 'class_type' => $type, 'students' => array_map(fn ($s) => ['gender' => $s[0], 'education_level' => $s[1]], $students)];
}

test('evaluator aturan: empat jenis kondisi', function () {
    check(rule_matches(['education_levels' => 'SD'], 'L', cls('group', [['L', 'SMP'], ['P', 'SD']])), 'jenjang cocok jika ada satu siswa');
    check(!rule_matches(['education_levels' => 'SD'], 'L', cls('group', [['L', 'SMP']])), 'jenjang tidak cocok');
    check(rule_matches(['gender_condition' => 'any_opposite'], 'L', cls('group', [['L', 'SD'], ['P', 'SD']])), 'any_opposite cocok');
    check(!rule_matches(['gender_condition' => 'all_opposite'], 'L', cls('group', [['L', 'SD'], ['P', 'SD']])), 'all_opposite tidak cocok jika ada sesama');
    check(rule_matches(['gender_condition' => 'all_opposite'], 'L', cls('group', [['P', 'SD'], ['P', 'SD']])), 'all_opposite cocok');
    check(rule_matches(['min_students' => 6], 'L', cls('group', array_fill(0, 6, ['L', 'SD']))), 'min 6 cocok dengan 6');
    check(!rule_matches(['min_students' => 6], 'L', cls('group', array_fill(0, 5, ['L', 'SD']))), 'min 6 tidak cocok dengan 5');
    check(rule_matches(['min_students' => 2, 'max_students' => 3], 'L', cls('group', array_fill(0, 3, ['L', 'SD']))), 'rentang inklusif');
    check(rule_matches(['class_types' => 'private,group'], 'L', cls('group', [['L', 'SD']])), 'jenis cocok');
    check(!rule_matches(['class_types' => 'private'], 'L', cls('group', [['L', 'SD']])), 'jenis tidak cocok');
    check(!rule_matches(['reason' => 'x'], 'L', cls('group', [['L', 'SD']])), 'aturan tanpa kondisi tidak pernah cocok');
});

test('kombinasi lawan jenis + 1 siswa', function () {
    $r = ['gender_condition' => 'any_opposite', 'max_students' => 1];
    check(rule_matches($r, 'L', cls('private', [['P', 'SMA']])), 'private lawan jenis cocok');
    check(!rule_matches($r, 'L', cls('private', [['L', 'SMA']])), 'private sesama jenis tidak cocok');
    check(!rule_matches($r, 'L', cls('semi-private', [['P', 'SMA'], ['P', 'SMA']])), 'dua siswa lawan jenis tidak cocok');
    $tutor = ['name' => 'Reinaldy', 'gender' => 'L', 'programs' => [], 'rules' => [$r + ['reason' => 'Tidak mau']]];
    check(pref_violations($tutor, cls('private', [['P', 'SMA']])) === ['Reinaldy menolak kelas ini: "Tidak mau".'], 'pesan pelanggaran');
});

test('preferensi program: kosong = semua boleh; terisi = program lain melanggar', function () {
    $tutor = ['name' => 'R', 'gender' => 'L', 'programs' => [], 'rules' => []];
    check(pref_violations($tutor, cls('private', [['L', 'SD']], 2)) === [], 'kosong boleh semua');
    $tutor['programs'] = [1];
    check(count(pref_violations($tutor, cls('private', [['L', 'SD']], 2))) === 1, 'program lain melanggar');
});

test('parse_rule: minimal satu kondisi dan alasan wajib', function () {
    [, $e] = parse_rule(['reason' => 'x']);
    check(has_msg(error_msgs($e), 'minimal satu kondisi'), 'tanpa kondisi ditolak');
    [, $e] = parse_rule(['education_levels' => ['SD']]);
    check(has_msg(error_msgs($e), 'Alasan wajib'), 'tanpa alasan ditolak');
    [$r, $e] = parse_rule(['education_levels' => ['SD', 'XX'], 'max_students' => '1', 'reason' => 'ok']);
    check($e === [] && $r['education_levels'] === 'SD' && $r['max_students'] === 1, 'nilai dibersihkan');
});

function taught_world(): array
{
    $admin = make_admin();
    $t = make_tutor('Reinaldy', 'L');
    set_avail($t['tutor_id'], ['Rabu|14:30-16:00']);
    $s = make_student('Alisha', 'P', 'SMA');
    $id = create_class($admin, class_input(['name' => 'IELTS Alisha', 'tutor_id' => $t['tutor_id'], 'students' => [$s], 'rows' => [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]]]));
    return [$admin, act_as($t), $s, $id];
}

test('blokir dua arah: tutor tidak bisa menyimpan aturan yang dilanggar kelas aktifnya', function () {
    [$admin, $t] = taught_world();
    $errs = invalid(fn () => save_rule($t, $t['tutor_id'], null, ['gender_condition' => 'any_opposite', 'max_students' => '1', 'reason' => 'Tidak private lawan jenis']));
    check(has_msg($errs, 'kelas aktif "IELTS Alisha" akan melanggar aturan ini'), 'aturan ditolak');
    check((int) val('SELECT COUNT(*) FROM tutor_preference_rules') === 0, 'tidak tersimpan');
    check(has_msg(invalid(fn () => save_program_prefs($t, $t['tutor_id'], [program('TOEFL')])), 'IELTS Alisha'), 'program ditolak');
    save_rule($t, $t['tutor_id'], null, ['education_levels' => ['SD'], 'reason' => 'Tidak anak SD']);
    check((int) val('SELECT COUNT(*) FROM tutor_preference_rules') === 1, 'aturan lain tersimpan');
    check((int) val("SELECT COUNT(*) FROM audit_logs WHERE entity_type = 'tutor_preference_rule'") === 1, 'aturan tercatat di audit');
});

test('blokir dua arah: admin tidak bisa mengubah gender/jenjang siswa atau menambah siswa jika melanggar', function () {
    [$admin, $t, $s, $id] = taught_world();
    insert('tutor_preference_rules', ['tutor_id' => $t['tutor_id'], 'education_levels' => 'SD', 'reason' => 'Tidak anak SD']);
    check(has_msg(student_change_conflicts($s, 'P', 'SD'), 'Reinaldy menolak kelas ini'), 'ubah jenjang ditolak');
    check(student_change_conflicts($s, 'P', 'SMP') === [], 'jenjang lain boleh');
    insert('tutor_preference_rules', ['tutor_id' => $t['tutor_id'], 'gender_condition' => 'all_opposite', 'reason' => 'Semua lawan jenis']);
    check(has_msg(student_change_conflicts($s, 'P', 'SMA'), 'Semua lawan jenis'), 'kelas sudah melanggar terdeteksi');
    q('DELETE FROM tutor_preference_rules');
    insert('tutor_preference_rules', ['tutor_id' => $t['tutor_id'], 'min_students' => 2, 'reason' => 'Tidak kelas ramai']);
    q("UPDATE class_sessions SET class_type = 'group'");
    act_as($admin);
    check(has_msg(invalid(fn () => update_class_students($admin, $id, [$s, make_student('Budi')])), 'Tidak kelas ramai'), 'tambah siswa ditolak');
});

test('maksimal 20 aturan', function () {
    make_admin();
    $t = act_as(make_tutor('R'));
    for ($i = 0; $i < 20; $i++) {
        insert('tutor_preference_rules', ['tutor_id' => $t['tutor_id'], 'education_levels' => 'SD', 'reason' => "r$i"]);
    }
    check(has_msg(invalid(fn () => save_rule($t, $t['tutor_id'], null, ['education_levels' => ['SMP'], 'reason' => 'x'])), 'Maksimal 20'), 'aturan ke-21 ditolak');
});
