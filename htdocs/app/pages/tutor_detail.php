<?php
defined('APP') || exit;
$user = current_user();
$id = (int) $params[0];
$tutor = row('SELECT t.*, u.name, u.username, u.is_active AS account_active, u.id AS uid FROM tutors t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$id]) ?? abort(404);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        switch (input('action')) {
            case 'reset':
                flash_secret($tutor['name'] . ' (' . $tutor['username'] . ')', reset_password($user, (int) $tutor['uid']));
                flash('success', 'Password direset.');
                break;
            case 'account':
                set_account_active($user, (int) $tutor['uid'], input('active') === '1');
                flash('success', input('active') === '1' ? 'Tutor diaktifkan kembali.' : 'Tutor dinonaktifkan: tidak bisa login dan tidak tampil di grid.');
                break;
            default:
                $in = ['name' => input('name'), 'username' => strtolower(input('username')), 'gender' => optional_enum(input('gender'), ['L', 'P']), 'persona' => input('persona'), 'status' => $tutor['status']]; // status diubah lewat tombol aktif/nonaktif
                $errors = [];
                if ($in['name'] === '' || mb_strlen($in['name']) > 100) {
                    $errors[] = err('name', 'Nama wajib diisi (maks 100 karakter).');
                }
                if ($m = username_error($in['username'], (int) $tutor['uid'])) {
                    $errors[] = err('username', $m);
                }
                if ($in['gender'] === false || !in_array($in['status'], ['active', 'inactive'], true) || mb_strlen($in['persona']) > 20) {
                    $errors[] = err('gender', 'Data tidak valid.');
                }
                if ($errors) {
                    throw new Invalid($errors);
                }
                tx(function () use ($user, $tutor, $in, $id) {
                    q('SELECT id FROM tutors WHERE id = ? FOR UPDATE', [$id]);
                    if ($in['gender'] !== $tutor['gender']) {
                        $profile = tutor_profiles([$id])[$id];
                        if ($e = pref_conflicts(['gender' => $in['gender']] + $profile)) {
                            throw new Invalid($e);
                        }
                    }
                    q('UPDATE users SET name = ?, username = ? WHERE id = ?', [$in['name'], $in['username'], $tutor['uid']]);
                    q('UPDATE tutors SET gender = ?, persona = ?, status = ? WHERE id = ?', [$in['gender'], $in['persona'] ?: null, $in['status'], $id]);
                    [$b, $a] = diff_cols($tutor, ['persona' => $in['persona'] ?: null] + $in);
                    if ($a) {
                        audit('update', 'tutor', (string) $id, actor_label($user) . " mengubah data tutor {$tutor['name']}", $b, $a, $id);
                    }
                });
                flash('success', 'Data tutor disimpan.');
        }
    } catch (Invalid $e) {
        flash_errors($e->errors);
    } catch (PDOException $e) {
        if (!is_duplicate_key($e)) {
            throw $e;
        }
        flash_errors([err('username', 'Username sudah dipakai.')]);
    }
    redirect('/tutor/' . $id);
}

[$errors] = take_errors();
$profile = tutor_profiles([$id])[$id];
render('tutor_detail', [
    'title' => $tutor['name'],
    'tutor' => $tutor,
    'profile' => $profile,
    'classes' => active_classes_of_tutor($id),
    'programs' => array_column(rows('SELECT id, code FROM programs'), 'code', 'id'),
    'availCount' => (int) val("SELECT COUNT(*) FROM tutor_availability WHERE tutor_id = ? AND valid_to IS NULL AND status = 'available'", [$id]),
    'occ' => tutor_occupancy_recent()[$id] ?? null,
    'errors' => $errors,
]);
