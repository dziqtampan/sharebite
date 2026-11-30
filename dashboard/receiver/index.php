<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$user = require_role('receiver');
$uid = (int) $user['id'];

if (is_post()) {
    csrf_check();
    $action = (string) input('action');
    $requestId = (int) input('request_id', 0);
    run_action(static fn(): string => match ($action) {
        'cancel' => RequestService::cancel($user, $requestId),
        'receive' => RequestService::receive($user, $requestId),
        'undo' => ActivityService::undo($uid),
        default => throw new DomainException('Aksi tidak dikenal.'),
    }, 'dashboard/receiver/index.php');
}

Food::expireOverdue();
$stats = StatsService::receiver($uid);
$active = array_values(array_filter(FoodRequest::byReceiver($uid), static fn(array $r): bool => in_array($r['status'], ['menunggu', 'dikonfirmasi'], true)));
$stack = ActivityService::stack($uid);
$top = $stack->isEmpty() ? null : $stack->toArray()[0];

page_start('Dashboard penerima', ['dash' => 'receiver', 'heading' => 'Halo, ' . strtok((string) $user['name'], ' ') . '!', 'lead' => 'Pantau permintaan makanan Anda dan posisi Anda di antrean.']);
?>
<?= stat_cards([
    [$stats['waiting'], 'menunggu di antrean'],
    [$stats['active'], 'dikonfirmasi'],
    [$stats['completed'], 'permintaan selesai'],
    [$stats['portions'], 'porsi diterima'],
]) ?>

<div class="card spread" style="margin-top:1.25rem">
    <div><strong>Butuh makanan?</strong><br><span class="muted">Jelajahi makanan tersedia di sekitar Anda dan ajukan permintaan.</span></div>
    <div class="actions">
        <?php if ($top): ?><?= action_button('undo', [], 'Batalkan aktivitas terakhir', 'btn', 'Batalkan: ' . LabKit::label($top) . '?') ?><?php endif; ?>
        <a class="btn btn-primary" href="<?= e(url('explore.php')) ?>">Cari makanan</a>
    </div>
</div>

