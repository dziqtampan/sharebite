<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

LabKit::boot();
$M = 'queue';
/** @var Queue $queue */
$queue = LabKit::get($M, static fn(): Queue => new Queue('request'));

if (is_post()) {
    csrf_check();
    $op = (string) input('op', '');
    $res = LabKit::attempt(static function () use ($queue, $op, $M): array {
        switch ($op) {
            case 'enqueue':
                $name = (string) input('value', '');
                if ($name === '' || mb_strlen($name) > 60) {
                    throw new DomainException('Isi nama penerima (1–60 karakter).');
                }
                $code = code('REQ', LabKit::nextId($M));
                $queue->enqueue(['id' => $code, 'code' => $code, 'label' => $name]);
                return ['title' => 'Enqueue berhasil', 'detail' => "$code ($name) masuk di belakang antrean (REAR). Posisi ke-{$queue->size()}.", 'viz' => ['flash' => true]];
            case 'dequeue':
                $item = $queue->dequeue();
                return ['title' => 'Dequeue berhasil', 'detail' => LabKit::label($item) . ' keluar dari depan antrean (FIFO: pertama masuk, pertama dilayani).', 'viz' => ['ghost' => LabKit::label($item)]];
            case 'peek':
                $item = $queue->peek();
                return ['title' => 'Peek berhasil', 'detail' => 'Elemen terdepan: ' . LabKit::label($item) . '. Antrean tidak berubah.', 'viz' => ['peek' => true]];
            case 'display':
                $list = $queue->display();
                return ['title' => 'Display', 'detail' => $list ? 'Dari FRONT ke REAR: ' . implode(' → ', array_map([LabKit::class, 'label'], $list)) : 'Antrean kosong.'];
            case 'seed':
                foreach (['Siti', 'Budi', 'Rina'] as $name) {
                    $code = code('REQ', LabKit::nextId($M));
                    $queue->enqueue(['id' => $code, 'code' => $code, 'label' => $name]);
                }
                return ['title' => 'Contoh data dimuat', 'detail' => '3 permintaan contoh di-enqueue berurutan. Siti berada di depan.', 'viz' => ['flash' => true]];
            case 'reset':
                LabKit::put($M, new Queue('request'));
                return ['title' => 'Antrean dikosongkan', 'detail' => 'Sandbox Queue kembali kosong.'];
        }
        throw new DomainException('Operasi tidak dikenal.');
    });
    LabKit::finish($M, $res);
}

$res = LabKit::result($M);
$queue = LabKit::get($M, static fn(): Queue => new Queue('request'));

page_start('Queue Visualizer', [
    'lab' => 'queue',
    'heading' => 'Queue Visualizer',
    'lead' => 'Queue bekerja dengan prinsip FIFO. Di ShareBite, queue mengatur urutan permintaan makanan berdasarkan waktu pengajuan.',
]);
?>
<div class="lab-cols">
    <div>
        <section class="card"><div class="card-head"><h2>Visualisasi</h2></div><?= LabViz::queue($queue->toArray(), $res['viz'] ?? []) ?></section>
        <?= LabKit::resultCard($res) ?>
        <section class="card">
            <h2>Operasi</h2>
            <div class="ops">
                <?= LabKit::form('enqueue', 'Enqueue') ?>
                    <div class="field"><label for="v">Nama penerima</label><input id="v" type="text" name="value" maxlength="60" placeholder="mis. Dewi" required></div>
                    <button class="btn btn-primary" type="submit">Enqueue</button>
                </form>
                <?= LabKit::form('', 'Dequeue · Peek · Display') ?>
                    <div class="btn-row">
                        <button class="btn" type="submit" name="op" value="dequeue">Dequeue</button>
                        <button class="btn" type="submit" name="op" value="peek">Peek</button>
                        <button class="btn" type="submit" name="op" value="display">Display</button>
                    </div>
                    <p class="muted small">Coba Dequeue saat kosong: muncul <em>queue underflow</em> dan tercatat FAILED.</p>
                </form>
                <?= LabKit::form('', 'Data') ?>
                    <div class="btn-row">
                        <button class="btn" type="submit" name="op" value="seed">Isi contoh data</button>
                        <button class="btn btn-danger" type="submit" name="op" value="reset">Kosongkan</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
    <div>
        <?= LabKit::logPanel('QUEUE') ?>
        <?= LabKit::complexityCard(Queue::complexity()) ?>
        <?= LabKit::about('Dipakai di ShareBite', [
            'Setiap permintaan makanan di-<strong>enqueue</strong> sesuai waktu pengajuan.',
            'Saat donatur menekan <strong>Terima</strong>, permintaan terdepan di-<strong>dequeue</strong>.',
            'Queue juga dipakai <strong>BFS</strong> pada Graph untuk menjelajahi lokasi per tingkat.',
        ]) ?>
    </div>
</div>
<?php page_end();
