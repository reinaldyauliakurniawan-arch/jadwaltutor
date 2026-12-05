<?php
defined('APP') || exit;
$isAdmin = $user['role'] === 'admin';
$hiddenDate = '<input type="hidden" name="date" value="' . e($date) . '">';
$typeLabel = array_column(class_types(), 'label', 'code');
// Kebutuhan hari ini: pertemuan Attend + booking yang mencatat kebutuhan.
$needsList = [];
foreach ($grid as $byTb) {
    foreach ($byTb as $items) {
        foreach ($items as $m) {
            $needs = $m['confirmation']['needs'] ?? ($m['booking']['needs'] ?? null);
            if ($needs) {
                $src = $m['schedule'] ?? $m['booking'];
                $needsList[] = ['tb' => $m['time_block'], 'room' => $src['room_name'], 'who' => ($m['kind'] === 'booking' ? 'Booking' : cell_code($src)) . ' · ' . ($src['tutor_name'] ?? $src['creator_name'] ?? ''), 'needs' => $needs];
            }
        }
    }
}
usort($needsList, fn ($a, $b) => [$a['tb'], $a['room']] <=> [$b['tb'], $b['room']]);
$bookBtn = fn (array $r, string $tb, string $text) => '<button type="button" class="btn btn-sm btn-ghost" data-dialog="book-dialog" data-fill="' . e(js_json(['classroom_id' => $r['id'], 'time_block' => $tb, 'book_label' => $r['name'] . ' · ' . fmt_date($date) . ' ' . $tb])) . '">' . icon('plus', 'icon icon-sm') . e($text) . '</button>';
?>
<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><strong>Tidak tersimpan:</strong><ul><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach ?></ul></div>
<?php endif ?>

<div class="card row-between">
  <nav class="row" aria-label="Navigasi tanggal">
    <a class="btn" href="<?= e(url('/ruangan', ['date' => add_days($date, -7)])) ?>" aria-label="Minggu sebelumnya"><?= icon('chevron-left') ?><?= icon('chevron-left') ?></a>
    <a class="btn" href="<?= e(url('/ruangan', ['date' => add_days($date, -1)])) ?>" aria-label="Hari sebelumnya"><?= icon('chevron-left') ?></a>
    <a class="btn" href="<?= e(url('/ruangan')) ?>">Hari ini</a>
    <a class="btn" href="<?= e(url('/ruangan', ['date' => add_days($date, 1)])) ?>" aria-label="Hari berikutnya"><?= icon('chevron-right') ?></a>
    <a class="btn" href="<?= e(url('/ruangan', ['date' => add_days($date, 7)])) ?>" aria-label="Minggu berikutnya"><?= icon('chevron-right') ?><?= icon('chevron-right') ?></a>
  </nav>
  <strong class="row"><?= icon('calendar') ?><?= e(fmt_date($date)) ?></strong>
  <form method="get" class="row">
    <label class="field"><span>Pilih tanggal</span><input type="date" name="date" value="<?= e($date) ?>"></label>
    <button class="btn">Tampilkan</button>
  </form>
</div>

<section class="card room-toolbar" aria-label="Filter ruangan">
  <nav class="room-pills" aria-label="Lompat ke ruangan">
    <?php foreach ($rooms as $r): ?><a href="#room-<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a><?php endforeach ?>
  </nav>
  <input type="search" class="room-search" placeholder="Cari tutor, siswa, atau kelas" aria-label="Cari tutor, siswa, atau kelas" data-filter-table="room-list">
  <?= status_legend() ?>
</section>

<div id="room-list" class="room-list">
<?php foreach ($rooms as $i => $r):
    $used = count(array_filter($slots, fn ($s) => !empty($grid[$r['id']][$s['time_block']])));
