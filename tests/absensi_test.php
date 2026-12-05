<?php

/** Kelas Rabu 14:30 tutor Reinaldy, 2 siswa, mulai 120 hari lalu. */
function absen_world(): array
{
    $admin = make_admin();
    $t = make_tutor('Reinaldy', 'L');
    set_avail($t['tutor_id'], ['Rabu|14:30-16:00']);
    $s1 = make_student('Alisha');
    $s2 = make_student('Bima');
    $cid = create_class($admin, class_input(['name' => 'EL Rei', 'class_type' => 'semi-private', 'start_date' => add_days(today(), -120), 'tutor_id' => $t['tutor_id'], 'students' => [$s1, $s2],
        'rows' => [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]]]));
    q('DELETE FROM notifications');
    return [$admin, act_as($t), $cid, $s1, $s2];
}

function sign_in(array $students, array $over = []): array
{
    return $over + ['date' => today(), 'material' => 'Unit 1', 'status' => array_fill_keys($students, 'present'), 'gse' => array_fill_keys($students, '1')];
}

test('periode gaji 26–25', function () {
    check(period_of('2026-11-26') === '2026-12', '26 Nov masuk Des');
    check(period_of('2026-12-25') === '2026-12', '25 Des masuk Des');
    check(period_of('2026-12-26') === '2027-01', '26 Des masuk Jan');
    check(period_range('2027-01') === ['2026-12-26', '2027-01-25'], 'rentang Jan');
});

test('tanda tangan: nomor otomatis, siswa wajib, tanggal depan ditolak, anti-dobel hari sama', function () {
    [$admin, $t, $cid, $s1, $s2] = absen_world();
    check(has_msg(invalid(fn () => sign_meeting($t, $cid, sign_in([$s1, $s2], ['date' => add_days(today(), 1)]))), 'belum terjadi'), 'tanggal depan ditolak');
    check(has_msg(invalid(fn () => sign_meeting($t, $cid, sign_in([$s1]))), 'semua siswa'), 'semua siswa wajib diisi');
    $id = sign_meeting($t, $cid, sign_in([$s1, $s2]));
    $a = row('SELECT * FROM attendances WHERE id = ?', [$id]);
    check((int) $a['meeting_no'] === 1 && (int) $a['tutor_id'] === $t['tutor_id'] && $a['replaced_tutor_id'] === null, 'pertemuan 1 oleh tutor kelas');
    check((int) val('SELECT COUNT(*) FROM attendance_students WHERE attendance_id = ? AND gse = 1', [$id]) === 2, 'GSE tersimpan');
    check(has_msg(invalid(fn () => sign_meeting($t, $cid, sign_in([$s1, $s2]))), 'hari yang sama'), 'hari sama perlu konfirmasi');
    $id2 = sign_meeting($t, $cid, sign_in([$s1, $s2], ['same_day' => '1']));
    check((int) val('SELECT meeting_no FROM attendances WHERE id = ?', [$id2]) === 2, 'pertemuan 2 setelah konfirmasi');
    // klik ganda yang lolos ke DB tetap ditolak oleh UNIQUE
    check(has_msg(invalid(fn () => sign_meeting($admin, $cid, sign_in([$s1, $s2], ['tutor_id' => $t['tutor_id'], 'meeting_no' => 2, 'same_day' => '1']))), 'sudah ditandatangani'), 'nomor yang sama ditolak');
});

test('pengganti: tutor lain boleh tanda tangan, tercatat pengganti, tutor asli diberi tahu', function () {
    [$admin, $t, $cid, $s1, $s2] = absen_world();
    $sal = act_as(make_tutor('Salsabila', 'P'));
    $id = sign_meeting($sal, $cid, sign_in([$s1, $s2]));
    $a = row('SELECT * FROM attendances WHERE id = ?', [$id]);
    check((int) $a['tutor_id'] === $sal['tutor_id'] && (int) $a['replaced_tutor_id'] === $t['tutor_id'], 'tercatat pengganti Reinaldy');
    check((int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$t['id']]) === 1, 'tutor asli diberi notifikasi');
    act_as($t);
    check(forbidden(fn () => cancel_attendance($t, $id)), 'tutor lain tidak bisa membatalkan');
    act_as($sal);
    cancel_attendance($sal, $id);
    check((int) val('SELECT COUNT(*) FROM attendances') === 0, 'pemilik bisa membatalkan');
});

test('telat: lebih dari 1x24 jam setelah jam selesai', function () {
    [$admin, $t, $cid, $s1, $s2] = absen_world();
    $old = next_day('Rabu', add_days(today(), -14));
    $id = sign_meeting($t, $cid, sign_in([$s1, $s2], ['date' => $old]));
    check((int) val('SELECT is_late FROM attendances WHERE id = ?', [$id]) === 1, 'dua minggu lalu = telat');
    $id2 = sign_meeting($t, $cid, sign_in([$s1, $s2], ['date' => today()]));
    check((int) val('SELECT is_late FROM attendances WHERE id = ?', [$id2]) === 0, 'hari ini = tidak telat');
    check(!is_late_sign($cid, $old, strtotime($old . ' 16:00') + 86400 - 60), 'kurang dari 24 jam = tidak telat');
});