<section style="margin-top:1.5rem" aria-labelledby="active">
    <h2 id="active">Permintaan aktif</h2>
    <?php if (!$active): ?><p class="empty">Belum ada permintaan aktif. <a href="<?= e(url('explore.php')) ?>">Cari makanan</a> untuk memulai.</p><?php endif; ?>
    <div class="stack-gap">
    <?php foreach ($active as $r):
        $pending = $r['status'] === 'menunggu';
        $position = null;
        $queueSize = 0;
        if ($pending) {
            $items = RequestService::queue((int) $r['food_id'])->toArray();
            $queueSize = count($items);
            foreach ($items as $i => $it) {
                if ($it['id'] === (int) $r['id']) {
                    $position = $i + 1;
                }
            }
        }
        $delivery = $r['method'] === 'antar_relawan';
        $dropoff = (int) ($r['delivery_location_id'] ?: $r['receiver_location_id']);
        $route = ($delivery && !$pending) ? RouteService::route((int) $r['food_location_id'], $dropoff) : null;
        $canReceive = !$pending && (!$delivery || $r['delivery_status'] === 'diantar');
        $onTheWay = $delivery && in_array($r['delivery_status'], ['dijemput', 'diantar'], true);
    ?>
        <article class="card req-card">
            <?= food_visual($r + ['title' => $r['food_title'], 'category_icon' => $r['category_icon']]) ?>
            <div>
                <div class="chip-row"><?= status_badge((string) $r['status']) ?><?php if ($delivery && $r['delivery_status']): ?><?= status_badge((string) $r['delivery_status']) ?><?php endif; ?></div>
                <h3><a href="<?= e(url('food.php?id=' . (int) $r['food_id'])) ?>"><?= e($r['food_title']) ?></a> <span class="muted small"><?= e(code('REQ', (int) $r['id'])) ?></span></h3>
                <p class="mb0 small muted"><?= (int) $r['portions'] ?> porsi · <?= e(method_label((string) $r['method'])) ?> · dari <?= e($r['donor_name']) ?> (<?= e($r['food_location_name']) ?>)</p>
                <?php if ($delivery && $r['delivery_status'] && $r['fee_amount'] !== null): ?><p class="small"><strong>Ongkir:</strong> Rp<?= number_format((int) $r['fee_amount'], 0, ',', '.') ?><?= (int) $r['donor_pays_delivery'] ? ' · ditanggung donatur' : ' · dibayar langsung kepada relawan' ?></p><?php elseif ($delivery && !$pending): ?><p class="small muted">Ongkir Rp7.000 untuk 2 km pertama, lalu Rp1.200/km berikutnya.</p><?php endif; ?>
                <?php if ($pending && $position !== null): ?>
                    <?= queue_meter($position, $queueSize) ?>
                <?php elseif (!$pending && !$delivery): ?>
                    <p class="small" style="margin:.5rem 0 0">Silakan ambil sebelum <strong><?= e(fmt_short((string) $r['pickup_deadline'])) ?></strong> di <?= e($r['pickup_address'] ?: $r['food_location_name']) ?>.<?= $r['donor_phone'] ? ' Kontak donatur: ' . e($r['donor_phone']) . '.' : '' ?></p>
                <?php elseif (!$pending && $delivery): ?>
                    <p class="small" style="margin:.5rem 0 0"><?= $r['volunteer_name'] ? 'Relawan: <strong>' . e($r['volunteer_name']) . '</strong>.' : 'Menunggu relawan mengambil tugas.' ?>
                        <?php if ($route && $route['distance'] !== null): ?> Rute: <?= route_line($route['names']) ?> (<?= number_format((float) $route['distance'], 1, ',', '.') ?> km).<?php endif; ?></p>
                    <?php if ($route && $route['distance'] !== null): ?>
                        <?= surabaya_map($route['path'], ['Jemput' => (int) $r['food_location_id'], 'Tujuan' => $dropoff], 'Peta perjalanan makanan') ?>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($delivery):
                    $deliverySteps = ['Menunggu donatur', 'Menunggu relawan', 'Tugas diambil', 'Makanan dijemput', 'Diantar', 'Diterima'];
                    $deliveryStep = match (true) {
                        $r['status'] === 'selesai' => 5,
                        $r['status'] === 'menunggu' => 0,
                        $r['delivery_status'] === 'menunggu' => 1,
                        $r['delivery_status'] === 'ditugaskan' => 2,
                        $r['delivery_status'] === 'dijemput' => 3,
                        $r['delivery_status'] === 'diantar' => 4,
                        default => 0,
                    };
                ?>
                    <?= progress_steps($deliverySteps, $deliveryStep, 'Progres permintaan antar relawan') ?>
                <?php elseif ($r['status'] === 'dikonfirmasi' || $r['status'] === 'selesai'): ?>
                    <?= progress_steps(['Menunggu donatur', 'Siap diambil', 'Diterima'], $r['status'] === 'selesai' ? 2 : 1, 'Progres permintaan ambil sendiri') ?>
                <?php endif; ?>
            </div>
            <div class="side-actions">
                <?php if ($canReceive): ?><?= action_button('receive', ['request_id' => $r['id']], 'Makanan sudah saya terima', 'btn btn-primary btn-sm') ?><?php endif; ?>
                <?php if (!$onTheWay): ?><?= action_button(
                    'cancel',
                    ['request_id' => $r['id']],
                    'Batalkan permintaan',
                    'btn btn-danger btn-sm',
                    'Batalkan permintaan ' . code('REQ', (int) $r['id']) . '? Porsi akan dikembalikan jika donatur sudah menyetujui.'
                ) ?><?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    </div>
</section>
<?php page_end();
