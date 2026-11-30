<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$user = require_role('volunteer');
$uid = (int) $user['id'];
$done = array_values(array_filter(Delivery::byVolunteer($uid), static fn(array $d): bool => in_array($d['status'], ['diantar', 'selesai', 'batal'], true)));
$stats = StatsService::volunteer($uid);

page_start('Riwayat pengantaran', ['dash' => 'volunteer', 'heading' => 'Riwayat pengantaran', 'lead' => 'Semua tugas yang pernah Anda kerjakan.']);
?>
<?= stat_cards([[$stats['done'], 'pengantaran selesai'], [number_format($stats['km'], 1, ',', '.') . ' km', 'total jarak']]) ?>
<section class="card" style="margin-top:1.25rem">
    <?= simple_table($done, [
        'Waktu' => static fn(array $d): string => e(fmt_datetime((string) ($d['delivered_at'] ?: $d['updated_at']))),
        'Makanan' => static fn(array $d): string => e($d['food_title']) . '<br><span class="muted small">' . (int) $d['portions'] . ' porsi</span>',
        'Rute' => static fn(array $d): string => e($d['pickup_name']) . ' → ' . e($d['dropoff_name']),
        'Jarak' => static fn(array $d): string => $d['distance_km'] !== null ? number_format((float) $d['distance_km'], 1, ',', '.') . ' km' : '–',
        'Status' => static fn(array $d): string => status_badge((string) $d['status']),
    ], 'Belum ada pengantaran yang selesai.', 'Riwayat pengantaran') ?>
</section>
<?php page_end();
