<?php

const WED = 'Rabu|14:30-16:00';

/** Admin, tutor Reinaldy (tersedia Rabu 14:30 & Jumat 09:00), siswa Alisha. */
function world(): array
{
    $admin = make_admin();
    $t = make_tutor('Reinaldy', 'L');
    set_avail($t['tutor_id'], [WED, 'Jumat|09:00-10:30']);
    $s = make_student('Alisha', 'P', 'SMA');
    return [$admin, $t, $s];
}

function wed_class(array $t, array $students, array $over = []): array
{
    return class_input($over + [
        'tutor_id' => $t['tutor_id'],
        'students' => $students,
        'rows' => [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]],
    ]);
}

test('kelas valid tersimpan beserta jadwal, siswa, tutor, audit, notifikasi', function () {
    [$admin, $t, $s] = world();
    $id = create_class($admin, wed_class($t, [$s], ['name' => 'IELTS Alisha']));
    check($id > 0, 'kelas dibuat');
    $sch = rows('SELECT * FROM schedules WHERE class_session_id = ?', [$id]);
    check(count($sch) === 1 && $sch[0]['valid_from'] === today() && $sch[0]['valid_to'] === null, 'satu jadwal berlaku sejak tanggal mulai');
    check((int) val('SELECT tutor_id FROM class_session_tutor WHERE class_session_id = ?', [$id]) === $t['tutor_id'], 'class_session_tutor tersinkron');
    check((int) val("SELECT COUNT(*) FROM audit_logs WHERE entity_type = 'class_session'") === 1, 'audit tercatat');
    check((int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$t['id']]) === 1, 'tutor diberi notifikasi');
});

test('batas siswa per jenis kelas', function () {
    [$admin, $t, $s] = world();
    $s2 = make_student('B', 'P');
    $s3 = make_student('C', 'P');
    $s4 = make_student('D', 'P');
    check(has_msg(invalid(fn () => create_class($admin, wed_class($t, [$s, $s2]))), 'private harus tepat 1'), 'private 2 siswa ditolak');
    check(has_msg(invalid(fn () => create_class($admin, wed_class($t, [$s, $s2, $s3, $s4], ['class_type' => 'semi-private']))), 'semi-private harus 2–3'), 'semi-private 4 ditolak');
    check(has_msg(invalid(fn () => create_class($admin, wed_class($t, [$s], ['class_type' => 'group']))), 'group minimal 2'), 'group 1 ditolak');
    check(invalid(fn () => create_class($admin, wed_class($t, [$s, $s2, $s3], ['class_type' => 'semi-private']))) === null, 'semi-private 3 lolos');
});

test('A1 slot nonaktif / tutor nonaktif ditolak', function () {
    [$admin, $t, $s] = world();
    q("UPDATE time_blocks SET is_active = 0 WHERE time_block = '14:30-16:00'");
    check(has_msg(invalid(fn () => create_class($admin, wed_class($t, [$s]))), 'tidak valid/aktif'), 'slot nonaktif ditolak');
    q("UPDATE time_blocks SET is_active = 1");
    q("UPDATE tutors SET status = 'inactive' WHERE id = ?", [$t['tutor_id']]);
    check(has_msg(invalid(fn () => create_class($admin, wed_class($t, [$s]))), 'tidak aktif'), 'tutor nonaktif ditolak');
    q("UPDATE tutors SET status = 'active' WHERE id = ?", [$t['tutor_id']]);
    check(invalid(fn () => create_class($admin, wed_class($t, [$s]))) === null, 'slot & tutor aktif lolos');
});

test('A2 tutor tidak tersedia ditolak', function () {
    [$admin, $t, $s] = world();
    $in = wed_class($t, [$s]);
    $in['rows'][0]['day'] = 'Kamis';
    check(has_msg(invalid(fn () => create_class($admin, $in)), 'belum menandai Tersedia di Kamis 14:30-16:00'), 'belum diisi ditolak');
    set_avail($t['tutor_id'], ['Kamis|14:30-16:00'], 'not_available');
    check(has_msg(invalid(fn () => create_class($admin, $in)), 'Reinaldy tidak bersedia di Kamis 14:30-16:00.'), 'tidak bersedia ditolak');
});

