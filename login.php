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
        $roles = User::roles((int) $result['user']['id']);
        if ($next !== null) {
            $_SESSION['post_login_next'] = $next;
        }
        if (!empty($_POST['remember_me'])) {
            try {
                RememberMeService::issue();
            } catch (Throwable $e) {
                error_log('[ShareBite] Remember-me setup failed: ' . $e->getMessage());
                flash('warning', 'Anda berhasil masuk, tetapi sesi persisten tidak dapat diatur oleh server ini.');
            }
        } else {
            try {
                RememberMeService::forgetCurrent();
            } catch (Throwable $e) {
                error_log('[ShareBite] Session cookie could not be reset: ' . $e->getMessage());
                RememberMeService::clearCookie();
            }
        }
        flash('success', 'Selamat datang kembali, ' . strtok((string) $result['user']['name'], ' ') . '!');
        if (in_array('admin', $roles, true)) {
            redirect($next ?? dashboard_url('admin'));
        }
        if (count($roles) === 1) {
            redirect($next ?? dashboard_url($roles[0]));
        }
        if (count($roles) > 1) {
            redirect('choose-role.php');
        }
        flash('warning', 'Akun ini belum memiliki peran. Hubungi admin ShareBite.');
        redirect('profile.php');
    }
    $error = $result['error'];
    remember_input($_POST);
}

$flashes = pull_flashes();
$emailValue = (string) old('email');
$rememberChecked = old('remember_me') === '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk | <?= APP_NAME ?></title>
    <meta name="description" content="Masuk ke ShareBite untuk berbagi atau mencari makanan di sekitar Anda.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Lato:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <script>document.documentElement.classList.add('js'); window.SB = {base: <?= json_encode(BASE_URL) ?>};</script>
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="is-login">
<a class="skip-link" href="#login-form">Lewati ke formulir masuk</a>
<header class="site-header auth-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('')) ?>" aria-label="ShareBite — beranda"><img src="<?= e(asset('img/brand/sharebite-horizontal.png')) ?>" alt="ShareBite" width="1824" height="480"></a>
        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav">Menu</button>
        <nav id="site-nav" class="site-nav" aria-label="Navigasi utama">
            <a href="<?= e(url('index.php')) ?>">Beranda</a>
            <a href="<?= e(url('explore.php')) ?>">Jelajahi makanan</a>
            <a href="<?= e(url('about.php')) ?>">Tentang</a>
            <span class="nav-spacer"></span>
            <a href="<?= e(url('login.php')) ?>" aria-current="page">Masuk</a>
            <a class="btn btn-primary btn-sm" href="<?= e(url('register.php')) ?>">Daftar</a>
        </nav>
    </div>
