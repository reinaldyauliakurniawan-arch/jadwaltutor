<?php
defined('APP') || exit;
$failed = $old['action'] ?? null;
$errFor = fn (array $actions) => in_array($failed, $actions, true) ? $errors : [];
$formErrors = $errFor($edit ? ['update', 'cancel', 'unpaid'] : ['sign']);
$editable = fn (array $a) => can_act_for_tutor($user, (int) $a['tutor_id']) && empty($locked[$a['period']]);
$short = fn (string $d) => date('j/n', strtotime($d));
$SYM = ['present' => '✓', 'permitted' => 'P', 'absent' => '–'];

// Nilai awal form: input yang gagal > pertemuan yang diubah > default (hari ini, semua hadir).
if ($failed && $formErrors) {
    $fDate = $old['date'];
    $fMaterial = $old['material'];
    $fStatus = $old['status'];
    $fGse = $old['gse'];
} elseif ($edit) {
    $fDate = $edit['date'];
    $fMaterial = $edit['material'] ?? '';
    $fStatus = array_map(fn ($m) => $m['status'], $marks[$edit['id']] ?? []);
    $fGse = array_map(fn ($m) => $m['gse'] ? '1' : '', $marks[$edit['id']] ?? []);
} else {
    $fDate = today();
    $fMaterial = '';
    $fStatus = [];
    $fGse = [];
}
$hasSameDayErr = (bool) field_errors($formErrors, 'same_day');

// Batas paket: nomor pertemuan pertama tiap paket.
$pkgStart = [];
$n = 1;
foreach ($packages as $i => $k) {
    $pkgStart[$n] = $i === 0 ? 'Paket awal' : 'Perpanjangan';
    $n += (int) $k['meetings'];
}
$cols = range($before + 1, max($before + 1, $lastCol));
?>
<p><a href="<?= e(url('/absen')) ?>">← Semua kelas</a></p>

<section class="card absen-head" aria-label="Data kelas">
  <dl class="absen-meta">
    <div><dt>Tutor</dt><dd><?= e($tutorNames ? implode(', ', $tutorNames) : '–') ?></dd></div>
    <div><dt>Kelas</dt><dd><?= e($class['type_label']) ?> · <?= e($class['program_code']) ?></dd></div>
    <div><dt>Jadwal</dt><dd><?php if (!$schedules): ?>–<?php endif ?><?php foreach ($schedules as $s): ?><span class="nowrap"><?= e($s['day'] . ' ' . $s['time_block'] . ' · ' . $s['room_name']) ?></span><br><?php endforeach ?></dd></div>
    <div><dt>Meetings</dt><dd><?= $total !== null ? (int) $total : '<span class="muted">paket belum diisi</span>' ?><?= $before ? ' <span class="muted small">(' . $before . ' sebelum aplikasi)</span>' : '' ?></dd></div>
    <div><dt>Sudah tanda tangan</dt><dd><?= count($atts) ?> pertemuan</dd></div>
  </dl>
  <?php if ($class['status'] !== 'active'): ?><p class="alert alert-info mt">Kelas ini sudah selesai.</p><?php endif ?>
</section>

