<?php

/** Dua kelas tim (Rei Rabu, Sandy Jumat) dengan siswa yang sama + kelas lain yang memakai data siswa "Bima" yang sama. */
function impor_world(): array
{
    $admin = make_admin();
    $rei = make_tutor('Reinaldy Aulia Kurniawan');
    $sandy = make_tutor('Sandrina WD', 'P');
    $dian = make_tutor('Dian Chesa', 'P');
    set_avail($rei['tutor_id'], ['Rabu|14:30-16:00']);
    set_avail($sandy['tutor_id'], ['Jumat|14:30-16:00']);
    set_avail($dian['tutor_id'], ['Senin|14:30-16:00']);
    $bima = make_student('Bima');
    $grup = make_student('EL (grup)');
    $start = add_days(today(), -150);
    $a = create_class($admin, class_input(['name' => 'Bima - Rei', 'class_type' => 'semi-private', 'start_date' => $start, 'tutor_id' => $rei['tutor_id'], 'students' => [$bima, $grup],
        'rows' => [['day' => 'Rabu', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]]]));
    $b = create_class($admin, class_input(['name' => 'Bima - Sandy', 'start_date' => $start, 'tutor_id' => $sandy['tutor_id'], 'students' => [$bima],
        'rows' => [['day' => 'Jumat', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]]]));
    $c = create_class($admin, class_input(['name' => 'Bima - Dian', 'start_date' => $start, 'tutor_id' => $dian['tutor_id'], 'students' => [$bima],
        'rows' => [['day' => 'Senin', 'time_block' => '14:30-16:00', 'classroom_id' => room('Oxford')]]]));
    q('DELETE FROM notifications');
    return [$admin, $rei, $sandy, $a, $b, $c, $bima];
}

function impor_plan(array $tabs): string
{
    return json_encode([
        'current_period' => period_of(today()),
        'tutor_alias' => ['Reinaldy Aulia Kurniawan' => 'Reinaldy Aulia Kurniawan', 'Sandrina Wahyuning Dias' => 'Sandrina WD', 'Heriyanto' => 'Heriyanto'],
        'new_tutors' => [['name' => 'Heriyanto', 'pay_type' => 'guest']],
        'skipped' => [], 'log_skipped' => [], 'tabs' => $tabs,
    ]);
}

function impor_tab(array $over): array
{
    return $over + ['file' => 'Absen Private.xlsx', 'program_code' => 'IELTS', 'class_type' => 'private', 'tutors' => [], 'students' => [], 'total' => 20,
        'finished' => false, 'meetings_before' => null, 'package' => 20, 'status' => 'keep', 'order' => 0, 'warnings' => [], 'meetings' => []];
}

function impor_meeting(int|null $no, string $date, string $tutor, bool $current = false, ?string $loggedAt = null, array $present = ['Bima Sakti Pratama']): array
{
    return ['no' => $no, 'date' => $date, 'tutor' => $tutor, 'material' => "Unit $no", 'present' => $present, 'gse' => [], 'logged_at' => $loggedAt, 'current' => $current];
}

