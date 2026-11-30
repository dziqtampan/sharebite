<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

$stats = StatsService::platform();
$latest = array_slice(Food::feed(), 0, 4);
$byCategory = StatsService::sharedByCategory(5);

page_start('Beranda', ['nav' => 'home']);
?>
<section class="hero">
    <div class="container hero-grid">
        <div>
            <span class="pill">🌍 SDG 2 Tanpa Kelaparan · SDG 12 Konsumsi dan Produksi Bertanggung Jawab</span>
            <h1>Makanan berlebih,<br><span class="accent">jadi berkah bersama.</span></h1>
            <p class="lead">ShareBite menghubungkan restoran, toko roti, katering, dan warga yang memiliki makanan layak konsumsi dengan orang serta komunitas yang membutuhkan di Surabaya.</p>
            <div class="cta">
                <a class="btn btn-primary btn-lg" href="<?= e(url('explore.php')) ?>">Cari makanan</a>
                <a class="btn btn-lg" href="<?= e(has_role('donor') ? url('dashboard/donor/food-form.php') : (is_logged_in() ? url('profile.php') : url('register.php'))) ?>"><?= has_role('donor') ? 'Bagikan makanan' : (is_logged_in() ? 'Aktifkan peran donatur' : 'Bagikan makanan') ?></a>
            </div>
        </div>
        <div class="hero-art hero-food-grid" aria-label="Contoh makanan yang dibagikan di ShareBite">
            <figure class="hero-food"><img src="<?= e(asset('images/hero-food/nasi-kuning.jpg')) ?>" alt="Sepiring nasi kuning lengkap dengan lauk" fetchpriority="high"><figcaption>Nasi kuning</figcaption></figure>
            <figure class="hero-food"><img src="<?= e(asset('images/hero-food/makanan-beragam.jpg')) ?>" alt="Aneka makanan dan minuman sehat" loading="lazy"><figcaption>Beragam pilihan</figcaption></figure>
            <figure class="hero-food"><img src="<?= e(asset('images/hero-food/ayam-sayur.jpg')) ?>" alt="Hidangan ayam dengan sayuran" loading="lazy"><figcaption>Menu sehat</figcaption></figure>
            <figure class="hero-food"><img src="<?= e(asset('images/hero-food/jajanan-pasar.jpg')) ?>" alt="Aneka jajanan pasar" loading="lazy"><figcaption>Jajanan pasar</figcaption></figure>
        </div>
    </div>
</section>

<div class="container">
    <?= stat_cards([
        [number_format($stats['portions_shared'], 0, ',', '.'), 'porsi tersalurkan'],
        [$stats['open_now'], 'makanan tersedia sekarang'],
        [$stats['donors'], 'donatur'],
        [$stats['volunteers'], 'relawan pengantar'],
    ]) ?>
</div>

<section class="container section" aria-labelledby="latest">
    <div class="section-head">
        <div><h2 id="latest">Makanan tersedia saat ini</h2><p class="muted small mb0">Lihat pilihan, lokasi, porsi, dan cara menerimanya.</p></div>
        <a class="btn btn-sm" href="<?= e(url('explore.php')) ?>">Cari semua makanan →</a>
    </div>
    <?php if ($latest): ?>
        <div class="grid grid-4 home-food-grid"><?php foreach ($latest as $f) { echo food_card($f); } ?></div>
    <?php else: ?>
        <p class="empty">Belum ada makanan tersedia saat ini. Jadilah donatur pertama!</p>
    <?php endif; ?>
    <p class="home-map-link"><span aria-hidden="true">📍</span> Ingin melihat lokasi donatur di peta Surabaya? <a href="<?= e(url('explore.php#food-map')) ?>">Buka peta makanan</a></p>
</section>

<section class="container section" aria-labelledby="how">
    <div class="section-head"><div><h2 id="how">Cara berbagi di ShareBite</h2><p class="muted small mb0">Status akan diperbarui sampai makanan diterima.</p></div></div>
    <ol class="home-flow">
        <li><span>1</span><div><strong>Donatur memposting</strong><small>Foto, porsi, lokasi, dan batas pengambilan.</small></div></li>
        <li><span>2</span><div><strong>Penerima meminta</strong><small>Pilih ambil sendiri gratis atau minta diantar.</small></div></li>
        <li><span>3</span><div><strong>Donatur menyetujui</strong><small>Permintaan diproses berdasarkan urutan masuk.</small></div></li>
        <li><span>4</span><div><strong>Makanan diterima</strong><small>Ikuti proses jemput dan antar, lalu konfirmasi.</small></div></li>
    </ol>
</section>

<section class="container section" aria-labelledby="impact">
    <div class="grid grid-2">
        <div class="card">
            <h2 id="impact">Dampak berbagi makanan</h2>
            <p class="muted small">Porsi tersalurkan menurut kategori makanan.</p>
            <?= bar_chart($byCategory, 'label', 'value', 'porsi', 'Porsi tersalurkan per kategori') ?>
        </div>
        <div class="card">
            <h2>Ikut berbagi kebaikan</h2>
            <p>Restoran, toko roti, katering, warga, komunitas, dan relawan bisa ikut membantu makanan layak konsumsi sampai kepada yang membutuhkan.</p>
            <div class="home-join-actions">
                <a class="btn btn-primary" href="<?= e(has_role('donor') ? url('dashboard/donor/food-form.php') : (is_logged_in() ? url('profile.php') : url('register.php'))) ?>">Saya punya makanan</a>
                <a class="btn" href="<?= e(url('explore.php')) ?>">Saya mencari makanan</a>
            </div>
        </div>
    </div>
</section>

<?php page_end();
