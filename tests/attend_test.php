<?php

test('default Skip: ruangan boleh dibooking orang lain; setelah itu Attend ditolak', function () {
    [$admin, $t, $sid] = skip_world();
    $wed = next_day('Rabu');
    $m = meetings(load_schedules($wed, $wed), load_bookings($wed, $wed), $wed, $wed, load_confirmations($wed, $wed));
    check($m[0]['status'] === 'skip', 'status awal skip');
    $sari = act_as(make_tutor('Sari'));
    create_booking($sari, ['classroom_id' => room('Oxford'), 'date' => $wed, 'time_block' => '14:30-16:00', 'notes' => 'Trial', 'needs' => 'Proyektor']);
    act_as($t);
    check(has_msg(invalid(fn () => confirm_meeting($t, $sid, $wed, null)), 'sudah dibooking Sari'), 'Attend ditolak karena ruangan sudah dibooking');
});

test('Attend mengunci ruangan; kembali ke Skip membukanya lagi', function () {
    [$admin, $t, $sid] = skip_world();
    $wed = next_day('Rabu');
    confirm_meeting($t, $sid, $wed, parse_needs(['Proyektor', 'Bukan pilihan'], 'Kabel HDMI'));
    $c = row('SELECT * FROM meeting_confirmations');
    check($c['needs'] === 'Proyektor, Kabel HDMI', 'kebutuhan tersimpan: ' . $c['needs']);
    $m = meetings(load_schedules($wed, $wed), load_bookings($wed, $wed), $wed, $wed, load_confirmations($wed, $wed));
    check($m[0]['status'] === 'attend', 'status attend');
    $sari = act_as(make_tutor('Sari'));
    check(has_msg(invalid(fn () => create_booking($sari, ['classroom_id' => room('Oxford'), 'date' => $wed, 'time_block' => '14:30-16:00'])), 'sudah dikonfirmasi Attend'), 'booking ditolak setelah Attend');
    act_as($admin);
    unconfirm_meeting($admin, $sid, $wed);
    check((int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$t['id']]) === 1, 'tutor diberi tahu saat admin mengubah ke Skip');
    act_as($sari);
    check(create_booking($sari, ['classroom_id' => room('Oxford'), 'date' => $wed, 'time_block' => '14:30-16:00']) > 0, 'ruangan bisa dibooking lagi');
});

test('Libur menghapus Attend; Attend ditolak saat pertemuan Libur', function () {
    [$admin, $t, $sid] = skip_world();
    $wed = next_day('Rabu');
    confirm_meeting($t, $sid, $wed, null);
    create_skip($t, $sid, $wed, 'libur', 'Libur nasional');
    check((int) val('SELECT COUNT(*) FROM meeting_confirmations') === 0, 'konfirmasi terhapus');
    check(has_msg(invalid(fn () => confirm_meeting($t, $sid, $wed, null)), 'Libur/Postpone'), 'Attend ditolak');
});

test('otorisasi & waktu: tutor lain ditolak, tutor tidak bisa untuk pertemuan lampau, admin bisa', function () {
    [$admin, $t, $sid] = skip_world();
    $other = act_as(make_tutor('Lain'));
    check(forbidden(fn () => confirm_meeting($other, $sid, next_day('Rabu'), null)), 'tutor lain ditolak');
    $past = next_day('Rabu', add_days(today(), -20));
    act_as($t);
    check(has_msg(invalid(fn () => confirm_meeting($t, $sid, $past, null)), 'sudah lewat'), 'tutor lampau ditolak');
    act_as($admin);
    confirm_meeting($admin, $sid, $past, null);
    check((int) val('SELECT COUNT(*) FROM meeting_confirmations') === 1, 'admin boleh lampau');
    check(has_msg(invalid(fn () => confirm_meeting($admin, $sid, add_days($past, 1), null)), 'Tidak ada pertemuan'), 'tanggal tanpa pertemuan ditolak');
});
