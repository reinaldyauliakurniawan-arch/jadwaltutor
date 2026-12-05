<?php
defined('APP') || exit;

function slot_period(string $tb): string
{
    $h = (int) substr($tb, 0, 2);
    return $h < 12 ? 'Pagi' : ($h < 15 ? 'Siang' : ($h < 18 ? 'Sore' : 'Malam'));
}

/** Isi sel: kelas > Tersedia > Tidak Bersedia > Belum diisi. */
function av_cell(string $state, bool $extra, ?array $class): string
{
    if ($class) {
        // Privasi: tutor hanya melihat nama siswa di kelas yang ia ajar.
        $u = current_user();
        $showStudents = $u['role'] === 'admin' || (int) $class['tutor_id'] === $u['tutor_id'];
        $tip = $class['class_name'] . ($showStudents ? ' · ' . ($class['students'] ?? '-') : '') . ' · ' . $class['room_name'];
        return '<span class="cell cell-class" title="' . e($tip) . '" data-program="' . e($class['program_code']) . '" data-type="' . e($class['class_type']) . '">' . e(cell_code($class)) . '<span class="sr-only"> ' . e($tip) . '</span></span>';
    }
    // Header kolom (hari + slot) sudah dibaca screen reader; sel cukup membawa teks status.
    return match ($state) {
        "available" => "<span class=\"cell " . ($extra ? "cell-extra" : "cell-available") . "\">" . icon("check", "icon icon-sm") . "<span class=\"sr-only\">" . ($extra ? "Sesi Tambahan" : "Tersedia") . "</span></span>",
        "not_available" => "<span class=\"cell cell-unavailable\">" . icon("x", "icon icon-sm") . "<span class=\"sr-only\">Tidak Bersedia</span></span>",
        default => "<span class=\"cell cell-empty\"><span class=\"sr-only\">Belum diisi</span></span>",
    };
}

$user = current_user();
$myId = $user['tutor_id'];
$editing = $editId !== null;
?>
<?php if ($errors): ?>
  <div class="alert alert-error" role="alert" aria-live="assertive"><strong>Perubahan tidak disimpan:</strong><ul><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach ?></ul></div>
<?php endif ?>

