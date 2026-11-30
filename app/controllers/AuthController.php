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

        $user = $email !== '' ? User::findByEmail($email) : null;
        // password_verify tetap dijalankan walau akun tidak ada agar waktu respons tidak membocorkan email terdaftar.
        $hash = $user['password_hash'] ?? '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6'; // hash tiruan yang valid
        $valid = password_verify($password, $hash) && $user !== null;

        if (!$valid) {
            $attempts[] = time();
            $_SESSION['login_fail'] = array_values($attempts);
            return ['user' => null, 'error' => 'Email atau kata sandi salah.'];
        }
        if ((int) $user['is_active'] !== 1) {
            return ['user' => null, 'error' => 'Akun Anda dinonaktifkan. Hubungi admin ShareBite.'];
        }
        unset($_SESSION['login_fail']);
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            Database::query('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
        }
        return ['user' => $user, 'error' => null];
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

        $id = User::create([
            'name' => $name, 'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'phone' => $profile['phone'], 'address' => $profile['address'], 'location_id' => $profile['location_id'],
        ], $roles);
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
        if ($row === null || !password_verify($current, $row['password_hash'])) {
            return ['Kata sandi saat ini salah.'];
        }
        if (strlen($new) < 8) {
            return ['Kata sandi baru minimal 8 karakter.'];
        }
        if ($new !== $confirm) {
            return ['Konfirmasi kata sandi baru tidak cocok.'];
        }
        Database::update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT)], 'id = ?', [(int) $user['id']]);
        return [];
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