test('impor spreadsheet: kelas tim digabung, siswa dilengkapi, riwayat dibekukan, periode berjalan dihitung', function () {
    [$admin, $rei, $sandy, $a, $b, $c, $bima] = impor_world();
    $old = add_days(today(), -100);
    $recent = add_days(today(), -5);
    $tab1 = impor_tab(['tab' => 'Rei&Sandy_Bima', 'target' => [$a, $b], 'students' => ['Bima Sakti Pratama'], 'package' => 20, 'meetings' => [
        impor_meeting(1, $old, 'Reinaldy Aulia Kurniawan'),
        impor_meeting(2, add_days($old, 2), 'Sandrina Wahyuning Dias'),
        impor_meeting(3, $recent, 'Reinaldy Aulia Kurniawan', true, today() . ' 10:00:00'),
        impor_meeting(null, add_days($recent, 1), 'Sandrina Wahyuning Dias', true, add_days($recent, 1) . ' 20:00:00', []),
    ]]);
    $tab2 = impor_tab(['tab' => 'Rei&Sandy_Bima sch 2', 'target' => [$a, $b], 'students' => ['Bima Sakti Pratama'], 'package' => 20, 'order' => 1, 'status' => 'keep', 'meetings' => [
        impor_meeting(21, $recent, 'Sandrina Wahyuning Dias', true, $recent . ' 21:00:00'),
    ]]);
    $tab3 = impor_tab(['tab' => 'Heri_Citra', 'target' => [], 'students' => ['Citra Kirana'], 'tutors' => ['Heriyanto'], 'status' => 'active', 'package' => 10]);
    check(import_upload($admin, impor_plan([$tab1, $tab2, $tab3])) === 3, 'rencana tersimpan');
    [$n, $failed] = import_run($admin);
    check($n === 3 && $failed === null, 'semua tab selesai: ' . $n . ' ' . $failed . ' ' . val('SELECT report FROM import_tabs WHERE tab = ?', [(string) $failed]));

    // Gabung: jadwal & siswa pindah ke kelas utama, kelas lain nonaktif, nama kelas jadi nama tab.
    check(val('SELECT name FROM class_sessions WHERE id = ?', [$a]) === 'Rei&Sandy_Bima', 'kelas utama diganti nama tab');
    check(val('SELECT status FROM class_sessions WHERE id = ?', [$b]) === 'inactive', 'kelas tim kedua dinonaktifkan');
    check((int) val('SELECT COUNT(*) FROM schedules WHERE class_session_id = ?', [$a]) === 2, 'jadwal Jumat ikut pindah');
    check((int) val('SELECT COUNT(*) FROM class_session_tutor WHERE class_session_id = ?', [$a]) === 2, 'dua tutor di kelas utama');

    // Siswa: "Bima" dipakai kelas Dian juga, jadi kelas ini dapat data sendiri; "EL (grup)" dikeluarkan.
    $names = array_column(rows('SELECT s.name FROM class_session_student cs JOIN students s ON s.id = cs.student_id WHERE cs.class_session_id = ?', [$a]), 'name');
    check($names === ['Bima Sakti Pratama'], 'siswa kelas utama: ' . implode(', ', $names));
    check(val('SELECT name FROM students WHERE id = ?', [$bima]) === 'Bima', 'siswa yang dipakai kelas lain tidak diganti nama');
    check((bool) val('SELECT 1 FROM class_session_student WHERE class_session_id = ? AND student_id = ?', [$c, $bima]), 'kelas Dian tetap memakai siswa lamanya');

    // Absensi: riwayat beku "dibayar di spreadsheet" di periode terkunci; periode berjalan terbuka.
    $att = rows('SELECT meeting_no, period, pay_status, fee, is_late, replaced_tutor_id FROM attendances WHERE class_session_id = ? ORDER BY meeting_no', [$a]);
    check(array_column($att, 'meeting_no') === [1, 2, 3, 4, 21], 'nomor pertemuan (log tanpa nomor = nomor kosong berikutnya): ' . implode(',', array_column($att, 'meeting_no')));
    check($att[0]['pay_status'] === 'external' && (float) $att[0]['fee'] === 0.0 && period_locked($att[0]['period']), 'riwayat lama beku & periodenya dikunci');
    check($att[2]['period'] === period_of(today()) && $att[2]['pay_status'] === null && !period_locked($att[2]['period']), 'pertemuan di Log masuk periode berjalan');
    check((int) $att[2]['is_late'] === 1 && (int) $att[3]['is_late'] === 0, 'telat dihitung dari waktu tercatat di Log');
    check($att[1]['replaced_tutor_id'] === null, 'tutor tim bukan pengganti');
    check(with_fees([row('SELECT a.*, NULL AS tutor_pay_type FROM attendances a WHERE class_session_id = ? AND meeting_no = 1', [$a])])[0]['pay_status'] === 'external', 'status beku tidak dihitung ulang');
    check((int) val('SELECT COUNT(*) FROM attendance_students WHERE attendance_id = (SELECT id FROM attendances WHERE class_session_id = ? AND meeting_no = 4)', [$a]) === 0, 'baris Log tanpa tab: tanpa daftar hadir');
    check((int) val('SELECT SUM(meetings) FROM class_packages WHERE class_session_id = ?', [$a]) === 40, 'dua paket 20 + 20');

    // Tutor tamu baru + kelas baru aktif.
    $heri = row("SELECT t.pay_type, u.must_change_password FROM tutors t JOIN users u ON u.id = t.user_id WHERE u.name = 'Heriyanto'");
    check($heri && $heri['pay_type'] === 'guest', 'Heriyanto dibuat sebagai tutor tamu');
    check(val("SELECT status FROM class_sessions WHERE name = 'Heri_Citra'") === 'active', 'kelas baru aktif');

    // Unggah ulang tidak mengulang tab yang sudah selesai.
    import_upload($admin, impor_plan([$tab1, $tab2, $tab3]));
    [$n2] = import_run($admin);
    check($n2 === 0 && (int) val('SELECT COUNT(*) FROM attendances') === 5, 'impor ulang tidak menggandakan');
    check(forbidden(fn () => import_run($rei)), 'tutor tidak boleh menjalankan impor');
});

