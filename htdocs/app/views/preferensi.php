<?php
defined('APP') || exit;
$tutorParam = is_admin() ? '<input type="hidden" name="tutor" value="' . (int) $profile['id'] . '">' : '';
$action = url('/preferensi', ['tutor' => is_admin() ? $profile['id'] : null]);

/** Form aturan penolakan (tambah atau ubah). */
$ruleForm = function (?array $r, bool $failed) use ($tutorParam, $action, $errors) {
    $levels = set_list($r['education_levels'] ?? null);
    $types = set_list($r['class_types'] ?? null);
    $id = $r['id'] ?? null;
    $fid = 'rule-' . ($id ?? 'new');
    ob_start(); ?>
    <form method="post" action="<?= e($action) ?>" class="stack" aria-describedby="<?= $fid ?>-err">
      <?= csrf_field() ?><?= $tutorParam ?><input type="hidden" name="action" value="rule_save"><?php if ($id): ?><input type="hidden" name="rule_id" value="<?= (int) $id ?>"><?php endif ?>
      <?php if ($failed && $errors): ?><div class="alert alert-error" id="<?= $fid ?>-err" role="alert" aria-live="assertive"><ul><?php foreach (error_msgs($errors) as $m): ?><li><?= e($m) ?></li><?php endforeach ?></ul></div><?php endif ?>
      <p class="muted small">Kelas ditolak hanya jika <strong>semua</strong> kondisi yang diisi terpenuhi sekaligus. Kondisi yang dikosongkan diabaikan. Isi minimal satu kondisi.</p>
      <div class="grid-2">
        <fieldset><legend>Jenjang siswa</legend><p class="small muted">Terpenuhi jika minimal satu siswa berjenjang yang dicentang.</p>
          <div class="row"><?php foreach (LEVELS as $l): ?><label class="check"><input type="checkbox" name="education_levels[]" value="<?= e($l) ?>"<?= checked(in_array($l, $levels, true)) ?>><?= e($l) ?></label><?php endforeach ?></div>
        </fieldset>
        <fieldset><legend>Gender siswa (dibanding gender tutor)</legend>
          <div class="row">
            <label class="check"><input type="radio" name="gender_condition" value=""<?= checked(empty($r['gender_condition'])) ?>>Abaikan</label>
            <label class="check"><input type="radio" name="gender_condition" value="any_opposite"<?= checked(($r['gender_condition'] ?? '') === 'any_opposite') ?>>Minimal satu siswa lawan jenis</label>
            <label class="check"><input type="radio" name="gender_condition" value="all_opposite"<?= checked(($r['gender_condition'] ?? '') === 'all_opposite') ?>>Semua siswa lawan jenis</label>
          </div>
        </fieldset>
        <fieldset><legend>Jumlah siswa</legend><p class="small muted">Angka batas ikut dihitung. Boleh isi salah satu saja.</p>
          <div class="form-grid">
            <label class="field"><span>Minimal</span><input type="number" name="min_students" min="1" max="50" value="<?= e($r['min_students'] ?? '') ?>"></label>
            <label class="field"><span>Maksimal</span><input type="number" name="max_students" min="1" max="50" value="<?= e($r['max_students'] ?? '') ?>"></label>
          </div>
        </fieldset>
        <fieldset><legend>Jenis kelas</legend><p class="small muted">Terpenuhi jika jenis kelasnya salah satu yang dicentang.</p>
          <div class="row"><?php foreach (class_types() as $v => $t): ?><label class="check"><input type="checkbox" name="class_types[]" value="<?= e($v) ?>"<?= checked(in_array($v, $types, true)) ?>><?= e($t['label']) ?></label><?php endforeach ?></div>
        </fieldset>
      </div>
      <label class="field"><span>Alasan (kalimatmu sendiri; ditampilkan ke admin saat sistem menolak memasang tutor ini ke kelas)</span><input name="reason" required maxlength="255" value="<?= e($r['reason'] ?? '') ?>"></label>
      <div><button class="btn btn-primary"><?= $id ? 'Simpan perubahan' : 'Tambah aturan' ?></button></div>
    </form>
    <?php return ob_get_clean();
};
$failedRule = ($old['action'] ?? '') === 'rule_save' ? ($old['rule_id'] ?? 'new') : null;
$oldRule = $failedRule !== null ? $old + ['id' => $old['rule_id'], 'education_levels' => $old['education_levels'] ?? [], 'class_types' => $old['class_types'] ?? []] : null;
?>
<?php if ($errors && !$failedRule): ?>
  <div class="alert alert-error" role="alert" aria-live="assertive"><strong>Tidak tersimpan:</strong><ul><?php foreach (error_msgs($errors) as $m): ?><li><?= e($m) ?></li><?php endforeach ?></ul></div>
