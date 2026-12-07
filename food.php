<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';

$id = (int) input('id', 0);
$food = $id > 0 ? Food::find($id) : null;
if ($food === null || $food['status'] === 'dihapus') {
    http_response_code(404);
    flash('error', 'Makanan tidak ditemukan atau sudah dihapus.');
    redirect('explore.php');
}
Food::expireOverdue();
$food = Food::find($id);
$user = current_user();
$isReceiver = $user !== null && in_array('receiver', $user['roles'], true);
$isOwner = $user !== null && (int) $user['id'] === (int) $food['donor_id'];
$open = FoodService::isOpen($food);

if (is_post()) {
    csrf_check();
    if ($user === null) {
        flash('warning', 'Silakan masuk untuk mengajukan permintaan.');
        redirect('login.php?next=' . rawurlencode('/' . ltrim(BASE_URL . '/food.php?id=' . $id, '/')));
    }
    if (!$isReceiver) {
        flash('warning', 'Aktifkan peran Penerima pada profil Anda untuk mengajukan permintaan.');
        redirect('profile.php');
    }
    try {
        $position = RequestService::submit(
            $user, $id, (int) input('portions', 0), (string) input('method', ''),
            (int) input('delivery_location_id', 0) ?: null,
            (string) input('delivery_address', ''),
            input('delivery_latitude') !== null && input('delivery_latitude') !== '' ? (float) input('delivery_latitude') : null,
            input('delivery_longitude') !== null && input('delivery_longitude') !== '' ? (float) input('delivery_longitude') : null,
            (string) input('note', '')
        );
        flash('success', 'Permintaan terkirim! Anda berada di urutan ke-' . $position . ' antrean.');
        redirect('dashboard/receiver/index.php');
    } catch (DomainException $e) {
        remember_input($_POST);
        flash('error', $e->getMessage());
        redirect('food.php?id=' . $id);
    }
}

$left = time_left((string) $food['pickup_deadline']);
$queue = RequestService::queue($id);
$queueSize = $queue->size();
$rating = Review::summaryForDonor((int) $food['donor_id']);
$reviews = Review::forDonor((int) $food['donor_id'], 4);
$myRequest = $user ? FoodRequest::activeFor((int) $user['id'], $id) : null;
$route = ($user && !empty($user['location_id'])) ? RouteService::route((int) $user['location_id'], (int) $food['location_id']) : null;
$maxPortions = max(1, min(MAX_REQUEST_PORTIONS, (int) $food['portions_available']));
$defaultMethod = old('method', 'ambil_sendiri');
$deliveryFees = [];
if ($isReceiver && (int) $food['allow_delivery']) {
    $districts = Location::kecamatan();
    $deliveryFees = LogService::silently(static function () use ($districts, $food): array {
        $fees = [];
        foreach ($districts as $district) {
            $fees[(int) $district['id']] = DeliveryService::feeForRoute((int) $food['location_id'], (int) $district['id']);
        }
        return $fees;
    });
}

