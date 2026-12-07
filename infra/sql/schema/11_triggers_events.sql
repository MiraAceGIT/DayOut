DELIMITER $$

-- Trigger car CHECK impossible sur une colonne FK (cf. 14_triggers_fk_checks.sql).
DROP TRIGGER IF EXISTS trg_events_bi $$
CREATE TRIGGER trg_events_bi
BEFORE INSERT ON events
FOR EACH ROW
BEGIN
  CALL sp_assert_event_restriction(NEW.school_restricted, NEW.restricted_school_id);
END $$

-- Revalide seulement ce qui change : un UPDATE de registered_count seul ne revalide pas la restriction.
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
