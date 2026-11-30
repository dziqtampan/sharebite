<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$user = require_role('donor');
$uid = (int) $user['id'];

if (is_post()) {
    csrf_check();
    $action = (string) input('action');
    $foodId = (int) input('food_id', 0);
    run_action(static fn(): string => match ($action) {
        'confirm_next' => RequestService::confirmNext($user, $foodId),
        'reject_next' => RequestService::rejectNext($user, $foodId, (string) input('reason', '')),
        default => throw new DomainException('Aksi tidak dikenal.'),
    }, 'dashboard/donor/requests.php');
}

Food::expireOverdue();
$queues = [];
foreach (FoodRequest::foodsWithQueue($uid) as $row) {
    $food = Food::find((int) $row['id']);
    if ($food !== null) {
        $queues[] = ['food' => $food, 'queue' => RequestService::queue((int) $row['id'])];
    }
}
$inProgress = array_values(array_filter(FoodRequest::byDonor($uid, 200), static fn(array $r): bool => $r['status'] === 'dikonfirmasi'));

page_start('Antrean & permintaan', [
    'dash' => 'donor',
    'heading' => 'Antrean & permintaan',
    'lead' => 'Permintaan dilayani berdasarkan waktu masuk. Tinjau permintaan paling awal terlebih dahulu.',
]);
?>
<section aria-labelledby="queues" class="stack-gap">
    <h2 id="queues" class="sr-only">Antrean per makanan</h2>
    <?php if (!$queues): ?><p class="empty">Tidak ada permintaan yang sedang mengantre.</p><?php endif; ?>
    <?php foreach ($queues as ['food' => $food, 'queue' => $queue]):
        $front = $queue->toArray()[0] ?? null; ?>
        <article class="card">
            <div class="card-head">
                <h3><a href="<?= e(url('food.php?id=' . (int) $food['id'])) ?>"><?= e($food['title']) ?></a></h3>
                <span class="muted small">Tersisa <?= (int) $food['portions_available'] ?> porsi · <?= $queue->size() ?> mengantre</span>
            </div>
            <?= queue_strip($queue->toArray()) ?>
            <?php if ($front): ?>
                <div class="spread" style="margin-top:.75rem">
                    <p class="mb0 small">Permintaan terdepan: <strong><?= e($front['code']) ?></strong> dari <strong><?= e($front['receiver']) ?></strong>, <?= (int) $front['portions'] ?> porsi, <?= e(strtolower(method_label((string) $front['method']))) ?>.<?= $front['note'] ? ' Catatan: “' . e($front['note']) . '”' : '' ?></p>
                    <div class="actions">
                        <?= action_button('confirm_next', ['food_id' => $food['id']], 'Terima permintaan', 'btn btn-primary btn-sm') ?>
                        <form method="post" action="<?= e(url('dashboard/donor/requests.php')) ?>" class="inline-form actions" data-confirm="Tolak permintaan <?= e($front['code']) ?>?">
                            <?= csrf_field() ?><input type="hidden" name="action" value="reject_next"><input type="hidden" name="food_id" value="<?= (int) $food['id'] ?>">
                            <label class="sr-only" for="reason-<?= (int) $food['id'] ?>">Alasan penolakan</label>
                            <input id="reason-<?= (int) $food['id'] ?>" type="text" name="reason" maxlength="255" placeholder="Alasan (opsional)" style="padding:.35rem .7rem;border:1.5px solid #c4d2e5;border-radius:10px;font:inherit">
                            <button class="btn btn-danger btn-sm" type="submit">Tolak</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</section>

<section style="margin-top:2rem" aria-labelledby="progress">
    <h2 id="progress">Sedang berjalan (sudah dikonfirmasi)</h2>
    <?= simple_table($inProgress, [
        'Permintaan' => static fn(array $r): string => '<strong>' . e(code('REQ', (int) $r['id'])) . '</strong><br><span class="muted small">' . e($r['food_title']) . '</span>',
        'Penerima' => static fn(array $r): string => e($r['receiver_name']) . ($r['receiver_phone'] ? '<br><span class="muted small">' . e($r['receiver_phone']) . '</span>' : ''),
        'Porsi' => static fn(array $r): string => (int) $r['portions'] . ' porsi',
        'Metode' => static fn(array $r): string => e(method_label((string) $r['method'])),
        'Status pengantaran' => static fn(array $r): string => $r['method'] === 'antar_relawan'
            ? ($r['delivery_status'] ? status_badge((string) $r['delivery_status']) . ($r['volunteer_name'] ? '<br><span class="muted small">' . e($r['volunteer_name']) . '</span>' : '<br><span class="muted small">Menunggu relawan</span>') . ($r['fee_amount'] !== null ? '<br><span class="muted small">Ongkir Rp' . number_format((int) $r['fee_amount'], 0, ',', '.') . ((int) $r['donor_pays_delivery'] ? ' (ditanggung Anda)' : '') . '</span>' : '') : '–')
            : '<span class="muted">Diambil penerima</span>',
    ], 'Belum ada permintaan yang sedang berjalan.', 'Permintaan yang sedang berjalan') ?>
</section>
<?php page_end();
