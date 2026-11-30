<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$admin = require_role('admin');

/** Terima "-7,2575" maupun "-7.2575"; nilai tak valid menjadi null (ditolak oleh validasi). */
$coord = static function (string $raw): ?float {
    $raw = trim(str_replace(',', '.', $raw));
    return $raw !== '' && is_numeric($raw) ? (float) $raw : null;
};

if (is_post()) {
    csrf_check();
    $action = (string) input('action');
    run_action(static fn(): string => match ($action) {
        'add' => AdminController::addLocation((int) input('parent_id', 0), (string) input('name', ''), $coord((string) input('lat', '')), $coord((string) input('lng', ''))),
        'update' => AdminController::renameLocation((int) input('id', 0), (string) input('name', ''), $coord((string) input('lat', '')), $coord((string) input('lng', ''))),
        'delete' => AdminController::deleteLocation((int) input('id', 0)),
        default => throw new DomainException('Aksi tidak dikenal.'),
    }, 'dashboard/admin/locations.php');
}

$byId = [];
foreach (Location::all() as $l) {
    $byId[(int) $l['id']] = $l;
}
$flat = LogService::silently(static fn(): array => Location::tree()->flatten());
$parents = array_values(array_filter($flat, static fn(array $n): bool => ($byId[$n['id']]['level'] ?? '') !== 'kecamatan'));
$fmtCoord = static fn(mixed $v): string => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 6, ',', ''), '0'), ',');
$levelLabel = ['kota' => 'Kota', 'wilayah' => 'Wilayah', 'kecamatan' => 'Kecamatan'];
$input = 'padding:.3rem .5rem;border:1.5px solid #c4d2e5;border-radius:8px;font:inherit';

page_start('Kelola wilayah', [
    'dash' => 'admin',
    'heading' => 'Wilayah Surabaya',
    'lead' => 'Hierarki Kota → wilayah → kecamatan disusun sebagai Tree. Koordinat kecamatan dipakai Graph untuk menghitung jarak dan rute.',
]);
?>
<div class="cols-2">
    <section class="card">
        <h2>Hierarki wilayah</h2>
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar wilayah bertingkat</caption>
                <thead><tr><th scope="col">Wilayah</th><th scope="col">Tingkat</th><th scope="col">Ubah</th><th scope="col">Hapus</th></tr></thead>
                <tbody>
                <?php foreach ($flat as $n): $loc = $byId[$n['id']] ?? null; if ($loc === null) { continue; }
                    $isKec = $loc['level'] === 'kecamatan'; ?>
                    <tr>
                        <td style="padding-left:<?= 0.8 + $n['depth'] * 1.4 ?>rem"><?= $n['depth'] ? '<span aria-hidden="true">└ </span>' : '' ?><strong><?= e($n['name']) ?></strong> <span class="muted small">#<?= (int) $n['id'] ?></span></td>
                        <td><span class="chip chip-soft"><?= e($levelLabel[$loc['level']] ?? $loc['level']) ?></span></td>
                        <td>
                            <form method="post" class="inline-form actions"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                                <label class="sr-only" for="n-<?= (int) $n['id'] ?>">Nama <?= e($n['name']) ?></label>
                                <input id="n-<?= (int) $n['id'] ?>" type="text" name="name" value="<?= e($n['name']) ?>" maxlength="100" required style="width:9rem;<?= $input ?>">
                                <?php if ($isKec): ?>
                                    <label class="sr-only" for="la-<?= (int) $n['id'] ?>">Lintang</label><input id="la-<?= (int) $n['id'] ?>" type="text" name="lat" value="<?= e($fmtCoord($loc['latitude'])) ?>" inputmode="decimal" placeholder="lintang" style="width:5.6rem;<?= $input ?>">
                                    <label class="sr-only" for="lo-<?= (int) $n['id'] ?>">Bujur</label><input id="lo-<?= (int) $n['id'] ?>" type="text" name="lng" value="<?= e($fmtCoord($loc['longitude'])) ?>" inputmode="decimal" placeholder="bujur" style="width:5.6rem;<?= $input ?>">
                                <?php endif; ?>
                                <button class="btn btn-sm" type="submit">Simpan</button></form>
                        </td>
                        <td><?= $loc['level'] === 'kota' ? '<span class="muted small">Akar</span>' : action_button('delete', ['id' => $n['id']], 'Hapus', 'btn btn-danger btn-sm', 'Hapus “' . $n['name'] . '”' . ($isKec ? '?' : ' beserta seluruh kecamatan di dalamnya?')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <aside class="card">
        <h2>Tambah wilayah</h2>
        <form method="post" class="form-card" style="box-shadow:none;padding:0;border:0">
            <?= csrf_field() ?><input type="hidden" name="action" value="add">
            <div class="field"><label for="parent">Induk</label>
                <select id="parent" name="parent_id"><?= tree_options($parents) ?></select>
                <p class="help muted small">Di bawah Kota → wilayah baru; di bawah wilayah → kecamatan baru.</p></div>
            <div class="field"><label for="name">Nama</label><input id="name" type="text" name="name" maxlength="100" required></div>
            <div class="field-row">
                <div class="field"><label for="lat">Lintang</label><input id="lat" type="text" name="lat" inputmode="decimal" placeholder="-7,2575"></div>
                <div class="field"><label for="lng">Bujur</label><input id="lng" type="text" name="lng" inputmode="decimal" placeholder="112,7521"></div>
            </div>
            <p class="muted small">Koordinat wajib untuk kecamatan (rentang Surabaya: lintang −7,45 s/d −7,10; bujur 112,55 s/d 112,90).</p>
            <button class="btn btn-primary" type="submit">Tambah</button>
        </form>
    </aside>
</div>
<?php page_end();
