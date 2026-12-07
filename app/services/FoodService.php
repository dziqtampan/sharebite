<?php
declare(strict_types=1);

/**
 * FoodService — logika makanan yang memakai struktur data:
 *   - LINKED LIST : daftar makanan dinamis (pencarian kata kunci, filter, insert saat posting, delete saat hapus)
 *   - REKURSIF    : filter kategori otomatis mencakup seluruh subkategori
 *   - TREE        : filter wilayah (wilayah > kecamatan) lewat penelusuran subpohon
 *   - GRAPH       : urutan "terdekat" memakai jarak terpendek Dijkstra (RouteService)
 *
 * Aturan: struktur dimuat dari database tanpa log, lalu operasi yang bermakna dijalankan
 * (dan dicatat), kemudian hasilnya disimpan kembali ke database.
 */
final class FoodService
{
    public const CONDITIONS = ['segar', 'dimasak_hari_ini', 'kemasan_tertutup', 'beku'];
    private const PHOTO_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public static function isOpen(array $food): bool
    {
        return $food['status'] === 'tersedia'
            && (int) $food['portions_available'] > 0
            && strtotime((string) $food['pickup_deadline']) > time();
    }

    /** Baris makanan → item Linked List (id numerik + kode tampilan FOOD-001). */
    public static function listItem(array $row): array
    {
        return array_merge($row, ['id' => (int) $row['id'], 'code' => code('FOOD', (int) $row['id'])]);
    }

    /** Linked List daftar makanan milik donatur (dimuat tanpa log). */
    public static function donorList(int $donorId): LinkedList
    {
        $list = new LinkedList('food', 'title');
        $rows = Food::byDonor($donorId);
        LogService::silently(static function () use ($list, $rows): void {
            foreach ($rows as $row) {
                $list->insertLast(self::listItem($row));
            }
        });
        return $list;
    }

    /* ----------------------------------------------------------- Explore */

