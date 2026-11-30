<?php
declare(strict_types=1);

/**
 * DeliveryService — tugas pengantaran relawan.
 * Rute dihitung dengan Dijkstra pada Graph lokasi (RouteService).
 */
final class DeliveryService
{
    /** Tugas yang menunggu relawan, diurutkan dari yang terdekat dengan lokasi relawan. */
    public static function board(array $user): array
    {
        $tasks = Delivery::available();
        $dist = !empty($user['location_id']) ? RouteService::distancesFrom((int) $user['location_id']) : [];
        foreach ($tasks as &$t) {
            $t['distance_to_pickup'] = $dist[(int) $t['pickup_location_id']] ?? null;
            $t['fee_amount'] = self::feeForRoute((int) $t['pickup_location_id'], (int) $t['dropoff_location_id']);
        }
        unset($t);
        usort($tasks, static fn(array $a, array $b): int => ($a['distance_to_pickup'] ?? 9999) <=> ($b['distance_to_pickup'] ?? 9999));
        return $tasks;
    }

    public static function accept(array $user, int $deliveryId): string
    {
        $d = Delivery::find($deliveryId);
        if ($d === null || $d['status'] !== 'menunggu') {
            throw new DomainException('Tugas sudah diambil relawan lain atau tidak tersedia.');
        }
        if ((int) $d['donor_id'] === (int) $user['id'] || (int) $d['receiver_id'] === (int) $user['id']) {
            throw new DomainException('Anda tidak dapat mengantar permintaan Anda sendiri.');
        }
        $feeAmount = self::feeForRoute((int) $d['pickup_location_id'], (int) $d['dropoff_location_id']);
        if (!Delivery::assign($deliveryId, (int) $user['id'], $feeAmount)) {
            throw new DomainException('Tugas baru saja diambil relawan lain.');
        }
        return 'Tugas pengantaran "' . $d['food_title'] . '" menjadi tanggung jawab Anda dengan ongkir Rp' . number_format($feeAmount, 0, ',', '.') . '.';
    }

    /** Rp7.000 untuk 2 km pertama, Rp1.200 untuk setiap kilometer tambahan. */
    public static function feeForRoute(int $pickupLocationId, int $dropoffLocationId): int
    {
        $route = RouteService::route($pickupLocationId, $dropoffLocationId);
        $distanceKm = (float) ($route['distance'] ?? 0);
        $roundedDistance = (int) ceil(max(0, $distanceKm));
        $extraKm = max(0, $roundedDistance - 2);
        $fee = 7000 + ($extraKm * 1200);
        return (int) max(0, round($fee / 500) * 500);
    }

    /** Memajukan status: ditugaskan → dijemput → diantar. */
    public static function advance(array $user, int $deliveryId): string
    {
        $d = Delivery::find($deliveryId);
        if ($d === null || (int) $d['volunteer_id'] !== (int) $user['id']) {
            throw new DomainException('Tugas tidak ditemukan.');
        }
        $next = ['ditugaskan' => 'dijemput', 'dijemput' => 'diantar'][$d['status']] ?? null;
        if ($next === null) {
            throw new DomainException('Status tugas ini tidak dapat diubah lagi.');
        }
        Delivery::setStatus($deliveryId, $next);
        return $next === 'dijemput'
            ? 'Makanan ditandai sudah dijemput dari donatur.'
            : 'Makanan ditandai sudah diantar. Menunggu konfirmasi penerima.';
    }

    /** Rute relawan → donatur → penerima untuk satu tugas. */
    public static function route(array $delivery, array $user): array
    {
        return RouteService::fullRoute(
            !empty($user['location_id']) ? (int) $user['location_id'] : null,
            (int) $delivery['pickup_location_id'],
            (int) $delivery['dropoff_location_id']
        );
    }
}
