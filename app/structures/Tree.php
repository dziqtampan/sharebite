<?php
declare(strict_types=1);

/** Simpul pohon n-ary: id, nama, daftar anak. */
final class TreeNode
{
    /** @var TreeNode[] */
    public array $children = [];

    public function __construct(public int $id, public string $name, public array $meta = [])
    {
    }
}

/**
 * TREE (pohon n-ary) — hierarki kategori makanan dan wilayah Surabaya.
 *
 * Contoh hierarki wilayah: Kota Surabaya -> Surabaya Timur -> Rungkut.
 * Operasi: Insert, Delete (beserta seluruh subpohonnya), Search, dan Traversal
 * (preorder, postorder, levelorder).
 */
final class Tree
{
    use Loggable;

    private ?TreeNode $root = null;
    private int $count = 0;

    public function __construct(private string $entity = 'node')
    {
    }

    public static function complexity(): array
    {
        return [
            'Insert'     => ['time' => 'O(n)', 'space' => 'O(1)', 'note' => 'Mencari induk dengan penelusuran, lalu menambah anak.'],
            'Delete'     => ['time' => 'O(n)', 'space' => 'O(h)', 'note' => 'Mencari simpul + menghitung subpohon yang dibuang.'],
            'Search'     => ['time' => 'O(n)', 'space' => 'O(h)', 'note' => 'Penelusuran DFS ke seluruh simpul.'],
            'Preorder'   => ['time' => 'O(n)', 'space' => 'O(h)', 'note' => 'Akar -> anak-anak (rekursif).'],
            'Postorder'  => ['time' => 'O(n)', 'space' => 'O(h)', 'note' => 'Anak-anak -> akar (rekursif).'],
            'Levelorder' => ['time' => 'O(n)', 'space' => 'O(w)', 'note' => 'BFS per tingkat; w = lebar pohon maksimum.'],
            'Struktur'   => ['time' => '-', 'space' => 'O(n)', 'note' => 'Satu simpul per elemen.'],
        ];
    }

    /**
     * Membangun pohon dari baris flat (id, parent_id, name).
     * Jika terdapat lebih dari satu akar, dibuat akar virtual (id 0) bernama $virtualRootName.
     */
    public static function fromRows(array $rows, string $virtualRootName = 'Semua', string $entity = 'node'): self
    {
        $tree = new self($entity);
        $byParent = [];
        foreach ($rows as $r) {
            $byParent[(int) ($r['parent_id'] ?? 0)][] = $r;
        }
        $make = static fn(array $r): TreeNode => new TreeNode((int) $r['id'], (string) $r['name'], [
            'icon' => $r['icon'] ?? null, 'level' => $r['level'] ?? null,
        ]);
        $attach = function (TreeNode $node) use (&$attach, $byParent, $make, $tree): void {
            $tree->count++;
            foreach ($byParent[$node->id] ?? [] as $row) {
                $child = $make($row);
                $node->children[] = $child;
                $attach($child);
            }
        };

        $roots = $byParent[0] ?? [];
        if (count($roots) === 1) {
            $tree->root = $make($roots[0]);
            $attach($tree->root);
        } elseif (count($roots) > 1) {
            $tree->root = new TreeNode(0, $virtualRootName);
            $tree->root->children = [];
            $tree->count++;
            foreach ($roots as $row) {
                $child = $make($row);
                $tree->root->children[] = $child;
                $attach($child);
            }
        }
        return $tree;
    }

    public function insert(?int $parentId, int $id, string $name, array $meta = []): array
    {
        return self::track('TREE', 'INSERT', "{$this->entity}: $name", function () use ($parentId, $id, $name, $meta) {
            $name = trim($name);
            if ($name === '') {
                throw new StructureException('Nama node tidak boleh kosong');
            }
            if ($this->findNode($id) !== null) {
                throw new StructureException("ID $id sudah dipakai node lain");
            }
            $node = new TreeNode($id, $name, $meta);
            if ($this->root === null) {
                $this->root = $node;
            } else {
                if ($parentId === null) {
                    throw new StructureException('Tentukan induk (parent) untuk node baru');
                }
                $parent = $this->findNode($parentId);
                if ($parent === null) {
                    throw new StructureException("Induk dengan ID $parentId tidak ditemukan");
                }
                $parent->children[] = $node;
            }
            $this->count++;
            return ['id' => $id, 'name' => $name, 'parent_id' => $parentId];
        }, null, fn(array $r) => "Node '{$r['name']}' ditambahkan, total node = {$this->count}");
    }

    /** Menghapus node beserta seluruh subpohonnya. */
    public function delete(int $id): array
    {
        return self::track('TREE', 'DELETE', "{$this->entity} ID $id", function () use ($id) {
            if ($this->root === null) {
                throw new StructureException('Pohon kosong');
            }
            if ($this->root->id === $id) {
                $removed = $this->countSubtree($this->root);
                $name = $this->root->name;
                $this->root = null;
                $this->count = 0;
                return ['id' => $id, 'name' => $name, 'removed' => $removed];
            }
            $stack = [$this->root];
            while ($stack) {
                $node = array_pop($stack);
                foreach ($node->children as $i => $child) {
                    if ($child->id === $id) {
                        $removed = $this->countSubtree($child);
                        array_splice($node->children, $i, 1);
                        $this->count -= $removed;
                        return ['id' => $id, 'name' => $child->name, 'removed' => $removed];
                    }
                    $stack[] = $child;
                }
            }
            throw new StructureException("Node dengan ID $id tidak ditemukan");
        }, null, fn(array $r) => "Node '{$r['name']}' dihapus ({$r['removed']} simpul bersama subpohon)");
    }

