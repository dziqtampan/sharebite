<?php
declare(strict_types=1);

/**
 * AuthController — pendaftaran, masuk, profil, dan peran pengguna.
 *
 * Aturan akun (sesuai rancangan): semua orang dapat mendaftar, satu akun dapat memiliki
 * beberapa peran (donatur / penerima / relawan), dan peran admin hanya dibuat lewat database.
 */
final class AuthController
{
    public const SELF_ROLES = ['donor', 'receiver', 'volunteer'];
    private const MAX_ATTEMPTS = 5;
    private const WINDOW_SECONDS = 600;

    /**
     * @return array{user:?array,error:?string}
     */
    public static function login(string $email, string $password): array
    {
        $attempts = array_filter($_SESSION['login_fail'] ?? [], static fn(int $t): bool => $t > time() - self::WINDOW_SECONDS);
        if (count($attempts) >= self::MAX_ATTEMPTS) {
            return ['user' => null, 'error' => 'Terlalu banyak percobaan masuk. Coba lagi beberapa menit lagi.'];
        }

        $email = mb_strtolower(trim($email));
        $user = $email !== '' ? User::findByEmail($email) : null;
        if (!FirebaseAuthService::enabled()) {
            return self::legacyLogin($user, $password, $attempts);
        }
        if ($user === null) {
            password_verify($password, '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6');
            return self::failedLogin($attempts);
        }
        if ((int) $user['is_active'] !== 1) {
            return ['user' => null, 'error' => 'Akun Anda dinonaktifkan. Hubungi admin ShareBite.'];
        }

        try {
            $firebaseUser = FirebaseAuthService::signIn($email, $password);
            if (!empty($user['firebase_uid']) && !hash_equals((string) $user['firebase_uid'], (string) ($firebaseUser['localId'] ?? ''))) {
                error_log('[ShareBite] Firebase UID mismatch during login.');
                return ['user' => null, 'error' => 'Akun tidak dapat diverifikasi. Hubungi admin ShareBite.'];
            }
            if (empty($user['firebase_uid'])) {
                $user = self::linkFirebaseUser($user, (string) ($firebaseUser['localId'] ?? ''));
            }
            unset($_SESSION['login_fail']);
            return ['user' => $user, 'error' => null];
        } catch (FirebaseAuthException $e) {
            if (!FirebaseAuthService::isCredentialError($e)) {
                error_log('[ShareBite] Firebase login failed: ' . $e->firebaseCode());
                return ['user' => null, 'error' => 'Layanan login sedang tidak tersedia. Coba lagi nanti.'];
            }
        }

        // Migrasi bertahap: akun MySQL lama bisa masuk sekali dengan sandi lamanya.
        if (empty($user['firebase_uid']) && password_verify($password, (string) $user['password_hash'])) {
            try {
                $firebaseUser = FirebaseAuthService::signUp($email, $password);
                $user = self::linkFirebaseUser($user, (string) ($firebaseUser['localId'] ?? ''));
                unset($_SESSION['login_fail']);
                return ['user' => $user, 'error' => null];
            } catch (FirebaseAuthException $e) {
                if ($e->firebaseCode() === 'EMAIL_EXISTS') {
                    error_log('[ShareBite] Legacy account matches an existing Firebase email; password reset is required.');
                    return ['user' => null, 'error' => 'Akun sedang dipindahkan. Gunakan Lupa Kata Sandi untuk membuat sandi baru.'];
                }
                error_log('[ShareBite] Firebase account migration failed: ' . $e->firebaseCode());
                return ['user' => null, 'error' => 'Layanan login sedang tidak tersedia. Coba lagi nanti.'];
            }
        }

        return self::failedLogin($attempts);
    }

    /**
     * @param array<string,mixed> $in
     * @return array{id:?int,errors:string[]}
     */
    public static function register(array $in): array
    {
        $errors = [];
        $name = trim((string) ($in['name'] ?? ''));
        $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
        $password = (string) ($in['password'] ?? '');
        $roles = array_values(array_intersect(self::SELF_ROLES, (array) ($in['roles'] ?? [])));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors[] = 'Nama harus 2–100 karakter.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            $errors[] = 'Format email tidak valid.';
        } elseif (User::findByEmail($email) !== null) {
            $errors[] = 'Email sudah terdaftar. Silakan masuk.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Kata sandi minimal 8 karakter.';
        } elseif ($password !== (string) ($in['password_confirm'] ?? '')) {
            $errors[] = 'Konfirmasi kata sandi tidak cocok.';
        }
        if (!$roles) {
            $errors[] = 'Pilih minimal satu peran (donatur, penerima, atau relawan).';
        }
        $profile = self::profileData($in, $errors);
        if ($errors) {
            return ['id' => null, 'errors' => $errors];
        }

        $firebaseUser = null;
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if (FirebaseAuthService::enabled()) {
            try {
                $firebaseUser = FirebaseAuthService::signUp($email, $password);
                $passwordHash = self::passwordMarker();
            } catch (FirebaseAuthException $e) {
                error_log('[ShareBite] Firebase registration failed: ' . $e->firebaseCode());
                $errors[] = $e->firebaseCode() === 'EMAIL_EXISTS'
                    ? 'Email sudah terdaftar. Silakan masuk atau gunakan Lupa Kata Sandi.'
                    : 'Pendaftaran sedang tidak dapat terhubung ke layanan akun. Coba lagi nanti.';
                return ['id' => null, 'errors' => $errors];
            }
        }

