<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

LabKit::boot();
$M = 'recursive';

if (is_post()) {
    csrf_check();
    $op = (string) input('op', '');
    $res = LabKit::attempt(static function () use ($op): array {
        switch ($op) {
            case 'categories':
                $rootRaw = (string) input('root', '');
                $rootId = $rootRaw === '' ? null : (int) $rootRaw;
                $r = Recursive::traverse(Category::all(), $rootId);
                return [
                    'title' => 'Traversal kategori selesai',
                    'detail' => "{$r['count']} kategori dikunjungi dengan {$r['calls']} pemanggilan rekursif; kedalaman maksimum {$r['max_depth']}.",
                    'extra' => ['kind' => 'categories', 'nodes' => $r['nodes'], 'trace' => $r['trace']],
                ];
            case 'factorial':
                $n = (int) input('n', 5);
                $r = Recursive::factorial($n);
                return [
                    'title' => "$n! = {$r['value']}",
                    'detail' => "{$r['calls']} pemanggilan. Kasus dasar: faktorial(1) = 1. Setiap pemanggilan menunggu hasil pemanggilan di bawahnya.",
                    'extra' => ['kind' => 'trace', 'trace' => $r['trace']],
                ];
            case 'fibonacci':
                $n = (int) input('n', 8);
                $r = Recursive::fibonacci($n);
                return [
                    'title' => "fib($n) = {$r['value']}",
                    'detail' => "{$r['calls']} pemanggilan untuk n = $n. Sub-masalah yang sama dihitung berulang, itulah mengapa rekursi naif ini O(2^n).",
                    'extra' => ['kind' => 'trace', 'trace' => $r['trace']],
                ];
        }
        throw new DomainException('Operasi tidak dikenal.');
    });
    LabKit::finish($M, $res);
}

$res = LabKit::result($M);
$extra = $res['extra'] ?? null;
$categories = LogService::silently(static fn(): array => Category::flat());

page_start('Recursive Execution', [
    'lab' => 'recursive',
    'heading' => 'Recursive Execution',
    'lead' => 'Rekursi memecah masalah menjadi masalah yang sama tetapi lebih kecil. Di ShareBite, rekursi menelusuri kategori dan subkategori makanan.',
]);
?>
<div class="lab-cols">
    <div>
        <section class="card">
            <div class="card-head"><h2>Hasil penelusuran</h2></div>
            <?php if ($extra && $extra['kind'] === 'categories'): ?>
                <?= LabViz::indented($extra['nodes']) ?>
                <p class="lbl">Jejak pemanggilan (call / return)</p>
                <?= LabViz::trace($extra['trace']) ?>
            <?php elseif ($extra && $extra['kind'] === 'trace'): ?>
                <p class="lbl">Jejak pemanggilan (call / return)</p>
                <?= LabViz::trace($extra['trace']) ?>
            <?php else: ?>
                <div class="viz"><div class="viz-empty">Jalankan salah satu operasi untuk melihat jejak rekursi.</div></div>
            <?php endif; ?>
        </section>
        <?= LabKit::resultCard($res) ?>
        <section class="card">
            <h2>Operasi</h2>
            <div class="ops">
                <?= LabKit::form('categories', 'Telusuri kategori') ?>
                    <div class="field">
                        <label for="root">Mulai dari</label>
                        <select id="root" name="root">
                            <option value="">Seluruh kategori</option>
                            <?= tree_options($categories, null, true) ?>
                        </select>
                    </div>
                    <button class="btn btn-primary" type="submit">Jalankan traversal</button>
                </form>
                <?= LabKit::form('factorial', 'Faktorial') ?>
                    <div class="field"><label for="fn">n (0–20)</label><input id="fn" type="number" name="n" min="0" max="20" value="5"></div>
                    <button class="btn" type="submit">Hitung n!</button>
                </form>
                <?= LabKit::form('fibonacci', 'Fibonacci') ?>
                    <div class="field"><label for="bn">n (0–15)</label><input id="bn" type="number" name="n" min="0" max="15" value="6"></div>
                    <button class="btn" type="submit">Hitung fib(n)</button>
                </form>
            </div>
        </section>
    </div>
    <div>
        <?= LabKit::logPanel('RECURSIVE') ?>
        <?= LabKit::complexityCard(Recursive::complexity()) ?>
        <?= LabKit::about('Dipakai di ShareBite', [
            'Fungsi rekursif menelusuri <strong>kategori → subkategori → sub-subkategori</strong> tanpa batas kedalaman tetap.',
            'Filter <strong>Explore Food</strong>: memilih “Roti &amp; Kue” otomatis mencakup semua subkategorinya.',
            'Setiap rekursi punya <strong>kasus dasar</strong> (berhenti) dan <strong>kasus rekursif</strong> (memanggil diri sendiri).',
        ]) ?>
    </div>
</div>
<?php page_end();
