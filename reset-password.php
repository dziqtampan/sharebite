<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, max-age=0');

$token = (string) ($_GET['oobCode'] ?? $_GET['token'] ?? '');
$mode = (string) ($_GET['mode'] ?? '');
$actionApiKey = (string) ($_GET['apiKey'] ?? '');
$validAction = ($mode === '' || $mode === 'resetPassword')
    && ($actionApiKey === '' || (FirebaseAuthService::enabled() && hash_equals(FIREBASE_API_KEY, $actionApiKey)));
$errors = [];
if (is_post()) {
    csrf_check();
    $token = (string) ($_POST['oobCode'] ?? $_POST['token'] ?? '');
    $mode = (string) ($_POST['mode'] ?? '');
    $actionApiKey = (string) ($_POST['apiKey'] ?? '');
    $validAction = ($mode === '' || $mode === 'resetPassword')
        && ($actionApiKey === '' || (FirebaseAuthService::enabled() && hash_equals(FIREBASE_API_KEY, $actionApiKey)));
    $errors = $validAction
        ? PasswordResetService::reset(
            $token,
            (string) ($_POST['password'] ?? ''),
            (string) ($_POST['password_confirm'] ?? '')
        )
        : ['Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.'];
    if (!$errors) {
        logout_user();
        redirect('login.php?password_reset=1');
    }
}
$validToken = $validAction && PasswordResetService::verify($token) !== null;

page_start('Kata sandi baru', ['nav' => 'login', 'heading' => 'Buat kata sandi baru', 'lead' => 'Pilih kata sandi baru untuk akun ShareBite Anda.']);
?>
<div class="container" style="padding:2rem 0 3rem">
    <section class="card form-card narrow">
        <?php if ($errors): ?><div class="alert alert-error" role="alert"><ul class="error-list"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <?php if ($validToken): ?>
            <form method="post" action="<?= e(url('reset-password.php')) ?>" novalidate>
                <?= csrf_field() ?><input type="hidden" name="oobCode" value="<?= e($token) ?>">
                <input type="hidden" name="mode" value="<?= e($mode) ?>">
                <input type="hidden" name="apiKey" value="<?= e($actionApiKey) ?>">
                <div class="field"><label for="password">Kata sandi baru</label><input id="password" type="password" name="password" autocomplete="new-password" minlength="8" required><p class="help">Minimal 8 karakter.</p></div>
                <div class="field"><label for="password_confirm">Ulangi kata sandi baru</label><input id="password_confirm" type="password" name="password_confirm" autocomplete="new-password" required></div>
                <button class="btn btn-primary" style="width:100%" type="submit">Simpan kata sandi baru</button>
            </form>
        <?php else: ?>
            <p class="alert alert-warning" role="status">Tautan reset tidak valid atau sudah kedaluwarsa.</p>
            <a class="btn btn-primary" href="<?= e(url('forgot-password.php')) ?>">Minta tautan baru</a>
        <?php endif; ?>
    </section>
</div>
<?php page_end();
