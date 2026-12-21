-- reliability_score
-- Ne plus modifier une fois mergee : ecrire une nouvelle migration.
-- Score de fiabilite (G4B-75, D14). Bareme et niveaux : back/src/Model/EventRegistration/Reliability/.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- 1. Les nouveaux comptes demarrent a 60 points ; les comptes existants gardent leur score.
--    Une pause (score de 29 ou moins) bloque les inscriptions gratuites jusqu'a cette date (UTC).
ALTER TABLE users
  ALTER COLUMN reliability_score SET DEFAULT 60,
  ADD COLUMN reliability_paused_until DATETIME NULL AFTER reliability_score;

-- 2. Journal du score :
--    - une fin de pause (score remis a 45) n'est liee a aucun evenement : event_id devient facultatif ;
--    - une meme presence, absence ou correction n'est jamais comptee deux fois (recalcul rejouable sans risque).
--      Les fins de pause ont event_id NULL : la cle unique ne les limite pas ;
--    - is_joker marque l'absence effacee par le joker (une par annee scolaire, remis le 1er septembre).
ALTER TABLE attendance_events
  MODIFY COLUMN event_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  MODIFY COLUMN kind ENUM('attended','no_show','cancelled_late','paid_click','corrected','pause_ended') NOT NULL,
  ADD COLUMN is_joker TINYINT(1) NOT NULL DEFAULT 0 AFTER score_delta,
  ADD UNIQUE KEY uk_att_user_event_kind (user_id, event_id, kind);

-- 3. Le trigger d'inscription ne refuse plus que les comptes en pause (score de 0 a 29), comme le PHP.
--    Le reste de la procedure est inchange (copie de schema/09_routines.sql).
DELIMITER $$

DROP PROCEDURE IF EXISTS sp_assert_user_can_register $$
CREATE PROCEDURE sp_assert_user_can_register(IN p_user_id CHAR(36), IN p_event_id CHAR(36))
  NOT DETERMINISTIC READS SQL DATA
BEGIN
  DECLARE v_role       VARCHAR(16);
  DECLARE v_score      TINYINT UNSIGNED;
  DECLARE v_banned     TINYINT(1);
  DECLARE v_verified   TINYINT(1);
  DECLARE v_school_id  CHAR(36);
  DECLARE v_is_paid    TINYINT(1);
  DECLARE v_restricted CHAR(36);

  SELECT role, reliability_score, banned, email_verified, school_id
    INTO v_role, v_score, v_banned, v_verified, v_school_id
  FROM users WHERE id = p_user_id;

  SELECT is_paid, restricted_school_id INTO v_is_paid, v_restricted
  FROM events WHERE id = p_event_id;

  IF v_role = 'admin' THEN
    SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50308, MESSAGE_TEXT = 'Admin accounts cannot register to events';
  END IF;
  IF v_banned = 1 THEN
    SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50301, MESSAGE_TEXT = 'User is banned';
  END IF;
  IF v_verified = 0 THEN
    SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50305, MESSAGE_TEXT = 'Email address is not verified';
  END IF;
  IF v_score < 30 THEN
    SIGNAL SQLSTATE '45000'
      SET MYSQL_ERRNO = 50302, MESSAGE_TEXT = 'Reliability score too low (<30): registrations paused';
  END IF;
  IF v_is_paid = 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MYSQL_ERRNO = 50307, MESSAGE_TEXT = 'Paid event: book through its external ticketing';
  END IF;
  -- <=> : un compte sans ecole (admin) n'entre pas non plus dans un event reserve.
  IF v_restricted IS NOT NULL AND NOT (v_school_id <=> v_restricted) THEN
    SIGNAL SQLSTATE '45000'
      SET MYSQL_ERRNO = 50306, MESSAGE_TEXT = 'Event is restricted to another school';
  END IF;
END $$

DELIMITER ;