    /**
     * Pencarian & filter makanan untuk halaman Explore.
     * @param array{q?:string,cat?:int|string,area?:int|string,sort?:string,delivery?:mixed} $f
     * @return array{items:array,total:int,distances:bool}
     */
    public static function explore(array $f, ?array $user): array
    {
        $q = trim((string) ($f['q'] ?? ''));
        $cat = (int) ($f['cat'] ?? 0);
        $area = (int) ($f['area'] ?? 0);
        $sort = in_array($f['sort'] ?? '', ['newest', 'deadline', 'nearest', 'portions'], true) ? $f['sort'] : 'newest';
        $deliveryOnly = !empty($f['delivery']);

        $rows = Food::feed();
        $list = new LinkedList('food', 'title');
        LogService::silently(static function () use ($list, $rows): void {
            foreach ($rows as $row) {
                $list->insertLast(self::listItem($row));
            }
        });

        // Rekursif: kategori terpilih + seluruh subkategorinya.
        $catIds = null;
        if ($cat > 0) {
            try {
                $catIds = array_flip(Recursive::descendantIds(Category::all(), $cat));
            } catch (StructureException) {
                $catIds = [];
            }
        }
        // Tree: wilayah terpilih + seluruh kecamatan di bawahnya.
        $areaIds = null;
        if ($area > 0) {
            try {
                $tree = LogService::silently(static fn(): Tree => Location::tree());
                $areaIds = array_flip($tree->descendantIds($area));
            } catch (StructureException) {
                $areaIds = [];
            }
        }
        // Linked List: pencarian kata kunci pada judul (SEARCH), lalu filter sekaligus (TRAVERSE).
        $titleHits = null;
        if ($q !== '') {
            $titleHits = array_flip(array_map(static fn(array $h): int => (int) $h['data']['id'], $list->search($q)));
        }
        $needle = mb_strtolower($q);

        $items = $list->traverse(static function (array $d) use ($catIds, $areaIds, $deliveryOnly, $titleHits, $needle): bool {
            if ($catIds !== null && !isset($catIds[(int) $d['category_id']])) {
                return false;
            }
            if ($areaIds !== null && !isset($areaIds[(int) $d['location_id']])) {
                return false;
            }
            if ($deliveryOnly && !(int) $d['allow_delivery']) {
                return false;
            }
            if ($titleHits !== null && !isset($titleHits[(int) $d['id']])) {
                $haystack = mb_strtolower($d['description'] . ' ' . $d['category_name'] . ' ' . $d['donor_name'] . ' ' . $d['location_name'] . ' ' . ($d['allergen_note'] ?? '') . ' ' . ($d['halal_note'] ?? '') . ' ' . halal_info_label((string) ($d['halal_info'] ?? 'belum_dicantumkan')));
                return str_contains($haystack, $needle);
            }
            return true;
        });

        // Graph: jarak terpendek dari lokasi pengguna ke lokasi tiap makanan.
        $withDistance = false;
        if ($user && $user['location_id'] && ($sort === 'nearest' || !empty($f['show_distance']))) {
            $dist = RouteService::distancesFrom((int) $user['location_id']);
            foreach ($items as &$it) {
                $it['distance_km'] = $dist[(int) $it['location_id']] ?? null;
            }
            unset($it);
            $withDistance = true;
        }

        usort($items, static function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'deadline' => strcmp($a['pickup_deadline'], $b['pickup_deadline']),
                'portions' => (int) $b['portions_available'] <=> (int) $a['portions_available'],
                'nearest'  => ($a['distance_km'] ?? 9999) <=> ($b['distance_km'] ?? 9999),
                default    => strcmp($b['created_at'], $a['created_at']) ?: ((int) $b['id'] <=> (int) $a['id']),
            };
        });

        return ['items' => $items, 'total' => count($rows), 'distances' => $withDistance];
    }

    /* ------------------------------------------------------- Validasi & foto */

    /** @return array{0:array,1:string[]} [data bersih, daftar pesan kesalahan] */
    public static function validate(array $in): array
    {
        $errors = [];
        $title = trim((string) ($in['title'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $errors[] = 'Nama makanan harus 3–150 karakter.';
        }
        $categoryId = (int) ($in['category_id'] ?? 0);
        if ($categoryId <= 0 || Category::find($categoryId) === null) {
            $errors[] = 'Pilih kategori makanan.';
        }
        $locationId = (int) ($in['location_id'] ?? 0);
        $loc = $locationId > 0 ? Location::find($locationId) : null;
        if ($loc === null || $loc['level'] !== 'kecamatan') {
            $errors[] = 'Pilih kecamatan lokasi pengambilan.';
        }
        $portions = (int) ($in['portions_total'] ?? 0);
        if ($portions < 1 || $portions > 500) {
            $errors[] = 'Jumlah porsi harus 1–500.';
        }
        $deadline = null;
        $ts = strtotime(str_replace('T', ' ', trim((string) ($in['pickup_deadline'] ?? ''))));
        if ($ts === false) {
            $errors[] = 'Isi batas waktu pengambilan.';
        } elseif ($ts <= time()) {
            $errors[] = 'Batas waktu pengambilan harus di masa depan.';
        } elseif ($ts > time() + 7 * 86400) {
            $errors[] = 'Batas waktu pengambilan maksimal 7 hari dari sekarang.';
        } else {
            $deadline = date('Y-m-d H:i:s', $ts);
        }
        $condition = (string) ($in['food_condition'] ?? '');
        if (!in_array($condition, self::CONDITIONS, true)) {
            $errors[] = 'Pilih kondisi makanan.';
        }
        $description = trim((string) ($in['description'] ?? ''));
        $safety = trim((string) ($in['safety_note'] ?? ''));
        $allergen = trim((string) ($in['allergen_note'] ?? ''));
        $halalInfo = (string) ($in['halal_info'] ?? 'belum_dicantumkan');
        $halalNote = trim((string) ($in['halal_note'] ?? ''));
        $address = trim((string) ($in['pickup_address'] ?? ''));
        if (mb_strlen($description) > 1000 || mb_strlen($safety) > 255 || mb_strlen($allergen) > 255 || mb_strlen($halalNote) > 255 || mb_strlen($address) > 255) {
            $errors[] = 'Deskripsi maks. 1000 karakter; catatan keamanan, alergen, informasi halal, dan alamat maks. 255 karakter.';
        }
        if (!in_array($halalInfo, ['belum_dicantumkan', 'pernyataan_halal', 'ada_bahan_non_halal'], true)) {
            $errors[] = 'Pilih informasi kehalalan yang tersedia.';
        }
        $latitude = filter_var($in['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $longitude = filter_var($in['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($latitude === false || $longitude === false || $latitude < -7.5 || $latitude > -7.1 || $longitude < 112.5 || $longitude > 113.1) {
            $errors[] = 'Pilih titik pengambilan yang tepat pada peta Surabaya.';
        }
        $donorType = (string) ($in['donor_type'] ?? '');
        if (!in_array($donorType, ['restoran', 'toko_roti', 'katering', 'warga_komunitas'], true)) {
            $errors[] = 'Pilih jenis donatur.';
        }
        $data = [
            'title' => $title, 'category_id' => $categoryId, 'location_id' => $locationId, 'description' => $description,
            'portions_total' => $portions, 'pickup_deadline' => $deadline, 'food_condition' => $condition,
            'safety_note' => $safety, 'allergen_note' => $allergen, 'halal_info' => $halalInfo, 'halal_note' => $halalNote,
            'pickup_address' => $address, 'allow_delivery' => !empty($in['allow_delivery']),
            'donor_pays_delivery' => !empty($in['donor_pays_delivery']),
            'latitude' => $latitude === false ? null : $latitude, 'longitude' => $longitude === false ? null : $longitude,
            'donor_type' => $donorType,
        ];
        return [$data, $errors];
    }

    /** Menyimpan foto unggahan (JPG/PNG/WebP ≤ 2 MB). Mengembalikan nama file atau null bila tidak ada unggahan. */
    public static function savePhoto(?array $file): ?string
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new DomainException('Foto gagal diunggah. Coba lagi dengan file yang lebih kecil.');
        }
        if ($file['size'] > UPLOAD_MAX_BYTES) {
            throw new DomainException('Ukuran foto maksimal 2 MB.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::PHOTO_TYPES[$mime]) || @getimagesize($file['tmp_name']) === false) {
            throw new DomainException('Foto harus berformat JPG, PNG, atau WebP.');
        }
        if (!is_dir(UPLOAD_PATH)) {
            @mkdir(UPLOAD_PATH, 0775, true);
        }
        $name = bin2hex(random_bytes(8)) . '.' . self::PHOTO_TYPES[$mime];
        if (!move_uploaded_file($file['tmp_name'], UPLOAD_PATH . '/' . $name)) {
            throw new DomainException('Foto tidak dapat disimpan di server.');
        }
        return $name;
    }

    /* ----------------------------------------------------------- Operasi */

    public static function create(array $user, array $data, ?string $photo): int
    {
        $userId = (int) $user['id'];
        $list = self::donorList($userId); // Linked List sebelum makanan baru ditambahkan
        Database::begin();
        try {
            $id = Food::create($data + ['donor_id' => $userId, 'photo' => $photo]);
            $food = Food::find($id);
            Food::recordHistory($id, $userId, 'buat', null, Food::snapshot($food));
            ActivityService::record($userId, 'food_create', 'food', $id, 'Memposting makanan "' . $data['title'] . '"');
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
        $list->insertFirst(self::listItem($food)); // INSERT pada Linked List (dicatat di log)
        return $id;
    }

    public static function update(array $user, int $id, array $data, ?string $newPhoto): void
    {
        $food = self::owned($user, $id);
        $delta = (int) $data['portions_total'] - (int) $food['portions_total'];
        if ((int) $food['portions_available'] + $delta < 0) {
            $confirmed = (int) $food['portions_total'] - (int) $food['portions_available'];
            throw new DomainException("Jumlah porsi tidak boleh kurang dari porsi yang sudah dikonfirmasi ($confirmed).");
        }
        $before = Food::snapshot($food);
        Database::begin();
        try {
            $fields = [
                'title' => $data['title'], 'category_id' => $data['category_id'], 'location_id' => $data['location_id'],
                'description' => $data['description'] ?: null, 'portions_total' => $data['portions_total'],
                'pickup_deadline' => $data['pickup_deadline'], 'food_condition' => $data['food_condition'],
                'safety_note' => $data['safety_note'] ?: null, 'allergen_note' => $data['allergen_note'] ?: null,
                'halal_info' => $data['halal_info'], 'halal_note' => $data['halal_note'] ?: null,
                'pickup_address' => $data['pickup_address'] ?: null,
                'latitude' => $data['latitude'], 'longitude' => $data['longitude'], 'donor_type' => $data['donor_type'],
                'allow_delivery' => $data['allow_delivery'] ? 1 : 0,
                'donor_pays_delivery' => $data['donor_pays_delivery'] ? 1 : 0,
            ];
            if ($newPhoto !== null) {
                $fields['photo'] = $newPhoto;
            }
            Food::update($id, $fields);
            if ($delta !== 0) {
                Food::adjustPortions($id, $delta);
            } elseif ($food['status'] === 'kedaluwarsa' && (int) $food['portions_available'] > 0) {
                Food::setStatus($id, 'tersedia'); // batas waktu diperpanjang
            }
            $after = Food::snapshot(Food::find($id));
            Food::recordHistory($id, (int) $user['id'], 'ubah', $before, $after);
            ActivityService::record((int) $user['id'], 'food_update', 'food', $id, 'Mengubah makanan "' . $data['title'] . '"', ['before' => $before, 'after' => $after]);
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    public static function delete(array $user, int $id): void
    {
        $food = self::owned($user, $id);
        if ((int) Database::value("SELECT COUNT(*) FROM requests WHERE food_id = ? AND status = 'dikonfirmasi'", [$id]) > 0) {
            throw new DomainException('Masih ada permintaan yang dikonfirmasi dan belum selesai. Selesaikan atau batalkan dahulu.');
        }
        $list = self::donorList((int) $user['id']);
        Database::begin();
        try {
            $cancelled = self::cancelWaiting($id, 'Makanan dihapus oleh donatur');
            Food::setStatus($id, 'dihapus');
            Food::recordHistory($id, (int) $user['id'], 'hapus', Food::snapshot($food), null);
            ActivityService::record((int) $user['id'], 'food_delete', 'food', $id, 'Menghapus makanan "' . $food['title'] . '"', [
                'prev_status' => $food['status'], 'cancelled' => $cancelled,
            ]);
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
        try {
            $list->delete($id); // DELETE pada Linked List (dicatat di log)
        } catch (StructureException) {
            // makanan tidak ada di list (mis. sudah dihapus) — abaikan
        }
    }

    /** Membatalkan semua permintaan yang masih mengantre pada sebuah makanan. @return int[] ID permintaan */
    public static function cancelWaiting(int $foodId, string $note): array
    {
        $ids = array_map('intval', array_column(
            Database::all("SELECT id FROM requests WHERE food_id = ? AND status = 'menunggu'", [$foodId]),
            'id'
        ));
        foreach ($ids as $rid) {
            FoodRequest::setStatus($rid, 'dibatalkan', $note);
            FoodRequest::markQueue($rid, 'batal');
        }
        return $ids;
    }

    private static function owned(array $user, int $id): array
    {
        $food = Food::find($id);
        if ($food === null || (int) $food['donor_id'] !== (int) $user['id'] || $food['status'] === 'dihapus') {
            throw new DomainException('Makanan tidak ditemukan atau bukan milik Anda.');
        }
        return $food;
    }
}
