<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

LabKit::boot();

if (is_post()) {
    csrf_check();
    unset($_SESSION['lab'], $_SESSION['lab_seq'], $_SESSION['lab_result']);
    flash('success', 'Semua sandbox Lab dikembalikan ke kondisi awal.');
    redirect('data-structure-lab/index.php');
}

$modules = [
    ['stack.php', '🥞', 'Stack Visualizer', 'LIFO. Riwayat aktivitas dan fitur Undo.', ['Push', 'Pop', 'Peek', 'Display']],
    ['queue.php', '🚶', 'Queue Visualizer', 'FIFO. Antrean permintaan makanan.', ['Enqueue', 'Dequeue', 'Peek', 'Display']],
    ['linked-list.php', '🔗', 'Linked List Visualizer', 'Daftar makanan yang dinamis.', ['Insert', 'Delete', 'Search', 'Traverse']],
    ['recursive.php', '🔁', 'Recursive Execution', 'Penelusuran kategori dan subkategori.', ['Recursive Traversal']],
    ['tree.php', '🌳', 'Tree Visualizer', 'Hierarki kategori makanan dan wilayah Surabaya.', ['Insert', 'Delete', 'Search', 'Traversal']],
    ['graph.php', '🗺️', 'Graph Visualizer', 'Hubungan lokasi dan rute distribusi.', ['Add Vertex', 'Add Edge', 'BFS', 'DFS', 'Dijkstra']],
];

page_start('Data Structure Lab', [
    'lab' => 'home',
    'heading' => 'Data Structure Lab',
    'lead' => 'Laboratorium interaktif untuk mencoba enam struktur data yang menggerakkan ShareBite. Lihat strukturnya berubah, baca hasilnya, dan telusuri log eksekusinya.',
]);
?>
<div class="grid grid-3">
    <?php foreach ($modules as [$file, $icon, $title, $desc, $ops]): ?>
        <a class="card module-card" href="<?= e(url('data-structure-lab/' . $file)) ?>">
            <span aria-hidden="true" style="font-size:1.8rem"><?= $icon ?></span>
            <h2 style="margin:0;font-size:1.1rem"><?= e($title) ?></h2>
            <p class="muted small" style="margin:0"><?= e($desc) ?></p>
            <span class="op-tags"><?php foreach ($ops as $op): ?><span><?= e($op) ?></span><?php endforeach; ?></span>
        </a>
    <?php endforeach; ?>
</div>

<section class="card" style="margin-top:1.5rem">
    <h2>Cara kerja Lab</h2>
    <ul class="plain-list">
        <li><strong>Sandbox per sesi.</strong> Data yang Anda coba di Lab disimpan di sesi browser dan tidak mengubah data aplikasi yang sebenarnya.</li>
        <li><strong>Implementasi nyata.</strong> Struktur data ditulis eksplisit dengan PHP di <code>app/structures/</code>, tanpa mengandalkan operasi database.</li>
        <li><strong>Log dikelola admin.</strong> Operasi Lab tetap tercatat dan bisa dipantau admin di menu Monitoring aktivitas.</li>
        <li><strong>Operasi gagal pun dicatat.</strong> Coba Pop pada stack kosong; admin dapat melihat hasil FAILED di log eksekusi.</li>
    </ul>
    <div class="actions">
        <form method="post" class="inline-form" data-confirm="Kembalikan semua sandbox Lab ke kondisi awal?">
            <?= csrf_field() ?>
            <button class="btn btn-sm" type="submit">Reset semua sandbox</button>
        </form>
    </div>
</section>
<?php page_end();