?>
  <section class="room-card" id="room-<?= (int) $r['id'] ?>" aria-labelledby="room-h-<?= (int) $r['id'] ?>" data-room-card>
    <header class="room-head">
      <span class="room-no">Ruang <?= $i + 1 ?></span>
      <h2 id="room-h-<?= (int) $r['id'] ?>"><?= e($r['name']) ?></h2>
      <span class="room-kind"><?= e(ROOM_KINDS[$r['kind']]) ?><?= $r['capacity'] ? ' · ' . (int) $r['capacity'] . ' orang' : '' ?></span>
      <span class="room-sum"><?= $used ?> slot terisi · <?= count($slots) - $used ?> kosong</span>
    </header>
    <div class="table-wrap">
      <table class="table room-table">
        <colgroup><col class="c-time"><col class="c-tutor"><col class="c-siswa"><col class="c-kelas"><col class="c-status"><col><col class="c-aksi"></colgroup>
        <thead><tr><th scope="col">Jam</th><th scope="col">Tutor</th><th scope="col">Siswa</th><th scope="col">Kelas</th><th scope="col">Status</th><th scope="col">Kebutuhan</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
        <tbody>
        <?php foreach ($slots as $s):
            $tb = $s['time_block'];
            $items = $grid[$r['id']][$tb] ?? [];
            $past = slot_past($date, $tb);
            $hasTemp = (bool) array_filter($items, fn ($m) => $m['booking'] !== null);
            // Hanya pertemuan Attend yang mengunci ruangan fisik; Skip boleh dibooking orang lain.
            $locked = $r['kind'] === 'physical' && array_filter($items, fn ($m) => $m['status'] === 'attend');
            $bookable = !$past && !$hasTemp && !$locked;
            $time = '<td class="nowrap room-time">' . e($tb) . ($s['is_standard'] ? '' : '<br><span class="small muted">Sesi Tambahan</span>') . '</td>';
        ?>
          <?php foreach ($items as $k => $m): $src = $m['schedule'] ?? $m['booking']; ?>
            <?php if ($m['kind'] === 'regular'):
                $mine = $isAdmin || (int) $src['tutor_id'] === $user['tutor_id'];
                $label = $src['class_name'] . ' · ' . fmt_date($date) . ' ' . $tb;
            ?>
              <tr class="row-<?= e($m['status']) ?><?= $past ? ' past' : '' ?>" data-name="<?= e(strtolower($src['tutor_name'] . ' ' . $src['students'] . ' ' . cell_code($src) . ' ' . $src['class_name'])) ?>">
                <?= $time ?>
                <td class="strong"><?= e($src['tutor_name']) ?></td>
                <td><?= e($src['students'] ?: '-') ?></td>
                <td><strong><?= e(cell_code($src)) ?></strong><br><span class="small muted"><?= e($typeLabel[$src['type_code']] ?? $src['type_code']) ?></span></td>
                <td><?= status_badge($m['status']) ?></td>
                <td><?= needs_badge($m['confirmation']['needs'] ?? null) ?: '<span class="muted">-</span>' ?></td>
                <td class="room-actions">
                  <?php if ($mine && ($isAdmin || !$past) && in_array($m['status'], ['skip', 'attend'], true)): ?>
                    <?php if ($m['status'] === 'skip'): ?>
                      <button type="button" class="btn btn-sm" data-dialog="attend-dialog" data-fill="<?= e(js_json(['schedule_id' => $src['id'], 'attend_label' => $label, 'needs' => ''])) ?>"><?= icon('check', 'icon icon-sm') ?>Attend</button>
                    <?php else: ?>
                      <button type="button" class="btn btn-sm" data-dialog="attend-dialog" data-fill="<?= e(js_json(['schedule_id' => $src['id'], 'attend_label' => $label, 'needs' => $m['confirmation']['needs'] ?? ''])) ?>" aria-label="Ubah kebutuhan <?= e($label) ?>"><?= icon('pencil', 'icon icon-sm') ?></button>
                      <form method="post" data-confirm="Kembalikan <?= e($label) ?> ke Skip? Ruangannya jadi bisa dibooking orang lain.">
                        <?= csrf_field() ?><?= $hiddenDate ?><input type="hidden" name="action" value="unattend"><input type="hidden" name="schedule_id" value="<?= (int) $src['id'] ?>">
                        <button class="btn btn-sm">Skip</button>
                      </form>
                    <?php endif ?>
                  <?php endif ?>
                  <?= $bookable && $k === array_key_last($items) ? $bookBtn($r, $tb, 'Booking') : '' ?>
                </td>
              </tr>
            <?php else: $b = $m['booking']; $isBooking = $m['kind'] === 'booking'; ?>
              <tr class="row-<?= e($m['status']) ?><?= $past ? ' past' : '' ?>" data-name="<?= e(strtolower(($b['tutor_name'] ?? '') . ' ' . $b['creator_name'] . ' ' . ($b['students'] ?? '') . ' ' . ($b['notes'] ?? '') . ($isBooking ? '' : ' ' . cell_code($b)))) ?>">
                <?= $time ?>
                <td class="strong"><?= e($b['tutor_name'] ?? $b['creator_name']) ?><?php if ($isBooking): ?><br><span class="small muted">dibooking <?= e($b['creator_name']) ?></span><?php endif ?></td>
                <td><?= $isBooking ? ($b['notes'] ? e($b['notes']) : '<span class="muted">-</span>') : e($b['students'] ?: '-') ?></td>
                <td><?php if ($isBooking): ?><span class="muted">Booking</span><?php else: ?><strong><?= e(cell_code($b)) ?></strong><br><span class="small muted"><?= e($typeLabel[$b['type_code']] ?? $b['type_code']) ?></span><?php endif ?></td>
                <td><?= status_badge($m['status']) ?></td>
                <td><?= needs_badge($b['needs'] ?? null) ?: '<span class="muted">-</span>' ?></td>
                <td class="room-actions">
                  <?php if (!$past && ($isAdmin || ($b['tutor_id'] !== null && (int) $b['tutor_id'] === $user['tutor_id']))): ?>
                    <form method="post" data-confirm="Batalkan booking <?= e($r['name'] . ' ' . $tb) ?>?">
                      <?= csrf_field() ?><?= $hiddenDate ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                      <button class="btn btn-sm btn-danger">Batalkan</button>
                    </form>
                  <?php endif ?>
                </td>
              </tr>
            <?php endif ?>
          <?php endforeach ?>
          <?php if (!$items): ?>
            <tr class="row-empty<?= $past ? ' past' : '' ?>" data-name="">
              <?= $time ?>
              <td colspan="5" class="muted"><?= $past ? 'Sudah lewat' : 'Kosong' ?></td>
              <td class="room-actions"><?= $bookable ? $bookBtn($r, $tb, 'Booking') : '' ?></td>
            </tr>
          <?php endif ?>
        <?php endforeach ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endforeach ?>
