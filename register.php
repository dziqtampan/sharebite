<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard/index.php');
}

$errors = [];
if (is_post()) {
    csrf_check();
    $result = AuthController::register($_POST);
    if ($result['id'] !== null) {
        login_user(User::find($result['id']));
        flash('success', 'Akun berhasil dibuat. Selamat bergabung di ShareBite!');
        redirect('dashboard/index.php');
    }
    $errors = $result['errors'];
    remember_input($_POST);
}
$selectedRoles = (array) old('roles', ['receiver']);

$roleInfo = [
    'donor' => ['Donatur', 'Memposting makanan berlebih dan mengelola permintaan.'],
    'receiver' => ['Penerima', 'Mencari makanan dan mengajukan permintaan.'],
    'volunteer' => ['Relawan', 'Mengantar makanan dari donatur ke penerima.'],
];

page_start('Daftar', ['nav' => 'login']);
?>
<div class="container" style="padding:2rem 0 3rem">
    <div class="card form-card">
        <h1 style="font-size:1.7rem">Buat akun ShareBite</h1>
        <p class="muted">Gratis untuk semua orang. Satu akun boleh memiliki beberapa peran.</p>
        <?php if ($errors): ?>
            <div class="alert alert-error" role="alert"><strong>Periksa kembali isian Anda:</strong><ul class="error-list"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post" action="<?= e(url('register.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="field-row">
                <div class="field"><label for="name">Nama lengkap / organisasi</label><input id="name" type="text" name="name" autocomplete="name" value="<?= e(old('name')) ?>" maxlength="100" required></div>
                <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" autocomplete="email" value="<?= e(old('email')) ?>" maxlength="150" required></div>
            </div>
            <div class="field-row">
                <div class="field"><label for="password">Kata sandi</label><input id="password" type="password" name="password" autocomplete="new-password" minlength="8" required><p class="help">Minimal 8 karakter.</p></div>
                <div class="field"><label for="password_confirm">Ulangi kata sandi</label><input id="password_confirm" type="password" name="password_confirm" autocomplete="new-password" required></div>
            </div>
            <fieldset class="checks">
                <legend>Saya ingin menjadi</legend>
                <?php foreach ($roleInfo as $key => [$label, $desc]): ?>
                    <label class="check"><input type="checkbox" name="roles[]" value="<?= e($key) ?>"<?= in_array($key, $selectedRoles, true) ? ' checked' : '' ?>><span><strong><?= e($label) ?></strong><span class="muted small"><?= e($desc) ?></span></span></label>
                <?php endforeach; ?>
            </fieldset>
            <div class="field-row" style="margin-top:1rem">
                <div class="field"><label for="location_id">Kecamatan</label><select id="location_id" name="location_id" required><?= kecamatan_options(old('location_id'), 'Pilih kecamatan') ?></select></div>
                <div class="field"><label for="phone">Nomor telepon (opsional)</label><input id="phone" type="tel" name="phone" autocomplete="tel" value="<?= e(old('phone')) ?>"></div>
            </div>
            <div class="field"><label for="address">Alamat (opsional)</label><input id="address" type="text" name="address" autocomplete="street-address" value="<?= e(old('address')) ?>" maxlength="255"></div>
            <div class="form-actions"><button class="btn btn-primary" type="submit">Daftar</button><a class="btn" href="<?= e(url('login.php')) ?>">Sudah punya akun</a></div>
        </form>
    </div>
</div>
<?php page_end();