test('impor spreadsheet: nama panggilan dipasangkan, kelas yang paketnya penuh diselesaikan, tab gagal menghentikan antrean', function () {
    [$admin, $rei, , $a] = impor_world();
    q("UPDATE students SET name = 'Ayu' WHERE id IN (SELECT student_id FROM class_session_student WHERE class_session_id = ?) AND name = 'Bima'", [$a]);
    q('DELETE FROM class_session_student WHERE class_session_id <> ?', [$a]); // "Ayu" hanya di kelas ini
    $date = add_days(today(), -40);
    $tab = impor_tab(['tab' => 'Rei_Ayu', 'target' => [$a], 'students' => ['Rahayu Kusuma Wardani'], 'total' => 1, 'package' => 1, 'finished' => true, 'status' => 'inactive',
        'meetings' => [impor_meeting(1, $date, 'Reinaldy Aulia Kurniawan', false, null, ['Rahayu Kusuma Wardani'])]]);
    $bad = impor_tab(['tab' => 'Tutor asing', 'target' => [], 'students' => ['X'], 'status' => 'inactive', 'meetings' => [impor_meeting(1, $date, 'Siapa Ini')]]);
    $after = impor_tab(['tab' => 'Sesudahnya', 'target' => [], 'students' => ['Y'], 'status' => 'inactive']);
    import_upload($admin, impor_plan([$tab, $bad, $after]));
    [$n, $failed] = import_run($admin);
    check($n === 1 && $failed === 'Tutor asing', 'berhenti di tab gagal');
    check(str_contains((string) val("SELECT report FROM import_tabs WHERE tab = 'Tutor asing'"), 'Siapa Ini'), 'alasan gagal dicatat');
    check(val("SELECT status FROM import_tabs WHERE tab = 'Sesudahnya'") === 'pending', 'tab sesudahnya menunggu');
    check(!val("SELECT 1 FROM class_sessions WHERE name = 'Tutor asing'"), 'tab gagal tidak meninggalkan data');
    check(val('SELECT s.name FROM class_session_student cs JOIN students s ON s.id = cs.student_id WHERE cs.class_session_id = ?', [$a]) === 'Rahayu Kusuma Wardani', 'nama panggilan "Ayu" dipasangkan dan dilengkapi');
    $cls = row('SELECT status, end_date FROM class_sessions WHERE id = ?', [$a]);
    check($cls['status'] === 'inactive' && $cls['end_date'] === max($date, add_days(today(), -150)), 'kelas dengan paket penuh diselesaikan');
});