        try {
            $id = User::create([
                'name' => $name, 'email' => $email,
                'firebase_uid' => $firebaseUser['localId'] ?? null,
                'password_hash' => $passwordHash,
                'phone' => $profile['phone'], 'address' => $profile['address'], 'location_id' => $profile['location_id'],
            ], $roles);
        } catch (Throwable $e) {
            if (is_array($firebaseUser) && !empty($firebaseUser['idToken'])) {
                try { FirebaseAuthService::deleteAccount((string) $firebaseUser['idToken']); } catch (Throwable) {}
            }
            throw $e;
        }
        return ['id' => $id, 'errors' => []];
    }

    /** @return string[] daftar kesalahan (kosong = berhasil) */
    public static function updateProfile(array $user, array $in): array
    {
        $errors = [];
        $name = trim((string) ($in['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors[] = 'Nama harus 2–100 karakter.';
        }
        $profile = self::profileData($in, $errors);

        $isAdmin = in_array('admin', $user['roles'], true);
        $roles = array_values(array_intersect(self::SELF_ROLES, (array) ($in['roles'] ?? [])));
        if (!$isAdmin && !$roles) {
            $errors[] = 'Akun harus memiliki minimal satu peran.';
        }
        if ($errors) {
            return $errors;
        }
        User::updateProfile((int) $user['id'], ['name' => $name] + $profile);
        if (!$isAdmin) {
            User::setRoles((int) $user['id'], $roles);
        } else {
            $current = array_intersect($user['roles'], self::SELF_ROLES);
            if (array_diff($roles, $current) || array_diff($current, $roles)) {
                User::setRoles((int) $user['id'], $roles); // admin tetap terjaga oleh User::setRoles
            }
        }
        return [];
    }

    /** @return string[] */
    public static function changePassword(array $user, string $current, string $new, string $confirm): array
    {
        $row = User::find((int) $user['id']);
        if ($row === null) { return ['Akun tidak ditemukan.']; }
        if (strlen($new) < 8) {
            return ['Kata sandi baru minimal 8 karakter.'];
        }
        if ($new !== $confirm) {
            return ['Konfirmasi kata sandi baru tidak cocok.'];
        }
        if (FirebaseAuthService::enabled()) {
            try {
                FirebaseAuthService::changePassword((string) $row['email'], $current, $new);
            } catch (FirebaseAuthException $e) {
                if (FirebaseAuthService::isCredentialError($e)) {
                    return ['Kata sandi saat ini salah.'];
                }
                error_log('[ShareBite] Firebase password update failed: ' . $e->firebaseCode());
                return ['Kata sandi belum dapat diubah. Coba lagi nanti.'];
            }
            User::updatePassword((int) $user['id'], self::passwordMarker());
            PasswordReset::deleteForUser((int) $user['id']);
            return [];
        }
        if (!password_verify($current, (string) $row['password_hash'])) {
            return ['Kata sandi saat ini salah.'];
        }
        Database::begin();
        try {
            User::updatePassword((int) $user['id'], password_hash($new, PASSWORD_DEFAULT));
            PasswordReset::deleteForUser((int) $user['id']);
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
        return [];
    }

    private static function legacyLogin(?array $user, string $password, array $attempts): array
    {
        $hash = $user['password_hash'] ?? '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6';
        $valid = password_verify($password, (string) $hash) && $user !== null;
        if (!$valid) { return self::failedLogin($attempts); }
        if ((int) $user['is_active'] !== 1) {
            return ['user' => null, 'error' => 'Akun Anda dinonaktifkan. Hubungi admin ShareBite.'];
        }
        unset($_SESSION['login_fail']);
        if (password_needs_rehash((string) $hash, PASSWORD_DEFAULT)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            User::updatePassword((int) $user['id'], (string) $hash);
            $user['password_hash'] = $hash;
        }
        return ['user' => $user, 'error' => null];
    }

    private static function failedLogin(array $attempts): array
    {
        $attempts[] = time();
        $_SESSION['login_fail'] = array_values($attempts);
        return ['user' => null, 'error' => 'Email atau kata sandi salah.'];
    }

    private static function linkFirebaseUser(array $user, string $firebaseUid): array
    {
        if ($firebaseUid === '') {
            throw new FirebaseAuthException('MISSING_FIREBASE_UID');
        }
        $marker = self::passwordMarker();
        User::linkFirebaseAccount((int) $user['id'], $firebaseUid, $marker);
        $user['firebase_uid'] = $firebaseUid;
        $user['password_hash'] = $marker;
        return $user;
    }

    private static function passwordMarker(): string
    {
        return password_hash(FirebaseAuthService::randomPassword(), PASSWORD_DEFAULT);
    }

    /** Bagian profil yang sama pada pendaftaran dan ubah profil. */
    private static function profileData(array $in, array &$errors): array
    {
        $phone = trim((string) ($in['phone'] ?? ''));
        $address = trim((string) ($in['address'] ?? ''));
        $locationId = (int) ($in['location_id'] ?? 0);
        if ($phone !== '' && !preg_match('/^[0-9+()\-\s]{6,30}$/', $phone)) {
            $errors[] = 'Nomor telepon hanya boleh berisi angka, spasi, +, -, dan tanda kurung.';
        }
        if (mb_strlen($address) > 255) {
            $errors[] = 'Alamat maksimal 255 karakter.';
        }
        $loc = $locationId > 0 ? Location::find($locationId) : null;
        if ($loc === null || $loc['level'] !== 'kecamatan') {
            $errors[] = 'Pilih kecamatan tempat Anda berada.';
        }
        return ['phone' => $phone ?: null, 'address' => $address ?: null, 'location_id' => $loc ? $locationId : null];
    }
}
