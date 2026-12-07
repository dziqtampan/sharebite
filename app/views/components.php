<?php
declare(strict_types=1);

/* =====================================================================
 *  Komponen tampilan yang dipakai berulang di banyak halaman
 * ===================================================================== */

/** Jalankan aksi POST: pesan sukses/gagal ditampilkan lewat flash, lalu kembali ke halaman asal. */
function run_action(callable $fn, string $fallback): never
{
    try {
        $message = $fn();
        if (is_string($message) && $message !== '') {
            flash('success', $message);
        }
    } catch (DomainException $e) {
        flash('error', $e->getMessage());
    }
    back_to($fallback);
}

/** <option> kecamatan, dikelompokkan per wilayah (optgroup). */
function kecamatan_options(int|string|null $selected = null, string $placeholder = ''): string
{
    $tree = LogService::silently(static fn(): Tree => Location::tree());
    $html = $placeholder !== '' ? '<option value="">' . e($placeholder) . '</option>' : '';
    $open = false;
    foreach ($tree->flatten() as $n) {
        if ($n['depth'] === 1) {
            $html .= ($open ? '</optgroup>' : '') . '<optgroup label="' . e($n['name']) . '">';
            $open = true;
        } elseif ($n['depth'] === 2) {
            $html .= '<option value="' . (int) $n['id'] . '"' . ((string) $selected === (string) $n['id'] ? ' selected' : '') . '>' . e($n['name']) . '</option>';
        }
    }
    return $html . ($open ? '</optgroup>' : '');
}

/** <option> kategori bertingkat (tanpa akar virtual). */
function category_options(int|string|null $selected = null, string $placeholder = ''): string
{
    $flat = LogService::silently(static fn(): array => Category::flat());
    return ($placeholder !== '' ? '<option value="">' . e($placeholder) . '</option>' : '') . tree_options($flat, $selected, true);
}

/** Kartu makanan untuk Beranda / Explore. */
function food_card(array $f): string
{
    $left = time_left((string) $f['pickup_deadline']);
    $html = '<article class="card food-card">';
    $html .= '<a class="food-card-link" href="' . e(url('food.php?id=' . (int) $f['id'])) . '" aria-label="Lihat ' . e($f['title']) . '">' . food_visual($f) . '</a>';
    $html .= '<div class="food-card-body">';
    $html .= '<p class="chip-row"><span class="chip">' . e(($f['category_icon'] ?? '') . ' ' . $f['category_name']) . '</span>';
    $html .= '<span class="chip chip-soft">' . e(condition_label((string) $f['food_condition'])) . '</span></p>';
    $html .= '<h3><a href="' . e(url('food.php?id=' . (int) $f['id'])) . '">' . e($f['title']) . '</a></h3>';
    $html .= '<p class="muted small">' . e($f['donor_name']) . ' · ' . e($f['location_name']);
    if (isset($f['distance_km'])) {
        $html .= ' · <strong>' . number_format((float) $f['distance_km'], 1, ',', '.') . ' km</strong>';
    }
    $html .= '</p>';
      if (!empty($f['donor_type'])) {
          $types = ['restoran' => 'Restoran', 'toko_roti' => 'Toko roti', 'katering' => 'Katering', 'warga_komunitas' => 'Warga / komunitas'];
          $html .= '<p class="small"><span class="chip chip-soft">' . e($types[$f['donor_type']] ?? 'Donatur') . '</span></p>';
      }
    $html .= '<dl class="meta">';
    $html .= '<div><dt>Tersisa</dt><dd>' . (int) $f['portions_available'] . ' / ' . (int) $f['portions_total'] . ' porsi</dd></div>';
    $html .= '<div><dt>Batas ambil</dt><dd class="' . ($left['urgent'] ? 'is-urgent' : '') . '">' . e($left['text']) . '</dd></div>';
    $html .= '</dl>';
    $allergenNote = trim((string) ($f['allergen_note'] ?? ''));
    $html .= '<p class="food-allergen-note"><strong>Alergen:</strong> ' . e($allergenNote !== '' ? $allergenNote : 'Belum dicantumkan') . '</p>';
    $html .= '<p class="food-halal-note">' . e(halal_info_label((string) ($f['halal_info'] ?? 'belum_dicantumkan'))) . '</p>';
    if (!empty($f['safety_note'])) {
        $html .= '<p class="food-safety-note"><strong>Catatan makanan:</strong> ' . e($f['safety_note']) . '</p>';
    }
    if ((int) $f['allow_delivery'] === 1) {
        $html .= '<p class="small tag-line"><span aria-hidden="true">🛵</span> Bisa diantar relawan</p>';
    }
    $html .= '<a class="btn btn-primary btn-sm food-card-cta" href="' . e(url('food.php?id=' . (int) $f['id'])) . '">Lihat detail &amp; minta</a>';
    return $html . '</div></article>';
}

