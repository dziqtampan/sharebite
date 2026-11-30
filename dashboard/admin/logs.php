<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$admin = require_role('admin');

if (is_post()) {
    csrf_check();
    if (input('action') === 'clear_execution_logs') {
        LogService::clearDatabase();
        flash('success', 'Log eksekusi dan terminal berhasil dikosongkan.');
    }
    redirect('dashboard/admin/logs.php?tab=execution');
}

$activities = Database::all(
    'SELECT a.*, u.name AS user_name FROM activity_logs a JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 100'
);
$summary = LogService::summary();
$structures = ['STACK', 'QUEUE', 'LINKED LIST', 'RECURSIVE', 'TREE', 'GRAPH', 'DATABASE'];
$fStructure = in_array(strtoupper((string) input('structure', '')), $structures, true) ? strtoupper((string) input('structure')) : null;
$fStatus = in_array(strtoupper((string) input('status', '')), ['SUCCESS', 'FAILED'], true) ? strtoupper((string) input('status')) : null;
$fSource = in_array((string) input('source', ''), ['lab', 'app'], true) ? (string) input('source') : null;
$recent = LogService::fetch($fStructure, $fStatus, 150, $fSource);

page_start('Monitoring aktivitas', [
    'dash' => 'admin',
    'heading' => 'Aktivitas & log sistem',
    'lead' => 'Aktivitas pengguna dan seluruh operasi Data Structure Lab dipusatkan di halaman ini.',
]);
?>
<section class="card">
    <div class="card-head"><h2>Ringkasan eksekusi struktur data</h2></div>
    <?= simple_table($summary, [
        'Struktur data' => static fn(array $r): string => '<strong>' . e($r['structure_name']) . '</strong>',
        'Total' => static fn(array $r): string => (string) (int) $r['total'],
        'Berhasil' => static fn(array $r): string => (string) (int) $r['sukses'],
        'Gagal' => static fn(array $r): string => (string) (int) $r['gagal'],
        'Rata-rata durasi' => static fn(array $r): string => e(number_format((float) $r['rata_ms'], 4, ',', '.')) . ' ms',
    ], 'Belum ada eksekusi tercatat.', 'Ringkasan eksekusi struktur data') ?>
    <div class="card-head" style="margin-top:1.25rem">
        <h3>Riwayat operasi terbaru</h3>
        <form method="post" class="inline-form" data-confirm="Kosongkan semua log eksekusi dan terminal?">
            <?= csrf_field() ?><input type="hidden" name="action" value="clear_execution_logs">
            <button class="btn btn-danger btn-sm" type="submit">Kosongkan log</button>
        </form>
    </div>
    <form method="get" class="filters admin-log-filters" role="search" aria-label="Saring log eksekusi">
        <div class="field"><label for="log-source">Asal</label><select id="log-source" name="source">
            <option value="">Semua log</option><option value="lab"<?= $fSource === 'lab' ? ' selected' : '' ?>>Data Structure Lab</option><option value="app"<?= $fSource === 'app' ? ' selected' : '' ?>>Aktivitas aplikasi</option>
        </select></div>
        <div class="field"><label for="log-structure">Struktur</label><select id="log-structure" name="structure"><option value="">Semua struktur</option>
            <?php foreach ($structures as $structure): ?><option value="<?= e($structure) ?>"<?= $fStructure === $structure ? ' selected' : '' ?>><?= e($structure) ?></option><?php endforeach; ?>
        </select></div>
        <div class="field"><label for="log-status">Status</label><select id="log-status" name="status"><option value="">Semua status</option><option value="SUCCESS"<?= $fStatus === 'SUCCESS' ? ' selected' : '' ?>>Berhasil</option><option value="FAILED"<?= $fStatus === 'FAILED' ? ' selected' : '' ?>>Gagal</option></select></div>
        <button class="btn btn-primary" type="submit">Terapkan</button>
        <?php if ($fSource || $fStructure || $fStatus): ?><a class="btn" href="<?= e(url('dashboard/admin/logs.php')) ?>">Reset</a><?php endif; ?>
    </form>
    <?= simple_table($recent, [
        'Waktu' => static fn(array $r): string => '<span class="small">' . e(substr((string) $r['executed_at'], 0, 19)) . '</span>',
        'Asal' => static fn(array $r): string => e($r['source'] === 'lab' ? 'Data Structure Lab' : 'Aplikasi'),
        'Struktur' => static fn(array $r): string => '<strong>' . e($r['structure_name']) . '</strong>',
        'Operasi' => static fn(array $r): string => e($r['operation']),
        'Input' => static fn(array $r): string => '<span class="small">' . e($r['input_data']) . '</span>',
        'Hasil' => static fn(array $r): string => '<span class="small">' . e($r['result']) . '</span>',
        'Status' => static fn(array $r): string => $r['status'] === 'SUCCESS' ? '<span class="badge badge-good">Berhasil</span>' : '<span class="badge badge-bad">Gagal</span>',
        'Durasi' => static fn(array $r): string => e(number_format((float) $r['duration_ms'], 3, ',', '.')) . ' ms',
    ], 'Belum ada log untuk filter ini.', 'Log eksekusi Data Structure Lab dan aplikasi') ?>
    <p class="muted small">Log tidak lagi ditampilkan di halaman modul Lab. Data tetap tersimpan dan dapat dipantau di sini. Maksimal 150 baris ditampilkan.</p>
</section>

<section class="card" style="margin-top:1.5rem">
    <h2>Aktivitas pengguna (100 terbaru)</h2>
    <?= simple_table($activities, [
        'Waktu' => static fn(array $a): string => '<span class="small">' . e(fmt_datetime($a['created_at'])) . '</span>',
        'Pengguna' => static fn(array $a): string => e($a['user_name']),
        'Aktivitas' => static fn(array $a): string => e($a['description']) . '<br><span class="muted small">' . e($a['action']) . ' · ' . e($a['entity_type']) . ($a['entity_id'] ? ' #' . (int) $a['entity_id'] : '') . '</span>',
        'Status Undo' => static fn(array $a): string => activity_state_badge($a),
    ], 'Belum ada aktivitas.', 'Aktivitas pengguna terbaru') ?>
</section>
<?php page_end();
