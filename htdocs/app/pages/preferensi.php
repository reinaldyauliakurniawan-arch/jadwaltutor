<?php
defined('APP') || exit;
$user = current_user();
$tutorId = is_admin() ? (input_int('tutor') ?? 0) : $user['tutor_id'];
if (is_admin() && !$tutorId) {
    redirect('/tutor');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $ruleInput = ['education_levels' => input_array('education_levels'), 'class_types' => input_array('class_types'), 'gender_condition' => input('gender_condition'), 'min_students' => input('min_students'), 'max_students' => input('max_students'), 'reason' => input('reason')];
        match (input('action')) {
            'programs' => save_program_prefs($user, $tutorId, input_ids('programs')),
            'rule_save' => save_rule($user, $tutorId, input_int('rule_id'), $ruleInput),
            'rule_delete' => delete_rule($user, input_int('rule_id') ?? 0),
            'notes' => save_pref_notes($user, $tutorId, input('preference_notes')),
            default => abort(400, 'Aksi tidak dikenal.'),
        };
        flash('success', 'Preferensi disimpan.');
    } catch (Invalid $e) {
        flash_errors($e->errors, ['action' => input('action'), 'rule_id' => input_int('rule_id')] + $ruleInput);
    }
    redirect('/preferensi', ['tutor' => is_admin() ? $tutorId : null]);
}

$profile = tutor_profiles([$tutorId])[$tutorId] ?? abort(404);
[$errors, $old] = take_errors();
render('preferensi', [
    'title' => is_admin() ? 'Preferensi ' . $profile['name'] : 'Preferensi saya',
    'profile' => $profile,
    'programs' => rows('SELECT id, code, name FROM programs WHERE is_active = 1 ORDER BY code'),
    'errors' => $errors,
    'old' => $old,
]);
