<?php
declare(strict_types=1);

/** Statistik donasi dan distribusi untuk landing page, dashboard, dan laporan admin. */
final class StatsService
{
    private const SHARED = "('dikonfirmasi','selesai')";

    public static function platform(): array
    {
        Food::expireOverdue();
        $roles = User::countByRole();
        return [
            'foods'           => (int) Database::value("SELECT COUNT(*) FROM foods WHERE status <> 'dihapus'"),
            'open_now'        => (int) Database::value("SELECT COUNT(*) FROM foods WHERE status = 'tersedia' AND portions_available > 0 AND pickup_deadline > ?", [date('Y-m-d H:i:s')]),
            'portions_posted' => (int) Database::value("SELECT COALESCE(SUM(portions_total), 0) FROM foods WHERE status <> 'dihapus'"),
            'portions_shared' => (int) Database::value('SELECT COALESCE(SUM(portions), 0) FROM requests WHERE status IN ' . self::SHARED),
            'requests_done'   => (int) Database::value("SELECT COUNT(*) FROM requests WHERE status = 'selesai'"),
            'deliveries_done' => (int) Database::value("SELECT COUNT(*) FROM deliveries WHERE status IN ('diantar','selesai')"),
            'donors'          => $roles['donor'],
            'receivers'       => $roles['receiver'],
            'volunteers'      => $roles['volunteer'],
        ];
    }

    public static function admin(): array
    {
        return self::platform() + [
            'users'              => (int) Database::value('SELECT COUNT(*) FROM users'),
            'deliveries_waiting' => (int) Database::value("SELECT COUNT(*) FROM deliveries WHERE status = 'menunggu'"),
            'requests_waiting'   => (int) Database::value("SELECT COUNT(*) FROM requests WHERE status = 'menunggu'"),
        ];
    }

    public static function donor(int $id): array
    {
        $rating = Review::summaryForDonor($id);
        return [
            'foods'           => (int) Database::value("SELECT COUNT(*) FROM foods WHERE donor_id = ? AND status <> 'dihapus'", [$id]),
            'open'            => (int) Database::value("SELECT COUNT(*) FROM foods WHERE donor_id = ? AND status = 'tersedia' AND portions_available > 0 AND pickup_deadline > ?", [$id, date('Y-m-d H:i:s')]),
            'portions_posted' => (int) Database::value("SELECT COALESCE(SUM(portions_total), 0) FROM foods WHERE donor_id = ? AND status <> 'dihapus'", [$id]),
            'portions_shared' => (int) Database::value('SELECT COALESCE(SUM(r.portions), 0) FROM requests r JOIN foods f ON f.id = r.food_id WHERE f.donor_id = ? AND r.status IN ' . self::SHARED, [$id]),
            'waiting'         => (int) Database::value("SELECT COUNT(*) FROM requests r JOIN foods f ON f.id = r.food_id WHERE f.donor_id = ? AND r.status = 'menunggu'", [$id]),
            'rating'          => $rating['avg'],
            'rating_count'    => $rating['count'],
        ];
    }

    public static function receiver(int $id): array
    {
        return [
            'total'     => (int) Database::value('SELECT COUNT(*) FROM requests WHERE receiver_id = ?', [$id]),
            'waiting'   => (int) Database::value("SELECT COUNT(*) FROM requests WHERE receiver_id = ? AND status = 'menunggu'", [$id]),
            'active'    => (int) Database::value("SELECT COUNT(*) FROM requests WHERE receiver_id = ? AND status = 'dikonfirmasi'", [$id]),
            'completed' => (int) Database::value("SELECT COUNT(*) FROM requests WHERE receiver_id = ? AND status = 'selesai'", [$id]),
            'portions'  => (int) Database::value("SELECT COALESCE(SUM(portions), 0) FROM requests WHERE receiver_id = ? AND status = 'selesai'", [$id]),
        ];
    }

    public static function volunteer(int $id): array
    {
        return [
            'active' => (int) Database::value("SELECT COUNT(*) FROM deliveries WHERE volunteer_id = ? AND status IN ('ditugaskan','dijemput')", [$id]),
            'done'   => (int) Database::value("SELECT COUNT(*) FROM deliveries WHERE volunteer_id = ? AND status IN ('diantar','selesai')", [$id]),
            'km'     => round((float) Database::value("SELECT COALESCE(SUM(distance_km), 0) FROM deliveries WHERE volunteer_id = ? AND status IN ('diantar','selesai')", [$id]), 1),
            'open'   => (int) Database::value("SELECT COUNT(*) FROM deliveries WHERE status = 'menunggu'"),
        ];
    }

    /* --------------------------------------------------------------- Grafik */

    /** Porsi tersalurkan per kategori utama (subkategori digabung ke induk teratasnya). */
    public static function sharedByCategory(int $limit = 6): array
    {
        $parent = [];
        $name = [];
        foreach (Category::all() as $c) {
            $parent[(int) $c['id']] = $c['parent_id'] === null ? null : (int) $c['parent_id'];
            $name[(int) $c['id']] = $c['name'];
        }
        $totals = [];
        $rows = Database::all(
            'SELECT f.category_id, SUM(r.portions) AS total FROM requests r JOIN foods f ON f.id = r.food_id
             WHERE r.status IN ' . self::SHARED . ' GROUP BY f.category_id'
        );
        foreach ($rows as $row) {
            $id = (int) $row['category_id'];
            while (($parent[$id] ?? null) !== null) {
                $id = $parent[$id];
            }
            $totals[$id] = ($totals[$id] ?? 0) + (int) $row['total'];
        }
        arsort($totals);
        $out = [];
        foreach (array_slice($totals, 0, $limit, true) as $id => $total) {
            $out[] = ['label' => $name[$id] ?? '?', 'value' => $total];
        }
        return $out;
    }

    /** Porsi tersalurkan per hari selama N hari terakhir. */
    public static function sharedByDay(int $days = 7): array
    {
        $since = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
        $map = [];
        foreach (Database::all(
            'SELECT DATE(updated_at) AS d, SUM(portions) AS total FROM requests WHERE status IN ' . self::SHARED . ' AND updated_at >= ? GROUP BY DATE(updated_at)',
            [$since]
        ) as $row) {
            $map[(string) $row['d']] = (int) $row['total'];
        }
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $t = strtotime("-$i days");
            $out[] = ['label' => date('j', $t) . ' ' . MONTHS_ID[(int) date('n', $t)], 'value' => $map[date('Y-m-d', $t)] ?? 0];
        }
        return $out;
    }

    /** Porsi tersalurkan per wilayah (berdasarkan lokasi makanan). */
    public static function sharedByRegion(): array
    {
        return Database::all(
            'SELECT w.name AS label, SUM(r.portions) AS value
             FROM requests r JOIN foods f ON f.id = r.food_id
             JOIN locations k ON k.id = f.location_id JOIN locations w ON w.id = k.parent_id
             WHERE r.status IN ' . self::SHARED . ' GROUP BY w.id, w.name ORDER BY value DESC'
        );
    }

    public static function topDonors(int $limit = 5): array
    {
        return Database::all(
            'SELECT u.name AS label, SUM(r.portions) AS value
             FROM requests r JOIN foods f ON f.id = r.food_id JOIN users u ON u.id = f.donor_id
             WHERE r.status IN ' . self::SHARED . ' GROUP BY u.id, u.name ORDER BY value DESC LIMIT ' . max(1, $limit)
        );
    }
}
