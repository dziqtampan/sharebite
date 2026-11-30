<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

$user = current_user();
$filters = [
    'q' => (string) input('q', ''), 'cat' => (int) input('cat', 0), 'area' => (int) input('area', 0),
    'sort' => (string) input('sort', 'newest'), 'delivery' => input('delivery') ? 1 : 0,
];
$result = FoodService::explore($filters, $user);
$items = $result['items'];
$hasFilter = $filters['q'] !== '' || $filters['cat'] > 0 || $filters['area'] > 0 || $filters['delivery'];

$areaFlat = LogService::silently(static fn(): array => Location::tree()->flatten());

page_start('Explore Food', [
    'nav' => 'explore',
    'heading' => 'Explore Food',
    'lead' => 'Temukan makanan berlebih di sekitar Anda. Cari, saring menurut kategori dan wilayah, lalu ajukan permintaan.',
]);
?>
<div class="container" style="padding-bottom:2rem">
    <form class="card filters" method="get" action="<?= e(url('explore.php')) ?>" role="search" aria-label="Cari dan saring makanan">
        <div class="field"><label for="q">Kata kunci</label><input id="q" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="mis. roti, nasi, donatur"></div>
        <div class="field"><label for="cat">Kategori</label>
            <select id="cat" name="cat"><?= category_options($filters['cat'] ?: null, 'Semua kategori') ?></select></div>
        <div class="field"><label for="area">Wilayah</label>
            <select id="area" name="area"><option value="">Seluruh Surabaya</option><?= tree_options($areaFlat, $filters['area'] ?: null, true) ?></select></div>
        <div class="field"><label for="sort">Urutkan</label>
            <select id="sort" name="sort">
                <?php foreach (['newest' => 'Terbaru', 'deadline' => 'Batas ambil terdekat', 'nearest' => 'Lokasi terdekat', 'portions' => 'Porsi terbanyak'] as $k => $label): ?>
                    <option value="<?= e($k) ?>"<?= $filters['sort'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button><?php if ($hasFilter || $filters['sort'] !== 'newest'): ?><a class="btn" href="<?= e(url('explore.php')) ?>">Reset</a><?php endif; ?></div>
        <label class="check" style="grid-column:1/-1;width:max-content"><input type="checkbox" name="delivery" value="1"<?= $filters['delivery'] ? ' checked' : '' ?>><span>Hanya yang bisa diantar relawan</span></label>
    </form>

    <?php if ($filters['sort'] === 'nearest' && !$result['distances']): ?>
        <div class="alert alert-info" role="status">Pengurutan terdekat memakai lokasi akun Anda. <a href="<?= e(url($user ? 'profile.php' : 'login.php')) ?>"><?= $user ? 'Atur kecamatan di profil' : 'Masuk' ?></a> agar jarak dapat dihitung.</div>
    <?php endif; ?>

    <p class="muted small" style="margin:1rem 0" aria-live="polite"><?= count($items) ?> dari <?= (int) $result['total'] ?> makanan tersedia ditampilkan. Gunakan pin peta untuk mengecek lokasi donatur.</p>

    <?php if ($items): ?>
        <section class="card map-discovery"><div class="section-head"><div><h2>Peta makanan Surabaya</h2><p class="muted small">Pilih pin untuk melihat nama makanan, donatur, dan membuka petunjuk arah.</p></div></div>
            <div id="food-map" class="sharebite-map sharebite-map-large" aria-label="Peta makanan yang tersedia di Surabaya"></div>
        </section>
        <div class="grid grid-3"><?php foreach ($items as $f) { echo food_card($f); } ?></div>
    <?php else: ?>
        <p class="empty"><?= $hasFilter ? 'Tidak ada makanan yang cocok dengan pencarian Anda. Coba kata kunci atau filter lain.' : 'Belum ada makanan tersedia saat ini. Silakan cek lagi nanti.' ?></p>
    <?php endif; ?>
</div>
<?php if ($items):
    $mapItems = array_values(array_filter(array_map(static function (array $f): ?array {
        $lat = $f['latitude'] ?? $f['area_latitude'] ?? null;
        $lng = $f['longitude'] ?? $f['area_longitude'] ?? null;
        if ($lat === null || $lng === null) return null;
        return ['title' => $f['title'], 'donor' => $f['donor_name'], 'type' => ucwords(str_replace('_', ' ', (string) ($f['donor_type'] ?? 'warga_komunitas'))), 'address' => $f['pickup_address'] ?: $f['location_name'], 'precise' => isset($f['latitude'], $f['longitude']), 'lat' => (float) $lat, 'lng' => (float) $lng];
    }, $items)));
    ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script type="application/json" id="food-map-data"><?= json_encode($mapItems, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script>
(() => { const points=JSON.parse(document.getElementById('food-map-data').textContent); const map=L.map('food-map').setView([-7.2575,112.7521],11); L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>'}).addTo(map); const bounds=[]; points.forEach(p=>{const marker=L.marker([p.lat,p.lng]).addTo(map); const box=document.createElement('div'); const title=document.createElement('strong'); title.textContent=p.title; const who=document.createElement('p'); who.textContent=`${p.type} · ${p.donor}`; const address=document.createElement('p'); address.textContent=p.address; const accuracy=document.createElement('p'); accuracy.textContent=p.precise?'Titik lokasi dipilih oleh donatur.':'Lokasi perkiraan berdasarkan kecamatan (posting lama).'; const link=document.createElement('a'); link.textContent='Buka petunjuk arah'; link.href=`https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(`${p.lat},${p.lng}`)}&travelmode=driving`; link.target='_blank'; link.rel='noopener'; box.append(title,who,address,accuracy,link); marker.bindPopup(box); bounds.push([p.lat,p.lng]);}); if(bounds.length===1) map.setView(bounds[0],15); else if(bounds.length>1) map.fitBounds(bounds,{padding:[28,28],maxZoom:15}); })();
</script>
<?php endif; ?>
<?php page_end();
