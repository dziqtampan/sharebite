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
        flash('success', 'Akun berhasil dibuat. Silakan masuk dengan email dan kata sandi Anda.');
        redirect('login.php');
    }
    $errors = $result['errors'];
    remember_input($_POST);
}

$selectedRoles = (array) old('roles', []);
$initialStep = 1;
if ($errors) {
    $message = implode(' ', $errors);
    if (preg_match('/kecamatan|lokasi|telepon|alamat/i', $message)) {
        $initialStep = 3;
    } elseif (preg_match('/peran/i', $message)) {
        $initialStep = 2;
    }
}

$roleInfo = [
    'donor' => ['Donatur', 'Bagikan makanan layak konsumsi.', 'img/brand/donatur-ikon.svg'],
    'receiver' => ['Penerima', 'Cari dan ajukan permintaan makanan.', 'img/brand/penerima-ikon.svg'],
    'volunteer' => ['Relawan', 'Bantu mengantarkan makanan.', 'img/brand/relawan-ikon.svg'],
];
$stepTitles = [1 => 'Data akun', 2 => 'Pilih peran', 3 => 'Lokasi'];

page_start('Daftar', ['nav' => 'register']);
?>
<div class="container register-page" data-register-initial-step="<?= $initialStep ?>">
    <header class="register-intro">
        <div>
            <p class="register-eyebrow">Gabung bersama ShareBite</p>
            <h1>Buat akun, mulai berbagi.</h1>
            <p>Daftar gratis untuk membagikan makanan, menemukan makanan, atau membantu pengantaran di sekitar Surabaya.</p>
        </div>
        <span class="register-free-badge"><span aria-hidden="true">✦</span> Gratis · Satu akun, hingga tiga peran</span>
    </header>

    <div class="register-layout">
        <section class="card register-form-card" aria-labelledby="register-form-title">
            <div class="register-card-heading">
                <span class="register-heading-mark" id="register-step-number" aria-hidden="true"><?= sprintf('%02d', $initialStep) ?></span>
                <div><h2 id="register-form-title">Buat akun ShareBite</h2><p id="register-step-copy">Isi data dasar untuk membuat akun.</p></div>
            </div>

            <nav class="register-progress" aria-label="Progres pendaftaran">
                <ol>
                    <?php foreach ($stepTitles as $number => $title): ?>
                        <li data-register-progress="<?= $number ?>"<?= $initialStep === $number ? ' aria-current="step"' : '' ?>><span class="register-progress-number"><?= $number ?></span><span><?= e($title) ?></span></li>
                    <?php endforeach; ?>
                </ol>
                <div class="register-progress-track" role="progressbar" aria-label="Progres pendaftaran" aria-valuemin="1" aria-valuemax="3" aria-valuenow="<?= $initialStep ?>"><span style="width:<?= (int) round(($initialStep / 3) * 100) ?>%"></span></div>
            </nav>
            <p class="register-step-live sr-only" aria-live="polite" aria-atomic="true"></p>

            <?php if ($errors): ?>
                <div class="alert alert-error register-errors" role="alert"><strong>Periksa kembali isian berikut:</strong><ul class="error-list"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>

            <form class="register-form" method="post" action="<?= e(url('register.php')) ?>" novalidate data-register-wizard>
                <?= csrf_field() ?>
                <section class="register-form-section" data-register-step="1" aria-labelledby="account-details-heading">
                    <div class="register-section-heading"><span>01</span><div><h3 id="account-details-heading">Data akun</h3><p>Gunakan email yang bisa kamu akses untuk masuk.</p></div></div>
                    <div class="field-row register-field-row">
                        <div class="field"><label for="name">Nama lengkap / organisasi</label><input id="name" type="text" name="name" autocomplete="name" value="<?= e(old('name')) ?>" maxlength="100" placeholder="Contoh: Damar atau Roti Berkah" required></div>
                        <div class="field"><label for="email">Alamat email</label><input id="email" type="email" name="email" autocomplete="email" value="<?= e(old('email')) ?>" maxlength="150" placeholder="nama@email.com" required></div>
                    </div>
                    <div class="field-row register-field-row register-password-row">
                        <div class="field"><label for="password">Kata sandi</label><div class="register-password-wrap"><input id="password" type="password" name="password" autocomplete="new-password" minlength="8" placeholder="Minimal 8 karakter" required><button class="password-toggle" type="button" data-password-toggle="password" aria-label="Tampilkan kata sandi" aria-pressed="false"><svg class="icon-eye" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="2.7" stroke="currentColor" stroke-width="1.8"/></svg></button></div><p class="help">Gunakan minimal 8 karakter.</p></div>
                        <div class="field"><label for="password_confirm">Ulangi kata sandi</label><div class="register-password-wrap"><input id="password_confirm" type="password" name="password_confirm" autocomplete="new-password" placeholder="Ketik ulang kata sandi" required><button class="password-toggle" type="button" data-password-toggle="password_confirm" aria-label="Tampilkan kata sandi" aria-pressed="false"><svg class="icon-eye" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="2.7" stroke="currentColor" stroke-width="1.8"/></svg></button></div></div>
                    </div>
                </section>

                <section class="register-form-section" data-register-step="2" aria-labelledby="roles-heading">
                    <div class="register-section-heading"><span>02</span><div><h3 id="roles-heading">Pilih peran</h3><p>Pilih satu sampai tiga peran yang ingin digunakan di ShareBite.</p></div></div>
                    <fieldset class="register-role-grid">
                        <legend class="sr-only">Pilih satu sampai tiga peran</legend>
                        <?php foreach ($roleInfo as $key => [$label, $desc, $icon]): ?>
                            <label class="register-role-option">
                                <input type="checkbox" name="roles[]" value="<?= e($key) ?>"<?= in_array($key, $selectedRoles, true) ? ' checked' : '' ?>>
                                <span class="register-role-icon" aria-hidden="true"><img src="<?= e(asset($icon)) ?>" alt="" width="120" height="120"></span>
                                <span class="register-role-copy"><strong><?= e($label) ?></strong><span><?= e($desc) ?></span></span>
                                <span class="register-role-check" aria-hidden="true">✓</span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <p id="register-role-error" class="register-role-error" role="alert" hidden>Pilih minimal satu peran untuk melanjutkan.</p>
                    <p class="register-role-note">Untuk berganti peran aktif, keluar lalu masuk kembali dan pilih peran lain.</p>
                </section>

                <section class="register-form-section" data-register-step="3" aria-labelledby="location-heading">
                    <div class="register-section-heading"><span>03</span><div><h3 id="location-heading">Lokasi dan kontak</h3><p>Lokasi membantu menampilkan pilihan dan bantuan terdekat.</p></div></div>
                    <div class="field-row register-field-row">
                        <div class="field"><label for="location_id">Kecamatan</label><select id="location_id" name="location_id" required><?= kecamatan_options(old('location_id'), 'Pilih kecamatan') ?></select></div>
                        <div class="field"><label for="phone">Nomor telepon <span class="register-optional">Opsional</span></label><input id="phone" type="tel" name="phone" autocomplete="tel" value="<?= e(old('phone')) ?>" placeholder="08xx xxxx xxxx"></div>
                    </div>
                    <div class="field register-address-field"><label for="address">Alamat <span class="register-optional">Opsional</span></label><input id="address" type="text" name="address" autocomplete="street-address" value="<?= e(old('address')) ?>" maxlength="255" placeholder="Nama jalan atau patokan sekitar"></div>
                </section>

                <div class="register-step-controls" aria-label="Navigasi langkah pendaftaran">
                    <button class="btn register-back" type="button" data-register-back hidden>← Kembali</button>
                    <button class="btn btn-primary register-next" type="button" data-register-next>Lanjutkan →</button>
                    <button class="btn btn-primary register-submit" type="submit" data-register-submit hidden>Daftar sekarang <span aria-hidden="true">→</span></button>
                </div>
                <noscript><button class="btn btn-primary register-submit register-noscript-submit" type="submit">Daftar sekarang →</button></noscript>
            </form>
        </section>

        <aside class="register-aside" aria-label="Panduan membuat akun ShareBite">
            <section class="register-story-card">
                <div class="register-story-art" aria-hidden="true">
                    <svg viewBox="0 0 220 150" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="128" cy="72" r="62" fill="white" fill-opacity=".14"/><circle cx="177" cy="34" r="12" fill="#FBB02D"/>
                        <path d="M43 103h130c-4 27-28 42-65 42s-61-15-65-42Z" fill="white"/><path d="M58 101c8-18 24-27 50-27s42 9 50 27H58Z" fill="#FBB02D"/>
                        <path d="M101 67c-8-6-13-12-13-19 0-6 4-10 10-10 4 0 7 2 9 6 2-4 5-6 9-6 6 0 10 4 10 10 0 7-5 13-13 19l-6 4-6-4Z" fill="white"/>
                        <path d="M30 48h20m-10-10v20M175 111h20m-10-10v20" stroke="white" stroke-width="4" stroke-linecap="round" opacity=".85"/>
                    </svg>
                </div>
                <p class="register-story-kicker">Berbagi mulai dari satu langkah</p>
                <h2>Satu akun untuk banyak kebaikan.</h2>
                <p>Daftar sekali, lalu gunakan peran yang sesuai dengan kebutuhanmu.</p>
            </section>
            <section class="register-guide-card" aria-labelledby="register-guide-title">
                <h2 id="register-guide-title">Tiga langkah membuat akun</h2>
                <ol class="register-step-list">
                    <li><span>1</span><div><strong>Data akun</strong><small>Siapkan nama, email, dan kata sandi.</small></div></li>
                    <li><span>2</span><div><strong>Pilih peran</strong><small>Pilih Donatur, Penerima, Relawan, atau gabungan.</small></div></li>
                    <li><span>3</span><div><strong>Lokasi</strong><small>Pilih kecamatan dan isi kontak opsional.</small></div></li>
                </ol>
            </section>
            <p class="register-aside-note"><span aria-hidden="true">✓</span><span>Satu akun memakai satu email dan dapat memiliki hingga tiga peran.</span></p>
        </aside>
    </div>
</div>
<?php page_end();
