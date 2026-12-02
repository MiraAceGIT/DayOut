-- registration_rules
-- Ne plus modifier une fois mergee : ecrire une nouvelle migration.

-- Inscription interne a un event (registrations) : en plus du bannissement et du score de fiabilite, l'adresse doit
-- etre confirmee (50305), l'event reserve a une ecole n'accepte que ses etudiants (50306) et un event payant passe
-- uniquement par sa billetterie externe (50307, clics dans paid_event_clicks). La procedure prend donc l'event :
-- elle est recreee, et les deux triggers qui l'appellent avec.

DELIMITER $$

DROP PROCEDURE IF EXISTS sp_assert_user_can_register $$
CREATE PROCEDURE sp_assert_user_can_register(IN p_user_id BIGINT UNSIGNED, IN p_event_id BIGINT UNSIGNED)
  NOT DETERMINISTIC READS SQL DATA
BEGIN
  DECLARE v_score      TINYINT UNSIGNED;
  DECLARE v_banned     TINYINT(1);
  DECLARE v_verified   TINYINT(1);
  DECLARE v_school_id  INT UNSIGNED;
  DECLARE v_is_paid    TINYINT(1);
  DECLARE v_restricted INT UNSIGNED;

  SELECT reliability_score, banned, email_verified, school_id
    INTO v_score, v_banned, v_verified, v_school_id
  FROM users WHERE id = p_user_id;

  SELECT is_paid, restricted_school_id INTO v_is_paid, v_restricted
  FROM events WHERE id = p_event_id;

  IF v_banned = 1 THEN
    SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50301, MESSAGE_TEXT = 'User is banned';
  END IF;
  IF v_verified = 0 THEN
    SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50305, MESSAGE_TEXT = 'Email address is not verified';
  END IF;
  IF v_score < 40 THEN
    SIGNAL SQLSTATE '45000'
      SET MYSQL_ERRNO = 50302, MESSAGE_TEXT = 'Reliability score too low (<40) to register';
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

-- Reprennent 12_triggers_registrations.sql, avec l'event passe a la procedure.
DROP TRIGGER IF EXISTS trg_registrations_bi $$
CREATE TRIGGER trg_registrations_bi
BEFORE INSERT ON registrations
FOR EACH ROW
BEGIN
  CALL sp_assert_user_can_register(NEW.user_id, NEW.event_id);
  CALL sp_lock_event_seat(NEW.event_id, 1);
END $$

DROP TRIGGER IF EXISTS trg_registrations_bu $$
CREATE TRIGGER trg_registrations_bu
BEFORE UPDATE ON registrations
FOR EACH ROW
BEGIN
  IF fn_registration_is_active(NEW.status)
     AND NOT (fn_registration_is_active(OLD.status) AND NEW.event_id = OLD.event_id) THEN
    IF OLD.status = 'cancelled' AND NEW.status = 'registered' THEN
      CALL sp_assert_user_can_register(NEW.user_id, NEW.event_id);
      CALL sp_lock_event_seat(NEW.event_id, 1);
    ELSE
      CALL sp_lock_event_seat(NEW.event_id, 0);
    END IF;
  END IF;
END $$

DELIMITER ;
