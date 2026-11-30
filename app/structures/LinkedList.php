<?php
declare(strict_types=1);

/** Simpul single linked list: menyimpan data dan penunjuk ke simpul berikutnya. */
final class ListNode
{
    public function __construct(public array $data, public ?ListNode $next = null)
    {
    }
}

/**
 * LINKED LIST (single, dengan penunjuk head & tail) — dipakai untuk daftar makanan dinamis.
 *
 * Simpul dihubungkan lewat referensi objek; tidak memakai array PHP sebagai penyimpanan utama.
 * Operasi: Insert (awal / akhir / indeks tertentu), Delete, Search, Traverse.
 *
 * Setiap data berupa array dengan kunci 'id' (opsional 'code'); $labelKey menentukan
 * kolom teks yang dipakai pencarian kata kunci (mis. 'title' untuk makanan).
 */
final class LinkedList
{
    use Loggable;

    private ?ListNode $head = null;
    private ?ListNode $tail = null;
    private int $size = 0;

    public function __construct(private string $entity = 'food', private string $labelKey = 'name')
    {
    }

    public static function complexity(): array
    {
        return [
            'Insert awal (head)'  => ['time' => 'O(1)', 'space' => 'O(1)', 'note' => 'Cukup mengubah penunjuk head.'],
            'Insert akhir (tail)' => ['time' => 'O(1)', 'space' => 'O(1)', 'note' => 'Memakai penunjuk tail.'],
            'Insert pada indeks'  => ['time' => 'O(n)', 'space' => 'O(1)', 'note' => 'Harus berjalan ke posisi sebelumnya.'],
            'Delete'              => ['time' => 'O(n)', 'space' => 'O(1)', 'note' => 'Mencari simpul + simpul sebelumnya.'],
            'Search'              => ['time' => 'O(n)', 'space' => 'O(k)', 'note' => 'Linear scan; k = jumlah hasil.'],
            'Traverse'            => ['time' => 'O(n)', 'space' => 'O(n)', 'note' => 'Mengunjungi setiap simpul sekali.'],
            'Struktur'            => ['time' => '-', 'space' => 'O(n)', 'note' => 'Satu simpul per elemen + satu penunjuk.'],
        ];
    }

    public function insertFirst(array $data): array
    {
        return self::track('LINKED LIST', 'INSERT', $this->entity . ' ' . self::codeOf($data) . ' (head)', function () use ($data) {
            $this->assertUnique($data);
            $node = new ListNode($data, $this->head);
            $this->head = $node;
            $this->tail ??= $node;
            $this->size++;
            return $data;
        }, null, fn() => 'Disisipkan di awal, jumlah node = ' . $this->size);
    }

    public function insertLast(array $data): array
    {
        return self::track('LINKED LIST', 'INSERT', $this->entity . ' ' . self::codeOf($data) . ' (tail)', function () use ($data) {
            $this->assertUnique($data);
            $node = new ListNode($data);
            if ($this->tail === null) {
                $this->head = $this->tail = $node;
            } else {
                $this->tail->next = $node;
                $this->tail = $node;
            }
            $this->size++;
            return $data;
        }, null, fn() => 'Disisipkan di akhir, jumlah node = ' . $this->size);
    }

    public function insertAt(int $index, array $data): array
    {
        return self::track('LINKED LIST', 'INSERT', $this->entity . ' ' . self::codeOf($data) . " (indeks $index)", function () use ($index, $data) {
            if ($index < 0 || $index > $this->size) {
                throw new StructureException("Indeks $index di luar jangkauan (0 s/d {$this->size})");
            }
            $this->assertUnique($data);
            if ($index === 0) {
                $node = new ListNode($data, $this->head);
                $this->head = $node;
                $this->tail ??= $node;
            } else {
                $prev = $this->head;
                for ($i = 0; $i < $index - 1; $i++) {
                    $prev = $prev->next;
                }
                $node = new ListNode($data, $prev->next);
                $prev->next = $node;
                if ($node->next === null) {
                    $this->tail = $node;
                }
            }
            $this->size++;
            return $data;
        }, null, fn() => "Disisipkan pada indeks $index, jumlah node = " . $this->size);
    }

