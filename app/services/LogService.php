<?php
declare(strict_types=1);

/**
 * LogService — pencatatan eksekusi struktur data ke tiga media:
 *   1. Web Log      : buffer di sesi, dipusatkan di dashboard monitoring admin.
 *   2. Terminal Log : error_log() (terminal `php -S` / log Apache) + file storage/logs/terminal.log.
 *   3. Database Log : tabel `execution_logs` (MySQL).
 *
 * Informasi yang dicatat: ID log, waktu, nama struktur data, jenis operasi,
 * data input, hasil eksekusi, status (SUCCESS/FAILED), dan durasi eksekusi.
 */
final class LogService
{
    private const WEB_LIMIT = 100;

    private static bool $muted = false;
    private static string $source = 'app';
    private static bool $dbBroken = false;
    private static int $seq = 0;

    /** Tandai asal log: 'lab' (Data Structure Lab) atau 'app' (fitur aplikasi). */
    public static function setSource(string $source): void
    {
        self::$source = $source;
    }

    /** Jalankan callback tanpa mencatat log (dipakai saat membangun struktur dari database). */
    public static function silently(callable $fn): mixed
    {
        $previous = self::$muted;
        self::$muted = true;
        try {
            return $fn();
        } finally {
            self::$muted = $previous;
        }
    }

    public static function log(
        string $structure,
        string $operation,
        string $input,
        string $result,
        bool $success,
        float $durationMs
    ): void {
        if (self::$muted) {
            return;
        }
        $micro = microtime(true);
        $entry = [
            'id'         => 'WEB-' . (++self::$seq),
            'time'       => date('Y-m-d H:i:s', (int) $micro) . sprintf('.%03d', (int) (($micro - floor($micro)) * 1000)),
            'structure'  => strtoupper($structure),
            'operation'  => strtoupper($operation),
            'input'      => $input,
            'result'     => $result,
            'status'     => $success ? 'SUCCESS' : 'FAILED',
            'duration'   => round($durationMs, 4),
            'source'     => self::$source,
        ];

        self::toWeb($entry);
        self::toTerminal($entry);
        self::toDatabase($entry);
    }

    /** Catatan operasi tulis ke database, mis. [DATABASE] INSERT requests SUCCESS. */
    public static function database(string $operation, string $table, bool $success = true, float $durationMs = 0.0): void
    {
        self::log('DATABASE', $operation, $table, $success ? 'Query berhasil' : 'Query gagal', $success, $durationMs);
    }

    /* ---------------------------------------------------------------- Web Log */

