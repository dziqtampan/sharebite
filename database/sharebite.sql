-- =====================================================================
--  SHAREBITE — Food Sharing & Data Structure Management System
--  Skema database MySQL / MariaDB (XAMPP)  |  14 tabel
--
--  Cara impor:
--    phpMyAdmin  -> tab "Import" -> pilih file ini -> Go
--    atau CLI    -> mysql -u root < database/sharebite.sql
--
--  Akun demo (password):
--    admin@sharebite.test       admin123
--    donor1@sharebite.test      password123   (Toko Roti Sinar Jaya)
--    donor2@sharebite.test      password123   (Warung Makan Bu Sari)
--    donor3@sharebite.test      password123   (Katering Berkah Rasa)
--    receiver1@sharebite.test   password123   (Andi Pratama)
--    receiver2@sharebite.test   password123   (Siti Aminah)
--    receiver3@sharebite.test   password123   (Komunitas Peduli Sesama)
--    volunteer1@sharebite.test  password123   (Budi Santoso)
--    volunteer2@sharebite.test  password123   (Dewi Lestari: relawan + penerima)
--    multi@sharebite.test       password123   (Rizky: donatur + penerima + relawan)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS sharebite CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sharebite;
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS execution_logs;
DROP TABLE IF EXISTS food_histories;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS deliveries;
DROP TABLE IF EXISTS queues;
DROP TABLE IF EXISTS requests;
DROP TABLE IF EXISTS foods;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS user_roles;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS locations;
DROP TABLE IF EXISTS roles;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. roles — jenis peran pengguna
-- ---------------------------------------------------------------------
CREATE TABLE roles (
    id          TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(20)  NOT NULL UNIQUE,
    label       VARCHAR(40)  NOT NULL,
    description VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. locations — hierarki wilayah Surabaya (kota > wilayah > kecamatan)
--    Dipakai oleh struktur Tree (hierarki) dan Graph (jarak antar kecamatan)
-- ---------------------------------------------------------------------
CREATE TABLE locations (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT UNSIGNED NULL,
    name      VARCHAR(100) NOT NULL,
    level     ENUM('kota','wilayah','kecamatan') NOT NULL DEFAULT 'kecamatan',
    latitude  DECIMAL(9,6) NULL,
    longitude DECIMAL(9,6) NULL,
    CONSTRAINT fk_locations_parent FOREIGN KEY (parent_id) REFERENCES locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. users — data akun pengguna
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL UNIQUE,
    firebase_uid  VARCHAR(128) NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    phone         VARCHAR(30)  NULL,
    address       VARCHAR(255) NULL,
    location_id   INT UNSIGNED NULL,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. user_roles — satu akun dapat memiliki beberapa peran
-- ---------------------------------------------------------------------
CREATE TABLE user_roles (
    user_id INT UNSIGNED     NOT NULL,
    role_id TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, role_id),
    CONSTRAINT fk_user_roles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_roles_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. categories — kategori & subkategori makanan (hierarki via parent_id)
-- ---------------------------------------------------------------------
CREATE TABLE categories (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT UNSIGNED NULL,
    name      VARCHAR(100) NOT NULL,
    icon      VARCHAR(16)  NULL,
    CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. foods — data makanan
-- ---------------------------------------------------------------------
CREATE TABLE foods (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    donor_id           INT UNSIGNED NOT NULL,
    category_id        INT UNSIGNED NOT NULL,
    location_id        INT UNSIGNED NOT NULL,
    title              VARCHAR(150) NOT NULL,
    description        TEXT NULL,
    photo              VARCHAR(255) NULL,
    portions_total     SMALLINT UNSIGNED NOT NULL,
    portions_available SMALLINT UNSIGNED NOT NULL,
    pickup_deadline    DATETIME NOT NULL,
    food_condition     ENUM('segar','dimasak_hari_ini','kemasan_tertutup','beku') NOT NULL DEFAULT 'segar',
    safety_note        VARCHAR(255) NULL,
    allergen_note      VARCHAR(255) NULL,
    halal_info         ENUM('belum_dicantumkan','pernyataan_halal','ada_bahan_non_halal') NOT NULL DEFAULT 'belum_dicantumkan',
    halal_note         VARCHAR(255) NULL,
    pickup_address     VARCHAR(255) NULL,
      latitude           DECIMAL(10,7) NULL,
      longitude          DECIMAL(10,7) NULL,
      donor_type         ENUM('restoran','toko_roti','katering','warga_komunitas') NOT NULL DEFAULT 'warga_komunitas',
    allow_delivery     TINYINT(1) NOT NULL DEFAULT 1,
      donor_pays_delivery TINYINT(1) NOT NULL DEFAULT 0,
    status             ENUM('tersedia','habis','kedaluwarsa','ditutup','dihapus') NOT NULL DEFAULT 'tersedia',
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_foods_donor    FOREIGN KEY (donor_id)    REFERENCES users(id),
    CONSTRAINT fk_foods_category FOREIGN KEY (category_id) REFERENCES categories(id),
    CONSTRAINT fk_foods_location FOREIGN KEY (location_id) REFERENCES locations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. requests — permintaan makanan
-- ---------------------------------------------------------------------
CREATE TABLE requests (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    food_id              INT UNSIGNED NOT NULL,
    receiver_id          INT UNSIGNED NOT NULL,
    portions             SMALLINT UNSIGNED NOT NULL,
    method               ENUM('ambil_sendiri','antar_relawan') NOT NULL DEFAULT 'ambil_sendiri',
    delivery_location_id INT UNSIGNED NULL,
    delivery_address     VARCHAR(255) NULL,
    delivery_latitude    DECIMAL(10,7) NULL,
    delivery_longitude   DECIMAL(10,7) NULL,
    note                 VARCHAR(255) NULL,
    status               ENUM('menunggu','dikonfirmasi','ditolak','dibatalkan','selesai') NOT NULL DEFAULT 'menunggu',
    decision_note        VARCHAR(255) NULL,
    created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_requests_food     FOREIGN KEY (food_id)              REFERENCES foods(id),
    CONSTRAINT fk_requests_receiver FOREIGN KEY (receiver_id)          REFERENCES users(id),
    CONSTRAINT fk_requests_location FOREIGN KEY (delivery_location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8. queues — antrean permintaan per makanan (struktur Queue / FIFO)
--    position = nomor urut masuk; status 'antre' = masih menunggu giliran
-- ---------------------------------------------------------------------
CREATE TABLE queues (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    food_id     INT UNSIGNED NOT NULL,
    request_id  INT UNSIGNED NOT NULL UNIQUE,
    position    INT UNSIGNED NOT NULL,
    status      ENUM('antre','diproses','batal') NOT NULL DEFAULT 'antre',
    enqueued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    dequeued_at DATETIME NULL,
    CONSTRAINT fk_queues_food    FOREIGN KEY (food_id)    REFERENCES foods(id),
    CONSTRAINT fk_queues_request FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9. deliveries — pengantaran oleh relawan
-- ---------------------------------------------------------------------
CREATE TABLE deliveries (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id          INT UNSIGNED NOT NULL UNIQUE,
    volunteer_id        INT UNSIGNED NULL,
    pickup_location_id  INT UNSIGNED NOT NULL,
    dropoff_location_id INT UNSIGNED NOT NULL,
    route_path          TEXT NULL,
    distance_km         DECIMAL(7,2) NULL,
    fee_amount          INT UNSIGNED NOT NULL DEFAULT 0,
    status              ENUM('menunggu','ditugaskan','dijemput','diantar','selesai','batal') NOT NULL DEFAULT 'menunggu',
    assigned_at         DATETIME NULL,
    delivered_at        DATETIME NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_deliveries_request   FOREIGN KEY (request_id)          REFERENCES requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_deliveries_volunteer FOREIGN KEY (volunteer_id)        REFERENCES users(id),
    CONSTRAINT fk_deliveries_pickup    FOREIGN KEY (pickup_location_id)  REFERENCES locations(id),
    CONSTRAINT fk_deliveries_dropoff   FOREIGN KEY (dropoff_location_id) REFERENCES locations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 10. activity_logs — riwayat aktivitas pengguna (sumber Stack untuk Undo)
--     payload = JSON data untuk membatalkan; is_undoable=1 & is_undone=0 -> ada di Stack
-- ---------------------------------------------------------------------
CREATE TABLE activity_logs (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    action      VARCHAR(40)  NOT NULL,
    entity_type VARCHAR(30)  NOT NULL,
    entity_id   INT UNSIGNED NULL,
    description VARCHAR(255) NOT NULL,
    payload     TEXT NULL,
    is_undoable TINYINT(1) NOT NULL DEFAULT 0,
    is_undone   TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 11. food_histories — riwayat perubahan data makanan
-- ---------------------------------------------------------------------
CREATE TABLE food_histories (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    food_id    INT UNSIGNED NOT NULL,
    changed_by INT UNSIGNED NOT NULL,
    action     VARCHAR(30) NOT NULL,
    old_data   TEXT NULL,
    new_data   TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_histories_food FOREIGN KEY (food_id)    REFERENCES foods(id) ON DELETE CASCADE,
    CONSTRAINT fk_histories_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 12. execution_logs — Database Log eksekusi struktur data
-- ---------------------------------------------------------------------
CREATE TABLE execution_logs (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    executed_at    DATETIME(3)  NOT NULL,
    structure_name VARCHAR(30)  NOT NULL,
    operation      VARCHAR(40)  NOT NULL,
    input_data     TEXT NULL,
    result         TEXT NULL,
    status         ENUM('SUCCESS','FAILED') NOT NULL,
    duration_ms    DECIMAL(10,4) NOT NULL DEFAULT 0,
    user_id        INT UNSIGNED NULL,
    source         VARCHAR(10) NOT NULL DEFAULT 'app'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 13. reviews — penilaian dan ulasan penerima untuk donatur
-- ---------------------------------------------------------------------
CREATE TABLE reviews (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id  INT UNSIGNED NOT NULL UNIQUE,
    food_id     INT UNSIGNED NOT NULL,
    reviewer_id INT UNSIGNED NOT NULL,
    donor_id    INT UNSIGNED NOT NULL,
    rating      TINYINT UNSIGNED NOT NULL,
    comment     VARCHAR(500) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reviews_request  FOREIGN KEY (request_id)  REFERENCES requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_reviews_food     FOREIGN KEY (food_id)     REFERENCES foods(id),
    CONSTRAINT fk_reviews_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id),
    CONSTRAINT fk_reviews_donor    FOREIGN KEY (donor_id)    REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 14. password_resets — token sekali pakai untuk reset kata sandi
-- ---------------------------------------------------------------------
CREATE TABLE password_resets (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_password_resets_user_created (user_id, created_at),
    KEY idx_password_resets_expires (expires_at),
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Indeks pendukung
-- ---------------------------------------------------------------------
CREATE INDEX idx_foods_status_deadline ON foods (status, pickup_deadline);
CREATE INDEX idx_foods_donor           ON foods (donor_id);
CREATE INDEX idx_requests_food         ON requests (food_id, status);
CREATE INDEX idx_requests_receiver     ON requests (receiver_id);
CREATE INDEX idx_queues_food_status    ON queues (food_id, status);
CREATE INDEX idx_deliveries_status     ON deliveries (status);
CREATE INDEX idx_activity_user         ON activity_logs (user_id, is_undoable, is_undone);
CREATE INDEX idx_execlogs_structure    ON execution_logs (structure_name, status);

-- =====================================================================
--  DATA AWAL
-- =====================================================================

INSERT INTO roles (id, name, label, description) VALUES
(1, 'donor',     'Donatur',  'Mengunggah makanan berlebih dan mengelola permintaan'),
(2, 'receiver',  'Penerima', 'Mencari makanan dan mengajukan permintaan'),
(3, 'volunteer', 'Relawan',  'Mengantarkan makanan dari donatur ke penerima'),
(4, 'admin',     'Admin',    'Mengelola pengguna, makanan, kategori, wilayah, dan laporan');

-- Hierarki wilayah Kota Surabaya: kota (1) > wilayah (2-6) > 31 kecamatan (7-37)
-- Koordinat bersifat perkiraan (pusat kecamatan) dan dipakai untuk menghitung bobot jarak Graph.
INSERT INTO locations (id, parent_id, name, level, latitude, longitude) VALUES
(1,  NULL, 'Kota Surabaya',    'kota',      -7.257500, 112.752100),
(2,  1,    'Surabaya Pusat',   'wilayah',   -7.256000, 112.740000),
(3,  1,    'Surabaya Utara',   'wilayah',   -7.225000, 112.750000),
(4,  1,    'Surabaya Timur',   'wilayah',   -7.290000, 112.780000),
(5,  1,    'Surabaya Selatan', 'wilayah',   -7.310000, 112.720000),
(6,  1,    'Surabaya Barat',   'wilayah',   -7.265000, 112.660000),
(7,  2, 'Genteng',          'kecamatan', -7.257500, 112.745800),
(8,  2, 'Bubutan',          'kecamatan', -7.245500, 112.732500),
(9,  2, 'Tegalsari',        'kecamatan', -7.279000, 112.737000),
(10, 2, 'Simokerto',        'kecamatan', -7.238000, 112.751000),
(11, 3, 'Pabean Cantian',   'kecamatan', -7.220000, 112.736000),
(12, 3, 'Semampir',         'kecamatan', -7.222000, 112.760000),
(13, 3, 'Krembangan',       'kecamatan', -7.233000, 112.722000),
(14, 3, 'Kenjeran',         'kecamatan', -7.230000, 112.790000),
(15, 3, 'Bulak',            'kecamatan', -7.235000, 112.798000),
(16, 4, 'Tambaksari',       'kecamatan', -7.250000, 112.770000),
(17, 4, 'Gubeng',           'kecamatan', -7.275000, 112.750000),
(18, 4, 'Rungkut',          'kecamatan', -7.330000, 112.780000),
(19, 4, 'Tenggilis Mejoyo', 'kecamatan', -7.312000, 112.755000),
(20, 4, 'Gunung Anyar',     'kecamatan', -7.340000, 112.800000),
(21, 4, 'Sukolilo',         'kecamatan', -7.290000, 112.800000),
(22, 4, 'Mulyorejo',        'kecamatan', -7.270000, 112.800000),
(23, 5, 'Sawahan',          'kecamatan', -7.275000, 112.720000),
(24, 5, 'Wonokromo',        'kecamatan', -7.302000, 112.735000),
(25, 5, 'Karangpilang',     'kecamatan', -7.340000, 112.690000),
(26, 5, 'Dukuh Pakis',      'kecamatan', -7.290000, 112.710000),
(27, 5, 'Wiyung',           'kecamatan', -7.315000, 112.695000),
(28, 5, 'Wonocolo',         'kecamatan', -7.325000, 112.740000),
(29, 5, 'Gayungan',         'kecamatan', -7.333000, 112.725000),
(30, 5, 'Jambangan',        'kecamatan', -7.320000, 112.715000),
(31, 6, 'Tandes',           'kecamatan', -7.260000, 112.685000),
(32, 6, 'Sukomanunggal',    'kecamatan', -7.265000, 112.700000),
(33, 6, 'Asemrowo',         'kecamatan', -7.240000, 112.690000),
(34, 6, 'Benowo',           'kecamatan', -7.235000, 112.620000),
(35, 6, 'Lakarsantri',      'kecamatan', -7.300000, 112.640000),
(36, 6, 'Sambikerep',       'kecamatan', -7.280000, 112.650000),
(37, 6, 'Pakal',            'kecamatan', -7.230000, 112.645000);

-- Hierarki kategori makanan (sampai 3 tingkat)
INSERT INTO categories (id, parent_id, name, icon) VALUES
(1,  NULL, 'Makanan Berat',    '🍱'),
(2,  1,    'Nasi & Lauk',      '🍛'),
(21, 2,    'Nasi Kotak',       '🍱'),
(3,  1,    'Mie & Pasta',      '🍜'),
(4,  NULL, 'Roti & Kue',       '🍞'),
(5,  4,    'Roti',             '🥖'),
(19, 5,    'Roti Tawar',       '🍞'),
(20, 5,    'Roti Manis',       '🥐'),
(6,  4,    'Pastry',           '🥐'),
(7,  4,    'Kue Basah',        '🍰'),
(8,  4,    'Kue Kering',       '🍪'),
(9,  NULL, 'Minuman',          '🥤'),
(10, 9,    'Kopi & Teh',       '☕'),
(11, 9,    'Jus & Susu',       '🧃'),
(12, NULL, 'Buah & Sayur',     '🥗'),
(13, 12,   'Buah Segar',       '🍉'),
(14, 12,   'Sayur Segar',      '🥬'),
(15, NULL, 'Makanan Ringan',   '🍟'),
(16, 15,   'Gorengan & Camilan','🍘'),
(17, NULL, 'Bahan Makanan',    '🌾'),
(18, 17,   'Beras & Sembako',  '🍚');

-- Pengguna demo (admin123 / password123)
INSERT INTO users (id, name, email, password_hash, phone, address, location_id, is_active, created_at) VALUES
(1,  'Admin ShareBite',          'admin@sharebite.test',      '$2y$10$yP8YG6ktci2GAXSjFqSutOTXuNXvoWL3uEAUb22v8yICRtpvzlHyK', '031-5550001',  'Kantor ShareBite, Surabaya',          7,  1, DATE_SUB(NOW(), INTERVAL 30 DAY)),
(2,  'Toko Roti Sinar Jaya',     'donor1@sharebite.test',     '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6', '0812-1111-0001', 'Jl. Genteng Besar No. 21',          7,  1, DATE_SUB(NOW(), INTERVAL 25 DAY)),
(3,  'Warung Makan Bu Sari',     'donor2@sharebite.test',     '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6', '0812-1111-0002', 'Jl. Darmo Kali No. 8',              24, 1, DATE_SUB(NOW(), INTERVAL 24 DAY)),
(4,  'Katering Berkah Rasa',     'donor3@sharebite.test',     '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6', '0812-1111-0003', 'Jl. Rungkut Industri No. 15',      18, 1, DATE_SUB(NOW(), INTERVAL 22 DAY)),
(5,  'Andi Pratama',             'receiver1@sharebite.test',  '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6', '0813-2222-0001', 'Jl. Banyu Urip Wetan No. 5',       23, 1, DATE_SUB(NOW(), INTERVAL 20 DAY)),
(6,  'Siti Aminah',              'receiver2@sharebite.test',  '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6', '0813-2222-0002', 'Jl. Kenjeran No. 112',             14, 1, DATE_SUB(NOW(), INTERVAL 19 DAY)),
(7,  'Komunitas Peduli Sesama',  'receiver3@sharebite.test',  '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6', '0813-2222-0003', 'Jl. Raya Tandes No. 30',           31, 1, DATE_SUB(NOW(), INTERVAL 18 DAY)),
(8,  'Budi Santoso',             'volunteer1@sharebite.test', '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6', '0857-3333-0001', 'Jl. Gubeng Kertajaya No. 9',       17, 1, DATE_SUB(NOW(), INTERVAL 17 DAY)),
(9,  'Dewi Lestari',             'volunteer2@sharebite.test', '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6', '0857-3333-0002', 'Jl. Menganti Wiyung No. 3',        27, 1, DATE_SUB(NOW(), INTERVAL 16 DAY)),
(10, 'Rizky Maulana',            'multi@sharebite.test',      '$2y$10$2wRSgf.8zmF6Vvlt.RC84.X7a/mxa.eHweDlMZYnnZo2S4O5TKQy6', '0821-4444-0001', 'Jl. Keputih Tegal No. 12',         21, 1, DATE_SUB(NOW(), INTERVAL 15 DAY));

INSERT INTO user_roles (user_id, role_id) VALUES
(1, 4),
(2, 1), (3, 1), (4, 1),
(5, 2), (6, 2), (7, 2),
(8, 3),
(9, 3), (9, 2),
(10, 1), (10, 2), (10, 3);

-- Makanan contoh (batas waktu relatif terhadap saat impor)
INSERT INTO foods (id, donor_id, category_id, location_id, title, description, photo, portions_total, portions_available, pickup_deadline, food_condition, safety_note, pickup_address, allow_delivery, status, created_at, updated_at) VALUES
(1, 2, 20, 7,  'Roti Manis Aneka Rasa',      'Sisa produksi hari ini: roti isi cokelat, keju, dan srikaya. Masih lembut dan layak konsumsi.', NULL, 20, 14, DATE_ADD(NOW(), INTERVAL 5 HOUR),  'kemasan_tertutup', 'Dikemas plastik, diproduksi pukul 07.00. Simpan di suhu ruang.',       'Jl. Genteng Besar No. 21',     1, 'tersedia', DATE_SUB(NOW(), INTERVAL 7 HOUR),  DATE_SUB(NOW(), INTERVAL 7 HOUR)),
(2, 3, 21, 24, 'Nasi Kotak Ayam Bakar',      'Nasi putih, ayam bakar, lalapan, dan sambal. Sisa pesanan acara kantor yang dibatalkan.',       NULL, 15, 15, DATE_ADD(NOW(), INTERVAL 4 HOUR),  'dimasak_hari_ini', 'Dimasak pagi ini; sebaiknya dikonsumsi sebelum sore.',                   'Jl. Darmo Kali No. 8',         1, 'tersedia', DATE_SUB(NOW(), INTERVAL 3 HOUR),  DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(3, 4, 2,  18, 'Nasi Kuning & Lauk Komplit', 'Nasi kuning, ayam suwir, telur balado, orek tempe. Cocok untuk keluarga atau panti.',         NULL, 30, 22, DATE_ADD(NOW(), INTERVAL 6 HOUR),  'dimasak_hari_ini', 'Dimasak pukul 06.00, dikemas box individual.',                           'Jl. Rungkut Industri No. 15',  1, 'tersedia', DATE_SUB(NOW(), INTERVAL 5 HOUR),  DATE_SUB(NOW(), INTERVAL 4 HOUR)),
(4, 2, 19, 7,  'Roti Tawar Gandum',          'Roti tawar gandum utuh, belum dibuka, tanggal kedaluwarsa masih 2 hari lagi.',                  NULL, 10, 10, DATE_ADD(NOW(), INTERVAL 8 HOUR),  'kemasan_tertutup', 'Segel kemasan utuh.',                                                   'Jl. Genteng Besar No. 21',     0, 'tersedia', DATE_SUB(NOW(), INTERVAL 2 HOUR),  DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(5, 3, 16, 24, 'Gorengan Campur Hangat',     'Tahu isi, tempe mendoan, bakwan, dan pisang goreng.',                                           NULL, 25, 25, DATE_ADD(NOW(), INTERVAL 3 HOUR),  'dimasak_hari_ini', 'Digoreng siang ini. Hangatkan kembali sebelum dimakan.',                 'Jl. Darmo Kali No. 8',         1, 'tersedia', DATE_SUB(NOW(), INTERVAL 1 HOUR),  DATE_SUB(NOW(), INTERVAL 1 HOUR)),
(6, 10, 13, 21,'Buah Potong Segar',          'Semangka, melon, dan pepaya potong dalam cup. Sisa acara arisan.',                              NULL, 12, 12, DATE_ADD(NOW(), INTERVAL 10 HOUR), 'segar',            'Disimpan dalam wadah tertutup di kulkas.',                              'Jl. Keputih Tegal No. 12',     1, 'tersedia', DATE_SUB(NOW(), INTERVAL 30 MINUTE), DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(7, 4, 11, 18, 'Jus Jeruk Botolan',          'Jus jeruk botol 250 ml, kelebihan stok event.',                                                 NULL, 24, 24, DATE_ADD(NOW(), INTERVAL 12 HOUR), 'kemasan_tertutup', 'Segel tutup botol utuh, simpan dingin.',                                   'Jl. Rungkut Industri No. 15',  1, 'tersedia', DATE_SUB(NOW(), INTERVAL 90 MINUTE), DATE_SUB(NOW(), INTERVAL 90 MINUTE)),
(8, 2, 6,  7,  'Croissant & Donat',          'Croissant mentega dan donat gula, sisa produksi kemarin sore.',                                 NULL, 18, 0,  DATE_ADD(NOW(), INTERVAL 2 HOUR),  'kemasan_tertutup', 'Dikemas per box isi 6.',                                                'Jl. Genteng Besar No. 21',     0, 'habis',    DATE_SUB(NOW(), INTERVAL 9 HOUR),  DATE_SUB(NOW(), INTERVAL 4 HOUR));

INSERT INTO requests (id, food_id, receiver_id, portions, method, delivery_location_id, delivery_address, note, status, decision_note, created_at, updated_at) VALUES
(1, 1, 5, 3, 'ambil_sendiri', NULL, NULL, 'Untuk keluarga di rumah', 'menunggu', NULL, DATE_SUB(NOW(), INTERVAL 90 MINUTE), DATE_SUB(NOW(), INTERVAL 90 MINUTE)),
(2, 1, 6, 2, 'ambil_sendiri', NULL, NULL, NULL,                      'menunggu', NULL, DATE_SUB(NOW(), INTERVAL 45 MINUTE), DATE_SUB(NOW(), INTERVAL 45 MINUTE)),
(3, 3, 7, 8, 'antar_relawan', 31, 'Jl. Raya Tandes No. 30 (Sekretariat komunitas)', 'Untuk anak asuh binaan', 'dikonfirmasi', NULL, DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(4, 8, 5, 10,'ambil_sendiri', NULL, NULL, NULL,                      'selesai',  NULL, DATE_SUB(NOW(), INTERVAL 8 HOUR), DATE_SUB(NOW(), INTERVAL 6 HOUR)),
(5, 8, 6, 8, 'ambil_sendiri', NULL, NULL, NULL,                      'selesai',  NULL, DATE_SUB(NOW(), INTERVAL 7 HOUR), DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(6, 1, 7, 6, 'ambil_sendiri', NULL, NULL, NULL,                      'selesai',  NULL, DATE_SUB(NOW(), INTERVAL 6 HOUR), DATE_SUB(NOW(), INTERVAL 5 HOUR));

INSERT INTO queues (id, food_id, request_id, position, status, enqueued_at, dequeued_at) VALUES
(1, 8, 4, 1, 'diproses', DATE_SUB(NOW(), INTERVAL 8 HOUR),    DATE_SUB(NOW(), INTERVAL 7 HOUR)),
(2, 8, 5, 2, 'diproses', DATE_SUB(NOW(), INTERVAL 7 HOUR),    DATE_SUB(NOW(), INTERVAL 6 HOUR)),
(3, 1, 6, 1, 'diproses', DATE_SUB(NOW(), INTERVAL 6 HOUR),    DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(4, 3, 3, 1, 'diproses', DATE_SUB(NOW(), INTERVAL 3 HOUR),    DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(5, 1, 1, 2, 'antre',    DATE_SUB(NOW(), INTERVAL 90 MINUTE), NULL),
(6, 1, 2, 3, 'antre',    DATE_SUB(NOW(), INTERVAL 45 MINUTE), NULL);

INSERT INTO deliveries (id, request_id, volunteer_id, pickup_location_id, dropoff_location_id, route_path, distance_km, status, assigned_at, delivered_at, created_at, updated_at) VALUES
(1, 3, NULL, 18, 31, NULL, NULL, 'menunggu', NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 HOUR), DATE_SUB(NOW(), INTERVAL 2 HOUR));

INSERT INTO reviews (id, request_id, food_id, reviewer_id, donor_id, rating, comment, created_at) VALUES
(1, 4, 8, 5, 2, 5, 'Croissant-nya masih segar dan enak, terima kasih banyak!', DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(2, 5, 8, 6, 2, 4, 'Donatnya enak, pengambilan lancar.',                       DATE_SUB(NOW(), INTERVAL 4 HOUR));

INSERT INTO food_histories (food_id, changed_by, action, old_data, new_data, created_at) VALUES
(1, 2,  'buat', NULL, '{"title":"Roti Manis Aneka Rasa","portions_total":20}',      DATE_SUB(NOW(), INTERVAL 7 HOUR)),
(2, 3,  'buat', NULL, '{"title":"Nasi Kotak Ayam Bakar","portions_total":15}',      DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(3, 4,  'buat', NULL, '{"title":"Nasi Kuning & Lauk Komplit","portions_total":30}', DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(8, 2,  'buat', NULL, '{"title":"Croissant & Donat","portions_total":18}',          DATE_SUB(NOW(), INTERVAL 9 HOUR));

-- Riwayat aktivitas contoh (tidak masuk Stack Undo karena is_undoable = 0)
INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, payload, is_undoable, is_undone, created_at) VALUES
(2, 'food_create',    'food',    1, 'Memposting makanan "Roti Manis Aneka Rasa"',  NULL, 0, 0, DATE_SUB(NOW(), INTERVAL 7 HOUR)),
(3, 'food_create',    'food',    2, 'Memposting makanan "Nasi Kotak Ayam Bakar"',  NULL, 0, 0, DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(4, 'food_create',    'food',    3, 'Memposting makanan "Nasi Kuning & Lauk Komplit"', NULL, 0, 0, DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(5, 'request_create', 'request', 1, 'Mengajukan 3 porsi "Roti Manis Aneka Rasa"',  NULL, 0, 0, DATE_SUB(NOW(), INTERVAL 90 MINUTE)),
(6, 'request_create', 'request', 2, 'Mengajukan 2 porsi "Roti Manis Aneka Rasa"',  NULL, 0, 0, DATE_SUB(NOW(), INTERVAL 45 MINUTE)),
(7, 'request_create', 'request', 3, 'Mengajukan 8 porsi "Nasi Kuning & Lauk Komplit"', NULL, 0, 0, DATE_SUB(NOW(), INTERVAL 3 HOUR));
