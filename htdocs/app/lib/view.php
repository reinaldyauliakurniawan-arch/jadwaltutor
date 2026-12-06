<?php
defined('APP') || exit;

function url(string $path = '/', array $query = []): string
{
    $q = array_filter($query, fn ($v) => $v !== null && $v !== '');
    return BASE_PATH . $path . ($q ? '?' . http_build_query($q) : '');
}

function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . $path;
    return BASE_PATH . '/assets/' . $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Tema pilihan pengguna (cookie dari tombol di topbar); kosong = ikut sistem. */
function theme_attr(): string
{
    $t = $_COOKIE['theme'] ?? '';
    return in_array($t, ['light', 'dark'], true) ? " data-theme=\"$t\"" : '';
}

/** Logo terang + putih; CSS menampilkan yang cocok dengan tema efektif. */
function brand_logo(int $w, int $h): string
{
    return '<img class="logo-light" src="' . e(asset('brand/logo-just-speak.png')) . "\" alt=\"Just Speak\" width=\"$w\" height=\"$h\">"
        . '<img class="logo-dark" src="' . e(asset('brand/logo-just-speak-white.png')) . "\" alt=\"Just Speak\" width=\"$w\" height=\"$h\">";
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query), true, 303);
    exit;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function take_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/** Simpan error validasi + input lama untuk ditampilkan setelah redirect. */
function flash_errors(array $errors, array $old = []): void
{
    $_SESSION['errors'] = $errors;
    $_SESSION['old'] = $old;
}

function take_errors(): array
{
    $e = [$_SESSION['errors'] ?? [], $_SESSION['old'] ?? []];
    unset($_SESSION['errors'], $_SESSION['old']);
    return $e;
}

/** Pesan error dari list [{field,msg}] atau list string. */
function error_msgs(array $errors): array
{
    return array_map(fn ($e) => is_array($e) ? $e['msg'] : $e, $errors);
}

function field_errors(array $errors, string $field): array
{
    return array_values(array_map(fn ($e) => $e['msg'], array_filter($errors, fn ($e) => is_array($e) && ($e['field'] === $field || str_starts_with($e['field'], $field . '.')))));
}

function render(string $view, array $vars = []): never
{
    extract($vars);
    $user = current_user();
    ob_start();
    require APP_DIR . '/views/' . $view . '.php';
    $content = ob_get_clean();
    require APP_DIR . '/views/layout.php';
    exit;
}

function abort(int $code, ?string $msg = null): never
{
    http_response_code($code);
    $titles = [403 => 'Akses ditolak', 404 => 'Halaman tidak ditemukan', 419 => 'Sesi kedaluwarsa', 500 => 'Terjadi kesalahan'];
    $title = $titles[$code] ?? 'Terjadi kesalahan';
    $msg ??= [
        403 => 'Kamu tidak punya izin untuk membuka halaman atau melakukan aksi ini.',
        404 => 'Halaman yang kamu cari tidak ada.',
    ][$code] ?? 'Maaf, terjadi kesalahan di server. Coba lagi beberapa saat lagi.';
    if (is_json_request()) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $msg]);
        exit;
    }
    require APP_DIR . '/views/error.php';
    exit;
}

function is_json_request(): bool
{
    return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
}

function json_out(mixed $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function input_int(string $key): ?int
{
    $v = input($key);
    return ctype_digit($v) ? (int) $v : null;
}

/** Array dari input; elemen non-string dibuang. */
function input_array(string $key): array
{
    $v = $_POST[$key] ?? $_GET[$key] ?? [];
    return is_array($v) ? $v : [];
}

function input_ids(string $key): array
{
    return array_values(array_unique(array_map('intval', array_filter(input_array($key), fn ($v) => is_string($v) && ctype_digit($v)))));
}

function require_admin(): void
{
    if (!is_admin()) {
        abort(403);
    }
}

function selected(mixed $a, mixed $b): string
{
    return (string) $a === (string) $b ? ' selected' : '';
}

function checked(bool $c): string
{
    return $c ? ' checked' : '';
}

/** Password sementara: disimpan di sesi dan ditampilkan SEKALI di halaman berikutnya. */
function flash_secret(string $who, string $password): void
{
    $_SESSION['secret'] = ['who' => $who, 'password' => $password];
}

function take_secret(): ?array
{
    $s = $_SESSION['secret'] ?? null;
    unset($_SESSION['secret']);
    return $s;
}

function field_err(array $errors, string $field): string
{
    $msgs = field_errors($errors, $field);
    return $msgs ? '<p class="field-error" id="err-' . e(str_replace('.', '-', $field)) . '">' . implode('<br>', array_map('e', $msgs)) . '</p>' : '';
}

function invalid_attr(array $errors, string $field): string
{
    return field_errors($errors, $field) ? ' aria-invalid="true" aria-describedby="err-' . e(str_replace('.', '-', $field)) . '"' : '';
}

function error_summary(array $errors): string
{
    if (!$errors) {
        return '';
    }
    return '<div class="alert alert-error" role="alert" aria-live="assertive" tabindex="-1"><strong>Belum bisa disimpan (' . count($errors) . ' masalah):</strong><ul>'
        . implode('', array_map(fn ($m) => '<li>' . e($m) . '</li>', error_msgs($errors))) . '</ul></div>';
}

/** Isian kebutuhan kelas: checkbox daftar tetap + teks lain. */
function needs_inputs(string $idPrefix): string
{
    $html = '<fieldset><legend>Kebutuhan kelas (opsional)</legend><div class="row">';
    foreach (NEEDS as $i => $n) {
        $html .= '<label class="check"><input type="checkbox" name="needs[]" value="' . e($n) . '">' . e($n) . '</label>';
    }
    return $html . '</div><label class="field mt" for="' . e($idPrefix) . '-other"><span>Lainnya</span></label><input id="' . e($idPrefix) . '-other" name="needs_other" maxlength="200" placeholder="mis. kabel HDMI, kursi tambahan"></fieldset>';
}

function needs_badge(?string $needs): string
{
    return $needs ? '<span class="needs">' . icon('box') . '<span><span class="sr-only">Kebutuhan: </span>' . e($needs) . '</span></span>' : '';
}

const MEETING_STATUS = ['attend' => 'Attend', 'skip' => 'Skip', 'postpone' => 'Postpone', 'libur' => 'Libur', 'pindah' => 'Pindah ruangan', 'pengganti' => 'Pengganti', 'booking' => 'Booking'];

function status_badge(string $status): string
{
    return '<span class="badge badge-' . e($status) . '">' . ($status === 'attend' ? icon('check', 'icon icon-sm') : '') . e(MEETING_STATUS[$status]) . '</span>';
}

function status_legend(): string
{
    return '<div class="status-legend" aria-label="Arti status">'
        . status_badge('attend') . '<span>kelas dikonfirmasi masuk</span>'
        . status_badge('skip') . '<span>belum dikonfirmasi, ruangan boleh dibooking</span>'
        . status_badge('postpone') . status_badge('libur') . status_badge('pindah') . status_badge('pengganti') . '</div>';
}