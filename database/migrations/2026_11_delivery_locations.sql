-- Menambah koordinat titik pengantaran spesifik untuk permintaan dan relawan.
ALTER TABLE requests
    ADD COLUMN delivery_latitude DECIMAL(10,7) NULL AFTER delivery_address,
    ADD COLUMN delivery_longitude DECIMAL(10,7) NULL AFTER delivery_latitude;
