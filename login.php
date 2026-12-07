<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

$next = safe_next((string) input('next', ''));
if (is_logged_in()) {
    redirect($next ?? 'dashboard/index.php');
}

$error = null;
$passwordReset = input('password_reset') === '1';
if (is_post()) {
    csrf_check();
    $result = AuthController::login(mb_strtolower((string) input('email', '')), (string) ($_POST['password'] ?? ''));
    if ($result['user'] !== null) {
        login_user($result['user']);
        flash('success', 'Selamat datang kembali, ' . strtok((string) $result['user']['name'], ' ') . '!');
        redirect($next ?? 'dashboard/index.php');
    }
    $error = $result['error'];
    remember_input($_POST);
}

page_start('Masuk', ['nav' => 'login']);
?>
<div class="container" style="padding:2rem 0 3rem">
    <div class="card form-card narrow">
        <h1 style="font-size:1.7rem">Masuk ke ShareBite</h1>
        <?php if ($passwordReset): ?><div class="alert alert-success" role="status">Kata sandi berhasil diatur ulang. Silakan masuk dengan kata sandi baru.</div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="<?= e(url('login.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <?php if ($next): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>
            <div class="field"><label for="email">Email</label>
                <input id="email" type="email" name="email" autocomplete="email" value="<?= e(old('email')) ?>" required autofocus></div>
            <div class="field"><label for="password">Kata sandi</label>
                <input id="password" type="password" name="password" autocomplete="current-password" required></div>
            <button class="btn btn-primary" style="width:100%" type="submit">Masuk</button>
        </form>
        <p class="muted small" style="margin:.75rem 0 0"><a href="<?= e(url('forgot-password.php')) ?>">Lupa kata sandi?</a></p>
        <p class="muted small" style="margin:1rem 0 0">Belum punya akun? <a href="<?= e(url('register.php')) ?>">Daftar</a>.</p>
        <details class="small" style="margin-top:1rem">
            <summary>Akun demo (untuk pengujian)</summary>
            <ul class="plain-list" style="margin-top:.5rem">
                <li><code>admin@sharebite.test</code> / <code>admin123</code></li>
                <li><code>donor1@sharebite.test</code>, <code>receiver1@sharebite.test</code>, <code>volunteer1@sharebite.test</code>, <code>multi@sharebite.test</code> / <code>password123</code></li>
            </ul>
        </details>
    </div>
</div>
<?php page_end();
