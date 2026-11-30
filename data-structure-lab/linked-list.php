<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

LabKit::boot();
$M = 'linked-list';
$make = static fn(): LinkedList => new LinkedList('food', 'title');
/** @var LinkedList $list */
$list = LabKit::get($M, $make);

/** Baca & validasi isian makanan dari form. */
$readFood = static function () use ($M): array {
    $title = (string) input('title', '');
    $portions = (int) input('portions', 0);
    if ($title === '' || mb_strlen($title) > 60) {
        throw new DomainException('Isi nama makanan (1–60 karakter).');
    }
    if ($portions < 1 || $portions > 500) {
        throw new DomainException('Jumlah porsi harus 1–500.');
    }
    $code = code('FOOD', LabKit::nextId($M));
    return ['id' => $code, 'code' => $code, 'title' => $title, 'portions' => $portions];
};

if (is_post()) {
    csrf_check();
    $op = (string) input('op', '');
    $res = LabKit::attempt(static function () use ($list, $op, $M, $readFood, $make): array {
        switch ($op) {
            case 'insert_first':
                $d = $list->insertFirst($readFood());
                return ['title' => 'Insert di awal berhasil', 'detail' => "{$d['code']} {$d['title']} menjadi HEAD baru. Jumlah node: {$list->size()}.", 'viz' => ['flash' => $d['id']]];
            case 'insert_last':
                $d = $list->insertLast($readFood());
                return ['title' => 'Insert di akhir berhasil', 'detail' => "{$d['code']} {$d['title']} ditambahkan setelah node terakhir. Jumlah node: {$list->size()}.", 'viz' => ['flash' => $d['id']]];
            case 'insert_at':
                $index = (int) input('index', 0);
                $d = $list->insertAt($index, $readFood());
                return ['title' => 'Insert pada indeks berhasil', 'detail' => "{$d['code']} {$d['title']} disisipkan pada indeks $index. Jumlah node: {$list->size()}.", 'viz' => ['flash' => $d['id']]];
            case 'delete':
                $key = (string) input('key', '');
                if ($key === '') {
                    throw new DomainException('Isi ID atau kode makanan yang akan dihapus, mis. FOOD-001.');
                }
                $d = $list->delete($key);
                return ['title' => 'Delete berhasil', 'detail' => LabKit::label($d) . ' dihapus; penunjuk node sebelumnya kini melompati node tersebut.', 'viz' => ['ghost' => LabKit::label($d)]];
            case 'search':
                $kw = (string) input('keyword', '');
                if ($kw === '') {
                    throw new DomainException('Isi kata kunci pencarian.');
                }
                $found = $list->search($kw);
                $ids = array_map(static fn(array $f): string => (string) $f['data']['id'], $found);
                return [
                    'title' => $found ? count($found) . ' hasil ditemukan' : 'Tidak ada hasil',
                    'detail' => $found
                        ? 'Ditemukan pada indeks ' . implode(', ', array_map(static fn(array $f): string => (string) $f['index'], $found)) . ' (pencarian linear dari HEAD, O(n)).'
                        : "Tidak ada node yang cocok dengan “{$kw}”. Seluruh {$list->size()} node sudah diperiksa.",
                    'viz' => ['hit' => $ids],
                ];
            case 'traverse':
                $all = $list->traverse();
                return [
                    'title' => 'Traverse selesai',
                    'detail' => $all ? 'Dari HEAD ke tail: ' . implode(' → ', array_map([LabKit::class, 'label'], $all)) : 'List kosong.',
                    'viz' => ['hl' => array_map(static fn(array $d): string => (string) $d['id'], $all)],
                ];
            case 'seed':
                foreach ([['Roti Tawar', 12], ['Nasi Kotak', 30], ['Donat Kentang', 20]] as [$title, $portions]) {
                    $code = code('FOOD', LabKit::nextId($M));
                    $list->insertLast(['id' => $code, 'code' => $code, 'title' => $title, 'portions' => $portions]);
                }
                return ['title' => 'Contoh data dimuat', 'detail' => '3 makanan contoh ditambahkan di akhir list.', 'viz' => ['flash' => '']];
            case 'load_app':
                $rows = array_slice(Food::feed(), 0, 8);
                if (!$rows) {
                    throw new DomainException('Belum ada makanan yang sedang tersedia di aplikasi.');
                }
                $fresh = $make();
                $max = 0;
                LogService::silently(static function () use ($fresh, $rows, &$max): void {
                    foreach ($rows as $r) {
                        $fresh->insertLast(['id' => code('FOOD', (int) $r['id']), 'code' => code('FOOD', (int) $r['id']), 'title' => $r['title'], 'portions' => (int) $r['portions_available']]);
                        $max = max($max, (int) $r['id']);
                    }
                });
                LabKit::put($M, $fresh);
                LabKit::seedSequence($M, $max); // ID berikutnya tidak bentrok dengan ID dari aplikasi
                return ['title' => 'Dimuat dari aplikasi', 'detail' => count($rows) . ' makanan yang sedang tersedia dimuat sebagai node. Data aplikasi tidak berubah.'];
            case 'reset':
                LabKit::put($M, $make());
                return ['title' => 'List dikosongkan', 'detail' => 'Sandbox Linked List kembali kosong.'];
        }
        throw new DomainException('Operasi tidak dikenal.');
    });
    LabKit::finish($M, $res);
}

