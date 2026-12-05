<?php
defined('APP') || exit;
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = input_int('id') ?? 0;
    try {
        switch (input('action')) {
            case 'create':
                $name = input('name');
                $username = strtolower(input('username'));
                if ($name === '' || mb_strlen($name) > 100) {
                    throw new Invalid(['Nama wajib diisi (maks 100 karakter).']);
                }
                if ($m = username_error($username)) {
                    throw new Invalid([$m]);
                }
                [, $password] = tx(fn () => create_account($user, $name, $username, 'admin'));
                flash_secret("$name ($username)", $password);
                flash('success', "Akun admin $name dibuat.");
                break;
            case 'reset':
                $name = val('SELECT name FROM users WHERE id = ?', [$id]) ?? throw new Invalid(['Akun tidak ditemukan.']);
                flash_secret($name, reset_password($user, $id));
                flash('success', 'Password direset.');
                break;
            case 'active':
                set_account_active($user, $id, input('active') === '1');
                flash('success', 'Status akun disimpan.');
                break;
            default:
                abort(400, 'Aksi tidak dikenal.');
        }
    } catch (Invalid $e) {
        flash_errors(error_msgs($e->errors));
    } catch (PDOException $e) {
        if (!is_duplicate_key($e)) {
            throw $e;
        }
        flash_errors(['Username sudah dipakai.']);
    }
    redirect('/pengguna');
}

[$errors] = take_errors();
render('pengguna', [
    'title' => 'Pengguna',
    'users' => rows('SELECT u.*, t.id AS tutor_id FROM users u LEFT JOIN tutors t ON t.user_id = u.id ORDER BY u.role, u.is_active DESC, u.name'),
    'errors' => $errors,
]);
