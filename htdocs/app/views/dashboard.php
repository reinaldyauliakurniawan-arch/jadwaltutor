<?php
defined('APP') || exit;
$q = ['range' => $preset, 'from' => $preset === 'khusus' ? $from : null, 'to' => $preset === 'khusus' ? $to : null];

/** Perubahan dibanding rentang sebelumnya: poin untuk persen, angka untuk jumlah. */
function delta(?float $now, ?float $before, bool $pct): string
{
    if ($now === null || $before === null) {
        return '<span class="small muted">— dibanding rentang sebelumnya</span>';
    }
    $d = $now - $before;
    $txt = ($d >= 0 ? '▲ ' : '▼ ') . fmt_num(abs($d), $pct ? 1 : 0) . ($pct ? ' poin' : '');
    return '<span class="small ' . ($d > 0 ? 'delta-up' : ($d < 0 ? 'delta-down' : 'muted')) . '">' . $txt . ' <span class="muted">dibanding rentang sebelumnya</span></span>';
}

function bucket_label(string $start, string $bucket): string
{
    $t = strtotime($start);
    return $bucket === 'week' ? date('j', $t) . ' ' . MONTHS[(int) date('n', $t) - 1] : MONTHS[(int) date('n', $t) - 1] . ' ' . date('y', $t);
}

/** Grafik garis SVG (0–100%) dengan label Peak/Low pada garis occupancy tutor. */
function trend_svg(array $trend, string $bucket): string
{
    $W = 800;
    $H = 260;
    $L = 44;
    $R = 16;
    $T = 24;
    $B = 34;
    $n = count($trend);
    $x = fn ($i) => $L + ($n > 1 ? $i * ($W - $L - $R) / ($n - 1) : ($W - $L - $R) / 2);
    $y = fn ($v) => $T + (100 - min(100, $v)) * ($H - $T - $B) / 100;
    $svg = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-labelledby="chart-title"><title id="chart-title">Tren occupancy tutor dan ruangan</title>';
    foreach ([0, 25, 50, 75, 100] as $g) {
        $svg .= '<line class="gridline" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $y($g) . '" y2="' . $y($g) . '"/><text x="' . ($L - 6) . '" y="' . ($y($g) + 4) . '" text-anchor="end">' . $g . '%</text>';
    }
    $step = max(1, (int) ceil($n / 12));
    foreach ($trend as $i => $p) {
        if ($i % $step === 0) {
            $svg .= '<text x="' . $x($i) . '" y="' . ($H - 10) . '" text-anchor="middle">' . e(bucket_label($p['start'], $bucket)) . '</text>';
        }
    }
    foreach (['room', 'tutor'] as $k) {
        $seg = [];
        $flush = function () use (&$seg, &$svg, $k) {
            if (count($seg) > 1) {
                $svg .= '<polyline class="line-' . $k . '" points="' . implode(' ', $seg) . '"/>';
            }
            $seg = [];
        };
        foreach ($trend as $i => $p) {
            if ($p[$k] === null) {
                $flush();
                continue;
            }
            $seg[] = round($x($i), 1) . ',' . round($y($p[$k]), 1);
            $svg .= '<circle class="dot-' . $k . '" cx="' . round($x($i), 1) . '" cy="' . round($y($p[$k]), 1) . '" r="3.5"/>';
        }
        $flush();
    }
    $vals = array_filter(array_column($trend, 'tutor', null), fn ($v) => $v !== null);
    if (count($vals) > 1) {
        foreach (['Peak' => array_search(max($vals), $vals, true), 'Low' => array_search(min($vals), $vals, true)] as $label => $i) {
            $svg .= '<text class="peak" x="' . $x($i) . '" y="' . ($y($vals[$i]) + ($label === 'Peak' || $vals[$i] < 15 ? -10 : 18)) . '" text-anchor="middle">' . $label . '</text>';
        }
    }
    return $svg . '</svg>';
}

function bar_svg(?float $v): string
{
    $w = $v === null ? 0 : round(min(100, $v) * 1.2, 1);
    return '<svg class="bar" viewBox="0 0 120 8" aria-hidden="true"><rect class="track" width="120" height="8" rx="4"/><rect class="fill" width="' . $w . '" height="8" rx="4"/></svg>';
}
?>
<section class="card">
  <form method="get" class="filters">
    <label class="field"><span>Rentang waktu</span><select name="range"><?php foreach ($presets as $k => $l): ?><option value="<?= $k ?>"<?= selected($k, $preset) ?>><?= e($l) ?></option><?php endforeach ?></select></label>
    <label class="field"><span>Dari (rentang khusus)</span><input type="date" name="from" value="<?= e($from) ?>"></label>
    <label class="field"><span>Sampai (maks 366 hari)</span><input type="date" name="to" value="<?= e($to) ?>"></label>
    <button class="btn">Terapkan</button>
  </form>
  <p class="muted mt"><?= e(fmt_date($from)) ?> – <?= e(fmt_date($to)) ?> · dikelompokkan per <?= $bucket === 'week' ? 'minggu' : 'bulan' ?><?= $future ? ' · termasuk jadwal yang belum berlangsung' : '' ?></p>
  <?php if ($error): ?><p class="alert alert-warn mt" role="alert"><?= e($error) ?></p><?php endif ?>
</section>