test('paket: nomor lanjut setelah pertemuan sebelum aplikasi, di luar paket ditandai, perpanjang menutupinya', function () {
    [$admin, $t, $cid, $s1, $s2] = absen_world();
    add_package($admin, $cid, program('IELTS'), 2, 'Paket awal');
    set_meetings_before($admin, $cid, 1);
    act_as($t);
    $d = fn (int $w) => next_day('Rabu', add_days(today(), -7 * $w - 6));
    sign_meeting($t, $cid, sign_in([$s1, $s2], ['date' => $d(3)]));
    $id3 = sign_meeting($t, $cid, sign_in([$s1, $s2], ['date' => $d(2)]));
    check((int) val('SELECT meeting_no FROM attendances WHERE id = ?', [$id3]) === 3, 'mulai dari pertemuan 2, lalu 3');
    check((int) val('SELECT is_extra FROM attendances WHERE id = ?', [$id3]) === 1, 'pertemuan 3 di luar paket 2');
    check((int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$admin['id']]) === 1, 'admin diberi tahu');
    act_as($admin);
    check(has_msg(invalid(fn () => set_meetings_before($admin, $cid, 2)), 'sudah ditandatangani'), 'tidak bisa menimpa nomor yang dipakai');
    add_package($admin, $cid, program('GE'), 8, 'Perpanjang');
    $a = row('SELECT * FROM attendances WHERE id = ?', [$id3]);
    check((int) $a['is_extra'] === 0 && (int) $a['program_id'] === program('GE'), 'perpanjangan menutupi pertemuan 3 dengan program baru');
    check(package_total(class_packages($cid)) === 10, 'total paket 10');
});

test('fee: tarif berlaku per tanggal, gaji tetap 0, tidak dibayar, tarif kosong', function () {
    [$admin, $t, $cid, $s1, $s2] = absen_world();
    $d1 = next_day('Rabu', add_days(today(), -40));
    $d2 = add_days($d1, 7);
    $a1 = sign_meeting($t, $cid, sign_in([$s1, $s2], ['date' => $d1]));
    $a2 = sign_meeting($t, $cid, sign_in([$s1, $s2], ['date' => $d2]));
    $fees = fn () => array_column(with_fees(rows('SELECT * FROM attendances ORDER BY id')), null, 'id');
    check($fees()[$a1]['pay_status'] === 'no_rate', 'tanpa tarif = Tarif belum diisi');
    act_as($admin);
    save_rate($admin, $t['tutor_id'], program('IELTS'), '50.000', add_days($d1, -30));
    save_rate($admin, $t['tutor_id'], program('IELTS'), '60000', $d2);
    $f = $fees();
    check($f[$a1]['fee'] === 50000.0 && $f[$a2]['fee'] === 60000.0, 'tarif mengikuti tanggal pertemuan');
    [$n, $delta] = rate_change_impact($t['tutor_id'], program('IELTS'), 55000, $d1);
    check($n === 1 && $delta === 5000.0, "dampak ubah tarif mundur: $n pertemuan, selisih $delta");
    set_unpaid($admin, $a1, 'Kelas uji coba');
    check($fees()[$a1]['pay_status'] === 'unpaid' && $fees()[$a1]['fee'] === 0.0, 'tidak dibayar = 0');
    save_pay_type($admin, $t['tutor_id'], 'salaried', $d2, '');
    check($fees()[$a2]['pay_status'] === 'salaried', 'gaji tetap sejak d2 = 0');
});

test('kunci periode: fee dibekukan, tutor ditolak, admin susulan ke periode berikutnya, buka kunci hitung ulang', function () {
    [$admin, $t, $cid, $s1, $s2] = absen_world();
    $p = period_of(add_days(today(), -70));
    [$from, $to] = period_range($p);
    $d = next_day('Rabu', $from);
    $id = sign_meeting($t, $cid, sign_in([$s1, $s2], ['date' => $d]));
    act_as($admin);
    check(has_msg(invalid(fn () => lock_period($admin, $p)), 'belum punya tarif'), 'tidak bisa kunci jika ada tarif kosong');
    save_rate($admin, $t['tutor_id'], program('IELTS'), '50000', add_days($from, -10));
    lock_period($admin, $p);
    save_rate($admin, $t['tutor_id'], program('IELTS'), '90000', add_days($from, -10));
    check((float) val('SELECT fee FROM attendances WHERE id = ?', [$id]) === 50000.0, 'fee beku setelah tarif diubah');
    act_as($t);
    check(has_msg(invalid(fn () => sign_meeting($t, $cid, sign_in([$s1, $s2], ['date' => add_days($d, 7)]))), 'sudah dikunci'), 'tutor tidak bisa absen di periode terkunci');
    check(has_msg(invalid(fn () => cancel_attendance($t, $id)), 'sudah dikunci'), 'tutor tidak bisa membatalkan');
    act_as($admin);
    $late = sign_meeting($admin, $cid, sign_in([$s1, $s2], ['date' => add_days($d, 7), 'tutor_id' => $t['tutor_id']]));
    check(val('SELECT period FROM attendances WHERE id = ?', [$late]) !== $p, 'susulan admin masuk periode terbuka berikutnya');
    unlock_period($admin, $p);
    check(with_fees(rows('SELECT * FROM attendances WHERE id = ?', [$id]))[0]['fee'] === 90000.0, 'buka kunci = dihitung ulang dari tarif sekarang');
});

