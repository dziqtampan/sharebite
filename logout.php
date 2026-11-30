<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

// Keluar hanya lewat POST + token CSRF agar tidak bisa dipicu dari tautan/gambar situs lain.
if (is_post()) {
    csrf_check();
    logout_user();
    session_start();
    flash('success', 'Anda telah keluar. Sampai jumpa!');
}
redirect('');
