<?php
declare(strict_types=1);

/** Model akun pengguna & peran (tabel users, roles, user_roles). */
final class User
{
    public static function find(int $id): ?array
    {
        return Database::one(
            'SELECT u.*, l.name AS location_name FROM users u LEFT JOIN locations l ON l.id = u.location_id WHERE u.id = ?',
            [$id]
        );
    }

    public static function findByEmail(string $email): ?array
    {
        return Database::one('SELECT * FROM users WHERE LOWER(email) = LOWER(?)', [$email]);
    }

    /** @return string[] nama peran, mis. ['donor','receiver'] */
    public static function roles(int $id): array
    {
        $rows = Database::all(
            'SELECT r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? ORDER BY r.id',
            [$id]
        );
        return array_column($rows, 'name');
    }

    public static function create(array $data, array $roles): int
    {
        Database::begin();
        try {
            $userData = [
                'name' => $data['name'], 'email' => $data['email'],
                'password_hash' => $data['password_hash'],
                'phone' => $data['phone'] ?: null, 'address' => $data['address'] ?: null,
                'location_id' => $data['location_id'] ?: null, 'is_active' => 1, 'created_at' => date('Y-m-d H:i:s'),
            ];
            if (!empty($data['firebase_uid'])) {
                $userData['firebase_uid'] = $data['firebase_uid'];
            }
            $id = Database::insert('users', $userData);
            self::attachRoles($id, $roles);
            Database::commit();
            return $id;
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    public static function updateProfile(int $id, array $data): void
    {
        Database::update('users', [
            'name' => $data['name'], 'phone' => $data['phone'] ?: null,
            'address' => $data['address'] ?: null, 'location_id' => $data['location_id'] ?: null,
        ], 'id = ?', [$id]);
    }

    public static function updatePassword(int $id, string $passwordHash): void
    {
        Database::update('users', ['password_hash' => $passwordHash], 'id = ?', [$id]);
    }

    public static function linkFirebaseAccount(int $id, string $firebaseUid, string $passwordMarker): void
    {
        Database::update('users', [
            'firebase_uid' => $firebaseUid,
            'password_hash' => $passwordMarker,
        ], 'id = ?', [$id]);
    }

    /** Mengganti peran non-admin (peran admin tidak pernah diubah dari sini). */
    public static function setRoles(int $id, array $roles): void
    {
        Database::begin();
        try {
            $adminId = (int) Database::value("SELECT id FROM roles WHERE name = 'admin'");
            Database::delete('user_roles', 'user_id = ? AND role_id <> ?', [$id, $adminId]);
            self::attachRoles($id, array_diff($roles, ['admin']));
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    private static function attachRoles(int $userId, array $roles): void
    {
        foreach (array_unique($roles) as $name) {
            $roleId = Database::value('SELECT id FROM roles WHERE name = ?', [$name]);
            if ($roleId !== null) {
                Database::insert('user_roles', ['user_id' => $userId, 'role_id' => (int) $roleId]);
            }
        }
    }

    /** Daftar pengguna untuk admin, lengkap dengan peran masing-masing. */
    public static function all(string $search = ''): array
    {
        $sql = 'SELECT u.*, l.name AS location_name FROM users u LEFT JOIN locations l ON l.id = u.location_id';
        $params = [];
        if ($search !== '') {
            $sql .= ' WHERE u.name LIKE ? OR u.email LIKE ?';
            $params = ["%$search%", "%$search%"];
        }
        $users = Database::all($sql . ' ORDER BY u.id', $params);
        $roleMap = [];
        foreach (Database::all('SELECT ur.user_id, r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id ORDER BY r.id') as $row) {
            $roleMap[(int) $row['user_id']][] = $row['name'];
        }
        foreach ($users as &$u) {
            $u['roles'] = $roleMap[(int) $u['id']] ?? [];
        }
        return $users;
    }

    public static function setActive(int $id, bool $active): void
    {
        Database::update('users', ['is_active' => $active ? 1 : 0], 'id = ?', [$id]);
    }

    /** Jumlah pengguna per peran. @return array<string,int> */
    public static function countByRole(): array
    {
        $out = ['donor' => 0, 'receiver' => 0, 'volunteer' => 0, 'admin' => 0];
        foreach (Database::all('SELECT r.name, COUNT(*) AS total FROM user_roles ur JOIN roles r ON r.id = ur.role_id GROUP BY r.name') as $row) {
            $out[$row['name']] = (int) $row['total'];
        }
        return $out;
    }
}