<div class="grid-3">
  <div class="card kpi"><span class="kpi-label">Occupancy tutor</span><span class="kpi-value"><?= e(fmt_pct($cur['tutor_occ'])) ?></span><?= delta($cur['tutor_occ'], $prev['tutor_occ'], true) ?></div>
  <div class="card kpi"><span class="kpi-label">Occupancy ruangan (fisik)</span><span class="kpi-value"><?= e(fmt_pct($cur['room_occ'])) ?></span><?= delta($cur['room_occ'], $prev['room_occ'], true) ?></div>
  <div class="card kpi"><span class="kpi-label">Pertemuan terlaksana<?= $future ? ' / terjadwal' : '' ?></span><span class="kpi-value"><?= e(fmt_num($cur['held'], 0)) ?></span><?= delta($cur['held'], $prev['held'], false) ?></div>
  <div class="card kpi"><span class="kpi-label">Tutor aktif</span><span class="kpi-value"><?= (int) $cur['tutor_count'] ?></span></div>
  <a class="card kpi" href="<?= e(url('/dashboard', $q + ['postpone' => 1])) ?>#postpone"><span class="kpi-label">Postpone belum dijadwalkan ulang</span><span class="kpi-value"><?= (int) $unscheduled ?></span><span class="small">Lihat daftar →</span></a>
</div>

<section class="card chart" aria-labelledby="trend-h">
  <div class="card-head"><h2 id="trend-h">Tren occupancy</h2><span class="small"><span class="swatch swatch-tutor"></span>Tutor <span class="swatch swatch-room"></span>Ruangan (garis putus)</span></div>
  <?= trend_svg($cur['trend'], $bucket) ?>
  <details class="mt"><summary class="btn btn-sm">Tabel data grafik</summary>
    <div class="table-wrap mt"><table class="table"><thead><tr><th><?= $bucket === 'week' ? 'Minggu mulai' : 'Bulan' ?></th><th class="num">Tutor</th><th class="num">Ruangan</th></tr></thead><tbody>
      <?php foreach ($cur['trend'] as $p): ?><tr><td><?= e($bucket === 'week' ? fmt_date($p['start']) : bucket_label($p['start'], 'month')) ?></td><td class="num"><?= e(fmt_pct($p['tutor'])) ?></td><td class="num"><?= e(fmt_pct($p['room'])) ?></td></tr><?php endforeach ?>
    </tbody></table></div>
  </details>
</section>

<div class="grid-2">
  <section class="card" id="ranking" aria-labelledby="rank-h">
    <div class="card-head">
      <h2 id="rank-h">Ranking tutor</h2>
      <nav class="seg" aria-label="Urutan ranking"><?php /* #ranking: setelah reload tetap di kartu ini, tidak loncat ke atas */ ?>
        <a href="<?= e(url('/dashboard', $q + ['order' => 'desc'])) ?>#ranking"<?= $order === 'desc' ? ' aria-current="page"' : '' ?>>Paling laku</a>
        <a href="<?= e(url('/dashboard', $q + ['order' => 'asc'])) ?>#ranking"<?= $order === 'asc' ? ' aria-current="page"' : '' ?>>Paling kosong</a>
      </nav>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Tutor</th><th class="num">Slot tersedia</th><th class="num">Terlaksana</th><th class="num">Occupancy</th><th><span class="sr-only">Bar</span></th></tr></thead>
        <tbody><?php foreach ($ranking as $t): ?>
          <tr><td><a href="<?= e(url('/tutor/' . $t['id'])) ?>"><?= e($t['name']) ?></a></td><td class="num"><?= $t['available'] ?></td><td class="num"><?= $t['held'] ?></td><td class="num"><?= e(fmt_pct($t['occ'])) ?></td><td><?= bar_svg($t['occ']) ?></td></tr>
        <?php endforeach ?></tbody>
      </table>
    </div>
  </section>
  <section class="card" aria-labelledby="room-h">
    <h2 id="room-h">Occupancy per ruangan</h2>
    <div class="table-wrap mt">
      <table class="table">
        <thead><tr><th>Ruangan</th><th class="num">Pemakaian</th><th class="num">Kapasitas slot</th><th class="num">Occupancy</th><th><span class="sr-only">Bar</span></th></tr></thead>
        <tbody><?php foreach ($rooms as $r): ?>
          <tr><td><?= e($r['name']) ?></td><td class="num"><?= $r['used'] ?></td><td class="num"><?= $r['capacity'] ?></td><td class="num"><?= e(fmt_pct($r['occ'])) ?></td><td><?= bar_svg($r['occ']) ?></td></tr>
        <?php endforeach ?></tbody>
      </table>
    </div>
  </section>
</div>

<?php if ($postpones !== null): ?>
<section class="card" id="postpone" aria-labelledby="pp-h" tabindex="-1">
  <h2 id="pp-h">Postpone belum dijadwalkan ulang</h2>
  <?php if (!$postpones): ?><p class="muted mt">Tidak ada.</p><?php endif ?>
  <ul class="stack mt"><?php foreach ($postpones as $p): ?>
    <li><a href="<?= e(url('/jadwal', ['week' => week_start($p['date']), 'tutor' => $p['tutor_id']])) ?>"><?= e(fmt_date($p['date']) . ' ' . $p['time_block']) ?></a> · <?= e($p['tutor_name'] ?? '') ?> · Ruang <?= e($p['room_name']) ?> <span class="muted">— <?= e($p['notes']) ?></span></li>
  <?php endforeach ?></ul>
</section>
<?php endif ?>
