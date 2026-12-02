-- users_registrations_public_id
-- Ne plus modifier une fois mergee : ecrire une nouvelle migration.

-- ADR 0002 §5 : utilisateurs (donc createurs) et inscriptions recoivent un identifiant public UUID v7 (RFC 9562),
-- seul expose par l'API (`creator.id`, `GET /v1/creators`, filtre `creatorId`) ; l'id auto-incremente reste la cle
-- interne. Les nouvelles lignes recoivent leur UUID de l'application (App\Shared\Uuid7) ou du seed : pas de valeur
-- par defaut, un INSERT qui l'oublie echoue.
--
-- Lignes existantes : UUID v7 calcule ici, compatible MariaDB 10.4+ (ni RANDOM_BYTES, 10.10+, ni UUID_v7(), 11.7+) :
--   48 bits : created_at / registered_at en millisecondes Unix (session en UTC, comme les colonnes, voir migrate.sh) ;
--   '7'     : version ;
--   12 bits : aleatoires ;
--   [89ab]  : variante RFC 4122 (bits 10xx) ;
--   62 bits : aleatoires (MD5 de RAND(), un tirage par morceau).
-- CHARACTER SET ascii + COLLATE ascii_bin : 36 octets par cle d'index ; l'application l'ecrit toujours en minuscules.

ALTER TABLE users
  ADD COLUMN public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER id;

UPDATE users
SET public_id = LOWER(CONCAT(
  SUBSTRING(LPAD(HEX(FLOOR(UNIX_TIMESTAMP(created_at) * 1000)), 12, '0'), 1, 8), '-',
  SUBSTRING(LPAD(HEX(FLOOR(UNIX_TIMESTAMP(created_at) * 1000)), 12, '0'), 9, 4), '-',
  '7', SUBSTRING(MD5(RAND()), 1, 3), '-',
  ELT(1 + FLOOR(RAND() * 4), '8', '9', 'a', 'b'), SUBSTRING(MD5(RAND()), 1, 3), '-',
  SUBSTRING(MD5(RAND()), 1, 12)
))
WHERE public_id IS NULL;

ALTER TABLE users
  MODIFY COLUMN public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ADD UNIQUE KEY uk_users_public_id (public_id);

ALTER TABLE registrations
  ADD COLUMN public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER id;

UPDATE registrations
SET public_id = LOWER(CONCAT(
  SUBSTRING(LPAD(HEX(FLOOR(UNIX_TIMESTAMP(registered_at) * 1000)), 12, '0'), 1, 8), '-',
  SUBSTRING(LPAD(HEX(FLOOR(UNIX_TIMESTAMP(registered_at) * 1000)), 12, '0'), 9, 4), '-',
  '7', SUBSTRING(MD5(RAND()), 1, 3), '-',
  ELT(1 + FLOOR(RAND() * 4), '8', '9', 'a', 'b'), SUBSTRING(MD5(RAND()), 1, 3), '-',
  SUBSTRING(MD5(RAND()), 1, 12)
))
WHERE public_id IS NULL;

ALTER TABLE registrations
  MODIFY COLUMN public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ADD UNIQUE KEY uk_registrations_public_id (public_id);
