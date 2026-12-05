<?php

$GLOBALS['tests'] = [];
$GLOBALS['failures'] = 0;
$GLOBALS['checks'] = 0;

function test(string $name, callable $fn): void
{
    $GLOBALS['tests'][$name] = $fn;
}

function check(bool $cond, string $msg): void
{
    $GLOBALS['checks']++;
    if (!$cond) {
        $GLOBALS['failures']++;
        $t = debug_backtrace()[0];
        echo "    GAGAL: $msg (" . basename($t['file']) . ':' . $t['line'] . ")\n";
    }
}

/** Jalankan $fn dan kembalikan pesan Invalid (atau null jika tidak dilempar). */
function invalid(callable $fn): ?array
{
    try {
        $fn();
        return null;
    } catch (Invalid $e) {
        return error_msgs($e->errors);
    }
}

function forbidden(callable $fn): bool
{
    try {
        $fn();
    } catch (Forbidden) {
        return true;
    } catch (Invalid) {
    }
    return false;
}

function has_msg(?array $msgs, string $needle): bool
{
    foreach ($msgs ?? [] as $m) {
        if (str_contains($m, $needle)) {
            return true;
        }
    }
    return false;
}

function reset_db(): void
{
    $db = db();
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (array_column(rows('SHOW TABLES'), 'Tables_in_' . DB_NAME) as $t) {
        $db->exec("TRUNCATE TABLE `$t`");
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
    foreach (preg_split('/;\s*$/m', file_get_contents(APP_DIR . '/sql/seed.sql')) as $stmt) {
        if (trim($stmt) !== '') {
            $db->exec($stmt);
        }
    }
}

function run_tests(): int
{
    $failedTests = 0;
    foreach ($GLOBALS['tests'] as $name => $fn) {
        reset_db();
        $before = $GLOBALS['failures'];
        try {
            $fn();
        } catch (Throwable $e) {
            $GLOBALS['failures']++;
            echo "    ERROR: " . $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
            if ($e instanceof Invalid) {
                echo '      ' . implode("\n      ", error_msgs($e->errors)) . "\n";
            }
        }
        $ok = $GLOBALS['failures'] === $before;
        $failedTests += $ok ? 0 : 1;
        echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    }
    echo "\n" . count($GLOBALS['tests']) . " test, {$GLOBALS['checks']} cek, $failedTests test gagal\n";
    return $failedTests;
}

// ---- fixtures

function act_as(array $u): array
{
    audit_actor($u);
    return $u;
}

function make_admin(string $name = 'Rina'): array
{
    $id = insert('users', ['name' => $name, 'username' => strtolower($name) . random_int(1, 99999), 'password' => 'x', 'role' => 'admin', 'must_change_password' => 0]);
    return act_as(['id' => $id, 'name' => $name, 'role' => 'admin', 'tutor_id' => null]);
}

/** Tutor baru; mengembalikan actor (dengan tutor_id). */
function make_tutor(string $name, string $gender = 'L'): array
{
    $uid = insert('users', ['name' => $name, 'username' => strtolower($name) . random_int(1, 99999), 'password' => 'x', 'role' => 'tutor', 'must_change_password' => 0]);
    $tid = insert('tutors', ['user_id' => $uid, 'gender' => $gender]);
    return ['id' => $uid, 'name' => $name, 'role' => 'tutor', 'tutor_id' => $tid];
}

function make_student(string $name, string $gender = 'L', string $level = 'Umum'): int
{
    return insert('students', ['name' => $name, 'gender' => $gender, 'education_level' => $level]);
}

function room(string $name): int
{
    return (int) val('SELECT id FROM classrooms WHERE name = ?', [$name]);
}

function program(string $code): int
{
    return (int) val('SELECT id FROM programs WHERE code = ?', [$code]);
}

/** Tandai availability langsung (versi berlaku sejak kemarin). */
function set_avail(int $tutorId, array $cells, string $status = 'available'): void
{
    foreach ($cells as $cell) {
        [$day, $tb] = explode('|', $cell);
        insert('tutor_availability', ['tutor_id' => $tutorId, 'day' => $day, 'time_block' => $tb, 'status' => $status, 'valid_from' => date('Y-m-d H:i:s', strtotime('-400 day')), 'created_by' => audit_actor()['id']]);
    }
}

/** Tanggal pertama >= $from (default besok) yang jatuh pada $day. */
function next_day(string $day, ?string $from = null): string
{
    $d = $from ?? add_days(today(), 1);
    while (day_of($d) !== $day) {
        $d = add_days($d, 1);
    }
    return $d;
}

/** Kelas valid sederhana (admin harus sudah act_as). */
function class_input(array $over = []): array
{
    return $over + [
        'name' => 'Kelas ' . random_int(1, 999999),
        'program_id' => program('IELTS'),
        'class_type' => 'private',
        'start_date' => today(),
        'students' => [],
        'tutor_id' => 0,
        'rows' => [],
        'cell_label' => '',
        'notes' => '',
    ];
}