test('A3 tutor sudah mengajar di slot sama ditolak; lolos jika jadwal lama berakhir sebelum T', function () {
    [$admin, $t, $s] = world();
    $s2 = make_student('Budi', 'L');
    create_class($admin, wed_class($t, [$s], ['name' => 'Lama']));
    $in = wed_class($t, [$s2]);
    $in['rows'][0]['classroom_id'] = room('Sydney');
    check(has_msg(invalid(fn () => create_class($admin, $in)), 'Reinaldy sudah mengajar kelas "Lama"'), 'bentrok tutor ditolak');
    q('UPDATE schedules SET valid_to = ?', [add_days(today(), 6)]);
    $in['start_date'] = add_days(today(), 7);
    check(invalid(fn () => create_class($admin, $in)) === null, 'masa berlaku tidak tumpang-tindih lolos');
});

test('A4 ruangan dipakai kelas lain ditolak; ruangan lain lolos', function () {
    [$admin, $t, $s] = world();
    $t2 = make_tutor('Sari', 'P');
    set_avail($t2['tutor_id'], [WED]);
    create_class($admin, wed_class($t, [$s], ['name' => 'IELTS Alisha']));
    $s2 = make_student('Budi');
    check(has_msg(invalid(fn () => create_class($admin, wed_class($t2, [$s2]))), 'Rabu 14:30-16:00: Ruang Oxford sudah dipakai kelas "IELTS Alisha".'), 'bentrok ruangan ditolak');
    $in = wed_class($t2, [$s2]);
    $in['rows'][0]['classroom_id'] = room('Sydney');
    check(invalid(fn () => create_class($admin, $in)) === null, 'ruangan lain lolos');
});

test('A5 booking temporary di ruangan/tutor pada tanggal >= T ditolak', function () {
    [$admin, $t, $s] = world();
    $wed = next_day('Rabu');
    insert('room_bookings', ['classroom_id' => room('Oxford'), 'date' => $wed, 'time_block' => '14:30-16:00', 'type' => 'temporary', 'created_by' => $admin['id']]);
    check(has_msg(invalid(fn () => create_class($admin, wed_class($t, [$s]))), 'sudah dibooking'), 'booking ruangan ditolak');
    check(invalid(fn () => create_class($admin, wed_class($t, [$s], ['start_date' => add_days($wed, 1)]))) === null, 'booking sebelum T lolos');
    q('DELETE FROM schedules');
    q('DELETE FROM class_session_student');
    q('DELETE FROM class_session_tutor');
    q('DELETE FROM class_sessions');
    q('UPDATE room_bookings SET classroom_id = ?, tutor_id = ?', [room('Sydney'), $t['tutor_id']]);
    check(has_msg(invalid(fn () => create_class($admin, wed_class($t, [$s]))), 'punya booking ruangan'), 'booking milik tutor ditolak');
});

test('A6 siswa sudah punya kelas lain di slot sama ditolak', function () {
    [$admin, $t, $s] = world();
    $t2 = make_tutor('Sari', 'P');
    set_avail($t2['tutor_id'], [WED]);
    create_class($admin, wed_class($t, [$s], ['name' => 'Kelas A']));
    $in = wed_class($t2, [$s]);
    $in['rows'][0]['classroom_id'] = room('Sydney');
    check(has_msg(invalid(fn () => create_class($admin, $in)), 'siswa Alisha sudah ada di kelas "Kelas A"'), 'bentrok siswa ditolak');
    $in['students'] = [make_student('Lain')];
    check(invalid(fn () => create_class($admin, $in)) === null, 'siswa lain lolos');
});

test('A7 kapasitas ruangan fisik; ruangan offsite tidak dicek', function () {
    [$admin, $t, $s] = world();
    q('UPDATE classrooms SET capacity = 1');
    $in = wed_class($t, [$s, make_student('B')], ['class_type' => 'group']);
    check(has_msg(invalid(fn () => create_class($admin, $in)), 'kapasitas Ruang Oxford (1)'), 'kapasitas kurang ditolak');
    $in['rows'][0]['classroom_id'] = room('Other class');
    check(invalid(fn () => create_class($admin, $in)) === null, 'offsite lolos');
});

