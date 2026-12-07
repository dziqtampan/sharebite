<?php
declare(strict_types=1);

/** Firebase Authentication REST API; no SMTP account is needed for reset emails. */
final class FirebaseAuthService
{
    public static function enabled(): bool
    {
        return defined('FIREBASE_API_KEY') && is_string(FIREBASE_API_KEY) && trim(FIREBASE_API_KEY) !== '';
    }

    public static function signUp(string $email, string $password): array
    {
        return self::post('accounts:signUp', [
            'email' => $email,
            'password' => $password,
            'returnSecureToken' => true,
        ]);
    }

    public static function signIn(string $email, string $password): array
    {
        return self::post('accounts:signInWithPassword', [
            'email' => $email,
            'password' => $password,
            'returnSecureToken' => true,
        ]);
    }

    public static function sendPasswordReset(string $email): void
    {
        self::post('accounts:sendOobCode', [
            'requestType' => 'PASSWORD_RESET',
            'email' => $email,
            'continueUrl' => APP_URL . '/login.php?password_reset=1',
        ]);
    }

    public static function verifyPasswordResetCode(string $code): string
    {
        $response = self::post('accounts:resetPassword', ['oobCode' => $code]);
        return mb_strtolower(trim((string) ($response['email'] ?? '')));
    }

    public static function resetPassword(string $code, string $newPassword): string
    {
        $response = self::post('accounts:resetPassword', [
            'oobCode' => $code,
            'newPassword' => $newPassword,
        ]);
        return mb_strtolower(trim((string) ($response['email'] ?? '')));
    }

    public static function changePassword(string $email, string $currentPassword, string $newPassword): array
    {
        $session = self::signIn($email, $currentPassword);
        return self::post('accounts:update', [
            'idToken' => (string) ($session['idToken'] ?? ''),
            'password' => $newPassword,
            'returnSecureToken' => true,
        ]);
    }

    public static function deleteAccount(string $idToken): void
    {
        self::post('accounts:delete', ['idToken' => $idToken]);
    }

    public static function isCredentialError(FirebaseAuthException $e): bool
    {
        return in_array($e->firebaseCode(), ['INVALID_LOGIN_CREDENTIALS', 'EMAIL_NOT_FOUND', 'INVALID_PASSWORD'], true);
    }

    public static function randomPassword(): string
    {
        return bin2hex(random_bytes(24));
    }

    private static function post(string $method, array $payload): array
    {
        if (!self::enabled()) {
            throw new FirebaseAuthException('FIREBASE_NOT_CONFIGURED');
        }

        $url = 'https://identitytoolkit.googleapis.com/v1/' . $method . '?key=' . rawurlencode(FIREBASE_API_KEY);
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($json)) {
            throw new FirebaseAuthException('REQUEST_ENCODING_FAILED');
        }

        $status = 0;
        if (function_exists('curl_init')) {
            $handle = curl_init($url);
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Firebase-Locale: id'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 7,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $raw = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $curlError = curl_error($handle);
            curl_close($handle);
            if (!is_string($raw)) {
                throw new FirebaseAuthException('NETWORK_ERROR', $curlError !== '' ? $curlError : 'Firebase request failed.');
            }
        } else {
            $context = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nX-Firebase-Locale: id\r\n",
                'content' => $json,
                'timeout' => 20,
                'ignore_errors' => true,
            ]]);
            $raw = @file_get_contents($url, false, $context);
            $responseHeaders = $http_response_header ?? [];
            if (isset($responseHeaders[0]) && preg_match('/\s([0-9]{3})\s/', $responseHeaders[0], $matches)) {
                $status = (int) $matches[1];
            }
            if (!is_string($raw)) {
                throw new FirebaseAuthException('NETWORK_ERROR', 'Tidak dapat terhubung ke Firebase Authentication.');
            }
        }

        $response = json_decode($raw, true);
        if (!is_array($response)) {
            throw new FirebaseAuthException('INVALID_RESPONSE');
        }
        if ($status < 200 || $status >= 300) {
            $message = (string) ($response['error']['message'] ?? 'FIREBASE_REQUEST_FAILED');
            $code = strtoupper(trim(explode(':', $message, 2)[0]));
            throw new FirebaseAuthException($code, $message);
        }
        return $response;
    }
}
