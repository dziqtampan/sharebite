<?php
declare(strict_types=1);

/**
 * Konfigurasi & bootstrap ShareBite.
 * Dimuat di awal setiap halaman: konstanta, autoloader, sesi, dan fungsi bantu.
 *
 * Untuk mengubah pengaturan database tanpa menyunting file ini, buat file
 * app/config/config.local.php yang berisi define('DB_USER', '...'); dst.
 */

if (defined('SHAREBITE_BOOTED')) {
    return;
}
define('SHAREBITE_BOOTED', true);

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'ShareBite');
define('APP_TAGLINE', 'Share More, Waste Less.');
define('ROOT_PATH', dirname(__DIR__, 2));
define('APP_PATH', ROOT_PATH . '/app');
define('STORAGE_PATH', ROOT_PATH . '/storage');
define('UPLOAD_PATH', ROOT_PATH . '/public/uploads/foods');

// Pengaturan lokal opsional (tidak perlu di-commit ke GitHub).
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

// Database (bawaan XAMPP: user root tanpa password).
defined('DB_HOST') || define('DB_HOST', getenv('SHAREBITE_DB_HOST') ?: '127.0.0.1');
defined('DB_PORT') || define('DB_PORT', (int) (getenv('SHAREBITE_DB_PORT') ?: 3307));
defined('DB_NAME') || define('DB_NAME', getenv('SHAREBITE_DB_NAME') ?: 'sharebite');
defined('DB_USER') || define('DB_USER', getenv('SHAREBITE_DB_USER') ?: 'root');
defined('DB_PASS') || define('DB_PASS', getenv('SHAREBITE_DB_PASS') ?: '');
defined('DB_DSN')  || define('DB_DSN', getenv('SHAREBITE_DB_DSN') ?: ''); // diisi hanya untuk pengujian (mis. sqlite:...)

// Media logging struktur data.
defined('LOG_TO_TERMINAL') || define('LOG_TO_TERMINAL', true);
defined('LOG_TO_DATABASE') || define('LOG_TO_DATABASE', true);
defined('APP_DEBUG')       || define('APP_DEBUG', true);

// Aturan bisnis.
defined('MAX_REQUEST_PORTIONS') || define('MAX_REQUEST_PORTIONS', 10);   // porsi maksimum per permintaan
defined('UPLOAD_MAX_BYTES')     || define('UPLOAD_MAX_BYTES', 2 * 1024 * 1024); // foto makanan maks. 2 MB

ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);

// BASE_URL otomatis: mis. "/ShareBite" di XAMPP, "" bila root server = folder proyek (php -S).
if (!defined('BASE_URL')) {
    $docRoot = rtrim(str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
    $root = str_replace('\\', '/', ROOT_PATH);
    define('BASE_URL', ($docRoot !== '' && stripos($root, $docRoot) === 0) ? rtrim(substr($root, strlen($docRoot)), '/') : '');
}

// Tautan reset memakai URL tetap agar tidak bisa diarahkan lewat Host header.
defined('APP_URL') || define('APP_URL', rtrim(getenv('SHAREBITE_APP_URL') ?: 'http://localhost' . BASE_URL, '/'));
defined('MAIL_FROM') || define('MAIL_FROM', getenv('SHAREBITE_MAIL_FROM') ?: 'no-reply@localhost.localdomain');
defined('FIREBASE_API_KEY') || define('FIREBASE_API_KEY', getenv('SHAREBITE_FIREBASE_API_KEY') ?: '');
defined('SUPPORT_EMAIL') || define('SUPPORT_EMAIL', getenv('SHAREBITE_SUPPORT_EMAIL') ?: 'ahmaddamar200@gmail.com');
defined('SUPPORT_WHATSAPP') || define('SUPPORT_WHATSAPP', getenv('SHAREBITE_SUPPORT_WHATSAPP') ?: '6285865709941');
defined('SUPPORT_HOURS') || define('SUPPORT_HOURS', getenv('SHAREBITE_SUPPORT_HOURS') ?: '[JAM]');

// Autoloader: nama file = nama kelas.
spl_autoload_register(static function (string $class): void {
    foreach (['structures', 'services', 'models', 'controllers', 'config'] as $dir) {
        $file = APP_PATH . "/$dir/$class.php";
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

// Sesi (harus setelah autoloader agar objek struktur data di sesi bisa di-unserialize).
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_name('sharebite_session');
    // Keep server-side session data long enough for the optional 30-day cookie.
    // Without "Ingat Saya", the browser still receives a session-only cookie.
    ini_set('session.gc_maxlifetime', '2592000');
    $secureCookie = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secureCookie, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
if (!isset($_SESSION)) {
    $_SESSION = [];
}

require_once APP_PATH . '/helpers.php';
require_once APP_PATH . '/views/layout.php';
require_once APP_PATH . '/views/components.php';
