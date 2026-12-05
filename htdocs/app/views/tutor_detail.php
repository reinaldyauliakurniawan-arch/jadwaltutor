<?php defined('APP') || exit; ?>
<p><a href="<?= e(url('/tutor')) ?>">← Daftar tutor</a></p>
<?= error_summary($errors) ?>
<div class="grid-3">
  <div class="card kpi"><span class="kpi-label">Occupancy 4 minggu terakhir</span><span class="kpi-value"><?= e(fmt_pct($occ)) ?></span></div>
  <div class="card kpi"><span class="kpi-label">Slot ditandai Tersedia</span><span class="kpi-value"><?= $availCount ?></span></div>
  <div class="card kpi"><span class="kpi-label">Kelas aktif</span><span class="kpi-value"><?= count($classes) ?></span></div>
</div>

<div class="grid-2">
  <section class="card stack" aria-labelledby="d-h">
    <h2 id="d-h">Data tutor & akun</h2>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="data">
      <div class="form-grid">
        <label class="field"><span>Nama</span><input name="name" required maxlength="100" value="<?= e($tutor['name']) ?>"></label>
        <label class="field"><span>Username</span><input name="username" required maxlength="50" value="<?= e($tutor['username']) ?>"></label>
        <label class="field"><span>Gender</span><select name="gender"><option value="">Belum diisi</option><option value="L"<?= selected('L', $tutor['gender']) ?>>Laki-laki</option><option value="P"<?= selected('P', $tutor['gender']) ?>>Perempuan</option></select></label>
        <label class="field"><span>Persona</span><input name="persona" maxlength="20" value="<?= e($tutor['persona'] ?? '') ?>"></label>
      </div>
      <div><button class="btn btn-primary">Simpan</button></div>
    </form>
    <p>Jenis tutor: <?= pay_type_badge($tutor['pay_type']) ?> <a class="small" href="<?= e(url('/tarif', ['tutor_id' => $tutor['id']])) ?>">Ubah jenis & tarif</a></p>
    <div class="row">
      <form method="post" data-confirm="Reset password <?= e($tutor['name']) ?>? Password lama tidak berlaku lagi.">
        <?= csrf_field() ?><input type="hidden" name="action" value="reset"><button class="btn"><?= icon('key') ?>Reset password</button>
      </form>
      <form method="post" data-confirm="<?= $tutor['status'] === 'active' ? 'Nonaktifkan ' . e($tutor['name']) . '? Tutor tidak bisa login dan tidak tampil di grid availability.' : 'Aktifkan kembali ' . e($tutor['name']) . '?' ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="account"><input type="hidden" name="active" value="<?= $tutor['status'] === 'active' ? 0 : 1 ?>">
        <button class="btn <?= $tutor['status'] === 'active' ? 'btn-danger' : '' ?>"><?= $tutor['status'] === 'active' ? 'Nonaktifkan tutor' : 'Aktifkan kembali' ?></button>
      </form>
    </div>
  </section>

  <section class="card stack" aria-labelledby="p-h">
    <h2 id="p-h">Availability & preferensi</h2>
    <div class="row">
      <a class="btn" href="<?= e(url('/availability', ['edit' => $tutor['id']])) ?>"><?= icon('calendar-check') ?>Edit availability</a>
      <a class="btn" href="<?= e(url('/preferensi', ['tutor' => $tutor['id']])) ?>"><?= icon('sliders') ?>Edit preferensi</a>
      <a class="btn" href="<?= e(url('/jadwal', ['tutor' => $tutor['id']])) ?>"><?= icon('calendar') ?>Jadwal</a>
    </div>
    <p><strong>Program:</strong> <?= $profile['programs'] ? e(implode(', ', array_map(fn ($p) => $programs[$p], $profile['programs']))) : '<span class="badge badge-postpone">Preferensi program belum diisi</span>' ?></p>
    <div><strong>Kelas yang tidak mau diajar:</strong>
      <?php if (!$profile['rules']): ?><span class="muted">tidak ada</span><?php endif ?>
      <ul><?php foreach ($profile['rules'] as $r): ?><li><?= e(rule_sentence($r)) ?> <span class="muted">Alasan: <?= e($r['reason']) ?></span></li><?php endforeach ?></ul>
    </div>
    <p><strong>Catatan:</strong> <?= e($profile['preference_notes'] ?? '-') ?></p>
  </section>
</div>

<section class="card" aria-labelledby="c-h">
  <h2 id="c-h">Kelas aktif</h2>
  <?php if (!$classes): ?><p class="muted mt">Tidak ada.</p><?php endif ?>
  <ul class="mt"><?php foreach ($classes as $c): ?><li><a href="<?= e(url('/kelas/' . $c['id'])) ?>"><?= e($c['name']) ?></a> <span class="muted small">· <?= e(implode(', ', array_column($c['students'], 'name'))) ?></span></li><?php endforeach ?></ul>
</section>
