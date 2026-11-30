<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$user = require_role('volunteer');
$uid = (int) $user['id'];

if (is_post()) {
    csrf_check();
    $action = (string) input('action');
    $deliveryId = (int) input('delivery_id', 0);
    run_action(static fn(): string => match ($action) {
        'accept' => DeliveryService::accept($user, $deliveryId),
        'advance' => DeliveryService::advance($user, $deliveryId),
        default => throw new DomainException('Aksi tidak dikenal.'),
    }, 'dashboard/volunteer/index.php');
}

$stats = StatsService::volunteer($uid);
$mine = array_values(array_filter(Delivery::byVolunteer($uid), static fn(array $d): bool => in_array($d['status'], ['ditugaskan', 'dijemput'], true)));
$board = DeliveryService::board($user);
$hasLocation = !empty($user['location_id']);

page_start('Dashboard relawan', ['dash' => 'volunteer', 'heading' => 'Halo, ' . strtok((string) $user['name'], ' ') . '!', 'lead' => 'Ambil tugas pengantaran dan ikuti rute terpendek dari donatur ke penerima.']);
?>
<?= stat_cards([
    [$stats['active'], 'tugas aktif'],
    [$stats['open'], 'tugas tersedia'],
    [$stats['done'], 'pengantaran selesai'],
    [number_format($stats['km'], 1, ',', '.') . ' km', 'total jarak'],
]) ?>

<?php if (!$hasLocation): ?>
    <div class="alert alert-warning" role="status">Atur kecamatan Anda di <a href="<?= e(url('profile.php')) ?>">profil</a> agar tugas diurutkan dari yang terdekat dan rute dihitung dari posisi Anda.</div>
<?php endif; ?>

<section style="margin-top:1.5rem" aria-labelledby="mine">
    <h2 id="mine">Tugas saya</h2>
    <?php if (!$mine): ?><p class="empty">Anda belum mengambil tugas. Pilih dari daftar tugas tersedia di bawah.</p><?php endif; ?>
    <div class="stack-gap">
    <?php foreach ($mine as $d):
        $fullRoute = DeliveryService::route($d, $user);
        $mapPath = [];
        foreach ($fullRoute['legs'] as $leg) {
            foreach ($leg['path'] as $node) {
                if (!$mapPath || end($mapPath) !== $node) { $mapPath[] = $node; }
            }
        }
        $pickupPlace = implode(', ', array_filter([$d['pickup_address'], $d['pickup_name'], 'Surabaya', 'Indonesia']));
        $dropoffPlace = implode(', ', array_filter([$d['delivery_address'], $d['dropoff_name'], 'Surabaya', 'Indonesia']));
        $pickupDestination = $d['pickup_latitude'] !== null && $d['pickup_longitude'] !== null
            ? (float) $d['pickup_latitude'] . ',' . (float) $d['pickup_longitude'] : $pickupPlace;
        $dropoffDestination = $d['delivery_latitude'] !== null && $d['delivery_longitude'] !== null
            ? (float) $d['delivery_latitude'] . ',' . (float) $d['delivery_longitude'] : $dropoffPlace;
    ?>
        <article class="card">
            <div class="card-head">
                <h3><?= e($d['food_title']) ?> <span class="muted small"><?= (int) $d['portions'] ?> porsi · <?= e(code('REQ', (int) $d['request_id'])) ?></span></h3>
                <?= status_badge((string) $d['status']) ?>
            </div>
            <p class="small"><strong>Ongkir:</strong> Rp<?= number_format((int) $d['fee_amount'], 0, ',', '.') ?><?= (int) $d['donor_pays_delivery'] ? ' · dibayar donatur' : ' · tagih penerima sesuai kesepakatan' ?></p>
            <div class="grid grid-2">
                <div><p class="lbl" style="margin-top:0">Jemput di</p><strong><?= e($d['donor_name']) ?></strong><br><span class="small"><?= e($d['pickup_name']) ?><?= $d['pickup_address'] ? ' · ' . e($d['pickup_address']) : '' ?></span><?= $d['donor_phone'] ? '<br><span class="muted small">' . e($d['donor_phone']) . '</span>' : '' ?></div>
                <div><p class="lbl" style="margin-top:0">Antar ke</p><strong><?= e($d['receiver_name']) ?></strong><br><span class="small"><?= e($d['dropoff_name']) ?><?= $d['delivery_address'] ? ' · ' . e($d['delivery_address']) : '' ?></span><?= $d['receiver_phone'] ? '<br><span class="muted small">' . e($d['receiver_phone']) . '</span>' : '' ?></div>
            </div>
            <p class="lbl">Perkiraan perjalanan · <?= number_format($fullRoute['total'], 1, ',', '.') ?> km · ±<?= (int) $fullRoute['minutes'] ?> menit</p>
            <?= surabaya_map($mapPath, array_filter(['Relawan' => $user['location_id'] ?? null, 'Jemput' => $d['pickup_location_id'], 'Tujuan' => $d['dropoff_location_id']], static fn($id): bool => $id !== null), 'Peta tugas · ' . $d['food_title']) ?>
            <div class="maps-action-row">
                <?php if ($d['status'] === 'ditugaskan'): ?>
                    <?= google_maps_navigation_link(null, $pickupDestination, 'Google Maps: Lokasi pengambilan') ?>
                <?php endif; ?>
                <?= google_maps_navigation_link(null, $dropoffDestination, 'Google Maps: Lokasi pengantaran') ?>
                <span class="muted small">Google Maps memakai lokasi perangkat relawan sebagai titik awal secara langsung.</span>
            </div>
            <?= progress_steps(['Tugas diambil', 'Makanan dijemput', 'Sampai ke penerima'], $d['status'] === 'dijemput' ? 1 : 0, 'Progres tugas pengantaran') ?>
            <ul class="plain-list" style="list-style:none;padding:0">
                <?php foreach ($fullRoute['legs'] as $leg): ?>
                    <li><strong><?= e($leg['label']) ?></strong>: <?= route_line($leg['names']) ?><?= $leg['distance'] !== null ? ' <span class="muted small">(' . number_format((float) $leg['distance'], 1, ',', '.') . ' km)</span>' : '' ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="actions" style="margin-top:.75rem">
                <?= action_button(
                    'advance',
                    ['delivery_id' => $d['id']],
                    $d['status'] === 'ditugaskan' ? 'Tandai sudah dijemput' : 'Tandai sudah diantar',
                    'btn btn-primary btn-sm',
                    $d['status'] === 'ditugaskan' ? 'Konfirmasi makanan sudah dijemput dari donatur?' : 'Konfirmasi makanan sudah diantar ke penerima?',
                    url('dashboard/volunteer/index.php')
                ) ?>
            </div>
        </article>
    <?php endforeach; ?>
    </div>
