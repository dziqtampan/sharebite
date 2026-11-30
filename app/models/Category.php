<?php
declare(strict_types=1);

/** Model kategori & subkategori makanan (tabel categories, hierarki lewat parent_id). */
final class Category
{
    public static function all(): array
    {
        return Database::all('SELECT id, parent_id, name, icon FROM categories ORDER BY id');
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT id, parent_id, name, icon FROM categories WHERE id = ?', [$id]);
    }

    public static function create(?int $parentId, string $name, ?string $icon): int
    {
        return Database::insert('categories', ['parent_id' => $parentId, 'name' => $name, 'icon' => $icon ?: null]);
    }

    public static function rename(int $id, string $name, ?string $icon): void
    {
        Database::update('categories', ['name' => $name, 'icon' => $icon ?: null], 'id = ?', [$id]);
    }

    public static function delete(int $id): int
    {
        return Database::delete('categories', 'id = ?', [$id]);
    }

    /** Jumlah makanan yang memakai salah satu kategori pada daftar ID. */
    public static function usageCount(array $ids): int
    {
        if (!$ids) {
            return 0;
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        return (int) Database::value("SELECT COUNT(*) FROM foods WHERE category_id IN ($marks)", array_values($ids));
    }

    /** Hierarki kategori sebagai struktur Tree (akar virtual "Semua Kategori"). */
    public static function tree(): Tree
    {
        return Tree::fromRows(self::all(), 'Semua Kategori', 'category');
    }

    /** Kategori leaf maupun induk, dalam urutan hierarki untuk <select>. */
    public static function flat(): array
    {
        return self::tree()->flatten();
    }
}
