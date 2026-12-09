<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

// Pintu masuk dashboard: hanya mengarahkan ke peran yang dipilih untuk sesi ini.
$user = require_active_role();
$role = (string) ($_SESSION['active_role'] ?? '');
if ($role === '') {
    flash('warning', 'Akun Anda belum memiliki peran. Hubungi admin ShareBite.');
    redirect('profile.php');
}
redirect("dashboard/$role/index.php");
