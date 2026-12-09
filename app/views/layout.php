<?php
declare(strict_types=1);

/**
 * Kerangka halaman: <head>, header, sidebar (dashboard / lab), pesan flash, dan footer.
 *
 * page_start($judul, [
 *     'nav'     => 'home|explore|about|lab',   // menu aktif di header
 *     'dash'    => 'donor|receiver|volunteer|admin',
 *     'lab'     => 'stack|queue|linked-list|recursive|tree|graph|logs',
 *     'heading' => 'Judul halaman (h1)',
 *     'lead'    => 'Keterangan singkat di bawah judul',
 * ]);
 * ... isi halaman ...
 * page_end();
 */

function dash_menu(string $role): array
{
    return [
        'donor' => [
            ['index.php', 'Ringkasan'], ['food-form.php', 'Posting makanan'], ['requests.php', 'Antrean & permintaan'], ['history.php', 'Riwayat donasi'],
            ['/dashboard/activity.php', 'Aktivitas & Undo'],
        ],
        'receiver' => [
            ['index.php', 'Permintaan saya'], ['history.php', 'Riwayat & ulasan'], ['/dashboard/activity.php', 'Aktivitas & Undo'],
        ],
        'volunteer' => [
            ['index.php', 'Tugas pengantaran'], ['history.php', 'Riwayat pengantaran'],
        ],
        'admin' => [
            ['index.php', 'Ringkasan & laporan'], ['users.php', 'Pengguna'], ['foods.php', 'Makanan'],
            ['categories.php', 'Kategori'], ['locations.php', 'Wilayah'], ['logs.php', 'Monitoring aktivitas'],
        ],
    ][$role] ?? [];
}

function lab_menu(): array
{
    return [
        'stack' => ['stack.php', 'Stack'], 'queue' => ['queue.php', 'Queue'], 'linked-list' => ['linked-list.php', 'Linked List'],
        'recursive' => ['recursive.php', 'Rekursif'], 'tree' => ['tree.php', 'Tree'], 'graph' => ['graph.php', 'Graph'],
    ];
}

function page_start(string $title, array $o = []): void
{
    $user = current_user();
    $nav = $o['nav'] ?? '';
    $scriptFile = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($scriptFile === 'login.php') { $nav = 'login'; }
    if ($scriptFile === 'register.php') { $nav = 'register'; }
    $dash = $o['dash'] ?? null;
    $lab = $o['lab'] ?? null;
    $bodyClass = $dash ? 'is-dash' : ($lab ? 'is-lab' : 'is-public');
    $dashboardLogos = [
        'admin' => 'admin-horizontal.svg',
        'donor' => 'donatur-horizontal.svg',
        'receiver' => 'penerima-horizontal.svg',
        'volunteer' => 'relawan-horizontal.svg',
    ];
    $links = [
        'home' => ['index.php', 'Beranda'], 'explore' => ['explore.php', 'Jelajahi makanan'],
        'about' => ['about.php', 'Tentang'],
    ];
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | <?= APP_NAME ?></title>
    <meta name="description" content="ShareBite menghubungkan donatur makanan berlebih dengan penerima dan relawan di Surabaya.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Lato:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <script>document.documentElement.classList.add('js'); window.SB = {base: <?= json_encode(BASE_URL) ?>};</script>
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="<?= $bodyClass ?>">
<a class="skip-link" href="#main">Lewati ke konten utama</a>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('')) ?>" aria-label="<?= APP_NAME ?> — beranda">
            <img src="<?= e(asset('img/brand/sharebite-horizontal.png')) ?>" alt="ShareBite" width="1824" height="480">
        </a>
        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav">Menu</button>
        <nav id="site-nav" class="site-nav" aria-label="Navigasi utama">
            <?php foreach ($links as $key => [$path, $label]): ?>
                <a href="<?= e(url($path)) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
            <span class="nav-spacer"></span>
            <?php if ($user): ?>
                <details class="user-menu">
                    <summary><span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span><?= e(strtok($user['name'], ' ')) ?></summary>
                    <div class="user-pop">
                        <?php $activeRole = (string) ($_SESSION['active_role'] ?? ''); ?>
                        <?php if (!empty($_SESSION['role_confirmed']) && in_array($activeRole, $user['roles'], true)): ?>
                            <a href="<?= e(dashboard_url($activeRole)) ?>">Dashboard <?= e(ROLE_LABELS[$activeRole]) ?></a>
                        <?php else: ?>
                            <a href="<?= e(url('choose-role.php')) ?>">Pilih peran</a>
                        <?php endif; ?>
                        <a href="<?= e(url('profile.php')) ?>">Profil & peran</a>
                        <a href="<?= e(url('data-structure-lab/index.php')) ?>">Buka Data Structure Lab</a>
                        <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button type="submit">Keluar</button></form>
                    </div>
                </details>
            <?php else: ?>
                <a href="<?= e(url('login.php')) ?>"<?= $nav === 'login' ? ' aria-current="page"' : '' ?>>Masuk</a>
                <a class="btn btn-primary btn-sm" href="<?= e(url('register.php')) ?>"<?= $nav === 'register' ? ' aria-current="page"' : '' ?>>Daftar</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<?php if ($dash && $user): ?>
