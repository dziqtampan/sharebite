<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/helpers.php';

// Penanganan error global yang ramah (mis. database belum di-import)
set_exception_handler(function (Throwable $e): void {
    error_log('[ShareBite] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    $isDb = $e instanceof PDOException;
    $msg = $isDb
        ? 'Tidak dapat terhubung ke database. Pastikan MySQL (XAMPP) berjalan, file database/sharebite.sql sudah di-import, dan kredensial di app/config/config.php sudah benar.'
        : 'Terjadi kesalahan pada server.';
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'message' => $msg]);
        return;
    }
    $detail = ini_get('display_errors') ? '<pre style="white-space:pre-wrap">' . htmlspecialchars($e->getMessage()) . '</pre>' : '';
    echo '<!doctype html><meta charset="utf-8"><title>Error</title><body style="font-family:system-ui;max-width:640px;margin:10vh auto;padding:0 1rem">'
        . '<h1>🌱 ShareBite</h1><h2>Ups, ada masalah</h2><p>' . htmlspecialchars($msg) . '</p>' . $detail . '</body>';
});

// Autoloader sederhana: cari kelas di folder structures, services, models, controllers
spl_autoload_register(function (string $class): void {
    foreach (['structures', 'services', 'models', 'controllers'] as $dir) {
        $file = APP_PATH . '/' . $dir . '/' . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});
