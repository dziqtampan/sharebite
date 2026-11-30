<?php
declare(strict_types=1);

/** Aktivitas yang tidak lagi dapat dibatalkan (status data sudah berubah). */
final class UndoException extends RuntimeException
{
}

/**
 * ActivityService — Riwayat aktivitas & fitur UNDO berbasis STACK.
 *
 * Setiap perubahan yang dapat dibatalkan (posting / ubah / hapus makanan, ajukan / batalkan
 * permintaan) disimpan ke tabel `activity_logs`, lalu di-PUSH ke Stack milik pengguna.
 * Tombol "Batalkan aktivitas terakhir" melakukan PEEK + POP pada puncak stack dan
 * mengembalikan data ke kondisi sebelumnya.
 *
 * Stack dibangun ulang dari database pada setiap permintaan (tanpa log); hanya operasi
 * Push/Pop/Peek yang benar-benar terjadi yang dicatat.
 */
final class ActivityService
{
    public static function record(
        int $userId,
        string $action,
        string $entityType,
        ?int $entityId,
        string $description,
        ?array $payload = null,
        bool $undoable = true
    ): int {
        $id = Database::insert('activity_logs', [
            'user_id' => $userId, 'action' => $action, 'entity_type' => $entityType, 'entity_id' => $entityId,
            'description' => mb_substr($description, 0, 255),
            'payload' => $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null,
            'is_undoable' => $undoable ? 1 : 0, 'is_undone' => 0, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        if ($undoable) {
            // PUSH tercatat di log; isi stack sebelumnya dimuat tanpa log.
            self::stack($userId, $id)->push(self::item(['id' => $id, 'description' => $description, 'action' => $action]));
        }
        return $id;
    }

    /** Stack aktivitas pengguna (dasar → puncak = lama → baru), dimuat tanpa log. */
    public static function stack(int $userId, ?int $exceptId = null): Stack
    {
        $sql = 'SELECT id, action, description FROM activity_logs WHERE user_id = ? AND is_undoable = 1 AND is_undone = 0'
            . ($exceptId !== null ? ' AND id <> ' . (int) $exceptId : '') . ' ORDER BY id';
        $rows = Database::all($sql, [$userId]);
        $stack = new Stack('activity');
        LogService::silently(static function () use ($stack, $rows): void {
            foreach ($rows as $row) {
                $stack->push(self::item($row));
            }
        });
        return $stack;
    }

    private static function item(array $row): array
    {
        return ['id' => (int) $row['id'], 'code' => code('ACT', (int) $row['id']), 'label' => $row['description'], 'action' => $row['action'] ?? null];
    }

    /** Riwayat aktivitas lengkap (termasuk yang sudah dibatalkan) untuk tampilan. */
    public static function history(int $userId, int $limit = 15): array
    {
        return Database::all(
            'SELECT * FROM activity_logs WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit),
            [$userId]
        );
    }

    /**
     * Membatalkan aktivitas terakhir.
     * @return string pesan keberhasilan
     * @throws DomainException bila tidak ada aktivitas atau aktivitas tidak dapat dibatalkan lagi
     */
    public static function undo(int $userId): string
    {
        $stack = self::stack($userId);
        try {
            $top = $stack->peek();
        } catch (StructureException) {
            throw new DomainException('Belum ada aktivitas yang dapat dibatalkan.');
        }
        $row = Database::one('SELECT * FROM activity_logs WHERE id = ?', [$top['id']]);
        $stack->pop();

        Database::begin();
        try {
            $message = self::revert($row ?? [], $userId);
            Database::update('activity_logs', ['is_undone' => 1], 'id = ?', [(int) $top['id']]);
            Database::commit();
            return $message;
        } catch (UndoException $e) {
            Database::rollback();
            Database::update('activity_logs', ['is_undoable' => 0], 'id = ?', [(int) $top['id']]);
            throw new DomainException('Tidak dapat dibatalkan: ' . $e->getMessage() . ' Aktivitas dikeluarkan dari tumpukan.');
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    private static function revert(array $row, int $userId): string
    {
        $payload = $row['payload'] ? (json_decode((string) $row['payload'], true) ?: []) : [];
        $entityId = (int) ($row['entity_id'] ?? 0);
        $now = date('Y-m-d H:i:s');

        switch ($row['action'] ?? '') {
            case 'food_create':
                $food = Food::find($entityId);
                if (!$food || $food['status'] === 'dihapus') {
                    throw new UndoException('makanan sudah tidak ada.');
                }
                if ((int) Database::value("SELECT COUNT(*) FROM requests WHERE food_id = ? AND status IN ('dikonfirmasi','selesai')", [$entityId]) > 0) {
                    throw new UndoException('makanan sudah memiliki permintaan yang dikonfirmasi.');
                }
                FoodService::cancelWaiting($entityId, 'Posting dibatalkan oleh donatur');
                Food::setStatus($entityId, 'dihapus');
                Food::recordHistory($entityId, $userId, 'undo_buat', Food::snapshot($food), null);
                return 'Posting "' . $food['title'] . '" dibatalkan.';

            case 'food_update':
                $food = Food::find($entityId);
                if (!$food || $food['status'] === 'dihapus') {
                    throw new UndoException('makanan sudah tidak ada.');
                }
                $before = $payload['before'] ?? [];
                $after = $payload['after'] ?? [];
                unset($before['status']);
                // Porsi hanya dipulihkan bila belum berubah oleh permintaan yang dikonfirmasi.
                if ((int) $food['portions_total'] !== (int) ($after['portions_total'] ?? -1)
                    || (int) $food['portions_available'] !== (int) ($after['portions_available'] ?? -1)) {
                    unset($before['portions_total'], $before['portions_available']);
                }
                Food::update($entityId, $before);
                Food::recordHistory($entityId, $userId, 'undo_ubah', Food::snapshot($food), $before);
                return 'Perubahan pada "' . $food['title'] . '" dikembalikan.';

            case 'food_delete':
                $food = Food::find($entityId);
                if (!$food || $food['status'] !== 'dihapus') {
                    throw new UndoException('makanan tidak dalam status dihapus.');
                }
                Food::setStatus($entityId, (string) ($payload['prev_status'] ?? 'tersedia'));
                foreach ($payload['cancelled'] ?? [] as $rid) {
                    $r = FoodRequest::find((int) $rid);
                    if ($r && $r['status'] === 'dibatalkan') {
                        self::reopenRequest((int) $rid, $now);
                    }
                }
                Food::recordHistory($entityId, $userId, 'undo_hapus', null, Food::snapshot($food));
                return 'Makanan "' . $food['title'] . '" dipulihkan beserta antreannya.';

            case 'request_create':
                $req = FoodRequest::find($entityId);
                if (!$req || $req['status'] !== 'menunggu') {
                    throw new UndoException('permintaan sudah diproses donatur.');
                }
                FoodRequest::setStatus($entityId, 'dibatalkan', 'Dibatalkan oleh penerima');
                FoodRequest::markQueue($entityId, 'batal');
                return 'Permintaan "' . $req['food_title'] . '" dibatalkan.';

            case 'request_cancel':
                $req = FoodRequest::find($entityId);
                if (!$req || $req['status'] !== 'dibatalkan') {
                    throw new UndoException('permintaan tidak dalam status dibatalkan.');
                }
                $food = Food::find((int) $req['food_id']);
                if (!$food || !FoodService::isOpen($food)) {
                    throw new UndoException('makanan sudah tidak tersedia.');
                }
                self::reopenRequest($entityId, $now);
                return 'Permintaan "' . $req['food_title'] . '" dikembalikan ke antrean pada posisi semula.';
        }
        throw new UndoException('jenis aktivitas tidak dikenal.');
    }

    /** Mengembalikan permintaan ke antrean; nomor urut lama dipertahankan sehingga posisinya tidak berubah. */
    private static function reopenRequest(int $requestId, string $now): void
    {
        Database::update('requests', ['status' => 'menunggu', 'decision_note' => null, 'updated_at' => $now], 'id = ?', [$requestId]);
        Database::update('queues', ['status' => 'antre', 'dequeued_at' => null], 'request_id = ?', [$requestId]);
    }
}