    /**
     * Mencari node berdasarkan ID persis atau nama yang memuat kata kunci (DFS preorder).
     * @return array<int,array{id:int,name:string,depth:int,path:string}>
     */
    public function search(string $keyword): array
    {
        return self::track('TREE', 'SEARCH', "{$this->entity}: $keyword", function () use ($keyword) {
            $found = [];
            $needle = mb_strtolower(trim($keyword));
            if ($this->root === null || $needle === '') {
                return $found;
            }
            $stack = [[$this->root, $this->root->name, 0]];
            while ($stack) {
                [$node, $path, $depth] = array_pop($stack);
                if ((string) $node->id === $needle || str_contains(mb_strtolower($node->name), $needle)) {
                    $found[] = ['id' => $node->id, 'name' => $node->name, 'depth' => $depth, 'path' => $path];
                }
                for ($i = count($node->children) - 1; $i >= 0; $i--) {
                    $child = $node->children[$i];
                    $stack[] = [$child, $path . ' › ' . $child->name, $depth + 1];
                }
            }
            return $found;
        }, null, fn(array $r) => count($r) . ' node cocok');
    }

    /** @param 'preorder'|'postorder'|'levelorder' $order */
    public function traverse(string $order = 'preorder'): array
    {
        return self::track('TREE', strtoupper($order), $this->entity, function () use ($order) {
            if (!in_array($order, ['preorder', 'postorder', 'levelorder'], true)) {
                throw new StructureException("Urutan traversal '$order' tidak dikenal");
            }
            $out = [];
            if ($this->root === null) {
                return $out;
            }
            if ($order === 'levelorder') {
                $queue = [[$this->root, 0]];
                for ($head = 0; $head < count($queue); $head++) {
                    [$node, $depth] = $queue[$head];
                    $out[] = ['id' => $node->id, 'name' => $node->name, 'depth' => $depth];
                    foreach ($node->children as $child) {
                        $queue[] = [$child, $depth + 1];
                    }
                }
                return $out;
            }
            $visit = function (TreeNode $node, int $depth) use (&$visit, &$out, $order): void {
                if ($order === 'preorder') {
                    $out[] = ['id' => $node->id, 'name' => $node->name, 'depth' => $depth];
                }
                foreach ($node->children as $child) {
                    $visit($child, $depth + 1);
                }
                if ($order === 'postorder') {
                    $out[] = ['id' => $node->id, 'name' => $node->name, 'depth' => $depth];
                }
            };
            $visit($this->root, 0);
            return $out;
        }, null, fn(array $r) => count($r) . ' node dikunjungi: ' . implode(' → ', array_map(static fn($n) => $n['name'], array_slice($r, 0, 8))) . (count($r) > 8 ? ' …' : ''));
    }

    /** ID node + seluruh keturunannya (dipakai filter wilayah pada Explore). @return int[] */
    public function descendantIds(int $id): array
    {
        return self::track('TREE', 'SUBTREE', "{$this->entity} ID $id", function () use ($id) {
            $start = $this->findNode($id);
            if ($start === null) {
                throw new StructureException("Node dengan ID $id tidak ditemukan");
            }
            $ids = [];
            $stack = [$start];
            while ($stack) {
                $node = array_pop($stack);
                $ids[] = $node->id;
                for ($i = count($node->children) - 1; $i >= 0; $i--) { // dibalik agar hasil berurutan pre-order
                    $stack[] = $node->children[$i];
                }
            }
            return $ids;
        }, null, fn(array $r) => count($r) . ' ID dikumpulkan');
    }

    /** Representasi bersarang untuk render (tanpa log). */
    public function toArray(): ?array
    {
        $convert = function (TreeNode $n) use (&$convert): array {
            return [
                'id' => $n->id, 'name' => $n->name, 'meta' => $n->meta,
                'children' => array_map($convert, $n->children),
            ];
        };
        return $this->root === null ? null : $convert($this->root);
    }

    /** Daftar datar (id, name, depth) untuk <select>, tanpa log. */
    public function flatten(): array
    {
        $out = [];
        $visit = function (TreeNode $n, int $depth) use (&$visit, &$out): void {
            $out[] = ['id' => $n->id, 'name' => $n->name, 'depth' => $depth, 'meta' => $n->meta];
            foreach ($n->children as $c) {
                $visit($c, $depth + 1);
            }
        };
        if ($this->root !== null) {
            $visit($this->root, 0);
        }
        return $out;
    }

    public function nextId(): int
    {
        $max = 0;
        foreach ($this->flatten() as $n) {
            $max = max($max, $n['id']);
        }
        return $max + 1;
    }

    public function size(): int
    {
        return $this->count;
    }

    public function height(): int
    {
        $h = function (?TreeNode $n) use (&$h): int {
            if ($n === null) {
                return 0;
            }
            $best = 0;
            foreach ($n->children as $c) {
                $best = max($best, $h($c));
            }
            return $best + 1;
        };
        return $h($this->root);
    }

    private function findNode(int $id): ?TreeNode
    {
        if ($this->root === null) {
            return null;
        }
        $stack = [$this->root];
        while ($stack) {
            $node = array_pop($stack);
            if ($node->id === $id) {
                return $node;
            }
            foreach ($node->children as $child) {
                $stack[] = $child;
            }
        }
        return null;
    }

    private function countSubtree(TreeNode $node): int
    {
        $n = 1;
        foreach ($node->children as $child) {
            $n += $this->countSubtree($child);
        }
        return $n;
    }
}
