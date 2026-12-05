<?php

/** Kelas langsung di DB (tanggal lampau tidak bisa lewat create_class untuk test ini). */
function raw_class(string $name, int $tutorId, string $day, string $tb, int $roomId, int $adminId): int
{
    $id = insert('class_sessions', ['name' => $name, 'program_id' => program('IELTS'), 'class_type' => 'private', 'start_date' => '2026-09-01', 'created_by' => $adminId]);
    return insert('schedules', ['class_session_id' => $id, 'classroom_id' => $roomId, 'day' => $day, 'time_block' => $tb, 'tutor_id' => $tutorId, 'valid_from' => '2026-09-01']);
}

test('rumus 9.3 dengan data kecil yang dihitung manual', function () {
    $admin = make_admin();
    $a = make_tutor('A');
    $b = make_tutor('B');
    $c = make_tutor('C');
    $d = make_tutor('D');
    // A: tersedia Rabu 14:30 & Jumat 09:00; mengajar Rabu 14:30 (Oxford) dan Kamis 10:30 (Sydney, tidak ditandai tersedia).
    set_avail($a['tutor_id'], ['Rabu|14:30-16:00', 'Jumat|09:00-10:30']);
    raw_class('A1', $a['tutor_id'], 'Rabu', '14:30-16:00', room('Oxford'), $admin['id']);
    raw_class('A2', $a['tutor_id'], 'Kamis', '10:30-12:00', room('Sydney'), $admin['id']);
    // B: tidak ada apa-apa -> penyebut 0.
    // C: tersedia Senin 09:00, kelas Senin 09:00 Melbourne tapi Libur 5 Okt.
    set_avail($c['tutor_id'], ['Senin|09:00-10:30']);
    $sc = raw_class('C1', $c['tutor_id'], 'Senin', '09:00-10:30', room('Melbourne'), $admin['id']);
    insert('room_bookings', ['classroom_id' => room('Melbourne'), 'schedule_id' => $sc, 'date' => '2026-10-05', 'time_block' => '09:00-10:30', 'type' => 'regular_skip', 'skip_kind' => 'libur', 'tutor_id' => $c['tutor_id'], 'created_by' => $admin['id']]);
    // D: tersedia Selasa 09:00 sampai 6 Okt 09:30 (setelah jam mulai) -> 6 Okt masih dihitung tersedia.
    insert('tutor_availability', ['tutor_id' => $d['tutor_id'], 'day' => 'Selasa', 'time_block' => '09:00-10:30', 'status' => 'available', 'valid_from' => '2026-01-01 00:00:00', 'valid_to' => '2026-10-06 09:30:00', 'created_by' => $admin['id']]);
    // Booking tanpa kelas di slot tambahan, Stanford, Sabtu.
    insert('time_blocks', ['time_block' => '20:00-21:30', 'is_standard' => 0, 'sort_order' => 7]);
    insert('room_bookings', ['classroom_id' => room('Stanford'), 'date' => '2026-10-10', 'time_block' => '20:00-21:30', 'type' => 'temporary', 'created_by' => $admin['id']]);

    $m = compute_metrics(load_metric_data('2026-10-05', '2026-10-11'), '2026-10-05', '2026-10-11');
    $ta = $m['tutors'][$a['tutor_id']];
    check($ta['held'] === 2 && $ta['available'] === 2 && $ta['denom'] === 3, 'A: T=2, A=2, A∪T=3');
    check(abs($ta['occ'] - 200 / 3) < 0.001, 'A: 66,7%');
    check($m['tutors'][$b['tutor_id']]['occ'] === null, 'B: penyebut 0 -> null');
    check($m['tutors'][$c['tutor_id']]['occ'] === 0.0, 'C: skip tidak dihitung -> 0%');
    check($m['tutors'][$d['tutor_id']]['available'] === 1, 'D: versi berakhir setelah jam mulai tetap tersedia');
    check(abs($m['tutor_occ'] - 2 / 5 * 100) < 0.001, 'keseluruhan tutor 2/5');
    check($m['held'] === 2, 'pertemuan terlaksana 2');
    check($m['rooms'][room('Oxford')]['used'] === 1 && $m['rooms'][room('Oxford')]['capacity'] === 42, 'Oxford 1/42');
    check($m['rooms'][room('Melbourne')]['used'] === 0, 'Melbourne di-skip');
    check($m['rooms'][room('Stanford')]['capacity'] === 43, 'slot tambahan menambah penyebut');
    check(!isset($m['rooms'][room('Other class')]), 'offsite tidak dihitung');
    check(abs($m['room_occ'] - 3 / 211 * 100) < 0.001, 'keseluruhan ruangan 3/211');
    check(count($m['trend']) === 1 && $m['trend'][0]['start'] === '2026-10-05', 'satu bucket mingguan');
});

test('pengganti dihitung ke tutor booking dan ruangan pengganti', function () {
    $admin = make_admin();
    $a = make_tutor('A');
    $sid = raw_class('A1', $a['tutor_id'], 'Rabu', '14:30-16:00', room('Oxford'), $admin['id']);
    $skip = insert('room_bookings', ['classroom_id' => room('Oxford'), 'schedule_id' => $sid, 'date' => '2026-10-07', 'time_block' => '14:30-16:00', 'type' => 'regular_skip', 'skip_kind' => 'postpone', 'tutor_id' => $a['tutor_id'], 'created_by' => $admin['id']]);
    insert('room_bookings', ['classroom_id' => room('Sydney'), 'class_session_id' => 1, 'replaces_skip_id' => $skip, 'date' => '2026-10-09', 'time_block' => '09:00-10:30', 'type' => 'temporary', 'tutor_id' => $a['tutor_id'], 'created_by' => $admin['id']]);
    $m = compute_metrics(load_metric_data('2026-10-05', '2026-10-11'), '2026-10-05', '2026-10-11');
    check($m['tutors'][$a['tutor_id']]['held'] === 1 && $m['tutors'][$a['tutor_id']]['occ'] === 100.0, 'pengganti di slot tidak tersedia: 1/1');
    check($m['rooms'][room('Sydney')]['used'] === 1 && $m['rooms'][room('Oxford')]['used'] === 0, 'ruangan pengganti terpakai, asli tidak');
});
