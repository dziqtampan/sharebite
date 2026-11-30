<?php
declare(strict_types=1);

/** Model lokasi: hierarki Kota Surabaya > wilayah > kecamatan (tabel locations). */
final class Location
{
    public static function all(): array
    {
        return Database::all('SELECT id, parent_id, name, level, latitude, longitude FROM locations ORDER BY id');
    }

    public static function kecamatan(): array
    {
        return Database::all("SELECT id, parent_id, name, level, latitude, longitude FROM locations WHERE level = 'kecamatan' ORDER BY name");
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT id, parent_id, name, level, latitude, longitude FROM locations WHERE id = ?', [$id]);
    }

    public static function name(int $id): string
    {
        return (string) (Database::value('SELECT name FROM locations WHERE id = ?', [$id]) ?? '-');
    }

    public static function create(int $parentId, string $name, string $level, ?float $lat, ?float $lng): int
    {
        return Database::insert('locations', ['parent_id' => $parentId, 'name' => $name, 'level' => $level, 'latitude' => $lat, 'longitude' => $lng]);
    }

    public static function update(int $id, string $name, ?float $lat, ?float $lng): void
    {
        Database::update('locations', ['name' => $name, 'latitude' => $lat, 'longitude' => $lng], 'id = ?', [$id]);
    }

    public static function delete(int $id): int
    {
        return Database::delete('locations', 'id = ?', [$id]);
    }

    /** Jumlah pengguna/makanan yang memakai salah satu lokasi pada daftar ID. */
    public static function usageCount(array $ids): int
    {
        if (!$ids) {
            return 0;
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $ids = array_values($ids);
        return (int) Database::value("SELECT COUNT(*) FROM users WHERE location_id IN ($marks)", $ids)
            + (int) Database::value("SELECT COUNT(*) FROM foods WHERE location_id IN ($marks)", $ids);
    }

    /** Hierarki wilayah sebagai struktur Tree. */
    public static function tree(): Tree
    {
        return Tree::fromRows(self::all(), 'Surabaya', 'location');
    }
}
