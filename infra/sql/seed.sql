-- Les events passes (8, 9) sont inseres en 'published' puis passes en 'archived' en fin de
-- script, sinon trg_registrations_bi refuse les inscriptions sur un event non 'published'.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

START TRANSACTION;

INSERT INTO schools (id, name, short_name, email_domain, city, latitude, longitude, active) VALUES
  ('a0000000-0000-0000-0000-000000000001', 'ISEP - Institut Superieur d''Electronique de Paris', 'ISEP',          'isep.fr',             'Issy-les-Moulineaux', 48.824300, 2.281000, 1),
  ('a0000000-0000-0000-0000-000000000002', 'EPITA',                                              'EPITA',         'epita.fr',            'Le Kremlin-Bicetre',  48.815600, 2.363000, 1),
  ('a0000000-0000-0000-0000-000000000003', 'EPITECH',                                            'EPITECH',       'epitech.eu',          'Paris',               48.815600, 2.363000, 1),
  ('a0000000-0000-0000-0000-000000000004', 'CentraleSupelec',                                    'CentraleSupelec','student-cs.fr',      'Gif-sur-Yvette',      48.709400, 2.165600, 1),
  ('a0000000-0000-0000-0000-000000000005', 'Ecole Polytechnique',                                'X',             'polytechnique.edu',   'Palaiseau',           48.712800, 2.211800, 1),
  ('a0000000-0000-0000-0000-000000000006', 'Telecom Paris',                                      'Telecom Paris', 'telecom-paris.fr',    'Palaiseau',           48.713500, 2.200000, 1),
  ('a0000000-0000-0000-0000-000000000007', 'Telecom SudParis',                                   'TSP',           'telecom-sudparis.eu', 'Evry',                48.625100, 2.443300, 1),
  ('a0000000-0000-0000-0000-000000000008', 'ENSTA Paris',                                        'ENSTA',         'ensta-paris.fr',      'Palaiseau',           48.711000, 2.218500, 1),
  ('a0000000-0000-0000-0000-000000000009', 'Mines Paris',                                        'Mines',         'minesparis.psl.eu',   'Paris',               48.845900, 2.339500, 1),
  ('a0000000-0000-0000-0000-000000000010', 'Ecole des Ponts ParisTech',                          'Ponts',         'enpc.fr',             'Marne-la-Vallee',     48.841000, 2.588000, 1),
  ('a0000000-0000-0000-0000-000000000011', 'ESIEE Paris',                                        'ESIEE',         'esiee.fr',            'Noisy-le-Grand',      48.839000, 2.588000, 1),
  ('a0000000-0000-0000-0000-000000000012', 'ESILV',                                              'ESILV',         'devinci.fr',          'Courbevoie',          48.892100, 2.237500, 1),
  ('a0000000-0000-0000-0000-000000000013', 'EFREI Paris',                                        'EFREI',         'efrei.net',           'Villejuif',           48.788300, 2.363000, 1),
  ('a0000000-0000-0000-0000-000000000014', 'UTC - Compiegne',                                    'UTC',           'etu.utc.fr',          'Compiegne',           49.417500, 2.823300, 1),
  ('a0000000-0000-0000-0000-000000000015', 'INSA Lyon',                                          'INSA Lyon',     'insa-lyon.fr',        'Villeurbanne',        45.782700, 4.878000, 1);

INSERT INTO categories (id, slug, label, icon, active) VALUES
  ('b0000000-0000-0000-0000-000000000001', 'soiree',       'Soiree',           'party',       1),
  ('b0000000-0000-0000-0000-000000000002', 'concert',      'Concert',          'music',       1),
  ('b0000000-0000-0000-0000-000000000003', 'conference',   'Conference',       'mic',         1),
  ('b0000000-0000-0000-0000-000000000004', 'sport',        'Sport',            'activity',    1),
  ('b0000000-0000-0000-0000-000000000005', 'culture',      'Culture',          'book',        1),
  ('b0000000-0000-0000-0000-000000000006', 'gaming',       'Gaming / Esport',  'gamepad',     1),
  ('b0000000-0000-0000-0000-000000000007', 'tech',         'Tech / Hackathon', 'cpu',         1),
  ('b0000000-0000-0000-0000-000000000008', 'bde',          'BDE / Association', 'users',      1),
  ('b0000000-0000-0000-0000-000000000009', 'exterieur',    'Exterieur',        'tree',        1),
  ('b0000000-0000-0000-0000-000000000010', 'gastronomie',  'Gastronomie',      'utensils',    1),
  ('b0000000-0000-0000-0000-000000000011', 'afterwork',    'Afterwork',        'glass',       0);

INSERT INTO users
  (id, email, email_domain, password_hash, first_name, last_name, birth_date, phone,
   school_id, role, creator_status, email_verified, email_verified_at, reliability_score)
