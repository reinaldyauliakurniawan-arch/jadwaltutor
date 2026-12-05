<?php

test('availability berversi: versi lama ditutup, versi baru terbuka, audit satu entri', function () {
    $admin = make_admin();
    $t = act_as(make_tutor('Reinaldy'));
    $changes = save_availability($t, $t['tutor_id'], ['Rabu|14:30-16:00' => 'available', 'Senin|09:00-10:30' => 'not_available']);
    check(count($changes) === 2, 'dua sel berubah');
    save_availability($t, $t['tutor_id'], ['Rabu|14:30-16:00' => 'not_available', 'Senin|09:00-10:30' => 'not_available']);
    $v = rows("SELECT * FROM tutor_availability WHERE day = 'Rabu' ORDER BY id");
    check(count($v) === 2, 'dua versi untuk sel yang berubah');
    check($v[0]['valid_to'] !== null && $v[0]['status'] === 'available', 'versi lama ditutup tanpa diubah statusnya');
    check($v[1]['valid_to'] === null && $v[1]['status'] === 'not_available', 'versi baru berlaku');
    check((int) val("SELECT COUNT(*) FROM tutor_availability WHERE day = 'Senin'") === 1, 'sel yang tidak berubah tidak dibuat versi baru');
    $log = row("SELECT * FROM audit_logs WHERE entity_type = 'tutor_availability' ORDER BY id DESC LIMIT 1");
    check(str_contains($log['summary'], 'Rabu 14:30-16:00 Tersedia → Tidak Bersedia'), 'ringkasan audit: ' . $log['summary']);
    $c = json_decode($log['changes'], true);
    check($c['before']['Rabu 14:30-16:00'] === 'available' && $c['after']['Rabu 14:30-16:00'] === 'not_available', 'changes sebelum/sesudah');
    check((int) val("SELECT COUNT(*) FROM audit_logs WHERE entity_type = 'tutor_availability'") === 2, 'satu entri per simpan');
});

test('mengosongkan sel hanya menutup versi lama; tidak ada dua versi berlaku', function () {
    make_admin();
    $t = act_as(make_tutor('Reinaldy'));
    save_availability($t, $t['tutor_id'], ['Rabu|14:30-16:00' => 'available']);
    save_availability($t, $t['tutor_id'], ['Rabu|14:30-16:00' => '']);
    check((int) val('SELECT COUNT(*) FROM tutor_availability WHERE valid_to IS NULL') === 0, 'tidak ada versi berlaku');
    save_availability($t, $t['tutor_id'], ['Rabu|14:30-16:00' => 'available']);
    check((int) val('SELECT COUNT(*) FROM tutor_availability WHERE valid_to IS NULL') === 1, 'satu versi berlaku');
});

test('blokir: sel berisi kelas tidak bisa jadi Tidak Bersedia/kosong, tidak ada yang tersimpan sebagian', function () {
    $admin = make_admin();
    $t = make_tutor('Reinaldy', 'L');
    set_avail($t['tutor_id'], ['Rabu|14:30-16:00']);
    create_class($admin, class_input(['name' => 'IELTS Alisha', 'tutor_id' => $t['tutor_id'], 'students' => [make_student('Alisha')], 'rows' => [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]]]));
    act_as($t);
    $errs = invalid(fn () => save_availability($t, $t['tutor_id'], ['Senin|09:00-10:30' => 'available', 'Rabu|14:30-16:00' => 'not_available']));
    check(has_msg($errs, 'Kamu masih mengajar IELTS Alisha di Rabu 14:30-16:00. Minta admin memindahkan kelas dulu.'), 'pesan menyebut kelas');
    check((int) val("SELECT COUNT(*) FROM tutor_availability WHERE day = 'Senin'") === 0, 'sel lain tidak tersimpan');
    act_as($admin);
    check(has_msg(invalid(fn () => save_availability($admin, $t['tutor_id'], ['Rabu|14:30-16:00' => ''])), 'Reinaldy masih mengajar'), 'admin juga diblokir');
});

test('admin mengubah availability tutor -> tutor diberi notifikasi', function () {
    $admin = make_admin();
    $t = make_tutor('Reinaldy');
    save_availability($admin, $t['tutor_id'], ['Rabu|14:30-16:00' => 'available']);
    check((int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$t['id']]) === 1, 'notifikasi tutor');
});

