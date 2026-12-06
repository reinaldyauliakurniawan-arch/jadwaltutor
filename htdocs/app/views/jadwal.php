<?php
defined('APP') || exit;
const STATUS_LABEL = MEETING_STATUS;
$isAdmin = $user['role'] === 'admin';
$rooms = rows('SELECT id, name FROM classrooms WHERE is_active = 1 ORDER BY name');
$hidden = '<input type="hidden" name="week" value="' . e($week) . '"><input type="hidden" name="tutor" value="' . (int) $tutorId . '">';

/** Kolom pengganti (tanggal, slot, ruangan) dipakai dua dialog. */
$repFields = function (string $prefix) use ($slots, $rooms) {
    ob_start(); ?>
    <div class="form-grid">
      <label class="field"><span>Tanggal pengganti</span><input type="date" name="rep_date"<?= is_admin() ? '' : ' min="' . e(today()) . '"' ?> required></label>
      <label class="field"><span>Slot</span><select name="rep_time_block" required><option value="">Pilih slot</option><?php foreach ($slots as $s): ?><option><?= e($s['time_block']) ?></option><?php endforeach ?></select></label>
      <label class="field"><span>Ruangan (yang lolos validasi)</span><select name="rep_classroom_id" required><?php foreach ($rooms as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach ?></select></label>
    </div>
    <p class="small muted" data-room-hint aria-live="polite"></p>
    <?php return ob_get_clean();
};
?>
<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><strong>Tidak tersimpan:</strong><ul><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach ?></ul></div>
<?php endif ?>

<div class="card row-between">
  <nav class="row" aria-label="Navigasi minggu">
    <a class="btn" href="<?= e(url('/jadwal', ['week' => add_days($week, -7), 'tutor' => $isAdmin ? $tutorId : null])) ?>"><?= icon('chevron-left') ?><span>Sebelumnya</span></a>
    <a class="btn" href="<?= e(url('/jadwal', ['tutor' => $isAdmin ? $tutorId : null])) ?>">Minggu ini</a>
    <a class="btn" href="<?= e(url('/jadwal', ['week' => add_days($week, 7), 'tutor' => $isAdmin ? $tutorId : null])) ?>"><span>Berikutnya</span><?= icon('chevron-right') ?></a>
  </nav>
  <strong><?= e(fmt_date($week)) ?> – <?= e(fmt_date(add_days($week, 6))) ?></strong>
  <?php if ($isAdmin): ?>
    <form method="get" class="row">
      <input type="hidden" name="week" value="<?= e($week) ?>">
      <label class="field field-inline"><span>Tutor</span>
        <select name="tutor" data-autosubmit><?php foreach ($tutors as $t): ?><option value="<?= (int) $t['id'] ?>"<?= selected($t['id'], $tutorId) ?>><?= e($t['name']) ?><?= $t['status'] !== 'active' ? ' (nonaktif)' : '' ?></option><?php endforeach ?></select>
      </label>
      <button class="btn">Tampilkan</button>
    </form>
  <?php endif ?>
</div>

<?php if ($postpones): ?>
<section class="card" aria-labelledby="pp-title">
  <h2 class="h2" id="pp-title">Postpone belum dijadwalkan ulang</h2>
  <div class="table-wrap mt">
    <table class="table">
      <thead><tr><th>Pertemuan asli</th><th>Ruangan</th><th>Alasan</th><th><span class="sr-only">Aksi</span></th></tr></thead>
      <tbody>
      <?php foreach ($postpones as $p): $info = schedule_info((int) $p['schedule_id']); ?>
        <tr>
          <td><?= e(fmt_date($p['date'])) ?> <?= e($p['time_block']) ?> · <?= e($info['class_name'] ?? '') ?></td>
          <td><?= e($p['room_name']) ?></td>
          <td><?= e($p['notes']) ?></td>
          <td><button type="button" class="btn btn-sm btn-primary" data-dialog="rep-dialog" data-fill="<?= e(js_json(['skip_id' => $p['id'], 'tutor_id' => $p['tutor_id'], 'rep_label' => fmt_date($p['date']) . ' ' . $p['time_block'] . ' · ' . ($info['class_name'] ?? '')])) ?>">Jadwalkan ulang</button></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif ?>

<?= status_legend() ?>
<div class="week-grid">
<?php for ($i = 0; $i < 7; $i++): $d = add_days($week, $i); $items = $byDate[$d] ?? []; ?>
  <section class="card day-card<?= $d === today() ? ' today' : '' ?>" aria-labelledby="day-<?= $i ?>">
    <h2 id="day-<?= $i ?>" class="day-<?= $i + 1 ?>"><?= e(DAYS[$i]) ?> · <?= e(fmt_date($d)) ?></h2>
    <?php if (!$items): ?><p class="meeting muted">Tidak ada kelas</p><?php endif ?>
    <?php foreach ($items as $m):
        $s = $m['schedule'] ?? [];
        $b = $m['booking'] ?? [];
        $src = $s ?: $b;
        $past = slot_past($m['date'], $m['time_block']);
        $canAct = $isAdmin || !$past;
    ?>
      <article class="meeting">
        <div class="row-between"><span class="slot num"><?= e($m['time_block']) ?></span><?= status_badge($m['status']) ?></div>
        <?php if ($m['kind'] === 'booking'): ?>
          <span>Booking Ruang <?= e($b['room_name']) ?></span>
          <?php if ($b['notes']): ?><span class="muted">Catatan: <?= e($b['notes']) ?></span><?php endif ?>
          <?= needs_badge($b['needs'] ?? null) ?>
        <?php else: ?>
          <span><strong><?= e($src['class_name']) ?></strong> <span class="badge"><?= e(cell_code($src)) ?></span></span>
          <span>Siswa: <?= e($src['students'] ?? '-') ?></span>
          <span>Ruang: <?= e($m['kind'] === 'regular' ? $s['room_name'] : $b['room_name']) ?></span>
          <?= needs_badge($m['confirmation']['needs'] ?? ($b['needs'] ?? null)) ?>
          <?php if ($m['status'] === 'skip' && !$past): ?><span class="small muted">Belum dikonfirmasi; ruangannya bisa dibooking orang lain.</span><?php endif ?>
          <?php if ($m['skip']): ?><span class="muted">Keterangan: <?= e($m['skip']['notes']) ?><?= $m['skip']['replacement_id'] ? '' : ($m['status'] === 'postpone' ? ' · belum dijadwalkan ulang' : '') ?></span><?php endif ?>
          <?php if ($m['kind'] === 'replacement'): ?><span class="muted">Pengganti pertemuan <?= e(fmt_date($b['skip_date'])) ?> <?= e($b['skip_time_block']) ?></span><?php endif ?>
        <?php endif ?>
        <?php if ($canAct): ?>
          <div class="actions">
            <?php if ($m['kind'] === 'regular' && !$m['skip']):
                $label = $s['class_name'] . ' · ' . fmt_date($m['date']) . ' ' . $m['time_block'];
            ?>
              <?php if ($m['status'] === 'skip'): ?>
                <button type="button" class="btn btn-sm btn-primary" data-dialog="attend-dialog" data-fill="<?= e(js_json(['schedule_id' => $s['id'], 'date' => $m['date'], 'attend_label' => $label, 'needs' => ''])) ?>"><?= icon('check', 'icon icon-sm') ?>Attend</button>
              <?php else: ?>
                <button type="button" class="btn btn-sm" data-dialog="attend-dialog" data-fill="<?= e(js_json(['schedule_id' => $s['id'], 'date' => $m['date'], 'attend_label' => $label, 'needs' => $m['confirmation']['needs'] ?? ''])) ?>">Ubah kebutuhan</button>
                <form method="post" data-confirm="Kembalikan ke Skip? Ruangannya jadi bisa dibooking orang lain.">
                  <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="unattend"><input type="hidden" name="schedule_id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="date" value="<?= e($m['date']) ?>">
                  <button class="btn btn-sm">Skip</button>
                </form>
              <?php endif ?>
              <button type="button" class="btn btn-sm" data-dialog="skip-dialog" data-fill="<?= e(js_json(['schedule_id' => $s['id'], 'date' => $m['date'], 'skip_kind' => 'libur', 'tutor_id' => $s['tutor_id'], 'skip_label' => $s['class_name'] . ' · ' . fmt_date($m['date']) . ' ' . $m['time_block']])) ?>">Libur</button>
              <button type="button" class="btn btn-sm" data-dialog="skip-dialog" data-fill="<?= e(js_json(['schedule_id' => $s['id'], 'date' => $m['date'], 'skip_kind' => 'postpone', 'tutor_id' => $s['tutor_id'], 'skip_label' => $s['class_name'] . ' · ' . fmt_date($m['date']) . ' ' . $m['time_block']])) ?>">Postpone</button>
            <?php elseif ($m['skip'] && ($isAdmin || (int) $m['skip']['created_by'] === $user['id'])): ?>
              <?php if ($m['status'] === 'postpone' && !$m['skip']['replacement_id']): ?>
                <button type="button" class="btn btn-sm btn-primary" data-dialog="rep-dialog" data-fill="<?= e(js_json(['skip_id' => $m['skip']['id'], 'tutor_id' => $m['skip']['tutor_id'], 'rep_label' => fmt_date($m['date']) . ' ' . $m['time_block'] . ' · ' . $s['class_name']])) ?>">Jadwalkan ulang</button>
              <?php endif ?>
              <form method="post" data-confirm="Batalkan <?= e(STATUS_LABEL[$m['status']]) ?> ini<?= $m['skip']['replacement_id'] ? ' beserta pertemuan penggantinya' : '' ?>?">
                <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="booking_id" value="<?= (int) $m['skip']['id'] ?>">
                <button class="btn btn-sm btn-danger">Batalkan <?= e(STATUS_LABEL[$m['status']]) ?></button>
              </form>
            <?php elseif ($b && ($isAdmin || (int) $b['tutor_id'] === $user['tutor_id'])): ?>
              <form method="post" data-confirm="Batalkan <?= $m['kind'] === 'booking' ? 'booking' : 'pertemuan pengganti' ?> ini?">
                <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                <button class="btn btn-sm btn-danger">Batalkan</button>
              </form>
            <?php endif ?>
          </div>
        <?php endif ?>
      </article>
    <?php endforeach ?>
  </section>
<?php endfor ?>
</div>

<dialog id="attend-dialog" aria-labelledby="attend-title">
  <form method="post" class="dialog-body">
    <?= csrf_field() ?><?= $hidden ?>
    <input type="hidden" name="action" value="attend"><input type="hidden" name="schedule_id"><input type="hidden" name="date">
    <h2 id="attend-title">Konfirmasi Attend</h2>
    <p class="muted" data-text="attend_label"></p>
    <p class="small muted">Kelas dikonfirmasi masuk, jadi ruangannya terkunci untuk kelas ini.</p>
    <?= needs_inputs('attend-needs') ?>
    <div class="dialog-actions"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Konfirmasi Attend</button></div>
  </form>
</dialog>

<dialog id="skip-dialog" aria-labelledby="skip-title">
  <form method="post" class="dialog-body" data-room-options>
    <?= csrf_field() ?><?= $hidden ?>
    <input type="hidden" name="action" value="skip"><input type="hidden" name="schedule_id"><input type="hidden" name="date"><input type="hidden" name="tutor_id">
    <h2 id="skip-title">Libur / Postpone</h2>
    <p class="muted" data-text="skip_label"></p>
    <label class="field"><span>Jenis</span><select name="skip_kind"><option value="libur">Libur</option><option value="postpone">Postpone</option></select></label>
    <label class="field"><span>Alasan (wajib)</span><textarea name="notes" required maxlength="255"></textarea></label>
    <label class="check"><input type="checkbox" name="with_replacement" value="1" data-toggle-target="skip-rep"> Postpone: langsung isi pertemuan pengganti</label>
    <div id="skip-rep"><?= $repFields('skip') ?></div>
    <div class="dialog-actions"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan</button></div>
  </form>
</dialog>

<dialog id="rep-dialog" aria-labelledby="rep-title">
  <form method="post" class="dialog-body" data-room-options>
    <?= csrf_field() ?><?= $hidden ?>
    <input type="hidden" name="action" value="replacement"><input type="hidden" name="skip_id"><input type="hidden" name="tutor_id"><input type="hidden" name="with_replacement" value="1">
    <h2 id="rep-title">Jadwalkan ulang</h2>
    <p class="muted">Pertemuan asli: <span data-text="rep_label"></span></p>
    <?= $repFields('rep') ?>
    <div class="dialog-actions"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan</button></div>
  </form>
</dialog>
