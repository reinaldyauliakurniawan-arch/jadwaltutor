<?php
defined('APP') || exit;

const SESSION_IDLE = 8 * 3600;
const LOGIN_MAX_FAILS = 5;
const LOGIN_WINDOW_MIN = 15;

function start_session(): void
{
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('jsth');
    session_start();
    if (isset($_SESSION['uid'], $_SESSION['seen']) && time() - $_SESSION['seen'] > SESSION_IDLE) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash'] = ['type' => 'info', 'msg' => 'Sesi berakhir karena tidak ada aktivitas. Silakan masuk lagi.'];
    }
    $_SESSION['seen'] = time();
}

/** User yang sedang login (dengan tutor_id jika tutor), atau null. */
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = row('SELECT u.id, u.name, u.username, u.role, u.must_change_password, t.id AS tutor_id, t.pay_type
                FROM users u LEFT JOIN tutors t ON t.user_id = u.id WHERE u.id = ? AND u.is_active = 1', [$_SESSION['uid']]);
            if ($user) {
                $user['tutor_id'] = $user['tutor_id'] ? (int) $user['tutor_id'] : null;
                $user['id'] = (int) $user['id'];
                audit_actor($user);
            }
        }
    }
    return $user;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        abort(419, 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
}

function login_blocked(string $username): bool
{
    return (int) val('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND ip = ? AND attempted_at > NOW() - INTERVAL ' . LOGIN_WINDOW_MIN . ' MINUTE', [$username, client_ip()]) >= LOGIN_MAX_FAILS;
}

/** Mengembalikan pesan error, atau null jika berhasil masuk. */
function attempt_login(string $username, string $password): ?string
{
    $username = mb_substr(trim($username), 0, 50);
    if (login_blocked($username)) {
        return 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . LOGIN_WINDOW_MIN . ' menit.';
    }
    $u = row('SELECT id, name, role, password, is_active FROM users WHERE username = ?', [$username]);
    if (!$u || !$u['is_active'] || !password_verify($password, $u['password'])) {
        tx(function () use ($username, $u) {
            insert('login_attempts', ['username' => $username, 'ip' => client_ip()]);
            audit_actor(['id' => null, 'name' => $username, 'role' => '-']);
            audit('login_failed', 'user', $u ? (string) $u['id'] : null, "Login gagal untuk username $username", null, null, null);
        });
        return 'Username atau password salah.';
    }
    tx(function () use ($u, $password) {
        if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
            q('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        }
        audit_actor(['id' => (int) $u['id'], 'name' => $u['name'], 'role' => $u['role']]);
        audit('login', 'user', (string) $u['id'], actor_label($u) . ' masuk', null, null, null);
    });
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $u['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return null;
}

function logout(): void
{
    if ($u = current_user()) {
        audit('logout', 'user', (string) $u['id'], actor_label($u) . ' keluar', null, null, null);
    }
    $_SESSION = [];
    session_regenerate_id(true);
}

/** Validasi password baru; mengembalikan pesan error atau null. */
function password_error(string $new, string $confirm): ?string
{
    if (mb_strlen($new) < 8) {
        return 'Password minimal 8 karakter.';
    }
    if (strlen($new) > 72) {
        return 'Password maksimal 72 karakter.';
    }
    return $new === $confirm ? null : 'Konfirmasi password tidak sama.';
}

function username_error(string $username, ?int $ownId = null): ?string
{
    if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
        return 'Username 3–50 karakter: huruf kecil, angka, titik, minus, atau garis bawah.';
    }
    return val('SELECT id FROM users WHERE username = ? AND id <> ?', [$username, (int) $ownId]) ? 'Username sudah dipakai.' : null;
}

/** Buat akun dengan password awal acak; mengembalikan [user_id, password] (password ditampilkan sekali). */
function create_account(array $actor, string $name, string $username, string $role, ?int $subjectTutorId = null): array
{
    $password = random_password();
    $id = insert('users', ['name' => $name, 'username' => $username, 'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role, 'must_change_password' => 1]);
    audit('create', 'user', (string) $id, actor_label($actor) . " membuat akun $role $name ($username)", null, ['name' => $name, 'username' => $username, 'role' => $role], $subjectTutorId);
    return [$id, $password];
}

function reset_password(array $actor, int $userId): string
{
    return tx(function () use ($actor, $userId) {
        $u = row('SELECT u.id, u.name, t.id AS tutor_id FROM users u LEFT JOIN tutors t ON t.user_id = u.id WHERE u.id = ? FOR UPDATE', [$userId]) ?? throw new Invalid(['Akun tidak ditemukan.']);
        $password = random_password();
        q('UPDATE users SET password = ?, must_change_password = 1 WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $userId]);
        audit('password_reset', 'user', (string) $userId, actor_label($actor) . " mereset password {$u['name']}", null, null, $u['tutor_id'] ? (int) $u['tutor_id'] : null);
        return $password;
    });
}

/**
 * Aktif/nonaktifkan akun. Untuk tutor, status tutor ikut berubah: tutor nonaktif tidak bisa login
 * dan hilang dari grid & pilihan; ditolak jika masih mengajar kelas aktif.
 */
function set_account_active(array $actor, int $userId, bool $active): void
{
    if ($userId === $actor['id']) {
        throw new Invalid(['Kamu tidak bisa menonaktifkan akunmu sendiri.']);
    }
    tx(function () use ($actor, $userId, $active) {
        $u = row('SELECT u.id, u.name, u.is_active, t.id AS tutor_id, t.status FROM users u LEFT JOIN tutors t ON t.user_id = u.id WHERE u.id = ? FOR UPDATE', [$userId]) ?? throw new Invalid(['Akun tidak ditemukan.']);
        $tutorId = $u['tutor_id'] ? (int) $u['tutor_id'] : null;
        $status = $active ? 'active' : 'inactive';
        if ((bool) $u['is_active'] === $active && (!$tutorId || $u['status'] === $status)) {
            return;
        }
        if ($tutorId && !$active && ($classes = active_classes_of_tutor($tutorId))) {
            throw new Invalid(["{$u['name']} masih mengajar kelas aktif: " . implode(', ', array_column($classes, 'name')) . '. Pindahkan atau selesaikan kelasnya dulu.']);
        }
        q('UPDATE users SET is_active = ? WHERE id = ?', [(int) $active, $userId]);
        $before = ['is_active' => (int) $u['is_active']];
        $after = ['is_active' => (int) $active];
        if ($tutorId) {
            q('SELECT id FROM tutors WHERE id = ? FOR UPDATE', [$tutorId]);
            q('UPDATE tutors SET status = ? WHERE id = ?', [$status, $tutorId]);
            $before['status'] = $u['status'];
            $after['status'] = $status;
        }
        $what = $tutorId ? " tutor {$u['name']}" . ($active ? '' : ' (tidak bisa login)') : " akun {$u['name']}";
        audit($active ? 'update' : 'deactivate', $tutorId ? 'tutor' : 'user', (string) ($tutorId ?? $userId), actor_label($actor) . ($active ? ' mengaktifkan' : ' menonaktifkan') . $what, $before, $after, $tutorId);
    });
}