test('availability_at memakai kolom versi', function () {
    $versions = [
        ['status' => 'available', 'valid_from' => '2026-01-01 00:00:00', 'valid_to' => '2026-03-01 10:00:00'],
        ['status' => 'not_available', 'valid_from' => '2026-03-01 10:00:00', 'valid_to' => null],
    ];
    check(availability_at($versions, '2026-02-01 09:00:00') === 'available', 'versi lama');
    check(availability_at($versions, '2026-03-01 09:00:00') === 'available', 'sebelum perubahan di hari yang sama');
    check(availability_at($versions, '2026-03-01 10:00:00') === 'not_available', 'tepat saat perubahan');
    check(availability_at($versions, '2025-12-01 09:00:00') === '', 'sebelum ada versi');
});

test('otorisasi: tutor mengubah availability tutor lain -> Forbidden', function () {
    make_admin();
    $a = make_tutor('A');
    $b = make_tutor('B');
    act_as($a);
    check(forbidden(fn () => save_availability($a, $b['tutor_id'], ['Rabu|14:30-16:00' => 'available'])), 'availability tutor lain');
    check(forbidden(fn () => save_program_prefs($a, $b['tutor_id'], [program('IELTS')])), 'preferensi tutor lain');
    check(forbidden(fn () => create_class($a, class_input())), 'tutor membuat kelas');
});

test('format slot & tanggal', function () {
    check(norm_slot('09.00 - 10.30') === '09:00-10:30', 'normalisasi slot');
    check(is_slot('09:00-10:30') && !is_slot('10:30-09:00') && !is_slot('9:00-10:30'), 'validasi slot');
    check(fmt_date('2026-11-02') === 'Sen, 2 Nov 2026', 'format tanggal');
    check(day_of('2026-11-04') === 'Rabu', 'nama hari');
    check(fmt_pct(42.25) === '42,3%' && fmt_pct(null) === '—', 'format persen');
    check(schedule_dates('Rabu', '2026-11-01', '2026-11-30', '2026-11-01', '2026-12-31') === ['2026-11-04', '2026-11-11', '2026-11-18', '2026-11-25'], 'tanggal pertemuan');
});

test('slot tambahan tidak boleh tumpang-tindih', function () {
    $std = STANDARD_SLOTS;
    check(time_block_errors('20:00-21:30', $std) === [], 'slot malam lolos');
    check(time_block_errors('12:00-13:00', $std) === [], 'slot makan siang lolos (bersinggungan tidak tumpang-tindih)');
    check(time_block_errors('17:00-18:30', $std) !== [], 'tumpang-tindih 16:00-17:30 ditolak');
    check(time_block_errors('17:30-17:00', $std) !== [], 'jam terbalik ditolak');
});

test('nonaktifkan tutor: tidak bisa login, keluar dari daftar aktif; ditolak jika masih mengajar', function () {
    $admin = make_admin();
    $t = make_tutor('Reinaldy');
    q('UPDATE users SET password = ? WHERE id = ?', [password_hash('rahasia123', PASSWORD_DEFAULT), $t['id']]);
    $username = val('SELECT username FROM users WHERE id = ?', [$t['id']]);
    set_avail($t['tutor_id'], ['Rabu|14:30-16:00']);
    $id = create_class($admin, class_input(['name' => 'Kelas R', 'start_date' => add_days(today(), -14), 'tutor_id' => $t['tutor_id'], 'students' => [make_student('A')], 'rows' => [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]]]));
    check(has_msg(invalid(fn () => set_account_active($admin, $t['id'], false)), 'masih mengajar kelas aktif: Kelas R'), 'ditolak saat masih mengajar');
    finish_class($admin, $id, add_days(today(), -1));
    set_account_active($admin, $t['id'], false);
    check(val('SELECT status FROM tutors WHERE id = ?', [$t['tutor_id']]) === 'inactive', 'status tutor nonaktif');
    check(attempt_login($username, 'rahasia123') !== null, 'tidak bisa login');
    check(!in_array($t['tutor_id'], array_map('intval', array_column(tutor_options(), 'id')), true), 'tidak muncul di pilihan tutor aktif');
    act_as($admin);
    set_account_active($admin, $t['id'], true);
    check(val('SELECT status FROM tutors WHERE id = ?', [$t['tutor_id']]) === 'active', 'aktif kembali');
    check(attempt_login($username, 'rahasia123') === null, 'bisa login lagi');
});
