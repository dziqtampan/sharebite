<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$user = require_role('receiver');
$uid = (int) $user['id'];

if (is_post()) {
    csrf_check();
    run_action(static function () use ($user): string {
        if (input('action') !== 'review') {
            throw new DomainException('Aksi tidak dikenal.');
        }
        RequestService::review($user, (int) input('request_id', 0), (int) input('rating', 0), (string) input('comment', ''));
        return 'Terima kasih atas ulasan Anda!';
    }, 'dashboard/receiver/history.php');
}

$past = array_values(array_filter(FoodRequest::byReceiver($uid), static fn(array $r): bool => in_array($r['status'], ['selesai', 'ditolak', 'dibatalkan'], true)));
$stats = StatsService::receiver($uid);

page_start('Riwayat penerimaan', ['dash' => 'receiver', 'heading' => 'Riwayat & ulasan', 'lead' => 'Seluruh permintaan yang sudah selesai, ditolak, atau dibatalkan. Beri ulasan untuk donatur yang membantu Anda.']);
?>
<?= stat_cards([[$stats['completed'], 'permintaan selesai'], [$stats['portions'], 'porsi diterima'], [$stats['total'], 'total permintaan']]) ?>
<section style="margin-top:1.25rem">
    <?php if (!$past): ?><p class="empty">Belum ada riwayat.</p><?php endif; ?>
    <div class="stack-gap">
    <?php foreach ($past as $r): $review = $r['status'] === 'selesai' ? Review::byRequest((int) $r['id']) : null; ?>
        <article class="card">
            <div class="spread">
                <div>
                    <div class="chip-row"><?= status_badge((string) $r['status']) ?></div>
                    <h3 style="margin:0"><?= e($r['food_title']) ?> <span class="muted small"><?= e(code('REQ', (int) $r['id'])) ?></span></h3>
                    <p class="muted small mb0"><?= (int) $r['portions'] ?> porsi · <?= e(method_label((string) $r['method'])) ?> · dari <?= e($r['donor_name']) ?> · <?= e(fmt_datetime((string) $r['updated_at'])) ?><?= $r['decision_note'] ? ' · ' . e($r['decision_note']) : '' ?></p>
                </div>
            </div>
            <?php if ($review): ?>
                <p style="margin:.75rem 0 0"><?= stars((int) $review['rating']) ?> <?= e($review['comment'] ?: 'Tanpa komentar.') ?></p>
            <?php elseif ($r['status'] === 'selesai'): ?>
                <form method="post" action="<?= e(url('dashboard/receiver/history.php')) ?>" class="actions" style="margin-top:.75rem;align-items:end">
                    <?= csrf_field() ?><input type="hidden" name="action" value="review"><input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                    <div class="field mb0" style="margin:0"><label for="rating-<?= (int) $r['id'] ?>">Penilaian</label>
                        <select id="rating-<?= (int) $r['id'] ?>" name="rating" required style="padding:.5rem .8rem;border:1.5px solid #c4d2e5;border-radius:10px;font:inherit">
                            <option value="">Pilih</option><?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>"><?= str_repeat('★', $i) ?> (<?= $i ?>)</option><?php endfor; ?>
                        </select></div>
                    <div class="field" style="margin:0;flex:1;min-width:200px"><label for="comment-<?= (int) $r['id'] ?>">Komentar (opsional)</label>
                        <input id="comment-<?= (int) $r['id'] ?>" type="text" name="comment" maxlength="500" style="padding:.5rem .8rem;border:1.5px solid #c4d2e5;border-radius:10px;font:inherit;width:100%"></div>
                    <button class="btn btn-sm btn-primary" type="submit">Kirim ulasan</button>
                </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </div>
</section>
<?php page_end();
