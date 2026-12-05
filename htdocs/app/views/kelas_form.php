<?php defined('APP') || exit; ?>
<p><a href="<?= e(url('/kelas')) ?>">← Daftar kelas</a></p>
<?= error_summary($errors) ?>
<form method="post" class="stack" data-dirty-guard novalidate>
  <?= csrf_field() ?>
  <section class="card stack">
    <h2>Data kelas</h2>
    <div class="form-grid">
      <label class="field"><span>Nama kelas</span><input name="name" required maxlength="100" value="<?= e($old['name'] ?? '') ?>"<?= invalid_attr($errors, 'name') ?>><?= field_err($errors, 'name') ?></label>
      <label class="field"><span>Program</span><select name="program_id" required<?= invalid_attr($errors, 'program_id') ?>><option value="">Pilih program</option><?php foreach ($programs as $p): ?><option value="<?= (int) $p['id'] ?>"<?= selected($p['id'], $old['program_id'] ?? '') ?>><?= e($p['code'] . ' — ' . $p['name']) ?></option><?php endforeach ?></select><?= field_err($errors, 'program_id') ?></label>
      <label class="field"><span>Jenis</span><select name="class_type" required><?php foreach (class_types() as $v => $t): ?><option value="<?= e($v) ?>"<?= selected($v, $old['class_type']) ?>><?= e($t['label']) ?> (<?= e($t['code']) ?>)</option><?php endforeach ?></select></label>
      <label class="field"><span>Tanggal mulai</span><input type="date" name="start_date" required value="<?= e($old['start_date']) ?>"<?= invalid_attr($errors, 'start_date') ?>><?= field_err($errors, 'start_date') ?></label>
    </div>
    <?= student_picker(student_names($old['students']), $errors) ?>
    <p class="small muted">Private = 1 siswa · Semi-private = 2–3 siswa · Group ≥ 2 siswa.</p>
  </section>

  <section class="card stack">
    <h2>Jadwal & tutor</h2>
    <?= schedule_rows_editor($old['rows'], $refs, $errors) ?>
    <div class="grid-2">
      <div class="stack">
        <?= tutor_select($refs['tutors'], $old['tutor_id'] ?? '', $errors) ?>
        <button type="button" class="btn" data-recommend><?= icon('sparkles') ?>Otomatisasi Jadwal: cari tutor yang cocok</button>
        <p class="small muted">Memakai program, jenis, siswa, dan baris jadwal pertama.</p>
      </div>
      <div id="recommend-panel" aria-live="polite"></div>
    </div>
  </section>

  <section class="card stack">
    <h2>Lainnya</h2>
    <div class="form-grid">
      <label class="field"><span>Label sel grid (opsional, menggantikan kode otomatis)</span><input name="cell_label" maxlength="20" value="<?= e($old['cell_label'] ?? '') ?>"><?= field_err($errors, 'cell_label') ?></label>
    </div>
    <label class="field"><span>Catatan</span><textarea name="notes" maxlength="2000"><?= e($old['notes'] ?? '') ?></textarea></label>
  </section>
  <div><button class="btn btn-primary">Simpan kelas</button></div>
</form>
<?= student_dialog() ?>