$res = LabKit::result($M);
$list = LabKit::get($M, $make);

page_start('Linked List Visualizer', [
    'lab' => 'linked-list',
    'heading' => 'Linked List Visualizer',
    'lead' => 'Linked list menyimpan elemen sebagai node yang saling menunjuk. Di ShareBite, daftar makanan dikelola dengan linked list karena sering bertambah dan berkurang.',
]);
?>
<div class="lab-cols">
    <div>
        <section class="card"><div class="card-head"><h2>Visualisasi</h2></div><?= LabViz::linkedList($list->toArray(), $res['viz'] ?? []) ?></section>
        <?= LabKit::resultCard($res) ?>
        <section class="card">
            <h2>Operasi</h2>
            <div class="ops">
                <?= LabKit::form('', 'Insert') ?>
                    <div class="field"><label for="t">Nama makanan</label><input id="t" type="text" name="title" maxlength="60" placeholder="mis. Risol Mayo"></div>
                    <div class="field"><label for="p">Porsi</label><input id="p" type="number" name="portions" min="1" max="500" value="10"></div>
                    <div class="field"><label for="i">Indeks (untuk “Insert di indeks”)</label><input id="i" type="number" name="index" min="0" value="0"></div>
                    <div class="btn-row">
                        <button class="btn btn-primary" type="submit" name="op" value="insert_first">Di awal</button>
                        <button class="btn btn-primary" type="submit" name="op" value="insert_last">Di akhir</button>
                        <button class="btn" type="submit" name="op" value="insert_at">Di indeks</button>
                    </div>
                </form>
                <?= LabKit::form('delete', 'Delete') ?>
                    <div class="field"><label for="k">ID / kode makanan</label><input id="k" type="text" name="key" maxlength="30" placeholder="mis. FOOD-001"></div>
                    <button class="btn btn-danger" type="submit">Hapus node</button>
                </form>
                <?= LabKit::form('search', 'Search') ?>
                    <div class="field"><label for="kw">Kata kunci / ID</label><input id="kw" type="text" name="keyword" maxlength="60" placeholder="mis. roti"></div>
                    <button class="btn" type="submit">Cari</button>
                </form>
                <?= LabKit::form('', 'Traverse · Data') ?>
                    <div class="btn-row">
                        <button class="btn" type="submit" name="op" value="traverse">Traverse</button>
                        <button class="btn" type="submit" name="op" value="seed">Isi contoh data</button>
                        <button class="btn" type="submit" name="op" value="load_app">Muat makanan aplikasi</button>
                        <button class="btn btn-danger" type="submit" name="op" value="reset">Kosongkan</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
    <div>
        <?= LabKit::logPanel('LINKED LIST') ?>
        <?= LabKit::complexityCard(LinkedList::complexity()) ?>
        <?= LabKit::about('Dipakai di ShareBite', [
            'Daftar makanan donatur dan hasil <strong>Explore Food</strong> dimuat ke linked list.',
            '<strong>Search</strong> dan <strong>Traverse</strong> dengan filter dipakai untuk pencarian serta penyaringan makanan.',
            '<strong>Insert</strong> dan <strong>Delete</strong> tidak perlu menggeser elemen lain, cukup mengubah penunjuk <code>next</code>.',
        ]) ?>
    </div>
</div>
<?php page_end();
