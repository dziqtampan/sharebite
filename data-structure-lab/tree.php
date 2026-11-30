<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

LabKit::boot();
$M = 'tree';
$make = static fn(string $dataset = 'kategori'): Tree => $dataset === 'wilayah' ? Location::tree() : Category::tree();
/** @var Tree $tree */
$tree = LabKit::get($M, $make);

if (is_post()) {
    csrf_check();
    $op = (string) input('op', '');
    $res = LabKit::attempt(static function () use ($tree, $op, $M, $make): array {
        switch ($op) {
            case 'insert':
                $name = (string) input('name', '');
                $parentRaw = (string) input('parent', '');
                $parent = $parentRaw === '' ? null : (int) $parentRaw;
                $id = $tree->nextId();
                $r = $tree->insert($parent, $id, $name);
                return ['title' => 'Insert berhasil', 'detail' => "Node “{$r['name']}” (ID $id) ditambahkan. Total node: {$tree->size()}, tinggi pohon: {$tree->height()}.", 'viz' => ['hit' => [(string) $id]]];
            case 'delete':
                $id = (int) input('node', -1);
                $r = $tree->delete($id);
                return ['title' => 'Delete berhasil', 'detail' => "Node “{$r['name']}” dihapus bersama subpohonnya ({$r['removed']} simpul). Sisa node: {$tree->size()}."];
            case 'search':
                $kw = (string) input('keyword', '');
                if ($kw === '') {
                    throw new DomainException('Isi kata kunci pencarian.');
                }
                $found = $tree->search($kw);
                return [
                    'title' => $found ? count($found) . ' node ditemukan' : 'Tidak ada hasil',
                    'detail' => $found ? implode(' | ', array_map(static fn(array $f): string => $f['path'], $found)) : "Tidak ada node yang cocok dengan “{$kw}”.",
                    'viz' => ['hit' => array_map(static fn(array $f): string => (string) $f['id'], $found)],
                ];
            case 'traverse':
                $order = (string) input('order', 'preorder');
                $nodes = $tree->traverse($order);
                $names = ['preorder' => 'Preorder (akar → anak)', 'postorder' => 'Postorder (anak → akar)', 'levelorder' => 'Level-order (per tingkat)'];
                return [
                    'title' => ($names[$order] ?? $order) . ' selesai',
                    'detail' => count($nodes) . ' node dikunjungi: ' . implode(' → ', array_map(static fn(array $n): string => $n['name'], $nodes)),
                    'viz' => ['order' => array_map(static fn(array $n): string => (string) $n['id'], $nodes)],
                ];
            case 'subtree':
                $id = (int) input('node', -1);
                $ids = $tree->descendantIds($id);
                return ['title' => 'Subtree dikumpulkan', 'detail' => count($ids) . ' ID (node dan seluruh keturunannya): ' . implode(', ', $ids) . '. Inilah cara filter kategori/wilayah pada Explore bekerja.', 'viz' => ['order' => array_map('strval', $ids)]];
            case 'reset':
                $dataset = (string) input('dataset', 'kategori');
                LabKit::put($M, $make($dataset));
                return ['title' => 'Pohon dimuat ulang', 'detail' => $dataset === 'wilayah' ? 'Hierarki wilayah Surabaya dimuat dari database ke sandbox.' : 'Hierarki kategori makanan dimuat dari database ke sandbox.'];
        }
        throw new DomainException('Operasi tidak dikenal.');
    });
    LabKit::finish($M, $res);
}

$res = LabKit::result($M);
$tree = LabKit::get($M, $make);
$flat = $tree->flatten();

page_start('Tree Visualizer', [
    'lab' => 'tree',
    'heading' => 'Tree Visualizer',
    'lead' => 'Tree menyusun data secara hierarkis. Di ShareBite, tree dipakai untuk hierarki kategori makanan dan wilayah Surabaya.',
]);
?>
<section class="card" style="margin-bottom:1.25rem">
    <div class="card-head"><h2>Visualisasi</h2><span class="muted small">Node: <?= $tree->size() ?> · Tinggi: <?= $tree->height() ?></span></div>
    <?= LabViz::treeSvg($tree->toArray(), $res['viz'] ?? []) ?>
</section>
<div style="margin-bottom:1.25rem"><?= LabKit::resultCard($res) ?></div>
<div class="lab-cols">
    <div>
        <section class="card">
            <h2>Operasi</h2>
            <div class="ops">
                <?= LabKit::form('insert', 'Insert') ?>
                    <div class="field"><label for="nm">Nama node baru</label><input id="nm" type="text" name="name" maxlength="60" placeholder="mis. Kue Basah" required></div>
                    <div class="field"><label for="pr">Induk (parent)</label>
                        <select id="pr" name="parent"><?= $flat ? tree_options($flat) : '<option value="">(pohon kosong: node ini menjadi akar)</option>' ?></select></div>
                    <button class="btn btn-primary" type="submit">Tambah node</button>
                </form>
                <?= LabKit::form('delete', 'Delete') ?>
                    <div class="field"><label for="dn">Node yang dihapus</label><select id="dn" name="node"><?= tree_options($flat) ?></select></div>
                    <p class="muted small">Seluruh subpohon ikut terhapus.</p>
                    <button class="btn btn-danger" type="submit">Hapus node</button>
                </form>
                <?= LabKit::form('search', 'Search') ?>
                    <div class="field"><label for="kw">Kata kunci / ID</label><input id="kw" type="text" name="keyword" maxlength="60" placeholder="mis. roti"></div>
                    <button class="btn" type="submit">Cari</button>
                </form>
                <?= LabKit::form('traverse', 'Traversal') ?>
                    <div class="field"><label for="ord">Urutan</label>
                        <select id="ord" name="order">
                            <option value="preorder">Preorder</option>
                            <option value="postorder">Postorder</option>
                            <option value="levelorder">Level-order</option>
                        </select></div>
                    <button class="btn" type="submit">Telusuri</button>
                </form>
                <?= LabKit::form('subtree', 'Subtree') ?>
                    <div class="field"><label for="sn">Mulai dari node</label><select id="sn" name="node"><?= tree_options($flat) ?></select></div>
                    <button class="btn" type="submit">Kumpulkan keturunan</button>
                </form>
                <?= LabKit::form('reset', 'Muat ulang data') ?>
                    <div class="field"><label for="ds">Sumber data</label>
                        <select id="ds" name="dataset"><option value="kategori">Kategori makanan</option><option value="wilayah">Wilayah Surabaya</option></select></div>
                    <button class="btn btn-danger" type="submit">Muat ulang</button>
                </form>
            </div>
        </section>
    </div>
    <div>
        <?= LabKit::logPanel('TREE') ?>
        <?= LabKit::complexityCard(Tree::complexity()) ?>
        <?= LabKit::about('Dipakai di ShareBite', [
            'Kategori makanan: <strong>Semua Kategori → Roti &amp; Kue → Roti Tawar</strong>.',
            'Wilayah: <strong>Kota Surabaya → wilayah → kecamatan</strong>.',
            'Admin menambah atau menghapus kategori/wilayah lewat <strong>Insert</strong> dan <strong>Delete</strong> pada tree; hasilnya baru disimpan ke database.',
            'Filter wilayah di Explore memakai <strong>Subtree</strong> untuk mengambil semua kecamatan di bawah satu wilayah.',
        ]) ?>
    </div>
</div>
<?php page_end();
