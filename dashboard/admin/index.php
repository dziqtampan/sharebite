<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$user = require_role('admin');

/** Hindari CSV injection: sel yang diawali = + - @ dianggap rumus oleh Excel. */
$csv = static fn(mixed $v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;

// Laporan distribusi (CSV) — harus sebelum keluaran HTML apa pun.
if ((string) input('export', '') === 'distribusi') {
    $rows = Database::all(
        'SELECT r.id, r.created_at, f.title, c.name AS category, d.name AS donor, u.name AS receiver, r.portions, r.method, r.status, k.name AS kecamatan_makanan
         FROM requests r
         JOIN foods f ON f.id = r.food_id JOIN categories c ON c.id = f.category_id
         JOIN users d ON d.id = f.donor_id JOIN users u ON u.id = r.receiver_id
         JOIN locations k ON k.id = f.location_id
         ORDER BY r.id'
    );
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-distribusi-sharebite-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
    fputcsv($out, ['Kode', 'Waktu pengajuan', 'Makanan', 'Kategori', 'Donatur', 'Penerima', 'Porsi', 'Metode', 'Status', 'Kecamatan makanan'], ';');
    foreach ($rows as $r) {
        fputcsv($out, [code('REQ', (int) $r['id']), $r['created_at'], $csv($r['title']), $csv($r['category']), $csv($r['donor']), $csv($r['receiver']),
            $r['portions'], method_label((string) $r['method']), $r['status'], $csv($r['kecamatan_makanan'])], ';');
    }
    fclose($out);
    exit;
}

$s = StatsService::admin();
page_start('Dashboard admin', [
    'dash' => 'admin',
    'heading' => 'Ringkasan & laporan',
    'lead' => 'Pantau aktivitas donasi dan distribusi makanan di seluruh Surabaya.',
]);
?>
<?= stat_cards([
    [$s['users'], 'Pengguna terdaftar'],
    [$s['open_now'], 'Makanan tersedia sekarang'],
    [$s['portions_posted'], 'Porsi diposting'],
    [$s['portions_shared'], 'Porsi tersalurkan'],
    [$s['requests_waiting'], 'Permintaan menunggu'],
    [$s['deliveries_waiting'], 'Pengantaran menunggu relawan'],
]) ?>

<section style="margin-top:1.5rem" class="grid grid-2">
    <div class="card"><h2>Porsi tersalurkan per kategori</h2><?= bar_chart(StatsService::sharedByCategory(), 'label', 'value', 'porsi', 'Porsi tersalurkan per kategori') ?></div>
    <div class="card"><h2>Porsi tersalurkan 7 hari terakhir</h2><?= bar_chart(StatsService::sharedByDay(7), 'label', 'value', 'porsi', 'Porsi tersalurkan per hari') ?></div>
    <div class="card"><h2>Porsi tersalurkan per wilayah</h2><?= bar_chart(StatsService::sharedByRegion(), 'label', 'value', 'porsi', 'Porsi tersalurkan per wilayah') ?></div>
    <div class="card"><h2>Donatur teraktif</h2><?= bar_chart(StatsService::topDonors(5), 'label', 'value', 'porsi', 'Donatur dengan porsi tersalurkan terbanyak') ?></div>
</section>

<section class="card" style="margin-top:1.5rem">
    <div class="card-head"><h2>Peran pengguna</h2>
        <a class="btn btn-sm" href="<?= e(url('dashboard/admin/index.php?export=distribusi')) ?>">Unduh laporan distribusi (CSV)</a></div>
    <?= stat_cards([[$s['donors'], 'Donatur'], [$s['receivers'], 'Penerima'], [$s['volunteers'], 'Relawan'], [$s['deliveries_done'], 'Pengantaran selesai']]) ?>
    <p class="muted small" style="margin-top:.75rem">Satu akun dapat memiliki beberapa peran, jadi jumlah peran bisa melebihi jumlah pengguna.</p>
</section>
<?php page_end();