<div class="absen-layout">
  <section class="card stack absen-form" id="form" aria-labelledby="form-h">
    <?php if ($edit): ?>
      <div class="row-between"><h2 id="form-h">Ubah pertemuan ke-<?= (int) $edit['meeting_no'] ?></h2><a class="btn btn-sm btn-ghost" href="<?= e(url('/absen/' . $class['id'])) ?>#form">Batal ubah</a></div>
      <p class="small muted">Ditandatangani <?= e($edit['tutor_name']) ?> · <?= e(fmt_datetime($edit['created_at'])) ?></p>
    <?php else: ?>
      <h2 id="form-h">Pertemuan ke-<?= (int) $nextNo ?><?= $total !== null && $nextNo > $total ? ' <span class="badge badge-postpone">Di luar paket</span>' : '' ?></h2>
    <?php endif ?>
    <?= error_summary($formErrors) ?>
    <form method="post" class="stack" data-dirty-guard>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $edit ? 'update' : 'sign' ?>">
      <?php if ($edit): ?><input type="hidden" name="attendance_id" value="<?= (int) $edit['id'] ?>"><?php endif ?>
      <?php if ($isAdmin && !$edit): ?>
        <div class="form-grid">
          <label class="field"><span>Tutor yang mengajar</span>
            <select name="tutor_id" required<?= invalid_attr($formErrors, 'tutor_id') ?>><option value="">Pilih tutor</option>
              <?php foreach ($tutors as $t): ?><option value="<?= (int) $t['id'] ?>"<?= selected($t['id'], $old['tutor_id'] ?? '') ?>><?= e($t['name']) ?></option><?php endforeach ?>
            </select><?= field_err($formErrors, 'tutor_id') ?></label>
          <label class="field"><span>Pertemuan ke- (opsional)</span><input type="number" name="meeting_no" min="<?= $before + 1 ?>" max="999" placeholder="<?= (int) $nextNo ?>" value="<?= e((string) ($old['meeting_no'] ?? '')) ?>"<?= invalid_attr($formErrors, 'meeting_no') ?>><?= field_err($formErrors, 'meeting_no') ?></label>
        </div>
      <?php endif ?>
      <label class="field"><span>Tanggal pertemuan</span><input type="date" name="date" required max="<?= e(today()) ?>" value="<?= e($fDate) ?>"<?= invalid_attr($formErrors, 'date') ?>><?= field_err($formErrors, 'date') ?></label>

      <fieldset class="att-students">
        <legend>Kehadiran siswa</legend>
        <?php if (!$roster): ?><p class="small muted">Kelas ini belum punya daftar siswa. Minta admin melengkapinya; tanda tangan tetap bisa disimpan.</p><?php endif ?>
        <?php foreach ($roster as $s): $sid = (int) $s['id']; $st = $fStatus[$sid] ?? 'present'; ?>
          <div class="att-row">
            <span class="att-name"><?= e($s['name']) ?></span>
            <div class="seg" role="radiogroup" aria-label="Kehadiran <?= e($s['name']) ?>">
              <?php foreach (ATT_STATUS as $v => $label): ?>
                <label><input type="radio" name="status[<?= $sid ?>]" value="<?= e($v) ?>"<?= checked($st === $v) ?>><span><?= e($label) ?></span></label>
              <?php endforeach ?>
            </div>
            <label class="check gse"><input type="checkbox" name="gse[<?= $sid ?>]" value="1"<?= checked(!empty($fGse[$sid])) ?>>GSE tercapai</label>
          </div>
        <?php endforeach ?>
        <?= field_err($formErrors, 'students') ?>
      </fieldset>

      <label class="field"><span>Materi</span><input name="material" maxlength="255" placeholder="mis. Unit 5" value="<?= e($fMaterial) ?>"<?= invalid_attr($formErrors, 'material') ?>><?= field_err($formErrors, 'material') ?></label>
      <?php if (!($edit && $isAdmin)): // admin mengubah status bayar lewat form "Simpan status bayar"
        $fUnpaid = $failed && $formErrors ? !empty($old['unpaid']) : ($edit && $edit['unpaid_reason'] !== null);
        $byAdmin = $edit && $edit['unpaid_reason'] !== null && $edit['unpaid_by_role'] === 'admin'; ?>
        <label class="check"><input type="checkbox" name="unpaid" value="1"<?= checked($fUnpaid) ?><?= $byAdmin ? ' disabled' : '' ?>>Pertemuan ini tidak dibayar</label>
        <?php if ($byAdmin): ?><input type="hidden" name="unpaid" value="1"><p class="small muted">Ditandai admin: <?= e($edit['unpaid_reason']) ?></p><?php endif ?>
        <?= field_err($formErrors, 'unpaid') ?>
      <?php endif ?>
      <?php if ($hasSameDayErr): ?><label class="check"><input type="checkbox" name="same_day" value="1">Memang 2 pertemuan di hari yang sama</label><?php endif ?>
      <div><button class="btn btn-primary"><?= icon('check') ?><?= $edit ? 'Simpan perubahan' : ($isAdmin ? 'Tanda tangan' : 'Tanda tangan sebagai ' . e($user['name'])) ?></button></div>
    </form>

    <?php if ($edit): ?>
      <form method="post" data-confirm="Batalkan tanda tangan pertemuan ke-<?= (int) $edit['meeting_no'] ?>? Data kehadiran pertemuan ini ikut terhapus.">
        <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="attendance_id" value="<?= (int) $edit['id'] ?>">
        <button class="btn btn-danger btn-sm"><?= icon('trash', 'icon icon-sm') ?>Batalkan tanda tangan</button>
      </form>
      <?php if ($isAdmin): ?>
        <form method="post" class="stack">
          <?= csrf_field() ?><input type="hidden" name="action" value="unpaid"><input type="hidden" name="attendance_id" value="<?= (int) $edit['id'] ?>">
          <label class="field"><span>Fee manual (kosongkan = pakai tarif)</span><input name="fee_override" inputmode="numeric" maxlength="12" placeholder="mis. 150000" value="<?= e($old['fee_override'] ?? ($edit['fee_override'] === null ? '' : (string) (int) $edit['fee_override'])) ?>"<?= invalid_attr($formErrors, 'fee_override') ?>></label>
          <label class="field"><span>Tidak dibayar? Tulis alasannya (kosongkan = dibayar)</span><input name="reason" maxlength="255" value="<?= e($old['reason'] ?? $edit['unpaid_reason'] ?? '') ?>"></label>
          <div><button class="btn btn-sm">Simpan status bayar</button></div>
        </form>
      <?php endif ?>
    <?php endif ?>
  </section>

  <section class="card absen-sheet" aria-labelledby="sheet-h">
    <div class="row-between"><h2 id="sheet-h">Lembar absen</h2><span class="small muted">✓ hadir · P izin · – absen · <span class="gse-dot" aria-hidden="true">G</span> GSE tercapai</span></div>
    <div class="grid-scroll mt">
      <table class="att-grid">
        <thead>
          <tr><th scope="col" class="att-first">Pertemuan</th>
            <?php if ($before): ?><th scope="col" class="att-before" title="Sebelum aplikasi dipakai">1–<?= $before ?></th><?php endif ?>
            <?php foreach ($cols as $k): ?><th scope="col" class="<?= isset($pkgStart[$k]) && $k > 1 ? 'pkg-start' : '' ?><?= $k === $nextNo && !$edit ? ' att-next' : '' ?>"<?= isset($pkgStart[$k]) ? ' title="' . e($pkgStart[$k]) . '"' : '' ?>><?= $k ?></th><?php endforeach ?>
          </tr>
          <tr><th scope="row" class="att-first">Tanggal</th>
            <?php if ($before): ?><td class="att-before"></td><?php endif ?>
            <?php foreach ($cols as $k): $a = $byNo[$k] ?? null; ?><td class="<?= isset($pkgStart[$k]) && $k > 1 ? 'pkg-start' : '' ?>"><?= $a ? e($short($a['date'])) : '' ?></td><?php endforeach ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($roster as $s): ?>
            <tr><th scope="row" class="att-first"><?= e($s['name']) ?></th>
              <?php if ($before): ?><td class="att-before"></td><?php endif ?>
              <?php foreach ($cols as $k): $a = $byNo[$k] ?? null; $m = $a ? ($marks[$a['id']][$s['id']] ?? null) : null; ?>
                <td class="att-cell <?= $m ? 'st-' . e($m['status']) : '' ?><?= isset($pkgStart[$k]) && $k > 1 ? ' pkg-start' : '' ?>"><?php if ($m): ?><span title="<?= e(ATT_STATUS[$m['status']]) ?>"><?= $SYM[$m['status']] ?></span><?= $m['gse'] ? '<span class="gse-dot" title="GSE tercapai">G</span>' : '' ?><?php endif ?></td>
              <?php endforeach ?>
            </tr>
          <?php endforeach ?>
          <tr class="att-material"><th scope="row" class="att-first">Materi</th>
            <?php if ($before): ?><td class="att-before"></td><?php endif ?>
            <?php foreach ($cols as $k): $a = $byNo[$k] ?? null; ?><td class="small<?= isset($pkgStart[$k]) && $k > 1 ? ' pkg-start' : '' ?>"><?= $a ? e($a['material'] ?? '') : '' ?></td><?php endforeach ?>
          </tr>
          <tr class="att-sign"><th scope="row" class="att-first">Teacher's sign</th>
            <?php if ($before): ?><td class="att-before small muted">sebelum aplikasi</td><?php endif ?>
            <?php foreach ($cols as $k): $a = $byNo[$k] ?? null; ?>
              <td class="<?= isset($pkgStart[$k]) && $k > 1 ? 'pkg-start' : '' ?>">
                <?php if ($a): ?>
                  <strong class="small"><?= e($a['tutor_name']) ?></strong>
                  <?= $a['replaced_name'] ? '<span class="badge badge-pengganti" title="Menggantikan ' . e($a['replaced_name']) . '">Pengganti</span>' : '' ?>
                  <?= $a['is_late'] ? '<span class="badge badge-postpone" title="Diisi lebih dari 1×24 jam setelah pertemuan">Telat</span>' : '' ?>
                  <?= $a['is_extra'] ? '<span class="badge badge-err">Di luar paket</span>' : '' ?>
                  <?= $a['unpaid_reason'] ? '<span class="badge" title="' . e($a['unpaid_reason']) . '">Tidak dibayar</span>' : '' ?>
                  <?= $isAdmin && $a['fee_override'] !== null ? '<span class="badge badge-pindah">Fee manual</span>' : '' ?>
                  <?php if ($editable($a)): ?><a class="small" href="<?= e(url('/absen/' . $class['id'], ['edit' => $a['id']])) ?>#form">Ubah</a><?php endif ?>
                <?php elseif ($k === $nextNo): ?>
                  <a class="small" href="#form">Isi</a>
                <?php endif ?>
              </td>
            <?php endforeach ?>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php if ($isAdmin): $pkErr = $errFor(['package', 'before']); ?>
