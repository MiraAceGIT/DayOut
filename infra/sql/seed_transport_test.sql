-- Seed pour tester la fonctionnalite transport (SCRUM D8)
-- A executer APRES le seed principal (seed.sql)

SET NAMES utf8mb4;
SET time_zone = '+00:00';

START TRANSACTION;

-- Utilisateur de test pour la fonctionnalite transport
-- Lie a l'ISEP (school_id=1) avec coordonnees GPS : 48.824300, 2.281000 (Issy-les-Moulineaux)
INSERT INTO users
  (id, public_id, email, email_domain, password_hash, first_name, last_name, birth_date, phone,
   school_id, role, creator_status, email_verified, email_verified_at, reliability_score)
VALUES
  (100, '01a19468-aaaa-7fff-bbbb-cccccccccccc', 'transport.test@isep.fr', 'isep.fr',
       -- Mot de passe: Password!2026
       '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6',
       'Transport', 'Testeur', '2002-06-15', '+33612345678',
       1, 'participant', 'none', 1, NOW(), 100);

-- Ajouter des interets pour l'utilisateur
INSERT INTO user_interests (user_id, category_id) VALUES
  (100, 1),  -- Soiree
  (100, 4),  -- Sport
  (100, 7);  -- Tech

-- Inscription a un evenement pour tester l'itineraire
-- Evenement 1 : Soiree rentree ISEP (Paris 75002, 48.868900, 2.341000)
INSERT INTO registrations
  (id, public_id, event_id, user_id, status, qr_code_hash, registered_at, cancelled_at, checked_in_at)
VALUES
  (100, '01a0fc0e-aaaa-7777-bbbb-cccccccccccc', 1, 100, 'registered',
   'transport_test_qr_hash_1234567890abcdef1234567890abcdef', NOW(), NULL, NULL);

COMMIT;

-- ============================================================
-- INFORMATIONS DE CONNEXION POUR LE TEST
-- ============================================================
-- Email:    transport.test@isep.fr
-- Password: Password!2026
--
-- Ecole:    ISEP (Issy-les-Moulineaux)
-- Coords:   48.824300, 2.281000
--
-- Evenement inscrit: Soiree de rentree ISEP 2026
-- Lieu:     Le Rooftop, 28 rue Notre-Dame-des-Victoires, Paris 75002
-- Coords:   48.868900, 2.341000
-- ============================================================
