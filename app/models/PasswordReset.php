<?php
declare(strict_types=1);

/** Token sekali pakai untuk pemulihan kata sandi. */
final class PasswordReset
{
    public static function requestedRecently(int $userId, int $seconds): bool
    {
        $since = date('Y-m-d H:i:s', time() - $seconds);
        return Database::value(
            'SELECT id FROM password_resets WHERE user_id = ? AND created_at >= ? LIMIT 1',
            [$userId, $since]
        ) !== null;
    }

    public static function create(int $userId, string $tokenHash, string $expiresAt): int
    {
        return Database::insert('password_resets', [
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function deleteForUser(int $userId): void
    {
        Database::delete('password_resets', 'user_id = ?', [$userId]);
    }

    public static function deleteByTokenHash(string $tokenHash): void
    {
        Database::delete('password_resets', 'token_hash = ?', [$tokenHash]);
    }

    public static function findValidForUpdate(string $tokenHash): ?array
    {
        return Database::one(
            'SELECT id, user_id FROM password_resets WHERE token_hash = ? AND expires_at > ? LIMIT 1 FOR UPDATE',
            [$tokenHash, date('Y-m-d H:i:s')]
        );
    }

    public static function isValidToken(string $token): bool
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return false;
        }
        return Database::value(
            'SELECT id FROM password_resets WHERE token_hash = ? AND expires_at > ? LIMIT 1',
            [hash('sha256', $token), date('Y-m-d H:i:s')]
        ) !== null;
    }
}
