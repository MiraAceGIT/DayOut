# Infra — Base de données DayOut (XAMPP / MariaDB)

Installation locale de la base DayOut via **XAMPP** (Apache + MariaDB + PHP + phpMyAdmin).

Le schéma de départ est découpé par domaine dans `infra/sql/schema/` (un fichier par groupe de tables, triggers à part). Tant qu'aucune base n'est déployée, c'est **la** source de vérité : une modification de la base se fait directement dans `schema/`, puis chacun recrée sa base avec `reset_db.sh` (voir *Modifier la base*).

## Prérequis

- [XAMPP](https://www.apachefriends.org/fr/index.html) ≥ 8.0 (fournit MariaDB 10.4 ou supérieur, compatible avec les scripts)
- Depuis le panneau XAMPP : démarrer **Apache** + **MySQL** (bouton *Start*)

## Installation en 4 étapes

### 1. Créer la base de données

Ouvrir http://localhost/phpmyadmin dans un navigateur, puis :

1. Cliquer sur l'onglet **Bases de données** (ou *Databases*)
2. Créer une base nommée `dayout`
3. Interclassement : `utf8mb4_unicode_ci`
4. Cliquer sur *Créer*

### 2. Importer le schéma

phpMyAdmin n'importe qu'un fichier à la fois : on regroupe d'abord `schema/` en un seul (depuis Git Bash) :

```bash
./infra/sql/build_schema.sh   # génère infra/sql/dist/schema.sql (non versionné)
```

Puis :

1. Dans phpMyAdmin, sélectionner la base `dayout` à gauche
2. Cliquer sur l'onglet **Importer**
3. Choisir le fichier `infra/sql/dist/schema.sql`
4. Cliquer sur *Exécuter* (en bas)

> Le fichier généré remplit aussi le journal `schema_migrations` : `migrate.sh` et `reset_db.sh` reconnaissent la base.

Résultat attendu : 23 tables + 1 vue créées, 14 fonctions/procédures (`09_routines.sql`) et 21 triggers métier installés.

### 3. Importer le jeu de données (`seed.sql`)

Même procédure, avec `infra/sql/seed.sql`.

Résultat attendu : 15 écoles, 14 utilisateurs, 10 événements, 13 inscriptions (aucune sur les événements payants), etc.

### 4. Vérifier

Dans phpMyAdmin → base `dayout` → onglet **SQL**, coller :

```sql
SELECT 'users' AS t, COUNT(*) AS c FROM users
UNION SELECT 'events',  COUNT(*) FROM events
UNION SELECT 'schools', COUNT(*) FROM schools
UNION SELECT 'registrations', COUNT(*) FROM registrations;
```

Attendu : `users=14`, `events=10`, `schools=15`, `registrations=13`.

Cohérence des compteurs d'inscrits (doit renvoyer 0 ligne) :

```sql
SELECT e.id, e.registered_count, COUNT(r.id) AS reel
FROM events e
LEFT JOIN registrations r ON r.event_id = e.id AND r.status <> 'cancelled'
GROUP BY e.id, e.registered_count
HAVING e.registered_count <> COUNT(r.id);
```

## Alternative : ligne de commande (plus rapide)

Si tu as un terminal avec `mysql` dans le PATH (dans Git Bash ou PowerShell) :

```bash
mysql -u root -e "CREATE DATABASE dayout CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
./infra/sql/migrate.sh                       # joue schema/
mysql -u root dayout < infra/sql/seed.sql
```

Le binaire `mysql` est fourni par XAMPP dans `C:\xampp\mysql\bin\mysql.exe`.

## Reset complet

Pour repartir d'une base propre (seed modifié, base locale incohérente...), depuis Git Bash :

```bash
./infra/sql/reset_db.sh                # base de back/.env (dayout), demande confirmation
./infra/sql/reset_db.sh dayout_test    # une autre base (utilisée par back/tests/run.sh)
./infra/sql/reset_db.sh --yes          # sans confirmation
./infra/sql/reset_db.sh --no-seed      # schéma seul
```

Le script supprime et recrée la base, la monte à jour avec `migrate.sh` (`schema/`), joue `seed.sql` (dont une journée complète pour le planning, voir plus bas) et
affiche les comptages attendus. Connexion lue dans `back/.env` (`DB_HOST`, `DB_PORT`,
`DB_USER`, `DB_PASSWORD`). Client : `mysql` du PATH, sinon `C:\xampp\mysql\bin\mysql.exe`
(ou `MYSQL=/chemin/mysql`). MySQL doit être démarré dans XAMPP.

**Jamais en production** : si `APP_ENV=prod` (dans `back/.env`, ou dans l'environnement), `reset_db.sh` refuse de
s'exécuter (code de sortie 3), même avec `--no-seed`. Il efface la base, et `seed.sql` crée des comptes dont le mot
de passe est public (dont `admin@dayout.local`). En production, seul `migrate.sh` s'utilise.

Un fichier `.env` absent, ou une clé manquante, n'est pas une erreur : la valeur par défaut
s'applique (`127.0.0.1`, `3306`, `root` sans mot de passe, `dayout`). Pour lire un autre
fichier : `ENV_FILE=/chemin/vers/.env ./infra/sql/reset_db.sh --yes dayout_test`.

À la main, dans phpMyAdmin → base `dayout` → **Opérations** → *Supprimer la base de données* → recommencer les étapes 1 à 3.

Ou en ligne de commande :

```bash
mysql -u root -e "DROP DATABASE dayout; CREATE DATABASE dayout CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
./infra/sql/migrate.sh
mysql -u root dayout < infra/sql/seed.sql
```

## Modifier la base

Aucune base n'est encore déployée : on modifie directement le fichier de `schema/` concerné (table, index,
procédure, trigger), on met `seed.sql` à jour si besoin, puis on recrée sa base :

```bash
./infra/sql/reset_db.sh --yes          # ta base (back/.env)
bash back/tests/run.sh                 # recrée aussi dayout_test
```

- Nouvelle table : l'ajouter aux `DROP TABLE` de `00_reset.sql` ; nouvelle routine : à ses `DROP PROCEDURE` / `DROP FUNCTION`.
- Nouvelle règle de trigger : son `errno` va aussi dans le tableau *Codes d'erreur des triggers*.
- Après un `git pull` qui touche `schema/`, le hook `post-merge` rappelle de lancer `reset_db.sh`.

Le journal `schema_migrations` enregistre `schema/` sous la version `00000000000000_baseline` avec son checksum :
si `schema/` a changé depuis la création de ta base, `migrate.sh` refuse de continuer et `reset_db.sh` règle ça.

### Après le premier déploiement

Une base de serveur ne se recrée pas : `schema/` sera alors **gelé** et chaque modification passera par un fichier
de `migrations/` (vide aujourd'hui), appliqué par `migrate.sh` sur chaque environnement :

```bash
./infra/sql/migrate.sh --new add_event_tagline   # -> migrations/AAAAMMJJHHMMSS_add_event_tagline.sql
./infra/sql/migrate.sh --status                  # appliquées [x] / en attente [ ]
DB_HOST=... DB_NAME=... ./infra/sql/migrate.sh   # sur le serveur, avant le code
```

Une migration mergée ne se modifie plus : la corriger, c'est en écrire une nouvelle. À ce moment-là, remettre en CI
la vérification qu'aucun fichier déjà mergé de `schema/` ou de `migrations/` n'est modifié.

## Compteur `events.registered_count`

`registered_count` est une dénormalisation maintenue par triggers (`12_triggers_registrations.sql`).
Une inscription est **active** (comptée) si `status <> 'cancelled'` : `registered`, `attended` et
`no_show` comptent, `cancelled` non. Cette définition n'existe qu'à un endroit,
`fn_registration_is_active()` (`09_routines.sql`), utilisée par tous les triggers.

La place est réservée sous verrou (`SELECT ... FOR UPDATE` sur la ligne `events`) : deux inscriptions
simultanées à la dernière place sont sérialisées, la seconde reçoit `50304 Event is full`.

Après un reset complet (`reset_db.sh`), les compteurs sont toujours justes : le seed passe par les
triggers. Une modification de la définition d'une inscription active (après déploiement) doit aussi recalculer
`registered_count` sur les lignes existantes.

## Score de fiabilité `users.reliability_score`

Migration `20261213192756_reliability_score` (G4B-75, D14) : les nouveaux comptes démarrent à 60 points (les comptes
existants gardent leur score) ; `users.reliability_paused_until` porte la fin d'une pause (UTC). Le journal
`attendance_events` accepte `pause_ended` (score remis à 45, sans événement : `event_id` NULL) et la clé unique
`(user_id, event_id, kind)` empêche de compter deux fois la même présence, absence ou correction ; `is_joker` marque
l'absence effacée par le joker (une par année scolaire). Le trigger
d'inscription ne refuse plus que les comptes en pause (score sous 30) ; le barème et les niveaux sont dans le PHP.

## Identifiants (UUID)

Toutes les clés primaires sont des UUID `CHAR(36)` ASCII ([ADR 0002](../docs/adr/0002-G4B-51-contrat-api-v1.md) §5),
générés par l'application (`App\Shared\Uuid7::generate()`, v7 en minuscules) : aucune valeur par défaut en base, un
`INSERT` sans `id` échoue. `seed.sql` fixe des UUID lisibles et stables d'un reset à l'autre (écoles `a0…`,
catégories `b0…`, utilisateurs `c0…`, événements `d0…`, inscriptions `e0…`), repris dans `back/tests/Support/SeedIds.php`.

## Écoles : désactiver, ne jamais supprimer

Une école ne se supprime pas tant qu'elle est référencée : `users.school_id` et
`events.restricted_school_id` sont en `ON DELETE RESTRICT` (un `DELETE` renvoie l'erreur native
`1451`). Pour retirer une école, la **désactiver** :

```sql
UPDATE schools SET active = 0 WHERE id = ?;
```

Effet : plus aucune inscription de compte ni changement d'email/rôle vers ce domaine
(`50101`) ; les comptes et événements existants restent intacts. Un `ON DELETE SET NULL` aurait
rendu public en silence un événement réservé à l'école (et laissé `school_restricted = 1` sans école).

## Codes d'erreur des triggers

Chaque règle métier lève `SIGNAL SQLSTATE '45000'` avec un `MYSQL_ERRNO` dédié (plage 50001-50999,
par domaine : 501xx users, 502xx events, 503xx registrations, 504xx rôles admin, 505xx planning et modération). Côté PHP, `PDOException::getCode()` vaut `'45000'` pour toutes : lire le code dans
`$e->errorInfo[1]` (et le message dans `$e->errorInfo[2]`).

| errno | message | trigger(s) | HTTP suggéré |
| ----- | ------- | ---------- | ------------ |
| 50101 | `Email domain not in schools whitelist` | `trg_users_bi_whitelist`, `trg_users_bu_whitelist` | 422 |
| 50201 | `school_restricted=1 requires restricted_school_id` | `trg_events_bi`, `trg_events_bu` | 422 |
| 50202 | `school_restricted=0 forbids restricted_school_id` | `trg_events_bi`, `trg_events_bu` | 422 |
| 50203 | `capacity cannot be below registered_count` | `trg_events_bu` | 422 |
| 50301 | `User is banned` | `trg_registrations_bi`, `trg_registrations_bu` | 403 |
| 50302 | `Reliability score too low (<30): registrations paused` | `trg_registrations_bi`, `trg_registrations_bu` | 403 |
| 50303 | `Event is not open for registration` | `trg_registrations_bi`, `trg_registrations_bu` | 409 |
| 50304 | `Event is full` | `trg_registrations_bi`, `trg_registrations_bu` | 409 |
| 50305 | `Email address is not verified` | `trg_registrations_bi`, `trg_registrations_bu` | 403 |
| 50306 | `Event is restricted to another school` | `trg_registrations_bi`, `trg_registrations_bu` | 403 |
| 50307 | `Paid event: book through its external ticketing` | `trg_registrations_bi`, `trg_registrations_bu` | 409 |
| 50308 | `Admin accounts cannot register to events` | `trg_registrations_bi`, `trg_registrations_bu` | 403 |
| 50401 | `report_actions.admin_id must reference a user with role=admin` | `trg_report_actions_bi`, `trg_report_actions_bu` | 403 |
| 50402 | `absence_corrections.reviewed_by must reference a user with role=admin` | `trg_absence_corr_bi`, `trg_absence_corr_bu` | 403 |
| 50403 | `creator_profiles.reviewed_by must reference a user with role=admin` | `trg_creator_profiles_bi`, `trg_creator_profiles_bu` | 403 |
| 50404 | `contact_messages.handled_by must reference a user with role=admin` | `trg_contact_msg_bi`, `trg_contact_msg_bu` | 403 |
| 50501 | `Planning is full` (8 événements) | `trg_planning_events_bi` | 409 |
| 50502 | `reports target_*_id does not match target_type` | `trg_reports_bi`, `trg_reports_bu` | 422 |

Les règles sont écrites dans `09_routines.sql` (procédures `sp_assert_*`, `sp_lock_event_seat`), les
triggers ne font que les appeler. Erreurs natives MariaDB utiles à mapper aussi :
`1062` doublon (ex. déjà inscrit, `uk_reg_event_user`) → 409, `1451` suppression d'une ligne
référencée (ex. école) → 409, `1452` FK vers une ligne inexistante → 422, `4025` CHECK violé → 422, `1406` chaîne plus longue
que la colonne → 422, `1264` nombre hors du type de la colonne → 422.

Ajouter une règle : prendre le prochain numéro libre dans la plage du domaine, l'ajouter à ce tableau.

## Comptes de test (après seed)

Mot de passe commun : **`Password!2026`** (hash bcrypt dans le seed).

| Email                              | Rôle                | Note                                |
| ---------------------------------- | ------------------- | ----------------------------------- |
| `admin@dayout.local`               | admin               | accès back-office complet           |
| `bde.isep@isep.fr`                 | créateur approuvé   | BDE ISEP, `creatorId=01a19467-efd0-7cb8-b5c0-682a6cd52880` |
| `orga.epita@epita.fr`              | créateur approuvé   | Orga EPITA, `creatorId=01a19467-f3b8-7e71-aadf-ab3aa738e912` |
| `events@epitech.eu`                | créateur approuvé   | Events EPITECH, `creatorId=01a19467-f7a0-77d5-a2c2-7f494146a364` |
| `pending@efrei.net`                | créateur en attente | demande à valider par l'admin       |
| `yovanne@isep.fr`                  | participant         | profil nominal                      |
| `risky@esiee.fr`                   | participant         | score fiabilité 20 → suspendu 7 jours dès son premier passage |
| `unverified@devinci.fr`            | participant         | email non vérifié → compte inactif  |
| (+ 6 autres participants)          | participant         | voir `seed.sql`                     |

Connexion (`POST /v1/sessions`, SCRUM-42) : `unverified@devinci.fr` est refusé (`403 EMAIL_NOT_VERIFIED`), `pending@efrei.net` se connecte mais ne publie pas. Les hash du seed (coût 10) sont remplacés au coût 12 à la première connexion de chaque compte. Les sessions sont dans la table `user_sessions` (`02_users.sql`) : seul le SHA-256 du jeton du cookie y est stocké.

## Modifier la liste des écoles autorisées

Les écoles autorisées sont dans la table `schools` (colonne `email_domain`). Un utilisateur ne peut s'inscrire que si le domaine de son email y figure (contrôle par trigger `trg_users_bi_whitelist`, rejoué par `trg_users_bu_whitelist` quand l'email **ou le rôle** change : un admin hors whitelist ne peut pas être rétrogradé ; si le domaine change, `school_id` est recalculé).

Pour ajouter une école depuis phpMyAdmin :

```sql
INSERT INTO schools (name, short_name, email_domain, city, active)
VALUES ('Nom complet', 'Alias', 'domaine-email.fr', 'Ville', 1);
```

Pour le seed initial, éditer directement `infra/sql/seed.sql` (section 1).

## Journée de démonstration du planning

Les événements 18 à 21 de `seed.sql` ajoutent le samedi **2027-01-16** au planning de `yovanne@isep.fr` (« Samedi inter-écoles ») :
4 événements (République → Cité U → La Défense → Bercy), dont un trajet trop long pour arriver à l'heure et deux
événements qui se chevauchent, pour voir les deux sortes de conflit sur la page *Mon planning*.

## Connexion depuis l'application PHP

Dans la config PHP (fichier `.env` ou équivalent du back) :

```
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=dayout
DB_USER=root
DB_PASSWORD=
```

En XAMPP par défaut, `root` n'a **pas** de mot de passe. En environnement partagé ou production, créer un utilisateur dédié avec droits restreints (voir *Pour aller plus loin* ci-dessous).

## Structure des fichiers

```
infra/
├── README.md             ← ce fichier
└── sql/
    ├── schema/           ← schéma de la base, source de vérité tant que rien n'est déployé
    │   ├── 00_reset.sql                  ← paramètres de session + DROP (rejouable)
    │   ├── 01_referentiels.sql           ← schools, categories
    │   ├── 02_users.sql                  ← users, email_verifications, creator_profiles, user_interests, user_sessions
    │   ├── 03_events.sql                 ← events, event_categories
    │   ├── 04_registrations.sql          ← registrations, paid_event_clicks, attendance_events, absence_corrections
    │   ├── 05_planning.sql               ← plannings, planning_events, suggestion_dismissals
    │   ├── 06_moderation.sql             ← event_messages, reports, report_actions
    │   ├── 07_support.sql                ← faq_entries, legal_pages, contact_messages, rate_limit_hits
    │   ├── 08_views.sql                  ← v_user_reliability
    │   ├── 09_routines.sql               ← fonctions/procédures partagées par les triggers (règles + codes d'erreur)
    │   ├── 10_triggers_users.sql         ← whitelist écoles
    │   ├── 11_triggers_events.sql        ← restriction école, capacité ≥ inscrits
    │   ├── 12_triggers_registrations.sql ← contrôles d'inscription + registered_count
    │   ├── 13_triggers_admin_roles.sql   ← FK vers users réservées aux admins
    │   ├── 14_triggers_fk_checks.sql     ← règles impossibles en CHECK sur une FK (MariaDB #1901)
    │   └── 15_triggers_planning.sql      ← 8 événements au plus par planning, même en ajouts simultanés
    ├── migrations/       ← vide ; servira après le premier déploiement
    ├── migrate.sh        ← joue schema/ sur une base vide, puis les migrations manquantes (journal schema_migrations)
    ├── build_schema.sh   ← concatène schema/ + migrations/ → dist/schema.sql (phpMyAdmin)
    ├── reset_db.sh       ← recrée une base, migrate.sh, puis seed, en une commande
    ├── lib.sh            ← connexion BDD et journal, partagés par les scripts
    └── seed.sql          ← données de test (écoles, users, events…)

Ajouter une table, une colonne, une fonction ou un trigger : directement dans `schema/`, puis `reset_db.sh`.
```

Documentation du modèle de données : [`docs/MCD-MLD.md`](../docs/MCD-MLD.md).

## Pour aller plus loin (hors scope projet scolaire)

En production, l'application PHP ne doit **jamais** se connecter avec `root`. Créer plutôt un utilisateur MariaDB dédié avec le strict minimum de droits (SELECT/INSERT/UPDATE/DELETE sur les tables métier, SELECT seul sur les référentiels). Exemple :

```sql
CREATE USER 'dayout_app'@'localhost' IDENTIFIED BY 'un_mot_de_passe_fort';
GRANT SELECT, INSERT, UPDATE, DELETE ON dayout.* TO 'dayout_app'@'localhost';
FLUSH PRIVILEGES;
```
