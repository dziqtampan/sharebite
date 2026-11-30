<?php
declare(strict_types=1);

/**
 * Trait pencatat operasi struktur data.
 *
 * Setiap operasi (push, enqueue, insert, bfs, ...) dibungkus oleh track() sehingga
 * durasi eksekusi diukur dan hasilnya otomatis dikirim ke LogService, yang mencatat
 * ke tiga media sekaligus: Web Log, Terminal Log, dan Database Log.
 */
trait Loggable
{
    /**
     * @param callable():mixed             $action    isi operasi yang sebenarnya
     * @param (callable(mixed):string)|null $inputFrom membentuk teks input log dari hasil operasi
     *                                                (berguna untuk POP/DEQUEUE yang baru tahu datanya setelah dijalankan)
     * @param (callable(mixed):string)|null $describe  membentuk teks hasil eksekusi untuk log
     */
    protected static function track(
        string $structure,
        string $operation,
        string $input,
        callable $action,
        ?callable $inputFrom = null,
        ?callable $describe = null
    ): mixed {
        $start = hrtime(true);
        try {
            $result = $action();
        } catch (StructureException $e) {
            LogService::log($structure, $operation, $input, $e->getMessage(), false, (hrtime(true) - $start) / 1e6);
            throw $e;
        }
        if ($inputFrom !== null) {
            $input = $inputFrom($result);
        }
        $text = $describe !== null ? $describe($result) : self::summarize($result);
        LogService::log($structure, $operation, $input, $text, true, (hrtime(true) - $start) / 1e6);
        return $result;
    }

    /** Kode tampilan sebuah item untuk log, mis. ACT-001 / REQ-007 / FOOD-004. */
    protected static function codeOf(array $item): string
    {
        return (string) ($item['code'] ?? $item['id'] ?? '?');
    }

    private static function summarize(mixed $value): string
    {
        $text = is_string($value)
            ? $value
            : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        return mb_strlen($text) > 180 ? mb_substr($text, 0, 177) . '...' : $text;
    }
}
