<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$admin = require_role('admin');

if (is_post()) {
    csrf_check();
    $action = (string) input('action');
    run_action(static fn(): string => match ($action) {
        'toggle' => AdminController::toggleUser($admin, (int) input('user_id', 0)),
        default => throw new DomainException('Aksi tidak dikenal.'),
    }, 'dashboard/admin/users.php');
}

$search = mb_substr((string) input('q', ''), 0, 60);
$users = User::all($search);

page_start('Kelola pengguna', [
    'dash' => 'admin',
    'heading' => 'Pengguna',
    'lead' => 'Semua orang dapat mendaftar dan satu akun dapat memiliki beberapa peran. Akun yang dinonaktifkan tidak dapat masuk.',
]);
?>
<form method="get" class="filters" style="grid-template-columns:1fr auto;margin-bottom:1rem" role="search">
    <div class="field"><label for="q">Cari nama atau email</label><input id="q" type="search" name="q" value="<?= e($search) ?>" maxlength="60"></div>
    <button class="btn btn-primary" type="submit">Cari</button>
</form>
<?= simple_table($users, [
    'Pengguna' => static fn(array $u): string => '<strong>' . e($u['name']) . '</strong><br><span class="muted small">' . e($u['email']) . '</span>',
    'Peran' => static fn(array $u): string => implode(' ', array_map(static fn(string $r): string => '<span class="chip">' . e(ROLE_LABELS[$r] ?? $r) . '</span>', $u['roles'])) ?: '<span class="muted">–</span>',
    'Kecamatan' => static fn(array $u): string => e($u['location_name'] ?? '–'),
    'Bergabung' => static fn(array $u): string => e(fmt_short($u['created_at'])),
    'Status' => static fn(array $u): string => (int) $u['is_active'] === 1
        ? '<span class="badge badge-good"><span aria-hidden="true">✓</span> Aktif</span>'
        : '<span class="badge badge-neutral"><span aria-hidden="true">–</span> Nonaktif</span>',
    'Aksi' => static function (array $u) use ($admin): string {
        if ((int) $u['id'] === (int) $admin['id'] || in_array('admin', $u['roles'], true)) {
            return '<span class="muted small">Tidak tersedia</span>';
        }
        $on = (int) $u['is_active'] === 1;
        return action_button('toggle', ['user_id' => $u['id']], $on ? 'Nonaktifkan' : 'Aktifkan', $on ? 'btn btn-danger btn-sm' : 'btn btn-sm',
            $on ? 'Nonaktifkan akun ' . $u['name'] . '?' : null);
    },
], 'Tidak ada pengguna yang cocok.', 'Daftar pengguna') ?>
<?php page_end();
