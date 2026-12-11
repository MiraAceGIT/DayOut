-- registration_check_in_token
-- Ne plus modifier une fois mergee : ecrire une nouvelle migration.
-- Le code d'entree doit pouvoir etre reaffiche (QR code dans « Mes evenements ») : un hash ne suffit plus (ADR 0007).
-- Les inscriptions existantes recoivent un nouveau code ; les anciens n'ont jamais ete montres a personne.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

ALTER TABLE registrations
  ADD COLUMN check_in_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER status;

UPDATE registrations SET check_in_token = LOWER(HEX(RANDOM_BYTES(16)));

ALTER TABLE registrations
  MODIFY COLUMN check_in_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ADD UNIQUE KEY uk_reg_check_in_token (check_in_token),
  DROP KEY uk_reg_qr,
  DROP COLUMN qr_code_hash,
  DROP KEY idx_reg_status,
  -- Cloture des presences : inscriptions encore « registered » des evenements termines.
  ADD KEY idx_reg_status_event (status, event_id);
