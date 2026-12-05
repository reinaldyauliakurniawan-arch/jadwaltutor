<?php

/** Admin, tutor R (Rabu 14:30 & Jumat 09:00 tersedia), kelas IELTS Alisha di Rabu 14:30 Oxford. */
function skip_world(): array
{
    $admin = make_admin();
    $t = make_tutor('Reinaldy', 'L');
    set_avail($t['tutor_id'], ['Rabu|14:30-16:00', 'Jumat|09:00-10:30']);
    $id = create_class($admin, class_input(['name' => 'IELTS Alisha', 'start_date' => add_days(today(), -60), 'tutor_id' => $t['tutor_id'], 'students' => [make_student('Alisha')], 'rows' => [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]]]));
    $sid = (int) val('SELECT id FROM schedules WHERE class_session_id = ?', [$id]);
    q('DELETE FROM notifications');
    return [$admin, act_as($t), $sid, $id];
}

test('Libur oleh tutor: tersimpan sebagai regular_skip, admin diberi notifikasi', function () {
    [$admin, $t, $sid] = skip_world();
    $wed = next_day('Rabu');
    $id = create_skip($t, $sid, $wed, 'libur', 'Libur nasional');
    $b = row('SELECT * FROM room_bookings WHERE id = ?', [$id]);
    check($b['type'] === 'regular_skip' && $b['skip_kind'] === 'libur' && (int) $b['classroom_id'] === room('Oxford'), 'skip benar');
    check((int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$admin['id']]) === 1, 'admin diberi notifikasi');
    check(has_msg(invalid(fn () => create_skip($t, $sid, $wed, 'postpone', 'lagi')), 'sudah ditandai'), 'skip ganda ditolak');
    check(has_msg(invalid(fn () => create_skip($t, $sid, add_days($wed, 1), 'libur', 'x')), 'Tidak ada pertemuan'), 'tanggal tanpa pertemuan ditolak');
    check(has_msg(invalid(fn () => create_skip($t, $sid, add_days($wed, 7), 'libur', '')), 'Alasan wajib'), 'alasan wajib');
});

test('tutor tidak bisa skip pertemuan lampau atau kelas tutor lain; admin bisa lampau', function () {
    [$admin, $t, $sid] = skip_world();
    $past = next_day('Rabu', add_days(today(), -20));
    check(has_msg(invalid(fn () => create_skip($t, $sid, $past, 'libur', 'x')), 'sudah lewat'), 'lampau ditolak untuk tutor');
    $other = act_as(make_tutor('Lain'));
    check(forbidden(fn () => create_skip($other, $sid, next_day('Rabu'), 'libur', 'x')), 'kelas tutor lain ditolak');
    act_as($admin);
    check(create_skip($admin, $sid, $past, 'libur', 'Dicatat admin') > 0, 'admin boleh lampau');
});

test('Postpone dengan pengganti: status Postpone, pengganti tampil, ruangan asli bisa dibooking', function () {
    [$admin, $t, $sid, $classId] = skip_world();
    $wed = next_day('Rabu');
    $fri = next_day('Jumat', $wed);
    $skip = create_skip($t, $sid, $wed, 'postpone', 'Sakit', ['date' => $fri, 'time_block' => '09:00-10:30', 'classroom_id' => room('Sydney')]);
    $rep = row('SELECT * FROM room_bookings WHERE replaces_skip_id = ?', [$skip]);
    check($rep && $rep['type'] === 'temporary' && (int) $rep['class_session_id'] === $classId && $rep['date'] === $fri, 'pengganti tersimpan');
    $m = meetings(load_schedules($wed, $fri), load_bookings($wed, $fri), $wed, $fri);
    $statuses = array_column($m, 'status');
    check($statuses === ['postpone', 'pengganti'], 'status: ' . implode(',', $statuses));
    check((int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$admin['id']]) === 2, 'admin diberi notifikasi skip + pengganti');
    $other = act_as(make_tutor('Sari'));
    check(create_booking($other, ['classroom_id' => room('Oxford'), 'date' => $wed, 'time_block' => '14:30-16:00', 'notes' => 'Trial']) > 0, 'ruangan asli bisa dibooking');
});

test('Pindah ruangan: pengganti di tanggal + slot sama, ruangan berbeda', function () {
    [$admin, $t, $sid] = skip_world();
    $wed = next_day('Rabu');
    create_skip($t, $sid, $wed, 'postpone', 'AC rusak', ['date' => $wed, 'time_block' => '14:30-16:00', 'classroom_id' => room('Sydney')]);
    $m = meetings(load_schedules($wed, $wed), load_bookings($wed, $wed), $wed, $wed);
    check(array_column($m, 'status') === ['postpone', 'pindah'], 'status pindah');
});

