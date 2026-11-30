<?php
declare(strict_types=1);

/**
 * QUEUE (FIFO) — dipakai untuk antrean permintaan makanan berdasarkan waktu pengajuan.
 *
 * Diimplementasikan dengan array + dua penunjuk ($head, $tail) yang dikelola manual,
 * sehingga Enqueue dan Dequeue sama-sama O(1) (tanpa array_shift yang O(n)).
 * Operasi: Enqueue, Dequeue, Peek, Display.
 */
final class Queue
{
    use Loggable;

    /** @var array<int,array> */
    private array $items = [];
    private int $head = 0;
    private int $tail = 0;

    public function __construct(private string $entity = 'request')
    {
    }

    public static function complexity(): array
    {
        return [
            'Enqueue' => ['time' => 'O(1)', 'space' => 'O(1)', 'note' => 'Menambah di belakang antrean (tail).'],
            'Dequeue' => ['time' => 'O(1)', 'space' => 'O(1)', 'note' => 'Mengambil dari depan antrean (head).'],
            'Peek'    => ['time' => 'O(1)', 'space' => 'O(1)', 'note' => 'Melihat elemen terdepan tanpa menghapus.'],
            'Display' => ['time' => 'O(n)', 'space' => 'O(n)', 'note' => 'Menelusuri antrean dari depan ke belakang.'],
            'Struktur' => ['time' => '-', 'space' => 'O(n)', 'note' => 'Total memori sebanding jumlah elemen.'],
        ];
    }

    public function enqueue(array $item): array
    {
        return self::track('QUEUE', 'ENQUEUE', $this->entity . ' ' . self::codeOf($item), function () use ($item) {
            $this->items[$this->tail++] = $item;
            return $item;
        }, null, fn() => 'Masuk antrean posisi ke-' . $this->size());
    }

    public function dequeue(): array
    {
        return self::track('QUEUE', 'DEQUEUE', $this->entity, function () {
            if ($this->isEmpty()) {
                throw new StructureException('Queue underflow: antrean kosong, tidak ada yang bisa di-dequeue');
            }
            $item = $this->items[$this->head];
            unset($this->items[$this->head]);
            $this->head++;
            if ($this->head === $this->tail) { // antrean kosong: reset penunjuk
                $this->items = [];
                $this->head = $this->tail = 0;
            }
            return $item;
        }, fn(array $item) => $this->entity . ' ' . self::codeOf($item), fn() => 'Elemen terdepan keluar, sisa antrean = ' . $this->size());
    }

    public function peek(): array
    {
        return self::track('QUEUE', 'PEEK', $this->entity, function () {
            if ($this->isEmpty()) {
                throw new StructureException('Antrean kosong, tidak ada elemen terdepan');
            }
            return $this->items[$this->head];
        }, fn(array $item) => $this->entity . ' ' . self::codeOf($item), fn(array $item) => 'Terdepan: ' . self::codeOf($item));
    }

    /** Isi antrean dari depan ke belakang. */
    public function display(): array
    {
        return self::track('QUEUE', 'DISPLAY', $this->entity, fn() => $this->toArray(), null, fn(array $r) => count($r) . ' elemen (depan -> belakang)');
    }

    public function toArray(): array
    {
        $out = [];
        for ($i = $this->head; $i < $this->tail; $i++) {
            $out[] = $this->items[$i];
        }
        return $out;
    }

    public function isEmpty(): bool
    {
        return $this->head === $this->tail;
    }

    public function size(): int
    {
        return $this->tail - $this->head;
    }
}