<section class="card">
  <div class="toolbar">
    <div class="toolbar-group" role="search" aria-label="Filter grid">
      <label class="field"><span>Cari tutor</span><input type="search" id="tutor-search" placeholder="Nama tutor" aria-controls="av-grid"></label>
      <label class="field"><span>Program</span>
        <select id="filter-program"><option value="">Semua</option><?php foreach (array_keys($programs) as $p): ?><option><?= e($p) ?></option><?php endforeach ?></select>
      </label>
      <label class="field"><span>Jenis kelas</span>
        <select id="filter-type"><option value="">Semua</option><?php foreach ($types as $v => $code): ?><option value="<?= e($v) ?>"><?= e(class_types()[$v]['label'] ?? $v) ?></option><?php endforeach ?></select>
      </label>
      <label class="field"><span>Tampilkan hari</span>
        <select id="filter-day"><option value="">Semua hari</option><?php foreach (DAYS as $d): ?><option><?= e($d) ?></option><?php endforeach ?></select>
      </label>
    </div>
    <div class="toolbar-group">
      <?php if ($user['role'] === 'tutor' && !$editing): ?>
        <a class="btn btn-primary" href="<?= e(url('/availability', ['edit' => $myId])) ?>"><?= icon('pencil') ?>Edit availability saya</a>
      <?php elseif ($user['role'] === 'admin' && !$editing): ?>
        <form method="get" class="toolbar-group" action="<?= e(url('/availability')) ?>">
          <label class="field"><span>Edit tutor</span>
            <select name="edit" required><option value="">Pilih tutor…</option><?php foreach ($tutors as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach ?></select>
          </label>
          <button class="btn"><?= icon('pencil') ?>Edit</button>
        </form>
        <form method="get" class="toolbar-group" action="<?= e(url('/availability')) ?>">
          <label class="field"><span>Lihat per tanggal</span><input type="date" name="tanggal" value="<?= e($asOf ?? '') ?>" max="<?= e(today()) ?>"></label>
          <button class="btn">Lihat</button>
          <?php if ($asOf): ?><a class="btn" href="<?= e(url('/availability')) ?>">Kembali ke saat ini</a><?php endif ?>
        </form>
      <?php endif ?>
    </div>
  </div>

  <?php if ($asOf): ?><p class="alert alert-info">Menampilkan availability dan jadwal sebagaimana berlaku pada <?= e(fmt_date($asOf)) ?> (hanya baca).</p><?php endif ?>

  <?php if ($editing): ?>
  <form method="post" id="av-form" data-dirty-guard>
    <?= csrf_field() ?>
    <input type="hidden" name="tutor_id" value="<?= (int) $editId ?>">
    <div class="alert alert-info row-between mt" role="status">
      <span>Mode edit: klik sel (atau Spasi) untuk memutar <strong>Belum diisi → Tersedia → Tidak Bersedia</strong>. Panah kiri/kanan berpindah sel. Sel berisi kelas terkunci.</span>
      <span class="row"><a class="btn" href="<?= e(url('/availability')) ?>">Batal</a><button class="btn btn-primary">Simpan</button></span>
    </div>
  <?php endif ?>

  <div class="grid-scroll mt" tabindex="0" role="region" aria-label="Grid availability, geser untuk melihat semua kolom">
    <table class="grid-av" id="av-grid">
      <thead>
        <tr>
          <th class="name" rowspan="2" scope="col">Nama tutor</th>
          <?php foreach (DAYS as $di => $day): ?>
            <th colspan="<?= count($standard) + count($extra) ?>" class="day-start day-<?= $di + 1 ?>" data-day="<?= e($day) ?>" scope="colgroup"><?= e($day) ?></th>
          <?php endforeach ?>
          <th rowspan="2" class="sum" scope="col">Tersedia /<br>terisi minggu ini</th>
        </tr>
        <tr>
          <?php foreach ($columns as $c): ?>
            <th class="<?= $c['first'] ? 'day-start' : '' ?>" data-day="<?= e($c['day']) ?>" scope="col" title="<?= e($c['day'] . ' ' . $c['tb'] . ($c['extra'] ? ' (Sesi Tambahan)' : '')) ?>"><?= e($c['label']) ?></th>
          <?php endforeach ?>
        </tr>
      </thead>
      <tbody>
        <?php if (!$tutors): ?><tr><td class="empty" colspan="<?= count($columns) + 2 ?>">Belum ada tutor aktif.</td></tr><?php endif ?>
        <?php foreach ($tutors as $t):
            $tid = (int) $t['id'];
            $isEdit = $editing && $editId === $tid;
            $availCount = count(array_filter($cells[$tid] ?? [], fn ($s) => $s === 'available'));
        ?>
          <tr data-name="<?= e(mb_strtolower($t['name'])) ?>"<?= $isEdit ? ' class="editing"' : '' ?>>
            <th class="name" scope="row"><?php if (is_admin()): ?><a href="<?= e(url('/tutor/' . $tid)) ?>"><?= e($t['name']) ?></a><?php else: ?><?= e($t['name']) ?><?php endif ?></th>
            <?php // Sel ditulis tanpa indentasi: 60 tutor × 42 sel, whitespace ikut membengkakkan halaman.
            foreach ($columns as $c) {
                $key = $c['day'] . '|' . $c['tb'];
                $state = $cells[$tid][$key] ?? '';
                $class = $classes[$tid][$key] ?? null;
                echo '<td', $c['first'] ? ' class="day-start"' : '', ' data-day="', e($c['day']), '">';
                if ($isEdit && !$class) {
                    $css = $state === 'available' ? ($c['extra'] ? 'cell-extra' : 'cell-available') : ($state === 'not_available' ? 'cell-unavailable' : 'cell-empty');
                    $label = $c['day'] . ' ' . $c['tb'];
                    echo '<button type="button" class="cell ', $css, '" data-cycle data-extra="', $c['extra'] ? 1 : 0, '" data-state="', e($state), '" data-label="', e($label), '" aria-label="', e($label . ': ' . AVAIL_LABEL[$state]), '">',
                        $state === 'available' ? icon('check', 'icon icon-sm') : ($state === 'not_available' ? icon('x', 'icon icon-sm') : ''), '</button>',
                        '<input type="hidden" name="cells[', e($key), ']" value="', e($state), '">';
                } else {
                    echo av_cell($state, $c['extra'], $class);
                }
                echo '</td>';
            } ?>
            <td class="sum num"><?= $availCount ?> / <?= (int) ($filledThisWeek[$tid] ?? 0) ?></td>
          </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <?php if ($editing): ?></form><?php endif ?>
</section>

<div class="grid-3">
  <section class="card">
    <h2 class="h2">Legenda</h2>
    <ul class="legend mt" role="list">
      <li><span class="cell cell-available"><?= icon('check', 'icon icon-sm') ?></span>Tersedia untuk mengajar</li>
      <li><span class="cell cell-unavailable"><?= icon('x', 'icon icon-sm') ?></span>Tidak Bersedia</li>
      <li><span class="cell cell-extra"><?= icon('check', 'icon icon-sm') ?></span>Sesi Tambahan (tersedia)</li>
      <li><span class="cell cell-class">P·GE</span>Terisi kelas (kode jenis·program)</li>
      <li><span class="cell cell-empty"></span>Belum diisi</li>
    </ul>
  </section>
  <section class="card">
    <h2 class="h2">Slot waktu</h2>
    <ul class="slot-list mt">
      <?php foreach ($standard as $i => $s): ?>
        <li><span class="muted">Slot <?= $i + 1 ?></span><span><?= e($s['time_block']) ?> (<?= slot_period($s['time_block']) ?>)</span></li>
      <?php endforeach ?>
      <?php foreach ($extra as $i => $s): ?>
        <li><span class="muted">Sesi Tambahan +<?= $i + 1 ?></span><span><?= e($s['time_block']) ?> (<?= slot_period($s['time_block']) ?>)</span></li>
      <?php endforeach ?>
    </ul>
  </section>
</div>
