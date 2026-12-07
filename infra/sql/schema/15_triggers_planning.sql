-- Limite d'evenements par planning, garantie meme pour deux ajouts simultanes (verrou dans la procedure).

DELIMITER $$

DROP TRIGGER IF EXISTS trg_planning_events_bi $$
CREATE TRIGGER trg_planning_events_bi
BEFORE INSERT ON planning_events
FOR EACH ROW
BEGIN
  CALL sp_assert_planning_room(NEW.planning_id);
END $$

DELIMITER ;
