<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

if (is_logged_in()) {
    redirect('profile.php');
}

if (is_post()) {
    csrf_check();
    PasswordResetService::request((string) input('email', ''));
    flash('success', 'Jika email tersebut terdaftar, tautan reset akan dikirim. Periksa kotak masuk dan folder spam.');
    redirect('forgot-password.php');
}

page_start('Lupa kata sandi', ['nav' => 'login', 'heading' => 'Atur ulang kata sandi', 'lead' => 'Masukkan email akun Anda. Jika terdaftar, kami akan mengirim tautan untuk membuat kata sandi baru.']);
?>
<div class="container" style="padding:2rem 0 3rem">
    <section class="card form-card narrow">
        <form method="post" action="<?= e(url('forgot-password.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="field"><label for="email">Email akun</label><input id="email" type="email" name="email" autocomplete="email" maxlength="150" required autofocus></div>
            <button class="btn btn-primary" style="width:100%" type="submit">Kirim tautan reset</button>
        </form>
        <p class="muted small" style="margin:1rem 0 0"><a href="<?= e(url('login.php')) ?>">Kembali ke halaman masuk</a></p>
    </section>
</div>
<?php page_end();
