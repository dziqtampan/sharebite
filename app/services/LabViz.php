<?php
declare(strict_types=1);

/**
 * LabViz — visualisasi HTML/SVG keenam struktur data untuk Data Structure Lab.
 *
 * Elemen yang menyorot langkah algoritma diberi atribut data-step; app.js menyalakannya satu
 * per satu (dilewati bila pengguna memilih "kurangi gerakan"), jadi tampilan tetap benar tanpa JS.
 */
final class LabViz
{
    /** Stack vertikal, TOP di atas. @param array[] $items hasil Stack::toArray() (puncak → dasar) */
    public static function stack(array $items, array $viz = []): string
    {
        $n = count($items);
        $html = '<div class="viz-meta"><span>Ukuran: <b>' . $n . '</b></span><span>TOP: <b>' . ($n ? e(LabKit::label($items[0])) : '—') . '</b></span></div>';
        $html .= '<div class="viz"><div class="stack-viz">';
        if (!empty($viz['ghost'])) {
            $html .= '<div class="s-item is-ghost">' . e($viz['ghost']) . ' <b>keluar (pop)</b></div>';
        }
        foreach ($items as $i => $it) {
            $cls = 's-item' . ($i === 0 ? ' is-top' : '') . ($i === 0 && !empty($viz['flash']) ? ' is-flash' : '') . ($i === 0 && !empty($viz['peek']) ? ' is-peek' : '');
            $html .= '<div class="' . $cls . '">' . ($i === 0 ? '<span class="tag">TOP ▶</span>' : '') . e(LabKit::label($it)) . '</div>';
        }
        if ($n === 0) {
            $html .= '<div class="viz-empty">Stack kosong</div>';
        }
        return $html . '<div class="s-base" aria-hidden="true"></div></div></div>';
    }

    /** Queue horizontal, FRONT di kiri dan REAR di kanan. @param array[] $items hasil Queue::toArray() */
    public static function queue(array $items, array $viz = []): string
    {
        $n = count($items);
        $html = '<div class="viz-meta"><span>Ukuran: <b>' . $n . '</b></span><span>FRONT: <b>' . ($n ? e(LabKit::label($items[0])) : '—') . '</b></span>'
            . '<span>REAR: <b>' . ($n ? e(LabKit::label($items[$n - 1])) : '—') . '</b></span></div><div class="viz"><div class="flow">';
        if (!empty($viz['ghost'])) {
            $html .= '<div class="n-box is-ghost">' . e($viz['ghost']) . '<b>keluar (dequeue)</b></div><span class="arrow" aria-hidden="true">←</span>';
        }
        if ($n === 0) {
            return $html . '<div class="viz-empty">Queue kosong</div></div></div>';
        }
        $html .= '<span class="ptr">FRONT</span>';
        foreach ($items as $i => $it) {
            $cls = 'n-box' . ($i === 0 ? ' is-front' : '') . ($i === $n - 1 && !empty($viz['flash']) ? ' is-flash' : '') . ($i === 0 && !empty($viz['peek']) ? ' is-peek' : '');
            $html .= '<div class="' . $cls . '"><b>#' . ($i + 1) . '</b>' . e(LabKit::label($it)) . '</div>' . ($i < $n - 1 ? '<span class="arrow" aria-hidden="true">→</span>' : '');
        }
        return $html . '<span class="ptr">REAR</span></div></div>';
    }

