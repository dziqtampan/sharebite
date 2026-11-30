<?php
declare(strict_types=1);

/**
 * STACK (LIFO) — dipakai untuk Riwayat Aktivitas & fitur Undo.
 *
 * Diimplementasikan secara eksplisit: array + penunjuk $top yang dikelola manual
 * (tanpa array_push / array_pop). Operasi: Push, Pop, Peek, Display.
 *
 * Setiap elemen berupa array dengan kunci 'id' (dan opsional 'code', 'label').
 */
final class Stack
{
    use Loggable;

    /** @var array<int,array> */
    private array $items = [];
    private int $top = -1;

    public function __construct(private string $entity = 'activity')
    {
    }

    public static function complexity(): array
    {
        return [
            'Push'    => ['time' => 'O(1)', 'space' => 'O(1)', 'note' => 'Menaruh elemen di puncak (top).'],
            'Pop'     => ['time' => 'O(1)', 'space' => 'O(1)', 'note' => 'Mengambil & menghapus elemen puncak.'],
            'Peek'    => ['time' => 'O(1)', 'space' => 'O(1)', 'note' => 'Melihat elemen puncak tanpa menghapus.'],
            'Display' => ['time' => 'O(n)', 'space' => 'O(n)', 'note' => 'Menelusuri seluruh isi dari puncak ke dasar.'],
            'Struktur' => ['time' => '-', 'space' => 'O(n)', 'note' => 'Total memori sebanding jumlah elemen.'],
        ];
    }

    public function push(array $item): array
    {
        return self::track('STACK', 'PUSH', $this->entity . ' ' . self::codeOf($item), function () use ($item) {
            $this->items[++$this->top] = $item;
            return $item;
        }, null, fn() => 'Ditambahkan ke puncak, ukuran stack = ' . ($this->top + 1));
    }

    public function pop(): array
    {
        return self::track('STACK', 'POP', $this->entity, function () {
            if ($this->top < 0) {
                throw new StructureException('Stack underflow: stack kosong, tidak ada yang bisa di-pop');
            }
            $item = $this->items[$this->top];
            unset($this->items[$this->top]);
            $this->top--;
            return $item;
        }, fn(array $item) => $this->entity . ' ' . self::codeOf($item), fn() => 'Elemen puncak dihapus, ukuran stack = ' . ($this->top + 1));
    }

    public function peek(): array
    {
        return self::track('STACK', 'PEEK', $this->entity, function () {
            if ($this->top < 0) {
                throw new StructureException('Stack kosong, tidak ada elemen puncak');
            }
            return $this->items[$this->top];
        }, fn(array $item) => $this->entity . ' ' . self::codeOf($item), fn(array $item) => 'Elemen puncak: ' . self::codeOf($item));
    }

    /** Isi stack dari puncak ke dasar. */
    public function display(): array
    {
        return self::track('STACK', 'DISPLAY', $this->entity, function () {
            $out = [];
            for ($i = $this->top; $i >= 0; $i--) {
                $out[] = $this->items[$i];
            }
            return $out;
        }, null, fn(array $r) => count($r) . ' elemen (puncak -> dasar)');
    }

    /** Pembacaan tanpa log, untuk keperluan render tampilan. */
    public function toArray(): array
    {
        $out = [];
        for ($i = $this->top; $i >= 0; $i--) {
            $out[] = $this->items[$i];
        }
        return $out;
    }

    public function isEmpty(): bool
    {
        return $this->top < 0;
    }

    public function size(): int
    {
        return $this->top + 1;
    }
}
