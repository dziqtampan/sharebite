<?php
declare(strict_types=1);

/**
 * LabKit — kerangka bersama Data Structure Lab.
 *
 *  - Setiap modul menyimpan struktur datanya di SESI pengunjung (sandbox), sehingga eksperimen
 *    di Lab tidak mengubah data aplikasi yang sebenarnya.
 *  - Pola POST → proses → redirect → GET (PRG): hasil operasi disimpan sementara di sesi
 *    lalu ditampilkan sekali pada halaman yang sama.
 *  - Setiap operasi tetap dicatat oleh LogService ke Web, Terminal, dan Database Log.
 */
final class LabKit
{
    /** Awali setiap halaman Lab: tandai log sebagai berasal dari Lab. */
    public static function boot(): void
    {
        LogService::setSource('lab');
    }

    /** Ambil objek struktur data sandbox dari sesi; dibuat (tanpa log) bila belum ada. */
    public static function get(string $module, callable $default): object
    {
        if (!isset($_SESSION['lab'][$module]) || !is_object($_SESSION['lab'][$module])) {
            $_SESSION['lab'][$module] = LogService::silently($default);
        }
        return $_SESSION['lab'][$module];
    }

    public static function put(string $module, object $structure): void
    {
        $_SESSION['lab'][$module] = $structure;
    }

    /** Nomor urut otomatis per modul (tidak dipakai ulang walau elemen sudah dihapus). */
    public static function nextId(string $module): int
    {
        $_SESSION['lab_seq'][$module] = ($_SESSION['lab_seq'][$module] ?? 0) + 1;
        return $_SESSION['lab_seq'][$module];
    }

    public static function seedSequence(string $module, int $value): void
    {
        $_SESSION['lab_seq'][$module] = $value;
    }

    /**
     * Jalankan operasi dan ubah hasilnya menjadi ['ok','title','detail','viz'].
     * Kegagalan terstruktur (underflow, ID ganda, input salah) menjadi hasil "gagal" yang ramah.
     *
     * @param callable():array{title?:string,detail?:string,viz?:array} $fn
     */
    public static function attempt(callable $fn): array
    {
        try {
            $r = $fn();
            return ['ok' => true, 'title' => $r['title'] ?? 'Berhasil', 'detail' => $r['detail'] ?? '', 'viz' => $r['viz'] ?? [], 'extra' => $r['extra'] ?? null];
        } catch (StructureException | DomainException $e) {
            return ['ok' => false, 'title' => 'Operasi gagal', 'detail' => $e->getMessage(), 'viz' => [], 'extra' => null];
        } catch (Throwable $e) {
            error_log('[ShareBite Lab] ' . $e::class . ': ' . $e->getMessage());
            return ['ok' => false, 'title' => 'Terjadi kesalahan', 'detail' => 'Operasi tidak dapat diselesaikan. Periksa kembali masukan Anda.', 'viz' => [], 'extra' => null];
        }
    }

    /** Simpan hasil untuk ditampilkan sekali, lalu kembali ke halaman yang sama (PRG). */
    public static function finish(string $module, array $result): never
    {
        $_SESSION['lab_result'][$module] = $result;
        header('Location: ' . strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?'));
        exit;
    }

    public static function result(string $module): ?array
    {
        $r = $_SESSION['lab_result'][$module] ?? null;
        unset($_SESSION['lab_result'][$module]);
        return $r;
    }

    /** Teks ringkas sebuah elemen untuk ditampilkan: "ACT-001 Posting roti". */
    public static function label(mixed $item): string
    {
        if (!is_array($item)) {
            return (string) $item;
        }
        $head = (string) ($item['code'] ?? $item['id'] ?? '');
        $text = (string) ($item['label'] ?? $item['title'] ?? $item['name'] ?? $item['receiver'] ?? '');
        $s = trim($head . ' ' . $text);
        return $s !== '' ? $s : (string) json_encode($item, JSON_UNESCAPED_UNICODE);
    }

    /* ------------------------------------------------------------ komponen HTML */

    public static function resultCard(?array $r): string
    {
        if ($r === null) {
            return '<div class="result" role="status"><h3>Belum ada eksekusi</h3><p>Jalankan salah satu operasi di bawah untuk melihat hasil dan perubahan strukturnya.</p></div>';
        }
        return '<div class="result ' . ($r['ok'] ? 'is-ok' : 'is-fail') . '" role="' . ($r['ok'] ? 'status' : 'alert') . '"><h3><span aria-hidden="true">' . ($r['ok'] ? '✓' : '✕') . '</span> '
            . e($r['title']) . '</h3><p>' . e($r['detail']) . '</p></div>';
    }

    /** Web Log: entri terbaru untuk satu struktur data. */
    public static function logPanel(string $structure): string
    {
        // Pencatatan tetap berjalan; tampilan log dipusatkan di dashboard admin.
        return '';
    }

    public static function complexityCard(array $cx): string
    {
        return '<section class="card"><h2>Kompleksitas waktu &amp; ruang</h2>' . complexity_table($cx) . '</section>';
    }

    /** Catatan "dipakai di ShareBite". @param string[] $lines HTML aman */
    public static function about(string $title, array $lines): string
    {
        return '<section class="card"><h2>' . e($title) . '</h2><ul class="plain-list">'
            . implode('', array_map(static fn(string $l): string => '<li>' . $l . '</li>', $lines)) . '</ul></section>';
    }

    /** Pembuka form operasi; $op kosong bila operasi ditentukan tombol (name="op"). */
    public static function form(string $op = '', string $title = '', string $class = ''): string
    {
        return '<form method="post" action="' . e(strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?')) . '" class="op-form ' . e($class) . '">'
            . csrf_field() . ($op !== '' ? '<input type="hidden" name="op" value="' . e($op) . '">' : '')
            . ($title !== '' ? '<h3>' . e($title) . '</h3>' : '');
    }
}
