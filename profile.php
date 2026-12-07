<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

$user = require_login();
$isAdmin = in_array('admin', $user['roles'], true);
$errors = [];
$pwErrors = [];

if (is_post()) {
    csrf_check();
    if (input('action') === 'password') {
        $pwErrors = AuthController::changePassword($user, (string) ($_POST['current'] ?? ''), (string) ($_POST['new'] ?? ''), (string) ($_POST['confirm'] ?? ''));
        if (!$pwErrors) {
            login_user(User::find((int) $user['id']));
            flash('success', 'Kata sandi berhasil diubah.');
            redirect('profile.php');
        }
    } else {
        $errors = AuthController::updateProfile($user, $_POST);
        if (!$errors) {
            flash('success', 'Profil diperbarui.');
            redirect('profile.php');
        }
        remember_input($_POST);
    }
}

$roleInfo = [
    'donor' => ['Donatur', 'Memposting makanan berlebih dan mengelola permintaan.'],
    'receiver' => ['Penerima', 'Mencari makanan dan mengajukan permintaan.'],
    'volunteer' => ['Relawan', 'Mengantar makanan dari donatur ke penerima.'],
];
$roles = $errors ? (array) old('roles', []) : $user['roles'];

page_start('Profil & peran', ['heading' => 'Profil & peran', 'lead' => 'Perbarui data diri, lokasi, dan peran akun Anda.']);
?>
<div class="container" style="padding-bottom:2rem">
    <div class="grid grid-2" style="align-items:start">
        <section class="card">
            <h2>Data akun</h2>
            <p class="muted small">Email: <strong><?= e($user['email']) ?></strong> · Peran: <?= e(implode(', ', array_map(static fn($r) => ROLE_LABELS[$r], $user['roles']))) ?></p>
            <?php if ($errors): ?><div class="alert alert-error" role="alert"><ul class="error-list"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <form method="post" action="<?= e(url('profile.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="field"><label for="name">Nama</label><input id="name" type="text" name="name" value="<?= e($errors ? old('name') : $user['name']) ?>" maxlength="100" required></div>
                <div class="field-row">
                    <div class="field"><label for="location_id">Kecamatan</label><select id="location_id" name="location_id" required><?= kecamatan_options($errors ? old('location_id') : $user['location_id'], 'Pilih kecamatan') ?></select></div>
                    <div class="field"><label for="phone">Telepon</label><input id="phone" type="tel" name="phone" value="<?= e($errors ? old('phone') : $user['phone']) ?>"></div>
                </div>
                <div class="field"><label for="address">Alamat</label><input id="address" type="text" name="address" value="<?= e($errors ? old('address') : $user['address']) ?>" maxlength="255"></div>
                <?php if (!$isAdmin): ?>
                    <fieldset class="checks">
                        <legend>Peran saya</legend>
                        <?php foreach ($roleInfo as $key => [$label, $desc]): ?>
                            <label class="check"><input type="checkbox" name="roles[]" value="<?= e($key) ?>"<?= in_array($key, $roles, true) ? ' checked' : '' ?>><span><strong><?= e($label) ?></strong><span class="muted small"><?= e($desc) ?></span></span></label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endif; ?>
                <button class="btn btn-primary" type="submit">Simpan perubahan</button>
            </form>
        </section>
        <section class="card">
            <h2>Ubah kata sandi</h2>
            <?php if ($pwErrors): ?><div class="alert alert-error" role="alert"><ul class="error-list"><?php foreach ($pwErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <form method="post" action="<?= e(url('profile.php')) ?>" novalidate>
                <?= csrf_field() ?><input type="hidden" name="action" value="password">
                <div class="field"><label for="current">Kata sandi saat ini</label><input id="current" type="password" name="current" autocomplete="current-password" required></div>
                <div class="field"><label for="new">Kata sandi baru</label><input id="new" type="password" name="new" autocomplete="new-password" minlength="8" required><p class="help">Minimal 8 karakter.</p></div>
                <div class="field"><label for="confirm">Ulangi kata sandi baru</label><input id="confirm" type="password" name="confirm" autocomplete="new-password" required></div>
                <button class="btn" type="submit">Ubah kata sandi</button>
            </form>
        </section>
    </div>
</div>
<?php page_end();
