<?php
declare(strict_types=1);

/**
 * GRAPH berbobot (adjacency list) — hubungan lokasi donatur, penerima, dan relawan.
 *
 * Vertex = lokasi (kecamatan), edge = jalur antarlokasi dengan bobot jarak (km).
 * Operasi: Add Vertex, Add Edge, BFS (memakai Queue), DFS (memakai Stack),
 * dan Dijkstra untuk mencari jalur terpendek rute distribusi.
 */
final class Graph
{
    use Loggable;

    /** @var array<string,array{id:string,label:string,lat:?float,lng:?float}> */
    private array $vertices = [];
    /** @var array<string,array<string,float>> daftar ketetanggaan: id => [tetangga => bobot] */
    private array $adj = [];

    public function __construct(private bool $directed = false)
    {
    }

    public static function complexity(): array
    {
        return [
            'Add Vertex' => ['time' => 'O(1)', 'space' => 'O(1)', 'note' => 'Menambah kunci baru pada daftar ketetanggaan.'],
            'Add Edge'   => ['time' => 'O(1)', 'space' => 'O(1)', 'note' => 'Menambah tetangga pada (dua) daftar.'],
            'BFS'        => ['time' => 'O(V + E)', 'space' => 'O(V)', 'note' => 'Memakai Queue; mengunjungi per tingkat.'],
            'DFS'        => ['time' => 'O(V + E)', 'space' => 'O(V)', 'note' => 'Memakai Stack; menyelam sedalam mungkin dahulu.'],
            'Dijkstra'   => ['time' => 'O(V²)', 'space' => 'O(V)', 'note' => 'Implementasi array (tanpa heap); dengan min-heap menjadi O((V+E) log V).'],
            'Struktur'   => ['time' => '-', 'space' => 'O(V + E)', 'note' => 'Daftar ketetanggaan hemat untuk graf renggang.'],
        ];
    }

    public function addVertex(string $id, string $label = '', ?float $lat = null, ?float $lng = null): array
    {
        $id = trim($id);
        return self::track('GRAPH', 'ADD VERTEX', "vertex $id", function () use ($id, $label, $lat, $lng) {
            if ($id === '') {
                throw new StructureException('ID vertex tidak boleh kosong');
            }
            if (isset($this->vertices[$id])) {
                throw new StructureException("Vertex $id sudah ada");
            }
            $this->vertices[$id] = ['id' => $id, 'label' => $label !== '' ? $label : $id, 'lat' => $lat, 'lng' => $lng];
            $this->adj[$id] = [];
            return $this->vertices[$id];
        }, null, fn(array $v) => "Vertex {$v['id']} ({$v['label']}) ditambahkan, total = " . count($this->vertices));
    }

    public function addEdge(string $from, string $to, float $weight = 1.0): array
    {
        $from = trim($from);
        $to = trim($to);
        return self::track('GRAPH', 'ADD EDGE', "$from — $to (bobot $weight)", function () use ($from, $to, $weight) {
            $this->mustHave($from);
            $this->mustHave($to);
            if ($from === $to) {
                throw new StructureException('Edge ke diri sendiri tidak diizinkan');
            }
            if ($weight <= 0) {
                throw new StructureException('Bobot edge harus lebih dari 0');
            }
            $this->adj[$from][$to] = $weight;
            if (!$this->directed) {
                $this->adj[$to][$from] = $weight;
            }
            return ['from' => $from, 'to' => $to, 'weight' => $weight];
        }, null, fn(array $e) => "Edge {$e['from']} — {$e['to']} bobot {$e['weight']}, total edge = " . $this->edgeCount());
    }

    /** Breadth-First Search memakai struktur Queue. */
    public function bfs(string $start): array
    {
        return self::track('GRAPH', 'BFS', "mulai dari $start", function () use ($start) {
            $this->mustHave($start);
            $order = [];
            $levels = [$start => 0];
            LogService::silently(function () use ($start, &$order, &$levels) {
                $queue = new Queue('vertex');
                $queue->enqueue(['id' => $start]);
                $seen = [$start => true];
                while (!$queue->isEmpty()) {
                    $u = (string) $queue->dequeue()['id'];
                    $order[] = $u;
                    foreach (array_keys($this->adj[$u]) as $v) {
                        $v = (string) $v;
                        if (!isset($seen[$v])) {
                            $seen[$v] = true;
                            $levels[$v] = $levels[$u] + 1;
                            $queue->enqueue(['id' => $v]);
                        }
                    }
                }
            });
            return ['order' => $order, 'levels' => $levels];
        }, null, fn(array $r) => 'BFS completed: ' . count($r['order']) . ' vertex dikunjungi');
    }

    /** Depth-First Search memakai struktur Stack (iteratif). */
    public function dfs(string $start): array
    {
        return self::track('GRAPH', 'DFS', "mulai dari $start", function () use ($start) {
            $this->mustHave($start);
            $order = [];
            LogService::silently(function () use ($start, &$order) {
                $stack = new Stack('vertex');
                $stack->push(['id' => $start]);
                $seen = [];
                while (!$stack->isEmpty()) {
                    $u = (string) $stack->pop()['id'];
                    if (isset($seen[$u])) {
                        continue;
                    }
                    $seen[$u] = true;
                    $order[] = $u;
                    $neighbors = array_keys($this->adj[$u]);
                    for ($i = count($neighbors) - 1; $i >= 0; $i--) { // dibalik agar tetangga pertama diproses dahulu
                        $v = (string) $neighbors[$i];
                        if (!isset($seen[$v])) {
                            $stack->push(['id' => $v]);
                        }
                    }
                }
            });
            return ['order' => $order];
        }, null, fn(array $r) => 'DFS completed: ' . count($r['order']) . ' vertex dikunjungi');
    }

