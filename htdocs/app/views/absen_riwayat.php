<?php
defined('APP') || exit;
$rp = fn (float $v) => 'Rp' . fmt_num($v, 0);
$PAYBADGE = ['paid' => 'badge-attend', 'salaried' => 'badge-pindah', 'unpaid' => '', 'no_rate' => 'badge-err', 'external' => ''];
?>
<p><a href="<?= e(url('/absen')) ?>">← Absen</a></p>
<section class="card stack">
  <form method="get" class="filters">
    <label class="field"><span>Periode gaji</span><select name="period" data-autosubmit>
      <?php foreach ($periods as $p): ?><option value="<?= e($p) ?>"<?= selected($p, $period) ?>><?= e(period_label($p)) ?></option><?php endforeach ?>
    </select></label>
  </form>
  <p class="small muted"><?= $locked ? 'Periode ini sudah dikunci admin; angka di bawah final.' : 'Periode masih berjalan; angka bisa berubah kalau ada koreksi atau perubahan tarif.' ?> Ada yang tidak sesuai? Hubungi admin.</p>
  <div class="grid-3">
    <div class="kpi"><span class="kpi-label">Pertemuan</span><span class="kpi-value"><?= count($atts) ?></span></div>
    <div class="kpi"><span class="kpi-label">Total fee</span><span class="kpi-value"><?= e($rp(array_sum(array_column($atts, 'fee')))) ?></span></div>
  </div>
</section>
<section class="card">
  <?php if (!$atts): ?><p class="muted">Belum ada absen di periode ini.</p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Tanggal</th><th>Kelas</th><th class="num">Ke-</th><th>Program</th><th>Status</th><th class="num">Fee</th></tr></thead>
    <tbody><?php foreach ($atts as $a): ?>
      <tr>
        <td class="nowrap"><?= e(fmt_date($a['date'])) ?></td>
        <td><a href="<?= e(url('/absen/' . $a['class_session_id'])) ?>"><?= e($a['class_name']) ?></a><?= $a['replaced_name'] ? ' <span class="badge badge-pengganti">Gantikan ' . e($a['replaced_name']) . '</span>' : '' ?></td>
        <td class="num"><?= (int) $a['meeting_no'] ?></td>
        <td class="small"><?= e($a['program_code']) ?></td>
        <td><span class="badge <?= $PAYBADGE[$a['pay_status']] ?>"><?= e(PAY_LABEL[$a['pay_status']]) ?></span><?= $a['unpaid_reason'] ? ' <span class="small muted">' . e($a['unpaid_reason']) . '</span>' : '' ?><?= $a['is_late'] ? ' <span class="badge badge-postpone">Telat</span>' : '' ?></td>
        <td class="num"><?= e($rp($a['fee'])) ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>