test('A8 preferensi tutor dilanggar ditolak; rekomendasi tidak memuat tutor itu', function () {
    [$admin, $t, $s] = world();
    insert('tutor_preference_rules', ['tutor_id' => $t['tutor_id'], 'gender_condition' => 'any_opposite', 'max_students' => 1, 'reason' => 'Tidak mengajar lawan jenis jika private']);
    check(has_msg(invalid(fn () => create_class($admin, wed_class($t, [$s]))), 'Reinaldy menolak kelas ini: "Tidak mengajar lawan jenis jika private".'), 'aturan cocok ditolak');
    $rec = recommend_tutors(['id' => null, 'program_id' => program('IELTS'), 'class_type' => 'private', 'students' => [$s], 'rows' => [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]], 'from' => today()]);
    check(!in_array($t['tutor_id'], array_column($rec['fit'], 'id')), 'tidak di daftar cocok');
    check(in_array($t['tutor_id'], array_column($rec['unfit'], 'id')), 'ada di daftar tidak cocok');
    check(invalid(fn () => create_class($admin, wed_class($t, [make_student('Budi', 'L')]))) === null, 'siswa sesama jenis lolos');
});

test('A9 dua jadwal hari+slot sama dalam satu kelas ditolak', function () {
    [$admin, $t, $s] = world();
    $in = wed_class($t, [$s]);
    $in['rows'][] = ['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => room('Sydney')];
    check(has_msg(invalid(fn () => create_class($admin, $in)), 'dua jadwal di hari dan slot yang sama'), 'duplikat ditolak');
    $in['rows'][1] = ['day' => 'Jumat', 'time_block' => '09:00-10:30', 'classroom_id' => room('Sydney')];
    check(invalid(fn () => create_class($admin, $in)) === null, 'dua slot berbeda lolos');
});

test('semua pelanggaran dikembalikan sekaligus', function () {
    [$admin, $t, $s] = world();
    $in = wed_class($t, [$s, make_student('X')]);
    $in['rows'][0]['day'] = 'Senin';
    $errs = invalid(fn () => create_class($admin, $in));
    check(count($errs) >= 2, 'lebih dari satu error: ' . implode(' | ', $errs ?? []));
});

test('versioning jadwal: ubah jadwal menutup versi lama dan membuka versi baru', function () {
    [$admin, $t, $s] = world();
    $id = create_class($admin, wed_class($t, [$s], ['start_date' => add_days(today(), -30)]));
    $from = add_days(today(), 3);
    change_schedule($admin, $id, $t['tutor_id'], [['day' => 'Jumat', 'time_block' => '09:00-10:30', 'classroom_id' => room('Sydney')]], $from);
    $all = rows('SELECT * FROM schedules WHERE class_session_id = ? ORDER BY id', [$id]);
    check(count($all) === 2, 'dua versi');
    check($all[0]['valid_to'] === add_days($from, -1), 'versi lama ditutup T-1');
    check($all[1]['valid_from'] === $from && $all[1]['valid_to'] === null, 'versi baru terbuka');
    check((int) val('SELECT COUNT(*) FROM schedules WHERE class_session_id = ? AND valid_to IS NULL', [$id]) === 1, 'hanya satu versi berlaku');
    check(invalid(fn () => change_schedule($admin, $id, $t['tutor_id'], [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]], add_days($from, -1))) !== null, 'tanggal berlaku sebelum versi terakhir ditolak');
});

