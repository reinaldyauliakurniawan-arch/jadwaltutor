<?php
defined('APP') || exit;
$active = $class['status'] === 'active';
$failed = $old['action'] ?? null;
$errFor = fn (string $a) => $failed === $a ? $errors : [];
$STATUS = ['libur' => 'Libur', 'postpone' => 'Postpone'];
?>
<p><a href="<?= e(url('/kelas', ['status' => $active ? null : 'inactive'])) ?>">← Daftar kelas</a></p>
<?php if (!$active): ?><p class="alert alert-info">Kelas ini sudah selesai per <?= e(fmt_date($class['end_date'])) ?>. Halaman ini hanya riwayat; jadwal & slot tutornya sudah dibuka. Untuk melanjutkan, buat kelas baru.</p><?php endif ?>

<div class="grid-2">
  <section class="card stack" aria-labelledby="info-h">
    <div class="row-between"><h2 id="info-h">Data kelas</h2><span class="badge <?= $active ? 'badge-ongoing' : '' ?>"><?= $active ? 'On going' : 'Selesai' ?></span></div>
    <dl class="form-grid">
      <div><dt class="muted small">Program</dt><dd><?= e($class['program_code'] . ' — ' . $class['program_name']) ?></dd></div>
      <div><dt class="muted small">Jenis</dt><dd><?= e($class['type_label']) ?></dd></div>
      <div><dt class="muted small">Kode sel</dt><dd><span class="badge"><?= e(cell_code($class)) ?></span></dd></div>
      <div><dt class="muted small">Periode</dt><dd><?= e(fmt_date($class['start_date'])) ?> – <?= $class['end_date'] ? e(fmt_date($class['end_date'])) : 'sekarang' ?></dd></div>
    </dl>
    <?= $failed === 'info' ? error_summary($errors) : '' ?>
    <details<?= $failed === 'info' ? ' open' : '' ?>><summary class="btn btn-sm"><?= icon('pencil', 'icon icon-sm') ?>Ubah nama / label / catatan</summary>
      <form method="post" class="stack mt">
        <?= csrf_field() ?><input type="hidden" name="action" value="info">
        <label class="field"><span>Nama kelas</span><input name="name" required maxlength="100" value="<?= e($class['name']) ?>"></label>
        <label class="field"><span>Label sel grid (kosongkan untuk kode otomatis <?= e($class['type_code'] . '·' . $class['program_code']) ?>)</span><input name="cell_label" maxlength="20" value="<?= e($class['cell_label'] ?? '') ?>"></label>
        <label class="field"><span>Catatan</span><textarea name="notes" maxlength="2000"><?= e($class['notes'] ?? '') ?></textarea></label>
        <div><button class="btn btn-primary">Simpan</button></div>
      </form>
    </details>
    <?php if ($class['notes']): ?><p class="muted">Catatan: <?= e($class['notes']) ?></p><?php endif ?>
  </section>

  <section class="card stack" aria-labelledby="st-h">
    <h2 id="st-h">Siswa (<?= count($students) ?>)</h2>
    <ul role="list"><?php foreach ($students as $s): ?><li><?= e($s['name']) ?> <span class="muted small">· <?= e(gender_label($s['gender'], true)) ?>, <?= e($s['education_level'] ?? 'jenjang belum diisi') ?></span></li><?php endforeach ?></ul>
    <?php if ($active): ?>
      <?= $failed === 'students' ? error_summary($errors) : '' ?>
      <details<?= $failed === 'students' ? ' open' : '' ?>><summary class="btn btn-sm"><?= icon('pencil', 'icon icon-sm') ?>Ubah siswa</summary>
        <form method="post" class="stack mt">
          <?= csrf_field() ?><input type="hidden" name="action" value="students">
          <?= student_picker($failed === 'students' ? student_names($old['students']) : array_column($students, 'name', 'id'), $errFor('students')) ?>
          <div><button class="btn btn-primary">Simpan siswa</button></div>
        </form>
      </details>
    <?php endif ?>
  </section>
</div>