<section class="card stack" aria-labelledby="pkg-h">
  <h2 id="pkg-h">Paket pertemuan (admin)</h2>
  <?= error_summary($pkErr) ?>
  <?php if ($packages): ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>#</th><th>Program</th><th class="num">Pertemuan</th><th>Catatan</th><th>Dibuat</th></tr></thead>
      <tbody><?php foreach ($packages as $i => $k): ?><tr><td><?= $i === 0 ? 'Paket awal' : 'Perpanjangan ' . $i ?></td><td><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="package_program"><input type="hidden" name="package_id" value="<?= (int) $k['id'] ?>">
            <select name="program_id" aria-label="Program paket <?= $i + 1 ?>"><?php foreach ($programs as $p): ?><option value="<?= (int) $p['id'] ?>"<?= selected($p['id'], $k['program_id']) ?>><?= e($p['name']) ?> (<?= e($p['code']) ?>)</option><?php endforeach ?></select>
            <button class="btn btn-sm">Ganti</button></form></td><td class="num"><?= (int) $k['meetings'] ?></td><td><?= e($k['notes'] ?? '') ?></td><td class="small"><?= e($k['creator_name']) ?> · <?= e(fmt_datetime($k['created_at'])) ?></td></tr><?php endforeach ?></tbody>
    </table></div>
  <?php else: ?><p class="muted">Belum ada paket. Isi paket awal supaya jumlah meetings dan program per pertemuan jelas.</p><?php endif ?>
  <div class="grid-2">
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="package">
      <h3 class="h2"><?= $packages ? 'Perpanjang paket' : 'Isi paket awal' ?></h3>
      <div class="form-grid">
        <label class="field"><span>Program</span><select name="program_id" required>
          <?php foreach ($programs as $p): ?><option value="<?= (int) $p['id'] ?>"<?= selected($p['id'], $old['program_id'] ?? $class['program_id']) ?>><?= e($p['name']) ?> (<?= e($p['code']) ?>)</option><?php endforeach ?>
        </select></label>
        <label class="field"><span>Tambah pertemuan</span><input type="number" name="meetings" min="1" max="500" required value="<?= e((string) ($old['meetings'] ?? '')) ?>"></label>
      </div>
      <label class="field"><span>Catatan (opsional)</span><input name="notes" maxlength="255" placeholder="mis. Prolong 8x, lunas 3 Des" value="<?= e($old['notes'] ?? '') ?>"></label>
      <div><button class="btn btn-primary"><?= icon('plus') ?><?= $packages ? 'Perpanjang' : 'Simpan paket awal' ?></button></div>
    </form>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="before">
      <h3 class="h2">Pertemuan sebelum aplikasi</h3>
      <p class="small muted">Jumlah pertemuan yang sudah berlangsung sebelum absen pindah ke aplikasi. Tanda tangan berikutnya mulai dari angka ini + 1.</p>
      <label class="field"><span>Jumlah</span><input type="number" name="meetings_before" min="0" max="500" required value="<?= $before ?>"></label>
      <div><button class="btn">Simpan</button></div>
    </form>
  </div>
</section>
<?php endif ?>
