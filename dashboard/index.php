<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

// Pintu masuk dashboard: arahkan ke dashboard sesuai peran aktif.
$user = require_login();
$role = (string) ($_SESSION['active_role'] ?? '');
if (!in_array($role, $user['roles'], true)) {
    $role = '';
    foreach (['admin', 'donor', 'receiver', 'volunteer'] as $r) {
        if (in_array($r, $user['roles'], true)) {
            $role = $r;
            break;
        }
    }
}
if ($role === '') {
    flash('warning', 'Akun Anda belum memiliki peran. Pilih peran terlebih dahulu.');
    redirect('profile.php');
}
redirect("dashboard/$role/index.php");
