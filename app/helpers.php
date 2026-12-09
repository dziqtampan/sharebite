<?php
declare(strict_types=1);

/* =====================================================================
 *  Fungsi bantu umum ShareBite
 * ===================================================================== */

const ROLE_LABELS = ['donor' => 'Donatur', 'receiver' => 'Penerima', 'volunteer' => 'Relawan', 'admin' => 'Admin'];
const MONTHS_ID = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

/* ------------------------------------------------------------ keluaran & URL */

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $relative = 'public/assets/' . ltrim($path, '/');
    $file = ROOT_PATH . '/' . $relative;
    $assetUrl = url($relative);
    // Bump the query string when an asset changes so browsers don't keep an old theme cached.
    return is_file($file) ? $assetUrl . '?v=' . (string) filemtime($file) : $assetUrl;
}

function upload_url(?string $file): ?string
{
    return $file ? url('public/uploads/foods/' . rawurlencode($file)) : null;
}

function redirect(string $path): never
{
    // safe_next() returns an already base-prefixed, root-relative URL. Keep it
    // intact here; running it through url() again duplicates BASE_URL (/ShareBite/ShareBite/...).
    $target = preg_match('#^https?://#', $path) || str_starts_with($path, '/')
        ? $path
        : url($path);
    header('Location: ' . $target);
    exit;
}

/** Hanya terima path internal untuk parameter ?next= (mencegah open redirect). */
function safe_next(?string $next): ?string
{
    if ($next === null || $next === '') {
        return null;
    }
    $path = parse_url($next, PHP_URL_PATH) ?: '';
    if (!str_starts_with($next, '/') || str_starts_with($next, '//') || str_contains($next, '\\')) {
        return null;
    }
    return (BASE_URL === '' || str_starts_with($path, BASE_URL . '/')) ? $next : null;
}

/* ------------------------------------------------------- flash, input, CSRF */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = [$type, $message];
}

function pull_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, mixed $default = null): mixed
{
    $value = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $value;
}

/** Simpan input form agar tidak hilang saat validasi gagal. */
function remember_input(array $data): void
{
    unset($data['_csrf'], $data['password'], $data['password_confirm']);
    $_SESSION['old'] = $data;
}

function old(string $key, mixed $default = ''): mixed
{
    static $old = null;
    if ($old === null) {
        $old = $_SESSION['old'] ?? [];
        unset($_SESSION['old']);
    }
    return $old[$key] ?? $default;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Muat ulang halaman dan coba lagi.');
    }
}

/** Jalankan di awal halaman yang menerima POST. */
function require_post(): void
{
    if (!is_post()) {
        redirect('');
    }
    csrf_check();
}

/* ------------------------------------------------------------ autentikasi */

function current_user(bool $refresh = false): ?array
{
    static $cache = false;
    if ($refresh) {
        $cache = false;
    }
    if ($cache !== false) {
        return $cache;
    }
    $cache = null;
    $id = (int) ($_SESSION['user_id'] ?? 0);
    if ($id > 0) {
        $user = User::find($id);
        if ($user !== null && (int) $user['is_active'] === 1) {
            $sessionHash = $_SESSION['auth_password_hash'] ?? null;
            if (!is_string($sessionHash) || !hash_equals((string) $user['password_hash'], $sessionHash)) {
                unset($_SESSION['user_id'], $_SESSION['active_role'], $_SESSION['role_confirmed'], $_SESSION['post_login_next'], $_SESSION['auth_password_hash']);
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_regenerate_id(true);
                }
                return null;
            }
            $user['roles'] = User::roles($id);
            $activeRole = (string) ($_SESSION['active_role'] ?? '');
            if (!empty($_SESSION['role_confirmed']) && !in_array($activeRole, $user['roles'], true)) {
                unset($_SESSION['active_role'], $_SESSION['role_confirmed']);
            }
            $cache = $user;
        } else {
            unset($_SESSION['user_id'], $_SESSION['active_role'], $_SESSION['role_confirmed'], $_SESSION['post_login_next'], $_SESSION['auth_password_hash']);
        }
    }
    return $cache;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function has_role(string $role): bool
{
    $user = current_user();
    return $user !== null && in_array($role, $user['roles'], true);
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['auth_password_hash'] = (string) $user['password_hash'];
    unset($_SESSION['active_role'], $_SESSION['role_confirmed'], $_SESSION['post_login_next']);
    $roles = User::roles((int) $user['id']);
    if (in_array('admin', $roles, true)) {
        $_SESSION['active_role'] = 'admin';
        $_SESSION['role_confirmed'] = true;
    } elseif (count($roles) === 1) {
        $_SESSION['active_role'] = $roles[0];
        $_SESSION['role_confirmed'] = true;
    }
}