test('pengganti ditolak jika tutor tidak tersedia; postpone tanpa pengganti masuk daftar belum dijadwalkan', function () {
    [$admin, $t, $sid] = skip_world();
    $wed = next_day('Rabu');
    $errs = invalid(fn () => create_skip($t, $sid, $wed, 'postpone', 'Sakit', ['date' => next_day('Kamis', $wed), 'time_block' => '09:00-10:30', 'classroom_id' => room('Sydney')]));
    check(has_msg($errs, 'Reinaldy tidak bersedia'), 'pengganti di slot tidak tersedia ditolak');
    check((int) val('SELECT COUNT(*) FROM room_bookings') === 0, 'skip ikut dibatalkan (satu transaksi)');
    $skip = create_skip($t, $sid, $wed, 'postpone', 'Sakit');
    check(array_column(unscheduled_postpones($t['tutor_id']), 'id') === [$skip], 'muncul di daftar belum dijadwalkan');
    create_replacement($t, $skip, ['date' => next_day('Jumat', $wed), 'time_block' => '09:00-10:30', 'classroom_id' => room('Sydney')]);
    check(unscheduled_postpones($t['tutor_id']) === [], 'hilang setelah dijadwalkan ulang');
    check(has_msg(invalid(fn () => create_replacement($t, $skip, ['date' => next_day('Jumat', $wed), 'time_block' => '09:00-10:30', 'classroom_id' => room('Melbourne')])), 'sudah punya'), 'satu pengganti per skip');
});

test('batalkan skip ikut menghapus pengganti; tutor hanya membatalkan skip buatannya', function () {
    [$admin, $t, $sid] = skip_world();
    $wed = next_day('Rabu');
    act_as($admin);
    $skipAdmin = create_skip($admin, $sid, $wed, 'libur', 'Admin');
    act_as($t);
    check(forbidden(fn () => cancel_booking($t, $skipAdmin)), 'skip buatan admin tidak bisa dibatalkan tutor');
    $wed2 = add_days($wed, 7);
    $skip = create_skip($t, $sid, $wed2, 'postpone', 'Sakit', ['date' => next_day('Jumat', $wed2), 'time_block' => '09:00-10:30', 'classroom_id' => room('Sydney')]);
    cancel_booking($t, $skip);
    check((int) val('SELECT COUNT(*) FROM room_bookings WHERE id = ? OR replaces_skip_id = ?', [$skip, $skip]) === 0, 'skip & pengganti terhapus');
    $log = row("SELECT * FROM audit_logs WHERE action = 'delete' ORDER BY id DESC LIMIT 1");
    check(count(json_decode($log['changes'], true)['before']['bookings']) === 2, 'isi yang dihapus tetap di audit log');
});

test('booking 6.4: slot lewat, duplikat, ruangan dipakai kelas, tutor bentrok', function () {
    [$admin, $t, $sid] = skip_world();
    $wed = next_day('Rabu');
    $past = add_days(today(), -1);
    check(has_msg(invalid(fn () => create_booking($t, ['classroom_id' => room('Sydney'), 'date' => $past, 'time_block' => '09:00-10:30'])), 'sudah lewat'), 'slot lewat ditolak');
    check(has_msg(invalid(fn () => create_booking($t, ['classroom_id' => room('Oxford'), 'date' => $wed, 'time_block' => '14:30-16:00'])), 'Tutor sudah punya pertemuan'), 'tutor kelas itu tidak bisa booking slot yang sama');
    check(has_msg(invalid(fn () => create_booking($t, ['classroom_id' => room('Sydney'), 'date' => $wed, 'time_block' => '14:30-16:00'])), 'Tutor sudah punya pertemuan'), 'tutor bentrok ditolak');
    $sari = act_as(make_tutor('Sari'));
    create_booking($sari, ['classroom_id' => room('Sydney'), 'date' => $wed, 'time_block' => '09:00-10:30', 'notes' => 'Rapat']);
    act_as($admin);
    check(has_msg(invalid(fn () => create_booking($admin, ['classroom_id' => room('Sydney'), 'date' => $wed, 'time_block' => '09:00-10:30', 'tutor_id' => null])), 'sudah dibooking'), 'duplikat ditolak');
    check(create_booking($admin, ['classroom_id' => room('Stanford'), 'date' => $wed, 'time_block' => '09:00-10:30', 'tutor_id' => null]) > 0, 'admin tanpa tutor boleh');
    check((int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$admin['id']]) === 1, 'booking tutor -> notifikasi admin');
});

test('race booking: unique key menolak baris kedua', function () {
    $admin = make_admin();
    $row = ['classroom_id' => room('Sydney'), 'date' => add_days(today(), 3), 'time_block' => '09:00-10:30', 'type' => 'temporary', 'created_by' => $admin['id']];
    insert('room_bookings', $row);
    $dup = false;
    try {
        insert('room_bookings', $row);
    } catch (PDOException $e) {
        $dup = is_duplicate_key($e);
    }
    check($dup, 'unique key room_bookings_slot_unique aktif dan dikenali sebagai duplikat');
});

test('booking: tutor hanya membatalkan booking miliknya', function () {
    [$admin, $t] = skip_world();
    $sari = act_as(make_tutor('Sari'));
    $id = create_booking($sari, ['classroom_id' => room('Sydney'), 'date' => next_day('Rabu'), 'time_block' => '09:00-10:30']);
    act_as($t);
    check(forbidden(fn () => cancel_booking($t, $id)), 'booking orang lain ditolak');
    act_as($sari);
    cancel_booking($sari, $id);
    check((int) val('SELECT COUNT(*) FROM room_bookings') === 0, 'booking sendiri dibatalkan');
});
