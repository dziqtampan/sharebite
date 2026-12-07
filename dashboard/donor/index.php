<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$user = require_role('donor');
$uid = (int) $user['id'];

if (is_post()) {
    csrf_check();
    $action = (string) input('action');
    run_action(static function () use ($action, $user, $uid): string {
        return match ($action) {
            'delete' => (static function () use ($user): string {
                FoodService::delete($user, (int) input('food_id', 0));
                return 'Posting dihapus. Anda masih dapat membatalkannya lewat tombol Undo.';
            })(),
            'undo' => ActivityService::undo($uid),
            default => throw new DomainException('Aksi tidak dikenal.'),
        };
    }, 'dashboard/donor/index.php');
}

$stats = StatsService::donor($uid);
$q = (string) input('q', '');
$status = (string) input('status', '');

// LINKED LIST: daftar makanan donatur; kata kunci → SEARCH, filter status → TRAVERSE
$list = FoodService::donorList($uid);
if ($q !== '') {
    $foods = array_map(static fn(array $hit): array => $hit['data'], $list->search($q));
    if ($status !== '') {
        $foods = array_values(array_filter($foods, static fn(array $f): bool => $f['status'] === $status));
    }
} else {
    $foods = $list->traverse($status !== '' ? static fn(array $f): bool => $f['status'] === $status : null);
}
$waiting = array_column(FoodRequest::foodsWithQueue($uid), 'waiting', 'id');

$stack = ActivityService::stack($uid);
$top = $stack->isEmpty() ? null : $stack->toArray()[0];

page_start('Dashboard donatur', ['dash' => 'donor', 'heading' => 'Halo, ' . strtok((string) $user['name'], ' ') . '!', 'lead' => 'Kelola makanan berlebih yang Anda bagikan dan pantau permintaan yang masuk.']);
?>
<?= stat_cards([
    [$stats['open'], 'posting tersedia'],
    [$stats['waiting'], 'permintaan menunggu'],
    [$stats['portions_shared'] . ' / ' . $stats['portions_posted'], 'porsi tersalurkan / diposting'],
    [$stats['rating'] !== null ? number_format($stats['rating'], 1, ',', '.') . ' ★' : '–', $stats['rating_count'] . ' ulasan'],
]) ?>

<div class="card spread donor-action-panel" style="margin-top:1.25rem">
    <div role="status" aria-live="polite">
        <span class="status-kicker">Perlu perhatian</span>
        <strong class="donor-action-title"><?= $stats['waiting'] > 0 ? 'Ada ' . (int) $stats['waiting'] . ' permintaan menunggu' : ($stats['open'] > 0 ? 'Posting Anda sedang tersedia' : 'Belum ada makanan yang dibagikan') ?></strong>
        <span class="muted"><?= $stats['waiting'] > 0 ? 'Tinjau antrean untuk memproses permintaan yang masuk.' : ($stats['open'] > 0 ? 'Penerima dapat menemukan dan meminta makanan Anda.' : 'Posting makanan agar penerima di sekitar dapat menemukannya.') ?></span>
    </div>
    <div class="actions">
        <?php if ($top): ?><?= action_button('undo', [], 'Batalkan (Undo)', 'btn', 'Batalkan: ' . LabKit::label($top) . '?') ?><?php endif; ?>
        <?php if ($stats['waiting'] > 0): ?><a class="btn btn-primary" href="<?= e(url('dashboard/donor/requests.php')) ?>">Tinjau <?= (int) $stats['waiting'] ?> permintaan</a><?php endif; ?>
        <a class="btn<?= $stats['waiting'] > 0 ? '' : ' btn-primary' ?>" href="<?= e(url('dashboard/donor/food-form.php')) ?>">+ Posting makanan</a>
    </div>
</div>

<section style="margin-top:1.5rem" aria-labelledby="my-foods">
    <div class="spread">
        <h2 id="my-foods" style="margin:0">Makanan saya</h2>
        <form method="get" class="actions" role="search" aria-label="Cari makanan saya">
            <label class="sr-only" for="q">Cari</label><input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari judul…" style="padding:.45rem .8rem;border:1.5px solid #c4d2e5;border-radius:10px;font:inherit">
            <label class="sr-only" for="status">Status</label>
            <select id="status" name="status" style="padding:.45rem .8rem;border:1.5px solid #c4d2e5;border-radius:10px;font:inherit">
                <option value="">Semua status</option>
                <?php foreach (['tersedia' => 'Tersedia', 'habis' => 'Habis', 'kedaluwarsa' => 'Kedaluwarsa', 'ditutup' => 'Ditutup'] as $k => $l): ?>
                    <option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm" type="submit">Terapkan</button>
        </form>
    </div>
    <p class="muted small"><?= $list->size() ?> posting makanan.</p>

    <?php if (!$foods): ?>
        <p class="empty"><?= ($q !== '' || $status !== '') ? 'Tidak ada makanan yang cocok.' : 'Anda belum memposting makanan. Mulailah dengan tombol “Posting makanan”.' ?></p>
    <?php endif; ?>
    <div class="stack-gap">
    <?php foreach ($foods as $f): $left = time_left((string) $f['pickup_deadline']); ?>
        <article class="card req-card">
            <?= food_visual($f) ?>
            <div>
                <div class="chip-row"><?= status_badge((string) $f['status']) ?><span class="chip"><?= e($f['category_name']) ?></span><span class="chip chip-soft"><?= e($f['location_name']) ?></span></div>
                <h3><a href="<?= e(url('food.php?id=' . (int) $f['id'])) ?>"><?= e($f['title']) ?></a> <span class="muted small"><?= e($f['code']) ?></span></h3>
                <p class="muted small mb0"><?= (int) $f['portions_available'] ?>/<?= (int) $f['portions_total'] ?> porsi · batas ambil <?= e(fmt_short((string) $f['pickup_deadline'])) ?>
                    <?php if ($f['status'] === 'tersedia'): ?>(<span class="<?= $left['urgent'] ? 'is-urgent' : '' ?>"><?= e($left['text']) ?></span>)<?php endif; ?>
                    <?php if (!empty($waiting[$f['id']])): ?> · <strong><?= (int) $waiting[$f['id']] ?> menunggu di antrean</strong><?php endif; ?></p>
                <?= portion_meter((int) $f['portions_available'], (int) $f['portions_total']) ?>
            </div>
            <div class="side-actions">
                <a class="btn btn-sm" href="<?= e(url('dashboard/donor/food-form.php?id=' . (int) $f['id'])) ?>">Ubah</a>
                <?php if ($f['status'] !== 'tersedia'): ?><a class="btn btn-sm" href="<?= e(url('dashboard/donor/food-form.php?copy=' . (int) $f['id'])) ?>">Posting lagi</a><?php endif; ?>
                <?php if (!empty($waiting[$f['id']])): ?><a class="btn btn-sm btn-primary" href="<?= e(url('dashboard/donor/requests.php')) ?>">Kelola antrean</a><?php endif; ?>
                <?= action_button('delete', ['food_id' => $f['id']], 'Hapus', 'btn btn-sm btn-danger', 'Hapus posting “' . $f['title'] . '”? Antrean yang menunggu akan dibatalkan. Anda masih bisa membatalkannya dengan Undo.') ?>
            </div>
        </article>
    <?php endforeach; ?>
    </div>
</section>
<?php page_end();
