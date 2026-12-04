-- Les events passes (8, 9) sont inseres en 'published' puis passes en 'archived' en fin de
-- script, sinon trg_registrations_bi refuse les inscriptions sur un event non 'published'.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

START TRANSACTION;

INSERT INTO schools (id, name, short_name, email_domain, city, active) VALUES
  (1,  'ISEP - Institut Superieur d''Electronique de Paris', 'ISEP',          'isep.fr',             'Issy-les-Moulineaux', 1),
  (2,  'EPITA',                                              'EPITA',         'epita.fr',            'Le Kremlin-Bicetre',  1),
  (3,  'EPITECH',                                            'EPITECH',       'epitech.eu',          'Paris',               1),
  (4,  'CentraleSupelec',                                    'CentraleSupelec','student-cs.fr',      'Gif-sur-Yvette',      1),
  (5,  'Ecole Polytechnique',                                'X',             'polytechnique.edu',   'Palaiseau',           1),
  (6,  'Telecom Paris',                                      'Telecom Paris', 'telecom-paris.fr',    'Palaiseau',           1),
  (7,  'Telecom SudParis',                                   'TSP',           'telecom-sudparis.eu', 'Evry',                1),
  (8,  'ENSTA Paris',                                        'ENSTA',         'ensta-paris.fr',      'Palaiseau',           1),
  (9,  'Mines Paris',                                        'Mines',         'minesparis.psl.eu',   'Paris',               1),
  (10, 'Ecole des Ponts ParisTech',                          'Ponts',         'enpc.fr',             'Marne-la-Vallee',     1),
  (11, 'ESIEE Paris',                                        'ESIEE',         'esiee.fr',            'Noisy-le-Grand',      1),
  (12, 'ESILV',                                              'ESILV',         'devinci.fr',          'Courbevoie',          1),
  (13, 'EFREI Paris',                                        'EFREI',         'efrei.net',           'Villejuif',           1),
  (14, 'UTC - Compiegne',                                    'UTC',           'etu.utc.fr',          'Compiegne',           1),
  (15, 'INSA Lyon',                                          'INSA Lyon',     'insa-lyon.fr',        'Villeurbanne',        1);

INSERT INTO categories (id, slug, label, icon, active) VALUES
  (1,  'soiree',       'Soiree',           'party',       1),
  (2,  'concert',      'Concert',          'music',       1),
  (3,  'conference',   'Conference',       'mic',         1),
  (4,  'sport',        'Sport',            'activity',    1),
  (5,  'culture',      'Culture',          'book',        1),
  (6,  'gaming',       'Gaming / Esport',  'gamepad',     1),
  (7,  'tech',         'Tech / Hackathon', 'cpu',         1),
  (8,  'bde',          'BDE / Association', 'users',      1),
  (9,  'exterieur',    'Exterieur',        'tree',        1),
  (10, 'gastronomie',  'Gastronomie',      'utensils',    1),
  (11, 'afterwork',    'Afterwork',        'glass',       0);

INSERT INTO users
  (id, public_id, email, email_domain, password_hash, first_name, last_name, birth_date, phone,
   school_id, role, creator_status, email_verified, email_verified_at, reliability_score)
