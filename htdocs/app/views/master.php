<?php
defined('APP') || exit;
$tabs = ['ruangan' => 'Ruangan', 'program' => 'Program', 'slot' => 'Slot tambahan', 'jenis' => 'Kode jenis kelas', 'sistem' => 'Migrasi & backup'];
$hid = fn (string $action, ?int $id = null) => csrf_field() . '<input type="hidden" name="tab" value="' . e($tab) . '"><input type="hidden" name="action" value="' . $action . '">' . ($id ? '<input type="hidden" name="id" value="' . $id . '">' : '');
$activeBox = fn (bool $on) => '<label class="check"><input type="checkbox" name="is_active" value="1"' . checked($on) . '>Aktif</label>';
?>
<nav class="tabs" aria-label="Bagian master data">
  <?php foreach ($tabs as $k => $label): ?><a href="<?= e(url('/master', ['tab' => $k])) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach ?>
</nav>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach ?></ul></div><?php endif ?>

<?php if ($tab === 'ruangan'): ?>
<section class="card">
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Nama</th><th class="num">Kapasitas</th><th>Jenis</th><th>Aktif</th><th><span class="sr-only">Ubah</span></th></tr></thead>
      <tbody>
      <?php foreach ($rooms as $r): ?>
        <tr class="<?= $r['is_active'] ? '' : 'inactive' ?>">
          <td><?= e($r['name']) ?></td><td class="num"><?= (int) $r['capacity'] ?></td><td><?= e(ROOM_KINDS[$r['kind']]) ?></td><td><?= $r['is_active'] ? 'Ya' : 'Tidak' ?></td>
          <td><details><summary class="btn btn-sm"><?= icon('pencil', 'icon icon-sm') ?>Ubah</summary>
            <form method="post" class="stack mt"><?= $hid('room', (int) $r['id']) ?>
              <div class="form-grid">
                <label class="field"><span>Nama</span><input name="name" required maxlength="50" value="<?= e($r['name']) ?>"></label>
                <label class="field"><span>Kapasitas</span><input type="number" name="capacity" min="1" max="500" required value="<?= (int) $r['capacity'] ?>"></label>
                <label class="field"><span>Jenis</span><select name="kind"><?php foreach (ROOM_KINDS as $k => $l): ?><option value="<?= $k ?>"<?= selected($k, $r['kind']) ?>><?= e($l) ?></option><?php endforeach ?></select></label>
              </div>
              <?= $activeBox((bool) $r['is_active']) ?>
              <div><button class="btn btn-primary btn-sm">Simpan</button></div>
            </form></details></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <h2 class="mt">Tambah ruangan</h2>
  <form method="post" class="form-grid mt"><?= $hid('room') ?>
    <label class="field"><span>Nama</span><input name="name" required maxlength="50"></label>
    <label class="field"><span>Kapasitas</span><input type="number" name="capacity" min="1" max="500" required value="6"></label>
    <label class="field"><span>Jenis</span><select name="kind"><?php foreach (ROOM_KINDS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach ?></select></label>
    <input type="hidden" name="is_active" value="1">
    <div><button class="btn btn-primary">Tambah</button></div>
  </form>
  <p class="small muted mt">Occupancy ruangan hanya menghitung ruangan Fisik.</p>
</section>

<?php elseif ($tab === 'program'): ?>
<section class="card">
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Kode</th><th>Nama</th><th>Aktif</th><th><span class="sr-only">Ubah</span></th></tr></thead>
      <tbody>
      <?php foreach ($programs as $p): ?>
        <tr class="<?= $p['is_active'] ? '' : 'inactive' ?>">
          <td><?= e($p['code']) ?></td><td><?= e($p['name']) ?></td><td><?= $p['is_active'] ? 'Ya' : 'Tidak' ?></td>
          <td><details><summary class="btn btn-sm"><?= icon('pencil', 'icon icon-sm') ?>Ubah</summary>
            <form method="post" class="stack mt"><?= $hid('program', (int) $p['id']) ?>
              <div class="form-grid">
                <label class="field"><span>Kode (huruf kapital, maks 10)</span><input name="code" required maxlength="10" pattern="[A-Za-z0-9]{1,10}" value="<?= e($p['code']) ?>"></label>
                <label class="field"><span>Nama</span><input name="name" required maxlength="100" value="<?= e($p['name']) ?>"></label>
              </div>
              <?= $activeBox((bool) $p['is_active']) ?>
              <div><button class="btn btn-primary btn-sm">Simpan</button></div>
            </form></details></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <h2 class="mt">Tambah program</h2>
  <form method="post" class="form-grid mt"><?= $hid('program') ?>
    <label class="field"><span>Kode</span><input name="code" required maxlength="10" pattern="[A-Za-z0-9]{1,10}"></label>
    <label class="field"><span>Nama</span><input name="name" required maxlength="100"></label>
    <input type="hidden" name="is_active" value="1">
    <div><button class="btn btn-primary">Tambah</button></div>
  </form>
</section>

<?php elseif ($tab === 'slot'): ?>
<section class="card">
  <p class="muted">Slot standar tetap. Slot tambahan ("Sesi Tambahan") tidak boleh tumpang-tindih dengan slot lain. Jam slot yang sudah dipakai tidak bisa diubah, hanya dinonaktifkan.</p>
  <div class="table-wrap mt">
    <table class="table">
      <thead><tr><th>Slot</th><th>Jenis</th><th>Aktif</th><th><span class="sr-only">Ubah</span></th></tr></thead>
      <tbody>
      <?php foreach ($slots as $s): ?>
        <tr class="<?= $s['is_active'] ? '' : 'inactive' ?>">
          <td class="num"><?= e($s['time_block']) ?></td><td><?= $s['is_standard'] ? 'Standar' : 'Sesi Tambahan' ?></td><td><?= $s['is_active'] ? 'Ya' : 'Tidak' ?></td>
          <td><?php if (!$s['is_standard']): ?><details><summary class="btn btn-sm"><?= icon('pencil', 'icon icon-sm') ?>Ubah</summary>
            <form method="post" class="stack mt"><?= $hid('slot', (int) $s['id']) ?>
              <div class="form-grid">
                <label class="field"><span>Jam mulai</span><input type="time" name="start" required value="<?= e(slot_start($s['time_block'])) ?>"></label>
                <label class="field"><span>Jam selesai</span><input type="time" name="end" required value="<?= e(slot_end($s['time_block'])) ?>"></label>
              </div>
              <?= $activeBox((bool) $s['is_active']) ?>
              <div><button class="btn btn-primary btn-sm">Simpan</button></div>
            </form></details><?php endif ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <h2 class="mt">Tambah slot tambahan</h2>
  <form method="post" class="form-grid mt"><?= $hid('slot') ?>
    <label class="field"><span>Jam mulai</span><input type="time" name="start" required></label>
    <label class="field"><span>Jam selesai</span><input type="time" name="end" required></label>
    <input type="hidden" name="is_active" value="1">
    <div><button class="btn btn-primary">Tambah</button></div>
  </form>
</section>

<?php elseif ($tab === 'jenis'): ?>
<section class="card">
  <p class="muted">Nilai jenis kelas tetap (sama dengan ERP); kode dan label tampilan bisa diubah. Kode dipakai di sel grid, mis. P·IELTS.</p>
  <form method="post" class="stack mt"><?= $hid('types') ?>
    <?php foreach ($types as $v => $t): ?>
      <fieldset><legend><?= e($v) ?></legend>
        <div class="form-grid">
          <label class="field"><span>Kode (maks 5)</span><input name="code_<?= e($v) ?>" required maxlength="5" value="<?= e($t['code']) ?>"></label>
          <label class="field"><span>Label (maks 30)</span><input name="label_<?= e($v) ?>" required maxlength="30" value="<?= e($t['label']) ?>"></label>
        </div>
      </fieldset>
    <?php endforeach ?>
    <div><button class="btn btn-primary">Simpan</button></div>
  </form>
</section>

<?php else: ?>
<div class="grid-2">
  <section class="card stack">
    <h2>Migrasi skema</h2>
    <p class="muted">File <code>app/sql/migrations/NNN_nama.sql</code> yang belum tercatat dijalankan berurutan.</p>
    <?php if ($pending): ?>
      <p>Belum dijalankan: <strong><?= e(implode(', ', $pending)) ?></strong></p>
      <form method="post" data-confirm="Jalankan <?= count($pending) ?> migrasi? Unduh backup dulu."><?= $hid('migrate') ?><button class="btn btn-primary">Jalankan migrasi</button></form>
    <?php else: ?><p class="alert alert-success">Semua migrasi sudah dijalankan.</p><?php endif ?>
    <?php if ($applied): ?><ul class="small muted"><?php foreach ($applied as $m): ?><li><?= e($m['filename']) ?> · <?= e(fmt_datetime($m['applied_at'])) ?></li><?php endforeach ?></ul><?php endif ?>
  </section>
  <section class="card stack">
    <h2>Backup database</h2>
    <p class="muted">Dump SQL semua tabel, langsung diunduh (tidak disimpan di server). Unduh setiap minggu; cara restore ada di README.</p>
    <div><a class="btn btn-primary" href="<?= e(url('/master', ['tab' => 'sistem', 'download' => 'backup'])) ?>"><?= icon('download') ?>Unduh backup SQL</a></div>
  </section>
</div>
<?php endif ?>
