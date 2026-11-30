<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];
$role = (string) ($_SESSION['active_role'] ?? $user['roles'][0]);

if (is_post()) {
    csrf_check();
    run_action(static fn(): string => ActivityService::undo($uid), 'dashboard/activity.php');
}

$stack = ActivityService::stack($uid);
$items = $stack->toArray(); // puncak → dasar (tanpa log)
$history = ActivityService::history($uid, 30);

page_start('Aktivitas & Undo', [
    'dash' => $role,
    'heading' => 'Aktivitas & Undo',
    'lead' => 'Tinjau aktivitas terbaru dan batalkan perubahan terakhir jika diperlukan.',
]);
?>
<div class="cols-2">
    <div class="stack-gap">
        <section class="card">
            <div class="card-head"><div><h2>Perubahan terakhir</h2><p class="muted small mb0"><?= count($items) ?> perubahan tersedia untuk dibatalkan.</p></div></div>
            <?php if ($items): ?>
                <div class="undo-preview"><span class="undo-preview-icon" aria-hidden="true">↶</span><div><span class="lbl" style="margin-top:0">Yang akan dibatalkan</span><strong><?= e(LabKit::label($items[0])) ?></strong></div></div>
            <?php else: ?>
                <p class="empty">Belum ada perubahan yang bisa dibatalkan.</p>
            <?php endif; ?>
            <div class="actions" style="margin-top:1rem">
                <?= $items ? action_button('undo', [], 'Batalkan perubahan terakhir', 'btn btn-primary', 'Batalkan: ' . LabKit::label($items[0]) . '?') : '<button class="btn" disabled>Tidak ada yang dapat dibatalkan</button>' ?>
            </div>
        </section>
        <section class="card">
            <h2>Riwayat aktivitas</h2>
            <div class="activity-history">
            <?= simple_table($history, [
                'Waktu' => static fn(array $r): string => e(fmt_datetime((string) $r['created_at'])),
                'Aktivitas' => static fn(array $r): string => e($r['description']),
                'Status' => static fn(array $r): string => activity_state_badge($r),
            ], 'Belum ada aktivitas.', 'Riwayat aktivitas pengguna') ?>
            </div>
        </section>
    </div>
    <aside class="card">
        <h2>Tentang pembatalan</h2>
        <p>Gunakan tombol untuk membatalkan perubahan terakhir yang masih aman dibatalkan.</p>
        <p class="muted small mb0">Perubahan yang sudah dipakai atau dikonfirmasi oleh pengguna lain mungkin tidak dapat dibatalkan.</p>
    </aside>
</div>
<?php page_end();
