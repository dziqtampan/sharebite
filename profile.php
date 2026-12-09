<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

$user = require_login();
$isAdmin = in_array('admin', $user['roles'], true);
$errors = [];

if (is_post()) {
    csrf_check();
    $errors = AuthController::updateProfile($user, $_POST);
    if (!$errors) {
        flash('success', 'Profil diperbarui.');
        redirect('profile.php');
    }
    remember_input($_POST);
}

$roleInfo = [
    'donor' => ['Donatur', 'Bagikan makanan dan kelola permintaan.', 'public/assets/img/brand/donatur-ikon.svg'],
    'receiver' => ['Penerima', 'Temukan makanan dan ajukan permintaan.', 'public/assets/img/brand/penerima-ikon.svg'],
    'volunteer' => ['Relawan', 'Bantu antar makanan ke penerima.', 'public/assets/img/brand/relawan-ikon.svg'],
];
$roles = $errors ? (array) old('roles', []) : $user['roles'];
$roleLabels = array_map(static fn(string $role): string => ROLE_LABELS[$role] ?? ucfirst($role), $user['roles']);
$initial = mb_strtoupper(mb_substr(trim((string) $user['name']), 0, 1));

page_start('Profil & peran', ['heading' => 'Profil & peran', 'lead' => 'Kelola informasi akun, lokasi, dan peran ShareBite Anda.']);
?>
<div class="container profile-page">
    <div class="profile-layout">
        <aside class="profile-aside" aria-label="Ringkasan akun">
            <section class="card profile-identity">
                <div class="profile-avatar" aria-hidden="true"><?= e($initial) ?></div>
                <p class="profile-kicker">Akun ShareBite</p>
                <h2><?= e($user['name']) ?></h2>
                <p class="profile-email"><?= e($user['email']) ?></p>
                <div class="profile-role-pills" aria-label="Peran aktif">
                    <?php foreach ($roleLabels as $roleLabel): ?><span class="profile-role-pill"><?= e($roleLabel) ?></span><?php endforeach; ?>
                </div>
                <div class="profile-summary-note">
                    <strong>Data akun</strong>
                    <span>Email digunakan untuk masuk dan menerima informasi akun.</span>
                </div>
            </section>
            <section class="card profile-tip">
                <span class="profile-tip-icon" aria-hidden="true">✓</span>
                <div>
                    <h3>Profil yang lengkap membantu</h3>
                    <p class="muted small">Lokasi dan nomor telepon memudahkan koordinasi saat berbagi makanan.</p>
                </div>
            </section>
        </aside>

        <section class="card profile-form-card" aria-labelledby="profile-form-title">
            <div class="profile-form-heading">
                <p class="profile-kicker">Informasi pribadi</p>
                <h2 id="profile-form-title">Perbarui profil</h2>
                <p class="muted">Simpan data terbaru agar koordinasi berbagi makanan berjalan lancar.</p>
            </div>
            <?php if ($errors): ?><div class="alert alert-error" role="alert"><ul class="error-list"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <form method="post" action="<?= e(url('profile.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="profile-field-grid">
                    <div class="field profile-field-wide">
                        <label for="name">Nama lengkap</label>
                        <input id="name" type="text" name="name" value="<?= e($errors ? old('name') : $user['name']) ?>" maxlength="100" autocomplete="name" required>
                    </div>
                    <div class="field">
                        <label for="location_id">Kecamatan</label>
                        <select id="location_id" name="location_id" required><?= kecamatan_options($errors ? old('location_id') : $user['location_id'], 'Pilih kecamatan') ?></select>
                    </div>
                    <div class="field">
                        <label for="phone">Nomor telepon <span class="profile-optional">Opsional</span></label>
                        <input id="phone" type="tel" name="phone" value="<?= e($errors ? old('phone') : $user['phone']) ?>" autocomplete="tel" inputmode="tel">
                    </div>
                    <div class="field profile-field-wide">
                        <label for="address">Alamat</label>
                        <input id="address" type="text" name="address" value="<?= e($errors ? old('address') : $user['address']) ?>" maxlength="255" autocomplete="street-address" placeholder="Nama jalan, nomor rumah, atau patokan">
                    </div>
                </div>

                <?php if (!$isAdmin): ?>
                    <fieldset class="profile-role-section">
                        <legend>Peran akun</legend>
                        <p class="muted small">Pilih semua peran yang ingin digunakan.</p>
                        <div class="profile-role-grid">
                            <?php foreach ($roleInfo as $key => [$label, $desc, $icon]): ?>
                                <label class="profile-role-option">
                                    <input type="checkbox" name="roles[]" value="<?= e($key) ?>"<?= in_array($key, $roles, true) ? ' checked' : '' ?>>
                                    <span class="profile-role-icon"><img src="<?= e(url($icon)) ?>" alt="" loading="lazy"></span>
                                    <span class="profile-role-copy"><strong><?= e($label) ?></strong><span><?= e($desc) ?></span></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                <?php else: ?>
                    <p class="profile-admin-note">Peran admin dikelola oleh administrator sistem.</p>
                <?php endif; ?>

                <div class="profile-form-actions">
                    <p class="muted small">Perubahan tersimpan pada akun ShareBite Anda.</p>
                    <button class="btn btn-primary" type="submit">Simpan perubahan</button>
                </div>
            </form>
        </section>
    </div>
</div>
<?php page_end();
