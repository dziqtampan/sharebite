<?php
declare(strict_types=1);

/**
 * AdminController — pengelolaan pengguna, makanan, kategori, dan wilayah.
 *
 * Perubahan hierarki (kategori & wilayah) divalidasi lebih dulu pada struktur TREE
 * (INSERT / DELETE / SUBTREE dicatat ke log), baru kemudian disimpan ke database.
 * Semua kegagalan dilempar sebagai DomainException berpesan bahasa Indonesia.
 */
final class AdminController
{
    private const MAX_CATEGORY_DEPTH = 3; // kategori > subkategori > sub-subkategori

    /* --------------------------------------------------------------- Pengguna */

    public static function toggleUser(array $admin, int $userId): string
    {
        $target = User::find($userId);
        if ($target === null) {
            throw new DomainException('Pengguna tidak ditemukan.');
        }
        if ($userId === (int) $admin['id']) {
            throw new DomainException('Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }
        if (in_array('admin', User::roles($userId), true)) {
            throw new DomainException('Akun admin tidak dapat dinonaktifkan dari sini.');
        }
        $active = (int) $target['is_active'] !== 1;
        User::setActive($userId, $active);
        ActivityService::record((int) $admin['id'], $active ? 'admin_user_on' : 'admin_user_off', 'user', $userId,
            ($active ? 'Mengaktifkan' : 'Menonaktifkan') . ' akun ' . $target['name'], null, false);
        return 'Akun ' . $target['name'] . ($active ? ' diaktifkan.' : ' dinonaktifkan.');
    }

    /* ----------------------------------------------------------------- Makanan */

    /** @param 'close'|'reopen'|'remove' $action */
    public static function moderateFood(array $admin, int $foodId, string $action): string
    {
        $food = Food::find($foodId);
        if ($food === null || $food['status'] === 'dihapus') {
            throw new DomainException('Makanan tidak ditemukan.');
        }
        $confirmed = (int) Database::value("SELECT COUNT(*) FROM requests WHERE food_id = ? AND status = 'dikonfirmasi'", [$foodId]);

        Database::begin();
        try {
            switch ($action) {
                case 'close':
                    FoodService::cancelWaiting($foodId, 'Posting ditutup oleh admin');
                    Food::setStatus($foodId, 'ditutup');
                    $msg = 'Posting "' . $food['title'] . '" ditutup.';
                    break;
                case 'reopen':
                    if ($food['status'] !== 'ditutup' || (int) $food['portions_available'] < 1 || strtotime((string) $food['pickup_deadline']) <= time()) {
                        throw new DomainException('Hanya posting ditutup yang masih punya porsi dan belum lewat batas waktu yang dapat dibuka lagi.');
                    }
                    Food::setStatus($foodId, 'tersedia');
                    $msg = 'Posting "' . $food['title'] . '" dibuka kembali.';
                    break;
                case 'remove':
                    if ($confirmed > 0) {
                        throw new DomainException('Masih ada permintaan dikonfirmasi pada makanan ini. Tutup posting saja, atau tunggu hingga selesai.');
                    }
                    FoodService::cancelWaiting($foodId, 'Posting dihapus oleh admin');
                    Food::setStatus($foodId, 'dihapus');
                    $msg = 'Posting "' . $food['title'] . '" dihapus.';
                    break;
                default:
                    throw new DomainException('Aksi tidak dikenal.');
            }
            Food::recordHistory($foodId, (int) $admin['id'], 'admin_' . $action, Food::snapshot($food), null);
            ActivityService::record((int) $admin['id'], 'admin_food_' . $action, 'food', $foodId, $msg, null, false);
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
        return $msg;
    }

    /* ---------------------------------------------------------------- Kategori */

    public static function addCategory(?int $parentId, string $name, ?string $icon): string
    {
        $name = self::cleanName($name, 'Nama kategori');
        $tree = Category::tree();
        $parentNodeId = $parentId ?? 0;
        $parentDepth = self::depthOf($tree, $parentNodeId);
        if ($parentId !== null && Category::find($parentId) === null) {
            throw new DomainException('Kategori induk tidak ditemukan.');
        }
        if ($parentDepth >= self::MAX_CATEGORY_DEPTH) {
            throw new DomainException('Hierarki kategori maksimal ' . self::MAX_CATEGORY_DEPTH . ' tingkat.');
        }
        self::assertUniqueName('categories', 'parent_id', $parentId, $name);
        self::structure(fn() => $tree->insert($parentNodeId, $tree->nextId(), $name)); // TREE INSERT (validasi + log)
        Category::create($parentId, $name, self::icon($icon));
        return 'Kategori "' . $name . '" ditambahkan.';
    }

    public static function renameCategory(int $id, string $name, ?string $icon): string
    {
        $name = self::cleanName($name, 'Nama kategori');
        $cat = Category::find($id) ?? throw new DomainException('Kategori tidak ditemukan.');
        self::assertUniqueName('categories', 'parent_id', $cat['parent_id'] === null ? null : (int) $cat['parent_id'], $name, $id);
        Category::rename($id, $name, self::icon($icon));
        return 'Kategori diperbarui menjadi "' . $name . '".';
    }

    public static function deleteCategory(int $id): string
    {
        $cat = Category::find($id) ?? throw new DomainException('Kategori tidak ditemukan.');
        $tree = Category::tree();
        $ids = self::structure(fn() => $tree->descendantIds($id));  // TREE SUBTREE
        $used = Category::usageCount($ids);
        if ($used > 0) {
            throw new DomainException("Kategori \"{$cat['name']}\" (beserta subkategorinya) masih dipakai $used makanan, jadi tidak dapat dihapus.");
        }
        $result = self::structure(fn() => $tree->delete($id));      // TREE DELETE
        Category::delete($id);
        return 'Kategori "' . $cat['name'] . '" dihapus (' . $result['removed'] . ' simpul bersama subkategori).';
    }

    /* ------------------------------------------------------------------ Wilayah */

    public static function addLocation(int $parentId, string $name, ?float $lat, ?float $lng): string
    {
        $name = self::cleanName($name, 'Nama wilayah');
        $parent = Location::find($parentId) ?? throw new DomainException('Induk wilayah tidak ditemukan.');
        $level = ['kota' => 'wilayah', 'wilayah' => 'kecamatan'][$parent['level']] ?? null;
        if ($level === null) {
            throw new DomainException('Kecamatan tidak dapat memiliki sub-wilayah.');
        }
        if ($level === 'kecamatan') {
            self::assertCoordinates($lat, $lng);
        } else {
            [$lat, $lng] = [null, null];
        }
        self::assertUniqueName('locations', 'parent_id', $parentId, $name);
        $tree = Location::tree();
        self::structure(fn() => $tree->insert($parentId, $tree->nextId(), $name)); // TREE INSERT
        Location::create($parentId, $name, $level, $lat, $lng);
        return ucfirst($level) . ' "' . $name . '" ditambahkan.';
    }

    public static function renameLocation(int $id, string $name, ?float $lat, ?float $lng): string
    {
        $name = self::cleanName($name, 'Nama wilayah');
        $loc = Location::find($id) ?? throw new DomainException('Wilayah tidak ditemukan.');
        if ($loc['level'] === 'kecamatan') {
            self::assertCoordinates($lat, $lng);
        } else {
            [$lat, $lng] = [$loc['latitude'] === null ? null : (float) $loc['latitude'], $loc['longitude'] === null ? null : (float) $loc['longitude']];
        }
        self::assertUniqueName('locations', 'parent_id', $loc['parent_id'] === null ? null : (int) $loc['parent_id'], $name, $id);
        Location::update($id, $name, $lat, $lng);
        return 'Wilayah diperbarui menjadi "' . $name . '".';
    }

    public static function deleteLocation(int $id): string
    {
        $loc = Location::find($id) ?? throw new DomainException('Wilayah tidak ditemukan.');
        if ($loc['level'] === 'kota') {
            throw new DomainException('Akar hierarki (Kota Surabaya) tidak dapat dihapus.');
        }
        $tree = Location::tree();
        $ids = self::structure(fn() => $tree->descendantIds($id));  // TREE SUBTREE
        $marks = Database::inList($ids);
        $used = Location::usageCount($ids)
            + (int) Database::value("SELECT COUNT(*) FROM requests WHERE delivery_location_id IN ($marks)", $ids)
            + (int) Database::value("SELECT COUNT(*) FROM deliveries WHERE pickup_location_id IN ($marks) OR dropoff_location_id IN ($marks)", [...$ids, ...$ids]);
        if ($used > 0) {
            throw new DomainException("\"{$loc['name']}\" masih dipakai oleh pengguna, makanan, atau pengantaran ($used data), jadi tidak dapat dihapus.");
        }
        $result = self::structure(fn() => $tree->delete($id));      // TREE DELETE
        Location::delete($id);
        return ucfirst($loc['level']) . ' "' . $loc['name'] . '" dihapus (' . $result['removed'] . ' simpul).';
    }

    /* ------------------------------------------------------------------ Internal */

    /** Jalankan operasi struktur data; StructureException diubah menjadi DomainException. */
    private static function structure(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (StructureException $e) {
            throw new DomainException($e->getMessage());
        }
    }

    private static function cleanName(string $name, string $label): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            throw new DomainException("$label harus 2–100 karakter.");
        }
        return $name;
    }

    private static function icon(?string $icon): ?string
    {
        $icon = trim((string) $icon);
        return $icon === '' ? null : mb_substr($icon, 0, 8);
    }

    private static function depthOf(Tree $tree, int $nodeId): int
    {
        foreach ($tree->flatten() as $n) {
            if ($n['id'] === $nodeId) {
                return $n['depth'];
            }
        }
        throw new DomainException('Induk tidak ditemukan.');
    }

    private static function assertUniqueName(string $table, string $parentCol, ?int $parentId, string $name, ?int $exceptId = null): void
    {
        $sql = "SELECT COUNT(*) FROM $table WHERE LOWER(name) = LOWER(?) AND " . ($parentId === null ? "$parentCol IS NULL" : "$parentCol = ?")
            . ($exceptId !== null ? ' AND id <> ?' : '');
        $params = [$name];
        if ($parentId !== null) {
            $params[] = $parentId;
        }
        if ($exceptId !== null) {
            $params[] = $exceptId;
        }
        if ((int) Database::value($sql, $params) > 0) {
            throw new DomainException("\"$name\" sudah ada pada tingkat yang sama.");
        }
    }

    private static function assertCoordinates(?float $lat, ?float $lng): void
    {
        if ($lat === null || $lng === null) {
            throw new DomainException('Isi koordinat (lintang & bujur) kecamatan untuk menghitung jarak pada Graph.');
        }
        if ($lat < -7.45 || $lat > -7.10 || $lng < 112.55 || $lng > 112.90) {
            throw new DomainException('Koordinat harus berada di wilayah Surabaya (lintang -7,45 s/d -7,10; bujur 112,55 s/d 112,90).');
        }
    }
}
