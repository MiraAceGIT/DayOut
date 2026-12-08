-- Donnees de demonstration, jouees par reset_db.sh apres seed.sql (sauf --no-demo, utilise par les tests).
-- Une journee complete le samedi 2027-01-16 pour le planning (G4B-60) : 4 evenements, dont un trajet trop long
-- (Cite U -> La Defense) et un chevauchement (expo / concert). Heures en UTC (Paris = UTC+1 en janvier).

SET NAMES utf8mb4;
SET time_zone = '+00:00';

START TRANSACTION;

INSERT INTO events
  (id, creator_id, title, slug, description, cover_image_url,
   start_at, end_at, venue_name, address_line, city, postal_code, latitude, longitude,
   capacity, price_cents, currency, is_paid, external_ticket_url,
   school_restricted, restricted_school_id, status, published_at)
VALUES
  ('d0000000-0000-0000-0000-000000000011', 'c0000000-0000-0000-0000-000000000002', 'Brunch des assos', 'brunch-des-assos-2027',
   'Les associations etudiantes se presentent autour d''un brunch : viennoiseries, jus et rencontres.', NULL,
   '2027-01-16 09:00:00', '2027-01-16 11:00:00',
   'Cafe des Assos', '12 place de la Republique', 'Paris', '75011', 48.867500, 2.363600,
   80, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-12-01 09:00:00'),

  ('d0000000-0000-0000-0000-000000000012', 'c0000000-0000-0000-0000-000000000003', 'Tournoi de baby-foot inter-ecoles', 'tournoi-baby-foot-2027',
   'Equipes de deux, phases de poules puis elimination directe. Inscription des equipes sur place.', NULL,
   '2027-01-16 12:00:00', '2027-01-16 14:30:00',
   'Cite internationale universitaire', '17 boulevard Jourdan', 'Paris', '75014', 48.819600, 2.338700,
   64, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-12-01 09:00:00'),

  ('d0000000-0000-0000-0000-000000000013', 'c0000000-0000-0000-0000-000000000004', 'Expo photo etudiante', 'expo-photo-etudiante-2027',
   'Vernissage des photos du concours inter-ecoles, en presence des laureats.', NULL,
   '2027-01-16 14:45:00', '2027-01-16 17:00:00',
   'Espace Grande Arche', '1 parvis de la Defense', 'Puteaux', '92800', 48.892600, 2.236000,
   NULL, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-12-01 09:00:00'),

  ('d0000000-0000-0000-0000-000000000014', 'c0000000-0000-0000-0000-000000000002', 'Concert de cloture', 'concert-cloture-2027',
   'Trois groupes etudiants pour finir la journee en musique.', NULL,
   '2027-01-16 16:30:00', '2027-01-16 21:00:00',
   'Peniche Concert', '7 port de la Rapee', 'Paris', '75012', 48.846000, 2.372000,
   200, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-12-01 09:00:00');

INSERT INTO event_categories (event_id, category_id) VALUES
  ('d0000000-0000-0000-0000-000000000011', 'b0000000-0000-0000-0000-000000000010'),
  ('d0000000-0000-0000-0000-000000000011', 'b0000000-0000-0000-0000-000000000008'),
  ('d0000000-0000-0000-0000-000000000012', 'b0000000-0000-0000-0000-000000000004'),
  ('d0000000-0000-0000-0000-000000000013', 'b0000000-0000-0000-0000-000000000005'),
  ('d0000000-0000-0000-0000-000000000014', 'b0000000-0000-0000-0000-000000000002');

INSERT INTO plannings (id, user_id, name, day, travel_mode) VALUES
  ('f3000000-0000-0000-0000-000000000002', 'c0000000-0000-0000-0000-000000000006', 'Samedi inter-ecoles', '2027-01-16', 'transit');

INSERT INTO planning_events (planning_id, event_id) VALUES
  ('f3000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000011'),
  ('f3000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000012'),
  ('f3000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000013'),
  ('f3000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000014');

COMMIT;