VALUES
  ('c0000000-0000-0000-0000-000000000001', 'admin@dayout.local', 'dayout.local',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Alice',  'Admin',      '1990-04-12', '+33600000001',
       NULL, 'admin', 'none', 1, NOW(), 100),

  ('c0000000-0000-0000-0000-000000000002', 'bde.isep@isep.fr', 'isep.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'BDE',    'ISEP',       '2001-09-01', '+33600000002',
       'a0000000-0000-0000-0000-000000000001', 'creator', 'approved', 1, NOW(), 100),
  ('c0000000-0000-0000-0000-000000000003', 'orga.epita@epita.fr', 'epita.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Clement','Epita',      '2000-05-21', '+33600000003',
       'a0000000-0000-0000-0000-000000000002', 'creator', 'approved', 1, NOW(), 100),
  ('c0000000-0000-0000-0000-000000000004', 'events@epitech.eu', 'epitech.eu',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Diane',  'Epitech',    '2001-02-14', '+33600000004',
       'a0000000-0000-0000-0000-000000000003', 'creator', 'approved', 1, NOW(), 100),

  ('c0000000-0000-0000-0000-000000000005', 'pending@efrei.net', 'efrei.net',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Enzo',   'Pending',    '2002-11-30', '+33600000005',
       'a0000000-0000-0000-0000-000000000013', 'participant', 'pending', 1, NOW(), 100),

  ('c0000000-0000-0000-0000-000000000006', 'yovanne@isep.fr', 'isep.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Yovanne','Ponnou',     '2003-03-15', '+33600000006',
       'a0000000-0000-0000-0000-000000000001', 'participant', 'none', 1, NOW(), 100),
  ('c0000000-0000-0000-0000-000000000007', 'leo.martin@isep.fr', 'isep.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Leo',    'Martin',     '2003-07-22', '+33600000007',
       'a0000000-0000-0000-0000-000000000001', 'participant', 'none', 1, NOW(), 95),
  ('c0000000-0000-0000-0000-000000000008', 'maya.dupont@isep.fr', 'isep.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Maya',   'Dupont',     '2003-01-05', '+33600000008',
       'a0000000-0000-0000-0000-000000000001', 'participant', 'none', 1, NOW(), 90),

  ('c0000000-0000-0000-0000-000000000009', 'ines.rousseau@epita.fr', 'epita.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Ines',   'Rousseau',   '2002-10-11', '+33600000009',
       'a0000000-0000-0000-0000-000000000002', 'participant', 'none', 1, NOW(), 85),
  ('c0000000-0000-0000-0000-000000000010', 'arthur.chen@epitech.eu', 'epitech.eu',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Arthur', 'Chen',       '2002-06-08', '+33600000010',
       'a0000000-0000-0000-0000-000000000003', 'participant', 'none', 1, NOW(), 80),
  ('c0000000-0000-0000-0000-000000000011', 'sofia.lopez@student-cs.fr', 'student-cs.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Sofia',  'Lopez',      '2003-12-19', '+33600000011',
       'a0000000-0000-0000-0000-000000000004', 'participant', 'none', 1, NOW(), 75),
  ('c0000000-0000-0000-0000-000000000012', 'tom.bernard@telecom-paris.fr', 'telecom-paris.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Tom',    'Bernard',    '2001-08-27', '+33600000012',
       'a0000000-0000-0000-0000-000000000006', 'participant', 'none', 1, NOW(), 70),

  ('c0000000-0000-0000-0000-000000000013', 'risky@esiee.fr', 'esiee.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Ryan',   'Risky',      '2002-04-04', '+33600000013',
       'a0000000-0000-0000-0000-000000000011', 'participant', 'none', 1, NOW(), 30),

  ('c0000000-0000-0000-0000-000000000014', 'unverified@devinci.fr', 'devinci.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Nora',   'Unverified', '2003-11-02', '+33600000014',
       'a0000000-0000-0000-0000-000000000012', 'participant', 'none', 0, NULL, 100);

INSERT INTO creator_profiles
  (user_id, display_name, description, website_url, instagram_handle,
   submitted_at, reviewed_at, reviewed_by, review_notes)
VALUES
  ('c0000000-0000-0000-0000-000000000002', 'BDE ISEP', 'Bureau des Eleves de l''ISEP - soirees, voyages, afterworks.',
      'https://bde.isep.fr',   '@bde_isep',
      '2025-09-01 10:00:00', '2025-09-02 09:30:00', 'c0000000-0000-0000-0000-000000000001', 'Validated - official BDE account.'),
  ('c0000000-0000-0000-0000-000000000003', 'Orga EPITA', 'Equipe evenementielle de l''EPITA.',
      'https://assos.epita.fr',' @orga_epita',
      '2025-09-03 14:00:00', '2025-09-03 18:00:00', 'c0000000-0000-0000-0000-000000000001', 'Approved.'),
  ('c0000000-0000-0000-0000-000000000004', 'Epitech Events', 'Pole evenementiel Epitech Paris.',
      'https://events.epitech.eu','@epitech_events',
      '2025-09-05 11:20:00', '2025-09-06 10:15:00', 'c0000000-0000-0000-0000-000000000001', 'Approved.'),
  ('c0000000-0000-0000-0000-000000000005', 'EFREI Afterwork','Candidat organisateur - afterworks EFREI.',
      NULL, '@efrei_after',
      '2026-10-10 16:00:00', NULL, NULL, NULL);

