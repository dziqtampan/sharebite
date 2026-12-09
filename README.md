# ShareBite
### Food Sharing & Data Structure Management System
**Share More, Waste Less.**

ShareBite adalah platform web berbagi makanan berlebih yang menghubungkan donatur (restoran, toko roti, katering, masyarakat), penerima, dan relawan di Kota Surabaya. Proyek ini mendukung **SDG 2 (Tanpa Kelaparan)** dan **SDG 12 (Konsumsi dan Produksi yang Bertanggung Jawab)**.

Fokus pengguna adalah alur berbagi makanan dari posting hingga penerima mengonfirmasi. Enam struktur data terintegrasi di balik alur tersebut dan dapat dipelajari di **Data Structure Lab** melalui menu profil. Log eksekusi tetap disimpan dan hanya dipantau melalui area admin.

## Latar belakang dan tujuan

### Masalah yang diangkat

Makanan yang masih layak konsumsi dapat terbuang ketika donatur tidak memiliki cara praktis untuk menjangkau orang yang membutuhkan. Proses berbagi juga perlu mengatur ketersediaan porsi, antrean permintaan, lokasi, dan pengantaran agar bantuan dapat ditindaklanjuti dengan jelas.

### Tujuan aplikasi

ShareBite bertujuan mempertemukan donatur makanan dengan penerima dan relawan dalam satu platform, membantu makanan layak konsumsi tersalurkan, serta menyediakan contoh penerapan struktur data pada alur aplikasi nyata.

### Solusi yang ditawarkan

Donatur dapat memublikasikan makanan dan batas waktu pengambilan. Penerima dapat mencari makanan dan mengajukan permintaan, sementara relawan dapat membantu pengantaran. Status permintaan dan pengantaran dapat dipantau sesuai peran pengguna. Struktur data seperti Queue, Stack, Tree, dan Graph mendukung antrean permintaan, Undo aktivitas, pengelompokan kategori/wilayah, dan pencarian rute.

