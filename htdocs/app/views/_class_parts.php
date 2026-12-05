<?php
defined('APP') || exit;
// Potongan form kelas yang dipakai halaman buat kelas & detail kelas.

function class_form_refs(): array
{
    return [
        'rooms' => rows('SELECT id, name, kind, capacity FROM classrooms WHERE is_active = 1 ORDER BY kind, name'),
        'slots' => time_blocks(),
        'tutors' => tutor_options(),
    ];
}

function schedule_row_html(?int $i, array $r, array $refs, array $errors): string
{
    $n = $i === null ? '' : "rows[$i]";
    $name = fn ($k) => $i === null ? '' : ' name="' . $n . '[' . $k . ']"';
    ob_start(); ?>
    <div class="sched-row form-grid">
      <label class="field"><span>Hari</span><select data-name="day"<?= $name('day') ?> required><option value="">Pilih hari</option><?php foreach (DAYS as $d): ?><option<?= selected($d, $r['day'] ?? '') ?>><?= e($d) ?></option><?php endforeach ?></select></label>
      <label class="field"><span>Slot</span><select data-name="time_block"<?= $name('time_block') ?> required><option value="">Pilih slot</option><?php foreach ($refs['slots'] as $s): ?><option value="<?= e($s['time_block']) ?>"<?= selected($s['time_block'], $r['time_block'] ?? '') ?>><?= e($s['time_block']) ?><?= $s['is_standard'] ? '' : ' (Sesi Tambahan)' ?></option><?php endforeach ?></select></label>
      <label class="field"><span>Ruangan</span><select data-name="classroom_id"<?= $name('classroom_id') ?> required><option value="">Pilih ruangan</option><?php foreach ($refs['rooms'] as $rm): ?><option value="<?= (int) $rm['id'] ?>"<?= selected($rm['id'], $r['classroom_id'] ?? '') ?>><?= e($rm['name']) ?><?= $rm['kind'] === 'physical' ? ' (kap. ' . (int) $rm['capacity'] . ')' : ' · ' . e(ROOM_KINDS[$rm['kind']]) ?></option><?php endforeach ?></select></label>
      <div><button type="button" class="btn" data-remove-row aria-label="Hapus baris jadwal"><?= icon('trash') ?></button></div>
      <?php if ($i !== null) echo field_err($errors, "rows.$i") ?>
    </div>
    <?php return ob_get_clean();
}

function schedule_rows_editor(array $rows, array $refs, array $errors): string
{
    $rows = $rows ?: [[]];
    $html = '<fieldset><legend>Jadwal mingguan (1–7 baris)</legend>' . field_err($errors, 'rows') . '<div id="schedule-rows" class="stack">';
    foreach (array_values($rows) as $i => $r) {
        $html .= schedule_row_html($i, $r, $refs, $errors);
    }
    return $html . '</div><template id="row-template">' . schedule_row_html(null, [], $refs, []) . '</template>'
        . '<button type="button" class="btn mt" data-add-row>' . icon('plus') . 'Tambah baris jadwal</button></fieldset>';
}

/** Pemilih siswa: autocomplete + chip; $selected = [id => name]. */
function student_picker(array $selected, array $errors): string
{
    $all = array_map(fn ($s) => ['id' => (int) $s['id'], 'name' => $s['name'], 'info' => gender_label($s['gender'], true) . ', ' . ($s['education_level'] ?? 'jenjang belum diisi')], rows('SELECT id, name, gender, education_level FROM students WHERE is_active = 1 ORDER BY name'));
    ob_start(); ?>
    <div class="field" data-ac="students-data">
      <span class="label" id="students-label">Siswa</span>
      <div class="chips" aria-labelledby="students-label" aria-live="polite">
        <?php foreach ($selected as $id => $name): ?><span class="chip"><span><?= e($name) ?></span><input type="hidden" name="students[]" value="<?= (int) $id ?>"><button type="button" aria-label="Hapus <?= e($name) ?>">×</button></span><?php endforeach ?>
      </div>
      <div class="ac">
        <label class="sr-only" for="student-search">Cari siswa</label>
        <input type="search" id="student-search" placeholder="Ketik nama siswa…" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="student-list"<?= invalid_attr($errors, 'students') ?>>
        <ul class="ac-list" id="student-list" role="listbox" hidden></ul>
      </div>
      <?= field_err($errors, 'students') ?>
      <div><button type="button" class="btn btn-sm" data-dialog="student-dialog"><?= icon('plus', 'icon icon-sm') ?>Tambah siswa baru</button></div>
      <script type="application/json" id="students-data"><?= js_json($all) ?></script>
    </div>
    <?php return ob_get_clean();
}

/** Dialog tambah siswa singkat (di luar form utama). */
function student_dialog(): string
{
    ob_start(); ?>
    <dialog id="student-dialog" aria-labelledby="sd-title">
      <form method="post" action="<?= e(url('/siswa')) ?>" class="dialog-body" data-quick-student>
        <?= csrf_field() ?><input type="hidden" name="action" value="create">
        <h2 id="sd-title">Tambah siswa baru</h2>
        <label class="field"><span>Nama</span><input name="name" required maxlength="100"></label>
        <div class="form-grid">
          <label class="field"><span>Gender</span><select name="gender" required><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></label>
          <label class="field"><span>Jenjang</span><select name="education_level" required><?php foreach (LEVELS as $l): ?><option><?= e($l) ?></option><?php endforeach ?></select></label>
        </div>
        <p class="field-error" data-quick-error aria-live="assertive"></p>
        <div class="dialog-actions"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan siswa</button></div>
      </form>
    </dialog>
    <?php return ob_get_clean();
}

function tutor_select(array $tutors, mixed $value, array $errors): string
{
    ob_start(); ?>
    <label class="field"><span>Tutor</span>
      <select name="tutor_id" required<?= invalid_attr($errors, 'tutor_id') ?>>
        <option value="">Pilih tutor</option>
        <?php foreach ($tutors as $t): ?><option value="<?= (int) $t['id'] ?>"<?= selected($t['id'], $value) ?>><?= e($t['name']) ?><?= $t['preference_notes'] ? ' — catatan: ' . e(mb_strimwidth($t['preference_notes'], 0, 60, '…')) : '' ?></option><?php endforeach ?>
      </select>
    </label>
    <?= field_err($errors, 'tutor_id') ?>
    <?php return ob_get_clean();
}

/** Ambil input kelas dari POST. */
function class_post_input(): array
{
    return [
        'name' => input('name'),
        'program_id' => input_int('program_id') ?? 0,
        'class_type' => input('class_type'),
        'start_date' => input('start_date'),
        'students' => input_ids('students'),
        'tutor_id' => input_int('tutor_id') ?? 0,
        'rows' => parse_rows(input_array('rows')),
        'cell_label' => input('cell_label'),
        'notes' => input('notes'),
    ];
}

function student_names(array $ids): array
{
    return array_column(rows('SELECT id, name FROM students WHERE id IN (' . in_list($ids) . ') ORDER BY name', $ids), 'name', 'id');
}
