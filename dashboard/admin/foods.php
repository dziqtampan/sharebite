<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$admin = require_role('admin');

if (is_post()) {
    csrf_check();
    $action = (string) input('action');
    run_action(static fn(): string => match ($action) {
        'close', 'reopen', 'remove' => AdminController::moderateFood($admin, (int) input('food_id', 0), $action),
        default => throw new DomainException('Aksi tidak dikenal.'),
    }, 'dashboard/admin/foods.php');
}

$statuses = ['tersedia', 'habis', 'kedaluwarsa', 'ditutup', 'dihapus'];
$filter = in_array(input('status'), $statuses, true) ? (string) input('status') : null;
$foods = Food::all($filter);

page_start('Kelola makanan', [
    'dash' => 'admin',
    'heading' => 'Makanan',
    'lead' => 'Tinjau semua posting donasi. Posting yang bermasalah dapat ditutup, dibuka kembali, atau dihapus.',
]);
?>
<nav class="tabs" aria-label="Filter status">
    <a href="<?= e(url('dashboard/admin/foods.php')) ?>"<?= $filter === null ? ' aria-current="page"' : '' ?>>Semua</a>
    <?php foreach ($statuses as $st): ?>
        <a href="<?= e(url('dashboard/admin/foods.php?status=' . $st)) ?>"<?= $filter === $st ? ' aria-current="page"' : '' ?>><?= e(ucfirst($st)) ?></a>
    <?php endforeach; ?>
</nav>
<?= simple_table($foods, [
    'Makanan' => static fn(array $f): string => '<a href="' . e(url('food.php?id=' . (int) $f['id'])) . '"><strong>' . e($f['title']) . '</strong></a><br><span class="muted small">' . e(code('FOOD', (int) $f['id'])) . ' · ' . e($f['category_name']) . '</span>',
    'Donatur' => static fn(array $f): string => e($f['donor_name']) . '<br><span class="muted small">' . e($f['location_name']) . '</span>',
    'Porsi' => static fn(array $f): string => (int) $f['portions_available'] . ' / ' . (int) $f['portions_total'],
    'Batas ambil' => static fn(array $f): string => e(fmt_short($f['pickup_deadline'])),
    'Status' => static fn(array $f): string => status_badge((string) $f['status']),
    'Aksi' => static function (array $f): string {
        $id = ['food_id' => $f['id']];
        return match ($f['status']) {
            'tersedia', 'habis' => action_button('close', $id, 'Tutup', 'btn btn-sm', 'Tutup posting ini? Permintaan yang masih menunggu akan dibatalkan.')
                . ' ' . action_button('remove', $id, 'Hapus', 'btn btn-danger btn-sm', 'Hapus posting ini?'),
            'ditutup' => action_button('reopen', $id, 'Buka lagi') . ' ' . action_button('remove', $id, 'Hapus', 'btn btn-danger btn-sm', 'Hapus posting ini?'),
            'kedaluwarsa' => action_button('remove', $id, 'Hapus', 'btn btn-danger btn-sm', 'Hapus posting ini?'),
            default => '<span class="muted small">–</span>',
        };
    },
], 'Tidak ada makanan pada filter ini.', 'Daftar makanan') ?>
<?php page_end();
