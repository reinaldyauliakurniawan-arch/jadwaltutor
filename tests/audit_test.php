<?php

test('rantai hash audit: utuh, lalu satu baris diubah langsung di DB terdeteksi', function () {
    make_admin();
    audit('create', 'program', '1', 'Admin Rina membuat program', null, ['code' => 'IELTS', 'name' => 'Ünïcode / "kutip"'], null);
    audit('update', 'program', '1', 'Admin Rina mengubah program', ['b' => 1, 'a' => [1, 2]], ['b' => 2, 'a' => []], 5);
    audit('login', 'user', null, 'Admin Rina masuk', null, null, null);
    [$n, $bad] = audit_verify();
    check($n === 3 && $bad === null, "utuh ($n entri)");
    $id = (int) val("SELECT id FROM audit_logs WHERE action = 'update'");
    q("UPDATE audit_logs SET summary = 'diubah' WHERE id = ?", [$id]);
    [, $bad] = audit_verify();
    check($bad === $id, 'baris yang diubah terdeteksi');
});

test('audit ikut transaksi: perubahan dibatalkan bila gagal', function () {
    make_admin();
    try {
        tx(function () {
            insert('programs', ['code' => 'X', 'name' => 'X']);
            audit('create', 'program', 'x', 'x', null, null, null);
            throw new RuntimeException('gagal');
        });
    } catch (RuntimeException) {
    }
    check(val("SELECT COUNT(*) FROM programs WHERE code = 'X'") == 0 && val('SELECT COUNT(*) FROM audit_logs') == 0, 'tidak ada yang tersimpan');
});

test('baris pertama memakai prev_hash nol', function () {
    make_admin();
    audit('login', 'user', '1', 'x', null, null, null);
    check(val('SELECT prev_hash FROM audit_logs') === str_repeat('0', 64), 'genesis');
});
