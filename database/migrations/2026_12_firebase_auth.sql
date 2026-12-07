-- Firebase Authentication menjadi sumber kredensial email/kata sandi.
-- Baris lama tetap valid; firebase_uid diisi saat migrasi bertahap.
ALTER TABLE users
    ADD COLUMN firebase_uid VARCHAR(128) NULL AFTER email,
    ADD UNIQUE KEY uq_users_firebase_uid (firebase_uid);
