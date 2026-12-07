<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

page_start('Tentang ShareBite', [
    'nav' => 'about',
    'heading' => 'Tentang ShareBite',
    'lead' => 'Platform berbagi makanan berlebih berbasis web yang mempertemukan donatur, penerima, dan relawan di Kota Surabaya.',
]);

?>
<div class="container stack-gap" style="padding-bottom:2rem">
    <section class="about-problem">
        <div class="about-problem-copy">
            <span class="pill">Masalah nyata · Kota Surabaya</span>
            <h2>Makanan berlebih seharusnya sampai ke orang yang membutuhkan.</h2>
            <p class="mb0">ShareBite menghubungkan makanan layak konsumsi dari donatur dengan penerima dan relawan. Satu alur digital membantu mengurangi makanan terbuang sekaligus mempermudah akses pangan.</p>
        </div>
        <div class="sdg-cards">
            <article class="sdg-card"><strong>SDG 2</strong><h3>Tanpa Kelaparan</h3><p class="mb0 small">Membantu individu dan komunitas memperoleh makanan.</p></article>
            <article class="sdg-card"><strong>SDG 12</strong><h3>Konsumsi Bertanggung Jawab</h3><p class="mb0 small">Menyalurkan makanan layak konsumsi agar tidak terbuang.</p></article>
        </div>
    </section>

    <section class="card" aria-labelledby="flow-title">
        <div class="section-head"><div><h2 id="flow-title">Alur satu permintaan</h2><p class="muted mb0">Dari makanan diposting sampai penerima mengonfirmasi.</p></div></div>
        <ol class="project-flow">
            <li><span class="flow-no">1</span><strong>Donatur memposting</strong><span>Makanan, porsi, lokasi, dan batas waktu.</span></li>
            <li><span class="flow-no">2</span><strong>Penerima meminta</strong><span>Memilih ambil sendiri atau diantar.</span></li>
            <li><span class="flow-no">3</span><strong>Antrean diproses</strong><span>Permintaan terlama didahulukan.</span></li>
            <li><span class="flow-no">4</span><strong>Makanan diserahkan</strong><span>Diambil langsung atau dikirim relawan.</span></li>
            <li><span class="flow-no">5</span><strong>Penerima mengonfirmasi</strong><span>Permintaan selesai dan dapat diulas.</span></li>
        </ol>
        <p class="flow-note">Jika memilih antar relawan, tugas pengantaran dan rute kecamatan akan muncul di dashboard relawan.</p>
    </section>

    <section class="card">
        <h2>Siapa yang memakai ShareBite?</h2>
        <div class="grid grid-4">
            <article class="role-card"><span aria-hidden="true"><img src="<?= e(asset('img/brand/donatur-ikon.svg')) ?>" alt=""></span><h3>Donatur</h3><p class="mb0 small">Posting makanan, melihat antrean, lalu menyetujui atau menolak permintaan.</p></article>
            <article class="role-card"><span aria-hidden="true"><img src="<?= e(asset('img/brand/penerima-ikon.svg')) ?>" alt=""></span><h3>Penerima</h3><p class="mb0 small">Mencari makanan, memilih cara pengambilan, dan mengikuti status permintaan.</p></article>
            <article class="role-card"><span aria-hidden="true"><img src="<?= e(asset('img/brand/relawan-ikon.svg')) ?>" alt=""></span><h3>Relawan</h3><p class="mb0 small">Mengambil tugas, melihat peta rute, lalu memperbarui progres antar.</p></article>
            <article class="role-card"><span aria-hidden="true"><img src="<?= e(asset('img/brand/admin-ikon.svg')) ?>" alt=""></span><h3>Admin</h3><p class="mb0 small">Mengelola akun dan data wilayah serta melihat laporan dan aktivitas.</p></article>
        </div>
        <p class="muted small" style="margin:1rem 0 0">Satu akun dapat memiliki beberapa peran. Admin mengelola data bersama, sementara tiap pengguna hanya melihat fitur sesuai perannya.</p>
    </section>

    <section class="database-explainer">
        <div><span class="database-icon" aria-hidden="true">🗄️</span><div><h2>Koneksi basis data untuk banyak pengguna</h2><p class="mb0">MySQL menyimpan akun, peran, posting makanan, permintaan, antrean, tugas pengantaran, dan riwayat. Setiap pengguna masuk dengan akunnya sendiri; akses dashboard diperiksa berdasarkan peran.</p></div></div>
        <ul class="database-points"><li><strong>Akun terpisah</strong><span>Identitas dan kata sandi tersimpan aman.</span></li><li><strong>Peran terkontrol</strong><span>Donatur, penerima, relawan, dan admin mendapat akses sesuai tugas.</span></li><li><strong>Data terhubung</strong><span>Permintaan mengacu pada makanan, pengguna, dan lokasi yang sama.</span></li></ul>
    </section>

    <section class="card">
        <h2>Keamanan dan pemantauan</h2>
        <p class="mb0">Aktivitas penting dicatat untuk membantu admin memantau layanan dan menelusuri kendala. Riwayat ini tidak mengganggu proses pengguna.</p>
    </section>

    <section class="card">
        <h2>Teknologi</h2>
        <p class="mb0">HTML, CSS, dan JavaScript di sisi tampilan; PHP (tanpa framework) di sisi server; MySQL sebagai basis data; dijalankan lokal dengan XAMPP; versi kode dikelola dengan GitHub.</p>
    </section>
</div>
<?php page_end();
