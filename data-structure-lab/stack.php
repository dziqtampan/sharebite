<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

LabKit::boot();
$M = 'stack';
/** @var Stack $stack */
$stack = LabKit::get($M, static fn(): Stack => new Stack('activity'));

if (is_post()) {
    csrf_check();
    $op = (string) input('op', '');
    $res = LabKit::attempt(static function () use ($stack, $op, $M): array {
        switch ($op) {
            case 'push':
                $text = (string) input('value', '');
                if ($text === '' || mb_strlen($text) > 80) {
                    throw new DomainException('Isi nama aktivitas (1–80 karakter).');
                }
                $code = code('ACT', LabKit::nextId($M));
                $stack->push(['id' => $code, 'code' => $code, 'label' => $text]);
                return ['title' => 'Push berhasil', 'detail' => "$code “{$text}” ditaruh di puncak (TOP). Ukuran stack sekarang {$stack->size()}.", 'viz' => ['flash' => true]];
            case 'pop':
                $item = $stack->pop();
                return ['title' => 'Pop berhasil', 'detail' => 'Elemen ' . LabKit::label($item) . ' diambil dari puncak (LIFO: yang terakhir masuk, pertama keluar).', 'viz' => ['ghost' => LabKit::label($item)]];
            case 'peek':
                $item = $stack->peek();
                return ['title' => 'Peek berhasil', 'detail' => 'Elemen teratas: ' . LabKit::label($item) . '. Stack tidak berubah.', 'viz' => ['peek' => true]];
            case 'display':
                $list = $stack->display();
                return ['title' => 'Display', 'detail' => $list ? 'Dari TOP ke dasar: ' . implode(' ▸ ', array_map([LabKit::class, 'label'], $list)) : 'Stack kosong.'];
            case 'seed':
                foreach (['Posting Roti Tawar', 'Ubah porsi Donat', 'Hapus Nasi Kotak'] as $text) {
                    $code = code('ACT', LabKit::nextId($M));
                    $stack->push(['id' => $code, 'code' => $code, 'label' => $text]);
                }
                return ['title' => 'Contoh data dimuat', 'detail' => '3 aktivitas contoh di-push berurutan. Aktivitas terakhir kini berada di TOP.', 'viz' => ['flash' => true]];
            case 'load_app':
                $user = current_user();
                if ($user === null) {
                    throw new DomainException('Masuk terlebih dahulu untuk memuat stack Undo milik Anda.');
                }
                $items = ActivityService::stack((int) $user['id'])->toArray(); // puncak → dasar
                if (!$items) {
                    throw new DomainException('Stack Undo Anda masih kosong. Posting atau ubah makanan dahulu di dashboard donatur.');
                }
                $fresh = new Stack('activity');
                LogService::silently(static function () use ($fresh, $items): void {
                    foreach (array_reverse($items) as $it) {
                        $fresh->push($it);
                    }
                });
                LabKit::put($M, $fresh);
                return ['title' => 'Dimuat dari aplikasi', 'detail' => count($items) . ' aktivitas yang masih dapat di-Undo dimuat ke sandbox. Stack aplikasi Anda tidak berubah.'];
            case 'reset':
                LabKit::put($M, new Stack('activity'));
                return ['title' => 'Stack dikosongkan', 'detail' => 'Sandbox Stack kembali kosong.'];
        }
        throw new DomainException('Operasi tidak dikenal.');
    });
    LabKit::finish($M, $res);
}

$res = LabKit::result($M);
$stack = LabKit::get($M, static fn(): Stack => new Stack('activity')); // bisa diganti oleh load_app/reset

page_start('Stack Visualizer', [
    'lab' => 'stack',
    'heading' => 'Stack Visualizer',
    'lead' => 'Stack bekerja dengan prinsip LIFO. Di ShareBite, stack menyimpan riwayat aktivitas pengguna untuk fitur Undo.',
]);
?>
<div class="lab-cols">
    <div>
        <section class="card"><div class="card-head"><h2>Visualisasi</h2></div><?= LabViz::stack($stack->toArray(), $res['viz'] ?? []) ?></section>
        <?= LabKit::resultCard($res) ?>
        <section class="card">
            <h2>Operasi</h2>
            <div class="ops">
                <?= LabKit::form('push', 'Push') ?>
                    <div class="field"><label for="v">Nama aktivitas</label><input id="v" type="text" name="value" maxlength="80" placeholder="mis. Posting nasi kotak" required></div>
                    <button class="btn btn-primary" type="submit">Push</button>
                </form>
                <?= LabKit::form('', 'Pop · Peek · Display') ?>
                    <div class="btn-row">
                        <button class="btn" type="submit" name="op" value="pop">Pop</button>
                        <button class="btn" type="submit" name="op" value="peek">Peek</button>
                        <button class="btn" type="submit" name="op" value="display">Display</button>
                    </div>
                    <p class="muted small">Coba Pop saat kosong: muncul <em>stack underflow</em> dan tercatat FAILED.</p>
                </form>
                <?= LabKit::form('', 'Data') ?>
                    <div class="btn-row">
                        <button class="btn" type="submit" name="op" value="seed">Isi contoh data</button>
                        <button class="btn" type="submit" name="op" value="load_app"<?= is_logged_in() ? '' : ' disabled title="Masuk untuk memakai fitur ini"' ?>>Muat stack Undo saya</button>
                        <button class="btn btn-danger" type="submit" name="op" value="reset">Kosongkan</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
    <div>
        <?= LabKit::logPanel('STACK') ?>
        <?= LabKit::complexityCard(Stack::complexity()) ?>
        <?= LabKit::about('Dipakai di ShareBite', [
            'Setiap posting, ubah, dan hapus makanan di-<strong>push</strong> sebagai aktivitas.',
            'Tombol <strong>Undo</strong> pada dashboard men-<strong>pop</strong> aktivitas teratas lalu membalik efeknya.',
            'Stack juga dipakai <strong>DFS</strong> pada Graph untuk menelusuri lokasi.',
        ]) ?>
    </div>
</div>
<?php page_end();