<?php endif ?>
<?php if (is_admin()): ?><p><a href="<?= e(url('/tutor/' . $profile['id'])) ?>">← Kembali ke data tutor</a></p><?php endif ?>

<section class="card" aria-labelledby="p1">
  <h2 id="p1">1. Program yang mau diajar</h2>
  <?php if (!$profile['programs']): ?><p class="alert alert-warn mt">Preferensi program belum diisi — artinya boleh semua program.</p><?php endif ?>
  <form method="post" action="<?= e($action) ?>" class="stack mt">
    <?= csrf_field() ?><?= $tutorParam ?><input type="hidden" name="action" value="programs">
    <div class="row"><?php foreach ($programs as $p): ?><label class="check"><input type="checkbox" name="programs[]" value="<?= (int) $p['id'] ?>"<?= checked(in_array((int) $p['id'], $profile['programs'], true)) ?>><?= e($p['code']) ?> — <?= e($p['name']) ?></label><?php endforeach ?></div>
    <div><button class="btn btn-primary">Simpan program</button></div>
  </form>
</section>

<section class="card" aria-labelledby="p2">
  <h2 id="p2">2. Kelas yang tidak mau diajar (<?= count($profile['rules']) ?>/20 aturan)</h2>
  <?php if (!$profile['rules']): ?><p class="muted mt">Belum ada aturan. Tutor bisa dipasang ke kelas mana pun di program yang dipilih.</p><?php endif ?>
  <ul class="stack mt" role="list">
    <?php foreach ($profile['rules'] as $r): $isFailed = (string) $failedRule === (string) $r['id']; ?>
      <li class="card">
        <p><?= e(rule_sentence($r)) ?> <span class="muted">Alasan: <?= e($r['reason']) ?></span></p>
        <div class="row mt">
          <details<?= $isFailed ? ' open' : '' ?>><summary class="btn btn-sm"><?= icon('pencil', 'icon icon-sm') ?>Ubah</summary><div class="mt"><?= $ruleForm($isFailed ? $oldRule : $r, $isFailed) ?></div></details>
          <form method="post" action="<?= e($action) ?>" data-confirm="Hapus aturan ini?">
            <?= csrf_field() ?><?= $tutorParam ?><input type="hidden" name="action" value="rule_delete"><input type="hidden" name="rule_id" value="<?= (int) $r['id'] ?>">
            <button class="btn btn-sm btn-danger"><?= icon('trash', 'icon icon-sm') ?>Hapus</button>
          </form>
        </div>
      </li>
    <?php endforeach ?>
  </ul>
  <?php if (count($profile['rules']) < 20): ?>
    <details class="mt"<?= $failedRule === 'new' ? ' open' : '' ?>><summary class="btn"><?= icon('plus') ?>Tambah aturan</summary><div class="mt"><?= $ruleForm($failedRule === 'new' ? $oldRule : null, $failedRule === 'new') ?></div></details>
  <?php endif ?>
</section>

<section class="card" aria-labelledby="p3">
  <h2 id="p3">3. Catatan bebas</h2>
  <p class="muted small">Tidak dicek otomatis; ditampilkan ke admin saat memilih tutor kelas.</p>
  <form method="post" action="<?= e($action) ?>" class="stack mt">
    <?= csrf_field() ?><?= $tutorParam ?><input type="hidden" name="action" value="notes">
    <label class="field"><span>Catatan</span><textarea name="preference_notes" maxlength="2000"><?= e($profile['preference_notes'] ?? '') ?></textarea></label>
    <div><button class="btn btn-primary">Simpan catatan</button></div>
  </form>
</section>