    /**
     * Single linked list. $viz: flash (id baru), hit (id hasil pencarian), hl (urutan id traversal), ghost (label dihapus)
     * @param array[] $items hasil LinkedList::toArray()
     */
    public static function linkedList(array $items, array $viz = []): string
    {
        $hl = array_flip(array_map('strval', $viz['hl'] ?? []));
        $hit = array_flip(array_map('strval', $viz['hit'] ?? []));
        $html = '<div class="viz-meta"><span>Jumlah node: <b>' . count($items) . '</b></span></div><div class="viz"><div class="flow">';
        if (!empty($viz['ghost'])) {
            $html .= '<div class="n-box is-ghost">' . e($viz['ghost']) . '<b>dihapus</b></div><span class="arrow" aria-hidden="true">⇢</span>';
        }
        $html .= '<span class="ptr">HEAD</span><span class="arrow" aria-hidden="true">→</span>';
        foreach ($items as $it) {
            $id = (string) ($it['id'] ?? '');
            $cls = 'n-box is-node' . (isset($hl[$id]) ? ' hl' : '') . (isset($hit[$id]) ? ' hit' : '') . ((string) ($viz['flash'] ?? '') === $id && $id !== '' ? ' is-flash' : '');
            $step = isset($hl[$id]) ? ' data-step="' . ($hl[$id] + 1) . '"' : (isset($hit[$id]) ? ' data-step="1"' : '');
            $sub = isset($it['portions']) ? '<span class="muted small">' . (int) $it['portions'] . ' porsi</span>' : '';
            $html .= '<div class="' . $cls . '"' . $step . '><b>' . e((string) ($it['code'] ?? $id)) . '</b>' . e((string) ($it['title'] ?? $it['name'] ?? '')) . $sub
                . '<span class="next" aria-hidden="true">next ●</span></div><span class="arrow" aria-hidden="true">→</span>';
        }
        return $html . '<span class="end">NULL</span></div></div>';
    }

    /** Urutan kunjungan: A → B → C */
    public static function orderList(array $labels, string $title = 'Urutan kunjungan'): string
    {
        if (!$labels) {
            return '';
        }
        $parts = array_map(static fn($l): string => '<span class="o">' . e((string) $l) . '</span>', array_values($labels));
        return '<p class="lbl">' . e($title) . '</p><div class="order-list">' . implode('<span class="a" aria-hidden="true">→</span>', $parts) . '</div>';
    }

    /** Jejak pemanggilan rekursi (call / return) dengan indentasi sesuai kedalaman. */
    public static function trace(array $trace, int $limit = 160): string
    {
        if (!$trace) {
            return '';
        }
        $html = '<div class="trace" role="list" aria-label="Jejak pemanggilan rekursi">';
        foreach (array_slice($trace, 0, $limit) as $t) {
            $call = $t['type'] === 'call';
            $html .= '<div class="' . ($call ? 'call' : 'ret') . '" role="listitem" style="--d:' . (int) $t['depth'] . '"><span class="dep">d=' . (int) $t['depth'] . '</span>'
                . '<span>' . ($call ? '↘ panggil ' : '↖ kembali ') . e($t['text']) . '</span></div>';
        }
        if (count($trace) > $limit) {
            $html .= '<div class="ret muted" style="--d:0">… ' . (count($trace) - $limit) . ' baris lagi disembunyikan</div>';
        }
        return $html . '</div>';
    }

    /** Hasil penelusuran kategori: daftar berindentasi dengan jalur lengkap. */
    public static function indented(array $nodes): string
    {
        if (!$nodes) {
            return '<div class="viz"><div class="viz-empty">Tidak ada node</div></div>';
        }
        $html = '<div class="viz indented">';
        foreach ($nodes as $n) {
            $html .= '<div style="--d:' . (int) $n['depth'] . '">' . ($n['depth'] ? '<span aria-hidden="true">└ </span>' : '') . '<span aria-hidden="true">' . e((string) ($n['icon'] ?? '')) . '</span> '
                . '<strong>' . e($n['name']) . '</strong> <span class="muted small">#' . (int) $n['id'] . ' · tingkat ' . (int) $n['depth'] . '</span></div>';
        }
        return $html . '</div>';
    }

