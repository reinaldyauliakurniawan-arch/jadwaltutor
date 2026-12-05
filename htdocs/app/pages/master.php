<?php
defined('APP') || exit;
$user = current_user();
$tab = in_array(input('tab'), ['ruangan', 'program', 'slot', 'jenis', 'sistem', 'impor'], true) ? input('tab') : 'ruangan';

function pending_migrations(): array
{
    $done = array_column(rows('SELECT filename FROM migrations'), 'filename');
    $files = glob(APP_DIR . '/sql/migrations/*.sql') ?: [];
    sort($files);
    return array_values(array_filter($files, fn ($f) => !in_array(basename($f), $done, true)));
}

/** Dump SQL semua tabel, dikirim langsung sebagai unduhan (tidak disimpan di server). */
function stream_backup(): never
{
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="tutorhub-backup-' . date('Ymd-His') . '.sql"');
    echo "-- Just Speak Tutor Hub backup " . date('Y-m-d H:i:s') . " WIB\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET time_zone = '+07:00';\n\n";
    $db = db();
    foreach (array_column(rows('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name'), 't') as $t) {
        echo "DROP TABLE IF EXISTS `$t`;\n" . row("SHOW CREATE TABLE `$t`")['Create Table'] . ";\n";
        $cols = array_column(rows("SELECT column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND extra NOT LIKE '%STORED GENERATED%' AND extra NOT LIKE '%VIRTUAL GENERATED%' ORDER BY ordinal_position", [$t]), 'c');
        $list = '`' . implode('`,`', $cols) . '`';
        $st = $db->query("SELECT $list FROM `$t`");
        while ($r = $st->fetch(PDO::FETCH_NUM)) {
            echo "INSERT INTO `$t` ($list) VALUES (" . implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $db->quote((string) $v), $r)) . ");\n";
        }
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS = 1;\n";
    exit;
}

