<?php
/**
 * Uji otomatis enam struktur data ShareBite (tanpa database).
 *
 * Jalankan dari folder proyek:   php tests/run_structure_tests.php
 */
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . '/app');
define('STORAGE_PATH', sys_get_temp_dir() . '/sharebite_test');
define('LOG_TO_DATABASE', false);   // uji murni: tidak menyentuh MySQL
define('LOG_TO_TERMINAL', false);   // jangan penuhi terminal saat pengujian

spl_autoload_register(static function (string $class): void {
    foreach (['structures', 'services'] as $dir) {
        $file = APP_PATH . "/$dir/$class.php";
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

$_SESSION = [];
$passed = 0;
$failed = 0;

function check(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [OK]    $name\n";
    } else {
        $failed++;
        echo "  [GAGAL] $name" . ($detail !== '' ? " -> $detail" : '') . "\n";
    }
}

function throwsStructure(callable $fn): bool
{
    try {
        $fn();
    } catch (StructureException) {
        return true;
    }
    return false;
}

function ids(array $items): string
{
    return implode(',', array_map(static fn($i) => $i['id'], $items));
}

/* ------------------------------------------------------------------ STACK */
echo "STACK\n";
$s = new Stack('activity');
$s->push(['id' => 1, 'code' => 'ACT-001']);
$s->push(['id' => 2, 'code' => 'ACT-002']);
$s->push(['id' => 3, 'code' => 'ACT-003']);
check('peek mengembalikan elemen puncak', $s->peek()['id'] === 3);
check('display: puncak -> dasar', ids($s->display()) === '3,2,1');
check('pop mengikuti LIFO', $s->pop()['id'] === 3 && $s->pop()['id'] === 2 && $s->size() === 1);
$s->pop();
check('stack kosong setelah semua di-pop', $s->isEmpty());
check('pop pada stack kosong -> underflow', throwsStructure(fn() => $s->pop()));
check('peek pada stack kosong -> exception', throwsStructure(fn() => $s->peek()));
$s->push(['id' => 9]);
check('push setelah kosong kembali bekerja', $s->peek()['id'] === 9 && $s->size() === 1);

/* ------------------------------------------------------------------ QUEUE */
echo "QUEUE\n";
$q = new Queue('request');
foreach ([1, 2, 3] as $n) {
    $q->enqueue(['id' => $n, 'code' => "REQ-00$n"]);
}
check('peek = elemen terdepan', $q->peek()['id'] === 1);
check('dequeue mengikuti FIFO', $q->dequeue()['id'] === 1 && $q->dequeue()['id'] === 2);
$q->enqueue(['id' => 4]);
check('display: depan -> belakang', ids($q->display()) === '3,4');
$q->dequeue();
$q->dequeue();
check('queue kosong + penunjuk di-reset', $q->isEmpty() && $q->size() === 0);
check('dequeue pada queue kosong -> underflow', throwsStructure(fn() => $q->dequeue()));
$q->enqueue(['id' => 7]);
check('enqueue setelah reset bekerja', $q->peek()['id'] === 7);

/* ------------------------------------------------------------ LINKED LIST */
echo "LINKED LIST\n";
$l = new LinkedList('food', 'title');
$l->insertLast(['id' => 1, 'code' => 'FOOD-001', 'title' => 'Nasi Kotak']);
$l->insertLast(['id' => 2, 'code' => 'FOOD-002', 'title' => 'Roti Tawar']);
$l->insertFirst(['id' => 3, 'code' => 'FOOD-003', 'title' => 'Jus Jeruk']);
$l->insertAt(1, ['id' => 4, 'code' => 'FOOD-004', 'title' => 'Roti Manis']);
check('urutan setelah insert awal/akhir/indeks', ids($l->toArray()) === '3,4,1,2');
check('insert indeks di luar jangkauan -> exception', throwsStructure(fn() => $l->insertAt(9, ['id' => 5])));
check('insert ID duplikat -> exception', throwsStructure(fn() => $l->insertLast(['id' => 1, 'title' => 'x'])));
check('search kata kunci "roti" -> 2 hasil', count($l->search('roti')) === 2);
check('search by code', $l->search('FOOD-001')[0]['index'] === 2);
check('traverse dengan filter', ids($l->traverse(fn($d) => $d['id'] > 2)) === '3,4');
check('delete di tengah', $l->delete(4)['id'] === 4 && ids($l->toArray()) === '3,1,2');
check('delete head', $l->delete('FOOD-003')['id'] === 3 && ids($l->toArray()) === '1,2');
check('delete tail', $l->delete(2)['id'] === 2 && $l->size() === 1);
$l->insertLast(['id' => 8, 'title' => 'Setelah hapus tail']);
check('tail tetap benar setelah delete tail', ids($l->toArray()) === '1,8');
check('delete ID tak ada -> exception', throwsStructure(fn() => $l->delete(99)));
$copy = unserialize(serialize($l));
check('serialize/unserialize menjaga isi list', ids($copy->toArray()) === '1,8' && $copy->size() === 2);

/* -------------------------------------------------------------- RECURSIVE */
echo "RECURSIVE\n";
$cats = [
    ['id' => 1, 'parent_id' => null, 'name' => 'Makanan Berat', 'icon' => ''],
    ['id' => 2, 'parent_id' => 1, 'name' => 'Nasi & Lauk', 'icon' => ''],
    ['id' => 3, 'parent_id' => 2, 'name' => 'Nasi Kotak', 'icon' => ''],
    ['id' => 4, 'parent_id' => null, 'name' => 'Roti & Kue', 'icon' => ''],
    ['id' => 5, 'parent_id' => 4, 'name' => 'Roti', 'icon' => ''],
    ['id' => 6, 'parent_id' => 5, 'name' => 'Roti Tawar', 'icon' => ''],
];
$r = Recursive::traverse($cats);
check('traversal seluruh kategori: 6 node', $r['count'] === 6);
check('urutan pre-order', implode(',', array_column($r['nodes'], 'id')) === '1,2,3,4,5,6');
check('kedalaman maksimum = 3 (level anak terdalam diproses di depth 2)', $r['max_depth'] === 3);
check('path kategori terbentuk', $r['nodes'][2]['path'] === 'Makanan Berat › Nasi & Lauk › Nasi Kotak');
check('descendantIds(4) = 4,5,6', implode(',', Recursive::descendantIds($cats, 4)) === '4,5,6');
check('kategori tak ada -> exception', throwsStructure(fn() => Recursive::traverse($cats, 99)));
check('faktorial(5) = 120', Recursive::factorial(5)['value'] === 120);
check('faktorial(0) = 1', Recursive::factorial(0)['value'] === 1);
$fib = Recursive::fibonacci(10);
check('fibonacci(10) = 55 dengan 177 pemanggilan', $fib['value'] === 55 && $fib['calls'] === 177);

/* ------------------------------------------------------------------- TREE */
echo "TREE\n";
$t = Tree::fromRows($cats, 'Semua Kategori', 'category');
check('akar virtual dibuat untuk banyak akar', $t->toArray()['id'] === 0 && $t->size() === 7);
check('tinggi pohon = 4 tingkat', $t->height() === 4);
$t->insert(5, 7, 'Roti Manis');
check('insert menambah node', $t->size() === 8);
check('insert ID duplikat -> exception', throwsStructure(fn() => $t->insert(5, 7, 'Dobel')));
check('insert induk tak ada -> exception', throwsStructure(fn() => $t->insert(99, 50, 'Yatim')));
$found = $t->search('roti');
check('search "roti" menemukan 4 node dengan path', count($found) === 4 && str_contains($found[1]['path'], 'Roti & Kue'));
check('preorder', implode(',', array_column($t->traverse('preorder'), 'id')) === '0,1,2,3,4,5,6,7');
check('postorder', implode(',', array_column($t->traverse('postorder'), 'id')) === '3,2,1,6,7,5,4,0');
check('levelorder', implode(',', array_column($t->traverse('levelorder'), 'id')) === '0,1,4,2,5,3,6,7');
check('descendantIds subpohon "Roti & Kue"', implode(',', $t->descendantIds(4)) === '4,5,6,7');
$del = $t->delete(4);
check('delete subpohon menghitung semua simpul (4)', $del['removed'] === 4 && $t->size() === 4);
check('delete ID tak ada -> exception', throwsStructure(fn() => $t->delete(99)));
$single = Tree::fromRows([
    ['id' => 1, 'parent_id' => null, 'name' => 'Kota Surabaya', 'level' => 'kota'],
    ['id' => 2, 'parent_id' => 1, 'name' => 'Surabaya Timur', 'level' => 'wilayah'],
], 'x', 'location');
check('satu akun akar -> tanpa akar virtual', $single->toArray()['id'] === 1);

/* ------------------------------------------------------------------ GRAPH */
echo "GRAPH\n";
$g = new Graph();
foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $v) {
    $g->addVertex($v);
}
$g->addEdge('A', 'B', 4);
$g->addEdge('A', 'C', 2);
$g->addEdge('B', 'C', 1);
$g->addEdge('B', 'D', 5);
$g->addEdge('C', 'D', 8);
$g->addEdge('D', 'E', 3);
check('jumlah vertex & edge', $g->vertexCount() === 6 && $g->edgeCount() === 6);
check('vertex duplikat -> exception', throwsStructure(fn() => $g->addVertex('A')));
check('edge ke vertex tak ada -> exception', throwsStructure(fn() => $g->addEdge('A', 'Z', 1)));
check('bobot <= 0 -> exception', throwsStructure(fn() => $g->addEdge('A', 'B', 0)));
check('BFS dari A', implode('', $g->bfs('A')['order']) === 'ABCDE');
check('DFS dari A', implode('', $g->dfs('A')['order']) === 'ABCDE');
$d = $g->dijkstra('A', 'E');
check('Dijkstra A->E jarak 11', $d['distance'] === 11.0, (string) $d['distance']);
check('Dijkstra A->E jalur A-C-B-D-E', implode('', $d['path']) === 'ACBDE', implode('', $d['path'] ?? []));
check('Dijkstra ke vertex terisolasi -> path null', $g->dijkstra('A', 'F')['path'] === null);
check('Dijkstra tanpa tujuan: jarak ke semua', $g->dijkstra('A')['distances']['D'] === 8.0 && $g->dijkstra('A')['distances']['F'] === null);
check('komponen terhubung = 2 (F terisolasi)', count($g->components()) === 2);
$g->addEdge('E', 'F', 1);
check('setelah edge E-F graf terhubung', count($g->components()) === 1);
check('BFS dari vertex tak ada -> exception', throwsStructure(fn() => $g->bfs('Z')));
$numeric = new Graph();
$numeric->addVertex('10');
$numeric->addVertex('20');
$numeric->addEdge('10', '20', 2.5);
check('ID vertex numerik tetap string-aman', $numeric->dijkstra('10', '20')['distance'] === 2.5 && implode(',', $numeric->bfs('10')['order']) === '10,20');

/* ---------------------------------------------------------------- LOGGING */
echo "LOGGING\n";
$_SESSION['web_log'] = [];
$probe = new Stack('activity');
$probe->push(['id' => 1, 'code' => 'ACT-001']);
$last = LogService::recentWeb('STACK', 1)[0] ?? null;
check('Web Log mencatat PUSH sukses', $last !== null && $last['operation'] === 'PUSH' && $last['status'] === 'SUCCESS');
check('format terminal: [STACK] PUSH activity ACT-001 SUCCESS', $last !== null && LogService::line($last) === '[STACK] PUSH activity ACT-001 SUCCESS');
try {
    (new Stack())->pop();
} catch (StructureException) {
}
$fail = LogService::recentWeb('STACK', 1)[0] ?? null;
check('operasi gagal tercatat FAILED', $fail !== null && $fail['status'] === 'FAILED');
$before = count($_SESSION['web_log']);
LogService::silently(fn() => $probe->push(['id' => 2]));
check('silently() tidak mencatat log', count($_SESSION['web_log']) === $before);

echo "\nHasil: $passed lulus, $failed gagal\n";
exit($failed === 0 ? 0 : 1);