</section>

<section style="margin-top:2rem" aria-labelledby="board">
    <h2 id="board">Tugas tersedia</h2>
    <?php if (!$board): ?><p class="empty">Belum ada tugas pengantaran yang menunggu relawan.</p><?php endif; ?>
    <div class="stack-gap">
    <?php foreach ($board as $d):
        $r = RouteService::route((int) $d['pickup_location_id'], (int) $d['dropoff_location_id']);
        $pickupPlace = implode(', ', array_filter([$d['pickup_address'], $d['pickup_name'], 'Surabaya', 'Indonesia']));
        $dropoffPlace = implode(', ', array_filter([$d['delivery_address'], $d['dropoff_name'], 'Surabaya', 'Indonesia']));
        $pickupDestination = $d['pickup_latitude'] !== null && $d['pickup_longitude'] !== null
            ? (float) $d['pickup_latitude'] . ',' . (float) $d['pickup_longitude'] : $pickupPlace;
        $dropoffDestination = $d['delivery_latitude'] !== null && $d['delivery_longitude'] !== null
            ? (float) $d['delivery_latitude'] . ',' . (float) $d['delivery_longitude'] : $dropoffPlace;
    ?>
        <article class="card">
            <div class="card-head">
                <h3><?= e($d['food_title']) ?> <span class="muted small"><?= (int) $d['portions'] ?> porsi</span></h3>
                <?php if ($d['distance_to_pickup'] !== null): ?><span class="chip"><?= number_format((float) $d['distance_to_pickup'], 1, ',', '.') ?> km dari Anda</span><?php endif; ?>
            </div>
            <p class="small mb0"><strong><?= e($d['pickup_name']) ?></strong> (<?= e($d['donor_name']) ?>) → <strong><?= e($d['dropoff_name']) ?></strong> (<?= e($d['receiver_name']) ?>)</p>
            <?= surabaya_map($r['path'], ['Jemput' => (int) $d['pickup_location_id'], 'Tujuan' => (int) $d['dropoff_location_id']], 'Peta rute sebelum mengambil tugas') ?>
            <div class="maps-action-row">
                <?= google_maps_navigation_link(null, $pickupDestination, 'Google Maps: Lokasi pengambilan') ?>
                <?= google_maps_navigation_link(null, $dropoffDestination, 'Google Maps: Lokasi pengantaran') ?>
                <span class="muted small">Lokasi perangkat relawan digunakan sebagai titik awal Google Maps.</span>
            </div>
            <?= progress_steps(['Ambil tugas', 'Jemput makanan', 'Antar ke penerima'], 0, 'Langkah tugas pengantaran') ?>
            <p class="small muted" style="margin:.25rem 0 .75rem">Rute: <?= route_line($r['names']) ?><?= $r['distance'] !== null ? ' · ' . number_format((float) $r['distance'], 1, ',', '.') . ' km' : '' ?></p>
            <form method="post" action="<?= e(url('dashboard/volunteer/index.php')) ?>" class="actions">
                <?= csrf_field() ?><input type="hidden" name="action" value="accept"><input type="hidden" name="delivery_id" value="<?= (int) $d['id'] ?>">
                <p class="mb0"><strong>Estimasi ongkir: Rp<?= number_format((int) $d['fee_amount'], 0, ',', '.') ?></strong><span class="help">Rp7.000 untuk 2 km pertama, Rp1.200/km berikutnya.</span></p>
                <button class="btn btn-primary btn-sm" type="submit">Ambil tugas · Rp<?= number_format((int) $d['fee_amount'], 0, ',', '.') ?></button>
            </form>
        </article>
    <?php endforeach; ?>
    </div>
</section>
<script>
(() => {
    if (!navigator.geolocation) return;
    const links = document.querySelectorAll('.maps-navigation');
    navigator.geolocation.watchPosition(position => {
        const origin = `${position.coords.latitude.toFixed(7)},${position.coords.longitude.toFixed(7)}`;
        links.forEach(link => {
            try {
                const url = new URL(link.href);
                url.searchParams.set('origin', origin);
                link.href = url.toString();
            } catch (_) {}
        });
    }, () => {}, {
        enableHighAccuracy: true,
        timeout: 10000,
        maximumAge: 30000
    });
})();
</script>
<?php page_end();
