<?php
declare(strict_types=1);

/** Make the current PHP session cookie persistent only when the user opts in. */
final class RememberMeService
{
    private const TTL_SECONDS = 2592000; // 30 days

    public static function issue(): void
    {
        self::writeSessionCookie(time() + self::TTL_SECONDS);
    }

    /** Turn a previous persistent session back into a browser-session cookie. */
    public static function forgetCurrent(): void
    {
        self::writeSessionCookie(0);
    }

    public static function clearCookie(): void
    {
        if (!headers_sent()) {
            setcookie(session_name(), '', self::cookieOptions(time() - 3600));
        }
        unset($_COOKIE[session_name()]);
    }

    private static function writeSessionCookie(int $expires): void
    {
        if (!headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
            setcookie(session_name(), session_id(), self::cookieOptions($expires));
        }
    }

    private static function cookieOptions(int $expires): array
    {
        $params = session_get_cookie_params();
        $options = [
            'expires' => $expires,
            'path' => $params['path'] !== '' ? $params['path'] : '/',
            'secure' => (bool) $params['secure'],
            'httponly' => true,
            'samesite' => $params['samesite'] ?: 'Lax',
        ];
        if ($params['domain'] !== '') {
            $options['domain'] = $params['domain'];
        }
        return $options;
    }
}