<div class="shell">
    <aside class="side" aria-label="Menu dashboard">
        <p class="side-brand"><img src="<?= e(asset('img/brand/' . ($dashboardLogos[$dash] ?? 'sharebite-horizontal.svg'))) ?>" alt="ShareBite <?= e(ROLE_LABELS[$dash]) ?>" width="397" height="120"></p>
        <nav>
            <?php $script = (string) ($_SERVER['SCRIPT_NAME'] ?? ''); foreach (dash_menu($dash) as [$file, $label]):
                $absolute = str_starts_with($file, '/');
                $href = $absolute ? url(ltrim($file, '/')) : url("dashboard/$dash/$file"); ?>
                <a href="<?= e($href) ?>"<?= str_ends_with($script, ltrim($file, '/')) ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if (!in_array('admin', $user['roles'], true) && count($user['roles']) > 1): ?>
            <p class="side-note">Untuk berganti peran aktif, keluar lalu masuk kembali.</p>
        <?php endif; ?>
    </aside>
    <main id="main" class="shell-main">
<?php elseif ($lab): ?>
<div class="shell">
    <aside class="side side-lab" aria-label="Modul Data Structure Lab">
        <p class="side-title">Data Structure Lab</p>
        <nav>
            <a href="<?= e(url('data-structure-lab/index.php')) ?>"<?= $lab === 'home' ? ' aria-current="page"' : '' ?>>Ikhtisar</a>
            <?php foreach (lab_menu() as $key => [$file, $label]): ?>
                <a href="<?= e(url("data-structure-lab/$file")) ?>"<?= $lab === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </aside>
    <main id="main" class="shell-main">
<?php else: ?>
<main id="main">
<?php endif; ?>
    <?php if (!empty($o['heading'])): ?>
        <header class="page-head">
            <h1><?= e($o['heading']) ?></h1>
            <?php if (!empty($o['lead'])): ?><p class="lead"><?= e($o['lead']) ?></p><?php endif; ?>
        </header>
    <?php endif; ?>
    <?php foreach (pull_flashes() as [$type, $message]): ?>
        <div class="alert alert-<?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>"><?= e($message) ?></div>
    <?php endforeach; ?>
<?php
}

function site_footer(): void
{
    $supportEmail = (string) SUPPORT_EMAIL;
    $supportWhatsApp = preg_replace('/\D+/', '', (string) SUPPORT_WHATSAPP) ?? '';
    ?>
<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-about">
            <a class="footer-brand" href="<?= e(url('')) ?>" aria-label="<?= APP_NAME ?> — beranda">
                <img src="<?= e(asset('img/brand/sharebite-horizontal.png')) ?>" alt="" width="1824" height="480">
            </a>
            <p><?= APP_TAGLINE ?> Platform berbagi makanan berlebih di Surabaya.</p>
        </div>
        <nav class="footer-links" aria-label="Tautan footer">
            <h2>Jelajahi</h2>
            <a href="<?= e(url('index.php')) ?>">Beranda</a>
            <a href="<?= e(url('explore.php')) ?>">Jelajahi makanan</a>
            <a href="<?= e(url('about.php')) ?>">Tentang</a>
        </nav>
        <section class="footer-help" id="footer-help" aria-labelledby="footer-help-title">
            <h2 id="footer-help-title">Butuh bantuan?</h2>
            <p><strong>Email</strong>
                <?php if (filter_var($supportEmail, FILTER_VALIDATE_EMAIL)): ?><a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a>
                <?php else: ?><span><?= e($supportEmail) ?></span><?php endif; ?>
            </p>
            <p><strong>WhatsApp</strong>
                <?php if ($supportWhatsApp !== ''): ?><a href="https://wa.me/<?= e($supportWhatsApp) ?>"><?= e((string) SUPPORT_WHATSAPP) ?></a>
                <?php else: ?><span>[NOMOR ADMIN]</span><?php endif; ?>
            </p>
            <p><strong>Jam layanan</strong> <span><?= e((string) SUPPORT_HOURS) ?></span></p>
        </section>
    </div>
    <div class="container footer-bottom"><span>© <?= date('Y') ?> ShareBite. Hak cipta dilindungi.</span></div>
</footer>
    <?php
}

function page_end(): void
{
    $dashOrLab = str_contains((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/dashboard/')
        || str_contains((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/data-structure-lab/');
    ?>
    </main>
<?php if ($dashOrLab): ?>
</div>
<?php endif; ?>
<?php site_footer(); ?>
</body>
</html>
<?php
}