function logout_user(): void
{
    RememberMeService::clearCookie();
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        flash('warning', 'Silakan masuk terlebih dahulu.');
        redirect('login.php?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/'));
    }
    return $user;
}

function require_role(string $role): array
{
    $user = require_login();
    if (!in_array($role, $user['roles'], true)) {
        if ($role === 'admin') {
            flash('error', 'Halaman ini khusus admin.');
            redirect('dashboard/index.php');
        }
        flash('warning', 'Aktifkan peran ' . ROLE_LABELS[$role] . ' pada akun Anda untuk membuka halaman tersebut.');
        redirect('profile.php');
    }

    $user = require_active_role();
    $activeRole = (string) ($_SESSION['active_role'] ?? '');
    if ($activeRole !== $role) {
        flash('warning', 'Untuk berganti peran aktif, keluar lalu masuk kembali dan pilih peran yang diinginkan.');
        redirect(dashboard_url($activeRole));
    }
    return $user;
}

/** Pastikan pengguna sudah memiliki satu peran aktif yang dipilih untuk sesi ini. */
function require_active_role(): array
{
    $user = require_login();
    $roles = $user['roles'];

    if (in_array('admin', $roles, true)) {
        $_SESSION['active_role'] = 'admin';
        $_SESSION['role_confirmed'] = true;
        return $user;
    }

    $activeRole = (string) ($_SESSION['active_role'] ?? '');
    if (!empty($_SESSION['role_confirmed']) && in_array($activeRole, $roles, true)) {
        return $user;
    }

    unset($_SESSION['active_role'], $_SESSION['role_confirmed']);
    if (count($roles) === 1) {
        $_SESSION['active_role'] = $roles[0];
        $_SESSION['role_confirmed'] = true;
        return $user;
    }

    flash('warning', 'Pilih peran terlebih dahulu untuk membuka dashboard.');
    redirect('choose-role.php');
}

function dashboard_url(string $role): string
{
    return url("dashboard/$role/index.php");
}

/* --------------------------------------------------------------- format */

function code(string $prefix, int|string $id): string
{
    return $prefix . '-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
}

function fmt_datetime(?string $dt): string
{
    if (!$dt) {
        return '-';
    }
    $t = strtotime($dt);
    return date('j', $t) . ' ' . MONTHS_ID[(int) date('n', $t)] . ' ' . date('Y', $t) . ', ' . date('H.i', $t);
}

function fmt_short(?string $dt): string
{
    if (!$dt) {
        return '-';
    }
    $t = strtotime($dt);
    return date('j', $t) . ' ' . MONTHS_ID[(int) date('n', $t)] . ', ' . date('H.i', $t);
}

/** Sisa waktu menuju batas pengambilan. */
function time_left(string $deadline): array
{
    $seconds = strtotime($deadline) - time();
    if ($seconds <= 0) {
        return ['seconds' => 0, 'text' => 'Sudah lewat', 'urgent' => true, 'expired' => true];
    }
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $text = $h > 0 ? "$h jam $m menit lagi" : "$m menit lagi";
    return ['seconds' => $seconds, 'text' => $text, 'urgent' => $seconds < 3 * 3600, 'expired' => false];
}

function plural_porsi(int $n): string
{
    return $n . ' porsi';
}

function condition_label(string $c): string
{
    return ['segar' => 'Segar', 'dimasak_hari_ini' => 'Dimasak hari ini', 'kemasan_tertutup' => 'Kemasan tertutup', 'beku' => 'Beku'][$c] ?? $c;
}

function halal_info_label(string $info): string
{
    return [
        'belum_dicantumkan' => 'Informasi halal belum dicantumkan',
        'pernyataan_halal' => 'Donatur menyatakan halal',
        'ada_bahan_non_halal' => 'Donatur mencantumkan bahan non-halal',
    ][$info] ?? 'Informasi halal belum dicantumkan';
}

function method_label(string $m): string
{
    return $m === 'antar_relawan' ? 'Diantar relawan' : 'Ambil sendiri';
}

