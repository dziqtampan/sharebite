<?php
declare(strict_types=1);

/**
 * RouteService — memodelkan Surabaya sebagai GRAPH berbobot.
 *   - Vertex : tiap kecamatan (lokasi donatur / penerima / relawan)
 *   - Edge   : tiga kecamatan terdekat (k-nearest), bobot = jarak Haversine x faktor jalan
 *   - Rute   : algoritma Dijkstra pada struktur Graph
 *
 * Graph dibangun dari tabel `locations` (koordinat perkiraan) tanpa mencatat log,
 * sedangkan pencarian rute (Dijkstra) dicatat seperti operasi struktur data lainnya.
 */
final class RouteService
{
    private const K_NEAREST = 3;
    private const ROAD_FACTOR = 1.3;   // estimasi jarak jalan dibanding garis lurus
    private const AVG_SPEED_KMH = 25;  // kecepatan rata-rata dalam kota (untuk estimasi waktu)

    private static ?Graph $graph = null;

    public static function graph(): Graph
    {
        if (self::$graph !== null) {
            return self::$graph;
        }
        $g = new Graph();
        $districts = array_values(array_filter(
            Location::kecamatan(),
            static fn(array $d): bool => $d['latitude'] !== null && $d['longitude'] !== null
        ));
        LogService::silently(static function () use ($g, $districts): void {
            $byId = [];
            foreach ($districts as $d) {
                $byId[(string) $d['id']] = $d;
                $g->addVertex((string) $d['id'], $d['name'], (float) $d['latitude'], (float) $d['longitude']);
            }
            foreach ($districts as $a) {
                $near = [];
                foreach ($districts as $b) {
                    if ($a['id'] !== $b['id']) {
                        $near[(string) $b['id']] = self::km($a, $b);
                    }
                }
                asort($near);
                foreach (array_slice($near, 0, self::K_NEAREST, true) as $bid => $km) {
                    if ($g->weight((string) $a['id'], (string) $bid) === null) {
                        $g->addEdge((string) $a['id'], (string) $bid, $km);
                    }
                }
            }
            // Pastikan graf terhubung: sambungkan komponen terpisah lewat pasangan vertex terdekat.
            while (count($components = $g->components()) > 1) {
                $inFirst = array_flip($components[0]);
                $best = null;
                foreach ($components[0] as $aId) {
                    foreach ($byId as $bId => $b) {
                        if (!isset($inFirst[$aId])) {
                            continue;
                        }
                        if (!isset($inFirst[(string) $bId])) {
                            $km = self::km($byId[$aId], $b);
                            if ($best === null || $km < $best[2]) {
                                $best = [$aId, (string) $bId, $km];
                            }
                        }
                    }
                }
                if ($best === null) {
                    break;
                }
                $g->addEdge($best[0], $best[1], $best[2]);
            }
        });
        return self::$graph = $g;
    }

    private static function km(array $a, array $b): float
    {
        $km = haversine_km((float) $a['latitude'], (float) $a['longitude'], (float) $b['latitude'], (float) $b['longitude']) * self::ROAD_FACTOR;
        return max(0.1, round($km, 2));
    }

    /**
     * Rute terpendek antar dua kecamatan.
     * @return array{path:int[],names:string[],distance:?float,minutes:?int}
     */
    public static function route(int $fromLocationId, int $toLocationId): array
    {
        $g = self::graph();
        $none = ['path' => [], 'names' => [], 'distance' => null, 'minutes' => null];
        if (!$g->hasVertex((string) $fromLocationId) || !$g->hasVertex((string) $toLocationId)) {
            return $none;
        }
        $r = $g->dijkstra((string) $fromLocationId, (string) $toLocationId);
        if ($r['path'] === null) {
            return $none;
        }
        return [
            'path'     => array_map('intval', $r['path']),
            'names'    => array_map(static fn(string $id): string => (string) $g->vertex($id)['label'], $r['path']),
            'distance' => $r['distance'],
            'minutes'  => (int) ceil((float) $r['distance'] / self::AVG_SPEED_KMH * 60),
        ];
    }

    /**
     * Rute relawan: posisi relawan -> lokasi donatur (jemput) -> lokasi penerima (antar).
     * @return array{legs:array,total:float,minutes:int}
     */
    public static function fullRoute(?int $volunteerLocationId, int $pickupLocationId, int $dropoffLocationId): array
    {
        $legs = [];
        if ($volunteerLocationId !== null) {
            $legs[] = ['label' => 'Menuju donatur (jemput)'] + self::route($volunteerLocationId, $pickupLocationId);
        }
        $legs[] = ['label' => 'Donatur → penerima (antar)'] + self::route($pickupLocationId, $dropoffLocationId);
        $total = array_sum(array_map(static fn(array $l): float => (float) ($l['distance'] ?? 0), $legs));
        return ['legs' => $legs, 'total' => round($total, 2), 'minutes' => (int) ceil($total / self::AVG_SPEED_KMH * 60)];
    }

    /** Jarak terpendek (km) dari satu kecamatan ke semua kecamatan lain. @return array<int,float> */
    public static function distancesFrom(int $locationId): array
    {
        $g = self::graph();
        if (!$g->hasVertex((string) $locationId)) {
            return [];
        }
        $out = [];
        foreach ($g->dijkstra((string) $locationId)['distances'] as $id => $km) {
            if ($km !== null) {
                $out[(int) $id] = (float) $km;
            }
        }
        return $out;
    }
}
