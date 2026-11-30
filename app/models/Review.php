<?php
declare(strict_types=1);

/** Model penilaian & ulasan penerima terhadap donatur (tabel reviews). */
final class Review
{
    public static function create(int $requestId, int $foodId, int $reviewerId, int $donorId, int $rating, ?string $comment): int
    {
        return Database::insert('reviews', [
            'request_id' => $requestId, 'food_id' => $foodId, 'reviewer_id' => $reviewerId, 'donor_id' => $donorId,
            'rating' => $rating, 'comment' => $comment ?: null, 'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function byRequest(int $requestId): ?array
    {
        return Database::one('SELECT * FROM reviews WHERE request_id = ?', [$requestId]);
    }

    /** Ulasan untuk donatur, terbaru dahulu. */
    public static function forDonor(int $donorId, int $limit = 8): array
    {
        return Database::all(
            'SELECT rv.*, u.name AS reviewer_name, f.title AS food_title
             FROM reviews rv JOIN users u ON u.id = rv.reviewer_id JOIN foods f ON f.id = rv.food_id
             WHERE rv.donor_id = ? ORDER BY rv.id DESC LIMIT ' . max(1, $limit),
            [$donorId]
        );
    }

    /** @return array{avg:?float,count:int} */
    public static function summaryForDonor(int $donorId): array
    {
        $row = Database::one('SELECT AVG(rating) AS avg_rating, COUNT(*) AS total FROM reviews WHERE donor_id = ?', [$donorId]);
        return ['avg' => $row && $row['total'] > 0 ? round((float) $row['avg_rating'], 1) : null, 'count' => (int) ($row['total'] ?? 0)];
    }
}
