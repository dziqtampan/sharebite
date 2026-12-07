<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$user = require_role('donor');
$id = (int) input('id', 0);
$copyId = (int) input('copy', 0);
if (is_post()) {
    $copyId = (int) input('copy_from', 0);
}
$food = null;
if ($id > 0) {
    $food = Food::find($id);
    if ($food === null || (int) $food['donor_id'] !== (int) $user['id'] || $food['status'] === 'dihapus') {
        flash('error', 'Makanan tidak ditemukan atau bukan milik Anda.');
        redirect('dashboard/donor/index.php');
    }
}
$editing = $food !== null;
$copySource = null;
if (!$editing && $copyId > 0) {
    $copySource = Food::find($copyId);
    if ($copySource === null || (int) $copySource['donor_id'] !== (int) $user['id'] || $copySource['status'] === 'dihapus') {
        flash('error', 'Posting tidak ditemukan atau bukan milik Anda.');
        redirect('dashboard/donor/index.php');
    }
}
$copying = $copySource !== null;

$errors = [];
$form = $editing ? $food : ($copying ? array_merge($copySource, [
    'pickup_deadline' => date('Y-m-d H:i:s', time() + 4 * 3600),
    'portions_total' => (int) $copySource['portions_total'],
]) : [
    'title' => '', 'category_id' => '', 'location_id' => $user['location_id'], 'description' => '', 'portions_total' => 10,
    'pickup_deadline' => date('Y-m-d H:i:s', time() + 4 * 3600), 'food_condition' => 'dimasak_hari_ini', 'safety_note' => '',
    'allergen_note' => '', 'halal_info' => 'belum_dicantumkan', 'halal_note' => '',
    'pickup_address' => $user['address'] ?? '', 'allow_delivery' => 1, 'donor_type' => 'warga_komunitas', 'donor_pays_delivery' => 0,
            'latitude' => '', 'longitude' => '',
]);