/** Kotak statistik. $stats: [[angka, label], ...] */
function stat_cards(array $stats): string
{
    $html = '<div class="stats">';
    foreach ($stats as [$value, $label]) {
        $html .= '<div class="stat"><strong>' . e((string) $value) . '</strong><span>' . e($label) . '</span></div>';
    }
    return $html . '</div>';
}

/** Tahapan proses yang mudah dipindai; $current adalah indeks tahap aktif, mulai dari nol. */
function progress_steps(array $steps, int $current, string $label): string
{
    if (!$steps) {
        return '';
    }
    $current = max(0, min($current, count($steps) - 1));
    $html = '<ol class="process-steps" aria-label="' . e($label) . '">';
    foreach (array_values($steps) as $i => $step) {
        $state = $i < $current ? ' is-complete' : ($i === $current ? ' is-current' : '');
        $html .= '<li class="process-step' . $state . '"' . ($i === $current ? ' aria-current="step"' : '') . '>'
            . '<span class="process-dot" aria-hidden="true">' . ($i < $current ? '✓' : (string) ($i + 1)) . '</span>'
            . '<span class="process-label">' . e((string) $step) . '</span></li>';
    }
    return $html . '</ol>';
}

/** Meter porsi yang tersedia pada sebuah posting makanan. */
function portion_meter(int $available, int $total, string $label = 'Porsi tersedia'): string
{
    $total = max(0, $total);
    $available = max(0, min($available, $total));
    $pct = $total > 0 ? (int) round($available / $total * 100) : 0;
    return '<div class="data-meter"><div class="meter-copy"><span>' . e($label) . '</span><strong>' . $available . ' dari ' . $total . '</strong></div>'
        . '<div class="meter-track" role="progressbar" aria-label="' . e($label) . '" aria-valuemin="0" aria-valuemax="' . $total . '" aria-valuenow="' . $available . '"><span style="width:' . $pct . '%"></span></div></div>';
}

/** Posisi antrean, dengan bar yang menunjukkan kedekatan ke giliran dilayani. */
function queue_meter(int $position, int $total): string
{
    $total = max(1, $total);
    $position = max(1, min($position, $total));
    $progress = $total - $position + 1;
    $pct = (int) round($progress / $total * 100);
    $before = $position - 1;
    return '<div class="queue-meter" role="meter" aria-label="Posisi antrean" aria-valuemin="1" aria-valuemax="' . $total . '" aria-valuenow="' . $position . '" aria-valuetext="Urutan ke-' . $position . ' dari ' . $total . '">'
        . '<div class="meter-copy"><strong>Urutan ke-' . $position . ' dari ' . $total . '</strong><span>'
        . ($before === 0 ? 'Giliran Anda berikutnya' : $before . ' permintaan sebelum Anda') . '</span></div>'
        . '<div class="meter-track"><span style="width:' . $pct . '%"></span></div></div>';
}

