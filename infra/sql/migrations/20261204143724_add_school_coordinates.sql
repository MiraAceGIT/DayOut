-- add_school_coordinates
-- Ajoute les coordonnees GPS (latitude/longitude) aux ecoles pour le depart des itineraires.

ALTER TABLE schools
  ADD COLUMN latitude DECIMAL(9,6) NULL AFTER city,
  ADD COLUMN longitude DECIMAL(9,6) NULL AFTER latitude;

-- Mise a jour des ecoles existantes avec les coordonnees de leur campus principal.
UPDATE schools SET latitude = 48.8243, longitude = 2.2810 WHERE email_domain = 'isep.fr';
UPDATE schools SET latitude = 48.8156, longitude = 2.3630 WHERE email_domain = 'epita.fr';
UPDATE schools SET latitude = 48.8156, longitude = 2.3630 WHERE email_domain = 'epitech.eu';
UPDATE schools SET latitude = 48.7094, longitude = 2.1656 WHERE email_domain = 'student-cs.fr';
UPDATE schools SET latitude = 48.7128, longitude = 2.2118 WHERE email_domain = 'polytechnique.edu';
UPDATE schools SET latitude = 48.7135, longitude = 2.2000 WHERE email_domain = 'telecom-paris.fr';
UPDATE schools SET latitude = 48.6251, longitude = 2.4433 WHERE email_domain = 'telecom-sudparis.eu';
UPDATE schools SET latitude = 48.7110, longitude = 2.2185 WHERE email_domain = 'ensta-paris.fr';
UPDATE schools SET latitude = 48.8459, longitude = 2.3395 WHERE email_domain = 'minesparis.psl.eu';
UPDATE schools SET latitude = 48.8410, longitude = 2.5880 WHERE email_domain = 'enpc.fr';
UPDATE schools SET latitude = 48.8390, longitude = 2.5880 WHERE email_domain = 'esiee.fr';
UPDATE schools SET latitude = 48.8921, longitude = 2.2375 WHERE email_domain = 'devinci.fr';
UPDATE schools SET latitude = 48.7883, longitude = 2.3630 WHERE email_domain = 'efrei.net';
UPDATE schools SET latitude = 49.4175, longitude = 2.8233 WHERE email_domain = 'etu.utc.fr';
UPDATE schools SET latitude = 45.7827, longitude = 4.8780 WHERE email_domain = 'insa-lyon.fr';