if (is_post()) {
    csrf_check();
    [$data, $errors] = FoodService::validate($_POST);
    $form = $_POST + ['allow_delivery' => 0];
    if (!$errors) {
        try {
            $photo = FoodService::savePhoto($_FILES['photo'] ?? null);
            if ($photo === null && $copying) {
                $photo = $copySource['photo'];
            }
            if ($editing) {
                FoodService::update($user, $id, $data, $photo);
                flash('success', 'Posting diperbarui.');
            } else {
                FoodService::create($user, $data, $photo);
                flash('success', 'Makanan berhasil diposting dan kini tampil di Explore Food.');
            }
            redirect('dashboard/donor/index.php');
        } catch (DomainException $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$deadlineValue = date('Y-m-d\TH:i', strtotime(str_replace('T', ' ', (string) $form['pickup_deadline'])) ?: time());
$history = $editing ? Food::history($id) : [];
$previewPhoto = $editing ? $food['photo'] : ($copying ? $copySource['photo'] : null);

page_start($editing ? 'Ubah makanan' : 'Posting makanan', [
    'dash' => 'donor',
    'heading' => $editing ? 'Ubah posting makanan' : ($copying ? 'Posting makanan lagi' : 'Posting makanan berlebih'),
    'lead' => $copying ? 'Informasi dari posting sebelumnya sudah disiapkan. Periksa jumlah, kondisi, dan batas pengambilan sebelum membagikan lagi.' : 'Isi informasi selengkap mungkin agar penerima percaya dan tahu cara mengambilnya.',
]);
?>
<div class="cols-2">
    <form class="card form-card" method="post" enctype="multipart/form-data" action="<?= e(url('dashboard/donor/food-form.php' . ($editing ? '?id=' . $id : ''))) ?>" novalidate>
        <?= csrf_field() ?>
        <?php if ($copying): ?><input type="hidden" name="copy_from" value="<?= (int) $copySource['id'] ?>"><?php endif; ?>
        <?php if ($errors): ?>
            <div class="alert alert-error" role="alert"><strong>Periksa kembali:</strong><ul class="error-list"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <div class="field"><label for="title">Nama makanan</label><input id="title" type="text" name="title" value="<?= e($form['title']) ?>" maxlength="150" required></div>
        <div class="field-row">
            <div class="field"><label for="category_id">Kategori</label><select id="category_id" name="category_id" required><?= category_options($form['category_id'], 'Pilih kategori') ?></select></div>
            <div class="field"><label for="location_id">Kecamatan lokasi</label><select id="location_id" name="location_id" required><?= kecamatan_options($form['location_id'], 'Pilih kecamatan') ?></select></div>
        </div>
        <div class="field"><label for="pickup_address">Alamat pengambilan</label><input id="pickup_address" type="text" name="pickup_address" value="<?= e($form['pickup_address']) ?>" maxlength="255"></div>
        <div class="field"><label for="pickup-location-search">Cari lokasi pengambilan</label>
            <div class="location-search-row"><input id="pickup-location-search" type="search" placeholder="Ketik nama jalan, gedung, atau tempat"><button id="pickup-location-find" class="btn btn-sm" type="button">Cari</button></div>
            <div id="pickup-location-results" class="location-search-results" aria-live="polite"></div>
        </div>
        <div class="field"><label for="donor_type">Jenis donatur</label><select id="donor_type" name="donor_type" required>
            <?php foreach (['restoran' => 'Restoran', 'toko_roti' => 'Toko roti', 'katering' => 'Katering', 'warga_komunitas' => 'Warga / komunitas'] as $key => $label): ?><option value="<?= e($key) ?>"<?= ($form['donor_type'] ?? 'warga_komunitas') === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></div>
        <section class="field map-picker-wrap"><label for="pickup-map">Titik pengambilan di Surabaya</label><p class="help">Geser peta lalu klik lokasi usaha/rumah. Pin yang dipilih akan tampil pada peta pencarian.</p>
            <div id="pickup-map" class="sharebite-map" role="application" aria-label="Pilih titik lokasi pada peta Surabaya"></div>
            <input type="hidden" name="latitude" id="latitude" value="<?= e($form['latitude'] ?? '') ?>"><input type="hidden" name="longitude" id="longitude" value="<?= e($form['longitude'] ?? '') ?>">
            <p id="map-point-status" class="help" aria-live="polite">Klik peta untuk meletakkan pin.</p>
        </section>
        <div class="field"><label for="description">Deskripsi</label><textarea id="description" name="description" maxlength="1000"><?= e($form['description']) ?></textarea></div>
        <div class="field-row">
            <div class="field"><label for="portions_total">Jumlah porsi</label><input id="portions_total" type="number" name="portions_total" min="1" max="500" value="<?= e($form['portions_total']) ?>" required>
                <?php if ($editing): ?><p class="help">Tersisa <?= (int) $food['portions_available'] ?> porsi.</p><?php endif; ?></div>
            <div class="field"><label for="pickup_deadline">Batas waktu pengambilan</label><input id="pickup_deadline" type="datetime-local" name="pickup_deadline" value="<?= e($deadlineValue) ?>" min="<?= date('Y-m-d\TH:i') ?>" max="<?= date('Y-m-d\TH:i', time() + 7 * 86400) ?>" required><p class="help">Maksimal 7 hari ke depan.</p></div>
        </div>
        <div class="field-row">
            <div class="field"><label for="food_condition">Kondisi makanan</label>
                <select id="food_condition" name="food_condition" required>
                    <?php foreach (FoodService::CONDITIONS as $c): ?><option value="<?= e($c) ?>"<?= $form['food_condition'] === $c ? ' selected' : '' ?>><?= e(condition_label($c)) ?></option><?php endforeach; ?>
                </select></div>
            <div class="field"><label for="safety_note">Catatan keamanan makanan</label><input id="safety_note" type="text" name="safety_note" value="<?= e($form['safety_note']) ?>" maxlength="255" placeholder="mis. dimasak pukul 06.00, simpan di kulkas"></div>
        </div>
        <div class="field"><label for="allergen_note">Catatan alergen (opsional)</label><input id="allergen_note" type="text" name="allergen_note" value="<?= e($form['allergen_note'] ?? '') ?>" maxlength="255" placeholder="mis. mengandung kacang dan susu"><p class="help">Isi alergen yang diketahui. Kosong berarti belum dicantumkan, bukan bebas alergen.</p></div>
        <div class="field-row">
            <div class="field"><label for="halal_info">Informasi halal (opsional)</label><select id="halal_info" name="halal_info">
                <?php foreach (['belum_dicantumkan' => 'Belum ada informasi', 'pernyataan_halal' => 'Donatur menyatakan halal', 'ada_bahan_non_halal' => 'Donatur mencantumkan bahan non-halal'] as $key => $label): ?><option value="<?= e($key) ?>"<?= ($form['halal_info'] ?? 'belum_dicantumkan') === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></div>
            <div class="field"><label for="halal_note">Catatan komposisi terkait halal (opsional)</label><input id="halal_note" type="text" name="halal_note" value="<?= e($form['halal_note'] ?? '') ?>" maxlength="255" placeholder="mis. bahan tertentu yang perlu diketahui"></div>
        </div>
        <p class="help dietary-disclaimer">Informasi alergen dan halal diisi oleh donatur. ShareBite tidak memverifikasi kandungan atau klaim tersebut.</p>
        <div class="field"><span class="label">Foto makanan (opsional, JPG/PNG/WebP, maks. 2 MB)</span>
            <input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-preview="photo-preview" aria-label="Foto makanan">
            <div id="photo-preview" class="photo-preview"><?php if ($previewPhoto): ?><img src="<?= e(upload_url($previewPhoto)) ?>" alt="<?= $copying ? 'Foto dari posting sebelumnya' : 'Foto saat ini' ?>"><?php endif; ?></div></div>
        <label class="check" style="margin-bottom:1rem"><input type="checkbox" name="allow_delivery" value="1"<?= !empty($form['allow_delivery']) ? ' checked' : '' ?>><span><strong>Izinkan pengantaran oleh relawan</strong><span class="muted small">Penerima dapat memilih diantar relawan selain mengambil sendiri.</span></span></label>
        <label class="check" style="margin-bottom:1rem"><input type="checkbox" name="donor_pays_delivery" value="1"<?= !empty($form['donor_pays_delivery']) ? ' checked' : '' ?>><span><strong>Saya menanggung ongkir relawan</strong><span class="muted small">Rp7.000 untuk 2 km pertama, lalu Rp1.200 untuk setiap kilometer berikutnya. Jika tidak dicentang, ongkir dibayar penerima kepada relawan. Ambil sendiri tetap gratis.</span></span></label>
        <div class="form-actions"><button class="btn btn-primary" type="submit"><?= $editing ? 'Simpan perubahan' : 'Posting sekarang' ?></button><a class="btn" href="<?= e(url('dashboard/donor/index.php')) ?>">Batal</a></div>
    </form>

    <aside class="stack-gap">
        <section class="card"><h2>Tips posting</h2><ul class="plain-list">
            <li>Cantumkan jam masak dan cara penyimpanan di catatan keamanan.</li>
            <li>Atur batas waktu yang realistis agar makanan tetap aman dikonsumsi.</li>
            <li>Isi alamat dan titik peta dengan tepat agar relawan mudah menemukan lokasi.</li>
        </ul></section>
        <?php if ($history): ?>
            <section class="card"><h2>Riwayat perubahan</h2>
                <ul class="timeline"><?php foreach (array_slice($history, 0, 8) as $h): ?>
                    <li><time><?= e(fmt_datetime((string) $h['created_at'])) ?></time><?= e(history_action_label((string) $h['action'])) ?> <span class="muted small">oleh <?= e($h['user_name']) ?></span></li>
                <?php endforeach; ?></ul>
            </section>
        <?php endif; ?>
    </aside>
 </div>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
(() => {
  const map = L.map('pickup-map').setView([-7.2575, 112.7521], 12);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>'}).addTo(map);
  const lat = document.getElementById('latitude'), lng = document.getElementById('longitude'), status = document.getElementById('map-point-status');
  let pin = null;
  const place = (a, b) => { lat.value = a.toFixed(7); lng.value = b.toFixed(7); if (!pin) pin = L.marker([a,b], {draggable:true}).addTo(map); else pin.setLatLng([a,b]); status.textContent = `Pin dipilih: ${a.toFixed(5)}, ${b.toFixed(5)}. Geser pin jika perlu.`; pin.on('dragend', () => { const p = pin.getLatLng(); lat.value=p.lat.toFixed(7); lng.value=p.lng.toFixed(7); }); };
  map.on('click', e => place(e.latlng.lat, e.latlng.lng));
  if (lat.value && lng.value) { const a=Number(lat.value), b=Number(lng.value); map.setView([a,b], 16); place(a,b); }
  const search = document.getElementById('pickup-location-search');
  const find = document.getElementById('pickup-location-find');
  const results = document.getElementById('pickup-location-results');
  const findPlaces = async () => {
    const query = search.value.trim();
    if (query.length < 3) { results.textContent = 'Ketik minimal 3 karakter.'; return; }
    results.textContent = 'Mencari lokasi...';
    try {
      const url = `https://nominatim.openstreetmap.org/search?format=jsonv2&limit=5&countrycodes=id&bounded=1&viewbox=112.55,-7.05,112.92,-7.40&q=${encodeURIComponent(query + ' Surabaya')}`;
      const response = await fetch(url, {headers:{'Accept-Language':'id'}});
      const places = await response.json();
      results.replaceChildren();
      if (!places.length) { results.textContent = 'Lokasi tidak ditemukan. Coba nama jalan atau tempat yang lebih spesifik.'; return; }
      places.forEach(placeData => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'location-search-result';
        button.textContent = placeData.display_name;
        button.addEventListener('click', () => {
          document.getElementById('pickup_address').value = placeData.display_name;
          map.setView([Number(placeData.lat), Number(placeData.lon)], 17);
          place(Number(placeData.lat), Number(placeData.lon));
          results.replaceChildren();
        });
        results.appendChild(button);
      });
    } catch (_) { results.textContent = 'Pencarian lokasi gagal. Coba lagi atau klik peta.'; }
  };
  find.addEventListener('click', findPlaces);
  search.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); findPlaces(); } });
  document.querySelector('form.form-card').addEventListener('submit', e => { if (!lat.value || !lng.value) { e.preventDefault(); status.textContent='Pilih titik lokasi pada peta sebelum memposting.'; status.classList.add('is-urgent'); document.getElementById('pickup-map').scrollIntoView({behavior:'smooth',block:'center'}); } });
})();
</script>
<?php page_end();