    /**
     * Dijkstra: jarak terpendek dari $start ke semua vertex (atau berhenti saat $end tercapai).
     * @return array{start:string,end:?string,distances:array,previous:array,path:?array,distance:?float,order:array,steps:array}
     */
    public function dijkstra(string $start, ?string $end = null): array
    {
        $input = $end === null ? "dari $start" : "$start → $end";
        return self::track('GRAPH', 'DIJKSTRA', $input, function () use ($start, $end) {
            $this->mustHave($start);
            if ($end !== null) {
                $this->mustHave($end);
            }
            $dist = [];
            $prev = [];
            foreach (array_keys($this->vertices) as $id) {
                $dist[(string) $id] = INF;
                $prev[(string) $id] = null;
            }
            $dist[$start] = 0.0;
            $visited = [];
            $order = [];
            $steps = [];

            while (true) {
                // pilih vertex belum dikunjungi dengan jarak terkecil
                $u = null;
                $best = INF;
                foreach ($dist as $id => $d) {
                    $id = (string) $id;
                    if (!isset($visited[$id]) && $d < $best) {
                        $best = $d;
                        $u = $id;
                    }
                }
                if ($u === null) {
                    break; // sisa vertex tidak terjangkau
                }
                $visited[$u] = true;
                $order[] = $u;
                $relaxed = [];
                foreach ($this->adj[$u] as $v => $w) {
                    $v = (string) $v;
                    if (isset($visited[$v])) {
                        continue;
                    }
                    if ($dist[$u] + $w < $dist[$v]) {
                        $dist[$v] = $dist[$u] + $w;
                        $prev[$v] = $u;
                        $relaxed[] = ['to' => $v, 'dist' => round($dist[$v], 2)];
                    }
                }
                $steps[] = ['vertex' => $u, 'dist' => round($dist[$u], 2), 'relaxed' => $relaxed];
                if ($end !== null && $u === $end) {
                    break;
                }
            }

            $path = null;
            $distance = null;
            if ($end !== null && is_finite($dist[$end])) {
                $path = [];
                for ($at = $end; $at !== null; $at = $prev[$at]) {
                    array_unshift($path, $at);
                }
                $distance = round($dist[$end], 2);
            }
            $distances = [];
            foreach ($dist as $id => $d) {
                $distances[(string) $id] = is_finite($d) ? round($d, 2) : null; // null = tidak terjangkau
            }
            return [
                'start' => $start, 'end' => $end, 'distances' => $distances, 'previous' => $prev,
                'path' => $path, 'distance' => $distance, 'order' => $order, 'steps' => $steps,
            ];
        }, null, function (array $r) {
            if ($r['end'] === null) {
                return 'DIJKSTRA completed: ' . count($r['order']) . ' vertex diproses';
            }
            return $r['path'] === null
                ? "DIJKSTRA completed: tidak ada jalur ke {$r['end']}"
                : "DIJKSTRA completed: jarak {$r['distance']} via " . implode(' → ', $r['path']);
        });
    }

    /** Komponen terhubung (dipakai memastikan graf lokasi tidak terpecah). @return array<int,string[]> */
    public function components(): array
    {
        $seen = [];
        $components = [];
        foreach (array_keys($this->vertices) as $id) {
            $id = (string) $id;
            if (isset($seen[$id])) {
                continue;
            }
            $order = LogService::silently(fn() => $this->bfs($id)['order']);
            foreach ($order as $v) {
                $seen[$v] = true;
            }
            $components[] = $order;
        }
        return $components;
    }

    /* ----------------------------------------------------- pembacaan (tanpa log) */

    public function hasVertex(string $id): bool
    {
        return isset($this->vertices[$id]);
    }

    /** @return array<int,array{id:string,label:string,lat:?float,lng:?float}> */
    public function vertices(): array
    {
        return array_values($this->vertices);
    }

    public function vertex(string $id): ?array
    {
        return $this->vertices[$id] ?? null;
    }

    /** Daftar edge unik: [from, to, weight]. */
    public function edges(): array
    {
        $out = [];
        $seen = [];
        foreach ($this->adj as $u => $neighbors) {
            foreach ($neighbors as $v => $w) {
                $u = (string) $u;
                $v = (string) $v;
                $key = $this->directed ? "$u>$v" : (strcmp($u, $v) < 0 ? "$u|$v" : "$v|$u");
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $out[] = ['from' => $u, 'to' => $v, 'weight' => $w];
                }
            }
        }
        return $out;
    }

    /** Daftar ketetanggaan untuk ditampilkan: id => [[to, weight], ...]. */
    public function adjacency(): array
    {
        $out = [];
        foreach ($this->adj as $u => $neighbors) {
            $out[(string) $u] = [];
            foreach ($neighbors as $v => $w) {
                $out[(string) $u][] = ['to' => (string) $v, 'weight' => $w];
            }
        }
        return $out;
    }

    public function weight(string $from, string $to): ?float
    {
        return $this->adj[$from][$to] ?? null;
    }

    public function vertexCount(): int
    {
        return count($this->vertices);
    }

    public function edgeCount(): int
    {
        return count($this->edges());
    }

    public function isDirected(): bool
    {
        return $this->directed;
    }

    private function mustHave(string $id): void
    {
        if (!isset($this->vertices[$id])) {
            throw new StructureException("Vertex $id tidak ditemukan");
        }
    }
}
