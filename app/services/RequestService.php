<?php
declare(strict_types=1);

/**
 * RequestService — alur permintaan makanan berbasis QUEUE (FIFO).
 *
 * Permintaan baru di-ENQUEUE di ekor antrean makanan; donatur selalu memproses permintaan
 * paling depan (PEEK lalu DEQUEUE) sehingga urutan sesuai waktu pengajuan. Queue dibangun ulang
 * dari tabel `queues` pada setiap permintaan (tanpa log), lalu operasi yang terjadi dicatat.
 *
 * Semua kegagalan aturan bisnis dilempar sebagai DomainException berpesan bahasa Indonesia.
 */
final class RequestService
{
    /** Queue permintaan yang masih mengantre untuk sebuah makanan (dimuat tanpa log). */
    public static function queue(int $foodId): Queue
    {
        $queue = new Queue('request');
        $rows = FoodRequest::queueItems($foodId);
        LogService::silently(static function () use ($queue, $rows): void {
            foreach ($rows as $r) {
                $queue->enqueue(self::item($r));
            }
        });
        return $queue;
    }

    private static function item(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'code' => code('REQ', (int) $r['id']), 'receiver' => $r['receiver_name'],
            'receiver_id' => (int) $r['receiver_id'], 'portions' => (int) $r['portions'], 'method' => $r['method'],
            'note' => $r['note'], 'enqueued_at' => $r['enqueued_at'], 'position' => (int) $r['position'],
        ];
    }

    /* ---------------------------------------------------------- Penerima */

    /** Mengajukan permintaan. @return int posisi dalam antrean */
    public static function submit(array $user, int $foodId, int $portions, string $method, ?int $deliveryLocationId, ?string $address, ?float $latitude, ?float $longitude, ?string $note): int
    {
        $food = Food::find($foodId);
        if ($food === null || !FoodService::isOpen($food)) {
            throw new DomainException('Makanan ini sudah tidak tersedia.');
        }
        if ((int) $food['donor_id'] === (int) $user['id']) {
            throw new DomainException('Anda tidak dapat meminta makanan yang Anda posting sendiri.');
        }
        if ($portions < 1 || $portions > min(MAX_REQUEST_PORTIONS, (int) $food['portions_available'])) {
            throw new DomainException('Jumlah porsi harus 1–' . min(MAX_REQUEST_PORTIONS, (int) $food['portions_available']) . '.');
        }
        if (!in_array($method, ['ambil_sendiri', 'antar_relawan'], true)) {
            throw new DomainException('Pilih metode pengambilan.');
        }
        if (FoodRequest::activeFor((int) $user['id'], $foodId) !== null) {
            throw new DomainException('Anda sudah memiliki permintaan aktif untuk makanan ini.');
        }
        $locationId = null;
        if ($method === 'antar_relawan') {
            if (!(int) $food['allow_delivery']) {
                throw new DomainException('Donatur ini hanya melayani pengambilan sendiri.');
            }
            $locationId = $deliveryLocationId ?: (int) ($user['location_id'] ?? 0);
            $loc = $locationId ? Location::find($locationId) : null;
            if ($loc === null || $loc['level'] !== 'kecamatan') {
                throw new DomainException('Pilih kecamatan tujuan pengantaran.');
            }
            $address = trim((string) $address) !== '' ? trim((string) $address) : (string) ($user['address'] ?? '');
            if ($latitude === null || $longitude === null || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                throw new DomainException('Cari atau pilih titik lokasi pengantaran pada peta.');
            }
        } else {
            $address = null;
        }

        $queue = self::queue($foodId);
        Database::begin();
        try {
            $requestId = FoodRequest::create([
                'food_id' => $foodId, 'receiver_id' => $user['id'], 'portions' => $portions, 'method' => $method,
                'delivery_location_id' => $locationId, 'delivery_address' => $address, 'note' => mb_substr(trim((string) $note), 0, 255),
                'delivery_latitude' => $latitude, 'delivery_longitude' => $longitude,
            ]);
            FoodRequest::enqueueRow($foodId, $requestId);
            ActivityService::record(
                (int) $user['id'], 'request_create', 'request', $requestId,
                'Mengajukan ' . $portions . ' porsi "' . $food['title'] . '"'
            );
            $queue->enqueue(self::item([
                'id' => $requestId, 'receiver_name' => $user['name'], 'receiver_id' => $user['id'], 'portions' => $portions,
                'method' => $method, 'note' => $note, 'enqueued_at' => date('Y-m-d H:i:s'), 'position' => $queue->size() + 1,
            ])); // ENQUEUE (dicatat di log)
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
        return $queue->size();
    }

    public static function cancel(array $user, int $requestId): string
    {
        $req = FoodRequest::find($requestId);
        if ($req === null || (int) $req['receiver_id'] !== (int) $user['id']) {
            throw new DomainException('Permintaan tidak ditemukan.');
        }
        if (!in_array($req['status'], ['menunggu', 'dikonfirmasi'], true)) {
            throw new DomainException('Permintaan ini tidak dapat dibatalkan lagi.');
        }
        if ($req['status'] === 'dikonfirmasi' && in_array($req['delivery_status'], ['dijemput', 'diantar', 'selesai'], true)) {
            throw new DomainException('Makanan sudah dalam perjalanan, permintaan tidak dapat dibatalkan.');
        }
        $now = date('Y-m-d H:i:s');
        Database::begin();
        try {
            FoodRequest::setStatus($requestId, 'dibatalkan', 'Dibatalkan oleh penerima');
            FoodRequest::markQueue($requestId, 'batal');
            if ($req['status'] === 'dikonfirmasi') {
                Food::adjustPortions((int) $req['food_id'], (int) $req['portions']); // porsi dikembalikan
                if ($req['delivery_id']) {
                    Database::update('deliveries', ['status' => 'batal', 'updated_at' => $now], 'id = ?', [(int) $req['delivery_id']]);
                }
            }
            ActivityService::record(
                (int) $user['id'], 'request_cancel', 'request', $requestId,
                'Membatalkan permintaan "' . $req['food_title'] . '"', ['prev_status' => $req['status']]
            );
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
        return 'Permintaan ' . code('REQ', $requestId) . ' dibatalkan.';
    }

    /** Penerima mengonfirmasi makanan sudah diterima. */
    public static function receive(array $user, int $requestId): string
    {
        $req = FoodRequest::find($requestId);
        if ($req === null || (int) $req['receiver_id'] !== (int) $user['id'] || $req['status'] !== 'dikonfirmasi') {
            throw new DomainException('Permintaan tidak dapat dikonfirmasi.');
        }
        if ($req['method'] === 'antar_relawan' && $req['delivery_status'] !== 'diantar') {
            throw new DomainException('Tunggu relawan menandai makanan sudah diantar.');
        }
        Database::begin();
        try {
            FoodRequest::setStatus($requestId, 'selesai');
            if ($req['delivery_id']) {
                Delivery::setStatus((int) $req['delivery_id'], 'selesai');
            }
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
        return 'Terima kasih! Makanan ' . code('REQ', $requestId) . ' ditandai sudah diterima.';
    }

    public static function review(array $user, int $requestId, int $rating, string $comment): void
    {
        $req = FoodRequest::find($requestId);
        if ($req === null || (int) $req['receiver_id'] !== (int) $user['id'] || $req['status'] !== 'selesai') {
            throw new DomainException('Ulasan hanya dapat diberikan untuk permintaan yang sudah selesai.');
        }
        if (Review::byRequest($requestId) !== null) {
            throw new DomainException('Anda sudah memberi ulasan untuk permintaan ini.');
        }
        if ($rating < 1 || $rating > 5) {
            throw new DomainException('Pilih penilaian 1–5 bintang.');
        }
        Review::create($requestId, (int) $req['food_id'], (int) $user['id'], (int) $req['donor_id'], $rating, mb_substr(trim($comment), 0, 500));
    }

    /* ----------------------------------------------------------- Donatur */

    /** Memproses permintaan terdepan: PEEK → DEQUEUE → konfirmasi. */
    public static function confirmNext(array $user, int $foodId): string
    {
        $food = self::ownedFood($user, $foodId);
        $queue = self::queue($foodId);
        $front = self::front($queue);
        $req = FoodRequest::find($front['id']);
        if ($req === null || $req['status'] !== 'menunggu') {
            throw new DomainException('Data antrean tidak sinkron. Muat ulang halaman.');
        }
        if (!FoodService::isOpen($food)) {
            throw new DomainException('Makanan sudah habis atau lewat batas waktu. Tolak permintaan ini.');
        }
        if ((int) $req['portions'] > (int) $food['portions_available']) {
            throw new DomainException('Porsi tersisa ' . $food['portions_available'] . ', sedangkan permintaan ' . $req['portions'] . ' porsi. Tolak permintaan ini.');
        }
        $queue->dequeue(); // DEQUEUE (dicatat di log)

        Database::begin();
        try {
            FoodRequest::markQueue((int) $req['id'], 'diproses');
            FoodRequest::setStatus((int) $req['id'], 'dikonfirmasi');
            Food::adjustPortions($foodId, -(int) $req['portions']);
            if ($req['method'] === 'antar_relawan') {
                self::openDelivery($req, $food);
            }
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
        return 'Permintaan ' . $front['code'] . ' dari ' . $req['receiver_name'] . ' dikonfirmasi'
            . ($req['method'] === 'antar_relawan' ? ' dan tugas pengantaran dibuka untuk relawan.' : '. Penerima akan mengambil sendiri.');
    }

    public static function rejectNext(array $user, int $foodId, string $reason): string
    {
        self::ownedFood($user, $foodId);
        $queue = self::queue($foodId);
        $front = self::front($queue);
        $queue->dequeue(); // DEQUEUE (dicatat di log)
        $note = trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : 'Ditolak oleh donatur';
        Database::begin();
        try {
            FoodRequest::markQueue($front['id'], 'diproses');
            FoodRequest::setStatus($front['id'], 'ditolak', $note);
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
        return 'Permintaan ' . $front['code'] . ' ditolak.';
    }

    private static function front(Queue $queue): array
    {
        try {
            return $queue->peek(); // PEEK (dicatat di log)
        } catch (StructureException) {
            throw new DomainException('Antrean kosong.');
        }
    }

    private static function ownedFood(array $user, int $foodId): array
    {
        $food = Food::find($foodId);
        if ($food === null || (int) $food['donor_id'] !== (int) $user['id']) {
            throw new DomainException('Makanan tidak ditemukan atau bukan milik Anda.');
        }
        return $food;
    }

    /** Membuka tugas pengantaran dengan rute terpendek (Dijkstra); memakai baris lama bila permintaan pernah dibatalkan. */
    private static function openDelivery(array $req, array $food): void
    {
        $dropoff = (int) ($req['delivery_location_id'] ?: $req['receiver_location_id']);
        $pickup = (int) $food['location_id'];
        $route = RouteService::route($pickup, $dropoff);
        $existing = Delivery::byRequest((int) $req['id']);
        if ($existing === null) {
            Delivery::create((int) $req['id'], $pickup, $dropoff, ['path' => $route['names'], 'distance' => $route['distance']]);
            return;
        }
        Database::update('deliveries', [
            'volunteer_id' => null, 'pickup_location_id' => $pickup, 'dropoff_location_id' => $dropoff,
            'route_path' => json_encode($route['names']), 'distance_km' => $route['distance'],
            'status' => 'menunggu', 'assigned_at' => null, 'delivered_at' => null, 'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $existing['id']]);
    }
}