    /** Pohon (kiri → kanan) sebagai SVG. @param array|null $root hasil Tree::toArray(). $viz: order (id berurutan), hit (id) */
    public static function treeSvg(?array $root, array $viz = []): string
    {
        if ($root === null) {
            return '<div class="viz"><div class="viz-empty">Pohon kosong</div></div>';
        }
        $orderIdx = array_flip(array_map('strval', $viz['order'] ?? []));
        $hit = array_flip(array_map('strval', $viz['hit'] ?? []));

        $colMax = [];
        $measure = static function (array $n, int $d) use (&$measure, &$colMax): void {
            $colMax[$d] = max($colMax[$d] ?? 0, mb_strlen($n['name']));
            foreach ($n['children'] as $c) {
                $measure($c, $d + 1);
            }
        };
        $measure($root, 0);
        $boxW = static fn(int $d): int => max(76, (int) ($colMax[$d] * 6.9) + 34);
        $colX = [];
        $x = 10;
        foreach ($colMax as $d => $_) {
            $colX[$d] = $x;
            $x += $boxW($d) + 46;
        }

        $leaf = 0;
        $pos = [];
        $layout = static function (array $n, int $d) use (&$layout, &$leaf, &$pos): float {
            $ys = [];
            foreach ($n['children'] as $c) {
                $ys[] = $layout($c, $d + 1);
            }
            $y = $ys ? (min($ys) + max($ys)) / 2 : $leaf++ * 36 + 24;
            $pos[(string) $n['id']] = [$d, $y];
            return $y;
        };
        $layout($root, 0);

        $edges = '';
        $nodes = '';
        $emit = static function (array $n) use (&$emit, &$edges, &$nodes, $pos, $colX, $boxW, $orderIdx, $hit): void {
            [$d, $y] = $pos[(string) $n['id']];
            foreach ($n['children'] as $c) {
                [$cd, $cy] = $pos[(string) $c['id']];
                $x1 = $colX[$d] + $boxW($d);
                $x2 = $colX[$cd];
                $mx = ($x1 + $x2) / 2;
                $edges .= '<path class="te" d="M' . $x1 . ',' . $y . ' C' . $mx . ',' . $y . ' ' . $mx . ',' . $cy . ' ' . $x2 . ',' . $cy . '"/>';
                $emit($c);
            }
            $id = (string) $n['id'];
            $isOrder = isset($orderIdx[$id]);
            $isHit = isset($hit[$id]);
            $cls = 'tn' . ($isOrder ? ' hl' : '') . ($isHit ? ' hit' : '');
            $step = $isOrder ? ' data-step="' . ($orderIdx[$id] + 1) . '"' : ($isHit ? ' data-step="1"' : '');
            $w = $boxW($d);
            $bx = $colX[$d];
            $nodes .= '<g class="' . $cls . '"' . $step . '><title>' . e($n['name']) . ' (ID ' . e($id) . ')</title><rect x="' . $bx . '" y="' . ($y - 15) . '" width="' . $w . '" height="30" rx="8"/>'
                . '<text x="' . ($bx + 10) . '" y="' . ($y + 4.5) . '">' . e($n['name']) . '</text>'
                . ($isOrder ? '<text class="order" x="' . ($bx + $w - 4) . '" y="' . ($y - 18) . '" text-anchor="end">' . ($orderIdx[$id] + 1) . '</text>' : '') . '</g>';
        };
        $emit($root);

        $w = $x;
        $h = max(70, $leaf * 36 + 26);
        return '<div class="viz svg-wrap"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w . '" height="' . $h . '" role="img" aria-label="Visualisasi pohon">'
            . $edges . $nodes . '</svg></div>';
    }

