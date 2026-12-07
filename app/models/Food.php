<?php
declare(strict_types=1);

/** Model makanan (tabel foods) dan riwayat perubahannya (food_histories). */
final class Food
{
    private const SELECT = 'SELECT f.*, c.name AS category_name, c.icon AS category_icon, l.name AS location_name,
                                   l.latitude AS area_latitude, l.longitude AS area_longitude,
                                   u.name AS donor_name, u.phone AS donor_phone
                            FROM foods f
                            JOIN categories c ON c.id = f.category_id
                            JOIN locations l ON l.id = f.location_id
                            JOIN users u ON u.id = f.donor_id';

    /** Kolom yang boleh diubah lewat update() / undo. */
    public const EDITABLE = [
        'category_id', 'location_id', 'title', 'description', 'photo', 'portions_total', 'portions_available',
        'pickup_deadline', 'food_condition', 'safety_note', 'allergen_note', 'halal_info', 'halal_note', 'pickup_address', 'latitude', 'longitude', 'donor_type', 'allow_delivery', 'donor_pays_delivery', 'status',
    ];

    public static function find(int $id): ?array
    {
        return Database::one(self::SELECT . ' WHERE f.id = ?', [$id]);
    }

    /** Makanan yang masih bisa diminta (tersedia, porsi > 0, belum lewat batas waktu). */
    public static function feed(): array
    {
        self::expireOverdue();
        return Database::all(
            self::SELECT . " WHERE f.status = 'tersedia' AND f.portions_available > 0 AND f.pickup_deadline > ?
                             ORDER BY f.created_at DESC, f.id DESC",
            [date('Y-m-d H:i:s')]
        );
    }

    public static function byDonor(int $donorId, bool $withDeleted = false): array
    {
        self::expireOverdue();
        $sql = self::SELECT . ' WHERE f.donor_id = ?' . ($withDeleted ? '' : " AND f.status <> 'dihapus'") . ' ORDER BY f.created_at DESC, f.id DESC';
        return Database::all($sql, [$donorId]);
    }

    public static function all(?string $status = null): array
    {
        self::expireOverdue();
        if ($status) {
            return Database::all(self::SELECT . ' WHERE f.status = ? ORDER BY f.id DESC', [$status]);
        }
        return Database::all(self::SELECT . ' ORDER BY f.id DESC');
    }

    public static function create(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        return Database::insert('foods', [
            'donor_id' => $data['donor_id'], 'category_id' => $data['category_id'], 'location_id' => $data['location_id'],
            'title' => $data['title'], 'description' => $data['description'] ?: null, 'photo' => $data['photo'] ?: null,
            'portions_total' => $data['portions_total'], 'portions_available' => $data['portions_total'],
            'pickup_deadline' => $data['pickup_deadline'], 'food_condition' => $data['food_condition'],
            'safety_note' => $data['safety_note'] ?: null, 'allergen_note' => $data['allergen_note'] ?: null,
            'halal_info' => $data['halal_info'], 'halal_note' => $data['halal_note'] ?: null,
            'pickup_address' => $data['pickup_address'] ?: null,
            'latitude' => $data['latitude'], 'longitude' => $data['longitude'], 'donor_type' => $data['donor_type'],
            'allow_delivery' => $data['allow_delivery'] ? 1 : 0, 'donor_pays_delivery' => $data['donor_pays_delivery'] ? 1 : 0, 'status' => 'tersedia',
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public static function update(int $id, array $fields): void
    {
        $fields = array_intersect_key($fields, array_flip(self::EDITABLE));
        if (!$fields) {
            return;
        }
        $fields['updated_at'] = date('Y-m-d H:i:s');
        Database::update('foods', $fields, 'id = ?', [$id]);
    }

    public static function setStatus(int $id, string $status): void
    {
        Database::update('foods', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
    }

    /** Tandai makanan yang lewat batas waktu sebagai kedaluwarsa (tanpa log agar tidak berisik). */
    public static function expireOverdue(): void
    {
        $now = date('Y-m-d H:i:s');
        Database::query("UPDATE foods SET status = 'kedaluwarsa', updated_at = ? WHERE status = 'tersedia' AND pickup_deadline < ?", [$now, $now]);
    }

    /** Menambah/mengurangi porsi tersedia; status otomatis menjadi 'habis' / 'tersedia'. */
    public static function adjustPortions(int $id, int $delta): void
    {
        $food = self::find($id);
        if ($food === null) {
            return;
        }
        $new = max(0, min((int) $food['portions_total'], (int) $food['portions_available'] + $delta));
        $status = $food['status'];
        if ($new === 0 && $status === 'tersedia') {
            $status = 'habis';
        } elseif ($new > 0 && $status === 'habis' && strtotime($food['pickup_deadline']) > time()) {
            $status = 'tersedia';
        }
        Database::update('foods', ['portions_available' => $new, 'status' => $status, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
    }

    /** Permintaan yang masih aktif (menunggu / dikonfirmasi) pada sebuah makanan. */
    public static function activeRequestCount(int $id): int
    {
        return (int) Database::value("SELECT COUNT(*) FROM requests WHERE food_id = ? AND status IN ('menunggu','dikonfirmasi')", [$id]);
    }

    /** Potret kolom yang dapat diubah, dipakai untuk riwayat & undo. */
    public static function snapshot(array $food): array
    {
        return array_intersect_key($food, array_flip(self::EDITABLE));
    }

    public static function recordHistory(int $foodId, int $userId, string $action, ?array $old, ?array $new): void
    {
        Database::insert('food_histories', [
            'food_id' => $foodId, 'changed_by' => $userId, 'action' => $action,
            'old_data' => $old ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
            'new_data' => $new ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function history(int $foodId): array
    {
        return Database::all(
            'SELECT h.*, u.name AS user_name FROM food_histories h JOIN users u ON u.id = h.changed_by WHERE h.food_id = ? ORDER BY h.id DESC',
            [$foodId]
        );
    }

    /** Riwayat perubahan terbaru seluruh makanan milik donatur. */
    public static function historyForDonor(int $donorId, int $limit = 12): array
    {
        return Database::all(
            'SELECT h.*, f.title FROM food_histories h JOIN foods f ON f.id = h.food_id WHERE f.donor_id = ? ORDER BY h.id DESC LIMIT ' . max(1, $limit),
            [$donorId]
        );
    }
}