page_start($food['title'], ['nav' => 'explore']);
?>
<div class="container" style="padding:1.5rem 0 2rem">
    <p class="small"><a href="<?= e(url('explore.php')) ?>">← Kembali ke Explore Food</a></p>
    <div class="food-detail">
        <div class="stack-gap">
            <?= food_visual($food) ?>
            <section class="card">
                <div class="chip-row"><span class="chip"><?= e($food['category_icon'] . ' ' . $food['category_name']) ?></span><?= status_badge((string) $food['status']) ?></div>
                <h1 style="font-size:1.9rem"><?= e($food['title']) ?></h1>
                <?php if ($food['description']): ?><p><?= nl2br(e($food['description'])) ?></p><?php endif; ?>
                <dl class="detail-list">
                    <dt>Porsi tersisa</dt><dd><?= (int) $food['portions_available'] ?> dari <?= (int) $food['portions_total'] ?> porsi</dd>
                    <dt>Batas pengambilan</dt><dd class="<?= $left['urgent'] ? 'is-urgent' : '' ?>"><?= e(fmt_datetime((string) $food['pickup_deadline'])) ?> · <?= e($left['text']) ?></dd>
                    <dt>Kondisi</dt><dd><?= e(condition_label((string) $food['food_condition'])) ?></dd>
                    <?php if ($food['safety_note']): ?><dt>Keamanan makanan</dt><dd><?= e($food['safety_note']) ?></dd><?php endif; ?>
                    <dt>Catatan alergen</dt><dd><?= e(trim((string) ($food['allergen_note'] ?? '')) !== '' ? $food['allergen_note'] : 'Belum dicantumkan oleh donatur') ?></dd>
                    <dt>Informasi halal</dt><dd><?= e(halal_info_label((string) ($food['halal_info'] ?? 'belum_dicantumkan'))) ?><?php if (!empty($food['halal_note'])): ?><br><?= e($food['halal_note']) ?><?php endif; ?><br><span class="help">Informasi berasal dari donatur dan belum diverifikasi ShareBite.</span></dd>
                    <dt>Lokasi</dt><dd><?= e($food['location_name']) ?><?= $food['pickup_address'] ? ' · ' . e($food['pickup_address']) : '' ?></dd>
                    <dt>Pengantaran</dt><dd><?= (int) $food['allow_delivery'] ? 'Ambil sendiri gratis atau diantar relawan' : 'Hanya ambil sendiri (gratis)' ?></dd>
                    <?php if ((int) $food['allow_delivery']): ?><dt>Ongkir</dt><dd><?= (int) $food['donor_pays_delivery'] ? 'Rp7.000 untuk 2 km pertama, Rp1.200/km berikutnya; ditanggung donatur' : 'Rp7.000 untuk 2 km pertama, Rp1.200/km berikutnya; dibayar langsung kepada relawan' ?></dd><?php endif; ?>
                    <dt>Donatur</dt><dd><?= e($food['donor_name']) ?><?= $rating['avg'] !== null ? ' · ' . stars((int) round($rating['avg'])) . ' ' . number_format($rating['avg'], 1, ',', '.') . ' (' . $rating['count'] . ' ulasan)' : '' ?></dd>
                </dl>
                <?php if ($route && $route['distance'] !== null): ?>
                    <p class="muted small" style="margin:1rem 0 0">Jarak perkiraan dari kecamatan Anda: <strong><?= number_format((float) $route['distance'], 1, ',', '.') ?> km</strong> (±<?= (int) $route['minutes'] ?> menit). Rute: <?= route_line($route['names']) ?></p>
                <?php endif; ?>
            </section>
            <?php if ($reviews): ?>
                <section class="card"><h2>Ulasan untuk donatur ini</h2>
                    <?php foreach ($reviews as $rv): ?>
                        <p><?= stars((int) $rv['rating']) ?> <strong><?= e($rv['reviewer_name']) ?></strong> <span class="muted small">· <?= e($rv['food_title']) ?></span><br><?= e($rv['comment'] ?: 'Tanpa komentar.') ?></p>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </div>

        <aside class="card" aria-labelledby="req-title" style="position:sticky;top:80px">
            <h2 id="req-title">Ajukan permintaan</h2>
            <p class="muted small"><?= $queueSize ?> permintaan sedang mengantre. Permintaan diproses berurutan sesuai waktu pengajuan.</p>
            <?php if ($isOwner): ?>
                <p class="empty">Ini posting Anda sendiri. <a href="<?= e(url('dashboard/donor/requests.php')) ?>">Kelola antrean</a></p>
            <?php elseif (!$open): ?>
                <p class="empty">Makanan ini sudah tidak tersedia (<?= e((string) $food['status']) ?>).</p>
            <?php elseif ($myRequest): ?>
                <p class="alert alert-info" style="margin:0">Anda sudah memiliki permintaan aktif untuk makanan ini. <a href="<?= e(url('dashboard/receiver/index.php')) ?>">Lihat statusnya</a></p>
            <?php elseif ($user === null): ?>
                <p><a class="btn btn-primary" href="<?= e(url('login.php?next=' . rawurlencode(BASE_URL . '/food.php?id=' . $id))) ?>">Masuk untuk meminta</a></p>
                <p class="muted small mb0">Belum punya akun? <a href="<?= e(url('register.php')) ?>">Daftar gratis</a>.</p>
            <?php elseif (!$isReceiver): ?>
                <p class="alert alert-warning" style="margin:0">Akun Anda belum memiliki peran Penerima. <a href="<?= e(url('profile.php')) ?>">Aktifkan di profil</a>.</p>
            <?php else: ?>
                <form method="post" action="<?= e(url('food.php?id=' . $id)) ?>">
                    <?= csrf_field() ?>
                    <div class="field"><label for="portions">Jumlah porsi (maks. <?= $maxPortions ?>)</label>
                        <input id="portions" type="number" name="portions" min="1" max="<?= $maxPortions ?>" value="<?= e(old('portions', 1)) ?>" required></div>
                    <fieldset class="checks">
                        <legend>Metode pengambilan</legend>
                        <label class="check"><input type="radio" name="method" value="ambil_sendiri"<?= $defaultMethod === 'ambil_sendiri' ? ' checked' : '' ?>><span><strong>Ambil sendiri</strong><span class="muted small">Datang ke lokasi donatur.</span></span></label>
                        <?php if ((int) $food['allow_delivery']): ?>
                            <label class="check"><input type="radio" name="method" value="antar_relawan"<?= $defaultMethod === 'antar_relawan' ? ' checked' : '' ?>><span><strong>Diantar relawan</strong><span class="muted small"><?= (int) $food['donor_pays_delivery'] ? 'Ongkir dihitung dari jarak dan ditanggung donatur.' : 'Ongkir dihitung dari jarak dan dibayar langsung kepada relawan.' ?></span></span></label>
                        <?php endif; ?>
                    </fieldset>
                    <div id="delivery-fields"<?= $defaultMethod === 'antar_relawan' ? '' : ' hidden' ?>>
                        <div class="field"><label for="delivery_location_id">Kecamatan tujuan</label>
                            <select id="delivery_location_id" name="delivery_location_id"><?= kecamatan_options(old('delivery_location_id', $user['location_id'] ?? null), 'Pilih kecamatan') ?></select></div>
                        <div class="delivery-quote" role="status" aria-live="polite"><span>Ongkir tetap</span><strong id="delivery-quote-amount">Pilih kecamatan tujuan</strong><span id="delivery-quote-payer" class="muted small"></span></div>
                        <div class="field"><label for="delivery_address">Alamat pengantaran</label>
                            <textarea id="delivery_address" name="delivery_address" maxlength="255" rows="2"><?= e(old('delivery_address', $user['address'] ?? '')) ?></textarea></div>
                        <div class="field"><label for="delivery-location-search">Cari lokasi spesifik</label>
                            <div class="location-search-row"><input id="delivery-location-search" type="search" placeholder="Ketik nama jalan, gedung, atau tempat"><button id="delivery-location-find" class="btn btn-sm" type="button">Cari</button></div>
                            <div id="delivery-location-results" class="location-search-results" aria-live="polite"></div>
                        </div>
                        <div class="field"><span class="label">Pin lokasi pengantaran</span>
                            <div id="delivery-map" class="sharebite-map delivery-location-map" role="application" aria-label="Pilih titik lokasi pengantaran"></div>
                            <input type="hidden" name="delivery_latitude" id="delivery_latitude" value="<?= e(old('delivery_latitude', '')) ?>">
                            <input type="hidden" name="delivery_longitude" id="delivery_longitude" value="<?= e(old('delivery_longitude', '')) ?>">
                            <p id="delivery-map-status" class="help">Ketik lokasi atau klik peta untuk meletakkan pin.</p>
                        </div>
                    </div>
                    <div class="field"><label for="note">Catatan untuk donatur (opsional)</label><input id="note" type="text" name="note" maxlength="255" value="<?= e(old('note')) ?>"></div>
                    <button class="btn btn-primary" style="width:100%" type="submit">Kirim permintaan</button>
                </form>
            <?php endif; ?>
        </aside>
    </div>
