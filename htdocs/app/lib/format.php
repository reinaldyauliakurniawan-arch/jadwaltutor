<?php
defined('APP') || exit;

// Bentuk baku hari & slot, meniru App\Support\ScheduleFormat di ERP. Semua penulisan day/time_block lewat sini.
const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
const DAY_SHORT = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const STANDARD_SLOTS = ['09:00-10:30', '10:30-12:00', '13:00-14:30', '14:30-16:00', '16:00-17:30', '18:30-20:00'];
const CLASS_TYPES = ['private', 'semi-private', 'group'];
const LEVELS = ['SD', 'SMP', 'SMA', 'Kuliah', 'Umum'];
const AVAIL_LABEL = ['available' => 'Tersedia', 'not_available' => 'Tidak Bersedia', '' => 'Belum diisi'];
const ROOM_KINDS = ['physical' => 'Fisik', 'online' => 'Online', 'offsite' => 'Di luar'];

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function js_json(mixed $v): string
{
    return json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

/** "09.00 - 10.30" -> "09:00-10:30". */
function norm_slot(string $v): string
{
    $v = preg_replace('/\s+/', '', trim($v));
    $v = preg_replace('/[–—]/u', '-', $v);
    return preg_replace('/(?<=\d)\.(?=\d)/', ':', $v);
}

function is_slot(string $s): bool
{
    if (!preg_match('/^(\d{2}):(\d{2})-(\d{2}):(\d{2})$/', $s, $m)) {
        return false;
    }
    return $m[1] < 24 && $m[2] < 60 && $m[3] < 24 && $m[4] < 60 && substr($s, 0, 5) < substr($s, 6, 5);
}

function slot_start(string $tb): string
{
    return substr($tb, 0, 5);
}

function slot_end(string $tb): string
{
    return substr($tb, 6, 5);
}

/** Dua slot tumpang-tindih jika mulai A < selesai B dan mulai B < selesai A. */
function slots_overlap(string $a, string $b): bool
{
    return slot_start($a) < slot_end($b) && slot_start($b) < slot_end($a);
}

function is_date(mixed $s): bool
{
    if (!is_string($s) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        return false;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $s));
    return checkdate($m, $d, $y);
}

function today(): string
{
    return date('Y-m-d');
}

function add_days(string $date, int $n): string
{
    return date('Y-m-d', strtotime("$date $n day"));
}

/** Nama hari baku dari tanggal Y-m-d. */
function day_of(string $date): string
{
    return DAYS[(int) date('N', strtotime($date)) - 1];
}

/** Senin dari minggu (ISO) yang memuat $date. */
function week_start(string $date): string
{
    return add_days($date, 1 - (int) date('N', strtotime($date)));
}

/** Jam selesai slot pada tanggal itu sudah lewat. */
function slot_past(string $date, string $tb): bool
{
    return strtotime($date . ' ' . slot_end($tb)) <= time();
}

/** "Sen, 2 Nov 2026" */
function fmt_date(string $date): string
{
    $t = strtotime($date);
    return DAY_SHORT[(int) date('N', $t) - 1] . ', ' . date('j', $t) . ' ' . MONTHS[(int) date('n', $t) - 1] . ' ' . date('Y', $t);
}

/** "2 Nov 2026 14:05" */
function fmt_datetime(string $dt): string
{
    $t = strtotime($dt);
    return date('j', $t) . ' ' . MONTHS[(int) date('n', $t) - 1] . ' ' . date('Y H:i', $t);
}

function fmt_num(float $v, int $dec = 1): string
{
    return number_format($v, $dec, ',', '.');
}

function fmt_pct(?float $v): string
{
    return $v === null ? '—' : fmt_num($v) . '%';
}

/** Kode sel grid: cell_label jika diisi, selain itu "{kode jenis}·{kode program}". */
function cell_code(array $c): string
{
    return ($c['cell_label'] ?? '') !== '' ? $c['cell_label'] : $c['type_code'] . '·' . $c['program_code'];
}

/** "Admin Rina" / "Tutor Reinaldy" */
function actor_label(array $u): string
{
    return ($u['role'] === 'admin' ? 'Admin ' : 'Tutor ') . $u['name'];
}

function random_password(int $len = 10): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

/** Gender boleh kosong (data migrasi Excel); ditampilkan "Belum diisi". */
function gender_label(?string $g, bool $short = false): string
{
    return match ($g) {
        'L' => $short ? 'L' : 'Laki-laki',
        'P' => $short ? 'P' : 'Perempuan',
        default => 'Belum diisi',
    };
}

/** '' -> null; nilai lain harus ada di $allowed (false jika tidak valid). */
function optional_enum(string $v, array $allowed): string|null|false
{
    return $v === '' ? null : (in_array($v, $allowed, true) ? $v : false);
}
