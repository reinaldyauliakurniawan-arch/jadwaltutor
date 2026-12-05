<?php
defined('APP') || exit;
?>
<section class="card">
  <div class="card-head">
    <input type="search" id="table-search" placeholder="Cari tutor" aria-label="Cari tutor" data-filter-table="tutor-table">
    <details<?= $errors ? ' open' : '' ?>><summary class="btn btn-primary"><?= icon('plus') ?>Tambah tutor</summary>
      <form method="post" class="stack mt card">
        <?= csrf_field() ?>
        <?= error_summary($errors) ?>
        <div class="form-grid">
          <label class="field"><span>Nama</span><input name="name" required maxlength="100" value="<?= e($old['name'] ?? '') ?>"<?= invalid_attr($errors, 'name') ?>></label>
          <label class="field"><span>Username</span><input name="username" required maxlength="50" pattern="[a-z0-9._\-]{3,50}" value="<?= e($old['username'] ?? '') ?>"<?= invalid_attr($errors, 'username') ?>></label>
          <label class="field"><span>Gender</span><select name="gender" required><option value="L"<?= selected('L', $old['gender'] ?? '') ?>>Laki-laki</option><option value="P"<?= selected('P', $old['gender'] ?? '') ?>>Perempuan</option></select></label>
          <label class="field"><span>Persona (opsional, mis. S1)</span><input name="persona" maxlength="20" value="<?= e($old['persona'] ?? '') ?>"></label>
        </div>
        <label class="check"><input type="checkbox" name="guest" value="1"<?= checked(!empty($old['guest'])) ?>> Tutor tamu: tidak perlu mengisi availability, fee diisi manual per pertemuan</label>
        <p class="small muted">Akun login dibuat otomatis dengan password sementara acak yang ditampilkan sekali.</p>
        <div><button class="btn btn-primary">Simpan tutor</button></div>
      </form>
    </details>
  </div>
  <div class="table-wrap">
    <table class="table" id="tutor-table">
      <thead><tr><th>Nama</th><th>Username</th><th>Gender</th><th>Persona</th><th class="num">Kelas aktif</th><th class="num">Occupancy 4 mgg</th><th>Preferensi</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($tutors as $t): ?>
        <tr class="<?= $t['status'] === 'active' ? '' : 'inactive' ?>" data-name="<?= e(mb_strtolower($t['name'])) ?>">
          <td><a href="<?= e(url('/tutor/' . $t['id'])) ?>"><?= e($t['name']) ?></a><?= $t['pay_type'] === 'guest' ? ' <span class="badge badge-pindah">Tamu</span>' : '' ?></td>
          <td><?= e($t['username']) ?></td>
          <td<?= $t['gender'] ? '' : ' class="muted"' ?>><?= e(gender_label($t['gender'], true)) ?></td>
          <td><?= e($t['persona'] ?? '') ?></td>
          <td class="num"><?= (int) $t['n_classes'] ?></td>
          <td class="num"><?= e(fmt_pct($occ[$t['id']] ?? null)) ?></td>
          <td><?= $t['n_programs'] ? (int) $t['n_programs'] . ' program' : '<span class="badge badge-postpone">Program belum diisi</span>' ?></td>
          <td><?= $t['status'] === 'active' ? 'Aktif' : 'Nonaktif' ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
</section>