<section class="card stack" aria-labelledby="sch-h">
  <h2 id="sch-h">Jadwal berlaku</h2>
  <?php if (!$current): ?><p class="muted">Tidak ada jadwal yang berlaku.</p><?php endif ?>
  <ul role="list"><?php foreach ($current as $s): ?><li><strong><?= e($s['day'] . ' ' . $s['time_block']) ?></strong> · <?= e($s['room_name']) ?> · <?= e($s['tutor_name']) ?> <span class="muted small">(sejak <?= e(fmt_date($s['valid_from'])) ?>)</span></li><?php endforeach ?></ul>
  <?php if ($active): ?>
    <?= $failed === 'schedule' ? error_summary($errors) : '' ?>
    <details<?= $failed === 'schedule' ? ' open' : '' ?>><summary class="btn"><?= icon('pencil') ?>Ubah jadwal / tutor</summary>
      <form method="post" class="stack mt" data-dirty-guard>
        <?= csrf_field() ?><input type="hidden" name="action" value="schedule">
        <p class="small muted">Baris yang tidak berubah tetap berlaku. Baris lama yang diubah ditutup sehari sebelum tanggal berlaku; Libur/Postpone setelah tanggal itu ikut dihapus.</p>
        <label class="field"><span>Tanggal berlaku</span><input type="date" name="from" required value="<?= e($old['from'] ?? today()) ?>"<?= invalid_attr($errFor('schedule'), 'from') ?>><?= field_err($errFor('schedule'), 'from') ?></label>
        <?= schedule_rows_editor($failed === 'schedule' ? $old['rows'] : $current, $refs, $errFor('schedule')) ?>
        <?= tutor_select($refs['tutors'], $failed === 'schedule' ? $old['tutor_id'] : ($current[0]['tutor_id'] ?? ''), $errFor('schedule')) ?>
        <div><button class="btn btn-primary">Simpan jadwal</button></div>
      </form>
    </details>
  <?php endif ?>
</section>

<section class="card" aria-labelledby="hist-h">
  <h2 id="hist-h">Riwayat versi jadwal</h2>
  <div class="table-wrap mt">
    <table class="table">
      <thead><tr><th>Hari & slot</th><th>Ruangan</th><th>Tutor</th><th>Berlaku dari</th><th>Sampai</th></tr></thead>
      <tbody><?php foreach ($history as $s): ?>
        <tr class="<?= $s['valid_to'] === null ? '' : 'inactive' ?>"><td><?= e($s['day'] . ' ' . $s['time_block']) ?></td><td><?= e($s['room_name']) ?></td><td><?= e($s['tutor_name']) ?></td><td><?= e(fmt_date($s['valid_from'])) ?></td><td><?= $s['valid_to'] ? e(fmt_date($s['valid_to'])) : 'masih berlaku' ?></td></tr>
      <?php endforeach ?></tbody>
    </table>
  </div>
</section>

<section class="card" aria-labelledby="ex-h">
  <h2 id="ex-h">Libur, Postpone, dan pengganti</h2>
  <?php if (!$exceptions): ?><p class="muted mt">Belum ada.</p><?php else: ?>
  <div class="table-wrap mt">
    <table class="table">
      <thead><tr><th>Tanggal</th><th>Jenis</th><th>Ruangan</th><th>Keterangan</th><th>Dibuat oleh</th></tr></thead>
      <tbody><?php foreach ($exceptions as $b): ?>
        <tr>
          <td><a href="<?= e(url('/jadwal', ['week' => week_start($b['date']), 'tutor' => $b['tutor_id']])) ?>"><?= e(fmt_date($b['date']) . ' ' . $b['time_block']) ?></a></td>
          <td><?php if ($b['type'] === 'regular_skip'): ?><span class="badge badge-<?= e($b['skip_kind']) ?>"><?= e($STATUS[$b['skip_kind']]) ?></span><?php else: ?><span class="badge badge-pengganti">Pengganti <?= e(fmt_date($b['skip_date'] ?? $b['date'])) ?></span><?php endif ?></td>
          <td><?= e($b['room_name']) ?></td>
          <td><?= e($b['notes'] ?? '') ?></td>
          <td><?= e($b['creator_name']) ?></td>
        </tr>
      <?php endforeach ?></tbody>
    </table>
  </div>
  <?php endif ?>
</section>

<?php if ($active): ?>
<section class="card stack" aria-labelledby="fin-h">
  <h2 id="fin-h">Selesaikan kelas</h2>
  <p class="muted">Kelas berjalan terus (On going) sampai diselesaikan di sini. Tanggal selesai = hari tombol diklik, dan tercatat di audit log.</p>
  <p class="muted small">Jadwal ditutup, Libur/Postpone/pengganti setelahnya dihapus, dan slot tutor terbuka. Kelas yang selesai tidak bisa diaktifkan lagi.</p>
  <?= $failed === 'finish' ? error_summary($errors) : '' ?>
  <form method="post" class="row" data-confirm="Selesaikan kelas <?= e($class['name']) ?>? Tindakan ini tidak bisa dibatalkan.">
    <?= csrf_field() ?><input type="hidden" name="action" value="finish">
    <button class="btn btn-danger">Selesaikan kelas</button>
  </form>
</section>
<?php endif ?>
<?= $active ? student_dialog() : '' ?>
