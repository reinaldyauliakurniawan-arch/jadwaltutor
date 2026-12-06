<?php
defined('APP') || exit;
$rp = fn (float $v) => 'Rp' . fmt_num($v, 0);
$keep = array_filter(['period' => $period, 'tutor_id' => $f['tutor_id'], 'program_id' => $f['program_id'], 'flag' => $f['flag'], 'q' => $f['q']]);
$total = array_sum(array_column($atts, 'fee'));
$PAYBADGE = ['paid' => 'badge-attend', 'salaried' => 'badge-pindah', 'unpaid' => '', 'no_rate' => 'badge-err', 'external' => ''];
?>
<section class="card stack">
  <form method="get" class="filters">
    <label class="field"><span>Periode gaji</span><select name="period" data-autosubmit>
      <?php foreach ($periods as $p): ?><option value="<?= e($p) ?>"<?= selected($p, $period) ?>><?= e(period_label($p)) ?></option><?php endforeach ?>
    </select></label>
    <label class="field"><span>Tutor</span><select name="tutor_id" data-autosubmit><option value="">Semua tutor</option>
      <?php foreach ($tutors as $t): ?><option value="<?= (int) $t['id'] ?>"<?= selected($t['id'], $f['tutor_id']) ?>><?= e($t['name']) ?></option><?php endforeach ?>
    </select></label>
    <label class="field"><span>Program</span><select name="program_id" data-autosubmit><option value="">Semua program</option>
      <?php foreach ($programs as $p): ?><option value="<?= (int) $p['id'] ?>"<?= selected($p['id'], $f['program_id']) ?>><?= e($p['name']) ?></option><?php endforeach ?>
    </select></label>
    <label class="field"><span>Nama kelas</span><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Cari kelas"></label>
    <input type="hidden" name="view" value="<?= e($tab) ?>"><input type="hidden" name="flag" value="<?= e($f['flag']) ?>">
    <button class="btn"><?= icon('search') ?>Terapkan</button>
    <a class="btn" href="<?= e(url('/rekap', $keep + ['export' => 'csv'])) ?>"><?= icon('download') ?>Export Excel (CSV)</a>
  </form>

  <div class="row-between">
    <div class="chips" aria-label="Penanda">
      <a class="badge<?= $f['flag'] ? '' : ' badge-ongoing' ?>" href="<?= e(url('/rekap', array_diff_key($keep, ['flag' => 1]) + ['view' => $tab])) ?>">Semua</a>
      <?php foreach ($FLAGS as $k => [$label]): ?>
        <a class="badge<?= $f['flag'] === $k ? ' badge-ongoing' : ($flagCounts[$k] && $k === 'no_rate' ? ' badge-err' : '') ?>" href="<?= e(url('/rekap', ['flag' => $k, 'view' => 'detail'] + $keep)) ?>"><?= e($label) ?> · <?= $flagCounts[$k] ?></a>
      <?php endforeach ?>
    </div>
    <?php if ($lockRow): ?>
      <form method="post" data-confirm="Buka kunci periode ini? Fee akan dihitung ulang dari tarif terbaru."><?= csrf_field() ?><input type="hidden" name="action" value="unlock"><input type="hidden" name="period" value="<?= e($period) ?>">
        <span class="badge badge-libur"><?= icon('key', 'icon icon-sm') ?>Dikunci <?= e($lockRow['name']) ?> · <?= e(fmt_datetime($lockRow['locked_at'])) ?></span> <button class="btn btn-sm btn-ghost">Buka kunci</button></form>
    <?php elseif ($canLock): ?>
      <form method="post" data-confirm="Kunci periode <?= e(period_label($period)) ?>? Fee dibekukan dan tutor tidak bisa lagi mengubah absen periode ini."><?= csrf_field() ?><input type="hidden" name="action" value="lock"><input type="hidden" name="period" value="<?= e($period) ?>">
        <button class="btn btn-primary"><?= icon('key') ?>Kunci periode</button></form>
    <?php else: ?>
      <span class="small muted">Periode bisa dikunci mulai <?= e(fmt_date(period_range($period)[1])) ?>.</span>
    <?php endif ?>
  </div>
</section>

<section class="grid-3">
  <div class="card kpi"><span class="kpi-label">Pertemuan</span><span class="kpi-value"><?= count($atts) ?></span></div>
  <div class="card kpi"><span class="kpi-label">Total fee<?= $lockRow ? ' (beku)' : '' ?></span><span class="kpi-value"><?= e($rp($total)) ?></span></div>
  <div class="card kpi"><span class="kpi-label">Tutor</span><span class="kpi-value"><?= count($summary) ?></span></div>
</section>