    /** Menghapus simpul pertama yang id / code-nya cocok. */
    public function delete(string|int $id): array
    {
        $key = (string) $id;
        return self::track('LINKED LIST', 'DELETE', $this->entity . ' ' . $key, function () use ($key) {
            $prev = null;
            $cur = $this->head;
            while ($cur !== null && !$this->matches($cur->data, $key)) {
                $prev = $cur;
                $cur = $cur->next;
            }
            if ($cur === null) {
                throw new StructureException("Data dengan ID $key tidak ditemukan di list");
            }
            if ($prev === null) {
                $this->head = $cur->next;
            } else {
                $prev->next = $cur->next;
            }
            if ($cur === $this->tail) {
                $this->tail = $prev;
            }
            $this->size--;
            return $cur->data;
        }, fn(array $d) => $this->entity . ' ' . self::codeOf($d), fn() => 'Node dihapus, jumlah node = ' . $this->size);
    }

    /**
     * Mencari semua simpul yang id/code-nya sama persis atau label-nya memuat kata kunci.
     * @return array<int,array{index:int,data:array}>
     */
    public function search(string $keyword): array
    {
        return self::track('LINKED LIST', 'SEARCH', $this->entity . ": $keyword", function () use ($keyword) {
            $found = [];
            $needle = mb_strtolower(trim($keyword));
            $i = 0;
            for ($cur = $this->head; $cur !== null; $cur = $cur->next, $i++) {
                $label = mb_strtolower((string) ($cur->data[$this->labelKey] ?? ''));
                if ($this->matches($cur->data, trim($keyword)) || ($needle !== '' && str_contains($label, $needle))) {
                    $found[] = ['index' => $i, 'data' => $cur->data];
                }
            }
            return $found;
        }, null, fn(array $r) => count($r) . " hasil dari {$this->size} node");
    }

    /**
     * Menelusuri list dari head ke tail. Bila $filter diberikan, hanya data yang lolos
     * filter yang dikembalikan (dipakai untuk pencarian & filter pada halaman Explore).
     * @param (callable(array):bool)|null $filter
     */
    public function traverse(?callable $filter = null): array
    {
        return self::track('LINKED LIST', 'TRAVERSE', $this->entity . ($filter ? ' (filter)' : ''), function () use ($filter) {
            $out = [];
            for ($cur = $this->head; $cur !== null; $cur = $cur->next) {
                if ($filter === null || $filter($cur->data)) {
                    $out[] = $cur->data;
                }
            }
            return $out;
        }, null, fn(array $r) => count($r) . " dari {$this->size} node dikunjungi/lolos");
    }

    /** Pembacaan tanpa log (untuk render visualisasi). */
    public function toArray(): array
    {
        $out = [];
        for ($cur = $this->head; $cur !== null; $cur = $cur->next) {
            $out[] = $cur->data;
        }
        return $out;
    }

    public function size(): int
    {
        return $this->size;
    }

    public function isEmpty(): bool
    {
        return $this->size === 0;
    }

    private function matches(array $data, string $key): bool
    {
        return (string) ($data['id'] ?? '') === $key || (string) ($data['code'] ?? '') === $key;
    }

    private function assertUnique(array $data): void
    {
        $key = (string) ($data['id'] ?? '');
        for ($cur = $this->head; $cur !== null; $cur = $cur->next) {
            if ((string) ($cur->data['id'] ?? '') === $key) {
                throw new StructureException('ID ' . self::codeOf($data) . ' sudah ada di list');
            }
        }
    }

    /* Serialisasi dibuat datar agar sesi PHP tidak menyimpan rantai objek yang dalam. */
    public function __serialize(): array
    {
        return ['entity' => $this->entity, 'labelKey' => $this->labelKey, 'items' => $this->toArray()];
    }

    public function __unserialize(array $state): void
    {
        $this->entity = $state['entity'];
        $this->labelKey = $state['labelKey'];
        $this->head = $this->tail = null;
        $this->size = 0;
        foreach ($state['items'] as $data) {
            $node = new ListNode($data);
            if ($this->tail === null) {
                $this->head = $this->tail = $node;
            } else {
                $this->tail->next = $node;
                $this->tail = $node;
            }
            $this->size++;
        }
    }
}
