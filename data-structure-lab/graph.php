<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

LabKit::boot();
$M = 'graph';

/** Graph contoh kecil: mudah dihitung manual (jarak A→E = 11 via A-C-B-D-E). */
$sample = static function (): Graph {
    $g = new Graph();
    LogService::silently(static function () use ($g): void {
        foreach (['A', 'B', 'C', 'D', 'E'] as $v) {
            $g->addVertex($v, "Titik $v");
        }
        $g->addVertex('F', 'Titik F (terpisah)'); // sengaja tanpa edge: contoh vertex tak terjangkau
        foreach ([['A', 'B', 4], ['A', 'C', 2], ['B', 'C', 1], ['B', 'D', 5], ['C', 'D', 8], ['D', 'E', 3]] as [$a, $b, $w]) {
            $g->addEdge($a, $b, (float) $w);
        }
    });
    return $g;
};
$make = static function (string $dataset = 'surabaya') use ($sample): Graph {
    return $dataset === 'contoh' ? $sample() : clone RouteService::graph();
};
/** @var Graph $graph */
$graph = LabKit::get($M, $make);

$num = static function (string $raw): ?float {
    $raw = trim(str_replace(',', '.', $raw));
    if ($raw === '') {
        return null;
    }
    if (!is_numeric($raw)) {
        throw new DomainException("“{$raw}” bukan angka yang valid.");
    }
    return (float) $raw;
};

if (is_post()) {
    csrf_check();
    $op = (string) input('op', '');
    $res = LabKit::attempt(static function () use ($graph, $op, $M, $make, $num): array {
        switch ($op) {
            case 'add_vertex':
                $id = (string) input('id', '');
                $label = (string) input('label', '');
                $lat = $num((string) input('lat', ''));
                $lng = $num((string) input('lng', ''));
                if (($lat === null) !== ($lng === null)) {
                    throw new DomainException('Isi lintang dan bujur sekaligus, atau kosongkan keduanya.');
                }
                $v = $graph->addVertex($id, $label, $lat, $lng);
                return ['title' => 'Add Vertex berhasil', 'detail' => "Vertex {$v['id']} ({$v['label']}) ditambahkan. Total vertex: {$graph->vertexCount()}." . ($lat === null ? ' Tanpa koordinat, tampilan graph beralih ke tata letak melingkar.' : '')];
            case 'add_edge':
                $from = (string) input('from', '');
                $to = (string) input('to', '');
                $w = $num((string) input('weight', ''));
                if ($w === null) {
                    $a = $graph->vertex($from);
                    $b = $graph->vertex($to);
                    if ($a === null || $b === null || $a['lat'] === null || $b['lat'] === null) {
                        throw new DomainException('Isi bobot edge (atau pastikan kedua vertex punya koordinat agar jarak dihitung otomatis).');
                    }
                    $w = round(haversine_km($a['lat'], $a['lng'], $b['lat'], $b['lng']) * 1.3, 2);
                }
                $e = $graph->addEdge($from, $to, $w);
                return ['title' => 'Add Edge berhasil', 'detail' => "Edge {$e['from']} — {$e['to']} dengan bobot {$e['weight']} ditambahkan. Total edge: {$graph->edgeCount()}.", 'viz' => ['path' => [$e['from'], $e['to']]]];
            case 'bfs':
                $start = (string) input('start', '');
                $r = $graph->bfs($start);
                $names = array_map(static fn(string $id): string => $graph->vertex($id)['label'], $r['order']);
                $maxLevel = max($r['levels']);
                return [
                    'title' => 'BFS selesai: ' . count($r['order']) . ' vertex',
                    'detail' => 'Urutan kunjungan (per tingkat, memakai Queue): ' . implode(' → ', $names) . ". Tingkat terjauh: $maxLevel.",
                    'viz' => ['order' => $r['order'], 'src' => $start],
                ];
            case 'dfs':
                $start = (string) input('start', '');
                $r = $graph->dfs($start);
                $names = array_map(static fn(string $id): string => $graph->vertex($id)['label'], $r['order']);
                return [
                    'title' => 'DFS selesai: ' . count($r['order']) . ' vertex',
                    'detail' => 'Urutan kunjungan (menyelam sedalam mungkin, memakai Stack): ' . implode(' → ', $names) . '.',
                    'viz' => ['order' => $r['order'], 'src' => $start],
                ];
            case 'dijkstra':
                $start = (string) input('start', '');
                $endRaw = (string) input('end', '');
                $end = $endRaw === '' ? null : $endRaw;
                $r = $graph->dijkstra($start, $end);
                $label = static fn(string $id): string => $graph->vertex($id)['label'];
                if ($end === null) {
                    return [
                        'title' => 'Dijkstra selesai (ke semua vertex)',
                        'detail' => count($r['order']) . ' vertex terjangkau dari ' . $label($start) . '. Jarak terpendek ke tiap vertex ada pada tabel di bawah visualisasi.',
                        'viz' => ['order' => $r['order'], 'src' => $start],
                        'extra' => ['dijkstra' => $r],
                    ];
                }
                if ($r['path'] === null) {
                    return ['title' => 'Tidak ada jalur', 'detail' => $label($end) . ' tidak terhubung dengan ' . $label($start) . ' (berada pada komponen graph yang berbeda).', 'viz' => ['src' => $start], 'extra' => ['dijkstra' => $r]];
                }
                return [
                    'title' => 'Jarak terpendek: ' . $r['distance'],
                    'detail' => 'Jalur: ' . implode(' → ', array_map($label, $r['path'])) . '. Total bobot ' . $r['distance'] . ' (untuk graph Surabaya satuannya km jalan).',
                    'viz' => ['path' => $r['path'], 'src' => $start],
                    'extra' => ['dijkstra' => $r],
                ];
            case 'reset':
                $dataset = (string) input('dataset', 'surabaya');
                LabKit::put($M, $make($dataset));
                return ['title' => 'Graph dimuat ulang', 'detail' => $dataset === 'contoh'
                    ? 'Graph contoh 6 vertex dimuat. Coba Dijkstra A → E: hasilnya 11 via A → C → B → D → E.'
                    : 'Graph kecamatan Surabaya dimuat: tiap kecamatan terhubung ke 3 tetangga terdekat, bobot = jarak garis lurus × 1,3.'];
        }
        throw new DomainException('Operasi tidak dikenal.');
    });
    LabKit::finish($M, $res);
}