VALUES
  (1, '01a19467-ebe8-7861-9998-7edaa05cdf57',  'admin@dayout.local',   'dayout.local',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Alice',  'Admin',      '1990-04-12', '+33600000001',
       NULL, 'admin', 'none', 1, NOW(), 100),

  (2, '01a19467-efd0-7cb8-b5c0-682a6cd52880',  'bde.isep@isep.fr',     'isep.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'BDE',    'ISEP',       '2001-09-01', '+33600000002',
       1, 'creator', 'approved', 1, NOW(), 100),
  (3, '01a19467-f3b8-7e71-aadf-ab3aa738e912',  'orga.epita@epita.fr',  'epita.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Clement','Epita',      '2000-05-21', '+33600000003',
       2, 'creator', 'approved', 1, NOW(), 100),
  (4, '01a19467-f7a0-77d5-a2c2-7f494146a364',  'events@epitech.eu',    'epitech.eu',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Diane',  'Epitech',    '2001-02-14', '+33600000004',
       3, 'creator', 'approved', 1, NOW(), 100),

  (5, '01a19467-fb88-7fd9-a8cb-22297d79dbfb',  'pending@efrei.net',    'efrei.net',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Enzo',   'Pending',    '2002-11-30', '+33600000005',
       13, 'participant', 'pending', 1, NOW(), 100),

  (6, '01a19467-ff70-7b22-b8d4-ea2b18730713',  'yovanne@isep.fr',      'isep.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Yovanne','Ponnou',     '2003-03-15', '+33600000006',
       1, 'participant', 'none', 1, NOW(), 100),
  (7, '01a19468-0358-777a-a54d-020eed4b1ace',  'leo.martin@isep.fr',   'isep.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Leo',    'Martin',     '2003-07-22', '+33600000007',
       1, 'participant', 'none', 1, NOW(), 95),
  (8, '01a19468-0740-7a50-9b9b-3a26eef46235',  'maya.dupont@isep.fr',  'isep.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Maya',   'Dupont',     '2003-01-05', '+33600000008',
       1, 'participant', 'none', 1, NOW(), 90),

  (9, '01a19468-0b28-7cdd-b0a0-45d8ab3fd376',  'ines.rousseau@epita.fr','epita.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Ines',   'Rousseau',   '2002-10-11', '+33600000009',
       2, 'participant', 'none', 1, NOW(), 85),
  (10, '01a19468-0f10-78ef-81a8-9312bc75b941', 'arthur.chen@epitech.eu','epitech.eu',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Arthur', 'Chen',       '2002-06-08', '+33600000010',
       3, 'participant', 'none', 1, NOW(), 80),
  (11, '01a19468-12f8-7345-9406-3066809dfa14', 'sofia.lopez@student-cs.fr','student-cs.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Sofia',  'Lopez',      '2003-12-19', '+33600000011',
       4, 'participant', 'none', 1, NOW(), 75),
  (12, '01a19468-16e0-77c3-b376-9d60740186b5', 'tom.bernard@telecom-paris.fr','telecom-paris.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Tom',    'Bernard',    '2001-08-27', '+33600000012',
       6, 'participant', 'none', 1, NOW(), 70),

  (13, '01a19468-1ac8-718b-9192-937ff7384318', 'risky@esiee.fr',       'esiee.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Ryan',   'Risky',      '2002-04-04', '+33600000013',
       11, 'participant', 'none', 1, NOW(), 30),

  (14, '01a19468-1eb0-75b2-a4e5-1755525ea77a', 'unverified@devinci.fr', 'devinci.fr',
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Nora',   'Unverified', '2003-11-02', '+33600000014',
       12, 'participant', 'none', 0, NULL, 100);

INSERT INTO creator_profiles
  (user_id, display_name, description, website_url, instagram_handle,
   submitted_at, reviewed_at, reviewed_by, review_notes)
VALUES
  (2, 'BDE ISEP',       'Bureau des Eleves de l''ISEP - soirees, voyages, afterworks.',
      'https://bde.isep.fr',   '@bde_isep',
      '2025-09-01 10:00:00', '2025-09-02 09:30:00', 1, 'Validated - official BDE account.'),
  (3, 'Orga EPITA',     'Equipe evenementielle de l''EPITA.',
      'https://assos.epita.fr',' @orga_epita',
      '2025-09-03 14:00:00', '2025-09-03 18:00:00', 1, 'Approved.'),
  (4, 'Epitech Events', 'Pole evenementiel Epitech Paris.',
      'https://events.epitech.eu','@epitech_events',
      '2025-09-05 11:20:00', '2025-09-06 10:15:00', 1, 'Approved.'),
  (5, 'EFREI Afterwork','Candidat organisateur - afterworks EFREI.',
      NULL, '@efrei_after',
      '2026-10-10 16:00:00', NULL, NULL, NULL);

