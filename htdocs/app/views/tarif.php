<?php
defined('APP') || exit;
$rp = fn (float $v) => 'Rp' . fmt_num($v, 0);
$payLabel = fn (array $t) => pay_type_badge($t['pay_type'])
    . ($t['salaried_since'] ? ' <span class="small muted">sejak ' . e(fmt_date($t['salaried_since'])) . '</span>' : '') . ($t['salaried_until'] ? ' <span class="small muted">s.d. ' . e(fmt_date($t['salaried_until'])) . '</span>' : '');
?>
<?php if (!$tutor): ?>
<p class="page-intro muted">Tarif berlaku per tutor per program mulai tanggal tertentu. Fee tiap pertemuan memakai tarif yang berlaku pada <strong>tanggal pertemuan</strong>. Periode yang sudah dikunci tidak ikut berubah.</p>
<section class="card">
  <div class="card-head"><h2>Tutor</h2><input type="search" placeholder="Cari tutor" aria-label="Cari tutor" data-filter-table="tarif-tutors"></div>
  <div class="table-wrap mt"><table class="table" id="tarif-tutors">
    <thead><tr><th>Nama</th><th>Jenis tutor</th><th class="num">Program bertarif</th><th></th></tr></thead>
    <tbody><?php foreach ($tutors as $t): ?>
      <tr data-name="<?= e(mb_strtolower($t['name'])) ?>" class="<?= $t['status'] === 'active' ? '' : 'inactive' ?>">
        <td><?= e($t['name']) ?><?= $t['status'] === 'active' ? '' : ' <span class="badge">Nonaktif</span>' ?></td>
        <td><?= $payLabel($t) ?></td>
        <td class="num"><?= (int) $t['rate_count'] ?: '<span class="badge badge-err">0</span>' ?></td>
        <td><a class="btn btn-sm" href="<?= e(url('/tarif', ['tutor_id' => $t['id']])) ?>"><?= icon('pencil', 'icon icon-sm') ?>Atur</a></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
</section>
<?php else: ?>
<p><a href="<?= e(url('/tarif')) ?>">← Semua tutor</a></p>