$res = LabKit::result($M);
$graph = LabKit::get($M, $make);
$vertices = $graph->vertices();
usort($vertices, static fn(array $a, array $b): int => strcmp($a['label'], $b['label']));
$opts = static function (bool $blank = false, string $blankLabel = '') use ($vertices): string {
    $html = $blank ? '<option value="">' . e($blankLabel) . '</option>' : '';
    foreach ($vertices as $v) {
        $html .= '<option value="' . e($v['id']) . '">' . e($v['label']) . ($v['label'] !== $v['id'] ? ' (' . e($v['id']) . ')' : '') . '</option>';
    }
    return $html;
};
$dj = $res['extra']['dijkstra'] ?? null;

page_start('Graph Visualizer', [
    'lab' => 'graph',
    'heading' => 'Graph Visualizer',
    'lead' => 'Graph memodelkan hubungan antar lokasi. Di ShareBite, kecamatan adalah vertex, jarak antar kecamatan adalah edge, dan Dijkstra mencari rute distribusi terpendek.',
]);
?>
<section class="card" style="margin-bottom:1.25rem">
    <div class="card-head"><h2>Visualisasi</h2><span class="muted small">Vertex: <?= $graph->vertexCount() ?> · Edge: <?= $graph->edgeCount() ?></span></div>
    <?= LabViz::graphSvg($graph, $res['viz'] ?? []) ?>
    <?php if (!empty($res['viz']['order'])): ?>
        <?= LabViz::orderList(array_map(static fn(string $id): string => (string) ($graph->vertex($id)['label'] ?? $id), $res['viz']['order']), $dj ? 'Urutan vertex diproses' : 'Urutan kunjungan') ?>
    <?php endif; ?>
