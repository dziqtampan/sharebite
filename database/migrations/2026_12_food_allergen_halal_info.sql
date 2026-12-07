-- Jalankan satu kali pada database ShareBite yang sudah ada.
-- Menambah catatan alergen dan informasi halal yang diisi oleh donatur.
ALTER TABLE foods
    ADD COLUMN allergen_note VARCHAR(255) NULL AFTER safety_note,
    ADD COLUMN halal_info ENUM('belum_dicantumkan','pernyataan_halal','ada_bahan_non_halal') NOT NULL DEFAULT 'belum_dicantumkan' AFTER allergen_note,
    ADD COLUMN halal_note VARCHAR(255) NULL AFTER halal_info;