<section class="card">
  <nav class="tabs" aria-label="Tampilan">
    <a href="<?= e(url('/rekap', $keep)) ?>"<?= $tab === 'ringkasan' ? ' aria-current="page"' : '' ?>>Ringkasan per tutor</a>
    <a href="<?= e(url('/rekap', $keep + ['view' => 'detail'])) ?>"<?= $tab === 'detail' ? ' aria-current="page"' : '' ?>>Detail pertemuan</a>
  </nav>

  <?php if (!$atts): ?><p class="muted mt">Belum ada absen di periode ini<?= $f['flag'] || $f['tutor_id'] || $f['program_id'] || $f['q'] ? ' untuk filter ini' : '' ?>.</p>
  <?php elseif ($tab === 'ringkasan'): ?>
    <div class="table-wrap mt"><table class="table" data-no-paginate>
      <thead><tr><th>Tutor</th><th>Program</th><th class="num">Pertemuan</th><th class="num">Fee</th><th>Catatan</th></tr></thead>
      <tbody>
      <?php foreach ($summary as $tid => $t): $first = true; ?>
        <?php foreach ($t['programs'] as $code => $p): ?>
          <tr class="<?= $first ? 'rekap-tutor' : '' ?>">
            <td><?= $first ? '<a href="' . e(url('/rekap', ['tutor_id' => $tid, 'view' => 'detail'] + $keep)) . '"><strong>' . e($t['name']) . '</strong></a>' : '' ?></td>
            <td><?= e($code) ?></td><td class="num"><?= $p['n'] ?></td><td class="num"><?= e($rp($p['fee'])) ?></td>
            <td><?php if ($first): foreach ($t['status'] as $st => $n): if ($st !== 'paid'): ?><span class="badge <?= $PAYBADGE[$st] ?>"><?= e(PAY_LABEL[$st]) ?> · <?= $n ?></span> <?php endif; endforeach; endif ?></td>
          </tr>
        <?php $first = false; endforeach ?>
        <tr class="rekap-total"><td></td><td>Total <?= e($t['name']) ?></td><td class="num"><?= $t['n'] ?></td><td class="num"><?= e($rp($t['total'])) ?></td><td></td></tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  <?php else: ?>
    <div class="table-wrap mt"><table class="table">
      <thead><tr><th>Tanggal</th><th>Kelas</th><th class="num">Ke-</th><th>Tutor</th><th>Program</th><th>Status</th><th class="num">Fee</th><th>Diisi</th><?php if (!$lockRow): ?><th>Fee manual · alasan tidak dibayar</th><?php endif ?></tr></thead>
      <tbody>
      <?php foreach ($atts as $a): ?>
        <tr>
          <td class="nowrap"><?= e(fmt_date($a['date'])) ?></td>
          <td><a href="<?= e(url('/absen/' . $a['class_session_id'])) ?>"><?= e($a['class_name']) ?></a></td>
          <td class="num"><?= (int) $a['meeting_no'] ?></td>
          <td><?= e($a['tutor_name']) ?><?= $a['replaced_name'] ? '<br><span class="badge badge-pengganti">Gantikan ' . e($a['replaced_name']) . '</span>' : '' ?></td>
          <td class="small"><?= e($a['program_code']) ?></td>
          <td><span class="badge <?= $PAYBADGE[$a['pay_status']] ?>"<?= $a['unpaid_reason'] ? ' title="' . e($a['unpaid_reason']) . '"' : '' ?>><?= e(PAY_LABEL[$a['pay_status']]) ?></span>
            <?= $a['fee_override'] !== null ? '<span class="badge badge-pindah">Fee manual</span>' : '' ?><?= $a['is_late'] ? '<span class="badge badge-postpone">Telat</span>' : '' ?><?= $a['is_extra'] ? '<span class="badge badge-err">Di luar paket</span>' : '' ?></td>
          <td class="num"><?= e($rp($a['fee'])) ?></td>
          <td class="small nowrap"><?= e(fmt_datetime($a['created_at'])) ?></td>
          <?php if (!$lockRow): ?><td>
            <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="unpaid"><input type="hidden" name="attendance_id" value="<?= (int) $a['id'] ?>">
              <?php foreach ($keep + ['view' => 'detail'] as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endforeach ?>
              <input name="fee_override" inputmode="numeric" maxlength="12" size="8" aria-label="Fee manual" placeholder="Fee manual" value="<?= $a['fee_override'] === null ? '' : (int) $a['fee_override'] ?>">
              <input name="reason" maxlength="255" aria-label="Alasan tidak dibayar" placeholder="Alasan" value="<?= e($a['unpaid_reason'] ?? '') ?>"><button class="btn btn-sm">Simpan</button></form>
          </td><?php endif ?>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  <?php endif ?>
</section>
