<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$user = require_role('donor');
$uid = (int) $user['id'];

$requests = array_values(array_filter(FoodRequest::byDonor($uid, 200), static fn(array $r): bool => in_array($r['status'], ['selesai', 'ditolak', 'dibatalkan'], true)));
$changes = Food::historyForDonor($uid, 15);
$reviews = Review::forDonor($uid, 10);
$rating = Review::summaryForDonor($uid);
$stats = StatsService::donor($uid);

page_start('Riwayat donasi', ['dash' => 'donor', 'heading' => 'Riwayat donasi', 'lead' => 'Permintaan yang telah selesai, perubahan posting, dan ulasan dari penerima.']);
?>
<?= stat_cards([
    [$stats['portions_shared'], 'porsi tersalurkan'],
    [$stats['foods'], 'posting dibuat'],
    [$rating['avg'] !== null ? number_format($rating['avg'], 1, ',', '.') . ' ★' : '–', $rating['count'] . ' ulasan'],
]) ?>
<div class="stack-gap" style="margin-top:1.25rem">
    <section class="card"><h2>Riwayat permintaan</h2>
        <?= simple_table($requests, [
            'Waktu' => static fn(array $r): string => e(fmt_datetime((string) $r['updated_at'])),
            'Makanan' => static fn(array $r): string => e($r['food_title']),
            'Penerima' => static fn(array $r): string => e($r['receiver_name']),
            'Porsi' => static fn(array $r): string => (int) $r['portions'] . '',
            'Metode' => static fn(array $r): string => e(method_label((string) $r['method'])),
            'Status' => static fn(array $r): string => status_badge((string) $r['status']) . ($r['decision_note'] ? '<br><span class="muted small">' . e($r['decision_note']) . '</span>' : ''),
        ], 'Belum ada riwayat permintaan.', 'Riwayat permintaan') ?>
    </section>
    <div class="grid grid-2" style="align-items:start">
        <section class="card"><h2>Ulasan dari penerima</h2>
            <?php if (!$reviews): ?><p class="empty">Belum ada ulasan.</p><?php endif; ?>
            <?php foreach ($reviews as $rv): ?>
                <p><?= stars((int) $rv['rating']) ?> <strong><?= e($rv['reviewer_name']) ?></strong> <span class="muted small">· <?= e($rv['food_title']) ?> · <?= e(fmt_short((string) $rv['created_at'])) ?></span><br><?= e($rv['comment'] ?: 'Tanpa komentar.') ?></p>
            <?php endforeach; ?>
        </section>
        <section class="card"><h2>Riwayat perubahan posting</h2>
            <?php if (!$changes): ?><p class="empty">Belum ada perubahan.</p><?php endif; ?>
            <ul class="timeline"><?php foreach ($changes as $h): ?>
                <li><time><?= e(fmt_datetime((string) $h['created_at'])) ?></time><strong><?= e($h['title']) ?></strong>: <?= e(history_action_label((string) $h['action'])) ?></li>
            <?php endforeach; ?></ul>
        </section>
    </div>
</div>
<?php page_end();
