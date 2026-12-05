-- add_transit_stop_lines
-- Ne plus modifier une fois mergee : ecrire une nouvelle migration.

-- Copie locale du referentiel IDFM "arrets-lignes" (open data, sans cle) : une ligne par couple arret / ligne.
-- Remplie par back/bin/import-transit-stops.php ; LocalStopProvider y cherche les arrets proches d'un evenement
-- (boite englobante sur l'index lat/lng, puis Haversine), sans appel a l'API PRIM ni quota.
-- mode : valeur de TransitMode (metro, train, tram, bus), deja normalisee a l'import.
CREATE TABLE transit_stop_lines (
  stop_id    VARCHAR(32)  CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  line_id    VARCHAR(32)  CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  stop_name  VARCHAR(255) NOT NULL,
  line_code  VARCHAR(64)  NOT NULL,
  mode       VARCHAR(16)  CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  latitude   DECIMAL(9,6) NOT NULL,
  longitude  DECIMAL(9,6) NOT NULL,
  PRIMARY KEY (stop_id, line_id),
  KEY idx_transit_stop_lines_lat_lng (latitude, longitude)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
