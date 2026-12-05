<?php defined('APP') || exit; ?>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach ?></ul></div><?php endif ?>
<section class="card">
  <div class="card-head">
    <p class="muted">Akun tutor dibuat dari menu Tutor. Akun dinonaktifkan, tidak dihapus, supaya audit log tetap utuh.</p>
    <details><summary class="btn btn-primary"><?= icon('plus') ?>Tambah admin</summary>
      <form method="post" class="stack mt card"><?= csrf_field() ?><input type="hidden" name="action" value="create">
        <label class="field"><span>Nama</span><input name="name" required maxlength="100"></label>
        <label class="field"><span>Username</span><input name="username" required maxlength="50" pattern="[a-z0-9._\-]{3,50}"></label>
        <div><button class="btn btn-primary">Buat akun</button></div>
      </form>
    </details>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Nama</th><th>Username</th><th>Peran</th><th>Status</th><th><span class="sr-only">Aksi</span></th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): ?>
        <tr class="<?= $u['is_active'] ? '' : 'inactive' ?>">
          <td><?= $u['tutor_id'] ? '<a href="' . e(url('/tutor/' . $u['tutor_id'])) . '">' . e($u['name']) . '</a>' : e($u['name']) ?></td>
          <td><?= e($u['username']) ?></td>
          <td><?= $u['role'] === 'admin' ? 'Admin' : 'Tutor' ?></td>
          <td><?= $u['is_active'] ? 'Aktif' : 'Nonaktif' ?><?= $u['must_change_password'] ? ' · wajib ganti password' : '' ?></td>
          <td>
            <div class="row">
              <form method="post" data-confirm="Reset password <?= e($u['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn btn-sm"><?= icon('key', 'icon icon-sm') ?>Reset password</button></form>
              <?php if ((int) $u['id'] !== $user['id']): ?>
                <form method="post" data-confirm="<?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?> akun <?= e($u['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="active"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="active" value="<?= $u['is_active'] ? 0 : 1 ?>"><button class="btn btn-sm <?= $u['is_active'] ? 'btn-danger' : '' ?>"><?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
              <?php endif ?>
            </div>
          </td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
</section>
