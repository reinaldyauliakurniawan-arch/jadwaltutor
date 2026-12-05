<?php
defined('APP') || exit;
$keep = '<input type="hidden" name="q" value="' . e($q) . '"><input type="hidden" name="status" value="' . e($status) . '">';
$fields = function (array $s) {
    ob_start(); ?>
    <div class="form-grid">
      <label class="field"><span>Nama</span><input name="name" required maxlength="100" value="<?= e($s['name'] ?? '') ?>"></label>
      <label class="field"><span>Gender</span><select name="gender"><option value="">Belum diisi</option><option value="L"<?= selected('L', $s['gender'] ?? '') ?>>Laki-laki</option><option value="P"<?= selected('P', $s['gender'] ?? '') ?>>Perempuan</option></select></label>
      <label class="field"><span>Jenjang</span><select name="education_level"><option value="">Belum diisi</option><?php foreach (LEVELS as $l): ?><option<?= selected($l, $s['education_level'] ?? '') ?>><?= e($l) ?></option><?php endforeach ?></select></label>
    </div>
    <label class="field"><span>Catatan</span><textarea name="notes" maxlength="2000"><?= e($s['notes'] ?? '') ?></textarea></label>
    <?php return ob_get_clean();
};
?>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><strong>Tidak tersimpan:</strong><ul><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach ?></ul></div><?php endif ?>
<section class="card">
  <div class="card-head">
    <form method="get" class="filters">
      <label class="field"><span>Cari nama</span><input type="search" name="q" value="<?= e($q) ?>"></label>
      <label class="field"><span>Status</span><select name="status"><option value="active"<?= selected('active', $status) ?>>Aktif</option><option value="inactive"<?= selected('inactive', $status) ?>>Nonaktif</option><option value="all"<?= selected('all', $status) ?>>Semua</option></select></label>
      <button class="btn"><?= icon('search') ?>Cari</button>
    </form>
    <details<?= $errors && empty($old['id']) ? ' open' : '' ?>><summary class="btn btn-primary"><?= icon('plus') ?>Tambah siswa</summary>
      <form method="post" class="stack mt card"><?= csrf_field() ?><?= $keep ?><input type="hidden" name="action" value="create">
        <?= $fields($errors && empty($old['id']) ? $old : []) ?>
        <div><button class="btn btn-primary">Simpan siswa</button></div>
      </form>
    </details>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Nama</th><th>Gender</th><th>Jenjang</th><th>Kelas aktif</th><th>Status</th><th><span class="sr-only">Aksi</span></th></tr></thead>
      <tbody>
      <?php if (!$students): ?><tr><td colspan="6" class="empty">Tidak ada siswa.</td></tr><?php endif ?>
      <?php foreach ($students as $s): $failed = $errors && (int) ($old['id'] ?? 0) === (int) $s['id']; ?>
        <tr class="<?= $s['is_active'] ? '' : 'inactive' ?>">
          <td><?= e($s['name']) ?><?php if ($s['notes']): ?><br><span class="small muted"><?= e(mb_strimwidth($s['notes'], 0, 80, '…')) ?></span><?php endif ?></td>
          <td<?= $s['gender'] ? '' : ' class="muted"' ?>><?= e(gender_label($s['gender'])) ?></td>
          <td<?= $s['education_level'] ? '' : ' class="muted"' ?>><?= e($s['education_level'] ?? 'Belum diisi') ?></td>
          <td class="small"><?= e($s['classes'] ?? '-') ?></td>
          <td><?= $s['is_active'] ? 'Aktif' : 'Nonaktif' ?></td>
          <td>
            <details<?= $failed ? ' open' : '' ?>><summary class="btn btn-sm"><?= icon('pencil', 'icon icon-sm') ?>Ubah</summary>
              <form method="post" class="stack mt"><?= csrf_field() ?><?= $keep ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                <?= $fields($failed ? $old : $s) ?>
                <div><button class="btn btn-primary btn-sm">Simpan</button></div>
              </form>
              <form method="post" class="mt" data-confirm="<?= $s['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?> siswa <?= e($s['name']) ?>?"><?= csrf_field() ?><?= $keep ?>
                <input type="hidden" name="action" value="active"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="active" value="<?= $s['is_active'] ? 0 : 1 ?>">
                <button class="btn btn-sm <?= $s['is_active'] ? 'btn-danger' : '' ?>"><?= $s['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
              </form>
            </details>
          </td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
</section>