INSERT INTO user_interests (user_id, category_id) VALUES
  (6, 1), (6, 2), (6, 7),
  (7, 1), (7, 4),
  (8, 3), (8, 5), (8, 10),
  (9, 6), (9, 7),
  (10, 2), (10, 7),
  (11, 3), (11, 5),
  (12, 4), (12, 9);

INSERT INTO events
  (id, creator_id, title, slug, description, cover_image_url,
   start_at, end_at, venue_name, address_line, city, postal_code, latitude, longitude,
   capacity, price_cents, currency, is_paid, external_ticket_url,
   school_restricted, restricted_school_id, status, published_at)
VALUES
  (1, 2, 'Soiree de rentree ISEP 2026', 'soiree-rentree-isep-2026',
   'La soiree qui lance l''annee a l''ISEP. DJ set, open bar soft, animations.', NULL,
   '2026-11-07 20:00:00','2026-11-08 02:00:00',
   'Le Rooftop', '28 rue Notre-Dame-des-Victoires', 'Paris', '75002', 48.868900, 2.341000,
   250, 0, 'EUR', 0, NULL,
   1, 1, 'published', '2026-10-01 09:00:00'),

  (2, 3, 'Conference : IA, emploi et societe', 'conf-ia-emploi-societe',
   'Table ronde avec chercheurs INRIA et DRH tech sur l''impact de l''IA.', NULL,
   '2026-11-14 18:30:00','2026-11-14 20:30:00',
   'Amphi Jaures', '14-16 rue Voltaire', 'Le Kremlin-Bicetre', '94270', 48.815600, 2.363000,
   180, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-10-05 10:00:00'),

  (3, 4, 'Hackathon DayOut 48h', 'hackathon-dayout-48h',
   '48h non-stop pour pitcher la meilleure idee etudiante. Jury, prix, pizzas.', NULL,
   '2026-11-21 09:00:00','2026-11-23 09:00:00',
   'Epitech Paris', '14-16 rue Voltaire', 'Paris', '75011', 48.853000, 2.389500,
   120, 1500, 'EUR', 1, 'https://billetterie.example.com/hackathon-dayout',
   0, NULL, 'published', '2026-10-08 12:00:00'),

  (4, 3, 'Concert Jazz Etudiant', 'concert-jazz-etudiant',
   'Scene ouverte jazz avec les formations etudiantes des conservatoires.', NULL,
   '2026-11-28 20:00:00','2026-11-28 23:30:00',
   'Petit Bain', '7 Port de la Gare', 'Paris', '75013', 48.835700, 2.376400,
   200, 800, 'EUR', 1, 'https://billetterie.example.com/jazz-etu',
   0, NULL, 'published', '2026-10-10 14:00:00'),

  (5, 4, 'Tournoi League of Legends inter-ecoles', 'tournoi-lol-inter-ecoles',
   'Tournoi 5v5 BO3 entre ecoles d''ingenieurs. Stream Twitch officiel.', NULL,
   '2026-12-05 10:00:00','2026-12-05 20:00:00',
   'Esport Arena', '45 rue de la Victoire', 'Paris', '75009', 48.874800, 2.334700,
   160, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-10-11 09:00:00'),

  (6, 2, 'Afterwork BDE ISEP', 'afterwork-bde-isep-nov',
   'Afterwork mensuel du BDE au bar partenaire.', NULL,
   '2026-10-30 19:00:00','2026-10-30 23:00:00',
   'Le Comptoir', '12 avenue Pasteur', 'Issy-les-Moulineaux', '92130', NULL, NULL,
   80, 0, 'EUR', 0, NULL,
   1, 1, 'published', '2026-10-12 11:00:00'),

  (7, 2, 'Course inter-campus 10km', 'course-inter-campus-10km',
   '10 km solidaire reliant plusieurs campus. T-shirt offert.', NULL,
   '2026-12-12 09:30:00','2026-12-12 12:30:00',
   'Parc Suzanne-Lenglen', 'Boulevard des Freres-Voisin', 'Paris', '75015', 48.831500, 2.272900,
   300, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-10-13 10:00:00'),

  (8, 3, 'Soiree Halloween EPITA', 'soiree-halloween-epita-2026',
   'Soiree deguisee, concours du meilleur costume.', NULL,
   '2026-10-10 20:00:00','2026-10-11 02:00:00',
   'Salle des fetes', '14-16 rue Voltaire', 'Le Kremlin-Bicetre', '94270', 48.815600, 2.363000,
   150, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-09-20 10:00:00'),

  (9, 4, 'Meetup Dev Web Octobre', 'meetup-dev-web-oct-2026',
   'Meetup mensuel dev web - React, Node, bonnes pratiques.', NULL,
   '2026-10-05 19:00:00','2026-10-05 22:00:00',
   'Station F', '5 Parvis Alan Turing', 'Paris', '75013', 48.834100, 2.370700,
   100, 0, 'EUR', 0, NULL,
   0, NULL, 'published', '2026-09-15 10:00:00'),

  (10, 2, 'Gala BDE ISEP 2027 (brouillon)', 'gala-bde-isep-2027',
   'En preparation - gala annuel du BDE ISEP.', NULL,
   '2027-03-14 20:00:00','2027-03-15 03:00:00',
   'Pavillon Vendome', 'A definir', 'Paris', '75000', NULL, NULL,
   400, 4500, 'EUR', 1, NULL,
   1, 1, 'draft', NULL);

INSERT INTO event_categories (event_id, category_id) VALUES
  (1, 1), (1, 8),
  (2, 3), (2, 7),
  (3, 7),
  (4, 2), (4, 5),
  (5, 6),
  (6, 11),
  (7, 4), (7, 9),
  (8, 1),
  (9, 7),
  (10, 1), (10, 8);

INSERT INTO registrations
  (id, public_id, event_id, user_id, status, qr_code_hash, registered_at, cancelled_at, checked_in_at)
VALUES
  (1, '01a0fc0e-7100-7007-bebf-c344ca8cb11c',  1,  6,  'registered', 'a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1', '2026-10-02 10:00:00', NULL, NULL),
  (2, '01a0fc1c-2ca0-7fd2-a225-d1512b60dcac',  1,  7,  'registered', 'a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2a2', '2026-10-02 10:15:00', NULL, NULL),
  (3, '01a0fc29-e840-70e7-9086-f398aa1076d0',  1,  8,  'registered', 'a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3a3', '2026-10-02 10:30:00', NULL, NULL),
  (4, '01a0fc45-5f80-7a70-bb3e-92c7a918c9aa',  1,  2,  'registered', 'a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4a4', '2026-10-02 11:00:00', NULL, NULL),

  (5, '01a11070-f280-7a51-8a1a-ff9309278177',  2,  6,  'registered', 'b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1b1', '2026-10-06 09:00:00', NULL, NULL),
  (6, '01a1107e-ae20-789a-b2e7-00d6f87d9596',  2,  10, 'registered', 'b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2', '2026-10-06 09:15:00', NULL, NULL),
  (7, '01a1108c-69c0-71c7-8a53-615bd7cb9d23',  2,  11, 'registered', 'b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3b3', '2026-10-06 09:30:00', NULL, NULL),

  -- Ids 8 a 10 libres : les events payants 3 et 4 n'ont pas d'inscription interne (billetterie externe).

  (11, '01a12f57-1a80-7989-88a1-e2bbe6f40d47', 5,  9,  'registered', 'e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1e1', '2026-10-12 09:00:00', NULL, NULL),
  (12, '01a12f60-4240-7ff6-83ec-5fe57e0bf0a6', 5, 10,  'registered', 'e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2e2', '2026-10-12 09:10:00', NULL, NULL),

  (13, '01a134eb-5380-72c6-b745-f20a6708272b', 6,  6,  'registered', 'f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1f1', '2026-10-13 11:00:00', NULL, NULL),
  (14, '01a134f9-0f20-7f75-b36f-6c2132af08aa', 6,  7,  'registered', 'f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2f2', '2026-10-13 11:15:00', NULL, NULL),

  (15, '01a0d801-ed00-7eac-8bd2-2f428e6b0f11', 8,  9,  'attended', '080808080808080808080808080808080808080808080808080808080808a8a8', '2026-09-25 10:00:00', NULL, '2026-10-10 20:30:00'),
  (16, '01a0e887-a980-71cb-9ebc-01da12c3eae8', 8,  7,  'no_show',  '080808080808080808080808080808080808080808080808080808080808b8b8', '2026-09-28 15:00:00', NULL, NULL);

INSERT INTO paid_event_clicks (event_id, user_id, clicked_at) VALUES
  (3,  9, '2026-10-09 10:05:00'),
  (3, 10, '2026-10-09 10:35:00'),
  (3, 12, '2026-10-15 18:00:00'),
  (4, 11, '2026-10-11 20:05:00'),
  (4,  8, '2026-10-14 12:00:00');

INSERT INTO attendance_events (user_id, event_id, kind, score_delta, weight, note) VALUES
  (9,  8, 'attended',   2,  1.00, 'Scan QR a 20:30'),
  (7,  8, 'no_show',   -5,  1.00, 'Pas de scan QR'),
  (9,  3, 'paid_click', 0,  0.50, 'Clic billetterie Hackathon'),
  (10, 3, 'paid_click', 0,  0.50, 'Clic billetterie Hackathon'),
  (11, 4, 'paid_click', 0,  0.50, 'Clic billetterie concert jazz'),
  (13, 8, 'no_show',   -5,  1.00, 'Absence Halloween'),
  (13, 9, 'no_show',   -5,  1.00, 'Absence Meetup'),
  (13, 2, 'cancelled_late', -10, 1.00, 'Annulation moins de 24h');

INSERT INTO absence_corrections
  (registration_id, reason, proof_url, status, reviewed_by, reviewed_at, review_notes)
VALUES
  (16, 'Urgence familiale, j''ai un justificatif medical.',
      'https://files.example.com/leo-justif.pdf',
      'accepted', 1, '2026-10-12 09:00:00', 'Justificatif valide');

INSERT INTO attendance_events (user_id, event_id, kind, score_delta, weight, note)
VALUES (7, 8, 'corrected', 5, 1.00, 'Correction absence acceptee par admin');

INSERT INTO plannings (id, user_id, name) VALUES
  (1, 6, 'Mon planning DayOut');

INSERT INTO planning_items (planning_id, event_id, title, start_at, end_at, note) VALUES
  (1, 1,  NULL,                       '2026-11-07 20:00:00', '2026-11-08 02:00:00', 'Soiree rentree ISEP'),
  (1, 2,  NULL,                       '2026-11-14 18:30:00', '2026-11-14 20:30:00', 'Conference IA'),
  (1, NULL,'Revisions partiels S1',   '2026-11-20 14:00:00', '2026-11-20 18:00:00', 'Perso');

INSERT INTO suggestion_dismissals (user_id, event_id, dismissed_at) VALUES
  (6, 5, '2026-10-14 10:00:00'),
  (8, 3, '2026-10-14 11:00:00');

INSERT INTO event_messages (event_id, user_id, body, created_at) VALUES
  (1, 2, 'Hey ! On a hate de vous voir. Dress code : festif.', '2026-10-03 09:00:00'),
  (1, 6, 'Trop hate ! Qui prend le metro depuis Issy ?',        '2026-10-03 09:30:00'),
  (3, 4, 'Les equipes seront formees sur place le vendredi matin.', '2026-10-10 11:00:00'),
  (3, 9, 'Possible de venir seule ?',                                '2026-10-10 11:15:00'),
  (6, 7, 'Je ramene qui veut en voiture depuis l''ISEP.',            '2026-10-14 12:00:00');

INSERT INTO reports
  (id, reporter_id, target_type, target_event_id, target_user_id, target_message_id,
   reason, details, status, created_at)
VALUES
  (1, 8, 'message', NULL, NULL, 4,
   'spam', 'Message hors-sujet et insistant.', 'resolved', '2026-10-10 12:00:00');

INSERT INTO report_actions (report_id, admin_id, action, comment, created_at) VALUES
  (1, 1, 'warn', 'Avertissement envoye a l''utilisateur, message conserve.', '2026-10-10 14:00:00');

INSERT INTO faq_entries (question, answer, sort_order, active) VALUES
  ('Comment créer un compte ?',
   'Utilise ton adresse e-mail étudiante (@isep.fr, @epita.fr…). Un lien de vérification te sera envoyé.',
   1, 1),
  ('Pourquoi mon école n''est-elle pas acceptée ?',
   'Seules les écoles figurant sur la liste des établissements autorisés sont acceptées. Contacte-nous pour que ton école soit ajoutée.',
   2, 1),
  ('Qu''est-ce que le score de fiabilité ?',
   'C''est un indicateur basé sur ta participation réelle aux événements. En dessous de 40, tu ne peux plus t''inscrire.',
   3, 1),
  ('Comment devenir créateur d''événements ?',
   'Dépose une demande depuis ton profil. Un administrateur la validera sous 48 h.',
   4, 1),
  ('Les événements payants comptent-ils dans mon score de fiabilité ?',
   'Oui : un clic vers la billetterie compte pour 0,5 participation.',
   5, 1),
  ('Qui peut s''inscrire à DayOut ?',
   'DayOut s''adresse aux étudiants des écoles partenaires. Utilise une adresse e-mail de ton école pour créer ton compte. La FAQ reste accessible sans compte.',
   6, 1),
  ('Comment me désinscrire d''un événement ?',
   'Ouvre l''événement depuis tes inscriptions et utilise l''action de désinscription lorsqu''elle est disponible. Pense à prévenir suffisamment tôt pour libérer ta place.',
   7, 1),
  ('À quoi sert mon QR code ?',
   'Le QR code de ton inscription permet à l''organisateur de vérifier ta présence à l''entrée. Présente-le sur ton téléphone et ne le partage pas avec d''autres personnes.',
   8, 1),
  ('Où acheter un billet pour un événement payant ?',
   'Le lien de billetterie sur la fiche de l''événement renvoie vers le prestataire de l''organisateur. Consulte ses conditions de paiement et de remboursement avant d''acheter.',
   9, 1),
  ('Comment signaler un événement ou un comportement ?',
   'Utilise la fonction de signalement associée au contenu concerné et précise le motif pour aider l''équipe de modération à examiner la situation.',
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

INSERT INTO contact_messages (user_id, email, subject, body, handled, handled_at, handled_by, created_at) VALUES
  (6,    'yovanne@isep.fr', 'Bug sur le planning',
   'Impossible d''ajouter un item perso, le bouton ne reagit pas.',
   0, NULL, NULL, '2026-10-15 14:00:00'),
  (NULL, 'prospect@utc.fr', 'Ajout de l''UTC',
   'Bonjour, pouvez-vous ajouter l''UTC a la liste des ecoles ?',
   1, '2026-10-10 10:00:00', 1, '2026-10-09 18:00:00');

UPDATE events SET status = 'archived' WHERE id IN (8, 9);

COMMIT;
