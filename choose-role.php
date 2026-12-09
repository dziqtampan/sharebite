<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

$user = require_login();
$roles = $user['roles'];

if (in_array('admin', $roles, true)) {
    $_SESSION['active_role'] = 'admin';
    $_SESSION['role_confirmed'] = true;
    redirect('dashboard/admin/index.php');
}
if (count($roles) === 1) {
    $_SESSION['active_role'] = $roles[0];
    $_SESSION['role_confirmed'] = true;
    redirect(dashboard_url($roles[0]));
}
if (!empty($_SESSION['role_confirmed']) && in_array((string) ($_SESSION['active_role'] ?? ''), $roles, true)) {
    redirect(dashboard_url((string) $_SESSION['active_role']));
}

$error = null;
$selectedRole = '';
if (is_post()) {
    csrf_check();
    $selectedRole = trim((string) ($_POST['role'] ?? ''));
    if (!in_array($selectedRole, $roles, true)) {
        $error = 'Pilih peran yang terdaftar pada akun Anda.';
    } else {
        session_regenerate_id(true);
        $_SESSION['active_role'] = $selectedRole;
        $_SESSION['role_confirmed'] = true;
        $next = safe_next((string) ($_SESSION['post_login_next'] ?? ''));
        unset($_SESSION['post_login_next']);
        if ($next !== null && preg_match('~^dashboard/' . preg_quote($selectedRole, '~') . '/~', ltrim($next, '/'))) {
            redirect($next);
        }
        redirect(dashboard_url($selectedRole));
    }
}

$roleInfo = [
    'donor' => ['Donatur', 'Bagikan makanan dan kelola permintaan.', 'img/brand/donatur-ikon.svg'],
    'receiver' => ['Penerima', 'Temukan makanan dan ajukan permintaan.', 'img/brand/penerima-ikon.svg'],
    'volunteer' => ['Relawan', 'Bantu mengantarkan makanan kepada penerima.', 'img/brand/relawan-ikon.svg'],
];
page_start('Pilih peran', ['heading' => 'Bagaimana kamu ingin menggunakan ShareBite?', 'lead' => 'Pilih satu peran untuk sesi ini. Untuk berganti peran, keluar lalu masuk kembali.']);
?>
<div class="container role-choice-page">
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$roles): ?>
        <div class="alert alert-warning" role="status">Akun Anda belum memiliki peran. Perbarui profil atau hubungi admin ShareBite.</div>
        <a class="btn btn-primary" href="<?= e(url('profile.php')) ?>">Buka profil</a>
    <?php else: ?>
        <form class="role-choice-form" method="post" action="<?= e(url('choose-role.php')) ?>">
            <?= csrf_field() ?>
            <fieldset class="role-choice-grid">
                <legend class="sr-only">Pilih satu peran aktif</legend>
                <?php foreach ($roleInfo as $key => [$label, $description, $icon]): $enabled = in_array($key, $roles, true); ?>
                    <label class="role-choice-card<?= $enabled ? '' : ' is-disabled' ?>">
                        <input type="radio" name="role" value="<?= e($key) ?>"<?= $enabled ? '' : ' disabled' ?><?= $selectedRole === $key ? ' checked' : '' ?> required>
                        <span class="role-choice-icon" aria-hidden="true"><img src="<?= e(asset($icon)) ?>" alt="" width="120" height="120"></span>
                        <span class="role-choice-copy"><strong><?= e($label) ?></strong><span><?= e($description) ?></span><small><?= $enabled ? 'Pilih untuk melanjutkan' : 'Belum terdaftar di akun ini' ?></small></span>
                        <span class="role-choice-check" aria-hidden="true">✓</span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <button class="btn btn-primary role-choice-submit" type="submit">Lanjut ke dashboard <span aria-hidden="true">→</span></button>
        </form>
    <?php endif; ?>
</div>
<?php page_end();
