-- events_capacity_guard
-- Ne plus modifier une fois mergee : ecrire une nouvelle migration.

-- PATCH /events/{id} ne peut pas faire passer capacity sous registered_count, meme si une inscription arrive entre
-- la lecture et l'ecriture du service : dernier filet en base, avec un code propre (50203 -> 422) plutot que le CHECK
-- chk_events_regcount (4025, message generique). registered_count ne change que sous le verrou de sp_lock_event_seat.

DELIMITER $$

DROP PROCEDURE IF EXISTS sp_assert_event_capacity $$
CREATE PROCEDURE sp_assert_event_capacity(IN p_capacity INT UNSIGNED, IN p_registered INT UNSIGNED)
  DETERMINISTIC NO SQL
BEGIN
  IF p_capacity IS NOT NULL AND p_capacity < p_registered THEN
    SIGNAL SQLSTATE '45000'
      SET MYSQL_ERRNO = 50203, MESSAGE_TEXT = 'capacity cannot be below registered_count';
  END IF;
END $$

-- Reprend trg_events_bu (11_triggers_events.sql) et y ajoute la capacite.
DROP TRIGGER IF EXISTS trg_events_bu $$
CREATE TRIGGER trg_events_bu
BEFORE UPDATE ON events
FOR EACH ROW
BEGIN
  IF NOT (NEW.school_restricted <=> OLD.school_restricted
          AND NEW.restricted_school_id <=> OLD.restricted_school_id) THEN
    CALL sp_assert_event_restriction(NEW.school_restricted, NEW.restricted_school_id);
  END IF;
  IF NOT (NEW.capacity <=> OLD.capacity AND NEW.registered_count <=> OLD.registered_count) THEN
    CALL sp_assert_event_capacity(NEW.capacity, NEW.registered_count);
  END IF;
END $$

DELIMITER ;