<p class="empty" data-room-none hidden>Tidak ada jadwal yang cocok dengan pencarian.</p>
</div>

<section class="card" aria-labelledby="needs-h">
  <h2 id="needs-h"><?= icon('box') ?> Kebutuhan kelas · <?= e(fmt_date($date)) ?></h2>
  <?php if (!$needsList): ?><p class="muted mt">Belum ada kebutuhan yang dicatat untuk tanggal ini.</p><?php else: ?>
  <div class="table-wrap mt">
    <table class="table">
      <thead><tr><th>Jam</th><th>Ruangan</th><th>Kelas / pemakai</th><th>Kebutuhan</th></tr></thead>
      <tbody><?php foreach ($needsList as $n): ?><tr><td class="num nowrap"><?= e($n['tb']) ?></td><td><?= e($n['room']) ?></td><td><?= e($n['who']) ?></td><td><?= e($n['needs']) ?></td></tr><?php endforeach ?></tbody>
    </table>
  </div>
  <?php endif ?>
</section>

<dialog id="book-dialog" aria-labelledby="book-title">
  <form method="post" class="dialog-body">
    <?= csrf_field() ?><?= $hiddenDate ?>
    <input type="hidden" name="classroom_id"><input type="hidden" name="time_block">
    <h2 id="book-title">Booking ruangan</h2>
    <p class="muted" data-text="book_label"></p>
    <?php if ($isAdmin): ?>
      <label class="field"><span>Atas nama tutor (opsional)</span>
        <select name="tutor_id"><option value="">Tanpa tutor (mis. trial, rapat)</option><?php foreach ($tutors as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach ?></select>
      </label>
    <?php endif ?>
    <label class="field"><span>Catatan (opsional)</span><input name="notes" maxlength="255"></label>
    <?= needs_inputs('book-needs') ?>
    <div class="dialog-actions"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Booking</button></div>
  </form>
</dialog>

<dialog id="attend-dialog" aria-labelledby="attend-title">
  <form method="post" class="dialog-body">
    <?= csrf_field() ?><?= $hiddenDate ?>
    <input type="hidden" name="action" value="attend"><input type="hidden" name="schedule_id">
    <h2 id="attend-title">Konfirmasi Attend</h2>
    <p class="muted" data-text="attend_label"></p>
    <p class="small muted">Kelas dikonfirmasi masuk, jadi ruangannya terkunci untuk kelas ini.</p>
    <?= needs_inputs('attend-needs') ?>
    <div class="dialog-actions"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Konfirmasi Attend</button></div>
  </form>
</dialog>