    private static function toWeb(array $entry): void
    {
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            return;
        }
        $_SESSION['web_log'][] = $entry;
        if (count($_SESSION['web_log']) > self::WEB_LIMIT) {
            $_SESSION['web_log'] = array_slice($_SESSION['web_log'], -self::WEB_LIMIT);
        }
    }

    /** Entri Web Log terbaru (terbaru di atas), opsional difilter per struktur data. */
    public static function recentWeb(?string $structure = null, int $limit = 12): array
    {
        $rows = array_reverse($_SESSION['web_log'] ?? []);
        if ($structure !== null) {
            $structure = strtoupper($structure);
            $rows = array_values(array_filter($rows, static fn(array $r): bool => $r['structure'] === $structure));
        }
        return array_slice($rows, 0, $limit);
    }

    public static function clearWeb(): void
    {
        $_SESSION['web_log'] = [];
    }

    /* ------------------------------------------------------------ Terminal Log */

    public static function line(array $entry): string
    {
        $text = sprintf('[%s] %s %s %s', $entry['structure'], $entry['operation'], $entry['input'], $entry['status']);
        if ($entry['status'] === 'FAILED') {
            $text .= ' - ' . $entry['result'];
        }
        return $text;
    }

    private static function toTerminal(array $entry): void
    {
        if (!self::enabled('LOG_TO_TERMINAL')) {
            return;
        }
        $line = self::line($entry) . sprintf(' (%.4f ms)', $entry['duration']);
        error_log('[ShareBite] ' . $line);

        $dir = defined('STORAGE_PATH') ? STORAGE_PATH . '/logs' : sys_get_temp_dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/terminal.log';
        if (is_file($file) && filesize($file) > 1_000_000) {
            @rename($file, $file . '.1');
        }
        @file_put_contents($file, '[' . $entry['time'] . '] ' . $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /** Baris terakhir terminal.log, terbaru di atas. */
    public static function terminalTail(int $lines = 30): array
    {
        $file = STORAGE_PATH . '/logs/terminal.log';
        if (!is_file($file)) {
            return [];
        }
        $all = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        return array_reverse(array_slice($all, -$lines));
    }

    /* ------------------------------------------------------------ Database Log */

    /** Entri yang menunggu transaksi selesai (supaya tidak hilang bila terjadi rollback). */
    private static array $pending = [];

    /**
     * Dipanggil Database setelah commit/rollback terluar.
     * Pada rollback, log "[DATABASE]" dibuang karena penulisannya dibatalkan, lalu
     * dicatat satu baris ROLLBACK; log operasi struktur data tetap disimpan.
     */
    public static function flushPending(bool $rolledBack): void
    {
        $queued = self::$pending;
        self::$pending = [];
        foreach ($queued as $entry) {
            if ($rolledBack && $entry['structure'] === 'DATABASE') {
                continue;
            }
            self::writeDatabaseRow($entry);
        }
        if ($rolledBack && $queued !== []) {
            self::database('ROLLBACK', 'transaction', false);
        }
    }

    private static function toDatabase(array $entry): void
    {
        if (self::$dbBroken || !self::enabled('LOG_TO_DATABASE')) {
            return;
        }
        if (Database::inTransaction()) {
            self::$pending[] = $entry;
            return;
        }
        self::writeDatabaseRow($entry);
    }

    private static function writeDatabaseRow(array $entry): void
    {
        if (self::$dbBroken) {
            return;
        }
        try {
            // Memakai query() langsung (bukan insert()) agar tidak memicu log berantai.
            Database::query(
                'INSERT INTO execution_logs (executed_at, structure_name, operation, input_data, result, status, duration_ms, user_id, source)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $entry['time'], $entry['structure'], $entry['operation'], $entry['input'],
                    $entry['result'], $entry['status'], $entry['duration'],
                    isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
                    $entry['source'],
                ]
            );
        } catch (Throwable $e) {
            self::$dbBroken = true; // jangan ganggu aplikasi bila log database gagal
            error_log('[ShareBite] Database log dinonaktifkan: ' . $e->getMessage());
        }
    }

    /* ------------------------------------------------------------------ Query */

    /** Log dari database untuk halaman Logs. */
    public static function fetch(?string $structure = null, ?string $status = null, int $limit = 150, ?string $source = null): array
    {
        $sql = 'SELECT * FROM execution_logs WHERE 1=1';
        $params = [];
        if ($structure) {
            $sql .= ' AND structure_name = ?';
            $params[] = strtoupper($structure);
        }
        if ($status) {
            $sql .= ' AND status = ?';
            $params[] = strtoupper($status);
        }
        if ($source !== null && in_array($source, ['lab', 'app'], true)) {
            $sql .= ' AND source = ?';
            $params[] = $source;
        }
        $sql .= ' ORDER BY id DESC LIMIT ' . max(1, min(500, $limit));
        return Database::all($sql, $params);
    }

    /** Ringkasan jumlah log per struktur data. */
    public static function summary(): array
    {
        return Database::all(
            "SELECT structure_name, COUNT(*) AS total,
                    SUM(CASE WHEN status = 'SUCCESS' THEN 1 ELSE 0 END) AS sukses,
                    SUM(CASE WHEN status = 'FAILED' THEN 1 ELSE 0 END) AS gagal,
                    AVG(duration_ms) AS rata_ms
             FROM execution_logs GROUP BY structure_name ORDER BY total DESC"
        );
    }

    public static function clearDatabase(): void
    {
        Database::query('DELETE FROM execution_logs');
        @file_put_contents(STORAGE_PATH . '/logs/terminal.log', '');
        self::clearWeb();
    }

    private static function enabled(string $constant): bool
    {
        return !defined($constant) || (bool) constant($constant);
    }
}