INSERT INTO user_interests (user_id, category_id) VALUES
  ('c0000000-0000-0000-0000-000000000006', 'b0000000-0000-0000-0000-000000000001'),
  ('c0000000-0000-0000-0000-000000000006', 'b0000000-0000-0000-0000-000000000002'),
  ('c0000000-0000-0000-0000-000000000006', 'b0000000-0000-0000-0000-000000000007'),
  ('c0000000-0000-0000-0000-000000000007', 'b0000000-0000-0000-0000-000000000001'),
  ('c0000000-0000-0000-0000-000000000007', 'b0000000-0000-0000-0000-000000000004'),
  ('c0000000-0000-0000-0000-000000000008', 'b0000000-0000-0000-0000-000000000003'),
  ('c0000000-0000-0000-0000-000000000008', 'b0000000-0000-0000-0000-000000000005'),
  ('c0000000-0000-0000-0000-000000000008', 'b0000000-0000-0000-0000-000000000010'),
  ('c0000000-0000-0000-0000-000000000009', 'b0000000-0000-0000-0000-000000000006'),
  ('c0000000-0000-0000-0000-000000000009', 'b0000000-0000-0000-0000-000000000007'),
  ('c0000000-0000-0000-0000-000000000010', 'b0000000-0000-0000-0000-000000000002'),
  ('c0000000-0000-0000-0000-000000000010', 'b0000000-0000-0000-0000-000000000007'),
  ('c0000000-0000-0000-0000-000000000011', 'b0000000-0000-0000-0000-000000000003'),
  ('c0000000-0000-0000-0000-000000000011', 'b0000000-0000-0000-0000-000000000005'),
  ('c0000000-0000-0000-0000-000000000012', 'b0000000-0000-0000-0000-000000000004'),
  ('c0000000-0000-0000-0000-000000000012', 'b0000000-0000-0000-0000-000000000009');

INSERT INTO events
  (id, creator_id, title, slug, description, cover_image_url,
   start_at, end_at, venue_name, address_line, city, postal_code, latitude, longitude,
   capacity, price_cents, currency, is_paid, external_ticket_url,
   school_restricted, restricted_school_id, status, published_at)
