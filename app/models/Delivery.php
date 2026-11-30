<?php
declare(strict_types=1);

/** Model pengantaran oleh relawan (tabel deliveries). */
final class Delivery
{
    private const SELECT = 'SELECT d.*, r.portions, r.receiver_id, r.delivery_address, r.status AS request_status, r.method,
                                   r.delivery_latitude, r.delivery_longitude,
                                   f.title AS food_title, f.pickup_address, f.latitude AS pickup_latitude, f.longitude AS pickup_longitude,
                                   f.donor_id, f.donor_pays_delivery,
                                   ud.name AS donor_name, ud.phone AS donor_phone,
                                   ur.name AS receiver_name, ur.phone AS receiver_phone,
                                   pl.name AS pickup_name, dl.name AS dropoff_name, uv.name AS volunteer_name
                            FROM deliveries d
                            JOIN requests r ON r.id = d.request_id
                            JOIN foods f ON f.id = r.food_id
                            JOIN users ud ON ud.id = f.donor_id
                            JOIN users ur ON ur.id = r.receiver_id
                            JOIN locations pl ON pl.id = d.pickup_location_id
                            JOIN locations dl ON dl.id = d.dropoff_location_id
                            LEFT JOIN users uv ON uv.id = d.volunteer_id';

    public static function find(int $id): ?array
    {
        return Database::one(self::SELECT . ' WHERE d.id = ?', [$id]);
    }

    public static function byRequest(int $requestId): ?array
    {
        return Database::one(self::SELECT . ' WHERE d.request_id = ?', [$requestId]);
    }

    /** Tugas yang menunggu relawan. */
    public static function available(): array
    {
        return Database::all(self::SELECT . " WHERE d.status = 'menunggu' ORDER BY d.created_at, d.id");
    }

    public static function byVolunteer(int $volunteerId): array
    {
        return Database::all(self::SELECT . ' WHERE d.volunteer_id = ? ORDER BY d.id DESC', [$volunteerId]);
    }

    public static function create(int $requestId, int $pickupLocationId, int $dropoffLocationId, ?array $route): int
    {
        $now = date('Y-m-d H:i:s');
        return Database::insert('deliveries', [
            'request_id' => $requestId, 'pickup_location_id' => $pickupLocationId, 'dropoff_location_id' => $dropoffLocationId,
            'route_path' => $route ? json_encode($route['path']) : null, 'distance_km' => $route['distance'] ?? null,
            'fee_amount' => DeliveryService::feeForRoute($pickupLocationId, $dropoffLocationId),
            'status' => 'menunggu', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /** Relawan mengambil tugas; UPDATE bersyarat menjamin hanya satu relawan yang berhasil. */
    public static function assign(int $id, int $volunteerId, int $feeAmount): bool
    {
        $now = date('Y-m-d H:i:s');
        return Database::update(
            'deliveries',
            ['volunteer_id' => $volunteerId, 'fee_amount' => $feeAmount, 'status' => 'ditugaskan', 'assigned_at' => $now, 'updated_at' => $now],
            "id = ? AND status = 'menunggu'",
            [$id]
        ) === 1;
    }

    public static function setStatus(int $id, string $status): void
    {
        $data = ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')];
        if ($status === 'diantar') {
            $data['delivered_at'] = date('Y-m-d H:i:s');
        }
        Database::update('deliveries', $data, 'id = ?', [$id]);
    }
}