<?php if ($pending): ?>
<section class="card stack alert alert-warn" role="alert">
  <h2>Konfirmasi perubahan tarif</h2>
  <p>Tarif <strong><?= e($programNames[$pending['program_id']] ?? '') ?></strong> menjadi <strong><?= e($rp((float) str_replace(['.', ' ', 'Rp'], '', $pending['rate']))) ?></strong> berlaku <?= e(fmt_date($pending['valid_from'])) ?>
    akan mengubah <strong><?= (int) $pending['n'] ?> pertemuan</strong> di periode yang belum dikunci, total <?= $pending['delta'] >= 0 ? 'naik' : 'turun' ?> <strong><?= e($rp(abs($pending['delta']))) ?></strong>.</p>
  <form method="post" class="row"><?= csrf_field() ?>
    <?php foreach (['action' => 'rate', 'tutor_id' => $tutor['id'], 'program_id' => $pending['program_id'], 'rate' => $pending['rate'], 'valid_from' => $pending['valid_from'], 'confirm' => '1'] as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endforeach ?>
    <button class="btn btn-primary">Ya, simpan</button> <a class="btn" href="<?= e(url('/tarif', ['tutor_id' => $tutor['id']])) ?>">Batal</a>
  </form>
</section>
<?php endif ?>

<section class="card stack" aria-labelledby="pay-h">
  <h2 id="pay-h">Jenis tutor</h2>
  <p class="small muted">Freelance dibayar per pertemuan sesuai tarif di bawah. Tutor gaji tetap tetap absen seperti biasa; pertemuannya tercatat di rekap dengan fee 0 (gaji bulanan dihitung di luar aplikasi). Tutor tamu tidak perlu mengisi availability dan tidak masuk okupansi; fee-nya diisi manual per pertemuan di Rekap gaji → Detail (kalau ada tarif, tarif dipakai selama fee manual kosong).</p>
  <form method="post" class="filters"><?= csrf_field() ?><input type="hidden" name="action" value="pay_type"><input type="hidden" name="tutor_id" value="<?= (int) $tutor['id'] ?>">
    <label class="field"><span>Jenis</span><select name="pay_type"><option value="per_meeting"<?= selected('per_meeting', $tutor['pay_type']) ?>>Freelance (per pertemuan)</option><option value="salaried"<?= selected('salaried', $tutor['pay_type']) ?>>Gaji tetap</option><option value="guest"<?= selected('guest', $tutor['pay_type']) ?>>Tutor tamu</option></select></label>
    <label class="field"><span>Gaji tetap sejak (opsional)</span><input type="date" name="salaried_since" value="<?= e($tutor['salaried_since'] ?? '') ?>"></label>
    <label class="field"><span>Sampai (opsional)</span><input type="date" name="salaried_until" value="<?= e($tutor['salaried_until'] ?? '') ?>"></label>
    <button class="btn btn-primary">Simpan</button>
  </form>
</section>

<section class="card" aria-labelledby="rate-h">
  <div class="card-head"><h2 id="rate-h">Tarif per program</h2><input type="search" placeholder="Cari program" aria-label="Cari program" data-filter-table="rate-table"></div>
  <p class="small muted mt">Ubah tarif = isi tarif baru + tanggal mulai berlaku. Pertemuan sebelum tanggal itu tetap memakai tarif lama.</p>
  <div class="table-wrap mt"><table class="table" id="rate-table">
    <thead><tr><th>Program</th><th class="num">Tarif berlaku</th><th>Sejak</th><th>Tarif baru</th></tr></thead>
    <tbody><?php foreach ($programs as $p): ?>
      <tr data-name="<?= e(mb_strtolower($p['name'] . ' ' . $p['code'])) ?>" class="<?= $p['is_active'] ? '' : 'inactive' ?>">
        <td><?= e($p['name']) ?> <span class="muted small"><?= e($p['code']) ?></span></td>
        <td class="num"><?= $p['current'] ? e($rp((float) $p['current']['rate'])) : '<span class="badge badge-err">Belum diisi</span>' ?>
          <?= $p['next'] ? '<br><span class="small muted">→ ' . e($rp((float) $p['next']['rate'])) . ' mulai ' . e(fmt_date($p['next']['valid_from'])) . '</span>' : '' ?></td>
        <td class="small nowrap"><?= $p['current'] ? e(fmt_date($p['current']['valid_from'])) : '' ?></td>
        <td>
          <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="rate"><input type="hidden" name="tutor_id" value="<?= (int) $tutor['id'] ?>"><input type="hidden" name="program_id" value="<?= (int) $p['id'] ?>">
            <input name="rate" inputmode="numeric" required size="9" placeholder="60000" aria-label="Tarif baru <?= e($p['name']) ?>">
            <input type="date" name="valid_from" required value="<?= e($p['current'] ? today() : '2020-01-01') ?>" aria-label="Berlaku mulai">
            <button class="btn btn-sm">Simpan</button>
          </form>
        </td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
</section>

<section class="card" aria-labelledby="hist-h">
  <h2 id="hist-h">Riwayat perubahan tarif</h2>
  <?php if (!$history): ?><p class="muted mt">Belum ada.</p><?php else: ?>
  <div class="table-wrap mt"><table class="table">
    <thead><tr><th>Program</th><th class="num">Tarif</th><th>Berlaku mulai</th><th>Diubah</th></tr></thead>
    <tbody><?php foreach ($history as $h): ?><tr><td><?= e($h['code']) ?></td><td class="num"><?= e($rp((float) $h['rate'])) ?></td><td><?= e(fmt_date($h['valid_from'])) ?></td><td class="small"><?= e($h['creator'] ?? 'Impor') ?> · <?= e(fmt_datetime($h['created_at'])) ?></td></tr><?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>
<?php endif ?>