test('ganti tutor: notifikasi ke tutor lama dan baru; skip setelah T dihapus', function () {
    [$admin, $t, $s] = world();
    $t2 = make_tutor('Sari', 'P');
    set_avail($t2['tutor_id'], [WED]);
    $id = create_class($admin, wed_class($t, [$s]));
    $sid = (int) val('SELECT id FROM schedules WHERE class_session_id = ?', [$id]);
    $wed2 = next_day('Rabu', add_days(today(), 8));
    create_skip($admin, $sid, $wed2, 'libur', 'Libur nasional');
    q('DELETE FROM notifications');
    change_schedule($admin, $id, $t2['tutor_id'], [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]], add_days(today(), 1));
    check((int) val('SELECT COUNT(*) FROM notifications WHERE user_id IN (?, ?)', [$t['id'], $t2['id']]) === 2, 'dua tutor diberi notifikasi');
    check((int) val('SELECT COUNT(*) FROM room_bookings') === 0, 'skip setelah tanggal berlaku dihapus');
    $tutors = array_map('intval', array_column(rows('SELECT tutor_id FROM class_session_tutor WHERE class_session_id = ?', [$id]), 'tutor_id'));
    sort($tutors);
    check($tutors === [$t['tutor_id'], $t2['tutor_id']], 'tutor lama masih berlaku hari ini, tutor baru mulai besok');
});

test('selesaikan kelas: jadwal ditutup, skip setelah end_date dihapus, slot terbuka', function () {
    [$admin, $t, $s] = world();
    $id = create_class($admin, wed_class($t, [$s], ['start_date' => add_days(today(), -14)]));
    $sid = (int) val('SELECT id FROM schedules WHERE class_session_id = ?', [$id]);
    $wed = next_day('Rabu', add_days(today(), 1));
    create_skip($admin, $sid, $wed, 'postpone', 'Sakit', ['date' => next_day('Jumat', $wed), 'time_block' => '09:00-10:30', 'classroom_id' => room('Sydney')]);
    finish_class($admin, $id, add_days(today(), -1));
    check(val('SELECT status FROM class_sessions WHERE id = ?', [$id]) === 'inactive', 'status inactive');
    check(val('SELECT valid_to FROM schedules WHERE id = ?', [$sid]) === add_days(today(), -1), 'jadwal ditutup di end_date');
    check((int) val('SELECT COUNT(*) FROM room_bookings') === 0, 'skip & pengganti dihapus');
    check(invalid(fn () => finish_class($admin, $id, today())) !== null, 'tidak bisa diselesaikan dua kali');
    check(save_availability(act_as($t), $t['tutor_id'], [WED => 'not_available']) !== [], 'slot terbuka untuk diubah');
});

test('tambah siswa yang bentrok jadwal ditolak', function () {
    [$admin, $t, $s] = world();
    $t2 = make_tutor('Sari', 'P');
    set_avail($t2['tutor_id'], [WED]);
    $b = make_student('Budi');
    $c = make_student('Citra');
    $id = create_class($admin, wed_class($t, [$s, $b], ['class_type' => 'group']));
    $in = wed_class($t2, [$c]);
    $in['rows'][0]['classroom_id'] = room('Sydney');
    create_class($admin, $in);
    check(has_msg(invalid(fn () => update_class_students($admin, $id, [$s, $b, $c])), 'siswa Citra'), 'siswa bentrok ditolak');
    update_class_students($admin, $id, [$s, $b, make_student('Dewi')]);
    check(count(class_student_ids($id)) === 3, 'siswa valid ditambahkan');
});

test('ruangan non-fisik boleh dipakai beberapa kelas di slot sama', function () {
    [$admin, $t, $s] = world();
    $t2 = make_tutor('Sari', 'P');
    set_avail($t2['tutor_id'], [WED]);
    $online = room('Other class');
    create_class($admin, wed_class($t, [$s], ['rows' => [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => $online]]]));
    check(invalid(fn () => create_class($admin, wed_class($t2, [make_student('Budi')], ['rows' => [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => $online]]]))) === null, 'kelas kedua di ruangan offsite lolos');
});

test('gender/jenjang kosong tidak dianggap lawan jenis', function () {
    check(!rule_matches(['gender_condition' => 'any_opposite'], null, ['class_type' => 'private', 'students' => [['gender' => 'P', 'education_level' => null]]]), 'tutor tanpa gender');
    check(!rule_matches(['gender_condition' => 'any_opposite'], 'L', ['class_type' => 'private', 'students' => [['gender' => null, 'education_level' => null]]]), 'siswa tanpa gender');
    check(!rule_matches(['education_levels' => 'SD'], 'L', ['class_type' => 'private', 'students' => [['gender' => 'L', 'education_level' => null]]]), 'jenjang kosong tidak cocok SD');
});
