<?php
declare(strict_types=1);

/**
 * Pembungkus PDO (MySQL). Semua query memakai prepared statement.
 *
 * - Operasi tulis lewat insert()/update()/delete()/exec() otomatis dicatat sebagai
 *   "[DATABASE] INSERT <tabel> SUCCESS" pada sistem logging.
 * - Transaksi mendukung nesting: hanya begin/commit terluar yang benar-benar dieksekusi.
 * - Log yang dihasilkan di dalam transaksi ditahan dulu dan baru ditulis ke tabel
 *   execution_logs setelah transaksi selesai, supaya tidak ikut hilang saat rollback.
 *
 * Catatan: jangan mengikat nilai LIMIT/OFFSET lewat execute([...]) — sisipkan sebagai integer.
 */
final class Database
{
    private static ?PDO $pdo = null;
    private static int $depth = 0;

    /** Tabel yang tidak dicatat ke log agar tidak berulang tanpa akhir. */
    private const UNLOGGED_TABLES = ['execution_logs'];

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        try {
            if (DB_DSN !== '') {
                self::$pdo = new PDO(DB_DSN, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                if (str_starts_with(DB_DSN, 'sqlite:')) {
                    self::$pdo->exec('PRAGMA foreign_keys = ON');
                }
            } else {
                $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
                self::$pdo = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                self::$pdo->exec("SET time_zone = '+07:00'");
            }
        } catch (PDOException $e) {
            self::$pdo = null;
            self::fail($e);
        }
        return self::$pdo;
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $v = self::query($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** INSERT; mengembalikan ID baris baru. */
    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', $cols), implode(', ', array_fill(0, count($cols), '?')));
        $start = hrtime(true);
        try {
            self::query($sql, array_values($data));
        } catch (PDOException $e) {
            self::note('INSERT', $table, false, $start);
            throw $e;
        }
        self::note('INSERT', $table, true, $start);
        return (int) self::pdo()->lastInsertId();
    }

    /** UPDATE; mengembalikan jumlah baris terpengaruh. */
    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        $set = implode(', ', array_map(static fn(string $c): string => "$c = ?", array_keys($data)));
        $start = hrtime(true);
        try {
            $count = self::query("UPDATE $table SET $set WHERE $where", [...array_values($data), ...$params])->rowCount();
        } catch (PDOException $e) {
            self::note('UPDATE', $table, false, $start);
            throw $e;
        }
        self::note('UPDATE', $table, true, $start);
        return $count;
    }

    public static function delete(string $table, string $where, array $params = []): int
    {
        $start = hrtime(true);
        try {
            $count = self::query("DELETE FROM $table WHERE $where", $params)->rowCount();
        } catch (PDOException $e) {
            self::note('DELETE', $table, false, $start);
            throw $e;
        }
        self::note('DELETE', $table, true, $start);
        return $count;
    }

    /**
     * SQL tulis mentah (mis. "UPDATE foods SET portions_available = portions_available - ?").
     * Jenis operasi & tabel dibaca dari kalimat SQL untuk dicatat ke log.
     */
    public static function exec(string $sql, array $params = []): int
    {
        $isWrite = (bool) preg_match('/^\s*(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\s+`?([a-z_]+)`?/i', $sql, $m);
        $start = hrtime(true);
        try {
            $count = self::query($sql, $params)->rowCount();
        } catch (PDOException $e) {
            if ($isWrite) {
                self::note(self::verb($m[1]), $m[2], false, $start);
            }
            throw $e;
        }
        if ($isWrite) {
            self::note(self::verb($m[1]), $m[2], true, $start);
        }
        return $count;
    }

    /** "IN (?, ?, ?)" untuk daftar nilai; minimal satu placeholder agar SQL tetap valid. */
    public static function inList(array $values): string
    {
        return implode(',', array_fill(0, max(1, count($values)), '?'));
    }

    /* ------------------------------------------------------------- Transaksi */

    public static function inTransaction(): bool
    {
        return self::$depth > 0;
    }

    public static function begin(): void
    {
        if (self::$depth === 0) {
            self::pdo()->beginTransaction();
        }
        self::$depth++;
    }

    public static function commit(): void
    {
        if (self::$depth === 0) {
            return;
        }
        self::$depth--;
        if (self::$depth === 0) {
            self::pdo()->commit();
            LogService::flushPending(false);
        }
    }

    /** Rollback membatalkan seluruh transaksi (termasuk yang membungkusnya). */
    public static function rollback(): void
    {
        if (self::$depth === 0) {
            return;
        }
        self::$depth = 0;
        if (self::$pdo !== null && self::$pdo->inTransaction()) {
            self::$pdo->rollBack();
        }
        LogService::flushPending(true);
    }

    /* -------------------------------------------------------------- Internal */

    private static function verb(string $raw): string
    {
        return strtoupper(strtok(trim($raw), " \t\n") ?: $raw);
    }

    private static function note(string $op, string $table, bool $ok, int $start): void
    {
        if (!in_array($table, self::UNLOGGED_TABLES, true)) {
            LogService::database($op, $table, $ok, (hrtime(true) - $start) / 1e6);
        }
    }

    private static function fail(PDOException $e): never
    {
        if (PHP_SAPI === 'cli') {
            throw new RuntimeException('Koneksi database gagal: ' . $e->getMessage(), 0, $e);
        }
        http_response_code(500);
        $detail = defined('APP_DEBUG') && APP_DEBUG ? htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') : '';
        echo '<!DOCTYPE html><html lang="id"><meta charset="utf-8"><title>Database belum siap</title>'
            . '<body style="font-family:system-ui,sans-serif;max-width:640px;margin:12vh auto;padding:0 1.5rem;line-height:1.6">'
            . '<h1>Database ShareBite belum siap</h1>'
            . '<p>Pastikan <strong>MySQL</strong> di XAMPP sudah berjalan, lalu impor <code>database/sharebite.sql</code> lewat phpMyAdmin.</p>'
            . '<p>Pengaturan koneksi ada di <code>app/config/config.php</code> (bawaan: user <code>root</code>, tanpa password).</p>'
            . ($detail !== '' ? "<pre style=\"background:#f3f3f3;padding:1rem;overflow:auto\">$detail</pre>" : '')
            . '</body></html>';
        exit;
    }
}
