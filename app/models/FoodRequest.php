<?php
declare(strict_types=1);

/**
 * Model permintaan makanan (tabel requests) dan antreannya (tabel queues).
 * Baris antrean berstatus 'antre' dibaca menjadi struktur Queue oleh RequestController.
 */
final class FoodRequest
{
    private const SELECT = 'SELECT r.*, f.title AS food_title, f.donor_id, f.location_id AS food_location_id, f.portions_available,
                                   f.status AS food_status, f.pickup_address, f.latitude AS pickup_latitude, f.longitude AS pickup_longitude,
                                   f.pickup_deadline, f.photo, f.donor_pays_delivery, c.icon AS category_icon,
                                   ud.name AS donor_name, ud.phone AS donor_phone,
                                   ur.name AS receiver_name, ur.phone AS receiver_phone, ur.location_id AS receiver_location_id,
                                   fl.name AS food_location_name, dl.name AS delivery_location_name,
                                   d.id AS delivery_id, d.status AS delivery_status, d.volunteer_id, uv.name AS volunteer_name,
                                   d.distance_km, d.route_path, d.fee_amount
                            FROM requests r
                            JOIN foods f ON f.id = r.food_id
                            JOIN categories c ON c.id = f.category_id
                            JOIN users ud ON ud.id = f.donor_id
                            JOIN users ur ON ur.id = r.receiver_id
                            JOIN locations fl ON fl.id = f.location_id
                            LEFT JOIN locations dl ON dl.id = r.delivery_location_id
                            LEFT JOIN deliveries d ON d.request_id = r.id
                            LEFT JOIN users uv ON uv.id = d.volunteer_id';

    public static function find(int $id): ?array
    {
        return Database::one(self::SELECT . ' WHERE r.id = ?', [$id]);
    }

    public static function byReceiver(int $receiverId): array
    {
        return Database::all(self::SELECT . ' WHERE r.receiver_id = ? ORDER BY r.id DESC', [$receiverId]);
    }

    public static function byDonor(int $donorId, int $limit = 100): array
    {
        return Database::all(self::SELECT . ' WHERE f.donor_id = ? ORDER BY r.id DESC LIMIT ' . max(1, $limit), [$donorId]);
    }

    /** Permintaan aktif milik penerima pada makanan tertentu (mencegah permintaan ganda). */
    public static function activeFor(int $receiverId, int $foodId): ?array
    {
        return Database::one(
            "SELECT * FROM requests WHERE receiver_id = ? AND food_id = ? AND status IN ('menunggu','dikonfirmasi')",
            [$receiverId, $foodId]
        );
    }

    public static function create(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        return Database::insert('requests', [
            'food_id' => $data['food_id'], 'receiver_id' => $data['receiver_id'], 'portions' => $data['portions'],
            'method' => $data['method'], 'delivery_location_id' => $data['delivery_location_id'] ?: null,
            'delivery_address' => $data['delivery_address'] ?: null,
            'delivery_latitude' => $data['delivery_latitude'] ?: null,
            'delivery_longitude' => $data['delivery_longitude'] ?: null,
            'note' => $data['note'] ?: null,
            'status' => 'menunggu', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public static function setStatus(int $id, string $status, ?string $note = null): void
    {
        $data = ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')];
        if ($note !== null) {
            $data['decision_note'] = $note;
        }
        Database::update('requests', $data, 'id = ?', [$id]);
    }

    /* ----------------------------------------------------------- antrean */

    /** Menyimpan permintaan ke ekor antrean makanan (nomor urut = urutan masuk). */
    public static function enqueueRow(int $foodId, int $requestId): int
    {
        $position = (int) Database::value('SELECT COALESCE(MAX(position), 0) + 1 FROM queues WHERE food_id = ?', [$foodId]);
        return Database::insert('queues', [
            'food_id' => $foodId, 'request_id' => $requestId, 'position' => $position,
            'status' => 'antre', 'enqueued_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Permintaan yang masih mengantre untuk sebuah makanan, urut waktu pengajuan. */
    public static function queueItems(int $foodId): array
    {
        return Database::all(
            "SELECT q.id AS queue_id, q.position, q.enqueued_at, r.id, r.portions, r.method, r.note, r.receiver_id, u.name AS receiver_name
             FROM queues q JOIN requests r ON r.id = q.request_id JOIN users u ON u.id = r.receiver_id
             WHERE q.food_id = ? AND q.status = 'antre' ORDER BY q.enqueued_at, q.id",
            [$foodId]
        );
    }

    public static function markQueue(int $requestId, string $status): void
    {
        Database::update('queues', ['status' => $status, 'dequeued_at' => date('Y-m-d H:i:s')], 'request_id = ?', [$requestId]);
    }

    /** Makanan donatur yang memiliki antrean aktif, beserta jumlah antrean. */
    public static function foodsWithQueue(int $donorId): array
    {
        return Database::all(
            "SELECT f.id, COUNT(q.id) AS waiting FROM foods f JOIN queues q ON q.food_id = f.id AND q.status = 'antre'
             WHERE f.donor_id = ? GROUP BY f.id",
            [$donorId]
        );
    }
}
