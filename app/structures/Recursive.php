<?php
declare(strict_types=1);

/**
 * REKURSIF — penelusuran kategori dan subkategori makanan.
 *
 * Fungsi menelusuri baris data "flat" (id, parent_id, name) dengan memanggil dirinya sendiri
 * untuk setiap anak. Setiap pemanggilan dicatat dalam jejak (trace) supaya alur rekursi
 * (call -> return) dapat divisualisasikan di Data Structure Lab.
 */
final class Recursive
{
    use Loggable;

    private const TRACE_LIMIT = 400;

    public static function complexity(): array
    {
        return [
            'Traversal kategori' => ['time' => 'O(n)', 'space' => 'O(h)', 'note' => 'n = jumlah kategori, h = kedalaman hierarki (tumpukan pemanggilan).'],
            'Faktorial'          => ['time' => 'O(n)', 'space' => 'O(n)', 'note' => 'n pemanggilan bertingkat pada call stack.'],
            'Fibonacci (naif)'   => ['time' => 'O(2^n)', 'space' => 'O(n)', 'note' => 'Sub-masalah dihitung ulang; contoh rekursi yang boros.'],
        ];
    }

    /**
     * Menelusuri kategori beserta seluruh subkategorinya (pre-order).
     *
     * @param array<int,array> $rows   baris kategori: id, parent_id, name, icon
     * @param int|null         $rootId null = seluruh kategori, selain itu mulai dari kategori tersebut
     * @return array{nodes:array,trace:array,calls:int,max_depth:int,count:int}
     */
    public static function traverse(array $rows, ?int $rootId = null): array
    {
        $input = $rootId === null ? 'seluruh kategori' : "kategori ID $rootId";
        return self::track('RECURSIVE', 'TRAVERSAL', $input, function () use ($rows, $rootId) {
            $byParent = [];
            $byId = [];
            foreach ($rows as $r) {
                $byParent[(int) ($r['parent_id'] ?? 0)][] = $r;
                $byId[(int) $r['id']] = $r;
            }
            if ($rootId !== null && !isset($byId[$rootId])) {
                throw new StructureException("Kategori ID $rootId tidak ditemukan");
            }

            $nodes = [];
            $trace = [];
            $calls = 0;
            $maxDepth = 0;

            // Fungsi rekursif: menelusuri anak-anak dari $parentId.
            $walk = function (int $parentId, int $depth, string $path) use (&$walk, $byParent, &$nodes, &$trace, &$calls, &$maxDepth): void {
                $calls++;
                $maxDepth = max($maxDepth, $depth);
                if (count($trace) < self::TRACE_LIMIT) {
                    $trace[] = ['depth' => $depth, 'type' => 'call', 'text' => "telusuri(parent = $parentId)"];
                }
                foreach ($byParent[$parentId] ?? [] as $child) {
                    $childPath = $path === '' ? $child['name'] : $path . ' › ' . $child['name'];
                    $nodes[] = [
                        'id'        => (int) $child['id'],
                        'parent_id' => $child['parent_id'] === null ? null : (int) $child['parent_id'],
                        'name'      => $child['name'],
                        'icon'      => $child['icon'] ?? null,
                        'depth'     => $depth,
                        'path'      => $childPath,
                    ];
                    $walk((int) $child['id'], $depth + 1, $childPath); // pemanggilan rekursif
                }
                if (count($trace) < self::TRACE_LIMIT) {
                    $trace[] = ['depth' => $depth, 'type' => 'return', 'text' => "selesai(parent = $parentId)"];
                }
            };

            if ($rootId === null) {
                $walk(0, 0, '');
            } else {
                $root = $byId[$rootId];
                $nodes[] = [
                    'id' => $rootId, 'parent_id' => $root['parent_id'] === null ? null : (int) $root['parent_id'],
                    'name' => $root['name'], 'icon' => $root['icon'] ?? null, 'depth' => 0, 'path' => $root['name'],
                ];
                $walk($rootId, 1, $root['name']);
            }

            return ['nodes' => $nodes, 'trace' => $trace, 'calls' => $calls, 'max_depth' => $maxDepth, 'count' => count($nodes)];
        }, null, fn(array $r) => "Traversal completed: {$r['count']} node, {$r['calls']} pemanggilan, kedalaman maks {$r['max_depth']}");
    }

    /**
     * ID kategori + seluruh keturunannya (dipakai filter Explore: memilih "Roti & Kue"
     * otomatis mencakup Roti, Pastry, Roti Tawar, dst).
     * @return int[]
     */
    public static function descendantIds(array $rows, int $rootId): array
    {
        $result = self::traverse($rows, $rootId);
        return array_map(static fn(array $n): int => $n['id'], $result['nodes']);
    }

    /** Faktorial rekursif dengan jejak pemanggilan. */
    public static function factorial(int $n): array
    {
        return self::track('RECURSIVE', 'FACTORIAL', "n = $n", function () use ($n) {
            if ($n < 0 || $n > 20) {
                throw new StructureException('Masukkan n antara 0 dan 20');
            }
            $trace = [];
            $calls = 0;
            $fact = function (int $k, int $depth) use (&$fact, &$trace, &$calls): int {
                $calls++;
                $trace[] = ['depth' => $depth, 'type' => 'call', 'text' => "faktorial($k)"];
                $value = $k <= 1 ? 1 : $k * $fact($k - 1, $depth + 1); // kasus dasar: k <= 1
                $trace[] = ['depth' => $depth, 'type' => 'return', 'text' => "faktorial($k) = $value"];
                return $value;
            };
            $value = $fact($n, 0);
            return ['value' => $value, 'trace' => $trace, 'calls' => $calls, 'max_depth' => max(0, $n - 1)];
        }, null, fn(array $r) => "Faktorial = {$r['value']} ({$r['calls']} pemanggilan)");
    }

    /** Fibonacci rekursif naif: menunjukkan ledakan jumlah pemanggilan. */
    public static function fibonacci(int $n): array
    {
        return self::track('RECURSIVE', 'FIBONACCI', "n = $n", function () use ($n) {
            if ($n < 0 || $n > 15) {
                throw new StructureException('Masukkan n antara 0 dan 15');
            }
            $trace = [];
            $calls = 0;
            $maxDepth = 0;
            $fib = function (int $k, int $depth) use (&$fib, &$trace, &$calls, &$maxDepth): int {
                $calls++;
                $maxDepth = max($maxDepth, $depth);
                if (count($trace) < self::TRACE_LIMIT) {
                    $trace[] = ['depth' => $depth, 'type' => 'call', 'text' => "fib($k)"];
                }
                if ($k < 2) {
                    return $k;
                }
                return $fib($k - 1, $depth + 1) + $fib($k - 2, $depth + 1);
            };
            $value = $fib($n, 0);
            return ['value' => $value, 'trace' => $trace, 'calls' => $calls, 'max_depth' => $maxDepth];
        }, null, fn(array $r) => "Fibonacci = {$r['value']} ({$r['calls']} pemanggilan)");
    }
}