/** Lencana status: warna + ikon + teks, tidak bergantung pada warna saja. */
function status_badge(string $status): string
{
    static $map = [
        // makanan
        'tersedia' => ['good', '✓', 'Tersedia'], 'habis' => ['neutral', '–', 'Habis'], 'kedaluwarsa' => ['bad', '✕', 'Kedaluwarsa'],
        'ditutup' => ['neutral', '–', 'Ditutup'], 'dihapus' => ['neutral', '–', 'Dihapus'],
        // permintaan
        'menunggu' => ['warn', '!', 'Menunggu'], 'dikonfirmasi' => ['good', '✓', 'Dikonfirmasi'], 'ditolak' => ['bad', '✕', 'Ditolak'],
        'dibatalkan' => ['neutral', '–', 'Dibatalkan'], 'selesai' => ['done', '✓', 'Selesai'],
        // pengantaran
        'ditugaskan' => ['info', '→', 'Ditugaskan'], 'dijemput' => ['info', '→', 'Dijemput'], 'diantar' => ['info', '✓', 'Sudah diantar'], 'batal' => ['neutral', '–', 'Batal'],
    ];
    [$tone, $icon, $label] = $map[$status] ?? ['neutral', '–', ucfirst($status)];
    return '<span class="badge badge-' . $tone . '"><span aria-hidden="true">' . $icon . '</span> ' . e($label) . '</span>';
}

function stars(int $rating): string
{
    return '<span class="stars" role="img" aria-label="' . $rating . ' dari 5 bintang">' . str_repeat('★', $rating) . str_repeat('☆', 5 - $rating) . '</span>';
}

/** Visual makanan: foto bila ada, selain itu ikon kategori. */
function food_visual(array $food, string $class = 'food-photo'): string
{
    $src = upload_url($food['photo'] ?? null);
    if ($src !== null) {
        return '<div class="' . $class . '"><img src="' . e($src) . '" alt="' . e($food['title']) . '" loading="lazy"></div>';
    }
    return '<div class="' . $class . ' is-placeholder" aria-hidden="true"><span>' . e($food['category_icon'] ?? '🍽️') . '</span></div>';
}

/** Batang horizontal satu seri: nilai selalu terlihat di samping label (berfungsi juga sebagai tabel). */
function bar_chart(array $rows, string $labelKey, string $valueKey, string $unit = 'porsi', string $title = ''): string
{
    if (!$rows) {
        return '<p class="empty">Belum ada data untuk ditampilkan.</p>';
    }
    $max = max(1, (int) max(array_map(static fn(array $r): int => (int) $r[$valueKey], $rows)));
    $html = '<ul class="bars" role="list" aria-label="' . e($title) . '">';
    foreach ($rows as $r) {
        $v = (int) $r[$valueKey];
        $pct = $v > 0 ? max(2, round($v / $max * 100)) : 0;
        $html .= '<li class="bar-row" title="' . e($r[$labelKey]) . ': ' . $v . ' ' . e($unit) . '">'
            . '<span class="bar-label">' . e($r[$labelKey]) . '</span>'
            . '<span class="bar-track"><span class="bar-fill" style="width:' . $pct . '%"></span></span>'
            . '<span class="bar-value">' . $v . '</span></li>';
    }
    return $html . '</ul>';
}

/** <option> bertingkat dari daftar datar (id, name, depth). */
function tree_options(array $flat, int|string|null $selected = null, bool $skipRoot = false, array $disabled = []): string
{
    $html = '';
    foreach ($flat as $n) {
        if ($skipRoot && $n['depth'] === 0) {
            continue;
        }
        $depth = $skipRoot ? $n['depth'] - 1 : $n['depth'];
        $label = str_repeat('— ', max(0, $depth)) . ($n['meta']['icon'] ?? '') . ' ' . $n['name'];
        $html .= '<option value="' . (int) $n['id'] . '"' . ((string) $selected === (string) $n['id'] ? ' selected' : '')
            . (in_array($n['id'], $disabled, true) ? ' disabled' : '') . '>' . e(trim($label)) . '</option>';
    }
    return $html;
}

/* ------------------------------------------------------- navigasi balik & geo */

/** Field tersembunyi agar setelah POST pengguna kembali ke halaman asalnya. */
function back_field(?string $target = null): string
{
    return '<input type="hidden" name="_back" value="' . e($target ?? ($_SERVER['REQUEST_URI'] ?? '')) . '">';
}

/** Redirect ke halaman asal (aman dari open redirect), atau ke $fallback. */
function back_to(string $fallback): never
{
    $next = safe_next((string) input('_back', ''));
    redirect($next ?? $fallback);
}

/** Jarak garis lurus antar dua koordinat (km). */
function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($a)));
}
