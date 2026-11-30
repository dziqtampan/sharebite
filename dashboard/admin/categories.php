<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$admin = require_role('admin');

if (is_post()) {
    csrf_check();
    $action = (string) input('action');
    run_action(static function () use ($action): string {
        $icon = (string) input('icon', '');
        return match ($action) {
            'add' => AdminController::addCategory(input('parent_id', '') === '' ? null : (int) input('parent_id'), (string) input('name', ''), $icon),
            'rename' => AdminController::renameCategory((int) input('id', 0), (string) input('name', ''), $icon),
            'delete' => AdminController::deleteCategory((int) input('id', 0)),
            default => throw new DomainException('Aksi tidak dikenal.'),
        };
    }, 'dashboard/admin/categories.php');
}

$flat = LogService::silently(static fn(): array => Category::flat());
$skipRoot = isset($flat[0]) && $flat[0]['id'] === 0; // akar virtual "Semua Kategori" tidak ditampilkan
$rows = array_values(array_filter($flat, static fn(array $n): bool => !($skipRoot && $n['id'] === 0)));
$usage = [];
foreach (Database::all('SELECT category_id, COUNT(*) AS total FROM foods WHERE status <> ? GROUP BY category_id', ['dihapus']) as $r) {
    $usage[(int) $r['category_id']] = (int) $r['total'];
}

page_start('Kelola kategori', [
    'dash' => 'admin',
    'heading' => 'Kategori makanan',
    'lead' => 'Hierarki kategori disusun sebagai Tree (maksimal 3 tingkat). Setiap perubahan divalidasi pada Tree lebih dulu, lalu disimpan ke database.',
]);
?>
<div class="cols-2">
    <section class="card">
        <h2>Hierarki kategori</h2>
        <?php if (!$rows): ?><p class="empty">Belum ada kategori.</p><?php endif; ?>
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar kategori bertingkat</caption>
                <thead><tr><th scope="col">Kategori</th><th scope="col">Dipakai</th><th scope="col">Ubah</th><th scope="col">Hapus</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $n):
                    $depth = max(0, $n['depth'] - ($skipRoot ? 1 : 0)); ?>
                    <tr>
                        <td style="padding-left:<?= 0.8 + $depth * 1.4 ?>rem"><?= $depth ? '<span aria-hidden="true">└ </span>' : '' ?><span aria-hidden="true"><?= e($n['meta']['icon'] ?? '') ?></span> <strong><?= e($n['name']) ?></strong> <span class="muted small">#<?= (int) $n['id'] ?></span></td>
                        <td><?= (int) ($usage[$n['id']] ?? 0) ?> makanan</td>
                        <td>
                            <form method="post" class="inline-form actions"><?= csrf_field() ?><input type="hidden" name="action" value="rename"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                                <label class="sr-only" for="nm-<?= (int) $n['id'] ?>">Nama kategori <?= e($n['name']) ?></label>
                                <input id="nm-<?= (int) $n['id'] ?>" type="text" name="name" value="<?= e($n['name']) ?>" maxlength="100" required style="width:9rem;padding:.3rem .5rem;border:1.5px solid #c4d2e5;border-radius:8px;font:inherit">
                                <label class="sr-only" for="ic-<?= (int) $n['id'] ?>">Ikon</label>
                                <input id="ic-<?= (int) $n['id'] ?>" type="text" name="icon" value="<?= e($n['meta']['icon'] ?? '') ?>" maxlength="8" style="width:3.2rem;padding:.3rem .5rem;border:1.5px solid #c4d2e5;border-radius:8px;font:inherit">
                                <button class="btn btn-sm" type="submit">Simpan</button></form>
                        </td>
                        <td><?= action_button('delete', ['id' => $n['id']], 'Hapus', 'btn btn-danger btn-sm', 'Hapus kategori “' . $n['name'] . '” beserta seluruh subkategorinya?') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <aside class="card">
        <h2>Tambah kategori</h2>
        <form method="post" class="form-card" style="box-shadow:none;padding:0;border:0">
            <?= csrf_field() ?><input type="hidden" name="action" value="add">
            <div class="field"><label for="parent">Induk</label>
                <select id="parent" name="parent_id"><option value="">(Kategori utama)</option><?= tree_options($flat, null, $skipRoot) ?></select></div>
            <div class="field"><label for="name">Nama kategori</label><input id="name" type="text" name="name" maxlength="100" required></div>
            <div class="field"><label for="icon">Ikon (emoji, opsional)</label><input id="icon" type="text" name="icon" maxlength="8" placeholder="🍞"></div>
            <button class="btn btn-primary" type="submit">Tambah</button>
        </form>
        <p class="muted small" style="margin-top:1rem">Kategori yang masih dipakai makanan tidak dapat dihapus. Menghapus induk juga menghapus seluruh subkategorinya.</p>
    </aside>
</div>
<?php page_end();
