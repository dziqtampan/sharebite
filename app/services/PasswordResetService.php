<?php
declare(strict_types=1);

/** Password recovery using Firebase Auth, with the previous SMTP flow as a local fallback. */
final class PasswordResetService
{
    private const TOKEN_TTL_SECONDS = 1800;
    private const USER_COOLDOWN_SECONDS = 60;

    /** Always responds the same so account existence is not disclosed. */
    public static function request(string $email): void
    {
        $lastAttempt = (int) ($_SESSION['password_reset_last_attempt'] ?? 0);
        $_SESSION['password_reset_last_attempt'] = time();
        if ($lastAttempt > time() - 5) {
            return;
        }

        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $user = User::findByEmail($email);
        if ($user === null || (int) $user['is_active'] !== 1) {
            return;
        }

        if (FirebaseAuthService::enabled()) {
            self::requestWithFirebase($user);
            return;
        }
        self::requestWithMail($user);
    }

    /** Validate a legacy local token or a Firebase email action code. */
    public static function verify(string $code): ?string
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $code)) {
            return PasswordReset::isValidToken($code) ? 'legacy' : null;
        }
        if ($code === '' || !FirebaseAuthService::enabled()) {
            return null;
        }
        try {
            return FirebaseAuthService::verifyPasswordResetCode($code) ?: null;
        } catch (FirebaseAuthException $e) {
            error_log('[ShareBite] Firebase reset-code verification failed: ' . $e->firebaseCode());
            return null;
        }
    }

    /** @return string[] errors (empty = successful reset) */
    public static function reset(string $code, string $newPassword, string $confirmation): array
    {
        $errors = self::validateNewPassword($newPassword, $confirmation);
        if ($errors) {
            return $errors;
        }

        if (preg_match('/\A[a-f0-9]{64}\z/', $code)) {
            return self::resetLegacy($code, $newPassword);
        }
        if (!FirebaseAuthService::enabled()) {
            return ['Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.'];
        }

        try {
            $email = FirebaseAuthService::verifyPasswordResetCode($code);
            $user = User::findByEmail($email);
            if ($email === '' || $user === null || (int) $user['is_active'] !== 1) {
                return ['Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.'];
            }

            $confirmedEmail = FirebaseAuthService::resetPassword($code, $newPassword);
            if ($confirmedEmail === '' || strcasecmp($confirmedEmail, $email) !== 0) {
                return ['Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.'];
            }

            $firebaseUid = (string) ($user['firebase_uid'] ?? '');
            try {
                $firebaseUser = FirebaseAuthService::signIn($email, $newPassword);
                $freshUid = (string) ($firebaseUser['localId'] ?? '');
                if ($firebaseUid !== '' && $freshUid !== '' && !hash_equals($firebaseUid, $freshUid)) {
                    error_log('[ShareBite] Firebase UID mismatch during password reset.');
                    return ['Kata sandi Firebase berubah, tetapi akun ShareBite perlu bantuan admin.'];
                }
                $firebaseUid = $freshUid ?: $firebaseUid;
            } catch (FirebaseAuthException $e) {
                error_log('[ShareBite] Firebase sign-in after reset failed: ' . $e->firebaseCode());
            }

            $marker = self::passwordMarker();
            if ($firebaseUid !== '') {
                User::linkFirebaseAccount((int) $user['id'], $firebaseUid, $marker);
            } else {
                User::updatePassword((int) $user['id'], $marker);
            }
            PasswordReset::deleteForUser((int) $user['id']);
            return [];
        } catch (FirebaseAuthException $e) {
            error_log('[ShareBite] Firebase password reset failed: ' . $e->firebaseCode());
            return ['Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.'];
        }
    }

    private static function requestWithFirebase(array $user): void
    {
        $userId = (int) $user['id'];
        if (PasswordReset::requestedRecently($userId, self::USER_COOLDOWN_SECONDS)) {
            return;
        }

        $newFirebaseUser = null;
        if (empty($user['firebase_uid'])) {
            try {
                $newFirebaseUser = FirebaseAuthService::signUp(
                    (string) $user['email'],
                    FirebaseAuthService::randomPassword()
                );
            } catch (FirebaseAuthException $e) {
                if ($e->firebaseCode() !== 'EMAIL_EXISTS') {
                    error_log('[ShareBite] Firebase account provisioning failed: ' . $e->firebaseCode());
                    return;
                }
            }
        }

        try {
            FirebaseAuthService::sendPasswordReset((string) $user['email']);
            if (is_array($newFirebaseUser) && !empty($newFirebaseUser['localId'])) {
                User::linkFirebaseAccount($userId, (string) $newFirebaseUser['localId'], self::passwordMarker());
            }
            PasswordReset::deleteForUser($userId);
            PasswordReset::create(
                $userId,
                hash('sha256', random_bytes(32)),
                date('Y-m-d H:i:s', time() + self::TOKEN_TTL_SECONDS)
            );
        } catch (FirebaseAuthException $e) {
            if (is_array($newFirebaseUser) && !empty($newFirebaseUser['idToken'])) {
                try { FirebaseAuthService::deleteAccount((string) $newFirebaseUser['idToken']); } catch (Throwable) {}
            }
            error_log('[ShareBite] Firebase reset email could not be sent: ' . $e->firebaseCode());
        }
    }

    private static function requestWithMail(array $user): void
    {
        $userId = (int) $user['id'];
        if (PasswordReset::requestedRecently($userId, self::USER_COOLDOWN_SECONDS)) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        PasswordReset::deleteForUser($userId);
        PasswordReset::create(
            $userId,
            $tokenHash,
            date('Y-m-d H:i:s', time() + self::TOKEN_TTL_SECONDS)
        );

        $link = APP_URL . '/reset-password.php?token=' . rawurlencode($token);
        $body = "Kami menerima permintaan untuk mengatur ulang kata sandi ShareBite Anda.\n\n"
            . "Buka tautan berikut dalam 30 menit untuk membuat kata sandi baru:\n$link\n\n"
            . "Jika Anda tidak meminta reset kata sandi, abaikan email ini.";
        $from = filter_var(MAIL_FROM, FILTER_VALIDATE_EMAIL) ? MAIL_FROM : 'no-reply@localhost.localdomain';
        $headers = "From: ShareBite <{$from}>\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . 'X-Mailer: PHP/' . PHP_VERSION;

        if (!@mail((string) $user['email'], 'Atur ulang kata sandi ShareBite', $body, $headers)) {
            PasswordReset::deleteByTokenHash($tokenHash);
            error_log('[ShareBite] Password reset email could not be sent. Check PHP mail configuration.');
        }
    }

    private static function resetLegacy(string $token, string $newPassword): array
    {
        if (!PasswordReset::isValidToken($token)) {
            return ['Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.'];
        }
        $tokenHash = hash('sha256', $token);
        Database::begin();
        try {
            $reset = PasswordReset::findValidForUpdate($tokenHash);
            if ($reset === null) {
                Database::rollback();
                return ['Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.'];
            }
            User::updatePassword((int) $reset['user_id'], password_hash($newPassword, PASSWORD_DEFAULT));
            PasswordReset::deleteForUser((int) $reset['user_id']);
            Database::commit();
            return [];
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    private static function validateNewPassword(string $newPassword, string $confirmation): array
    {
        $errors = [];
        if (strlen($newPassword) < 8) {
            $errors[] = 'Kata sandi baru minimal 8 karakter.';
        }
        if ($newPassword !== $confirmation) {
            $errors[] = 'Konfirmasi kata sandi baru tidak cocok.';
        }
        return $errors;
    }

    private static function passwordMarker(): string
    {
        return password_hash(FirebaseAuthService::randomPassword(), PASSWORD_DEFAULT);
    }
}
