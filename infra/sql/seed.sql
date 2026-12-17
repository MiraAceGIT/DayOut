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
   1, 'a0000000-0000-0000-0000-000000000001', 'draft', NULL),

  ('d0000000-0000-0000-0000-000000000011', 'c0000000-0000-0000-0000-000000000002', 'Soiree de Noel ISEP', 'soiree-noel-isep-2026',
   'Soiree de Noel avec buffet, DJ et tombola. Tenue de fete exigee !', NULL,
   '2026-12-19 20:00:00','2026-12-20 02:00:00',
   'Le Pavillon Champs-Elysees', '1 avenue Dutuit', 'Paris', '75008', 48.866200, 2.313800,
   200, 2500, 'EUR', 1, 'https://billetterie.example.com/noel-isep-2026',
   1, 'a0000000-0000-0000-0000-000000000001', 'published', '2026-11-01 10:00:00'),

  ('d0000000-0000-0000-0000-000000000012', 'c0000000-0000-0000-0000-000000000003', 'Festival Musique Electronique', 'festival-electro-epita',
   'Festival electro avec 3 scenes, food trucks et zone chill.', NULL,
   '2026-12-27 18:00:00','2026-12-28 04:00:00',
   'La Machine du Moulin Rouge', '90 boulevard de Clichy', 'Paris', '75018', 48.884300, 2.332100,
   500, 3500, 'EUR', 1, 'https://billetterie.example.com/festival-electro',
   0, NULL, 'published', '2026-11-05 09:00:00'),

  ('d0000000-0000-0000-0000-000000000013', 'c0000000-0000-0000-0000-000000000004', 'Degustation Vins & Fromages', 'degustation-vins-fromages',
   'Initiation a l''oenologie avec sommelier professionnel. 6 vins, 8 fromages.', NULL,
   '2026-12-18 19:00:00','2026-12-18 22:00:00',
   'Cave de l''Os a Moelle', '181 rue de Lourmel', 'Paris', '75015', 48.840600, 2.286700,
   30, 4500, 'EUR', 1, 'https://billetterie.example.com/degustation-vins',
   0, NULL, 'published', '2026-11-10 10:00:00'),

  ('d0000000-0000-0000-0000-000000000014', 'c0000000-0000-0000-0000-000000000003', 'Escape Game Geant', 'escape-game-geant-epita',
   'Escape game grandeur nature dans les locaux de l''EPITA. Equipes de 5.', NULL,
   '2027-01-10 14:00:00','2027-01-10 18:00:00',
   'EPITA', '14-16 rue Voltaire', 'Le Kremlin-Bicetre', '94270', 48.815600, 2.363000,
   50, 1200, 'EUR', 1, 'https://billetterie.example.com/escape-game-epita',
   0, NULL, 'published', '2026-11-15 11:00:00'),

  ('d0000000-0000-0000-0000-000000000015', 'c0000000-0000-0000-0000-000000000002', 'Brunch Networking Startups', 'brunch-networking-startups',
   'Brunch avec pitchs de startups etudiantes et rencontres avec des investisseurs.', NULL,
   '2027-01-18 10:30:00','2027-01-18 14:00:00',
   'Station F', '5 Parvis Alan Turing', 'Paris', '75013', 48.834100, 2.370700,
   80, 2000, 'EUR', 1, 'https://billetterie.example.com/brunch-startups',
   0, NULL, 'published', '2026-11-20 09:00:00'),

  ('d0000000-0000-0000-0000-000000000016', 'c0000000-0000-0000-0000-000000000004', 'Karting Challenge Inter-Ecoles', 'karting-challenge-inter-ecoles',
   'Course de karting entre ecoles. Trophee et podium. Combinaison fournie.', NULL,
   '2027-01-25 10:00:00','2027-01-25 17:00:00',
   'Kart''in Paris', 'ZI Paris Nord 2', 'Gonesse', '95500', 48.993600, 2.448700,
   60, 3000, 'EUR', 1, 'https://billetterie.example.com/karting-challenge',
   0, NULL, 'published', '2026-11-25 10:00:00'),

  ('d0000000-0000-0000-0000-000000000017', 'c0000000-0000-0000-0000-000000000003', 'Cours de Cuisine Japonaise', 'cours-cuisine-japonaise',
   'Atelier sushi, maki et gyoza avec un chef japonais. Ingredients inclus.', NULL,
   '2027-02-01 11:00:00','2027-02-01 14:00:00',
   'Atelier des Chefs', '10 rue de Penthievre', 'Paris', '75008', 48.872500, 2.312800,
   16, 5500, 'EUR', 1, 'https://billetterie.example.com/cuisine-japonaise',
   0, NULL, 'published', '2026-12-01 09:00:00'),

  -- Journee complete du samedi 2027-01-16 pour le planning (G4B-60) : un trajet trop long
  -- (Cite U -> La Defense) et un chevauchement (expo / concert). Heures en UTC (Paris = UTC+1 en janvier).
  ('d0000000-0000-0000-0000-000000000018', 'c0000000-0000-0000-0000-000000000002', 'Brunch des assos', 'brunch-des-assos-2027',
   'Les associations etudiantes se presentent autour d''un brunch : viennoiseries, jus et rencontres.', NULL,
   '2027-01-16 09:00:00', '2027-01-16 11:00:00',
   'Cafe des Assos', '12 place de la Republique', 'Paris', '75011', 48.867500, 2.363600,
   80, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-12-01 09:00:00'),

  ('d0000000-0000-0000-0000-000000000019', 'c0000000-0000-0000-0000-000000000003', 'Tournoi de baby-foot inter-ecoles', 'tournoi-baby-foot-2027',
   'Equipes de deux, phases de poules puis elimination directe. Inscription des equipes sur place.', NULL,
   '2027-01-16 12:00:00', '2027-01-16 14:30:00',
   'Cite internationale universitaire', '17 boulevard Jourdan', 'Paris', '75014', 48.819600, 2.338700,
   64, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-12-01 09:00:00'),

  ('d0000000-0000-0000-0000-000000000020', 'c0000000-0000-0000-0000-000000000004', 'Expo photo etudiante', 'expo-photo-etudiante-2027',
   'Vernissage des photos du concours inter-ecoles, en presence des laureats.', NULL,
   '2027-01-16 14:45:00', '2027-01-16 17:00:00',
   'Espace Grande Arche', '1 parvis de la Defense', 'Puteaux', '92800', 48.892600, 2.236000,
   NULL, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-12-01 09:00:00'),

  ('d0000000-0000-0000-0000-000000000021', 'c0000000-0000-0000-0000-000000000002', 'Concert de cloture', 'concert-cloture-2027',
   'Trois groupes etudiants pour finir la journee en musique.', NULL,
   '2027-01-16 16:30:00', '2027-01-16 21:00:00',
   'Peniche Concert', '7 port de la Rapee', 'Paris', '75012', 48.846000, 2.372000,
   200, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-12-01 09:00:00');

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
  ('d0000000-0000-0000-0000-000000000010', 'b0000000-0000-0000-0000-000000000008'),
  ('d0000000-0000-0000-0000-000000000011', 'b0000000-0000-0000-0000-000000000001'),
  ('d0000000-0000-0000-0000-000000000011', 'b0000000-0000-0000-0000-000000000008'),
  ('d0000000-0000-0000-0000-000000000012', 'b0000000-0000-0000-0000-000000000001'),
  ('d0000000-0000-0000-0000-000000000012', 'b0000000-0000-0000-0000-000000000002'),
  ('d0000000-0000-0000-0000-000000000013', 'b0000000-0000-0000-0000-000000000010'),
  ('d0000000-0000-0000-0000-000000000013', 'b0000000-0000-0000-0000-000000000005'),
  ('d0000000-0000-0000-0000-000000000014', 'b0000000-0000-0000-0000-000000000006'),
  ('d0000000-0000-0000-0000-000000000015', 'b0000000-0000-0000-0000-000000000007'),
  ('d0000000-0000-0000-0000-000000000015', 'b0000000-0000-0000-0000-000000000010'),
  ('d0000000-0000-0000-0000-000000000016', 'b0000000-0000-0000-0000-000000000004'),
  ('d0000000-0000-0000-0000-000000000017', 'b0000000-0000-0000-0000-000000000010'),
  ('d0000000-0000-0000-0000-000000000017', 'b0000000-0000-0000-0000-000000000005'),
  ('d0000000-0000-0000-0000-000000000018', 'b0000000-0000-0000-0000-000000000010'),
  ('d0000000-0000-0000-0000-000000000018', 'b0000000-0000-0000-0000-000000000008'),
  ('d0000000-0000-0000-0000-000000000019', 'b0000000-0000-0000-0000-000000000004'),
  ('d0000000-0000-0000-0000-000000000020', 'b0000000-0000-0000-0000-000000000005'),
  ('d0000000-0000-0000-0000-000000000021', 'b0000000-0000-0000-0000-000000000002');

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

INSERT INTO plannings (id, user_id, name, day, travel_mode) VALUES
  ('f3000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000006', 'Soiree de rentree', '2026-11-07', 'transit'),
  ('f3000000-0000-0000-0000-000000000002', 'c0000000-0000-0000-0000-000000000006', 'Samedi inter-ecoles', '2027-01-16', 'transit');

INSERT INTO planning_events (planning_id, event_id) VALUES
  ('f3000000-0000-0000-0000-000000000001', 'd0000000-0000-0000-0000-000000000001'),
  ('f3000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000018'),
  ('f3000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000019'),
  ('f3000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000020'),
  ('f3000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000021');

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

INSERT INTO legal_pages (slug, title, body_md, updated_at) VALUES
(
  'cgu',
  'Conditions Generales d''Utilisation',
  '# Conditions Generales d''Utilisation (CGU) — DayOut

## 1. Objet de la plateforme
DayOut est une plateforme web etudiante permettant de decouvrir et d''organiser des evenements inter-ecoles (soirees, conferences, hackathons, sport, culture, vie associative).

## 2. Public concerne et verification de l''adresse e-mail
L''acces et l''inscription sur DayOut sont reserves aux etudiants d''ecoles d''ingenieurs et etablissements partenaires autorises. L''inscription necessite une adresse e-mail valide rattachée a un domaine d''ecole actif ainsi que la confirmation de cette adresse via le lien de verification envoye lors de l''inscription.

## 3. Creation de compte et roles
Chaque utilisateur cree un compte personnel avec des informations exactes et un mot de passe respectant les exigences de securite. La plateforme distingue notamment :
- **Participant** : consulte les evenements, gere ses interets et son planning, et s''inscrit aux evenements ouverts.
- **Createur** : soumet une demande de role createur (associee a son ecole et, le cas echeant, a son association/BDE/club ou a titre individuel) ; la publication d''evenements necessite la validation du compte et l''approbation du profil createur.
- **Administrateur** : assure la moderation, le traitement des signalements, la gestion des demandes createurs et la maintenance des referentiels.

## 4. Responsabilites des createurs d''evenements
Les createurs sont responsables des informations publiees (titre, description, dates, lieu, capacite, conditions d''acces et eventuelle restriction d''ecole), du bon deroulement de l''evenement, du respect de la legislation en vigueur et de l''accueil des participants. Tout contenu illicite, trompeur ou contraire aux regles de la plateforme peut entrainer le retrait de l''evenement ou des sanctions.

## 5. Evenements payants et billetterie externe
DayOut ne gere aucun paiement en ligne, aucun encaissement ni aucun remboursement. Pour les evenements payants, l''inscription ou l''achat de billet s''effectue exclusivement via la billetterie externe indiquee par l''organisateur, sous les conditions propres a ce prestataire.

## 6. QR code de presence
Chaque inscription validee dispose d''un identifiant associe a un QR code personnel permettant a l''organisateur de controler la presence a l''entree de l''evenement. Ce QR code est strictement personnel et ne doit pas etre partage ni duplique.

## 7. Score de fiabilite
Le score de fiabilite mesure l''assiduite et le respect des engagements de l''utilisateur vis-a-vis des evenements auxquels il s''inscrit :
- **Calcul** : il evolue selon le comportement enregistre (presence confirmee, absence non justifiee, annulation tardive ou interactions prevues).
- **Effets** : un score trop bas (notamment en dessous du seuil de 40) peut bloquer de nouvelles inscriptions aux evenements.
- **Correction** : en cas d''absence liee a un motif legitime (ex. urgence ou justificatif), une demande de correction peut etre examinee et, si elle est acceptee, donner lieu a un ajustement du score.

## 8. Moderation et signalements
Les utilisateurs peuvent signaler un message, un evenement ou un comportement inapproprie (spam, abus, non-respect des regles). Les administrateurs examinent les signalements et peuvent appliquer des mesures proportionnees allant de l''avertissement a la suspension du compte.

## 9. Donnees personnelles (RGPD)
DayOut applique une collecte minimisee conforme au RGPD :
- **Donnees collectees** : informations d''identification et de contact strictement necessaires au service, notamment l''adresse e-mail et l''ecole de rattachement (ainsi que les preferences choisies par l''utilisateur).
- **Geolocalisation** : la localisation n''est sollicitee qu''avec l''accord explicite de l''utilisateur (par exemple lors d''un clic de localisation) afin d''afficher les evenements a proximite et calculer les distances.
- **Droits et suppression du compte** : l''utilisateur dispose d''un droit d''acces, de rectification et de suppression de ses donnees, et peut demander la suppression de son compte selon les modalites prevues sur la plateforme.

## 10. Resiliation
L''utilisateur peut cesser d''utiliser le service ou demander la fermeture de son compte. DayOut se reserve le droit de suspendre ou resilier un compte en cas de manquement grave aux presentes CGU, d''usurpation d''identite ou d''atteinte a la securite de la plateforme.',
  '2026-12-05 20:00:00'
),
(
  'mentions-legales',
  'Mentions legales',
  '# Mentions legales — DayOut

## 1. Editeur du site
Le site **DayOut** est edite dans le cadre d''un projet etudiant (A1 — Developpement Web) a l''**ISEP** (Institut Superieur d''Electronique de Paris), realise par l''equipe projet DayOut.

## 2. Hebergement
En developpement local, l''application est executee sur l''environnement local de l''utilisateur (serveur web local / XAMPP et base de donnees MariaDB). En deploiement ou demonstration, l''hebergement est assure par le prestataire ou l''infrastructure definie lors de la mise en ligne.

## 3. Contact
Pour toute question, demande d''information ou signalement concernant le service ou vos donnees personnelles, vous pouvez contacter l''equipe via le formulaire de contact de la plateforme ou l''adresse de contact du projet.

## 4. Propriete intellectuelle
L''ensemble des contenus presents sur DayOut (textes, charte graphique, logos, interfaces, codes sources et bases de donnees, hors contenus publies par les organisateurs ou elements tiers) est protege par le droit de la propriete intellectuelle. Toute reproduction, representation ou adaptation non autorisee est interdite.

## 5. Credits et services tiers
DayOut s''appuie sur plusieurs services et ressources externes :
- **Cartographie** : donnees et tuiles cartographiques fournies par **OpenStreetMap** (et la bibliotheque Leaflet).
- **API meteo** : donnees meteorologiques associees aux evenements / lieux lorsque le service meteo est utilise.
- **API transports** : informations d''itineraires et de transports en commun pour faciliter l''acces aux lieux d''evenements.',
  '2026-12-05 20:00:00'
);

INSERT INTO legal_pages (slug, title, body_md) VALUES
  ('privacy',         'Politique de confidentialite',
   '# Vie privee\n\nDayOut collecte le minimum de donnees necessaire au service...'),
  ('cookies',        'Cookies',
   '# Cookies\n\nDayOut utilise uniquement des cookies techniques (session).');

INSERT INTO contact_messages (id, user_id, name, email, subject, body, handled, handled_at, handled_by, created_at) VALUES
  ('f9000000-0000-0000-0000-000000000001', 'c0000000-0000-0000-0000-000000000006', 'Yovanne Ponnou', 'yovanne@isep.fr', 'technical',
   'Impossible d''ajouter un item perso, le bouton ne reagit pas.',
   0, NULL, NULL, '2026-10-15 14:00:00'),
  ('f9000000-0000-0000-0000-000000000002', NULL, 'Camille Prospect', 'prospect@utc.fr', 'partnership',
   'Bonjour, pouvez-vous ajouter l''UTC a la liste des ecoles ?',
   1, '2026-10-10 10:00:00', 'c0000000-0000-0000-0000-000000000001', '2026-10-09 18:00:00');

UPDATE events SET status = 'archived' WHERE id IN ('d0000000-0000-0000-0000-000000000008', 'd0000000-0000-0000-0000-000000000009');

COMMIT;
