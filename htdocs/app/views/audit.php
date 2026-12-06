<?php
defined('APP') || exit;
$isAdmin = $user['role'] === 'admin';
$q = array_filter($f, fn ($v) => $v !== '' && $v !== null);
$pretty = fn ($v) => $v === null ? '—' : json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<?php if ($verify): ?>
  <div class="alert <?= $verify[1] === null ? 'alert-success' : 'alert-error' ?>" role="status">
    <?= $verify[1] === null ? 'Semua ' . e(fmt_num($verify[0], 0)) . ' entri utuh.' : 'Rantai hash rusak mulai entri #' . (int) $verify[1] . ' (' . e(fmt_num($verify[0], 0)) . ' entri sebelumnya utuh). Entri ini atau sebelumnya telah diubah langsung di database.' ?>
  </div>
<?php endif ?>

<section class="card">
  <form method="get" class="filters">
    <label class="field"><span>Dari</span><input type="date" name="from" value="<?= e($f['from']) ?>"></label>
    <label class="field"><span>Sampai</span><input type="date" name="to" value="<?= e($f['to']) ?>"></label>
    <?php if ($isAdmin): ?>
      <label class="field"><span>Pelaku</span><select name="actor"><option value="">Semua</option><?php foreach ($actors as $a): ?><option value="<?= (int) $a['id'] ?>"<?= selected($a['id'], $f['actor']) ?>><?= e($a['name']) ?></option><?php endforeach ?></select></label>
      <label class="field"><span>Tutor terdampak</span><select name="tutor"><option value="">Semua</option><?php foreach ($tutors as $t): ?><option value="<?= (int) $t['id'] ?>"<?= selected($t['id'], $f['tutor']) ?>><?= e($t['name']) ?></option><?php endforeach ?></select></label>
      <label class="field"><span>Jenis entitas</span><select name="entity"><option value="">Semua</option><?php foreach ($entities as $x): ?><option<?= selected($x, $f['entity']) ?>><?= e($x) ?></option><?php endforeach ?></select></label>
      <label class="field"><span>Aksi</span><select name="action"><option value="">Semua</option><?php foreach ($actions as $x): ?><option<?= selected($x, $f['action']) ?>><?= e($x) ?></option><?php endforeach ?></select></label>
    <?php endif ?>
    <button class="btn"><?= icon('search') ?>Filter</button>
    <a class="btn" href="<?= e(url('/audit', $q + ['csv' => 1])) ?>"><?= icon('download') ?>Unduh CSV</a>
    <?php if ($isAdmin): ?><a class="btn" href="<?= e(url('/audit', $q + ['verify' => 1])) ?>"><?= icon('shield') ?>Verifikasi integritas</a><?php endif ?>
  </form>
</section>

<section class="card">
  <p class="muted"><?= e(fmt_num($total, 0)) ?> entri</p>
  <div class="table-wrap mt">
    <table class="table" data-no-paginate>
      <thead><tr><th>Waktu</th><th>Pelaku</th><th>Aksi</th><th>Ringkasan</th><th><span class="sr-only">Detail</span></th></tr></thead>
      <tbody>
      <?php if (!$items): ?><tr><td colspan="5" class="empty">Tidak ada entri.</td></tr><?php endif ?>
      <?php foreach ($items as $r): $c = $r['changes'] ? json_decode($r['changes'], true) : null; ?>
        <tr>
          <td class="nowrap num"><?= e(fmt_datetime($r['created_at'])) ?></td>
          <td><?= e($r['user_name']) ?><br><span class="small muted"><?= e($r['user_role']) ?></span></td>
          <td><span class="badge"><?= e($r['action']) ?></span><br><span class="small muted"><?= e($r['entity_type']) ?><?= $r['entity_id'] !== null ? ' #' . e($r['entity_id']) : '' ?></span></td>
          <td><?= e($r['summary']) ?></td>
          <td><?php if ($c): ?><details><summary class="btn btn-sm">Detail</summary>
            <div class="diff mt"><div><p class="small muted">Sebelum</p><pre><?= e($pretty($c['before'] ?? null)) ?></pre></div><div><p class="small muted">Sesudah</p><pre><?= e($pretty($c['after'] ?? null)) ?></pre></div></div>
            <p class="small muted mt">IP <?= e($r['ip']) ?></p>
          </details><?php endif ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <nav class="pager mt" aria-label="Halaman">
    <?php if ($page > 1): ?><a class="btn btn-sm" href="<?= e(url('/audit', $q + ['page' => $page - 1])) ?>"><?= icon('chevron-left', 'icon icon-sm') ?>Sebelumnya</a><?php endif ?>
    <span class="muted">Halaman <?= $page ?> dari <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn-sm" href="<?= e(url('/audit', $q + ['page' => $page + 1])) ?>">Berikutnya<?= icon('chevron-right', 'icon icon-sm') ?></a><?php endif ?>
  </nav>
</section>
