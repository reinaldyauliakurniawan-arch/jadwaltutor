<?php
// Sekali pakai: buat tabel + data awal, lalu admin pertama. HAPUS file ini dari server setelah selesai.
define('APP', true);
require __DIR__ . '/app/bootstrap.php';
start_session();

function run_sql_file(string $file): void
{
    foreach (preg_split('/;\s*$/m', file_get_contents($file)) as $stmt) {
        if (trim($stmt) !== '') {
            db()->exec($stmt);
        }
    }
}

$hasTables = (bool) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'");
if ($hasTables && (int) val('SELECT COUNT(*) FROM users') > 0) {
    http_response_code(403);
    exit('Instalasi sudah selesai. Hapus install.php dari server.');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = input('name');
    $username = input('username');
    $password = $_POST['password'] ?? '';
    if ($name === '' || mb_strlen($name) > 100 || !preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
        $error = 'Isi nama (maks 100) dan username 3–50 karakter (huruf kecil, angka, titik, minus, garis bawah).';
    } elseif ($msg = password_error((string) $password, (string) ($_POST['password_confirm'] ?? ''))) {
        $error = $msg;
    } else {
        if (!$hasTables) {
            run_sql_file(APP_DIR . '/sql/schema.sql');
            run_sql_file(APP_DIR . '/sql/seed.sql');
            // schema.sql sudah versi terbaru: tandai semua migrasi yang ada sebagai sudah jalan.
            foreach (glob(APP_DIR . '/sql/migrations/*.sql') as $f) {
                insert('migrations', ['filename' => basename($f)]);
            }
        }
        tx(function () use ($name, $username, $password) {
            $id = insert('users', ['name' => $name, 'username' => $username, 'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'admin', 'must_change_password' => 0]);
            audit_actor(['id' => $id, 'name' => $name, 'role' => 'admin']);
            audit('create', 'user', (string) $id, "Instalasi: admin pertama $name ($username) dibuat", null, ['name' => $name, 'username' => $username, 'role' => 'admin'], null);
        });
        exit('<!doctype html><meta charset="utf-8"><title>Instalasi selesai</title><link rel="stylesheet" href="' . e(asset('app.css')) . '"><body class="auth-page"><main class="auth-card">'
            . '<h1>Instalasi selesai</h1><p>Admin pertama sudah dibuat. <strong>Hapus install.php dari server sekarang</strong>, lalu <a href="' . e(url('/login')) . '">masuk</a>.</p></main>');
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalasi · Just Speak Tutor Hub</title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
</head>
<body class="auth-page">
<main class="auth-card">
  <h1 class="h2">Instalasi Tutor Hub</h1>
  <p class="muted">Langkah ini membuat tabel database dan akun admin pertama.</p>
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif ?>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <label class="field"><span>Nama</span><input name="name" required maxlength="100" value="<?= e(input('name')) ?>"></label>
    <label class="field"><span>Username</span><input name="username" required maxlength="50" pattern="[a-z0-9._\-]{3,50}" value="<?= e(input('username')) ?>"></label>
    <label class="field"><span>Password (min. 8 karakter)</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <label class="field"><span>Ulangi password</span><input type="password" name="password_confirm" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn-primary">Pasang & buat admin</button>
  </form>
</main>
</body>
</html>
