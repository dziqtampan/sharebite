-- Jalankan satu kali pada database ShareBite yang sudah ada.
-- Menyimpan sponsor ongkir dari donatur dan tawaran ongkir relawan.
ALTER TABLE foods
    ADD COLUMN donor_pays_delivery TINYINT(1) NOT NULL DEFAULT 0 AFTER allow_delivery;

ALTER TABLE deliveries
    ADD COLUMN fee_amount INT UNSIGNED NOT NULL DEFAULT 0 AFTER distance_km;