/** Peta kecamatan Surabaya dengan rute Dijkstra dan titik jemput/tujuan. */
function surabaya_map(array $routeIds = [], array $markers = [], string $title = 'Peta rute Surabaya'): string
{
    $locations = array_values(array_filter(Location::kecamatan(), static fn(array $row): bool => $row['latitude'] !== null && $row['longitude'] !== null));
    if (!$locations) {
        return '<p class="empty">Koordinat kecamatan belum tersedia untuk menampilkan peta.</p>';
    }
    $minLat = min(array_map(static fn(array $row): float => (float) $row['latitude'], $locations));
    $maxLat = max(array_map(static fn(array $row): float => (float) $row['latitude'], $locations));
    $minLng = min(array_map(static fn(array $row): float => (float) $row['longitude'], $locations));
    $maxLng = max(array_map(static fn(array $row): float => (float) $row['longitude'], $locations));
    $x = static fn(array $row): float => 44 + (((float) $row['longitude'] - $minLng) / max(.0001, $maxLng - $minLng)) * 612;
    $y = static fn(array $row): float => 36 + (($maxLat - (float) $row['latitude']) / max(.0001, $maxLat - $minLat)) * 350;
    $byId = [];
    foreach ($locations as $row) {
        $byId[(int) $row['id']] = $row;
    }
    $regions = array_values(array_filter(Location::all(), static fn(array $row): bool => $row['level'] === 'wilayah' && $row['latitude'] !== null && $row['longitude'] !== null));

    // Hubungkan pusat kecamatan terdekat sebagai garis konteks peta skematis.
    $edges = [];
    foreach ($locations as $a) {
        $near = [];
        foreach ($locations as $b) {
            if ((int) $a['id'] !== (int) $b['id']) {
                $near[(int) $b['id']] = haversine_km((float) $a['latitude'], (float) $a['longitude'], (float) $b['latitude'], (float) $b['longitude']);
            }
        }
        asort($near);
        foreach (array_slice($near, 0, 2, true) as $id => $_distance) {
            $key = min((int) $a['id'], $id) . '-' . max((int) $a['id'], $id);
            $edges[$key] = [(int) $a['id'], $id];
        }
    }

    $routeIds = array_values(array_filter(array_map('intval', $routeIds), static fn(int $id): bool => isset($byId[$id])));
    $routePoints = array_map(static fn(int $id): string => number_format($x($byId[$id]), 1, '.', '') . ',' . number_format($y($byId[$id]), 1, '.', ''), $routeIds);
    $markerById = [];
    foreach ($markers as $label => $id) {
        $markerById[(int) $id] = (string) $label;
    }
    $html = '<figure class="surabaya-map"><figcaption><strong>' . e($title) . '</strong><span>Peta kecamatan skematis · estimasi rute; gunakan Google Maps untuk navigasi real-time</span></figcaption>';
    $html .= '<svg viewBox="0 0 700 430" role="img" aria-label="Peta skematis kecamatan Surabaya dan rute pengantaran">'
        . '<rect class="map-bg" x="0" y="0" width="700" height="430" rx="16" />';
    foreach ([100, 200, 300, 400, 500, 600] as $gx) {
        $html .= '<path class="map-gridline" d="M' . $gx . ' 20V410" />';
    }
    foreach ([100, 180, 260, 340] as $gy) {
        $html .= '<path class="map-gridline" d="M20 ' . $gy . 'H680" />';
    }
    foreach ($regions as $region) {
        $html .= '<text class="map-region" x="' . number_format($x($region), 1, '.', '') . '" y="' . number_format($y($region), 1, '.', '') . '">' . e(str_replace('Surabaya ', '', (string) $region['name'])) . '</text>';
    }
    foreach ($edges as [$from, $to]) {
        $a = $byId[$from]; $b = $byId[$to];
        $html .= '<path class="map-road" d="M' . number_format($x($a), 1, '.', '') . ' ' . number_format($y($a), 1, '.', '') . 'L' . number_format($x($b), 1, '.', '') . ' ' . number_format($y($b), 1, '.', '') . '" />';
    }
    if (count($routePoints) > 1) {
        $html .= '<polyline class="map-route" points="' . e(implode(' ', $routePoints)) . '" />';
    }
    foreach ($locations as $row) {
        $id = (int) $row['id'];
        $px = number_format($x($row), 1, '.', ''); $py = number_format($y($row), 1, '.', '');
        $label = $markerById[$id] ?? null;
        if ($label !== null) {
            $colorClass = match (mb_strtolower($label)) {
                'relawan' => ' map-pin-volunteer', 'donatur', 'jemput' => ' map-pin-pickup', default => ' map-pin-dropoff',
            };
            $html .= '<circle class="map-pin' . $colorClass . '" cx="' . $px . '" cy="' . $py . '" r="10"><title>' . e($label . ' · ' . $row['name']) . '</title></circle>'
                . '<text class="map-label map-label-pin" x="' . $px . '" y="' . ($y($row) - 16) . '">' . e($label) . '</text>';
        } else {
            $html .= '<circle class="map-district" cx="' . $px . '" cy="' . $py . '" r="3.5"><title>' . e((string) $row['name']) . '</title></circle>';
        }
    }
    $html .= '<text class="map-compass" x="650" y="42">UTARA ↑</text></svg>'
        . '<div class="map-legend"><span><i class="legend-dot legend-volunteer"></i>Relawan</span><span><i class="legend-dot legend-pickup"></i>Jemput</span><span><i class="legend-dot legend-dropoff"></i>Tujuan</span></div>'
        . '<p class="map-note">Garis menunjukkan rute perkiraan antar kecamatan, bukan navigasi jalan belokan demi belokan.</p></figure>';
    return $html;
}

/** Tautan navigasi Google Maps; tanpa origin agar Maps memakai lokasi perangkat relawan. */
function google_maps_navigation_link(?string $waypoint, string $destination, string $label): string
{
    $destination = trim($destination);
    if ($destination === '') {
        return '';
    }
    $params = ['api' => 1, 'destination' => $destination, 'travelmode' => 'driving', 'dir_action' => 'navigate'];
    if ($waypoint !== null && trim($waypoint) !== '') {
        $params['waypoints'] = trim($waypoint);
    }
    $href = 'https://www.google.com/maps/dir/?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    return '<a class="btn btn-primary maps-navigation" href="' . e($href) . '" target="_blank" rel="noopener noreferrer">'
        . '<span aria-hidden="true">📍</span> ' . e($label) . '</a>';
}

