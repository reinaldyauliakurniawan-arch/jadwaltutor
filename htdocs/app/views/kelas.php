<?php defined('APP') || exit;
$keep = array_filter(['program' => $f['program'], 'tutor' => $f['tutor'], 'q' => $f['q']]);
$tabs = ['active' => ['On going', $counts['active'] ?? 0], 'inactive' => ['Selesai', $counts['inactive'] ?? 0], 'all' => ['Semua', array_sum($counts)]];
?>
<nav class="tabs" aria-label="Status kelas">
  <?php foreach ($tabs as $k => [$label, $n]): ?><a href="<?= e(url('/kelas', ['status' => $k] + $keep)) ?>"<?= $f['status'] === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="muted">(<?= (int) $n ?>)</span></a><?php endforeach ?>
</nav>
<section class="card">
  <div class="card-head">
    <form method="get" class="filters">
      <label class="field"><span>Cari nama</span><input type="search" name="q" value="<?= e($f['q']) ?>"></label>
      <input type="hidden" name="status" value="<?= e($f['status']) ?>">
      <label class="field"><span>Program</span><select name="program"><option value="">Semua</option><?php foreach ($programs as $p): ?><option value="<?= (int) $p['id'] ?>"<?= selected($p['id'], $f['program']) ?>><?= e($p['code']) ?></option><?php endforeach ?></select></label>
      <label class="field"><span>Tutor</span><select name="tutor"><option value="">Semua</option><?php foreach ($tutors as $t): ?><option value="<?= (int) $t['id'] ?>"<?= selected($t['id'], $f['tutor']) ?>><?= e($t['name']) ?><?= $t['status'] !== 'active' ? ' (nonaktif)' : '' ?></option><?php endforeach ?></select></label>
      <button class="btn"><?= icon('search') ?>Filter</button>
    </form>
    <a class="btn btn-primary" href="<?= e(url('/kelas/baru')) ?>"><?= icon('plus') ?>Buat kelas</a>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Nama</th><th>Kode sel</th><th>Program</th><th>Jenis</th><th>Tutor</th><th>Jadwal</th><th class="num">Siswa</th><th>Status</th></tr></thead>
      <tbody>
        <?php if (!$classes): ?><tr><td colspan="8" class="empty"><?= $f['status'] === 'inactive' ? 'Belum ada kelas yang selesai.' : 'Tidak ada kelas. Klik Buat kelas untuk menambah.' ?></td></tr><?php endif ?>
        <?php foreach ($classes as $c): ?>
          <tr class="<?= $c['status'] === 'active' ? '' : 'inactive' ?>">
            <td><a href="<?= e(url('/kelas/' . $c['id'])) ?>"><?= e($c['name']) ?></a></td>
            <td><span class="badge"><?= e(cell_code($c)) ?></span></td>
            <td><?= e($c['program_code']) ?></td>
            <td><?= e($c['type_label']) ?></td>
            <td><?= e($c['tutor_name'] ?? '-') ?></td>
            <td class="small"><?= e($c['sched'] ?? '-') ?></td>
            <td class="num"><?= (int) $c['n_students'] ?></td>
            <td><?php if ($c['status'] === 'active'): ?><span class="badge badge-ongoing">On going</span><?php else: ?><span class="badge">Selesai</span><br><span class="small muted nowrap"><?= e(fmt_date($c['end_date'])) ?></span><?php endif ?></td>
          </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
</section>