test('tutor tamu: tanpa availability, tidak direkomendasikan, fee manual mengalahkan tarif', function () {
    [$admin, $t, $cid, $s1, $s2] = absen_world();
    $g = make_tutor('Guest', 'P');
    q("UPDATE tutors SET pay_type = 'guest' WHERE id = ?", [$g['tutor_id']]);
    $in = class_input(['name' => 'Workshop', 'class_type' => 'semi-private', 'tutor_id' => $g['tutor_id'], 'students' => [make_student('Cici'), make_student('Dodi')],
        'rows' => [['day' => 'Kamis', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]]]);
    check(create_class($admin, $in) > 0, 'tamu dijadwalkan tanpa availability');
    $rec = recommend_tutors($in + ['from' => today()]);
    check(!in_array($g['tutor_id'], array_column([...$rec['fit'], ...$rec['unfit']], 'id'), true), 'tamu tidak masuk rekomendasi');

    $id = sign_meeting(act_as($g), $cid, sign_in([$s1, $s2]));
    $fee = fn () => with_fees(rows('SELECT * FROM attendances WHERE id = ?', [$id]))[0];
    check($fee()['pay_status'] === 'no_rate', 'tamu tanpa fee manual = Tarif belum diisi');
    check(has_msg(invalid(fn () => set_fee_override($admin, $id, 'abc')), 'angka'), 'fee manual harus angka');
    adjust_pay($admin, $id, '150.000', '');
    check($fee()['fee'] === 150000.0 && $fee()['pay_status'] === 'paid', 'fee manual dipakai');
    save_rate($admin, $g['tutor_id'], (int) val('SELECT program_id FROM attendances WHERE id = ?', [$id]), '50000', '2020-01-01');
    check($fee()['fee'] === 150000.0, 'fee manual mengalahkan tarif');
    check(rate_change_impact($g['tutor_id'], (int) val('SELECT program_id FROM attendances WHERE id = ?', [$id]), 70000, '2020-01-01')[0] === 0, 'dampak tarif tidak menghitung fee manual');
    adjust_pay($admin, $id, '', '');
    check($fee()['fee'] === 50000.0, 'kosongkan = kembali ke tarif');
    check(forbidden(fn () => set_fee_override(act_as($g), $id, '1')), 'tutor tidak bisa isi fee manual');
    act_as($admin);
    check(has_msg(invalid(fn () => set_fee_override($admin, $id, '0')), 'tidak boleh 0'), 'fee manual 0 ditolak');
    $warn = save_pay_type($admin, $g['tutor_id'], 'per_meeting', '', '');
    check($warn !== null && str_contains($warn, '1 kelas aktif'), 'tamu jadi freelance dengan kelas aktif diberi peringatan');
    check(save_pay_type($admin, $t['tutor_id'], 'salaried', '', '') === null, 'tutor biasa tidak diberi peringatan');
});

test('tutor menandai sendiri pertemuan tidak dibayar; tandaan admin tidak bisa dihapus tutor', function () {
    [$admin, $t, $cid, $s1, $s2] = absen_world();
    $id = sign_meeting($t, $cid, sign_in([$s1, $s2], ['unpaid' => '1']));
    $fee = fn () => with_fees(rows('SELECT * FROM attendances WHERE id = ?', [$id]))[0];
    check($fee()['pay_status'] === 'unpaid' && $fee()['fee'] === 0.0, 'dicentang saat tanda tangan = tidak dibayar');
    update_attendance($t, $id, sign_in([$s1, $s2]));
    check($fee()['unpaid_reason'] === null, 'tutor bisa membatalkan tandaannya sendiri');
    update_attendance($t, $id, sign_in([$s1, $s2], ['unpaid' => '1']));
    check($fee()['pay_status'] === 'unpaid', 'tutor bisa menandai lagi saat ubah');
    act_as($admin);
    set_unpaid($admin, $id, 'Kelas trial');
    act_as($t);
    check(has_msg(invalid(fn () => update_attendance($t, $id, sign_in([$s1, $s2]))), 'oleh admin'), 'tandaan admin tidak bisa dihapus tutor');
    update_attendance($t, $id, sign_in([$s1, $s2], ['unpaid' => '1', 'material' => 'Unit 2']));
    check($fee()['unpaid_reason'] === 'Kelas trial' && $fee()['material'] === 'Unit 2', 'tutor tetap bisa ubah materi, alasan admin tetap');
    $id2 = sign_meeting($t, $cid, sign_in([$s1, $s2], ['same_day' => '1']));
    check(with_fees(rows('SELECT * FROM attendances WHERE id = ?', [$id2]))[0]['pay_status'] !== 'unpaid', 'tanpa centang = dibayar seperti biasa');
});