**Situs ShareBite:** [https://sharebite.alwaysdata.net/](https://sharebite.alwaysdata.net/)

---

## 1. Menjalankan dengan XAMPP

1. Salin folder `ShareBite` ke `C:\xampp\htdocs\`.
2. Buka XAMPP Control Panel, jalankan **Apache** dan **MySQL**.
3. Buka `http://localhost/phpmyadmin`, buat database `sharebite` dengan collation `utf8mb4_unicode_ci`, lalu pilih database tersebut. Pilih tab **Import**, pilih `database/sharebite.sql`, lalu **Go**. File ini membuat 14 tabel dan data contoh. Di hosting, buat database lewat panel hosting dan pilih database itu sebelum impor. File ini menghapus tabel yang namanya sama; impor hanya ke database baru/kosong.
4. Buka **http://localhost/ShareBite/**.

Jika database ShareBite sudah terpasang sebelumnya, buka database `sharebite` di phpMyAdmin → **SQL** dan jalankan satu kali file migrasi yang belum diterapkan di `database/migrations/`, termasuk `2026_12_password_resets.sql` untuk fitur reset kata sandi. Migrasi lain menambah kolom lokasi, ongkir, catatan alergen, dan informasi halal donatur. Informasi halal diisi oleh donatur dan tidak diverifikasi otomatis oleh ShareBite. Peta memerlukan internet. Ongkir disepakati langsung antara penerima/donatur dan relawan (tunai atau transfer); aplikasi belum memproses pembayaran otomatis.

## Pengaturan kontak bantuan

Footer membaca kontak dari variabel lingkungan `SHAREBITE_SUPPORT_EMAIL`, `SHAREBITE_SUPPORT_WHATSAPP` (angka internasional, tanpa tanda `+`), dan `SHAREBITE_SUPPORT_HOURS`. Nilai bawaan saat ini adalah `ahmaddamar200@gmail.com`, `6285865709941`, dan `[JAM]`. Email menjadi tautan email dan nomor WhatsApp menjadi tautan `https://wa.me/`; ganti jam layanan melalui variabel lingkungan saat jadwalnya sudah ditentukan.

## Pengamanan akun admin dan demo

Skema awal menyertakan akun demo untuk instalasi lokal. Sebelum membuka situs ke publik, buat akun dengan email milik Anda lewat halaman **Daftar**, lalu promosikan akun itu menjadi admin melalui phpMyAdmin → database ShareBite → tab **SQL**:

```sql
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT u.id, r.id
FROM users u JOIN roles r ON r.name = 'admin'
WHERE u.email = 'email-admin-anda@example.com';
```

Pastikan akun pengganti dapat masuk dan membuka dashboard admin. Setelah itu nonaktifkan seluruh akun seed:

```sql
UPDATE users SET is_active = 0
WHERE email LIKE '%@sharebite.test';
```

Perintah tersebut menonaktifkan seluruh akun seed, termasuk `admin@sharebite.test`. Pastikan akun admin pengganti sudah aktif dan memiliki peran `admin` sebelum menjalankannya. Untuk memeriksa hasilnya:

```sql
SELECT email, is_active
FROM users
WHERE email LIKE '%@sharebite.test';
```

Jika autentikasi Firebase aktif (`SHAREBITE_FIREBASE_API_KEY` terisi), ubah sandi admin melalui Firebase Authentication atau alur **Lupa kata sandi**. Dalam mode ini, nilai `password_hash` di MySQL hanyalah penanda dan mengubahnya tidak mengganti sandi Firebase.

Jika memakai autentikasi MySQL lokal tanpa Firebase, buat hash baru lewat terminal XAMPP:

```powershell
php -r '$p = readline("Kata sandi baru: "); echo password_hash($p, PASSWORD_DEFAULT), PHP_EOL;'
```

Salin hash yang dihasilkan ke query berikut di phpMyAdmin. Jangan menyimpan sandi asli di database:

```sql
UPDATE users
SET password_hash = 'TEMPEL_HASH_DARI_PHP'
WHERE email = 'admin@sharebite.test';
```

Tabel `user_roles` pada skema ini sudah mendukung banyak peran per akun; akun lama yang diimpor dari skema ShareBite ini sudah mempunyai relasi perannya.

**Autentikasi Firebase.** Firebase Authentication mengelola pendaftaran, login, perubahan sandi, dan email reset. MySQL tetap menyimpan profil serta data ShareBite; `firebase_uid` menghubungkan akun Firebase dengan baris pengguna.

1. Buat Firebase project, lalu aktifkan **Authentication → Sign-in method → Email/Password**.
2. Jika memakai database lama yang dibuat sebelum perubahan Firebase ini, jalankan `database/migrations/2026_12_firebase_auth.sql` satu kali. Instalasi baru dari `database/sharebite.sql` sudah memiliki kolom `firebase_uid`, jadi langkah ini dilewati.
3. Di Firebase Console → **Project settings → General**, salin Web API Key. Tambahkan ke `app/config/config.local.php` bersama alamat aplikasi:

   ```php
   define('APP_URL', 'http://localhost/ShareBite');
   define('FIREBASE_API_KEY', 'WEB_API_KEY_FIREBASE');
   ```

   `config.local.php` sudah diabaikan Git. Jangan menaruh service-account JSON di folder publik atau mengirim kredensial Firebase lewat chat.
4. Di **Authentication → Settings → Authorized domains**, pastikan `localhost` dan domain hosting nanti sudah terdaftar.
5. Di **Authentication → Templates → Password reset**, atur action URL ke `http://localhost/ShareBite/reset-password.php`. Setelah hosting, ganti ke URL HTTPS pada domain ShareBite.

Akun lama bermigrasi bertahap: pengguna bisa masuk sekali dengan kata sandi MySQL yang lama, atau meminta reset untuk menerima email Firebase. Akun demo `@sharebite.test` tidak dapat menerima email. Setelah project Firebase dikonfigurasi, restart Apache.

Persyaratan: PHP 8.1 atau lebih baru (XAMPP terbaru sudah memenuhi) dengan ekstensi `pdo_mysql`, `mbstring`, dan `fileinfo` (ketiganya aktif secara bawaan di XAMPP).

**Koneksi database.** ShareBite menggunakan MySQL di `127.0.0.1:3307` secara bawaan. Pastikan MySQL XAMPP-mu berjalan di port tersebut; bila port atau kredensial berbeda, buat file `app/config/config.local.php` (tidak perlu di-commit):

```php
<?php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3307);
define('DB_NAME', 'sharebite');
define('DB_USER', 'root');
define('DB_PASS', 'password-anda');
```

**Tanpa Apache**, cukup dari folder proyek: `php -S localhost:8000` lalu buka `http://localhost:8000/`. Pada mode ini **Terminal Log** tampil langsung di jendela terminal tersebut.

### Akun demo

| Email | Password | Peran |
|---|---|---|
| `admin@sharebite.test` | `admin123` | Admin |
| `donor1@sharebite.test` | `password123` | Donatur (Toko Roti Sinar Jaya) |
| `receiver1@sharebite.test` | `password123` | Penerima |
| `volunteer1@sharebite.test` | `password123` | Relawan |
| `multi@sharebite.test` | `password123` | Donatur + Penerima + Relawan |

Ganti semua password demo sebelum aplikasi dipakai di luar lingkungan belajar.

---

## 2. Pengguna dan fitur

| Peran | Yang dapat dilakukan |
|---|---|
| **Donatur** | Posting makanan (foto, porsi, kategori, lokasi, batas ambil, kondisi, catatan keamanan dan alergen, informasi halal opsional), mengelola antrean permintaan, melihat riwayat, **Undo** aktivitas terakhir |
| **Penerima** | Melihat catatan alergen dan informasi halal dari donatur, mencari dan memfilter makanan, mengajukan permintaan (ambil sendiri atau diantar relawan), membatalkan, mengonfirmasi makanan diterima, memberi ulasan |
| **Relawan** | Mengambil tugas pengantaran, melihat rute terpendek, memperbarui status (dijemput, diantar) |
| **Admin** | Mengelola pengguna, makanan, kategori, dan wilayah; laporan dengan grafik dan unduhan CSV; monitoring aktivitas dan log eksekusi |

Satu akun dapat memiliki beberapa peran (atur di **Profil & peran**). Semua orang dapat mendaftar. Admin memiliki akses khusus.

---

## 3. Enam struktur data

Semua ada di `app/structures/` dan ditulis sendiri dengan PHP. **Stack** dan **Queue** memakai penunjuk yang dikelola manual (tanpa `array_push`, `array_pop`, `array_shift`, maupun kelas SPL). **Linked List** dan **Tree** memakai kelas simpul (`ListNode`, `TreeNode`) dengan referensi antar simpul. **Graph** memakai daftar ketetanggaan; BFS memakai `Queue` dan DFS memakai `Stack` buatan sendiri. Pada Tree dan Graph, array PHP dipakai hanya sebagai wadah bantu (misalnya tumpukan iteratif).

| Struktur data | File | Dipakai di aplikasi | Operasi |
|---|---|---|---|
| **Stack** | `Stack.php` | Riwayat aktivitas dan tombol **Undo** (pop aktivitas teratas lalu membalik efeknya); DFS | Push, Pop, Peek, Display |
| **Queue** | `Queue.php` | Antrean permintaan per makanan (FIFO); donatur menerima yang terdepan; BFS | Enqueue, Dequeue, Peek, Display |
| **Linked List** | `LinkedList.php` | Daftar makanan donatur dan hasil **Explore Food** (pencarian dan filter) | Insert (awal/akhir/indeks), Delete, Search, Traverse |
| **Rekursif** | `Recursive.php` | Penelusuran kategori, subkategori, dan sub-subkategori; filter kategori mencakup semua turunannya | Recursive Traversal (+ faktorial, Fibonacci sebagai demo) |
| **Tree** | `Tree.php` | Hierarki kategori makanan dan wilayah Surabaya; admin menambah/menghapus lewat Tree lebih dulu | Insert, Delete, Search, Traversal (pre/post/level-order), Subtree |
| **Graph** | `Graph.php` | Kecamatan sebagai vertex, jarak sebagai edge; rute relawan, urutan "Terdekat" | Add Vertex, Add Edge, BFS, DFS, Dijkstra |

Tabel kompleksitas waktu dan ruang tiap operasi tersedia di setiap modul Lab dan di komentar kode.

---

## 4. Data Structure Lab

Buka menu **Data Structure Lab** (`/data-structure-lab/`). Enam modul struktur data menyediakan visualisasi, form input, tombol operasi, hasil eksekusi, dan tabel kompleksitas. Log eksekusi dipusatkan di **Dashboard Admin → Monitoring aktivitas**.

Eksperimen di Lab memakai **sandbox di sesi browser** sehingga tidak mengubah data aplikasi. Operasi yang gagal (misalnya Pop pada stack kosong) ditampilkan dengan pesan ramah dan tetap tercatat sebagai `FAILED`.

---

## 5. Sistem logging

Setiap operasi struktur data menghasilkan catatan otomatis ke tiga media sekaligus (`app/services/LogService.php`):

| Media | Lokasi |
|---|---|
| **Web Log** | Tersedia bagi admin di Dashboard Admin → Monitoring aktivitas |
| **Terminal Log** | Terminal `php -S` / log error Apache, serta file `storage/logs/terminal.log` |
| **Database Log** | Tabel `execution_logs`, dapat difilter admin menurut asal, struktur, dan status di Monitoring aktivitas |

Yang dicatat: ID log, waktu eksekusi, nama struktur data, jenis operasi, data input, hasil, status (`SUCCESS`/`FAILED`), dan durasi (ms). Contoh baris terminal:

```text
[STACK] PUSH activity ACT-001 SUCCESS
[QUEUE] ENQUEUE request REQ-001 SUCCESS
[LINKED LIST] INSERT food FOOD-004 (tail) SUCCESS
[RECURSIVE] FACTORIAL n = 5 SUCCESS
[TREE] SEARCH category: roti SUCCESS
[GRAPH] DIJKSTRA 31 → 18 SUCCESS
[DATABASE] INSERT categories SUCCESS
```

---

## 6. Struktur folder

```text
ShareBite/
├── app/
│   ├── config/          config.php, Database.php (PDO + prepared statement)
│   ├── controllers/     AuthController, AdminController
│   ├── models/          User, Food, Category, Location, FoodRequest, Delivery, Review
│   ├── structures/      Stack, Queue, LinkedList, Recursive, Tree, Graph (+ Loggable, StructureException)
│   ├── services/        LogService, FoodService, RequestService, DeliveryService,
│   │                    ActivityService, RouteService, StatsService, LabKit, LabViz
│   ├── views/           layout.php, components.php
│   └── helpers.php, bootstrap.php
├── public/assets/       css, js, img   (+ public/uploads/foods untuk foto)
├── dashboard/           donor/, receiver/, volunteer/, admin/
├── data-structure-lab/  index, stack, queue, linked-list, recursive, tree, graph, logs
├── database/sharebite.sql
├── storage/logs/        terminal.log
├── tests/run_structure_tests.php
└── index.php, about.php, explore.php, food.php, login.php, register.php, profile.php, logout.php
```

Database (14 tabel): `users`, `roles`, `user_roles`, `foods`, `categories`, `locations`, `requests`, `queues`, `deliveries`, `activity_logs`, `food_histories`, `execution_logs`, `reviews`, dan `password_resets`, dengan primary key dan foreign key.

---

## 7. Pengujian

```bash
php tests/run_structure_tests.php
```

Menjalankan 65 uji otomatis untuk keenam struktur data (kasus normal, underflow/overflow, ID ganda, input tidak valid, hasil BFS/DFS/Dijkstra, dan logging) tanpa memerlukan database.

---

## 8. Keamanan

- Saat Firebase aktif, Firebase Authentication mengelola kata sandi dan reset; MySQL menyimpan `firebase_uid` untuk menghubungkan akun dengan profil ShareBite. Mode lokal tanpa Firebase masih mendukung akun lama.
- Token reset lama diverifikasi secara lokal hanya selama masa berlakunya.
- Semua query memakai prepared statement (PDO).
- Setiap form POST dilindungi token CSRF; seluruh keluaran di-escape (`e()`).
- Parameter `?next=` hanya menerima path internal (mencegah open redirect).
- Unggah foto divalidasi tipe dan ukurannya (maks. 2 MB).
- Ekspor CSV menetralkan sel yang diawali `=`, `+`, `-`, `@`.
- Halaman dashboard memeriksa peran di sisi server.

---

## 9. Luaran proyek

- [x] Aplikasi website beserta source code (folder ini; siap di-push ke GitHub)
- [x] Dokumentasi penggunaan dan penjelasan struktur data (README ini dan komentar kode)
- [ ] Video demonstrasi atau presentasi
- [ ] Artikel proyek (PDF) dan bukti submit sesuai ketentuan publikasi dosen