test('impor tarif ERP: program baru, tarif berlaku periode berjalan, gaji tetap; ganti program paket memindahkan pertemuan periode terbuka', function () {
    [$admin, $rei, $sandy, $a] = impor_world();
    $plan = json_encode(['programs' => [['code' => 'ESPF1', 'name' => 'ESP Flash 1 person', 'existing' => false], ['code' => 'IELTS', 'name' => 'IELTS', 'existing' => true]],
        'rates' => [['tutor' => 'Reinaldy Aulia Kurniawan', 'program' => 'ESPF1', 'rate' => 60000], ['tutor' => 'Orang Lain', 'program' => 'ESPF1', 'rate' => 50000]],
        'salaried' => [['tutor' => 'Sandrina WD', 'since' => '2026-09-01', 'until' => null]]]);
    $report = import_erp($admin, $plan);
    check(str_contains($report[0], '1 program baru, 1 tarif'), 'ringkasan: ' . $report[0]);
    check(has_msg($report, 'Orang Lain'), 'tutor ERP yang tidak ada dilaporkan');
    check(val("SELECT pay_type FROM tutors WHERE id = ?", [$sandy['tutor_id']]) === 'salaried', 'gaji tetap dari ERP');
    $esp = program('ESPF1');
    check(rate_at(load_rates([$rei['tutor_id']]), $rei['tutor_id'], $esp, today()) === 60000.0, 'tarif berlaku hari ini');
    check(import_erp($admin, $plan)[0] === '0 program baru, 1 tarif tutor berlaku sejak ' . fmt_date(IMPORT_RATE_FROM) . '.', 'impor ulang tidak menggandakan program');

    // Paket hasil impor (program lama) diganti ke paket ERP: pertemuan periode terbuka ikut, periode terkunci tidak.
    add_package($admin, $a, program('IELTS'), 20, '');
    $ids = array_map('intval', array_column(rows('SELECT student_id FROM class_session_student WHERE class_session_id = ?', [$a]), 'student_id'));
    $old = sign_meeting($admin, $a, sign_in($ids, ['date' => add_days(today(), -1), 'tutor_id' => $rei['tutor_id']]));
    $lockedId = insert('attendances', ['class_session_id' => $a, 'meeting_no' => 9, 'date' => '2025-01-10', 'period' => '2025-01', 'tutor_id' => $rei['tutor_id'], 'program_id' => program('IELTS'),
        'fee' => 0, 'pay_status' => 'external', 'signed_by' => $rei['id']]);
    insert('payroll_periods', ['period' => '2025-01', 'locked_at' => '2025-01-26 00:00:00', 'locked_by' => $admin['id']]);
    set_package_program($admin, (int) val('SELECT id FROM class_packages WHERE class_session_id = ?', [$a]), $esp);
    check((int) val('SELECT program_id FROM attendances WHERE id = ?', [$old]) === $esp, 'pertemuan periode terbuka pindah program');
    check((int) val('SELECT program_id FROM attendances WHERE id = ?', [$lockedId]) === program('IELTS'), 'pertemuan periode terkunci tetap');
    check((int) val('SELECT program_id FROM class_sessions WHERE id = ?', [$a]) === $esp, 'program kelas ikut paket terakhir');
    check(with_fees([row('SELECT a.*, t.pay_type, t.salaried_since, t.salaried_until FROM attendances a JOIN tutors t ON t.id = a.tutor_id WHERE a.id = ?', [$old])])[0]['fee'] === 60000.0, 'fee memakai tarif ERP');
    check(forbidden(fn () => set_package_program($rei, 1, $esp)) && forbidden(fn () => import_erp($rei, $plan)), 'hanya admin');
});

test('tebak paket ERP dari jenis kelas, jumlah pertemuan, dan jumlah siswa', function () {
    check(import_guess_package('ESP', 20, 1) === 'ESPPR1', 'ESP 20x 1 siswa = Premium 1 person');
    check(import_guess_package('ESP', 6, 3) === 'ESPF3', 'ESP 6x 3 siswa = Flash 3');
    check(import_guess_package('ESP', 24, 1) === 'ESPPR24' && import_guess_package('ESP', 8, 1) === 'ESPF8', 'paket 24x & 8x');
    check(import_guess_package('IELTS', 10, 2) === 'IELP2', 'IELTS Plus 2');
    check(import_guess_package('SCH', 6, 1) === 'SCHF', 'Scholarship Flash');
    check(import_guess_package('ESP', 5, 1) === null && import_guess_package('IELTS', 10, 3) === null && import_guess_package('ESP', 10, 0) === null, 'tidak cocok = tidak ditebak');
});
