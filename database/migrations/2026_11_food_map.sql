-- Jalankan satu kali pada database ShareBite yang sudah ada.
-- Menambah koordinat titik pengambilan dan jenis donatur untuk peta makanan.
ALTER TABLE foods
    ADD COLUMN latitude DECIMAL(10,7) NULL AFTER pickup_address,
    ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude,
    ADD COLUMN donor_type ENUM('restoran','toko_roti','katering','warga_komunitas') NOT NULL DEFAULT 'warga_komunitas' AFTER longitude;