if ($tab === 'sistem' && input('download') === 'backup') {
    tx(fn () => audit('backup', 'database', null, actor_label($user) . ' mengunduh backup SQL', null, null, null));
    stream_backup();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $id = input_int('id');
        switch (input('action')) {
            case 'room':
                $in = ['name' => input('name'), 'capacity' => input_int('capacity'), 'kind' => input('kind'), 'is_active' => input('is_active') === '1' ? 1 : 0];
                if ($in['name'] === '' || mb_strlen($in['name']) > 50 || !$in['capacity'] || $in['capacity'] > 500 || !isset(ROOM_KINDS[$in['kind']])) {
                    throw new Invalid(['Isi nama (maks 50), kapasitas 1–500, dan jenis ruangan.']);
                }
                tx(function () use ($user, $in, $id) {
                    if ($id) {
                        $old = row('SELECT * FROM classrooms WHERE id = ? FOR UPDATE', [$id]) ?? throw new Invalid(['Ruangan tidak ditemukan.']);
                        if (!$in['is_active'] && $old['is_active'] && ($c = val('SELECT c.name FROM schedules s JOIN class_sessions c ON c.id = s.class_session_id WHERE s.classroom_id = ? AND (s.valid_to IS NULL OR s.valid_to >= CURDATE()) LIMIT 1', [$id]))) {
                            throw new Invalid(["Ruangan masih dipakai jadwal kelas \"$c\". Pindahkan dulu."]);
                        }
                        [$b, $a] = diff_cols($old, $in);
                        if ($a) {
                            q('UPDATE classrooms SET name = ?, capacity = ?, kind = ?, is_active = ? WHERE id = ?', [...array_values($in), $id]);
                            audit($in['is_active'] ? 'update' : 'deactivate', 'classroom', (string) $id, actor_label($user) . " mengubah ruangan {$old['name']}", $b, $a, null);
                        }
                    } else {
                        $id = insert('classrooms', $in);
                        audit('create', 'classroom', (string) $id, actor_label($user) . " menambah ruangan {$in['name']}", null, $in, null);
                    }
                });
                break;
            case 'program':
                $in = ['code' => strtoupper(input('code')), 'name' => input('name'), 'is_active' => input('is_active') === '1' ? 1 : 0];
                if (!preg_match('/^[A-Z0-9]{1,10}$/', $in['code']) || $in['name'] === '' || mb_strlen($in['name']) > 100) {
                    throw new Invalid(['Kode program 1–10 huruf kapital/angka, nama wajib (maks 100).']);
                }
                tx(function () use ($user, $in, $id) {
                    if ($id) {
                        $old = row('SELECT * FROM programs WHERE id = ? FOR UPDATE', [$id]) ?? throw new Invalid(['Program tidak ditemukan.']);
                        [$b, $a] = diff_cols($old, $in);
                        if ($a) {
                            q('UPDATE programs SET code = ?, name = ?, is_active = ? WHERE id = ?', [...array_values($in), $id]);
                            audit($in['is_active'] ? 'update' : 'deactivate', 'program', (string) $id, actor_label($user) . " mengubah program {$old['code']}", $b, $a, null);
                        }
                    } else {
                        $id = insert('programs', $in);
                        audit('create', 'program', (string) $id, actor_label($user) . " menambah program {$in['code']}", null, $in, null);
                    }
                });
                break;
            case 'slot':
                $tb = norm_slot(input('start') . '-' . input('end'));
                $active = input('is_active') === '1' ? 1 : 0;
                tx(function () use ($user, $tb, $active, $id) {
                    $old = $id ? (row('SELECT * FROM time_blocks WHERE id = ? AND is_standard = 0 FOR UPDATE', [$id]) ?? throw new Invalid(['Slot tambahan tidak ditemukan.'])) : null;
                    if (!$old || $old['time_block'] !== $tb) {
                        if ($old && time_block_used($old['time_block'])) {
                            throw new Invalid(['Jam slot yang sudah dipakai tidak bisa diubah; nonaktifkan saja dan buat slot baru.']);
                        }
                        $others = array_column(rows('SELECT time_block FROM time_blocks WHERE id <> ?', [(int) $id]), 'time_block');
                        if ($e = time_block_errors($tb, $others)) {
                            throw new Invalid($e);
                        }
                    }
                    if ($old) {
                        q('UPDATE time_blocks SET time_block = ?, is_active = ? WHERE id = ?', [$tb, $active, $id]);
                        [$b, $a] = diff_cols($old, ['time_block' => $tb, 'is_active' => $active]);
                        audit($active ? 'update' : 'deactivate', 'time_block', (string) $id, actor_label($user) . " mengubah slot tambahan {$old['time_block']}", $b, $a, null);
                    } else {
                        $id = insert('time_blocks', ['time_block' => $tb, 'is_standard' => 0, 'sort_order' => 0, 'is_active' => $active]);
                        audit('create', 'time_block', (string) $id, actor_label($user) . " menambah slot tambahan $tb", null, ['time_block' => $tb], null);
                    }
                    // sort_order mengikuti jam mulai.
                    foreach (rows('SELECT id FROM time_blocks ORDER BY time_block') as $i => $r) {
                        q('UPDATE time_blocks SET sort_order = ? WHERE id = ?', [$i + 1, $r['id']]);
                    }
                });
                break;
            case 'types':
                tx(function () use ($user) {
                    foreach (rows('SELECT * FROM class_types FOR UPDATE') as $old) {
                        $in = ['code' => input('code_' . $old['value']), 'label' => input('label_' . $old['value'])];
                        if ($in['code'] === '' || mb_strlen($in['code']) > 5 || $in['label'] === '' || mb_strlen($in['label']) > 30) {
                            throw new Invalid(['Kode jenis maks 5 karakter dan label maks 30 karakter, keduanya wajib.']);
                        }
                        [$b, $a] = diff_cols($old, $in);
                        if ($a) {
                            q('UPDATE class_types SET code = ?, label = ? WHERE value = ?', [$in['code'], $in['label'], $old['value']]);
                            audit('update', 'class_type', $old['value'], actor_label($user) . " mengubah kode jenis kelas {$old['value']}", $b, $a, null);
                        }
                    }
                });
                break;
            case 'import_upload':
                $f = $_FILES['plan'] ?? null;
                if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 8 * 1024 * 1024) {
                    throw new Invalid(['Pilih file rencana_impor.json (maks 8 MB).']);
                }
                flash('success', import_upload($user, file_get_contents($f['tmp_name'])) . ' tab siap diimpor. Unduh backup dulu, lalu klik Jalankan impor.');
                redirect('/master', ['tab' => 'impor']);
            case 'import_erp':
                $f = $_FILES['plan'] ?? null;
                if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 4 * 1024 * 1024) {
                    throw new Invalid(['Pilih file rencana_erp.json (maks 4 MB).']);
                }
                flash('success', implode(' ', import_erp($user, file_get_contents($f['tmp_name']))));
                redirect('/master', ['tab' => 'impor']);
            case 'import_run':
                [$n, $failed] = import_run($user);
                $left = (int) val("SELECT COUNT(*) FROM import_tabs WHERE tab <> '#meta' AND status <> 'done'");
                flash($failed ? 'error' : ($left ? 'warn' : 'success'), "$n tab diimpor." . ($failed ? " Berhenti di tab \"$failed\": lihat laporannya." : ($left ? " Masih $left tab: klik Lanjutkan impor." : ' Semua tab selesai.')));
                redirect('/master', ['tab' => 'impor']);
            case 'migrate':
                $ran = [];
                foreach (pending_migrations() as $file) {
                    foreach (preg_split('/;\s*$/m', file_get_contents($file)) as $stmt) {
                        if (trim($stmt) !== '') {
                            db()->exec($stmt);
                        }
                    }
                    tx(function () use ($user, $file) {
                        insert('migrations', ['filename' => basename($file)]);
                        audit('migrate', 'migration', basename($file), actor_label($user) . ' menjalankan migrasi ' . basename($file), null, null, null);
                    });
                    $ran[] = basename($file);
                }
                flash('success', $ran ? 'Migrasi dijalankan: ' . implode(', ', $ran) : 'Tidak ada migrasi baru.');
                redirect('/master', ['tab' => 'sistem']);
            default:
                abort(400, 'Aksi tidak dikenal.');
        }
        flash('success', 'Disimpan.');
    } catch (Invalid $e) {
        flash_errors(error_msgs($e->errors));
    } catch (PDOException $e) {
        if (!is_duplicate_key($e)) {
            throw $e;
        }
        flash_errors(['Nama/kode sudah dipakai.']);
    }
    redirect('/master', ['tab' => $tab]);
}

[$errors] = take_errors();
render('master', [
    'title' => 'Master data',
    'tab' => $tab,
    'errors' => $errors,
    'rooms' => rows('SELECT * FROM classrooms ORDER BY kind, name'),
    'programs' => rows('SELECT * FROM programs ORDER BY code'),
    'slots' => rows('SELECT * FROM time_blocks ORDER BY sort_order'),
    'types' => class_types(),
    'pending' => array_map('basename', pending_migrations()),
    'applied' => rows('SELECT * FROM migrations ORDER BY filename'),
    'import' => $tab === 'impor' && val("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'import_tabs'")
        ? ['meta' => import_meta(), 'tabs' => rows("SELECT i.tab, i.status, i.report, i.done_at, c.id AS class_id, c.name AS class_name, c.status AS class_status FROM import_tabs i
            LEFT JOIN class_sessions c ON c.id = i.class_session_id WHERE i.tab <> '#meta' ORDER BY i.ord")] : null,
]);