</section>
<div style="margin-bottom:1.25rem"><?= LabKit::resultCard($res) ?></div>
<div class="lab-cols">
    <div>
        <?php if ($dj): ?>
            <section class="card">
                <h2>Jarak terpendek dari <?= e($graph->vertex($dj['start'])['label'] ?? $dj['start']) ?></h2>
                <?php
                $rows = [];
                foreach ($dj['distances'] as $id => $d) {
                    $rows[] = ['id' => (string) $id, 'dist' => $d, 'prev' => $dj['previous'][$id] ?? null];
                }
                usort($rows, static fn(array $a, array $b): int => ($a['dist'] ?? INF) <=> ($b['dist'] ?? INF));
                echo simple_table($rows, [
                    'Vertex' => static fn(array $r): string => e($graph->vertex($r['id'])['label'] ?? $r['id']),
                    'Jarak' => static fn(array $r): string => $r['dist'] === null ? '<span class="muted">tidak terjangkau</span>' : '<strong>' . e((string) $r['dist']) . '</strong>',
                    'Datang dari' => static fn(array $r): string => $r['prev'] === null ? '<span class="muted">—</span>' : e($graph->vertex((string) $r['prev'])['label'] ?? (string) $r['prev']),
                ], 'Belum ada data.', 'Jarak terpendek Dijkstra');
                ?>
            </section>
        <?php endif; ?>
        <section class="card">
            <h2>Operasi</h2>
            <div class="ops">
                <?= LabKit::form('dijkstra', 'Dijkstra (jalur terpendek)') ?>
                    <div class="field"><label for="ds">Dari</label><select id="ds" name="start"><?= $opts() ?></select></div>
                    <div class="field"><label for="de">Ke (opsional)</label><select id="de" name="end"><?= $opts(true, 'Semua vertex') ?></select></div>
                    <button class="btn btn-primary" type="submit">Cari jalur</button>
                </form>
                <?= LabKit::form('', 'BFS · DFS') ?>
                    <div class="field"><label for="bs">Mulai dari</label><select id="bs" name="start"><?= $opts() ?></select></div>
                    <div class="btn-row">
                        <button class="btn" type="submit" name="op" value="bfs">BFS</button>
                        <button class="btn" type="submit" name="op" value="dfs">DFS</button>
                    </div>
                </form>
                <?= LabKit::form('add_vertex', 'Add Vertex') ?>
                    <div class="field"><label for="vi">ID vertex</label><input id="vi" type="text" name="id" maxlength="20" placeholder="mis. G" required></div>
                    <div class="field"><label for="vl">Nama (opsional)</label><input id="vl" type="text" name="label" maxlength="40"></div>
                    <div class="field-row">
                        <div class="field"><label for="la">Lintang</label><input id="la" type="text" name="lat" inputmode="decimal" placeholder="-7,2575"></div>
                        <div class="field"><label for="lo">Bujur</label><input id="lo" type="text" name="lng" inputmode="decimal" placeholder="112,7521"></div>
                    </div>
                    <button class="btn" type="submit">Tambah vertex</button>
                </form>
                <?= LabKit::form('add_edge', 'Add Edge') ?>
                    <div class="field"><label for="ef">Dari</label><select id="ef" name="from"><?= $opts() ?></select></div>
                    <div class="field"><label for="et">Ke</label><select id="et" name="to"><?= $opts() ?></select></div>
                    <div class="field"><label for="ew">Bobot</label><input id="ew" type="text" name="weight" inputmode="decimal" placeholder="kosong = jarak otomatis"></div>
                    <button class="btn" type="submit">Tambah edge</button>
                </form>
                <?= LabKit::form('reset', 'Muat ulang data') ?>
                    <div class="field"><label for="gd">Sumber data</label>
                        <select id="gd" name="dataset"><option value="surabaya">Kecamatan Surabaya</option><option value="contoh">Graph contoh (A–F)</option></select></div>
                    <button class="btn btn-danger" type="submit">Muat ulang</button>
                </form>
            </div>
        </section>
        <section class="card"><h2>Daftar ketetanggaan</h2><?= LabViz::adjacencyTable($graph) ?></section>
    </div>
    <div>
        <?= LabKit::logPanel('GRAPH') ?>
        <?= LabKit::complexityCard(Graph::complexity()) ?>
        <?= LabKit::about('Dipakai di ShareBite', [
            'Setiap kecamatan adalah <strong>vertex</strong>; tiap kecamatan terhubung ke tiga tetangga terdekat lewat <strong>edge</strong> berbobot jarak.',
            '<strong>Dijkstra</strong> menghitung rute distribusi terpendek: lokasi relawan → donatur → penerima.',
            '<strong>BFS</strong> dan <strong>DFS</strong> memastikan seluruh lokasi saling terjangkau (graph tidak terpecah).',
            'Pada Explore, urutan “Terdekat” memakai jarak dari lokasi pengguna.',
        ]) ?>
    </div>
</div>
<?php page_end();
