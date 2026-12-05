<?php
defined('APP') || exit;
// Fragmen HTML panel "Tutor yang cocok" (6.7). Logika = check_class (aturan A1–A8).
$rows = parse_rows(input_array('rows'));
$programId = input_int('program_id');
$type = input('class_type');
if (!$programId || !in_array($type, CLASS_TYPES, true) || !$rows || !in_array($rows[0]['day'], DAYS, true) || !is_slot($rows[0]['time_block'])) {
    exit('<p class="alert alert-info">Isi program, jenis, siswa, dan hari + slot pada baris jadwal pertama dulu.</p>');
}
$row = $rows[0];
$from = is_date(input('start_date')) ? max(input('start_date'), today()) : today();
$res = recommend_tutors(['id' => input_int('class_id'), 'program_id' => $programId, 'class_type' => $type, 'students' => input_ids('students'), 'rows' => [$row], 'from' => $from, 'room_optional' => true]);
?>
<div class="stack">
  <h3>Tutor yang cocok untuk <?= e($row['day'] . ' ' . $row['time_block']) ?> (<?= count($res['fit']) ?>)</h3>
  <?php if (!$res['fit']): ?><p class="muted">Tidak ada tutor yang lolos semua aturan.</p><?php endif ?>
  <ul class="stack" role="list">
    <?php foreach ($res['fit'] as $t): ?>
      <li class="row-between">
        <span><strong><?= e($t['name']) ?></strong> <span class="muted">· occupancy 4 minggu <?= e(fmt_pct($t['occupancy'])) ?></span>
          <?php if ($t['notes']): ?><br><span class="small muted">Catatan: <?= e($t['notes']) ?></span><?php endif ?></span>
        <button type="button" class="btn btn-sm btn-primary" data-pick-tutor="<?= (int) $t['id'] ?>">Pilih</button>
      </li>
    <?php endforeach ?>
  </ul>
  <?php if ($res['unfit']): ?>
    <details><summary class="btn btn-sm">Tidak cocok (<?= count($res['unfit']) ?>)</summary>
      <ul class="stack mt" role="list"><?php foreach ($res['unfit'] as $t): ?><li><strong><?= e($t['name']) ?></strong>: <span class="muted"><?= e($t['reason']) ?></span></li><?php endforeach ?></ul>
    </details>
  <?php endif ?>
</div>