/** Tombol aksi kecil berupa form POST. */
function action_button(string $action, array $fields, string $label, string $class = 'btn btn-sm', ?string $confirm = null, ?string $to = null): string
{
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? ($_SERVER['REQUEST_URI'] ?? ''));
    $returnTo = $to ?? ($script . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
    $html = '<form method="post" action="' . e($to ?? $script) . '" class="inline-form"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>';
    $html .= csrf_field() . back_field($returnTo) . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
    return $html . '<button type="submit" class="' . e($class) . '">' . e($label) . '</button></form>';
}

/** Rute sebagai rangkaian nama kecamatan: A → B → C */
function route_line(array $names): string
{
    if (!$names) {
        return '<span class="muted">Rute tidak tersedia</span>';
    }
    return '<span class="route">' . implode('<span class="route-arrow" aria-hidden="true"> → </span>', array_map(static fn($n) => '<span>' . e((string) $n) . '</span>', $names)) . '</span>';
}

/** Antrean permintaan (Queue) digambar dari DEPAN ke BELAKANG. */
function queue_strip(array $items): string
{
    if (!$items) {
        return '<p class="empty">Antrean kosong.</p>';
    }
    $html = '<ol class="queue-strip" aria-label="Antrean dari depan ke belakang">';
    foreach ($items as $i => $it) {
        $html .= '<li class="' . ($i === 0 ? 'is-front' : '') . '">' . ($i === 0 ? '<span class="ptr">DEPAN</span>' : '')
            . '<strong>' . e($it['code']) . '</strong><span>' . e($it['receiver']) . '</span>'
            . '<span class="muted small">' . (int) $it['portions'] . ' porsi · ' . e(method_label((string) $it['method'])) . '</span>'
            . '<span class="muted small">' . e(fmt_short($it['enqueued_at'])) . '</span></li>';
    }
    return $html . '</ol>';
}

/** Tabel sederhana dari array baris. $cols: [judul => fn(array $row): string (HTML aman)] */
function simple_table(array $rows, array $cols, string $empty = 'Belum ada data.', string $caption = ''): string
{
    if (!$rows) {
        return '<p class="empty">' . e($empty) . '</p>';
    }
    $html = '<div class="table-wrap"><table class="table">' . ($caption !== '' ? '<caption class="sr-only">' . e($caption) . '</caption>' : '') . '<thead><tr>';
    foreach (array_keys($cols) as $title) {
        $html .= '<th scope="col">' . e($title) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $html .= '<tr>';
        foreach ($cols as $fn) {
            $html .= '<td>' . $fn($row) . '</td>';
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table></div>';
}

/** Tabel kompleksitas waktu & ruang dari Struktur::complexity(). */
function complexity_table(array $cx): string
{
    $html = '<div class="table-wrap"><table class="table table-compact"><thead><tr><th scope="col">Operasi</th><th scope="col">Waktu</th><th scope="col">Ruang</th><th scope="col">Keterangan</th></tr></thead><tbody>';
    foreach ($cx as $op => $c) {
        $html .= '<tr><th scope="row">' . e($op) . '</th><td><code>' . e($c['time']) . '</code></td><td><code>' . e($c['space']) . '</code></td><td class="small">' . e($c['note']) . '</td></tr>';
    }
    return $html . '</tbody></table></div>';
}

/** Label bahasa Indonesia untuk jenis perubahan pada food_histories. */
function history_action_label(string $action): string
{
    return [
        'buat' => 'Posting dibuat', 'ubah' => 'Data diubah', 'hapus' => 'Posting dihapus',
        'undo_buat' => 'Posting dibatalkan (Undo)', 'undo_ubah' => 'Perubahan dikembalikan (Undo)', 'undo_hapus' => 'Posting dipulihkan (Undo)',
        'admin_close' => 'Ditutup oleh admin', 'admin_reopen' => 'Dibuka kembali oleh admin', 'admin_remove' => 'Dihapus oleh admin',
    ][$action] ?? $action;
}

/** Status sebuah baris activity_logs di Riwayat Aktivitas. */
function activity_state_badge(array $row): string
{
    if ((int) $row['is_undone'] === 1) {
        return '<span class="badge badge-neutral"><span aria-hidden="true">↶</span> Sudah dibatalkan</span>';
    }
    if ((int) $row['is_undoable'] === 1) {
        return '<span class="badge badge-good"><span aria-hidden="true">●</span> Bisa dibatalkan</span>';
    }
    return '<span class="badge badge-neutral"><span aria-hidden="true">–</span> Tidak bisa dibatalkan</span>';
}
