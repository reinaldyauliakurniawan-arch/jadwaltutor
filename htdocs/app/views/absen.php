<?php
defined('APP') || exit;
$progress = function (array $c): string {
    $done = $c['last_no'] !== null ? (int) $c['last_no'] : (int) $c['meetings_before'];
    return $done . ($c['total'] !== null ? ' / ' . (int) $c['total'] : '');
};
$classTable = function (array $list, string $id, bool $todayCol) use ($progress): void { ?>
  <div class="table-wrap mt">
    <table class="table" id="<?= e($id) ?>">
      <thead><tr><th>Kelas</th><?php if ($todayCol): ?><th>Hari ini</th><?php endif ?><th>Jenis · program</th><th>Tutor</th><th>Siswa</th><th class="num">Pertemuan</th><th>Terakhir</th></tr></thead>
      <tbody>
      <?php foreach ($list as $c): ?>
        <tr data-name="<?= e(mb_strtolower($c['name'] . ' ' . $c['tutors'] . ' ' . $c['students'])) ?>">
          <td><a href="<?= e(url('/absen/' . $c['id'])) ?>"><strong><?= e($c['name']) ?></strong></a></td>
          <?php if ($todayCol): ?><td><?= $c['today_slots'] ? '<span class="badge badge-attend">' . e($c['today_slots']) . '</span>' : '<span class="muted">–</span>' ?></td><?php endif ?>
          <td class="nowrap"><?= e($c['type_label']) ?> · <?= e($c['program_code']) ?></td>
          <td><?= e($c['tutors'] ?? '–') ?></td>
          <td class="small"><?= e($c['students'] ?? '–') ?></td>
          <td class="num"><?= e($progress($c)) ?></td>
          <td class="nowrap small"><?= $c['last_date'] ? e(fmt_date($c['last_date'])) : '<span class="muted">belum ada</span>' ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
<?php };
?>
<p class="page-intro muted">Pilih kelas, isi kehadiran siswa, lalu <strong>Tanda tangan</strong>. Menggantikan tutor lain? Cari kelasnya di <strong>Semua kelas</strong>.
<?php if ($isTutor): ?> · <a href="<?= e(url('/absen/riwayat')) ?>">Riwayat absen saya</a><?php endif ?></p>

<?php if ($isTutor): ?>
<section class="card" aria-labelledby="mine-h">
  <h2 id="mine-h">Kelas saya (<?= count($mine) ?>)</h2>
  <?php if (!$mine): ?><p class="muted mt">Belum ada kelas yang terjadwal untuk kamu. Kalau menggantikan, cari kelasnya di bawah.</p><?php else: $classTable($mine, 'mine-table', true); endif ?>
</section>
<?php endif ?>

<section class="card" aria-labelledby="all-h">
  <div class="card-head">
    <h2 id="all-h">Semua kelas (<?= count($classes) ?>)</h2>
    <input type="search" placeholder="Cari kelas, tutor, atau siswa" aria-label="Cari kelas, tutor, atau siswa" data-filter-table="all-table">
  </div>
  <?php $classTable($classes, 'all-table', false) ?>
</section>