</div>
<?php if ($deliveryFees): ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script type="application/json" id="delivery-fees-data"><?= json_encode($deliveryFees, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
<script>
(() => {
  const fees = JSON.parse(document.getElementById('delivery-fees-data').textContent);
  const location = document.getElementById('delivery_location_id');
  const amount = document.getElementById('delivery-quote-amount');
  const payer = document.getElementById('delivery-quote-payer');
  const donorPays = <?= (int) $food['donor_pays_delivery'] ? 'true' : 'false' ?>;
  const update = () => {
    const fee = fees[location.value];
    amount.textContent = fee ? `Rp${new Intl.NumberFormat('id-ID').format(fee)}` : 'Pilih kecamatan tujuan';
    payer.textContent = fee ? (donorPays ? 'Ditanggung donatur · ambil sendiri tetap gratis' : 'Dibayar langsung kepada relawan · ambil sendiri tetap gratis') : '';
  };
  location.addEventListener('change', update);
  update();
})();
</script>
<script>
(() => {
  const mapNode = document.getElementById('delivery-map');
  if (!mapNode) return;
  const map = L.map('delivery-map').setView([-7.2575,112.7521],12);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>'}).addTo(map);
  const lat = document.getElementById('delivery_latitude');
  const lng = document.getElementById('delivery_longitude');
  const status = document.getElementById('delivery-map-status');
  const address = document.getElementById('delivery_address');
  let pin = null;
  const place = (a,b) => {
    lat.value = a.toFixed(7); lng.value = b.toFixed(7);
    if (!pin) pin = L.marker([a,b],{draggable:true}).addTo(map);
    else pin.setLatLng([a,b]);
    status.textContent = `Pin dipilih: ${a.toFixed(5)}, ${b.toFixed(5)}. Geser pin jika perlu.`;
    pin.on('dragend', () => { const p=pin.getLatLng(); lat.value=p.lat.toFixed(7); lng.value=p.lng.toFixed(7); });
  };
  map.on('click', e => place(e.latlng.lat,e.latlng.lng));
  if (lat.value && lng.value) place(Number(lat.value),Number(lng.value));
  const search = document.getElementById('delivery-location-search');
  const find = document.getElementById('delivery-location-find');
  const results = document.getElementById('delivery-location-results');
  const findPlaces = async () => {
    const query = search.value.trim();
    if (query.length < 3) { results.textContent='Ketik minimal 3 karakter.'; return; }
    results.textContent='Mencari lokasi...';
    try {
      const response = await fetch(`https://nominatim.openstreetmap.org/search?format=jsonv2&limit=5&countrycodes=id&bounded=1&viewbox=112.55,-7.05,112.92,-7.40&q=${encodeURIComponent(query+' Surabaya')}`,{headers:{'Accept-Language':'id'}});
      const places = await response.json();
      results.replaceChildren();
      if (!places.length) { results.textContent='Lokasi tidak ditemukan. Coba nama jalan atau tempat yang lebih spesifik.'; return; }
      places.forEach(placeData => {
        const button=document.createElement('button');
        button.type='button'; button.className='location-search-result'; button.textContent=placeData.display_name;
        button.addEventListener('click',()=>{address.value=placeData.display_name; map.setView([Number(placeData.lat),Number(placeData.lon)],17); place(Number(placeData.lat),Number(placeData.lon)); results.replaceChildren();});
        results.appendChild(button);
      });
    } catch (_) { results.textContent='Pencarian lokasi gagal. Coba lagi atau klik peta.'; }
  };
  find.addEventListener('click',findPlaces);
  search.addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();findPlaces();}});
})();
</script>
<?php endif; ?>
<?php page_end();