</header>
<main class="login-shell">
    <section class="login-visual" aria-labelledby="login-welcome">
        <div class="login-visual-inner">
            <div class="login-copy">
                <p class="login-eyebrow">Share More, Waste Less</p>
                <h1 id="login-welcome">Makanan baik,<br>dibagikan bersama.</h1>
                <p class="login-tagline">Temukan makanan layak konsumsi, bantu tetangga, dan kurangi makanan terbuang melalui satu komunitas.</p>
            </div>
            <div class="login-illustration" role="img" aria-label="Ilustrasi tangan berbagi semangkuk makanan">
                <svg viewBox="0 0 460 320" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <circle cx="258" cy="157" r="132" fill="white" fill-opacity=".13"/>
                    <circle cx="370" cy="73" r="24" fill="#FBB02D"/>
                    <path d="M90 234c24-33 47-54 69-64 17-8 34-7 48 2l35 22 37-23c15-9 32-9 47 0l48 29c11 7 15 20 8 31-7 10-20 13-31 7l-38-21-26 18 44 26c10 7 13 20 6 30-7 10-20 12-31 5l-57-35-38 22c-13 8-30 9-44 2l-69-35Z" fill="#FBB02D"/>
                    <path d="M148 136h174c-5 60-40 98-87 98s-82-38-87-98Z" fill="white"/>
                    <path d="M148 136c5-10 14-16 25-16h124c11 0 20 6 25 16H148Z" fill="#DDF4FF"/>
                    <path d="M234 113c-15-12-26-21-26-34 0-11 8-19 19-19 7 0 13 4 17 10 4-6 10-10 17-10 11 0 19 8 19 19 0 13-11 22-26 34l-10 8-10-8Z" fill="#FBB02D"/>
                    <path d="M111 82c8 0 14 6 14 14M349 246h27m-13-13v27" stroke="white" stroke-width="7" stroke-linecap="round" opacity=".8"/>
                    <circle cx="94" cy="154" r="8" fill="#FBB02D"/><circle cx="384" cy="190" r="6" fill="white"/>
                </svg>
            </div>
            <blockquote class="login-impact"><span aria-hidden="true">✦</span> Satu makanan yang dibagikan bisa menjadi bantuan berarti bagi seseorang.</blockquote>
        </div>
    </section>

    <section class="login-form-panel" aria-label="Formulir masuk">
        <div class="login-form-wrap">
            <div class="login-heading login-reveal" style="--login-step:1">
                <p class="login-eyebrow login-eyebrow-blue">Selamat datang kembali</p>
                <h2>Masuk ke akunmu</h2>
                <p class="muted">Lanjutkan kebaikan bersama ShareBite.</p>
            </div>

            <?php foreach ($flashes as [$type, $message]): ?>
                <div class="alert alert-<?= e($type) ?> login-flash" role="<?= $type === 'error' ? 'alert' : 'status' ?>"><?= e($message) ?></div>
            <?php endforeach; ?>
            <?php if ($passwordReset): ?><div class="alert alert-success login-flash" role="status">Kata sandi berhasil diatur ulang. Silakan masuk dengan kata sandi baru.</div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error login-error" role="alert"><?= e($error) ?></div><?php endif; ?>

            <form id="login-form" class="login-form" method="post" action="<?= e(url('login.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <?php if ($next): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>
                <div class="field login-reveal" style="--login-step:2">
                    <label for="email">Alamat email</label>
                    <div class="login-input-wrap">
                        <svg class="login-input-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="3" stroke="currentColor" stroke-width="1.8"/><path d="m4 7 8 6 8-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <input id="email" type="email" name="email" autocomplete="email" value="<?= e($emailValue) ?>" placeholder="nama@email.com" required autofocus>
                    </div>
                </div>
                <div class="field login-reveal" style="--login-step:2">
                    <div class="login-password-heading"><label for="password">Kata sandi</label><a href="<?= e(url('forgot-password.php')) ?>">Lupa kata sandi?</a></div>
                    <div class="login-password-wrap">
                        <svg class="login-input-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2.5" stroke="currentColor" stroke-width="1.8"/><path d="M8 10V7a4 4 0 1 1 8 0v3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="12" cy="15.5" r="1" fill="currentColor"/></svg>
                        <input id="password" type="password" name="password" autocomplete="current-password" placeholder="Masukkan kata sandi" required>
                        <button class="password-toggle" type="button" data-password-toggle="password" aria-label="Tampilkan kata sandi" aria-pressed="false">
                            <svg class="icon-eye" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="2.7" stroke="currentColor" stroke-width="1.8"/></svg>
                        </button>
                    </div>
                </div>
                <label class="remember-choice login-reveal" style="--login-step:3"><input type="checkbox" name="remember_me" value="1"<?= $rememberChecked ? ' checked' : '' ?>><span>Ingat saya</span><small>di perangkat ini</small></label>
                <p id="login-client-error" class="login-client-error" role="alert" hidden></p>
                <button class="btn btn-primary login-submit login-reveal" style="--login-step:3" type="submit"><span class="login-submit-label">Masuk</span><span class="login-submit-arrow" aria-hidden="true">→</span><span class="login-spinner" aria-hidden="true" hidden></span></button>
            </form>

            <p class="login-register">Belum punya akun? <a href="<?= e(url('register.php')) ?>">Daftar sekarang</a></p>
            <p class="login-help">Ada kendala? <a href="<?= filter_var(SUPPORT_EMAIL, FILTER_VALIDATE_EMAIL) ? 'mailto:' . e(SUPPORT_EMAIL) : '#footer-help' ?>">Hubungi admin</a></p>
            <p class="login-privacy">Dengan masuk, kamu setuju menggunakan ShareBite secara bertanggung jawab.</p>
        </div>
    </section>
</main>
<?php site_footer(); ?>
</body>
</html>
