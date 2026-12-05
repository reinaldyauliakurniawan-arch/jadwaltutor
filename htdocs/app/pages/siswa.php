<?php
defined('APP') || exit;
$user = current_user();

function student_input_errors(array $in): array
{
    $errors = [];
    if ($in['name'] === '' || mb_strlen($in['name']) > 100) {
        $errors[] = 'Nama siswa wajib diisi (maks 100 karakter).';
    }
    if ($in['gender'] === false) {
        $errors[] = 'Gender tidak valid.';
    }
    if ($in['education_level'] === false) {
        $errors[] = 'Jenjang tidak valid.';
    }
    if (mb_strlen($in['notes']) > 2000) {
        $errors[] = 'Catatan maksimal 2000 karakter.';
    }
    return $errors;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = ['name' => input('name'), 'gender' => optional_enum(input('gender'), ['L', 'P']), 'education_level' => optional_enum(input('education_level'), LEVELS), 'notes' => input('notes')];
    $id = input_int('id');
    try {
        switch (input('action')) {
            case 'create':
                if ($e = student_input_errors($in)) {
                    throw new Invalid($e);
                }
                $id = tx(function () use ($user, $in) {
                    $id = insert('students', ['notes' => $in['notes'] ?: null] + $in);
                    audit('create', 'student', (string) $id, actor_label($user) . " menambah siswa {$in['name']}", null, $in, null);
                    return $id;
                });
                if (is_json_request()) {
                    json_out(['student' => ['id' => $id, 'name' => $in['name'], 'info' => gender_label($in['gender'], true) . ', ' . ($in['education_level'] ?? 'jenjang belum diisi')]]);
                }
                flash('success', 'Siswa ' . $in['name'] . ' ditambahkan.');
                break;
            case 'update':
                if ($e = student_input_errors($in)) {
                    throw new Invalid($e);
                }
                tx(function () use ($user, $in, $id) {
                    $old = row('SELECT * FROM students WHERE id = ? FOR UPDATE', [$id]) ?? throw new Invalid(['Siswa tidak ditemukan.']);
                    if ($old['gender'] !== $in['gender'] || $old['education_level'] !== $in['education_level']) {
                        if ($e = student_change_conflicts($id, $in['gender'], $in['education_level'])) {
                            throw new Invalid($e);
                        }
                    }
                    $in['notes'] = $in['notes'] ?: null;
                    [$b, $a] = diff_cols($old, $in);
                    if ($a) {
                        q('UPDATE students SET name = ?, gender = ?, education_level = ?, notes = ? WHERE id = ?', [...array_values($in), $id]);
                        audit('update', 'student', (string) $id, actor_label($user) . " mengubah data siswa {$old['name']}", $b, $a, null);
                    }
                });
                flash('success', 'Data siswa disimpan.');
                break;
            case 'active':
                $active = input('active') === '1';
                tx(function () use ($user, $id, $active) {
                    $old = row('SELECT * FROM students WHERE id = ? FOR UPDATE', [$id]) ?? throw new Invalid(['Siswa tidak ditemukan.']);
                    if (!$active && ($c = val("SELECT c.name FROM class_session_student x JOIN class_sessions c ON c.id = x.class_session_id WHERE x.student_id = ? AND c.status = 'active' LIMIT 1", [$id]))) {
                        throw new Invalid(["{$old['name']} masih terdaftar di kelas aktif \"$c\"."]);
                    }
                    q('UPDATE students SET is_active = ? WHERE id = ?', [(int) $active, $id]);
                    audit($active ? 'update' : 'deactivate', 'student', (string) $id, actor_label($user) . ($active ? ' mengaktifkan' : ' menonaktifkan') . " siswa {$old['name']}", ['is_active' => (int) $old['is_active']], ['is_active' => (int) $active], null);
                });
                flash('success', 'Status siswa disimpan.');
                break;
            default:
                abort(400, 'Aksi tidak dikenal.');
        }
    } catch (Invalid $e) {
        if (is_json_request()) {
            json_out(['errors' => error_msgs($e->errors)], 422);
        }
        flash_errors(error_msgs($e->errors), $in + ['id' => $id]);
    }
    redirect('/siswa', ['q' => input('q'), 'status' => input('status')]);
}

$q = input('q');
$status = input('status', 'active');
$students = rows("SELECT s.*, (SELECT GROUP_CONCAT(c.name SEPARATOR ', ') FROM class_session_student x JOIN class_sessions c ON c.id = x.class_session_id WHERE x.student_id = s.id AND c.status = 'active') AS classes
    FROM students s WHERE s.name LIKE ?" . ($status === 'all' ? '' : ' AND s.is_active = ' . ($status === 'inactive' ? 0 : 1)) . ' ORDER BY s.name LIMIT 500', ['%' . addcslashes($q, '%_\\') . '%']);
[$errors, $old] = take_errors();
render('siswa', compact('students', 'q', 'status', 'errors', 'old') + ['title' => 'Siswa']);