    /**
     * Graph berbobot sebagai SVG. Memakai koordinat bila semua vertex punya lat/lng (peta), selain itu tata letak melingkar.
     * $viz: order (urutan kunjungan BFS/DFS), path (jalur Dijkstra), src (vertex awal)
     */
    public static function graphSvg(Graph $g, array $viz = []): string
    {
        $vs = $g->vertices();
        $n = count($vs);
        if ($n === 0) {
            return '<div class="viz"><div class="viz-empty">Graph kosong</div></div>';
        }
        $W = 900;
        $H = 520;
        $pad = 64;
        $geo = true;
        foreach ($vs as $v) {
            $geo = $geo && $v['lat'] !== null && $v['lng'] !== null;
        }
        $pos = [];
        if ($geo && $n > 1) {
            $lats = array_column($vs, 'lat');
            $lngs = array_column($vs, 'lng');
            $minLat = min($lats);
            $maxLat = max($lats);
            $minLng = min($lngs);
            $maxLng = max($lngs);
            foreach ($vs as $v) {
                $pos[$v['id']] = [
                    $pad + (($v['lng'] - $minLng) / max($maxLng - $minLng, 1e-6)) * ($W - 2 * $pad),
                    $pad + (($maxLat - $v['lat']) / max($maxLat - $minLat, 1e-6)) * ($H - 2 * $pad),
                ];
            }
        } else {
            $r = min($W, $H) / 2 - $pad;
            foreach (array_values($vs) as $i => $v) {
                $a = 2 * M_PI * $i / max(1, $n) - M_PI / 2;
                $pos[$v['id']] = [$W / 2 + $r * 1.35 * cos($a), $H / 2 + $r * sin($a)];
            }
        }

        $order = array_map('strval', $viz['order'] ?? []);
        $path = array_map('strval', $viz['path'] ?? []);
        $seq = $path ?: $order;
        $seqIdx = array_flip($seq);
        $pathEdges = [];
        for ($i = 0; $i + 1 < count($path); $i++) {
            $pathEdges[$path[$i] . '|' . $path[$i + 1]] = $pathEdges[$path[$i + 1] . '|' . $path[$i]] = true;
        }
        $src = isset($viz['src']) ? (string) $viz['src'] : null;
        $showAllWeights = $n <= 12;

        $svg = '';
        foreach ($g->edges() as $e) {
            [$x1, $y1] = $pos[(string) $e['from']] ?? [0, 0];
            [$x2, $y2] = $pos[(string) $e['to']] ?? [0, 0];
            $on = isset($pathEdges[$e['from'] . '|' . $e['to']]);
            $svg .= '<g><line class="ge' . ($on ? ' hl' : '') . '" x1="' . round($x1, 1) . '" y1="' . round($y1, 1) . '" x2="' . round($x2, 1) . '" y2="' . round($y2, 1) . '"/>'
                . '<title>' . e($e['from'] . ' — ' . $e['to'] . ': ' . $e['weight']) . '</title></g>';
            if ($on || $showAllWeights) {
                $svg .= '<text class="gw' . ($on ? ' on' : '') . '" x="' . round(($x1 + $x2) / 2, 1) . '" y="' . round(($y1 + $y2) / 2 - 4, 1) . '" text-anchor="middle">' . e((string) round((float) $e['weight'], 2)) . '</text>';
            }
        }
        foreach ($vs as $v) {
            $id = (string) $v['id'];
            [$x, $y] = $pos[$id];
            $in = isset($seqIdx[$id]);
            $cls = 'gn' . ($in ? ' hl' : '') . ($src === $id ? ' src' : '');
            $step = $in ? ' data-step="' . ($seqIdx[$id] + 1) . '"' : '';
            $label = mb_strlen($v['label']) > 16 ? mb_substr($v['label'], 0, 15) . '…' : $v['label'];
            $svg .= '<g class="' . $cls . '"' . $step . '><title>' . e($v['label'] . ' (vertex ' . $id . ')') . '</title><circle cx="' . round($x, 1) . '" cy="' . round($y, 1) . '" r="' . ($in ? 10 : 7) . '"/>'
                . '<text class="gl" x="' . round($x, 1) . '" y="' . round($y + 22, 1) . '" text-anchor="middle">' . e($label) . '</text>'
                . ($in ? '<text class="ord" x="' . round($x, 1) . '" y="' . round($y + 3.5, 1) . '" text-anchor="middle">' . ($seqIdx[$id] + 1) . '</text>' : '') . '</g>';
        }
        return '<div class="viz svg-wrap"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Visualisasi graph dengan ' . $n . ' vertex">' . $svg . '</svg></div>';
    }

    /** Daftar ketetanggaan sebagai tabel. */
    public static function adjacencyTable(Graph $g): string
    {
        $labels = [];
        foreach ($g->vertices() as $v) {
            $labels[$v['id']] = $v['label'];
        }
        $rows = [];
        foreach ($g->adjacency() as $id => $nbrs) {
            $rows[] = ['id' => (string) $id, 'label' => $labels[(string) $id] ?? (string) $id, 'nbrs' => $nbrs];
        }
        return simple_table($rows, [
            'Vertex' => static fn(array $r): string => '<strong>' . e($r['id']) . '</strong> <span class="muted small">' . e($r['label']) . '</span>',
            'Tetangga (bobot)' => static function (array $r): string {
                return $r['nbrs'] ? implode(', ', array_map(static fn(array $n): string => e($n['to']) . ' <span class="muted">(' . e((string) round((float) $n['weight'], 2)) . ')</span>', $r['nbrs'])) : '<span class="muted">—</span>';
            },
        ], 'Belum ada vertex.', 'Daftar ketetanggaan graph');
    }
}