VALUES
  ('d0000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000002', 'Soiree de rentree ISEP 2026', 'soiree-rentree-isep-2026',
   'La soiree qui lance l''annee a l''ISEP. DJ set, open bar soft, animations.', NULL,
   '2026-11-07 20:00:00','2026-11-08 02:00:00',
   'Le Rooftop', '28 rue Notre-Dame-des-Victoires', 'Paris', '75002', 48.868900, 2.341000,
   250, 0, 'EUR', 0, NULL,
   1, 'a0000000-0000-0000-0000-000000000001', 'published', '2026-10-01 09:00:00'),

  ('d0000000-0000-0000-0000-000000000002', 'c0000000-0000-0000-0000-000000000003', 'Conference : IA, emploi et societe', 'conf-ia-emploi-societe',
   'Table ronde avec chercheurs INRIA et DRH tech sur l''impact de l''IA.', NULL,
   '2026-11-14 18:30:00','2026-11-14 20:30:00',
   'Amphi Jaures', '14-16 rue Voltaire', 'Le Kremlin-Bicetre', '94270', 48.815600, 2.363000,
   180, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-10-05 10:00:00'),

  ('d0000000-0000-0000-0000-000000000003', 'c0000000-0000-0000-0000-000000000004', 'Hackathon DayOut 48h', 'hackathon-dayout-48h',
   '48h non-stop pour pitcher la meilleure idee etudiante. Jury, prix, pizzas.', NULL,
   '2026-11-21 09:00:00','2026-11-23 09:00:00',
   'Epitech Paris', '14-16 rue Voltaire', 'Paris', '75011', 48.853000, 2.389500,
   120, 1500, 'EUR', 1, 'https://billetterie.example.com/hackathon-dayout',
   0, NULL, 'published', '2026-10-08 12:00:00'),

  ('d0000000-0000-0000-0000-000000000004', 'c0000000-0000-0000-0000-000000000003', 'Concert Jazz Etudiant', 'concert-jazz-etudiant',
   'Scene ouverte jazz avec les formations etudiantes des conservatoires.', NULL,
   '2026-11-28 20:00:00','2026-11-28 23:30:00',
   'Petit Bain', '7 Port de la Gare', 'Paris', '75013', 48.835700, 2.376400,
   200, 800, 'EUR', 1, 'https://billetterie.example.com/jazz-etu',
   0, NULL, 'published', '2026-10-10 14:00:00'),

  ('d0000000-0000-0000-0000-000000000005', 'c0000000-0000-0000-0000-000000000004', 'Tournoi League of Legends inter-ecoles', 'tournoi-lol-inter-ecoles',
   'Tournoi 5v5 BO3 entre ecoles d''ingenieurs. Stream Twitch officiel.', NULL,
   '2026-12-05 10:00:00','2026-12-05 20:00:00',
   'Esport Arena', '45 rue de la Victoire', 'Paris', '75009', 48.874800, 2.334700,
   160, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-10-11 09:00:00'),

  ('d0000000-0000-0000-0000-000000000006', 'c0000000-0000-0000-0000-000000000002', 'Afterwork BDE ISEP', 'afterwork-bde-isep-nov',
   'Afterwork mensuel du BDE au bar partenaire.', NULL,
   '2026-10-30 19:00:00','2026-10-30 23:00:00',
   'Le Comptoir', '12 avenue Pasteur', 'Issy-les-Moulineaux', '92130', NULL, NULL,
   80, 0, 'EUR', 0, NULL,
   1, 'a0000000-0000-0000-0000-000000000001', 'published', '2026-10-12 11:00:00'),

  ('d0000000-0000-0000-0000-000000000007', 'c0000000-0000-0000-0000-000000000002', 'Course inter-campus 10km', 'course-inter-campus-10km',
   '10 km solidaire reliant plusieurs campus. T-shirt offert.', NULL,
   '2026-12-12 09:30:00','2026-12-12 12:30:00',
   'Parc Suzanne-Lenglen', 'Boulevard des Freres-Voisin', 'Paris', '75015', 48.831500, 2.272900,
   300, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-10-13 10:00:00'),

  ('d0000000-0000-0000-0000-000000000008', 'c0000000-0000-0000-0000-000000000003', 'Soiree Halloween EPITA', 'soiree-halloween-epita-2026',
   'Soiree deguisee, concours du meilleur costume.', NULL,
   '2026-10-10 20:00:00','2026-10-11 02:00:00',
   'Salle des fetes', '14-16 rue Voltaire', 'Le Kremlin-Bicetre', '94270', 48.815600, 2.363000,
   150, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-09-20 10:00:00'),

  ('d0000000-0000-0000-0000-000000000009', 'c0000000-0000-0000-0000-000000000004', 'Meetup Dev Web Octobre', 'meetup-dev-web-oct-2026',
   'Meetup mensuel dev web - React, Node, bonnes pratiques.', NULL,
   '2026-10-05 19:00:00','2026-10-05 22:00:00',
   'Station F', '5 Parvis Alan Turing', 'Paris', '75013', 48.834100, 2.370700,
   100, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-09-15 10:00:00'),

  ('d0000000-0000-0000-0000-000000000010', 'c0000000-0000-0000-0000-000000000002', 'Gala BDE ISEP 2027 (brouillon)', 'gala-bde-isep-2027',
   'En preparation - gala annuel du BDE ISEP.', NULL,
   '2027-03-14 20:00:00','2027-03-15 03:00:00',
   'Pavillon Vendome', 'A definir', 'Paris', '75000', NULL, NULL,
   400, 4500, 'EUR', 1, NULL,
   1, 'a0000000-0000-0000-0000-000000000001', 'draft', NULL);

INSERT INTO event_categories (event_id, category_id) VALUES
  ('d0000000-0000-0000-0000-000000000001', 'b0000000-0000-0000-0000-000000000001'),
  ('d0000000-0000-0000-0000-000000000001', 'b0000000-0000-0000-0000-000000000008'),
  ('d0000000-0000-0000-0000-000000000002', 'b0000000-0000-0000-0000-000000000003'),
  ('d0000000-0000-0000-0000-000000000002', 'b0000000-0000-0000-0000-000000000007'),
  ('d0000000-0000-0000-0000-000000000003', 'b0000000-0000-0000-0000-000000000007'),
  ('d0000000-0000-0000-0000-000000000004', 'b0000000-0000-0000-0000-000000000002'),
  ('d0000000-0000-0000-0000-000000000004', 'b0000000-0000-0000-0000-000000000005'),
  ('d0000000-0000-0000-0000-000000000005', 'b0000000-0000-0000-0000-000000000006'),
  ('d0000000-0000-0000-0000-000000000006', 'b0000000-0000-0000-0000-000000000011'),
  ('d0000000-0000-0000-0000-000000000007', 'b0000000-0000-0000-0000-000000000004'),
  ('d0000000-0000-0000-0000-000000000007', 'b0000000-0000-0000-0000-000000000009'),
  ('d0000000-0000-0000-0000-000000000008', 'b0000000-0000-0000-0000-000000000001'),
  ('d0000000-0000-0000-0000-000000000009', 'b0000000-0000-0000-0000-000000000007'),
  ('d0000000-0000-0000-0000-000000000010', 'b0000000-0000-0000-0000-000000000001'),
  ('d0000000-0000-0000-0000-000000000010', 'b0000000-0000-0000-0000-000000000008');

INSERT INTO registrations
  (id, event_id, user_id, status, qr_code_hash, registered_at, cancelled_at, checked_in_at)
VALUES
  ('e0000000-0000-0000-0000-000000000001', 'd0000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000006', 'registered', 'a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1', '2026-10-02 10:00:00', NULL, NULL),
  ('e0000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000007', 'registered', 'a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2', '2026-10-02 10:15:00', NULL, NULL),
  ('e0000000-0000-0000-0000-000000000003', 'd0000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000008', 'registered', 'a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3', '2026-10-02 10:30:00', NULL, NULL),
  ('e0000000-0000-0000-0000-000000000004', 'd0000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000002', 'registered', 'a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4', '2026-10-02 11:00:00', NULL, NULL),

  ('e0000000-0000-0000-0000-000000000005', 'd0000000-0000-0000-0000-000000000002', 'c0000000-0000-0000-0000-000000000006', 'registered', 'b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1', '2026-10-06 09:00:00', NULL, NULL),
  ('e0000000-0000-0000-0000-000000000006', 'd0000000-0000-0000-0000-000000000002', 'c0000000-0000-0000-0000-000000000010', 'registered', 'b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2', '2026-10-06 09:15:00', NULL, NULL),
  ('e0000000-0000-0000-0000-000000000007', 'd0000000-0000-0000-0000-000000000002', 'c0000000-0000-0000-0000-000000000011', 'registered', 'b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3', '2026-10-06 09:30:00', NULL, NULL),

  ('e0000000-0000-0000-0000-000000000011', 'd0000000-0000-0000-0000-000000000005', 'c0000000-0000-0000-0000-000000000009', 'registered', 'e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1', '2026-10-12 09:00:00', NULL, NULL),
  ('e0000000-0000-0000-0000-000000000012', 'd0000000-0000-0000-0000-000000000005', 'c0000000-0000-0000-0000-000000000010', 'registered', 'e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2', '2026-10-12 09:10:00', NULL, NULL),

  ('e0000000-0000-0000-0000-000000000013', 'd0000000-0000-0000-0000-000000000006', 'c0000000-0000-0000-0000-000000000006', 'registered', 'f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1', '2026-10-13 11:00:00', NULL, NULL),
  ('e0000000-0000-0000-0000-000000000014', 'd0000000-0000-0000-0000-000000000006', 'c0000000-0000-0000-0000-000000000007', 'registered', 'f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2', '2026-10-13 11:15:00', NULL, NULL),

  ('e0000000-0000-0000-0000-000000000015', 'd0000000-0000-0000-0000-000000000008', 'c0000000-0000-0000-0000-000000000009', 'attended', '080808080808080808080808080808080808080808080808080808080808a8a8', '2026-09-25 10:00:00', NULL, '2026-10-10 20:30:00'),
  ('e0000000-0000-0000-0000-000000000016', 'd0000000-0000-0000-0000-000000000008', 'c0000000-0000-0000-0000-000000000007', 'no_show', '080808080808080808080808080808080808080808080808080808080808b8b8', '2026-09-28 15:00:00', NULL, NULL);

INSERT INTO paid_event_clicks (id, event_id, user_id, clicked_at) VALUES
  ('f0000000-0000-0000-0000-000000000001', 'd0000000-0000-0000-0000-000000000003', 'c0000000-0000-0000-0000-000000000009', '2026-10-09 10:05:00'),
  ('f0000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000003', 'c0000000-0000-0000-0000-000000000010', '2026-10-09 10:35:00'),
  ('f0000000-0000-0000-0000-000000000003', 'd0000000-0000-0000-0000-000000000003', 'c0000000-0000-0000-0000-000000000012', '2026-10-15 18:00:00'),
  ('f0000000-0000-0000-0000-000000000004', 'd0000000-0000-0000-0000-000000000004', 'c0000000-0000-0000-0000-000000000011', '2026-10-11 20:05:00'),
  ('f0000000-0000-0000-0000-000000000005', 'd0000000-0000-0000-0000-000000000004', 'c0000000-0000-0000-0000-000000000008', '2026-10-14 12:00:00');

INSERT INTO attendance_events (id, user_id, event_id, kind, score_delta, weight, note) VALUES
  ('f1000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000009', 'd0000000-0000-0000-0000-000000000008', 'attended',   2,  1.00, 'Scan QR a 20:30'),
  ('f1000000-0000-0000-0000-000000000002', 'c0000000-0000-0000-0000-000000000007', 'd0000000-0000-0000-0000-000000000008', 'no_show',   -5,  1.00, 'Pas de scan QR'),
  ('f1000000-0000-0000-0000-000000000003', 'c0000000-0000-0000-0000-000000000009', 'd0000000-0000-0000-0000-000000000003', 'paid_click', 0,  0.50, 'Clic billetterie Hackathon'),
  ('f1000000-0000-0000-0000-000000000004', 'c0000000-0000-0000-0000-000000000010', 'd0000000-0000-0000-0000-000000000003', 'paid_click', 0,  0.50, 'Clic billetterie Hackathon'),
  ('f1000000-0000-0000-0000-000000000005', 'c0000000-0000-0000-0000-000000000011', 'd0000000-0000-0000-0000-000000000004', 'paid_click', 0,  0.50, 'Clic billetterie concert jazz'),
  ('f1000000-0000-0000-0000-000000000006', 'c0000000-0000-0000-0000-000000000013', 'd0000000-0000-0000-0000-000000000008', 'no_show',   -5,  1.00, 'Absence Halloween'),
  ('f1000000-0000-0000-0000-000000000007', 'c0000000-0000-0000-0000-000000000013', 'd0000000-0000-0000-0000-000000000009', 'no_show',   -5,  1.00, 'Absence Meetup'),
  ('f1000000-0000-0000-0000-000000000008', 'c0000000-0000-0000-0000-000000000013', 'd0000000-0000-0000-0000-000000000002', 'cancelled_late', -10, 1.00, 'Annulation moins de 24h');

INSERT INTO absence_corrections
  (id, registration_id, reason, proof_url, status, reviewed_by, reviewed_at, review_notes)
VALUES
  ('f2000000-0000-0000-0000-000000000001', 'e0000000-0000-0000-0000-000000000016', 'Urgence familiale, j''ai un justificatif medical.',
      'https://files.example.com/leo-justif.pdf',
      'accepted', 'c0000000-0000-0000-0000-000000000001', '2026-10-12 09:00:00', 'Justificatif valide');

INSERT INTO attendance_events (id, user_id, event_id, kind, score_delta, weight, note)
VALUES ('f1000000-0000-0000-0000-000000000009', 'c0000000-0000-0000-0000-000000000007', 'd0000000-0000-0000-0000-000000000008', 'corrected', 5, 1.00, 'Correction absence acceptee par admin');

INSERT INTO plannings (id, user_id, name) VALUES
  ('f3000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000006', 'Mon planning DayOut');

INSERT INTO planning_items (id, planning_id, event_id, title, start_at, end_at, note) VALUES
  ('f4000000-0000-0000-0000-000000000001', 'f3000000-0000-0000-0000-000000000001', 'd0000000-0000-0000-0000-000000000001', NULL, '2026-11-07 20:00:00', '2026-11-08 02:00:00', 'Soiree rentree ISEP'),
  ('f4000000-0000-0000-0000-000000000002', 'f3000000-0000-0000-0000-000000000001', 'd0000000-0000-0000-0000-000000000002', NULL, '2026-11-14 18:30:00', '2026-11-14 20:30:00', 'Conference IA'),
  ('f4000000-0000-0000-0000-000000000003', 'f3000000-0000-0000-0000-000000000001', NULL, 'Revisions partiels S1', '2026-11-20 14:00:00', '2026-11-20 18:00:00', 'Perso');

INSERT INTO suggestion_dismissals (user_id, event_id, dismissed_at) VALUES
  ('c0000000-0000-0000-0000-000000000006', 'd0000000-0000-0000-0000-000000000005', '2026-10-14 10:00:00'),
  ('c0000000-0000-0000-0000-000000000008', 'd0000000-0000-0000-0000-000000000003', '2026-10-14 11:00:00');

INSERT INTO event_messages (id, event_id, user_id, body, created_at) VALUES
  ('f5000000-0000-0000-0000-000000000001', 'd0000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000002', 'Hey ! On a hate de vous voir. Dress code : festif.', '2026-10-03 09:00:00'),
  ('f5000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000006', 'Trop hate ! Qui prend le metro depuis Issy ?', '2026-10-03 09:30:00'),
  ('f5000000-0000-0000-0000-000000000003', 'd0000000-0000-0000-0000-000000000003', 'c0000000-0000-0000-0000-000000000004', 'Les equipes seront formees sur place le vendredi matin.', '2026-10-10 11:00:00'),
  ('f5000000-0000-0000-0000-000000000004', 'd0000000-0000-0000-0000-000000000003', 'c0000000-0000-0000-0000-000000000009', 'Possible de venir seule ?', '2026-10-10 11:15:00'),
  ('f5000000-0000-0000-0000-000000000005', 'd0000000-0000-0000-0000-000000000006', 'c0000000-0000-0000-0000-000000000007', 'Je ramene qui veut en voiture depuis l''ISEP.', '2026-10-14 12:00:00');

INSERT INTO reports
  (id, reporter_id, target_type, target_event_id, target_user_id, target_message_id,
   reason, details, status, created_at)
VALUES
  ('f6000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000008', 'message', NULL, NULL, 'f5000000-0000-0000-0000-000000000004',
   'spam', 'Message hors-sujet et insistant.', 'resolved', '2026-10-10 12:00:00');

INSERT INTO report_actions (id, report_id, admin_id, action, comment, created_at) VALUES
  ('f7000000-0000-0000-0000-000000000001', 'f6000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000001', 'warn', 'Avertissement envoye a l''utilisateur, message conserve.', '2026-10-10 14:00:00');

INSERT INTO faq_entries (id, question, answer, sort_order, active) VALUES
  ('f8000000-0000-0000-0000-000000000001', 'Comment creer un compte ?',
   'Utilise ton adresse e-mail etudiante (@isep.fr, @epita.fr...). Un lien de verification te sera envoye.',
   1, 1),
  ('f8000000-0000-0000-0000-000000000002', 'Pourquoi mon ecole n''est-elle pas acceptee ?',
   'Seules les ecoles figurant sur la liste des etablissements autorises sont acceptees. Contacte-nous pour que ton ecole soit ajoutee.',
   2, 1),
  ('f8000000-0000-0000-0000-000000000003', 'Qu''est-ce que le score de fiabilite ?',
   'C''est un indicateur base sur ta participation reelle aux evenements. En dessous de 40, tu ne peux plus t''inscrire.',
   3, 1),
  ('f8000000-0000-0000-0000-000000000004', 'Comment devenir createur d''evenements ?',
   'Depose une demande depuis ton profil. Un administrateur la validera sous 48 h.',
   4, 1),
  ('f8000000-0000-0000-0000-000000000005', 'Les evenements payants comptent-ils dans mon score de fiabilite ?',
   'Oui : un clic vers la billetterie compte pour 0,5 participation.',
   5, 1),
  ('f8000000-0000-0000-0000-000000000006', 'Qui peut s''inscrire a DayOut ?',
   'DayOut s''adresse aux etudiants des ecoles partenaires. Utilise une adresse e-mail de ton ecole pour creer ton compte. La FAQ reste accessible sans compte.',
   6, 1),
  ('f8000000-0000-0000-0000-000000000007', 'Comment me desinscrire d''un evenement ?',
   'Ouvre l''evenement depuis tes inscriptions et utilise l''action de desinscription lorsqu''elle est disponible. Pense a prevenir suffisamment tot pour liberer ta place.',
   7, 1),
  ('f8000000-0000-0000-0000-000000000008', 'A quoi sert mon QR code ?',
   'Le QR code de ton inscription permet a l''organisateur de verifier ta presence a l''entree. Presente-le sur ton telephone et ne le partage pas avec d''autres personnes.',
   8, 1),
  ('f8000000-0000-0000-0000-000000000009', 'Ou acheter un billet pour un evenement payant ?',
   'Le lien de billetterie sur la fiche de l''evenement renvoie vers le prestataire de l''organisateur. Consulte ses conditions de paiement et de remboursement avant d''acheter.',
   9, 1),
  ('f8000000-0000-0000-0000-000000000010', 'Comment signaler un evenement ou un comportement ?',
   'Utilise la fonction de signalement associee au contenu concerne et precise le motif pour aider l''equipe de moderation a examiner la situation.',
   10, 1);

INSERT INTO legal_pages (slug, title, body_md) VALUES
  ('cgu',             'Conditions Generales d''Utilisation',
   '# La plateforme **DayOut** est une solution dédiée à la vie étudiante, permettant de découvrir et de participer à des événements inter-écoles. L''accès et l''utilisation de la plateforme impliquent l''acceptation sans réserve des présentes Conditions Générales d''Utilisation.

  ## Article 1 : Objet
  Les présentes CGU ont pour objet de définir les modalités d''accès et d''utilisation de la plateforme DayOut, ainsi que les droits et obligations des utilisateurs dans le cadre de l''organisation et de la participation aux événements étudiants répertoriés.

  ## Article 2 : Public éligible et Vérification
  * **Restriction d''accès** : L''utilisation de DayOut est **réservée aux étudiants d''écoles d''ingénieurs**.
  * **Vérification** : L''inscription et la validation du compte s''effectuent obligatoirement par la vérification d''un e-mail institutionnel fourni par l''école partenaire. Tout compte dont l''e-mail ne respecte pas cette condition sera refusé ou supprimé.

  ## Article 3 : Création de compte et Rôles
  * **Création** : L''utilisateur s''engage à fournir des informations exactes lors de son inscription via son e-mail d''école.
  * **Rôles** : La plateforme distingue plusieurs statuts (participants, créateurs d''événements validés, administrateurs). Chaque rôle dispose de droits spécifiques en lecture et en écriture sur l''API.

  ## Article 4 : Responsabilités des créateurs d''événements
  * Les créateurs d''événements (BDE, associations, services de vie étudiante) sont **seuls responsables** du contenu publié (titres, descriptions, horaires, lieux) et de la bonne exécution des événements qu''ils organisent.
  * Ils s''engagent à respecter les règles de sécurité et les critères de publication en vigueur sur la plateforme.

  ## Article 5 : Événements payants et Billetterie externe
  * **Absence de gestion financière** : DayOut agit exclusivement comme une plateforme de mise en relation et d''information. **DayOut ne gère aucun paiement**.
  * **Billetterie externe** : Pour tout événement payant, les transactions financières s''effectuent obligatoirement par l''intermédiaire d''une billetterie externe tierce. DayOut décline toute responsabilité en cas de litige financier, d''annulation ou de remboursement géré par ces prestataires externes.

  ## Article 6 : QR Code de présence
  La participation à certains événements peut être validée par un système de **QR code de présence** généré sur la plateforme. Ce dispositif permet de certifier l''assiduité des participants et alimente le calcul de leur score de fiabilité.

  ## Article 7 : Score de fiabilité
  Pour garantir la sécurité, la confiance et le sérieux de la communauté inter-écoles :
  * **Calcul** : Un score de fiabilité est attribué à chaque utilisateur. Il évolue dynamiquement en fonction de son comportement, de son assiduité aux événements réservés (validée par QR code) et du suivi des règles.
  * **Effets** : Un score de fiabilité insuffisant (en deçà du seuil minimal requis) entraîne des restrictions automatiques, telles que l''impossibilité de s''inscrire à de nouveaux événements.
  * **Correction** : Le score peut être amélioré par une participation active, respectueuse et assidue aux événements futurs ou via les procédures de régularisation prévues.

  ## Article 8 : Modération et Signalements
  * Les utilisateurs ont la possibilité de signaler tout contenu inapproprié, tout événement illicite ou tout comportement contraire aux valeurs de la communauté.
  * L''équipe de modération et les administrateurs disposent du droit de supprimer des contenus signalés, de masquer des événements ou de suspendre/bannir les comptes en infraction.

  ## Article 9 : Données personnelles (RGPD)
  Conformément au Règlement Général sur la Protection des Données (RGPD) :
  * **Collecte limitée** : La collecte de données est strictement limitée au strict nécessaire, à savoir l''e-mail institutionnel et l''école de rattachement.
  * **Géolocalisation** : La géolocalisation du navigateur n''est activée qu''avec le consentement exprès de l''utilisateur pour afficher les événements à proximité.
  * **Suppression de compte** : L''utilisateur dispose d''un droit d''accès, de rectification et de **suppression totale de son compte** et de ses données personnelles à tout moment depuis les paramètres de son profil.

  ## Article 10 : Résiliation
  * **À l''initiative de l''utilisateur** : L''utilisateur peut cesser d''utiliser DayOut et demander la clôture définitive de son compte à tout moment.
  * **À l''initiative de la plateforme** : DayOut se réserve le droit de suspendre ou de résilier l''accès d''un utilisateur en cas de violation grave ou répétée des présentes CGU, de tentative de fraude ou de score de fiabilité durablement critique.'),
  ('privacy',         'Politique de confidentialite',
   '# Vie privee\n\nDayOut collecte le minimum de donnees necessaire au service...'),
  ('mentions-legales','Mentions legales',
   '## 1. Éditeur du site
  La plateforme **DayOut** est éditée dans un cadre académique et éducatif par une équipe projet étudiante de l''**ISEP** (Institut Supérieur d''Électronique de Paris).

  * **Établissement de rattachement** : ISEP — 10 Rue de Vanves, 92130 Issy-les-Moulineaux / 28 Rue Notre-Dame-des-Champs, 75006 Paris.
  * **Équipe de développement (Projet étudiant A1)** : PONNOU Yovanne, MAZUR Jakub, CHOULET Anthony, PAILLARD Julia, GOUARAND Marie-Jeanne et GUEDDOU Bilal.

  ## 2. Hébergeur
  L''hébergement technique de l''application web et de ses bases de données est assuré conformément aux dispositions légales en vigueur [NOM HEB.].

  ## 3. Contact
  Pour toute question relative au fonctionnement du site, au signalement d''un contenu ou à l''exercice de vos droits concernant vos données personnelles, vous pouvez contacter l''équipe projet :
  * **Par courrier électronique** : [EMAIL D_O]
  * **Via la plateforme** : Par le biais du formulaire de contact mis à disposition des utilisateurs.

  ## 4. Propriété intellectuelle
  L''ensemble des éléments constitutifs de la plateforme **DayOut** (code source, architecture logicielle, textes, structure, éléments graphiques, logos et base de données) est protégé par les dispositions du Code de la propriété intellectuelle.

  Ce projet est réalisé à des fins strictement académiques et éducatives. Toute reproduction, représentation, modification, publication ou adaptation totale ou partielle de ces éléments, quel que soit le moyen ou le procédé utilisé, est interdite sans l''autorisation écrite préalable des auteurs.

  ## 5. Crédits et Services tiers
  La plateforme **DayOut** s''appuie sur des technologies libres et des services externes pour enrichir l''expérience utilisateur :
  * **Cartographie** : Les fonds de carte et données géographiques sont fournis par les contributeurs **OpenStreetMap** (sous licence ODbL) et affichés via la bibliothèque **Leaflet**.
  * **Données météorologiques** : Les prévisions et informations météo affichées pour les événements proviennent d''une **API météo** tierce partenaire.
  * **Données de transports** : Les informations d''accès et d''itinéraires en transports en commun s''appuient sur une **API transports** ouverte (Île-de-France Mobilités / données publiques de mobilité).'),
  ('cookies',         'Cookies',
   '# Cookies\n\nDayOut utilise uniquement des cookies techniques (session).');

INSERT INTO contact_messages (id, user_id, email, subject, body, handled, handled_at, handled_by, created_at) VALUES
  ('f9000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000006', 'yovanne@isep.fr', 'Bug sur le planning',
   'Impossible d''ajouter un item perso, le bouton ne reagit pas.',
   0, NULL, NULL, '2026-10-15 14:00:00'),
  ('f9000000-0000-0000-0000-000000000002', NULL, 'prospect@utc.fr', 'Ajout de l''UTC',
   'Bonjour, pouvez-vous ajouter l''UTC a la liste des ecoles ?',
   1, '2026-10-10 10:00:00', 'c0000000-0000-0000-0000-000000000001', '2026-10-09 18:00:00');

UPDATE events SET status = 'archived' WHERE id IN ('d0000000-0000-0000-0000-000000000008', 'd0000000-0000-0000-0000-000000000009');

COMMIT;
