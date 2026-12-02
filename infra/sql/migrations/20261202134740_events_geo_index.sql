-- events_geo_index
-- Ne plus modifier une fois mergee : ecrire une nouvelle migration.

-- Recherche par rayon (GET /events?lat&lng&radius, docs/adr/0001) : Event::findManyPublished() pre-filtre sur une
-- boite englobante (latitude BETWEEN ? AND ? AND longitude BETWEEN ? AND ?) avant Haversine. Sans index, toute la
-- table est parcourue ; avec, seule la bande de latitude l'est (longitude lue dans l'index).
CREATE INDEX idx_events_lat_lng ON events (latitude, longitude);
