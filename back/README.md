# Backend DayOut — Documentation developpeur

## Documentations connexes

- Installation BDD, migrations, seed, codes triggers : [../infra/README.md](../infra/README.md)
- Front qui consomme cette API : [../front/README.md](../front/README.md)
- Spec OpenAPI interactive (Swagger UI) : `http://localhost:8000/docs` en dev (`DOCS_ENABLED=true`)
- Contrat de l'API v1 (prefixe `/v1`, camelCase, erreurs RFC 9457, prix decimal, UUID) : [ADR 0002](../docs/adr/0002-G4B-51-contrat-api-v1.md),
  et [Migration vers /v1](#migration-vers-v1) ci-dessous pour les clients existants
- Organisation du code (MVC, modele par fonctionnalite, regles de dependance) : [ADR 0006](../docs/adr/0006-organisation-mvc-et-features.md)

## 1) Contexte rapide

### Que fait ce backend ?

API REST pour **DayOut**, plateforme etudiante d'evenements inter-ecoles.
PHP vanilla (pas de framework) + MariaDB. Composer sert uniquement a l'autoload
PSR-4 et aux rares libs tierces (JWT), sans abstraction type Symfony/Laravel.

### Statut actuel

**Contrat v1** (ADR 0002) — Toutes les routes metier sont sous `/v1` (`GET /v1/events`, `GET /v1/events/{id}`,
`POST /v1/users`...) ; `GET /health`, `GET /docs` et `GET /openapi.json` restent a la racine. Les routes sans
prefixe repondent 404.
L'ORM maison, le logger, le routeur, la gestion d'erreurs et le middleware
d'auth (base) sont prets pour la suite.

### Perimetre exact

**Inclus** :

- Liste et detail d'evenements publies (triee, paginee, filtree par date)
- Categories (pastilles, filtres cote client)
- Documentation OpenAPI 3.1 servie en dev, verifiee par un test de contrat (YAML strictement valide)
- ORM maison (`App\Core\Orm`) : QueryBuilder fluide, casts, batch anti N+1
- Logger structure (JSON) avec `requestId`, audit separe, rotation quotidienne
- Validation d'entrees par regles (`Validator`) et DTO d'ecriture (`EventCreateDto`, `EventUpdateDto`)
- Gestion d'erreurs centralisee (exceptions HTTP, metier, triggers MariaDB)
- Runner de tests maison (unitaires + integration) sans framework

---

## 2) Prerequis & versions

| Outil        | Version  | Role                                              |
| ------------ | -------- | ------------------------------------------------- |
| **PHP**      | >= 8.2   | Teste en CI sur 8.5                               |
| **MariaDB**  | >= 10.11 | MySQL 8+ compatible                               |
| **Composer** | >= 2.5   | Autoload PSR-4 + deps ; phar fourni dans `tools/` |

### Extensions PHP requises

- `pdo_mysql` (PDO + MariaDB)
- `mbstring` (manipulation de chaines)
- `json` (fourni par defaut en PHP 8+)

### Dependances Composer

```json
"require": {
    "php": "^8.2",
    "ext-json": "*",
    "ext-mbstring": "*",
    "ext-pdo": "*",
    "symfony/yaml": "^7.4"
},
"require-dev": {
    "phpstan/phpstan": "2.1.17"
}
```

---

## 3) Installation

### Etapes

```bash
# 1. Depuis la racine du projet
cd back

# 2. Copier le fichier d'environnement
cp .env.example .env
# Editer .env si besoin (par defaut : XAMPP root sans mot de passe)

# 3. Installer les dependances PHP
composer install
# Si `composer` n'est pas dans le PATH :
curl -sSfL -o tools/composer.phar https://getcomposer.org/download/latest-stable/composer.phar
php tools/composer.phar install

# 4. S'assurer que la base `dayout` est importee (voir infra/README.md)
../infra/sql/reset_db.sh

# 5. Lancer l'API
cd ..
php -S localhost:8000 -t back/public
```

Si `vendor/autoload.php not found` apparait, c'est que `composer install` n'a
pas ete lance (le dossier `vendor/` est ignore par git).

### Fichiers ignores (.gitignore)

- `.env` (secrets)
- `vendor/` (deps Composer)
- `storage/logs/` (fichiers de logs)
- `tools/.cache/`, `tools/composer.phar`

---

## 4) Configuration (.env)

Le fichier `.env` est a la **racine de `back/`**. Il est charge et **valide** au
demarrage par `config/config.php` -> `App\Core\Config` : une variable obligatoire
manquante, un entier invalide, un booleen malforme (`true`/`false`, `1`/`0`,
`yes`/`no`, `on`/`off`) donne un **500 journalise** avec la cause dans
`error-AAAA-MM-JJ.log`.

### Variables

| Variable               | Defaut            | Description                                                         |
| ---------------------- | ----------------- | ------------------------------------------------------------------- |
| `APP_DEBUG`            | `false`           | Journalise aussi notices et deprecations (jamais affiche au client) |
| `APP_ENV`              | `dev`             | `dev` ou `prod`. `prod` : refus au demarrage de `MAIL_DEMO=true`, `DOCS_ENABLED=true`, `DB_USER=root`, `DB_PASSWORD` vide, `FRONT_URL` ou origine `CORS_ORIGIN` en `http`, `RATE_LIMIT_SECRET` absent ; en-tete HSTS ; mails journalises sans leur contenu |
| `APP_TIMEZONE`         | `UTC`             | Fuseau PHP (whitelist)                                              |
| `DOCS_ENABLED`         | `false`           | Active `/docs` et `/openapi.json` (`true` dans `.env.example`). **Refuse en prod.** |
| `DB_HOST`              | **obligatoire**   | Hote MariaDB (XAMPP : `127.0.0.1`)                                  |
| `DB_PORT`              | **obligatoire**   | Port MariaDB (defaut `3306`)                                        |
| `DB_NAME`              | **obligatoire**   | Nom de la base (dev : `dayout`, tests : `dayout_test`)              |
| `DB_USER`              | **obligatoire**   | Utilisateur MariaDB (XAMPP : `root`, refuse en prod)                |
| `DB_PASSWORD`          | `""`              | Mot de passe (XAMPP : vide par defaut ; obligatoire en prod)        |
| `CORS_ORIGIN`          | vide              | Origines autorisees (CSV). Vide = aucune origine cross-origin. `https` seulement en prod. |
| `LOG_LEVEL`            | `info`            | `debug`/`info`/`notice`/`warning`/`error`/`critical`/`alert`/`emergency` |
| `LOG_PATH`             | `storage/logs`    | Relatif a `back/` ou absolu                                         |
| `LOG_RETENTION_DAYS`   | `30`              | Purge des `error-*.log` et `info-*.log`                             |
| `AUDIT_RETENTION_DAYS` | `90`              | Purge des `audit-*.log` (IP tronquee /24 ou /48, jamais l'adresse brute) |
| `SENTRY_DSN`           | _(vide)_          | DSN du projet Sentry : erreurs 500 et fatales envoyees avec le `requestId`, sans donnees de requete. Vide = desactive. `https` obligatoire en prod. |
| `FRONT_URL`            | `http://localhost:5500` | Adresse du front (URL http(s), `https` obligatoire en prod) : base des liens envoyes par mail |
| `MAIL_DEMO`            | `false`           | `true` : `POST /v1/users` renvoie aussi le lien de confirmation (`demoConfirmationUrl`, demo sans serveur de mail). **`false` en prod.** |
| `TRUSTED_PROXIES`      | _(vide)_          | Reverse proxies devant l'API (IP ou CIDR, separees par des virgules) : `X-Forwarded-For` n'est lu que derriere eux. **A renseigner en prod derriere un proxy.** |
| `RATE_LIMIT_REGISTRATIONS_PER_HOUR` | `5` | Inscriptions reussies par client et par heure |
| `RATE_LIMIT_REGISTRATION_ATTEMPTS_PER_HOUR` | `30` | Tentatives d'inscription (refusees ou non) par client et par heure |
| `RATE_LIMIT_EMAIL_VERIFICATIONS_PER_HOUR` | `30` | Essais de confirmation par client et par heure |
| `RATE_LIMIT_PUBLIC_SEARCH_PER_HOUR` | `300` | Recherches publiques (`GET /v1/events` et `GET /v1/creators`, compteur commun) par client et par heure |
| `HEALTH_TOKEN`         | _(vide)_          | Optionnel. `GET /health` avec `X-Health-Token: <jeton>` renvoie aussi l'etat de la base ; vide = jamais. 32 caracteres au moins en prod |
| `UPLOAD_PATH`          | `public/uploads/events` | Images de couverture envoyees (re-encodees en WebP). Relatif a `back/` ou absolu ; servi sous `/uploads/events/`. En prod : voir « Images envoyees » |
| `AVATAR_UPLOAD_PATH`   | `public/uploads/avatars` | Photos de profil envoyees (re-encodees en WebP). Relatif a `back/` ou absolu ; servi sous `/uploads/avatars/`. En prod : voir « Images envoyees » |
| `CACHE_PATH`           | `storage/cache`   | Cache fichier (itineraires 3 min, meteo 1 h, etat des fournisseurs). Relatif a `back/` ou absolu ; a rendre inscriptible par PHP |
| `IDFM_API_KEY`         | _(vide)_          | Cle PRIM (« Calculateur IDFM - Acces generique v2 ») pour les itineraires en transports en commun. Vide = mode `transit` en 503. **Obligatoire en prod** |
| `PRIM_URL`             | `https://prim.iledefrance-mobilites.fr/marketplace/v2/navitia` | API Navitia de PRIM. `https` obligatoire en prod |
| `OSRM_URL`             | `https://routing.openstreetmap.de` | Serveur OSRM (a pied, velo, voiture), un chemin par profil (`routed-foot`, `routed-bike`, `routed-car`). `https` obligatoire en prod |
| `OPEN_METEO_URL`       | `https://api.open-meteo.com` | API meteo Open-Meteo (sans cle) : previsions de la page d'un evenement. `https` obligatoire en prod |
| `RATE_LIMIT_ROUTES_PER_HOUR` | `60`        | Calculs d'itineraire par client et par heure (compteur a part : chaque appel consomme le quota PRIM) |
| `SESSION_TTL_HOURS`    | `8`               | Duree maximale d'une session de connexion (cookie et base), meme active |
| `SESSION_IDLE_MINUTES` | `30`              | Session fermee apres ce temps sans requete |
| `RATE_LIMIT_LOGIN_FAILURES_PER_ACCOUNT` | `5` | Echecs de connexion par compte en 15 min (puis `429`) |
| `RATE_LIMIT_LOGIN_FAILURES_PER_CLIENT` | `30` | Echecs de connexion par client en 15 min, tous comptes confondus |
| `RATE_LIMIT_SECRET`    | _(secret de dev)_ | Cle HMAC des compteurs par IP (aucune adresse retrouvable depuis la base). **Obligatoire en prod**, 32 caracteres au moins (`openssl rand -hex 32`) |

### Commentaires dans le `.env`

`# ...` en fin de ligne est un commentaire, **sauf dans une valeur entre
guillemets** (`VAL="a#b"`). Lecture par `App\Core\Env` (teste par `EnvTest`).

---

## 5) Base de donnees (XAMPP + MariaDB)

Voir [`../infra/README.md`](../infra/README.md) pour :

- Installation XAMPP + phpMyAdmin
- Import du schema (`infra/sql/schema/*.sql`) et du seed (`infra/sql/seed.sql`)
- Migrations (`infra/sql/migrations/`) et journal `schema_migrations`
- Codes d'erreur des triggers metier (`SIGNAL SQLSTATE '45000'`, voir section 13)

### Scripts utiles

```bash
./infra/sql/reset_db.sh      # reset total : schema + migrations + seed
./infra/sql/migrate.sh       # applique uniquement les migrations non jouees
```

La base de **tests** (`dayout_test`) est remise a zero automatiquement par
`back/tests/run.sh` avant chaque campagne d'integration. La base de dev n'est
**jamais** touchee par les tests.

---

## 6) Lancement en local

### Option A — Serveur PHP integre (recommande en dev)

Depuis la racine du projet :

```bash
php -S localhost:8000 -t back/public
```

L'API ecoute sur `http://localhost:8000`.

### Option B — XAMPP Apache

Placer le projet dans `C:\xampp\htdocs\dayout` puis ouvrir
`http://localhost/dayout/back/public/health`.

Le prefixe `/dayout/back/public` est **retire automatiquement** du chemin
(deduit de `SCRIPT_NAME`).

### Verification

```bash
curl http://localhost:8000/health
# -> {"data":{"api":"up","time":"2026-11-06T..."}}
curl -H "X-Health-Token: $HEALTH_TOKEN" http://localhost:8000/health   # supervision (HEALTH_TOKEN dans .env)
# -> {"data":{"api":"up","db":"up","time":"2026-11-06T..."}}
```

---

## 7) Architecture du code (MVC + ORM maison)

### Structure

```
back/
├── public/
│   ├── index.php       ← front controller unique
│   └── .htaccess       ← rewrite + blocage des fichiers sensibles
├── src/
│   ├── Core/           ← infrastructure : Config, Env, Container, Clock (SystemClock), Router, RouteCompiler, Request, Response, Controller,
│   │                     Database, HttpException, BusinessException, ErrorKind,
│   │                     RateLimiter (compteurs en base, HMAC de la cle : sert au middleware comme au metier)
│   │   ├── Validation/ ← Validator (regles d'entree), ValidationException (422), Invariant (etat d'un DTO, sinon 500)
│   │   ├── Http/       ← Kernel, Middleware, ExceptionRenderer, DbErrorMapper,
│   │   │                 Cors, SecurityHeaders, RateLimit (middleware de limitation de debit par IP),
│   │   │                 Authenticator (interface) + Authenticate / RequireAuth / RequireRole (middlewares de route), SessionCookie
│   │   ├── HttpClient/ ← appels HTTP sortants : HttpClient (interface) + StreamHttpClient (OSRM, PRIM)
│   │   ├── Log/        ← journalisation (error / info / audit) + ErrorHandler
│   │   ├── Mail/       ← Mailer (interface commune des mails) + LogMailer (mails ecrits dans mail-AAAA-MM-JJ.log)
│   │   └── Orm/        ← moteur ORM maison (Connection, Caster, QueryBuilder, Compiler, Grammar)
│   ├── Shared/         ← petits utilitaires purs, sans dependance a Core ni Model :
│   │                     Password, SecureToken, Uuid7, Geo, DateFormatter
│   ├── Model/          ← M, un dossier par fonctionnalite : tout ce qui concerne une ressource est au meme endroit
│   │   ├── Event/      ← EventService (cas d'usage), EventPolicy (droits), EventDomainService (regles pures),
│   │   │                 EventDao + EventSearchParams + EventRecord + BoundingBox (acces donnees), EventFindQuery
│   │   │                 (query string), EventDto/EventCreateDto/EventUpdateDto (contrat JSON), EventMapper,
│   │   │                 EventAssembler (createurs, categories et ecole reservee via leurs services), EventSchoolDto, EventStatus,
│   │   │                 EventException
│   │   ├── User/       ← comptes : UserDao, UserService (isAdmin, canPublish, schoolIdOf, findContact, pour les autres features), Role, CreatorStatus
│   │   │   ├── Registration/      ← inscription : RegistrationService, RegistrationPolicy, UserCreateDto,
│   │   │   │                        RegisteredUserDto, UserMapper, UserInterestDao, CreatorProfileDao, AccountExistsMail
│   │   │   └── EmailConfirmation/ ← lien de confirmation : EmailConfirmationService, ConfirmationTokenIssuer,
│   │   │                            EmailVerificationDao/Dto, ConfirmationMail, EmailConfirmationException
│   │   ├── Route/      ← itineraire vers un evenement : RouteService, RouteDto, RouteQuery, GeoPoint, TravelMode
│   │   │   ├── Provider/   ← fournisseurs : RoutePlanner (interface), OsrmRoutePlanner, PrimRoutePlanner, PrimClient,
│   │   │   │                 CircuitBreaker
│   │   │   └── TravelTime/ ← duree d'un trajet : TravelTimer (interface), CrowFlyTravelTimer (estimation),
│   │   │                     RoutedTravelTimer (itineraire), TravelTime, TravelSource
│   │   ├── Weather/    ← meteo d'un evenement (G4B-58) : WeatherService (cache 1 h, panne retenue 5 min),
│   │   │                 WeatherDomainService (jours, creneaux, alerte pluie), WeatherDto/WeatherDayDto/WeatherHourDto,
│   │   │                 WeatherStatus, WeatherException
│   │   │   └── Provider/   ← OpenMeteoClient (appel serveur, sans cle)
│   │   ├── Planning/   ← journee planifiee : PlanningService, PlanningSchedule (ordre, trajets, conflits), PlanningDay,
│   │   │                 LegStatus, PlanningDao, PlanningEventDao, DTO
│   │   ├── EventRegistration/ ← inscription a un evenement (SCRUM-52) : EventRegistrationService (cas d'usage, mail),
│   │   │                 EventRegistrationDomainService (regles pures), EventRegistrationDao + EventRegistrationRecord,
│   │   │                 EventRegistrationDto, EventRegistrationMapper, EventRegistrationMail, EventRegistrationStatus,
│   │   │                 EventRegistrationException
│   │   │   └── Reliability/ ← score de fiabilite (G4B-75, D14) : ReliabilityService (recalcul, pause, correction),
│   │   │                     ReliabilityDomainService + ReliabilityRules (bareme), ReliabilityLevel, ReliabilityDao
│   │   │                     (journal attendance_events), MyReliabilityDto, AdminReliabilityDto, AbsenceDto, ReliabilityMail
│   │   ├── Session/    ← connexion (SessionService, LoginPolicy, SessionDao, LoginDto, SessionDto, AuthException)
│   │   ├── Creator/    ← annuaire public des createurs (CreatorService, CreatorDao, CreatorMapper)
│   │   ├── Faq/  Category/  School/
│   │   └── Common/     ← partage par toutes les fonctionnalites : Dao (base), PageRequest, PageDto, MoneyDto,
│   │                     ParsesQueryString ; n'importe aucune fonctionnalite (verifie par ArchitectureTest)
│   ├── Docs/           ← OpenApiSpec : assemble docs/openapi/*.yaml
│   └── Controller/     ← C : logique HTTP, une classe par ressource ; Middleware/ : limites de debit par route
├── config/
│   ├── config.php      ← charge le .env (Core\Env), construit la Config
│   └── container.php   ← racine de composition (Container : Config, Connection, Mailer)
├── routes/             ← un fichier par ressource (charges par api.php)
├── docs/openapi/       ← spec OpenAPI 3.1 en YAML, un fichier par controller
├── storage/logs/       ← logs (crees a la volee, ignores par git)
├── tests/              ← runner maison : Unit/ + Integration/, meme arborescence que src/
├── composer.json       ← autoload PSR-4 : App\ -> src/, Tests\ -> tests/
└── README.md
```

**Dependances entre fonctionnalites : un seul sens, sans boucle.**

```text
Planning -> Route -> Event -> Creator -> User -> Category, School
Faq -> User          Session -> User          EventRegistration -> Event, User
```

Une fonctionnalite utilise le **service**, les DTO et les enums d'une autre, jamais son DAO : le DAO reste un detail
interne (ex. `EventAssembler` passe par `CreatorService` et `CategoryService`, `EventRegistrationService` par
`EventService` et `UserService`). Seule exception, **Session -> User** :
la session est l'etat connecte d'un compte, `SessionDao` lit le compte dans la meme requete que la session et
`VerificationLinkService` ecrit dans la meme transaction que la confirmation d'e-mail. `ArchitectureTest` verifie
ces regles ; une nouvelle dependance qui cree une boucle le fait echouer.

### Patrons d'architecture

#### Controller (couche presentation HTTP)

- Logique HTTP uniquement (parametres, statut, helpers `ok()`, `noContent()`)
- Recoit son service par le constructeur (`public function __construct(private readonly UserService $users)`), construit par le `Container`
- **Aucune regle metier**
- Valide les inputs via `$this->validate()` (body) ou `$this->validateQuery()` (query string)
- Retourne une `Response` (DTO serialise sous `{ data: ... }`)

#### Service (regles metier)

- Orchestre : droits (`XxxPolicy`), regles pures (`XxxDomainService`), DAO, puis DTO (`XxxMapper` ou `XxxAssembler`) ; leve des **exceptions metier** (`EventException::notFound($id)`)
- Recoit ses dependances par le constructeur, jamais de `new` d'un DAO ou d'un service
- Renvoie des **DTO**, jamais une ligne brute du DAO
- Ne connait ni HTTP ni requete

#### DAO (acces donnees, `Model/<Fonctionnalite>/XxxDao`)

- Herite de `App\Model\Common\Dao` et recoit la `Connection` par son constructeur (Container)
- Liste paginee : filtres propres, puis `return $this->paginate($query, $params->page, self::SORT_MAP);`
- Expose des **methodes nommees** (`findPublishedById`, `listAdmins`...) qui appliquent les regles de visibilite
- `find()`, `all()`, `findMany()` sont `protected` (jamais exposes : un `find()` public renverrait un event `draft`)
- Travaille via `$this->query()` (QueryBuilder avec `COLUMNS`, `CASTS`, `FILLABLE`) ou `$this->table()` (builder brut)

#### DTO (contrat JSON)

- `final readonly class ... implements JsonSerializable`
- Proprietes en **camelCase** cote PHP **et** cote API (ADR 0002) : `jsonSerialize()` ecrit les cles camelCase
  (`startAt`, `hasMore`), les regles des DTO d'ecriture lisent des cles camelCase ; la base reste en snake_case et
  seuls les DTO / mappers traduisent (jamais de renommage automatique global des cles)
- Un DTO par usage, comme `XxxCreateDTO` / `XxxUpdateDTO` / `XxxDTO` en Pydantic :
  - `EventDto` : lecture (ce que l'API renvoie)
  - `EventCreateDto` : corps de creation, champs obligatoires et valeurs par defaut
  - `EventUpdateDto` : corps de modification partielle, tout optionnel ; `provided` distingue « absent » de « null »
- Les DTO d'ecriture portent leurs regles (`RULES` pour la creation ; l'update les derive avec `Validator::forUpdate()`, `required` devenant `filled`) et se construisent par `fromArray($json)`, qui valide (422 sinon)
  et ignore ce qu'un client ne peut pas ecrire (`id`, `creatorId`, `status`...) ; un champ derive envoye quand meme
  (`isPaid`) est refuse (422)
- Argent : `MoneyDto` (`{ amount: "15.00", currency: "EUR" }`), centimes en base, conversion par manipulation de
  chaine (jamais de flottant)

#### Mapper

- Conversion **ligne du DAO <-> DTO**
- `toDto(array $row)`, `toDtos(array $rows)`, `toRow(CreateDto)`, `toUpdateRow(UpdateDto)` : aucune validation (faite par les DTO)
- Seuls a connaitre les noms du JSON (renommer un champ cote API ne touche qu'ici)

#### Exceptions

- **`HttpException`** (Core) : reservee a la couche HTTP (routeur, `Request`, middlewares)
- **`ValidationException`** (`Core\Validation`) : levee par `Validator` et les DTO d'ecriture -> 422 avec `errors[] = { field, message }`
- **`BusinessException`** (Core, heritee par les `XxxException` de chaque fonctionnalite) : regle metier levee par un service ; une classe par ressource, un cas par factory nommee ; `ErrorKind` fixe le statut (`NotFound` 404, `Forbidden` 403, `Conflict` 409, `Gone` 410, `Invalid` 422)

### Flux d'une requete

```
HTTP -> public/.htaccess -> public/index.php
     -> autoload, ErrorHandler, config/config.php (Config, Log)
     -> config/container.php (Container : Config + Connection, le reste par les constructeurs)
     -> routes/api.php -> routes/health.php + groupe /v1 (routes/<ressource>.php) [+ routes/docs.php si DOCS_ENABLED]
     -> Kernel::handle(Request::fromGlobals())
          -> Router::dispatch : match {param}, middlewares, Controller::action -> Response
             (controllers et middlewares obtenus du Container, dependances injectees)
             -> Service (Policy, DomainService) -> DAO (methode nommee) -> QueryBuilder -> Compiler (SQL)
                -> Connection (bindings) -> PDO -> MariaDB -> Caster -> Assembler / Mapper -> DTO
          -> toute exception -> ExceptionRenderer -> Response problem+json (RFC 9457)
          -> SecurityHeaders + Cors + X-Request-Id sur toutes les reponses
     -> Response::send() (seul endroit qui ecrit statut, en-tetes et body)
```

---

## 8) Modeles & regles metier

### FAQ

La ressource `/v1/faq` suit la meme structure que les evenements :
`FaqFindQuery` valide la query string, puis `FaqSearchParams` porte les filtres
jusqu'au DAO. `FaqService` renvoie les DTO convertis par `FaqMapper`.

| Methode | Route | Comportement |
| --- | --- | --- |
| GET | `/v1/faq` | Recherche paginee des questions actives |
| GET | `/v1/faq/{id}` | Question active, sinon 404 `FAQ_NOT_FOUND` |
| POST | `/v1/faq` | Creation, 201 avec la question creee |
| PATCH | `/v1/faq/{id}` | Modification des seuls champs fournis, 200 |
| DELETE | `/v1/faq/{id}` | Suppression, 204 sans corps ; 404 si absente |

La liste accepte `q` (question ou reponse, 100 caracteres maximum), `ids`
(50 identifiants maximum), `sortBy` (`sortOrder`, `question`, `createdAt`),
`sortDir` (`asc`, `desc`), `limit` (1 a 100, defaut 20) et `offset`
(0 a 10000, defaut 0). Exemple :
`GET /v1/faq?q=inscription&limit=10&offset=0`.
La reponse utilise `data: { items, limit, offset, hasMore, total }` comme `/v1/events`.
Le front FAQ charge les pages successives pour afficher toutes les questions.

Les routes d'ecriture portent `[RequireAuth::class, new RequireRole(Role::Admin->value)]` : sans session `401`, autre
role `403 ROLE_REQUIRED`, avant le controleur. Le service reverifie en base que l'administrateur n'est pas banni
(`403 FAQ_ADMIN_REQUIRED`). Elles acceptent `question`
(255 caracteres), `answer` (16000 caracteres), `sortOrder` (entier non negatif,
defaut 0) et `active` (booleen, defaut true). Les textes vides et `null` sont refuses.
`question` et `answer` sont obligatoires a la creation ; un PATCH doit contenir
au moins un champ modifiable. Les champs inconnus sont ignores.
Un administrateur peut modifier, reactiver ou supprimer une question inactive ;
elle reste exclue des deux routes GET publiques.

Perimetre : cette ressource fournit la page publique et le CRUD API demande.
Les ecrans d'administration FAQ restent dans SCRUM-79, la gestion des utilisateurs
dans SCRUM-44 et l'authentification commune dans SCRUM-42. `User::isAdmin()` se limite
a la verification du droit d'ecriture FAQ ; aucun compte utilisateur n'est modifie.

### Contact

`Model/Contact` (SCRUM-53) : formulaire public et back-office des messages recus, sur la table `contact_messages`.

| Methode | Route | Comportement |
| --- | --- | --- |
| POST | `/v1/contact-messages` | Public (`Authenticate`) ; `201` avec l'accuse de reception `{ name, email, subject }`, sans identifiant |
| GET | `/v1/admin/contact-messages` | Admin ; non traites d'abord, puis du plus recent au plus ancien (ordre fixe) ; `limit`, `offset` seulement |
| GET | `/v1/admin/contact-messages/{id}` | Admin ; `404 CONTACT_MESSAGE_NOT_FOUND` |
| PATCH | `/v1/admin/contact-messages/{id}` | Admin ; seul `{ "handled": true }` est accepte (`422` sinon : un message traite ne se rouvre pas) ; idempotent, la date et l'admin d'origine sont gardes |

Le corps du `POST` : `name` (100 caracteres), `email`, `subject` (cle de `ContactSubject` : `question`, `technical`,
`report`, `partnership`, `other`, aussi imposee par `chk_contact_subject` en base), `message` (10 a 5000 caracteres),
et `website`, piege a robots (champ cache du formulaire) : rempli, la reponse est la meme mais rien n'est enregistre.
Connecte, le message est rattache au compte (`user_id`) et le cookie exige `X-CSRF-Token`. Les routes admin portent
`RequireAuth` + `RequireRole(admin)` ; le service reverifie en base que l'admin est actif (`403 CONTACT_ADMIN_REQUIRED`).
Audit : `contact.create` (et `blocked` pour un robot), `contact.handle`. Pas d'envoi de mail a l'admin (bonus du ticket
non fait : aucun serveur d'envoi configure).

### Pages legales

`Model/Legal` (SCRUM-80 CGU, SCRUM-48 mentions legales) : textes en Markdown de la table `legal_pages`, un par slug
(`cgu`, `mentions-legales`, `privacy`, `cookies`).

| Methode | Route | Comportement |
| --- | --- | --- |
| GET | `/v1/legal/{slug}` | Public ; `{ slug, title, content, updatedAt }`, sinon 404 `LEGAL_PAGE_NOT_FOUND` |
| PATCH | `/v1/legal/{slug}` | Admin ; modification des seuls champs fournis (`title`, `content`), 200 avec la page |

Le `PATCH` porte `RequireAuth` + `RequireRole(admin)` : sans session `401`, autre role `403 ROLE_REQUIRED`. Le service
reverifie en base que l'admin n'est pas banni (`403 LEGAL_ADMIN_REQUIRED`). Seules les pages du back-office
(`LegalService::EDITABLE_SLUGS` : `cgu` et `mentions-legales`, comme `EDITABLE_LEGAL_PAGES` cote front) sont
modifiables : un autre slug, meme lisible en GET, renvoie `404 LEGAL_PAGE_NOT_FOUND` sans rien ecrire ni auditer.
`title` (160 caracteres) et `content` (100 000 caracteres, Markdown stocke brut) ne peuvent pas etre vides ; les champs
inconnus sont ignores. `updated_at` est pose par le serveur a chaque enregistrement. Audit : `legal.update` avec
l'admin et les champs envoyes.

### Inscription et confirmation de l'adresse

Un etudiant cree son compte avec l'adresse e-mail de son ecole (SCRUM-41), puis le confirme par un lien a usage
unique. Chaque classe a un role :

| Classe | Role |
| --- | --- |
| `User/Registration/UserCreateDto` | corps de `POST /v1/users` : normalisation (e-mail en minuscules, espaces), regles simples et regles multi-champs (meme modele que les autres DTO d'ecriture) |
| `User/Registration/RegistrationPolicy` | ecole et domaine de l'e-mail, adresse deja prise ou compte a remplacer, slugs des centres d'interet |
| `User/Registration/RegistrationService` | ecrit le compte (avec son `public_id` UUID v7, `Shared\Uuid7`), ses interets et la demande createur dans **une transaction**, puis demande le lien |
| `User/EmailConfirmation/EmailConfirmationService` | envoie le lien (jeton + mail) et confirme l'adresse (`POST /v1/email-verifications`) |
| `User/EmailConfirmation/ConfirmationTokenIssuer` | jeton (32 octets, 64 hex), son SHA-256, expiration 24 h ; reutilisable (mot de passe oublie) |
| `User/Registration/CreatorDisplayName` | nom public de la demande : l'association, ou « Prenom N. » a titre individuel |
| `User/EmailConfirmation/ConfirmationMail` | sujet et texte du mail de confirmation (hors du service qui l'envoie) |
| `Core\Clock` | heure courante injectee (`SystemClock`, horloge fixe en test) : expirations testees sans SQL |

| Methode | Route | Comportement |
| --- | --- | --- |
| POST | `/v1/users` | Inscription publique : 201 avec le compte cree (`emailVerified: false`) |
| POST | `/v1/email-verifications` | Confirme l'adresse avec `{ "token": "..." }` du lien, 200 |
| GET | `/v1/schools` | Ecoles actives, triees par nom (liste du formulaire, domaines autorises) ; cache 1 h |
| GET | `/v1/categories` | Categories actives, triees par libelle (centres d'interet) ; cache 1 h |

Regles de `POST /v1/users` (toutes reverifiees par le serveur, meme si le front les controle deja) :

- `profile` : `participant` ou `creator` ; `firstName`, `lastName` (80 caracteres), `email` (sans espaces, stocke
  en minuscules), `schoolId`, `password` (12 caracteres au moins, une majuscule et un chiffre, 72 octets au plus pour bcrypt),
  `termsAccepted` (doit valoir `true`), `interests` (au moins un slug de categorie active), `searchRadiusKm` (1 a 20, defaut 3).
- Createur : `organizationName` (association, club ou BDE, 120 caracteres), sauf `individual: true`.
- `website` : piege a robots, champ cache du formulaire. Rempli : `201` identique a une vraie inscription, sans
  compte ni mail, audit `user.register` `blocked` : le robot n'apprend ni quel champ l'a trahi ni si l'adresse a un compte.
- **Reponse identique dans tous les cas** (anti-enumeration) : `201` et un corps construit depuis la saisie seule
  (`email`, `firstName`, `role`, `creatorStatus`, `emailVerified: false`, `demoConfirmationUrl`), **sans `id`**
  (l'auto-increment distinguerait un vrai compte et revelerait le nombre d'inscrits).
- Le domaine de l'e-mail doit etre celui d'une ecole **active** (sinon `422`, erreur sur `email`) et celui de
  l'ecole choisie (`422` sur `email`) ; ecole inconnue ou inactive : `422` sur `schoolId`. Le trigger
  `trg_users_bi_whitelist` (`50101`, `422 EMAIL_DOMAIN_NOT_ALLOWED`) reste le dernier filet.
- Adresse deja utilisee, par un compte confirme ou par un compte non confirme dont le lien est encore valable (24 h) :
  **meme `201`**, mais aucun compte n'est cree ni remplace ; le proprietaire de l'adresse recoit le mail
  `Model/User/Registration/AccountExistsMail` (« tu as deja un compte », sans rien de ce qui a ete saisi), au plus un par adresse et
  par heure (`RateLimiter`, bucket `account_exists_mail`, adresse en HMAC). Le mot de passe est quand meme hache (bcrypt) :
  le temps de reponse ne trahit pas l'adresse. Toute la saisie est validee **avant** de regarder si l'adresse a un compte
  (une `422` n'en depend jamais). Audit : `user.register` `denied` (`reason: email_taken`). Compte non confirme dont le
  lien a expire : il est **remplace** dans la meme transaction (`ON DELETE CASCADE` : interets, demande createur, jetons),
  sinon une adresse prise par erreur ou au nom d'un autre etudiant le resterait pour toujours (audit :
  `replaced_unverified_user_id`). Deux inscriptions simultanees avec la meme adresse : la cle unique refuse la seconde,
  qui recoit la meme reponse (et declenche le mail « compte existant »). En demo (`MAIL_DEMO=true`, jamais en prod),
  `demoConfirmationUrl` n'est rempli que si un compte a ete cree.
- **Limites** par client et par heure, `429 TOO_MANY_REQUESTS` + `Retry-After` (et le membre `retryAfter` du
  problem+json) au-dela : 5 inscriptions reussies
  (`RegistrationRateLimit`, un formulaire refuse ne compte pas) et 30 tentatives, refusees ou non
  (`RegistrationAttemptRateLimit`). Une adresse deja prise repond `201` et compte donc parmi les inscriptions
  reussies. `Retry-After` donne l'attente reelle avant qu'une place se libere (pas toute la fenetre).
- Mot de passe hache par `Shared\Password` (bcrypt, cost 12), jamais stocke ni journalise en clair.
- Compte cree `role = participant`, `email_verified = 0`. Un createur a `creator_status = pending` et une ligne
  `creator_profiles` : il ne peut pas publier tant qu'un admin n'a pas valide sa demande (`UserService::canPublish`).
  **La liste des demandes a valider (SCRUM-45) doit ne garder que les comptes `email_verified = 1`.**
- Lien `FRONT_URL/confirm-email#token=...` : jeton dans le **fragment**, que le navigateur n'envoie jamais au serveur
  (absent des logs d'acces, du `Referer` et des proxies ; la page front le lit en JS). Seul le SHA-256 du jeton est stocke (`email_verifications`), valable 24 h,
  usage unique. Les jetons expires depuis plus de 7 jours sont purges apres chaque inscription, hors de sa transaction
  (pas de cron). Texte du mail : `Model/User/EmailConfirmation/ConfirmationMail`.
- 201 sans en-tete `Location` : aucune route `GET /v1/users/{id}` n'existe (le profil est SCRUM-43).
- Audit : `user.register`, `user.email_verified` (sans e-mail, mot de passe ni jeton).

`POST /v1/email-verifications` : jeton mal forme ou inconnu `422 VERIFICATION_TOKEN_INVALID`, expire
`410 VERIFICATION_TOKEN_EXPIRED`, deja utilise `410 VERIFICATION_TOKEN_USED` (le lien a existe mais ne servira plus ;
`UPDATE ... WHERE used_at IS NULL`, atomique : deux clics simultanes ne confirment qu'une fois). 30 essais par adresse
IP et par heure (`EmailVerificationRateLimit`). Reponse : `{ emailVerified: true, creatorStatus }` (`none` ou
`pending`). **Choix REST assume** : c'est la consommation d'un jeton, pas la creation d'une ressource, d'ou `200` et
non `201`. `POST` et non `GET` : un antivirus ou un apercu de messagerie qui ouvre le lien ne consomme rien (la page
front `/confirm-email` fait l'appel) ; jeton dans le corps et non dans l'URL : absent des logs d'acces.

Securite : route publique sans session, donc sans jeton CSRF. Un formulaire HTML d'un autre site ne peut envoyer que
du texte ou du multipart (`415`, corps JSON obligatoire) ; un `fetch` JSON d'un autre site passe par une
verification CORS refusee hors de `CORS_ORIGIN`. La connexion (SCRUM-42) devra refuser un compte `email_verified = 0`.

**Mails** : `App\Core\Mail\Mailer` (`send($to, $subject, $body)`) est l'interface commune, a reutiliser pour le
mot de passe oublie (SCRUM-56). Sans serveur de mail dans le projet, `LogMailer` ecrit chaque mail (une ligne JSON :
destinataire, sujet, corps) dans `LOG_PATH/mail-AAAA-MM-JJ.log`, a part des logs `info` / `audit`. En production
(`APP_ENV=prod`), le corps (qui contient le lien) n'est **pas** ecrit. En demo, `MAIL_DEMO=true` renvoie aussi le
lien dans `demoConfirmationUrl` pour l'afficher a l'ecran ; `APP_ENV=prod` avec `MAIL_DEMO=true` est refuse au
demarrage. Un vrai envoi (SMTP) = une autre classe qui implemente `Mailer`, declaree dans `config/container.php` ;
le mail part aujourd'hui dans la transaction (un echec annule l'inscription), ce qui est instantane avec `LogMailer` :
avec SMTP, passer par une table d'envoi (outbox) pour ne pas garder la transaction ouverte pendant l'envoi reseau.

**Limitation de debit** (`Core\Http\RateLimit` + `Core\RateLimiter`) : middleware generique par client, compteur en base
(`rate_limit_hits`, cle en HMAC-SHA256 avec `RATE_LIMIT_SECRET`, purge a chaque ajout). Une sous-classe par usage dans `src/Controller/Middleware/`
(constantes `BUCKET`, `WINDOW_SECONDS` ; seuil `maxHits()` lu dans la Config ; `key()` : le client par defaut ;
`keepsHit()` : ce qui reste compte, tout par defaut, les reussites pour l'inscription, les echecs pour la connexion
via `LoginFailureRateLimit`), declaree sur sa route. La requete est comptee **avant** d'etre traitee, puis retiree du
compte si elle depasse la limite ou ne doit pas compter : une rafale de requetes paralleles ne passe pas. Seuils dans `.env`
(`RATE_LIMIT_*_PER_HOUR`) : un campus derriere une seule IP publique (NAT) partage les limites, a relever si besoin.
Itineraires : `RouteRateLimit` sur `GET /v1/events/{id}/routes` et `GET /v1/plannings/{id}/legs` (un compteur commun, 60 par heure par defaut).
Recherche publique : `PublicSearchRateLimit` sur `GET /v1/events` et `GET /v1/creators` (un compteur commun, 300 par heure
par defaut, genereux car la carte recharge a chaque deplacement). `GET /health` n'en a pas : le compteur est en base,
et `/health` doit repondre meme base indisponible.

Client (`Core\Http\ClientIp`) : `REMOTE_ADDR` (`Request::REMOTE_ADDR`), sauf si elle appartient a `TRUSTED_PROXIES`
(adresses ou plages CIDR) : `X-Forwarded-For` est alors lu de droite a gauche jusqu'a la premiere adresse qui n'est
pas un proxy de confiance (ce qu'un client ecrit lui-meme dans l'en-tete n'est jamais lu). **En production derriere un
reverse proxy, declarer son adresse**, sinon tous les etudiants partagent la limite du proxy. Une IPv6 compte pour
son /64 (un abonne recoit tout un /64).

### Inscription a un evenement

Un compte connecte s'inscrit a un evenement **gratuit et publie**, puis peut se desinscrire jusqu'a son debut. Les
regles sont reparties entre PHP et SQL, chacune a un seul endroit :

| Ou | Regle | Code |
| --- | --- | --- |
| `EventRegistrationDomainService` (PHP, pur) | pas a son propre evenement | `403 OWN_EVENT` |
| | ni inscription ni desinscription une fois l'evenement commence | `409 EVENT_STARTED` |
| | pas deux inscriptions actives (aussi la cle unique `1062` en cas de double clic) | `409 ALREADY_REGISTERED` |
| | desinscription sans inscription active | `404 REGISTRATION_NOT_FOUND` |
| Triggers de `registrations` (SQL, sous le verrou de l'evenement) | evenement publie, places restantes | `409 EVENT_NOT_OPEN` / `EVENT_FULL` |
| | payant : billetterie externe uniquement | `409 EVENT_EXTERNAL_TICKETING` |
| | reserve a une ecole, e-mail confirme, compte non banni, score de fiabilite | `403 EVENT_SCHOOL_RESTRICTED` / `EMAIL_NOT_VERIFIED` / `USER_BANNED` / `RELIABILITY_TOO_LOW` |

- **Reinscription** : une inscription annulee est reactivee (meme ligne, nouveau `registered_at`, nouveau hash de QR
  code) ; le compteur `registered_count` suit par les triggers.
- **Audit** : `registration.create` (avec `reactivated`) et `registration.cancel` dans `audit-AAAA-MM-JJ.log`.
- **Mail** : `EventRegistrationMail` (sujet et texte : titre, date en francais via `Shared\DateFormatter`, lieu, liens
  vers l'evenement et vers `/my-registrations`). Il part apres l'inscription ; un echec est journalise et ne l'annule
  jamais. En dev, `LogMailer` l'ecrit dans `storage/logs/mail-AAAA-MM-JJ.log`.
- **Dependances** : `EventRegistrationService` lit les evenements par `EventService` (`findPublishedRecord`,
  `findOne`, `findUnfinishedPublished`) et le destinataire du mail par `UserService::findContact`, jamais par leurs DAO.
- **Ecole reservee** : `Event.schoolRestricted` vaut `null` (ouvert a toutes les ecoles) ou `{ id, shortName }`
  (`EventSchoolDto`, nom court de l'ecole, sinon son nom). Il remplace l'ancien booleen ; le formulaire de creation
  envoie toujours `restrictedSchoolId`, et la base garde ses deux colonnes.

### Score de fiabilite (G4B-75, D14)

Le bareme est a un seul endroit : `Model/EventRegistration/Reliability/ReliabilityRules` (le seuil de pause est aussi
dans le trigger d'inscription, migration `20261213192756_reliability_score`).

| Regle | Valeur |
| --- | --- |
| Depart (nouveaux comptes) | 60 points, toujours entre 0 et 100 |
| Presence / absence | +5 / -15 (pointe = present, pas de penalite de retard) |
| Desinscription moins de 24 h avant le debut | -5 (plus tot : 0) |
| Joker | la premiere absence de chaque annee scolaire (remis le 1er septembre) ne coute rien, meme apres des presences ; il ne couvre pas les desinscriptions tardives (ligne `is_joker = 1`) |
| Ne comptent pas | evenements payants, evenements annules par l'organisateur |
| Niveaux (indicatifs, pas de limite d'inscriptions) | Exemplaire 75-100, Fiable 50-74, Nouveau avant 3 evenements passes, En progres 30-49, Suspendu 0-29 (seul niveau qui bloque) |
| Pause (niveau Suspendu) | sous 30 : 7 jours sans inscription gratuite, inscriptions gratuites a venir liberees, mail ; ensuite 45 points |
| Correction admin | +20 (+5 si l'absence etait couverte par le joker, qui est rendu), motif court sans justificatif ; leve la pause a 30 ou plus |

- **Pas de tache planifiee** : `ReliabilityService::refresh()` compte les presences et absences pas encore dans le
  journal (`attendance_events`, une ligne par changement, cle unique `(user_id, event_id, kind)` : rejouable), termine
  ou commence une pause. Appele a l'inscription, par `GET /v1/me/reliability` et par la fiche admin.
- **Inscription** (`EventRegistrationService::register`, evenement gratuit) : recalcul, puis dans la transaction de
  l'ecriture `assertCanRegister()` verrouille la ligne du membre (`SELECT ... FOR UPDATE`) : un membre suspendu recoit
  `403 RELIABILITY_PAUSED` (`details.pausedUntil`). Aucune limite du nombre d'inscriptions.
- **Desinscription tardive** : `recordLateCancellation()` apres l'annulation (ligne `cancelled_late`).
- **Presences** : lues dans `registrations.status` (`attended` / `no_show`). Le QR code (G4B-74) les pose ; une fois
  merge, `refresh()` appelle d'abord `AttendanceClosureService::closeEndedEvents()`.
- **Qui voit quoi** : le membre voit son niveau et son score dans son profil (« Mon compte »), avec une courte explication,
  et dans une bulle a chaque connexion ; l'organisateur voit le niveau et le score de chaque inscrit a son evenement
  (`GET /v1/events/{id}/registrations`, via `ReliabilityService::levelsAndScoresOf()`, score enregistre sans recalcul) ;
  l'admin voit le niveau dans la liste des utilisateurs (`GET /v1/admin/users` renvoie aussi le score), le score dans la
  fenetre des absences, et les corrige (`GET /v1/admin/users/{id}/absences`,
  `POST /v1/admin/users/{id}/absences/{registrationId}/correction`). Les autres membres ne voient rien.
- **Audit** : `reliability.pause` et `reliability.correction`.

### Connexion et sessions

`POST /v1/sessions` (`SessionController::create` -> `SessionService::login`) : `LoginDto` (adresse en minuscules ;
pas de regle de complexite, elle vaut a l'inscription), puis `LoginPolicy` :

- adresse inconnue ou mot de passe faux : **meme reponse** `401 INVALID_CREDENTIALS` (+ `WWW-Authenticate`). Adresse
  inconnue : bcrypt est quand meme verifie sur un hash factice, la duree ne revele pas quelles adresses existent ;
- **apres** un mot de passe correct seulement : compte suspendu `403 ACCOUNT_SUSPENDED`, adresse non confirmee
  `403 EMAIL_NOT_VERIFIED` (le front propose `POST /v1/verification-links`). Un createur `pending` se connecte ; il ne
  publie pas (`RequireRole` sur la route, puis `UserService::canPublish`).

**Session en base** (`user_sessions`, `Model/Session/SessionDao`) : chaque connexion ouvre une session neuve
(equivalent de `session_regenerate_id`) et ferme celle que le navigateur presentait deja. Jeton de 32 octets
aleatoires (`Shared\SecureToken`, comme les liens de confirmation) dans le cookie `dayout_session` (`HttpOnly`,
`SameSite=Lax` ; en prod `Secure` et nom `__Host-dayout_session`, que ni un sous-domaine ni une page HTTP ne peuvent
poser : `Core\Http\SessionCookie`), dont seul le **SHA-256** est stocke. Fin de session : 8 h apres la connexion
(`SESSION_TTL_HOURS`) ou 30 min sans requete (`SESSION_IDLE_MINUTES`, `last_seen_at` mis a jour au plus une fois par
minute). `SessionService::closeAllOf` ferme toutes les sessions d'un compte (audit `auth.sessions_closed`) : a appeler
au changement ou a la reinitialisation du mot de passe. Pas de
`session_start()` (elle lit `$_COOKIE` et ecrit ses en-tetes, contre `Request` / `Response`), pas de JWT (il ne se
revoque pas). Reponse `{ user: { id, firstName, role, creatorStatus }, csrfToken, expiresAt }` (`id` = UUID public),
`Cache-Control: no-store`. Hash du seed (cout 10) remplace au cout 12 a la premiere connexion ; `last_login_at` ;
audit `auth.login` (`success` / `failure` / `denied`) et `auth.logout`.

**Authentification des requetes** : `Core\Http\Authenticator` (interface du Core) est implementee par
`Controller\Middleware\SessionAuthenticator` (`config/container.php`). Elle lit le cookie, ou
`Authorization: Bearer <jeton>` (meme valeur : Swagger, outils), relit la session **et le compte** a chaque requete
(suspension, non-confirmation ou changement de role valent des la requete suivante) et pose `RequireAuth::USER_ID`
(id interne) + `USER_ROLE`. `RequireAuth` authentifie puis refuse sans utilisateur (`401`) ; `Authenticate`
authentifie sans rien refuser (`GET /v1/sessions/current`).

**CSRF** : toute ecriture (POST, PUT, PATCH, DELETE) authentifiee par le cookie doit porter `X-CSRF-Token` egal au
`csrfToken` de la session (`hash_equals`), sinon `403 CSRF_TOKEN_INVALID`. Inutile en Bearer.

**Deconnexion** : `DELETE /v1/sessions/current` supprime la session en base et efface le cookie ; idempotente (`204`).
Sessions expirees purgees a chaque connexion (pas de cron).

**Limites** (ticket : 5 essais / 15 min) : `LoginRateLimit` compte les **echecs par compte** (adresse e-mail),
`LoginAttemptRateLimit` les echecs par client tous comptes confondus (30) ; une connexion reussie ne compte pas.
`POST /v1/verification-links` (mot de passe exige, `Model/Session/VerificationLinkService`) partage ces compteurs :
anciens liens non utilises supprimes, nouveau lien 24 h, `201` ; adresse deja confirmee : `409 EMAIL_ALREADY_VERIFIED`.

### Profil

`Model/Profile` (fonctionnalite a part : elle ferme les sessions, donc depend de Session, qui depend deja de User).
Toutes les routes sont sous `/v1/users/me` avec `RequireAuth` : l'id vient de la session, jamais de l'URL.

| Route | Effet |
| ----- | ----- |
| `GET /v1/users/me` | Profil : infos, photo, ecole, role, statut createur, centres d'interet, rayon, `pendingEmail` |
| `PATCH /v1/users/me` | Nom, prenom, centres d'interet (liste remplacee), rayon ; corps vide refuse |
| `PUT /v1/users/me/avatar` | Photo de profil : corps = l'image (JPEG, PNG ou WebP, 2 Mo), re-encodee en WebP sans metadonnees comme les couvertures d'evenements (`Model/Common/UploadedImage`) ; l'ancienne est supprimee ; 20 envois par heure et par compte (`429`) |
| `DELETE /v1/users/me/avatar` | Retire la photo (fichier supprime, `avatarUrl` a null) |
| `PUT /v1/users/me/password` | Ancien mot de passe exige (`422` sur `currentPassword`), regles de l'inscription ; ferme toutes les sessions (`204`, cookie efface) |
| `POST /v1/users/me/email-changes` | Mot de passe actuel exige (`422` sur `currentPassword`) ; domaine d'une ecole partenaire ; lien 24 h envoye a la nouvelle adresse (`202`). Adresse deja prise : meme reponse, sans lien envoye (comme l'inscription, la reponse ne revele pas les comptes) |
| `POST /v1/email-change-confirmations` | Jeton du lien, sans session : l'adresse change, et l'ecole avec elle (trigger `trg_users_bu_whitelist`) (`204`), un e-mail previent l'ancienne adresse ; adresse prise entre-temps : `409 EMAIL_TAKEN` |
| `POST /v1/users/me/creator-request` | Participant sans demande en cours ni validee ; `creator_status` passe a `pending` (`202`) |
| `POST /v1/users/me/deletion` | Supprime le compte (`204`, cookie efface) ; `POST` et non `DELETE` car le mot de passe est dans le corps (un corps de `DELETE` n'a pas de sens defini en HTTP). Mot de passe exige ; refuse a un admin (`403 ADMIN_ACCOUNT`) et a un createur qui a des evenements (`409 ACCOUNT_HAS_EVENTS`) |

L'ecole ne se choisit pas a part : un domaine = une ecole (`schools.email_domain` unique). La demande de changement
d'e-mail vit dans `email_changes` (une par compte), hors de `email_verifications` reserve a l'inscription.
Mot de passe faux (changement, suppression) : 5 echecs par compte en 15 min, puis `429` (`PasswordCheckRateLimit`) ;
5 demandes de changement d'e-mail par heure (`EmailChangeRateLimit`).

### Declarer un DAO

```php
// Exemple : un DAO users plus complet que src/Model/User/UserDao.php
final class UserDao extends Dao
{
    protected const TABLE    = 'users';
    protected const COLUMNS  = ['id', 'email', 'first_name', 'last_name', 'role', 'banned', 'created_at'];  // jamais password_hash
    protected const FILLABLE = ['email', 'first_name', 'last_name'];  // saisie client uniquement
    protected const CASTS    = ['banned' => 'bool', 'created_at' => 'datetime'];

    public function findPublicById(int $id): ?array { return $this->find($id); }
    public function listAdmins(): array
    {
        return $this->query()->where('role', 'admin')->orderBy('last_name')->get();
    }
}
```

| Constante     | Role                                                                 |
| ------------- | -------------------------------------------------------------------- |
| `TABLE`       | nom de la table (obligatoire)                                        |
| `PRIMARY_KEY` | `id` par defaut                                                      |
| `COLUMNS`     | colonnes lues par defaut (le contrat API est dans les `XxxDto`)      |
| `FILLABLE`    | colonnes acceptees par `create()` / `updateById()` (filtre la saisie) |
| `CASTS`       | `int`, `float`, `bool`, `datetime` (ISO 8601 UTC), `json`            |

### Entites principales (voir `infra/sql/schema/`)

- **users** : id (interne, jamais expose), public_id (UUID v7, l'`id` de l'API), email, first_name, last_name, school_id, search_radius_km, role, creator_status, email_verified, banned, reliability_score, created_at
- **email_verifications** : user_id, token_hash (SHA-256), expires_at, used_at ; **user_interests** : user_id, category_id ;
  **creator_profiles** : user_id, display_name (demande createur)
- **schools** : id, name, email_domain (whitelist des domaines d'inscription)
- **events** : id, creator_id, title, slug, description, cover_image_url, start_at, end_at,
  venue_name, address_line, city, postal_code, latitude, longitude, capacity, registered_count,
  price_cents, currency, is_paid, external_ticket_url, school_restricted, restricted_school_id,
  status (`draft` / `published`), published_at, created_at
- **categories** : id, slug, label, active
- **event_categories** : association N<->N (events <-> categories)
- **plannings** : id, user_id, name, day (journee a Paris), travel_mode ; **planning_events** : planning_id, event_id, added_at (ordre = horaires des evenements, ADR 0005)
- **registrations** : id, public_id (UUID v7, pret pour le QR code, pas encore expose), user_id, event_id, status (`registered` / `cancelled` / `attended` / `no_show`)

### Regles metier gerees par triggers SQL

Voir *Gestion des erreurs* (section 13) et [`infra/README.md`](../infra/README.md).

- Domaine email verifie contre `schools.email_domain` (`50101`)
- Compatibilite entre `school_restricted` et `restricted_school_id` (`50201`, `50202`)
- `capacity` jamais sous `registered_count` (`50203`, filet de `PATCH /v1/events/{id}`)
- Compte admin : il modere, il ne s'inscrit pas (`50308`)
- Utilisateur banni (`50301`), score de fiabilite trop bas (`50302`), adresse non confirmee (`50305`)
- Event non ouvert (`50303`), event complet (`50304`), reserve a une autre ecole (`50306`),
  payant : billetterie externe seulement, pas d'inscription interne (`50307`)
- Role admin requis (`50401`-`50404`)

---

## 9) DTO & validation

**Un DTO n'existe jamais dans un etat invalide.** Deux niveaux, chacun a sa place :

| Ou | Quoi | Echec |
| -- | ---- | ----- |
| `fromArray()` (DTO d'ecriture) | Ce que le client envoie : presence, types, formats, bornes (`Validator::check`) | `422 VALIDATION_ERROR`, erreur par champ |
| Constructeur (tous les DTO) | Les invariants de l'objet, quel que soit le chemin qui le construit (`Core\Invariant`) : ids UUID, dates ISO, bornes, enumerations, listes typees, coherence entre champs | `LogicException` : bug ou donnee corrompue, `500` journalise (champs cites, jamais les valeurs) |

Les invariants reprennent les regles du `Validator` (une seule syntaxe) : `Invariant::check($this, [...])`,
`Invariant::that($this, $condition, 'champ', 'message')`, `Invariant::listOf(...)`, `Invariant::path(...)`. Les DTO de
sortie verifient la forme (pas les longueurs de colonne, deja garanties par la base). Bornes des coordonnees :
`Geo::LATITUDE_RULE` / `Geo::LONGITUDE_RULE`. Tests : `tests/Unit/Model/Common/DtoInvariantsTest.php`.

Meme regle pour les objets de requete : `PageRequest` (bornes de pagination), les `*FindQuery` (sortie de `fromQuery`)
et les `*SearchParams` (ce que les DAO recoivent) verifient leurs filtres, et `Model\Common\SearchInvariants` porte
les regles partagees : listes d'UUID en minuscules (colonnes `ascii_bin`), sans doublon, 50 au plus ; slugs ; cle de tri
connue de la ressource ; periode dans l'ordre ; zone de recherche complete (centre + rayon) ou absente. `RouteQuery`
garantit que la position de depart est arrondie a ~10 m. Tests : `tests/Unit/Model/Common/QueryInvariantsTest.php`.

### DTO de sortie (immuable)

```php
// src/Model/Event/EventDto.php
final readonly class EventDto implements JsonSerializable
{
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public ?string $coverImageUrl,
        public string $startAt, // ISO 8601 UTC
        public MoneyDto $price, // centimes -> { amount: "15.00", currency: "EUR" }
        // ...
    ) {}

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'coverImageUrl' => $this->coverImageUrl,
            'startAt' => $this->startAt,
            'isPaid' => $this->isPaid(),   // derive : price.amount > 0
            'price' => $this->price,
            // ...
        ];
    }
}
```

### DTO d'ecriture (avec regles de validation)

```php
// src/Model/Event/EventCreateDto.php : tout ce qu'il faut pour creer
final readonly class EventCreateDto
{
    public const RULES = [
        'title'    => 'required|string|max:180',
        'startAt'  => 'required|datetime',          // cles du JSON, en camelCase
        'capacity' => 'nullable|int|min:1|max:4294967295',
        'price'    => 'array',                      // { amount, currency } -> MoneyDto::fromInput()
        // ...
    ];

    public static function fromArray(array $json): self; // valide + regles croisees (dates, billetterie)
}

// src/Model/Event/EventUpdateDto.php : memes champs, tous optionnels
final readonly class EventUpdateDto
{
    public const RULES = [
        'title'    => 'string|max:180',   // pas de required ; null refuse (colonne NOT NULL)
        'capacity' => 'nullable|int|min:1|max:4294967295',
        // ...
    ];

    public static function fromArray(array $json): self; // 422 si corps vide
    public function has(string $field): bool;           // champ envoye ?
}
```

### Validator — regles disponibles

| Regle      | Accepte                                                              |
| ---------- | -------------------------------------------------------------------- |
| `required` | present, non `null`, ni chaine vide (apres trim), ni tableau vide    |
| `filled`   | si present : ni chaine vide (apres trim), ni tableau vide (PATCH)    |
| `nullable` | `null` autorise (les autres regles sont ignorees)                    |
| `string`   | chaine                                                               |
| `int`      | entier ou chaine d'entier (`"12"`), caste en int                     |
| `number`   | entier, decimal ou chaine decimale, caste en float                   |
| `bool`     | `true`/`false`, `1`/`0`, `"true"`/`"false"`, caste en bool           |
| `array`    | tableau                                                              |
| `email`    | adresse email valide                                                 |
| `url`      | URL `https://` publique : ni identifiants, ni `localhost`/IP privee, caracteres RFC 3986 |
| `date`     | `AAAA-MM-JJ` (refuse `2026-02-31`)                                   |
| `datetime` | ISO 8601 avec fuseau (`2026-11-07T20:00:00Z`, `...+01:00`)           |
| `slug`     | minuscules, chiffres et tirets simples                               |
| `min:n`    | longueur d'une chaine, valeur d'un int, taille d'un tableau          |
| `max:n`    | idem                                                                 |
| `in:a,b`   | une des valeurs listees (sensible a la casse)                        |

### Usage dans un controller

```php
public function create(Request $request): Response
{
    $dto = EventCreateDto::fromArray($request->json());
    $id = $this->events->create(EventMapper::toRow($dto), ['creator_id' => $userId, 'status' => 'draft']);
    return $this->ok(['id' => $id], 201);
}
```

Reponse en cas d'erreur (`application/problem+json`, une entree par champ, premiere regle qui echoue, dans l'ordre
des regles) :

```json
{
  "type": "about:blank",
  "title": "Unprocessable Content",
  "status": 422,
  "detail": "Invalid input",
  "instance": "/v1/events",
  "code": "VALIDATION_ERROR",
  "requestId": "53a02c344276db71",
  "errors": [
    { "field": "title", "message": "This field is required" },
    { "field": "price.amount", "message": "Must be a decimal string with at most 2 decimals, between \"0.00\" and \"42949672.95\"" }
  ]
}
```

### Dates

- Format **ISO 8601** avec fuseau (`2026-11-07T20:00:00+00:00`, `DateTime::ATOM`)
- Toujours en **UTC** cote sortie

---

## 10) Mappers

### Localisation

Un mapper par fonctionnalite, a cote de son DTO :

- [`EventMapper.php`](src/Model/Event/EventMapper.php)
- [`CategoryMapper.php`](src/Model/Category/CategoryMapper.php)

### Operations

```php
EventMapper::toDto(array $row): EventDto                  // 1 ligne -> DTO
EventMapper::toDtos(array $rows): array                   // liste -> liste de DTO
EventMapper::toRow(EventCreateDto $dto): array            // creation -> colonnes SQL
EventMapper::toUpdateRow(EventUpdateDto $dto): array      // modification -> colonnes envoyees uniquement
```

### Regle

- Les mappers (et les regles des DTO d'ecriture) sont **les seuls** a traduire entre convention BDD (snake_case) et
  convention API (camelCase) ; `EventMapper::FIELD_COLUMNS` dit quelles colonnes ecrit chaque champ JSON
  (`price` -> `price_cents`, `currency`, `is_paid`)
- Renommer un champ touche **uniquement** le mapper et le DTO
- **Aucune** logique metier (reservee au service)

---

## 11) Repositories (acces donnees) — ORM maison

### ORM

Le moteur est dans [`src/Core/Orm/`](src/Core/Orm/), la base des DAO dans [`src/Model/Common/Dao.php`](src/Model/Common/Dao.php), chaque `XxxDao` dans le dossier de sa fonctionnalite.

| Classe                  | Role                                                                    |
| ----------------------- | ----------------------------------------------------------------------- |
| `Common\Dao` (Model/)   | base des DAO : `find`, `findMany`, `create`, `updateById`, `deleteById`, `paginate` |
| `Query\QueryBuilder`    | requetes fluentes (`where`, `join`, `orderBy`, `get`, `count`...)       |
| `Query\Compiler`        | assemble le SQL ; `Query\Grammar` valide et quote les identifiants       |
| `Connection`            | execute le SQL via PDO (bindings, transactions, savepoints)             |
| `Caster`                | casts des lignes lues (`int`, `bool`, `datetime`, `json`...)            |
| `Rows`                  | `keyBy` / `groupBy` pour assembler des chargements batch                |

### Lecture

```php
$this->find($id);                                            // ignore la visibilite (protected)
$this->findMany([1, 2, 2, 3]);                               // [1 => [...], 2 => [...], 3 => [...]] (1 requete)

$this->query()->where('school_id', 1)->orderBy('last_name')->limit(20)->get();
$this->query()->where('reliability_score', '<', 40)->count();
$this->query()->whereIn('id', [1, 2, 3])->pluck('email');
$this->query()
    ->where(fn ($q) => $q->where('role', 'admin')->orWhere('banned', true))  // ( ... OR ... )
    ->whereNotNull('last_login_at')
    ->forPage(2, 20)
    ->get();
$this->query()->where('role', 'admin')->exists();
```

### Ecriture

```php
// 1er arg : saisie client (filtree par FILLABLE)
// 2e arg : champs fixes par le serveur (non filtres)
$id = $users->create($data, ['password_hash' => Password::hash($password)]);
$users->updateById($id, ['first_name' => 'B']);  // nb de lignes modifiees
$users->deleteById($id);

// Rien d'ecrivable -> LogicException : le *UpdateDto a deja refuse un body vide (422)

// Requete libre (sans FILLABLE ni casts)
$this->table()->where('event_id', 4)->update(['status' => 'cancelled']);

// Transaction : le service recoit la Connection par son constructeur ; une seule par Container,
// donc tous les models de la requete participent
$this->connection->transaction(function (Connection $db) use ($events) {
    // tout ou rien
});
// Imbricable : la transaction interne pose un SAVEPOINT
```

### Jointures / agregats (`$this->table()` : builder brut)

```php
$this->table()
    ->select('events.id', 'events.title', 'u.email AS creator_email')
    ->selectRaw('COUNT(r.id) AS nb_registrations')
    ->join('users AS u', 'u.id', '=', 'events.creator_id')
    ->leftJoin('registrations AS r', 'r.event_id', '=', 'events.id')
    ->groupBy('events.id', 'events.title', 'u.email')
    ->orderByDesc('nb_registrations')
    ->get();
```

`->toSql()` / `->getBindings()` affichent la requete generee pour debugger.

### Regle anti N+1

Ne jamais appeler `find()` dans une boucle. Charger les relations en **une** requete,
puis les rattacher en PHP avec `Rows::keyBy` / `Rows::groupBy` :

```php
// Nombre de requetes constant, quel que soit le nombre d'events
[$items] = $this->events->findManyPublished($params);
$byEvent = $this->categories->listActiveByEvent(array_column($items, 'id'));
$items   = array_map(fn ($e) => $e + ['categories' => $byEvent[$e['id']] ?? []], $items);
```

### Garde-fous

- Valeurs toujours bindees (`?`), noms de colonnes valides par regex et quotes en backticks
- Operateurs, sens de tri, types de jointure en whitelist
- `update()` / `delete()` refuses sans `WHERE`
- `where('col', '>', null)` refuse (toujours faux en SQL)
- `selectRaw()` / `whereRaw()` : passer par les bindings, **jamais** concatener d'entree utilisateur
- Erreurs SQL (contraintes, triggers) remontees en `PDOException`, traduites par `DbErrorMapper` (section 13)

---

## 12) Controleurs (Router + Request/Response)

### Endpoints exposes

| Methode | Chemin               | Query params                                   | 200 — shape (sous `data`)             | Erreurs                                               |
| ------- | -------------------- | ---------------------------------------------- | ------------------------------------- | ----------------------------------------------------- |
| GET     | `/health`            | — ; en-tete optionnel `X-Health-Token`         | `{ api, time }` ; `{ api, db, time }` avec le bon jeton (`HEALTH_TOKEN`) | —                       |
| GET     | `/v1/events`         | `limit` (1-100, def. 20), `offset` (0-10000, def. 0), `from` (ISO 8601, def. maintenant) + filtres (`EventFindQuery`, voir ci-dessous) | `{ items: Event[], limit, offset, hasMore, total }` | `422 VALIDATION_ERROR` (param invalide ou hors bornes), `429` (recherche publique) |
| GET     | `/v1/events/{id}`    | — (`id` entier via regex `\d+`)                | `Event` (avec `creator`)                | `404 EVENT_NOT_FOUND`, `404 NOT_FOUND` si `{id}` non num. |
| GET     | `/v1/events/{id}/routes` | `mode` (`transit`, `walking`, `cycling`, `driving`), `fromLat`, `fromLng` (arrondis a ~10 m) | `Route[]` (le meilleur ; en transports, arrivee visee a l'heure de debut) | `404 EVENT_NOT_FOUND` / `ROUTE_NOT_FOUND`, `422 VALIDATION_ERROR` / `EVENT_LOCATION_MISSING`, `429`, `503 ROUTE_UNAVAILABLE` + `Retry-After` |
| GET     | `/v1/events/{id}/weather` | — ; public                          | `Weather` : `status` (`forecast`, `too_far`, `past`, `no_location`), `isOutdoor`, jours de l'evenement (7 au plus, heure de Paris) avec resume et jusqu'a 5 creneaux, `rainLikely` (60 % ou plus), `availableFrom` au-dela de 16 jours, `source` (credit Open-Meteo) ; cache serveur 1 h | `404 EVENT_NOT_FOUND`, `503 WEATHER_UNAVAILABLE` + `Retry-After` |
| POST    | `/v1/events`         | — ; body `EventCreate` ; **auth**              | `201` `Event` (cree en `draft`)       | `401`, `403 ROLE_REQUIRED` / `CREATOR_REQUIRED`, `409 CONFLICT` (slug), `415`, `422` |
| PATCH   | `/v1/events/{id}`    | — ; body `EventUpdate` (partiel, ou `{"status": ...}` seul) ; **auth** | `Event`                               | `401`, `403`, `404`, `409 EVENT_INVALID_STATUS` / `EVENT_FIELDS_LOCKED`, `415`, `422` |
| DELETE  | `/v1/events/{id}`    | — ; **auth** ; brouillons uniquement           | `204`                                 | `401`, `403`, `404`, `409 EVENT_INVALID_STATUS` |
| GET     | `/v1/events/{id}/registration` | — ; **auth**                           | `EventRegistration` : mon inscription active, avec l'evenement | `401`, `404 EVENT_NOT_FOUND` / `REGISTRATION_NOT_FOUND` |
| POST    | `/v1/events/{id}/registration` | — ; sans corps ; **auth**              | `201` `EventRegistration` (`event.registeredCount` compte deja la place) + mail de confirmation | `401`, `403 OWN_EVENT` / `EVENT_SCHOOL_RESTRICTED` / `EMAIL_NOT_VERIFIED` / `USER_BANNED` / `RELIABILITY_TOO_LOW` / `CSRF_TOKEN_INVALID`, `404 EVENT_NOT_FOUND`, `409 ALREADY_REGISTERED` / `EVENT_STARTED` / `EVENT_FULL` / `EVENT_EXTERNAL_TICKETING` / `EVENT_NOT_OPEN` |
| DELETE  | `/v1/events/{id}/registration` | — ; **auth** ; jusqu'au debut          | `204`, place liberee                  | `401`, `403 CSRF_TOKEN_INVALID`, `404 EVENT_NOT_FOUND` / `REGISTRATION_NOT_FOUND`, `409 EVENT_STARTED` |
| GET     | `/v1/me/reliability` | — ; **auth**                                   | `MyReliability` : niveau, score et fin de pause ; recalcule a chaque lecture | `401` |
| GET     | `/v1/me/registrations` | — ; **auth**                                   | `{ items: EventRegistration[] }` : a venir (en cours compris), du plus proche au plus lointain | `401` |
| GET     | `/v1/events/{id}/registrations` | — ; **auth** ; createur de l'evenement ou admin | `EventRegistrants` : l'evenement, `presenceRecorded` (gratuit termine, non annule) et les inscrits actifs (`firstName`, `lastName`, `school`, `registeredAt`, `presence` une fois l'evenement termine, `reliabilityLevel` et `reliabilityScore` ; pas d'e-mail), du plus ancien au plus recent ; audit `registration.list` | `401`, `403 ROLE_REQUIRED` / `CREATOR_REQUIRED` / `EVENT_FORBIDDEN` (evenement d'un autre createur), `404 EVENT_NOT_FOUND` (inexistant, ou brouillon d'un autre) |
| GET     | `/v1/creators`       | `q`, `schoolId`, `ids` (UUID, CSV), `hasUpcomingEvents`, `from`, `sortBy` (`displayName`, `createdAt`), `sortDir`, `limit`, `offset` (`CreatorFindQuery`) | `{ items: Creator[], limit, offset, hasMore, total }` (approuves, non bannis ; `id` = UUID v7) | `422 VALIDATION_ERROR`, `429` (recherche publique) |
| POST    | `/v1/users`          | — ; body `UserCreate` ; public                 | `201` `RegisteredUser` (sans `id`, meme reponse si l'adresse a deja un compte) | `415`, `422` (dont domaine refuse sur `email`, `EMAIL_DOMAIN_NOT_ALLOWED`), `429` |
| POST    | `/v1/email-verifications` | — ; body `{ token }` ; public             | `{ emailVerified, creatorStatus }`    | `410 VERIFICATION_TOKEN_USED` / `_EXPIRED`, `415`, `422 VERIFICATION_TOKEN_INVALID`, `429` |
| POST    | `/v1/sessions`       | — ; body `{ email, password }` ; public        | `201` `Session` + cookie `dayout_session` | `401 INVALID_CREDENTIALS`, `403 ACCOUNT_SUSPENDED` / `EMAIL_NOT_VERIFIED`, `415`, `422`, `429` |
| GET     | `/v1/sessions/current` | —                                            | `Session`, ou `null` pour un visiteur (jamais `401`) | — |
| DELETE  | `/v1/sessions/current` | — ; `X-CSRF-Token` avec le cookie            | `204` + cookie efface (idempotent)    | `403 CSRF_TOKEN_INVALID` |
| POST    | `/v1/verification-links` | — ; body `{ email, password }` ; public    | `201` `{ demoConfirmationUrl }` (nouveau lien par mail) | `401`, `403 ACCOUNT_SUSPENDED`, `409 EMAIL_ALREADY_VERIFIED`, `415`, `422`, `429` |
| GET     | `/v1/plannings`      | `sortBy` (`day`, `name`, `createdAt`), `sortDir`, `limit`, `offset` ; **auth** | `{ items: PlanningSummary[], limit, offset, hasMore, total }` (les miens) | `401`, `422` |
| POST    | `/v1/plannings`      | — ; body `{ name, day, travelMode? }` ; **auth** | `201` `Planning`                    | `401`, `403 CSRF_TOKEN_INVALID`, `415`, `422` |
| GET     | `/v1/plannings/{id}` | — ; **auth**                                   | `Planning` : evenements dans l'ordre chronologique, `legs` estimes (vol d'oiseau) | `401`, `404 PLANNING_NOT_FOUND` (aussi celui d'un autre) |
| GET     | `/v1/plannings/{id}/legs` | — ; **auth** ; `RouteRateLimit`           | `PlanningLeg[]` par itineraire (PRIM / OSRM), estimation si le calcul echoue | `401`, `404`, `429` |
| PATCH   | `/v1/plannings/{id}` | — ; body `{ name?, travelMode? }` ; **auth**   | `Planning`                            | `401`, `403`, `404`, `415`, `422` |
| DELETE  | `/v1/plannings/{id}` | — ; **auth**                                   | `204`                                 | `401`, `403`, `404` |
| PUT     | `/v1/plannings/{id}/events/{eventId}` | — ; **auth** ; idempotent      | `Planning`                            | `401`, `403`, `404 PLANNING_NOT_FOUND` / `EVENT_NOT_FOUND`, `409 PLANNING_FULL` (8 max), `422 PLANNING_EVENT_OUTSIDE_DAY` |
| DELETE  | `/v1/plannings/{id}/events/{eventId}` | — ; **auth**                   | `Planning`                            | `401`, `403`, `404 PLANNING_NOT_FOUND` / `PLANNING_EVENT_NOT_FOUND` |
| GET     | `/v1/schools`        | —                                              | `School[]` (actives, par nom), cache 1 h | —                                                  |
| GET     | `/v1/categories`     | —                                              | `Category[]` (actives, par libelle), cache 1 h | —                                            |
| GET     | `/v1/faq`, `/v1/faq/{id}` (+ POST, PATCH, DELETE) | voir [FAQ](#faq) | `{ items: Faq[], limit, offset, hasMore, total }` / `Faq` | `404 FAQ_NOT_FOUND`, `401`, `403`, `422` |
| GET     | `/v1/legal/{slug}` (+ PATCH admin) | voir [Pages legales](#pages-legales) | `LegalPage` | `401`, `403 ROLE_REQUIRED` / `LEGAL_ADMIN_REQUIRED`, `404 LEGAL_PAGE_NOT_FOUND`, `415`, `422` |
| POST    | `/v1/contact-messages` (+ `/v1/admin/contact-messages`, GET, PATCH) | voir [Contact](#contact) | `ContactReceipt` / `{ items: ContactMessage[], limit, offset, hasMore, total }` / `ContactMessage` | `401`, `403`, `404 CONTACT_MESSAGE_NOT_FOUND`, `415`, `422` |
| GET     | `/docs`              | —                                              | Swagger UI (hors enveloppe)           | `404` si `DOCS_ENABLED=false`                         |
| GET     | `/openapi.json`      | —                                              | spec OpenAPI 3.1 brute (hors enveloppe) | `404` si `DOCS_ENABLED=false`                       |

Toute route metier hors `/v1` (`/events`, `/users`...) repond `404 NOT_FOUND`.

### Pagination des evenements

`EventController::findMany()` est l'equivalent de la methode `EvenementController::liste()`
du ticket. La query string est lue par `EventFindQuery` (`src/Model/Event/`), qui valide
et convertit les filtres en `EventSearchParams`. Le DAO `Event::findManyPublished()` applique
le filtre `published`, `end_at > from` et les filtres optionnels, puis `paginate()` (herite du DAO de base)
applique le tri (`sortBy` puis `id`) et `LIMIT / OFFSET`, et renvoie `[items, total]`. Tri et fenetre voyagent
dans un `PageRequest` commun a toutes les listes : les regles `sortBy` / `sortDir` / `limit` / `offset` viennent
de `ParsesQueryString::pageRules()`, les tris acceptes sont les cles de `SORT_MAP` du DAO (la premiere est le tri
par defaut). Le service renvoie un `PageDto` (generique, commun a toutes les listes).
Les evenements en cours sont inclus jusqu'a leur fin.

Filtres : `startFrom` / `startTo` (debut), `q` (titre, description, lieu, ville, libelle de categorie), `city`,
`categories` et `ids` (CSV), `creatorId` (UUID v7 du createur, `creator.id` ; un entier donne 422), `isFree`,
`available`, `lat` / `lng` / `radius` (ensemble), `sortBy` (`startAt`, `createdAt`, `title`, `price`),
`sortDir` (`asc`, `desc`).

Chaque element porte son `creator`, comme le detail : categories et createurs sont charges
en une requete chacun pour toute la page (pas de N+1).

Exemples : `GET /v1/events?limit=20&offset=0`, puis `GET /v1/events?limit=20&offset=20`.
Conserver le meme `from` ISO 8601 entre les pages fixe le filtre temporel.
`total` vient d'un `COUNT(*)` sur la meme requete filtree, et `hasMore` vaut
`offset + nombre d'elements < total`. Une derniere page pleine a aussi `hasMore: false` ; un offset
au-dela des resultats renvoie `items: []`. Ce filtre temporel ne constitue pas un
instantane des donnees : une creation ou une modification concurrente peut encore deplacer les pages.

### Ecritures (create / update / delete)

`EventController::create()`, `update()` et `delete()` sont declares avec le middleware `RequireAuth`
(`src/Core/Http/RequireAuth.php`) : sans attribut `user_id` sur la requete, reponse `401 UNAUTHORIZED`
(en-tete `WWW-Authenticate: Bearer`). Cet attribut ne peut pas venir du client (ni query, ni header) :
seul `RequireAuth` le pose, apres avoir authentifie la session (voir « Connexion et sessions », section 8). Les
routes d'ecriture portent aussi `new RequireRole(Role::Creator->value)` : un participant (createur en attente compris) recoit
`403 ROLE_REQUIRED` avant le controleur. Avec le cookie, chaque ecriture porte `X-CSRF-Token` (`403 CSRF_TOKEN_INVALID`).

Toute ecriture exige un createur approuve (ou admin) non banni et dont l'adresse est confirmee (`UserService::canPublish`), sinon
`403 CREATOR_REQUIRED` : un createur banni perd aussi la main sur ses events existants. Sur l'event
d'un autre : `403 EVENT_FORBIDDEN` s'il est publie, `404` sinon (un brouillon ne doit pas se reveler).
Le corps doit etre en `Content-Type: application/json` (`415` sinon : pas de requete CSRF « simple »).
Chaque ecriture est tracee par `Log::audit` (`event.create`, `event.update`...).

- `create` : l'event est cree en `draft` ; le createur et `status` sont fixes par le serveur.
- Prix : `price: { "amount": "15.00", "currency": "EUR" }` (chaine decimale, 2 decimales au plus, de `"0"` a
  `"42949672.95"`, borne de la colonne `price_cents INT UNSIGNED` ; seule `EUR` est acceptee ; erreurs sur
  `price.amount` / `price.currency`). Converti en centimes sans flottant (`MoneyDto::parseCents`). `isPaid` est
  **derive** (`amount > 0`) et ecrit en base avec le prix ; l'envoyer donne 422. Sans `price` a la creation : gratuit.
- `update` : en `draft` ou `published` seulement (`409 EVENT_INVALID_STATUS`). Les regles croisees
  (fin apres debut, billetterie selon le prix) se verifient avec les valeurs actuelles des champs non envoyes.
  Publie, `restrictedSchoolId` est fige ; avec des inscriptions, `startAt`, `endAt` et `price` aussi
  (`409 EVENT_FIELDS_LOCKED`, membre `fields` du problem+json : noms des champs JSON). `capacity` ne peut
  pas descendre sous `registered_count` (`422` sur `capacity`).
  **Concurrence** : verifications sur la ligne lue, puis ecriture conditionnelle (`Event::updateIfUnchanged` :
  `UPDATE ... WHERE id = ? AND status = <statut lu> [AND registered_count = 0] [AND registered_count <= <capacite>]`),
  evaluee sous le verrou de ligne que prend aussi une inscription (`sp_lock_event_seat`). Si l'event a change entre-temps
  (annule, nouvelle inscription), il est relu et reverifie : erreur precise (`409 EVENT_INVALID_STATUS`,
  `409 EVENT_FIELDS_LOCKED`, `422` sur `capacity`). Dernier filet en base : `trg_events_bu` refuse
  `capacity < registered_count` (`50203`, `422 CAPACITY_BELOW_REGISTRATIONS`).
- Billetterie : un event **payant** (`price.amount > 0`) n'a pas d'inscription interne (`50307` en base), il lui faut
  `externalTicketUrl` (URL `https` publique) pour etre publie, et il la garde une fois publie ; un event **gratuit**
  n'en a jamais (`422` sur `externalTicketUrl`). Un brouillon payant peut encore en etre depourvu.
- Changement de statut par `PATCH`, avec `status` seul dans le corps :
  - `{"status": "published"}` : `draft` -> `published` et `published_at`, refuse si l'event est deja termine ;
  - `{"status": "cancelled"}` : `published` -> `cancelled` ; inscriptions et historique conserves.
- `delete` : brouillons uniquement (`DELETE ... WHERE status = 'draft'`, atomique). Un event publie a un
  historique (inscriptions, clics, presences, signalements) que les `ON DELETE CASCADE` effaceraient :
  il s'annule.

### Detail d'un evenement

`EventController::findOne()` correspond a `EvenementController::detail($id)` dans le ticket.
`EventService::findOne()` charge l'evenement comme un element de liste :
`Event::findPublishedById()`, puis `Category::listActiveByEvent()` (categories actives,
ordre `label, id`) et `Creator::listPublicByIds()` (jointures `creator_profiles`, `schools`).

`registered_count` est la colonne denormalisee, tenue a jour par les triggers de
`registrations` (`sp_registered_count_add`, inscriptions actives au sens de
`fn_registration_is_active`) : la liste et le detail affichent le meme compteur.

Un seul DTO, `EventDto`, sert en liste et en detail ; il contient `creator`
(`id` = UUID v7 public `users.public_id`, `displayName`, `description`, `avatarUrl`, `schoolName`). Le nom et la description
proviennent de `creator_profiles`, avec en secours le prenom et l'initiale du nom (« Alice A. »,
jamais le nom complet) et la bio utilisateur ;
l'ecole et l'avatar peuvent etre `null`. Aucun email, telephone, score de fiabilite ou
champ de moderation n'est expose. Les statuts non `published` et les events de createurs bannis
restent invisibles en lecture publique.

Avant l'acces a la base, `findOne()` rejette avec une 404 les identifiants non decimaux,
nuls, negatifs, avec zero initial ou hors de la plage des entiers PHP. Le service est
instancie a la premiere utilisation, apres validation : un identifiant invalide ne
depend pas de la disponibilite de la base. Les valeurs non numeriques sont aussi
rejetees par le routeur. Un evenement inexistant ou non publie produit la meme
erreur `EVENT_NOT_FOUND` (HTTP 404), sans indiquer s'il s'agit d'un brouillon ou d'une archive.

### Format de reponse

Succes (`application/json`) :

```json
{ "data": { "id": 3, "title": "Hackathon DayOut 48h", "isPaid": true, "price": { "amount": "15.00", "currency": "EUR" },
            "creator": { "id": "01a19467-f7a0-77d5-a2c2-7f494146a364", "displayName": "Epitech Events" } } }
```

Erreur (`application/problem+json`, RFC 9457, jamais d'enveloppe `data`) :

```json
{
  "type": "about:blank",
  "title": "Not Found",
  "status": 404,
  "detail": "Event not found",
  "instance": "/v1/events/42",
  "code": "EVENT_NOT_FOUND",
  "requestId": "53a02c344276db71",
  "id": 42
}
```

`Response::problem()` construit ce corps : `title` = libelle HTTP standard du statut, `requestId` = en-tete
`X-Request-Id`, `instance` = chemin sans query string. Les `details` d'une exception deviennent des membres
d'extension au premier niveau, deja en camelCase a la source (`retryAfter`, `id`, `fields`, `currentStatus`, `path`) ;
ils ne remplacent jamais un membre reserve (`type`, `title`, `status`, `detail`, `instance`, `code`, `requestId`,
`errors`).

### Declarer une route

```php
// routes/users.php (charge dans le groupe /v1 par routes/api.php : la route sert GET /v1/users/{id})
<?php declare(strict_types=1);
use App\Controller\UserController;

/** @var \App\Core\Router $router */
$router->get('/users/{id:\d+}', [UserController::class, 'show']);
```

Un fichier de routes ne porte jamais `/v1` lui-meme : `routes/api.php` charge tous les fichiers (sauf `health.php` et
`docs.php`, a la racine) dans `$router->group('/v1', ...)`.

Parametres : `{id}` (tout sauf `/`) ou `{id:regex}` ; `.` n'est pas un joker (le reste du chemin est pris a la lettre).

### Groupes et middlewares

```php
$router->group('/events', [Authenticate::class], function (Router $r) {
    $r->post('', [EventController::class, 'create'], [RequireAuth::class, new RequireRole('creator')]);
    $r->delete('/{id:[0-9a-f-]{36}}', [EventController::class, 'delete'], [RequireAuth::class, new RequireRole('admin')]);
});
```

Un middleware peut refuser (`throw new HttpException(401, ...)`), enrichir la requete
(`$next($request->withAttribute('user', $user))`) ou agir apres (`$next($request)->withHeader(...)`).

### Droits d'acces : tout dans le fichier de routes

Connexion et role se lisent au meme endroit, la route :

```php
$router->get('/plannings', [PlanningController::class, 'findMany'], [RequireAuth::class]);          // connecte
$router->post('/faq', [FaqController::class, 'create'], [RequireAuth::class, new RequireRole(Role::Admin->value)]);
$router->post('/events', [EventController::class, 'create'], [RequireAuth::class, new RequireRole(Role::Creator->value)]);
```

`RequireAuth` refuse un visiteur (`401`), puis `RequireRole` un mauvais role (`403 ROLE_REQUIRED`, membre `roles` ;
un admin y passe). `RequireRole::only(...)` exclut l'admin : il administre, il n'a ni planning, ni inscription, ni
evenement a publier (`/plannings`, `/events/{id}/registration`, `/me/registrations`, `POST /events`, `/events/mine`).
Il garde la modification et la suppression d'un evenement (moderation). Le controleur et le service ne sont jamais atteints par un mauvais role. Les services gardent
leurs verifications en base (compte banni, createur approuve) : la route filtre au prealable, elle ne les remplace pas.
`RequireRoleTest` verifie que chaque ecriture d'evenement et de FAQ declare son role.

### Action typique

```php
public function show(Request $request): Response
{
    return $this->ok($this->events->getPublic((int) $request->param('id')));  // 404 leve par le service
}
```

Helpers controller : `ok($data, $status)`, `noContent()`, `validate($request, $rules)`,
`validateQuery($request, $rules)`.

Acces a la requete : `param('id')`, `json()`, `query()`, `header()`, `attribute('user')`.

### Documentation OpenAPI

La source est en YAML dans [`docs/openapi/`](docs/openapi/) :

```
docs/openapi/
├── openapi.yaml   ← en-tete (format problem+json, prefixe /v1) + composants communs (Problem, ValidationError, NotFound...)
├── events.yaml    ← EventController : /v1/events*, schemas Event, Money, Category, EventPage
└── health.yaml    ← HealthController : /health, schema Health
```

Un fichier de controller ne contient que `tags`, `paths` et `components` ;
`App\Docs\OpenApiSpec` les fusionne dans `openapi.yaml`. `/openapi.json` sert
le resultat en JSON, relu a chaque appel. OpenAPI **3.1.0** : `type: [string, "null"]` (plus de `nullable`),
`examples: [...]` dans les schemas ; les chemins portent `/v1` et `servers` vaut `"."` (relatif a `/docs`) : « Try it
out » appelle la meme origine.

Le YAML doit rester **strictement valide** pour un parseur standard : quoter toute valeur qui contient `": "` (ex.
`description: "Defaut : maintenant"`). `symfony/yaml` le refuse aussi, avec fichier et ligne. Verifier a la main :

```bash
for f in back/docs/openapi/*.yaml; do python -c "import yaml,sys; yaml.safe_load(open(sys.argv[1],encoding='utf-8'))" "$f" || echo "KO $f"; done
```

`tests/Unit/Docs/OpenApiContractTest.php` echoue si la spec derive du code :
route declaree mais non documentee (ou l'inverse), fichier de routes sans YAML,
champs des schemas differents des DTO (`Event`, `Creator`, `Money`, pages, corps d'ecriture), parametres de requete
differents des `XxxFindQuery`, chemin metier hors `/v1`, reponse d'erreur qui n'est pas un `Problem` en
`application/problem+json`, `nullable` ou `example` dans un schema.

---

## 13) Gestion des erreurs

Aucun `try/catch` necessaire dans les controllers : `Kernel` confie toute exception
a `App\Core\Http\ExceptionRenderer`.

Une exception inattendue (500) ou une erreur fatale est ecrite dans `error-*.log` **et**, si `SENTRY_DSN`
est renseigne, envoyee a Sentry par `App\Core\Log\ErrorReporter` (tag `request_id`). Les erreurs metier
et de validation (4xx) restent dans les logs seulement.

### Types d'exception

Toutes les erreurs sortent au format **Problem Details** (RFC 9457, ADR 0002 §3), en `application/problem+json`,
sans enveloppe `data` (exemples dans [Format de reponse](#format-de-reponse)). Membres : `type` (`about:blank`),
`title` (libelle HTTP standard du statut : `Unprocessable Content`, `Not Found`...), `status`, `detail` (message
lisible), `instance` (chemin de la requete, sans query string), `code` (code stable que testent les clients),
`requestId` (= en-tete `X-Request-Id`), `errors[]` (`{ field, message }`, validation seulement, ordre des regles,
`field` en camelCase ou chemin pointe `price.amount`), puis les membres d'extension (`details` de l'exception, en
camelCase). Un 500 n'a que les membres de base (`detail: "Something went wrong"`).

- **`HttpException`** -> renvoyee avec son statut, code, message (`detail`), en-tetes ; `details` -> membres
  d'extension. Reservee a la couche HTTP :
  ```php
  throw HttpException::badRequest('Missing field', ['field' => 'title']);
  throw new HttpException(429, 'TOO_MANY_REQUESTS', 'Too many requests, try again later', ['retryAfter' => 60], null, ['Retry-After' => '60']);
  ```
- **`ValidationException`** -> `422 VALIDATION_ERROR`, `errors[]` = un `{ field, message }` par champ (noms camelCase) :
  ```php
  throw ValidationException::field('endAt', 'Must be after startAt');
  ```
- **`BusinessException`** -> regle metier levee par un service. `ErrorKind` fixe le statut
  (`NotFound` 404, `Forbidden` 403, `Conflict` 409, `Gone` 410, `Invalid` 422) ; `details` part au client (membres
  d'extension, cles camelCase, jamais un membre reserve : `currentStatus` et non `status`),
  `context` reste dans `info-*.log` avec le `requestId` :
  ```php
  // src/Model/Event/EventException.php
  public static function notFound(int $id): self
  {
      return new self(ErrorKind::NotFound, 'EVENT_NOT_FOUND', 'Event not found', ['id' => $id]);
  }
  // dans EventService
  $event = $this->events->findPublishedById($id) ?? throw EventException::notFound($id);
  ```

### Codes d'erreur des triggers SQL

Les triggers SQL utilisent `SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50xxx` ; `DbErrorMapper` traduit :

| errno         | HTTP | code                         |
| ------------- | ---- | ---------------------------- |
| 50101         | 422  | `EMAIL_DOMAIN_NOT_ALLOWED`   |
| 50201, 50202  | 422  | `INVALID_SCHOOL_RESTRICTION` |
| 50203         | 422  | `CAPACITY_BELOW_REGISTRATIONS` |
| 50301         | 403  | `USER_BANNED`                |
| 50302         | 403  | `RELIABILITY_TOO_LOW`        |
| 50303         | 409  | `EVENT_NOT_OPEN`             |
| 50304         | 409  | `EVENT_FULL`                 |
| 50305         | 403  | `EMAIL_NOT_VERIFIED`         |
| 50306         | 403  | `EVENT_SCHOOL_RESTRICTED`    |
| 50307         | 409  | `EVENT_EXTERNAL_TICKETING`   |
| 50308         | 403  | `ADMIN_CANNOT_REGISTER`      |
| 50401 - 50404 | 403  | `ADMIN_REQUIRED`             |
| 50501         | 409  | `PLANNING_FULL`              |
| 50502         | 422  | `INVALID_REPORT_TARGET`      |
| autre 50xxx   | 409  | `BUSINESS_RULE_VIOLATION`    |

Ajouter une regle : choisir un errno libre, l'ajouter a `DbErrorMapper::TRIGGER_ERRORS` et aux deux README.

### Contraintes natives

- doublon `1062` et suppression d'une ligne referencee `1451` -> `409 CONFLICT`
- FK inexistante `1452`, CHECK `4025`, chaine trop longue `1406`, nombre hors bornes `1264` -> `422 VALIDATION_ERROR`

Chaque erreur SQL traduite est journalisee en `info` (`Database rule violated`, errno et code, sans le message natif).

### Autres exceptions

- Toute autre exception (PDO, logique) -> journalisee dans `error.log`, client recoit un `500 INTERNAL_ERROR` generique
- Hors du Kernel, `App\Core\Log\ErrorHandler` journalise les warnings PHP et repond `500 INTERNAL_ERROR` en problem+json
  (avec `requestId` et `X-Request-Id`) meme pour une exception au demarrage

### Codes emis globalement

| HTTP | `title` | `code` | Membres d'extension |
| ---- | ------- | ------ | ------------------- |
| 400 | Bad Request | `BAD_REQUEST` (JSON invalide) | — |
| 401 | Unauthorized | `UNAUTHORIZED`, `INVALID_CREDENTIALS` (+ en-tete `WWW-Authenticate: Bearer`) | — |
| 403 | Forbidden | `ROLE_REQUIRED`, `CSRF_TOKEN_INVALID`, `ACCOUNT_SUSPENDED`, `EMAIL_NOT_VERIFIED`, `CREATOR_REQUIRED`, `EVENT_FORBIDDEN`, `FAQ_ADMIN_REQUIRED`, codes triggers (`USER_BANNED`...) | `id`, `roles` |
| 404 | Not Found | `NOT_FOUND` (route, id invalide), `EVENT_NOT_FOUND`, `FAQ_NOT_FOUND`, `PLANNING_NOT_FOUND`, `PLANNING_EVENT_NOT_FOUND` | `path` (route), `id` |
| 405 | Method Not Allowed | `METHOD_NOT_ALLOWED` (+ en-tete `Allow`) | — |
| 409 | Conflict | `CONFLICT`, `EMAIL_ALREADY_VERIFIED`, `EVENT_INVALID_STATUS`, `EVENT_FIELDS_LOCKED`, `PLANNING_FULL`, codes triggers (`EVENT_FULL`...) | `id`, `currentStatus`, `action`, `fields`, `max` |
| 410 | Gone | `VERIFICATION_TOKEN_USED`, `VERIFICATION_TOKEN_EXPIRED` | — |
| 415 | Unsupported Media Type | `UNSUPPORTED_MEDIA_TYPE` | — |
| 422 | Unprocessable Content | `VALIDATION_ERROR` (avec `errors[]`), `VERIFICATION_TOKEN_INVALID`, `PLANNING_EVENT_OUTSIDE_DAY`, codes triggers (`EMAIL_DOMAIN_NOT_ALLOWED`...) | `errors` |
| 429 | Too Many Requests | `TOO_MANY_REQUESTS` (+ en-tete `Retry-After`) | `retryAfter` (secondes) |
| 500 | Internal Server Error | `INTERNAL_ERROR`, `ENCODING_ERROR` | — |

---

## 14) Base de donnees (detail backend)

### Moteur utilise

- **Developpement / prod** : MariaDB 10.11+ (XAMPP)
- **Tests unitaires** : SQLite en memoire (`:memory:`) pour tester les DAO, `QueryBuilder`, services sans serveur
- **Tests d'integration** : MariaDB sur la base `dayout_test` (remise a zero par `run.sh`)

### Connexion

- `config/container.php` declare la `Connection` (`Database::connection($config)`) ; les models la recoivent par leur constructeur
- Ouverture paresseuse : le PDO n'est cree qu'au premier SQL (une requete rejetee en 404 / 422 ne touche pas la base)
- PDO `ERRMODE_EXCEPTION` + `EMULATE_PREPARES=false` + placeholders `?` bindes (anti-SQLi)
- Timeout de connexion : **3 secondes** (MariaDB injoignable -> echec rapide, pas de requete bloquee)

### Schema et migrations

- Schema de depart : [`infra/sql/schema/`](../infra/sql/schema/) (un fichier par domaine, triggers a part)
- Migrations : [`infra/sql/migrations/`](../infra/sql/migrations/), un fichier par evolution, jouees dans l'ordre par `migrate.sh`
- Journal : table `schema_migrations` (nom du fichier + horodatage)

### Seed

Fichier : [`infra/sql/seed.sql`](../infra/sql/seed.sql).

Contient :
- 15 ecoles (domaines d'inscription whitelist)
- 14 utilisateurs
- 21 evenements, dont une journee de planning complete le samedi 2027-01-16 (18 a 21, voir `infra/README.md`)
- 13 inscriptions (aucune sur les events payants 3 et 4 : billetterie externe)

Les donnees sont **datees par rapport au 2026-10-19** : les tests d'integration qui listent
des events passent `from=2026-10-19T00:00:00Z` pour ne pas dependre du jour du test.

---

## 15) Tests

### Runner maison (pas de PHPUnit)

Depuis Git Bash, a la racine du projet :

```bash
back/tests/run.sh                 # tout : unitaires + integration
back/tests/run.sh EventMapperTest # filtre sur "Dossier/Classe::methode"
back/tests/run.sh Model/          # tous les tests d'un dossier
back/tests/run.sh --unit          # unitaires seuls, sans BDD
back/tests/run.sh --integration   # integration seule (remet dayout_test a zero)
```

Via Composer :

```bash
composer test                 # unitaires + integration
composer test:unit            # unitaires seulement
composer test:integration     # integration seulement
```

### Arborescence

Les tests suivent l'arborescence de `src/` : le test de `src/Core/Http/Kernel.php` est
`tests/Unit/Core/Http/KernelTest.php` (namespace `Tests\Unit\Core\Http`), un fichier par classe testee.

```
tests/
├── Unit/                       ← classe testee directement, sans serveur ni MariaDB
│   ├── Controller/             ← DocsControllerTest
│   ├── Core/                   ← ConfigTest, ContainerTest, EnvTest, RequestTest, ResponseTest, RouterTest
│   │   ├── Validation/         ← ValidatorTest, InvariantTest
│   │   ├── Http/               ← KernelTest, ExceptionRendererTest, RateLimitTest
│   │   ├── Mail/               ← LogMailerTest (contenu jamais journalise en production)
│   │   ├── Log/                ← ContextSanitizerTest, ErrorHandlerTest (processus a part)
│   │   └── Orm/                ← CasterTest, ConnectionTest (transactions), Query/QueryBuilderTest
│   ├── Docs/                   ← OpenApiSpecTest, OpenApiContractTest
│   ├── ArchitectureTest        ← sens des dependances : couches, fonctionnalites sans boucle, DAO prive a sa fonctionnalite
│   ├── Model/                  ← meme decoupage que src/Model
│   │   ├── Event/              ← EventServiceTest, EventDomainServiceTest (regles pures), EventMapperTest, BoundingBoxTest...
│   │   ├── Session/            ← SessionServiceTest (connexion, cookie, CSRF, renvoi du lien)
│   │   ├── User/Registration/  ← RegistrationServiceTest (inscription et confirmation), UserCreateDtoTest
│   │   ├── Route/              ← RouteServiceTest, RouteQueryTest ; Provider/ (OSRM, PRIM, CircuitBreaker), TravelTime/
│   │   ├── Planning/           ← PlanningServiceTest, PlanningDayTest, LegStatusTest, PlanningInputTest
│   │   ├── Creator/  Faq/  Category/
│   │   └── Common/             ← DaoTest
│   └── Shared/                 ← Uuid7Test
├── Integration/                ← vraies requetes HTTP
│   ├── Controller/             ← EventControllerTest, HealthControllerTest, DocsControllerTest, UserControllerTest,
│   │                             EmailVerificationControllerTest (jeton lu dans mail-*.log), School/CategoryControllerTest
│   ├── Core/                   ← RouterTest, Http/{Kernel,Cors,ExceptionRenderer}Test, Log/AccessLogTest
│   └── Model/                  ← EventWriteServiceTest (triggers, CHECK), RegistrationRulesTest (regles d'inscription en base),
│                                 PlanningRulesTest (8 evenements au plus)
├── Support/                    ← doublures partagees (EchoController, AppRouter, TestContainer, FakeMailer, FixedClock, ReadsConfirmationMail)
├── fixtures/                   ← scripts lances dans un processus a part
└── TestCase.php, HttpTestCase.php, run.php, run.sh
```

### Base de test

`run.sh` remet a zero la base **`dayout_test`** (schema + migrations + seed) puis lance
`php -S` sur un port libre branche sur cette base, avec des logs dans un dossier temporaire.
La base de dev et `storage/logs/` ne sont **jamais** touches.

Autre base de test : `TEST_DB_NAME=... back/tests/run.sh`.

### Ecrire un test

```php
// tests/Integration/Controller/EventControllerTest.php
namespace Tests\Integration\Controller;

final class EventControllerTest extends HttpTestCase
{
    public function testShowUnknownEventReturns404(): void
    {
        $error = $this->assertError(404, 'EVENT_NOT_FOUND', $this->get('/v1/events/99999')); // verifie aussi problem+json
        $this->assertSame(99999, $error['id']);                                            // membre d'extension
    }
}
```

### Assertions

- Unitaires : `assertSame`, `assertTrue`/`assertFalse`, `assertCount`, `assertArrayHasKey`, `assertStringContains`, `assertThrows`, `self::payload($response)`
- HTTP : `assertStatus`, `assertError` (verifie le format problem+json et renvoie le corps), `self::fieldErrors($problem)`
  (`errors[]` en champ => message), `get` / `post` / `request` -> `TestResponse` (`status`, `header()`, `json()`)
- Identifiants publics : `Tests\Support\SeedIds` (UUID des comptes du seed), `Tests\Support\PublicIds` (UUID
  deterministes des bases SQLite unitaires)

### PHP utilise

`php` du PATH, sinon `C:\xampp\php\php.exe` (ou `PHP=/chemin/php`).

---

## 16) Qualite & style

### Analyse statique — PHPStan

```bash
composer stan            # config : back/phpstan.neon
```

- PHPStan en `require-dev` (version epinglee dans `composer.json`)
- Niveau **8** en local (types des parametres et retours, code mort, `match` non exhaustif, valeurs `null` et `false` possibles)
- `phpVersion: 80200` pour refuser toute syntaxe plus recente que le minimum supporte
- CI : niveau 6 (compromis pour la vitesse)
- Seule exception globale : le type des valeurs de tableaux (`array<string, mixed>`), trop verbeux pour des lignes SQL et du JSON
- Ignorer une ligne precise : `// @phpstan-ignore <identifiant> (raison)`

### Linter de base

```bash
php -l src/Controller/EventController.php    # verifie la syntaxe
```

### Conventions

- **Classes** : `PascalCase`
- **Methodes / variables** : `camelCase`
- **Constantes** : `UPPER_SNAKE_CASE`
- **Noms publics API** : `camelCase` (corps, reponses, parametres de requete ; geres par les DTO, ADR 0002) ; valeurs
  d'enumeration en minuscules (`published`)
- **Declare types** : `declare(strict_types=1);` en tete de chaque fichier
- **Typage** : `final readonly class` pour les DTO, `final class` ailleurs sauf si extension prevue

### Statique ou instance

- **statique** pour les fonctions pures sans etat : `Validator`, `Grammar`, `Compiler`, `Caster`, `Rows`, `ValueBinder`, `Password`, `SecurityHeaders`, `ExceptionRenderer`, constructeurs nommes de `HttpException`
- **instance** pour ce qui porte un etat par requete ou des entrees/sorties : `Request`, `Response`, `Router`, `Kernel`, `Connection`, middlewares, controllers, services, models
- **injection par constructeur** : controllers, services et models declarent leurs dependances, `App\Core\Container` les construit ; jamais de `new` d'un service ou d'un model dans le code applicatif
- **facade statique configuree une fois** : `Log` uniquement ; il ne lit pas les superglobales, `public/index.php` lui passe la requete (`Log::captureRequest($_SERVER)`)

---

## 17) Securite — ce qui est en place

- **PDO** `ERRMODE_EXCEPTION` + `EMULATE_PREPARES=false` + placeholders `?` bindes (anti-SQLi)
- **CORS** whitelist via `CORS_ORIGIN` (plus `*` avec credentials jamais)
- **Headers** : `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`,
  `Permissions-Policy`, `CSP`, envoyes par PHP sur toutes les reponses, erreurs comprises
  (`App\Core\Http\SecurityHeaders`, identiques sous Apache et `php -S`) ; `Strict-Transport-Security:
  max-age=31536000; includeSubDomains` en production (`APP_ENV=prod`) seulement
- **`X-Powered-By`** retire par `Response::send()` (et `ErrorHandler`) : la version de PHP n'est pas annoncee
- **`/health`** public ne dit rien de la base ; detail seulement avec `X-Health-Token` = `HEALTH_TOKEN` (`hash_equals`)
- **Config de prod verifiee au demarrage** : `root`, mot de passe vide, `/docs`, `http` (front, CORS) refuses
- **`.htaccess`** bloque les dotfiles et extensions sensibles (`.env`, `.sql`...)
- **Variables d'env** validees au demarrage par `App\Core\Config`
- **`/docs` et `/openapi.json`** coupes par defaut (`DOCS_ENABLED=false` en prod)
- **Connexion BDD** avec delai 3 s (echec rapide, pas de requete bloquee)
- **`Vary: Origin`** sur toutes les reponses (cache partage sans fuite de CORS entre origines)
- **Jamais de `$e->getMessage()` ou de trace** dans la reponse HTTP (log serveur uniquement)
- **`App\Shared\Password`** : bcrypt cost 12, pret pour l'auth future
- **Logs sanitizes** : les cles sensibles (`password`, `token`, `secret`, `authorization`, `cookie`, `csrf`, `session`, `api_key`...) sont remplacees par `[REDACTED]` ; `DB_PASSWORD` masque partout ; IP uniquement dans l'audit, **tronquee** (/24 en IPv4, /48 en IPv6 :
  `IpRange::anonymize`), gardee 90 jours par defaut
- **Swagger UI** charge depuis jsDelivr en version epinglee avec SRI (DocsController), sa propre CSP (scripts du CDN + script d'init autorise par son hash)

### Donnees sensibles a ne jamais committer

- `.env` (deja dans `.gitignore`)
- `storage/logs/*.log`
- `vendor/`
- `tools/.cache/`, `tools/composer.phar`

---

## 18) Commandes utiles (dev)

### Demarrer le serveur

```bash
php -S localhost:8000 -t back/public
```

### Appels manuels

```bash
curl http://localhost:8000/health
curl http://localhost:8000/v1/events
curl 'http://localhost:8000/v1/events?limit=5&offset=0'
curl 'http://localhost:8000/v1/events?from=2026-10-19T00:00:00Z&sortBy=price&sortDir=desc'
curl 'http://localhost:8000/v1/events?creatorId=01a19467-f3b8-7e71-aadf-ab3aa738e912'
curl 'http://localhost:8000/v1/events?limit=500'       # 422 VALIDATION_ERROR (problem+json, errors[])
curl http://localhost:8000/v1/events/1
curl http://localhost:8000/v1/events/9999              # 404 EVENT_NOT_FOUND
curl http://localhost:8000/v1/events/abc               # 404 NOT_FOUND (regex)
curl http://localhost:8000/events                      # 404 NOT_FOUND : plus de route sans /v1
curl 'http://localhost:8000/v1/creators?limit=1'       # id = UUID v7
```

### Reset BDD (dev)

```bash
../infra/sql/reset_db.sh
```

### Tests

```bash
back/tests/run.sh                 # tout
back/tests/run.sh --unit          # unitaires seuls
back/tests/run.sh --integration   # integration seule
back/tests/run.sh Model/          # tests d'un dossier
```

### Analyse statique

```bash
composer stan
```

### Consulter les logs

```bash
tail -f back/storage/logs/error-$(date +%Y-%m-%d).log
tail -f back/storage/logs/info-$(date +%Y-%m-%d).log
tail -f back/storage/logs/audit-$(date +%Y-%m-%d).log
tail -f back/storage/logs/mail-$(date +%Y-%m-%d).log    # mails envoyes (liens de confirmation)
```

---

## 19) Deploiement (apercu backend)

### Methode cible

Serveur LAMP classique (Apache + PHP 8.2+ + MariaDB) ou PaaS PHP.

### Variables d'environnement requises en prod

```env
APP_DEBUG=false
APP_TIMEZONE=UTC
DOCS_ENABLED=false
DB_HOST=db.interne
DB_PORT=3306
DB_NAME=dayout
DB_USER=dayout_app
DB_PASSWORD=<generer-mot-de-passe-fort>
CORS_ORIGIN=https://app.dayout.example
LOG_LEVEL=info
LOG_PATH=/var/log/dayout
LOG_RETENTION_DAYS=30
AUDIT_RETENTION_DAYS=90
APP_ENV=prod
FRONT_URL=https://app.dayout.example
MAIL_DEMO=false
TRUSTED_PROXIES=127.0.0.1
RATE_LIMIT_SECRET=<openssl-rand-hex-32>
HEALTH_TOKEN=<openssl-rand-hex-32>   # optionnel : supervision de la base via /health
UPLOAD_PATH=/var/lib/dayout/uploads/events
AVATAR_UPLOAD_PATH=/var/lib/dayout/uploads/avatars
```

**Images envoyees** : `UPLOAD_PATH` et `AVATAR_UPLOAD_PATH` hors du code (volume persistant, sinon les images sont perdues au
redeploiement), inscriptible par PHP. Le serveur web sert ces dossiers sous `/uploads/events/` et `/uploads/avatars/` en fichiers statiques :
aucune execution de script dedans, `X-Content-Type-Options: nosniff` et `Content-Type: image/webp`. Les fichiers
sont deja re-encodes et renommes par l'API (`EventCover`, `ProfileAvatar`).

L'API **refuse de demarrer** en `APP_ENV=prod` si `DB_USER=root`, `DB_PASSWORD` vide, `DOCS_ENABLED=true`,
`FRONT_URL` ou une origine de `CORS_ORIGIN` en `http`, `MAIL_DEMO=true`, `RATE_LIMIT_SECRET` absent ou trop court,
`HEALTH_TOKEN` renseigne mais trop court (500 journalise avec la cause).

### Checklist avant mise en prod

- [ ] `.env` genere, **jamais** committer
- [ ] `DOCS_ENABLED=false` (coupe `/docs` et `/openapi.json`)
- [ ] `TRUSTED_PROXIES` = adresse du reverse proxy (sinon tous les clients partagent les limites de debit)
- [ ] `RATE_LIMIT_SECRET` genere (`openssl rand -hex 32`) ; l'API refuse de demarrer sans en prod
- [ ] Front et API sur le meme site (ex. `app.dayout.example` et `api.dayout.example`) : le cookie de session `SameSite=Lax` n'est pas envoye entre deux sites
- [ ] `APP_DEBUG=false`
- [ ] `CORS_ORIGIN` ne contient que les origines prod
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] Permissions sur `storage/logs/` : ecriture par l'utilisateur Apache/PHP
- [ ] `public/` est le **DocumentRoot** (jamais `back/` directement : `.env` est au niveau `back/`)
- [ ] MariaDB : utilisateur dedie, droits limites a la base `dayout`
- [ ] HTTPS de bout en bout : HSTS est envoye par l'API en prod (ne pas le dupliquer dans le proxy avec une autre valeur)
- [ ] `expose_php = Off` dans le `php.ini` de prod (l'API retire deja `X-Powered-By`, mais Apache ou PHP-FPM peuvent
      l'ajouter sur d'autres reponses, ex. une page d'erreur hors API)
- [ ] Ne jamais lancer `infra/sql/reset_db.sh` (refuse si `APP_ENV=prod`) : `migrate.sh` seulement

---

## 20) Troubleshooting

### `vendor/autoload.php not found`

Composer n'a pas ete lance :

```bash
cd back && composer install
# ou si composer n'est pas dans le PATH :
php tools/composer.phar install
```

### `.env` manquant / variable manquante

Le demarrage echoue avec un 500 et la cause dans `storage/logs/error-*.log` :

```bash
cp back/.env.example back/.env
# Editer .env et completer les variables DB_*
```

### MariaDB injoignable

Erreur `Could not connect to database` au bout de 3 secondes :

1. Verifier que MariaDB tourne : XAMPP Control Panel -> *Start* MySQL
2. Verifier `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` dans `.env`
3. Tester la connexion :
   ```bash
   mysql -h 127.0.0.1 -P 3306 -u root dayout
   ```

### Port 8000 deja utilise

**Windows** :

```bash
netstat -ano | findstr :8000
taskkill /PID <PID> /F
```

**Linux / macOS** :

```bash
lsof -ti:8000 | xargs kill -9
```

### Le front est bloque par CORS

Verifier que `CORS_ORIGIN` dans `back/.env` contient bien l'origine du front
(ex. `http://localhost:5500,http://127.0.0.1:5500`) puis redemarrer `php -S`.

### Un test d'integration echoue avec une erreur de schema

La base `dayout_test` est peut-etre dans un etat intermediaire. Forcer le reset :

```bash
back/tests/run.sh --integration        # remet dayout_test a zero avant de lancer
```

### `OpenApiContractTest` echoue

La spec OpenAPI et le code ont divergue. Causes frequentes :

- Route ajoutee dans `routes/<ressource>.php` sans entree dans `docs/openapi/<ressource>.yaml`
- Champ ajoute a un DTO sans update du schema YAML, ou parametre de requete ajoute a une `XxxFindQuery` sans entree YAML
- Valeur YAML non quotee qui contient `": "` (refusee par `symfony/yaml` comme par PyYAML)
- Fichier de routes sans fichier YAML correspondant

Verifier `tests/Unit/Docs/OpenApiContractTest.php` : il indique exactement ce qui manque.

### Diagnostic general

1. **Logs applicatifs** : `tail -f back/storage/logs/error-$(date +%Y-%m-%d).log`
2. **Health** : `curl http://localhost:8000/health` doit repondre `db: up`
3. **Config** : relancer `php -S` et surveiller la sortie (les erreurs de demarrage sortent la)

---

## 21) Ajouter une route (checklist complete)

Tout le metier d'une ressource va dans **un seul dossier** `src/Model/<Ressource>/` (namespace `App\Model\<Ressource>`).
Ce qui sert a plusieurs ressources va dans `src/Model/Common/`, qui n'importe aucune ressource.

1. **DAO** `XxxDao` (herite de `App\Model\Common\Dao`, voir section 11), avec ses
   `XxxSearchParams` a cote s'il a une recherche filtree (champ `PageRequest $page`, liste via `paginate()`
   et un `SORT_MAP` public ; `XxxFindQuery` la lit avec `pageRules()` / `page()`),
   avec une methode nommee par besoin metier (`findPublishedById`, pas `find` public).
   Statuts et roles : un enum dans le dossier de la ressource, jamais de chaine en dur.
2. **Service** `XxxService` : orchestre, leve des exceptions metier
   (`throw UserException::notFound($id)`), renvoie des DTO. Droits dans `XxxPolicy`,
   regles sans base dans `XxxDomainService` (testables sans SQLite), relations a charger dans `XxxAssembler`.
   Dependances par le constructeur (resolues par le `Container`), jamais de `new`.
3. **DTO** `XxxDto` (`final readonly class ... implements JsonSerializable` :
   proprietes en camelCase, `jsonSerialize()` donne les noms publics en camelCase ; un utilisateur s'expose par son
   `public_id` UUID v7, jamais par son id ; un montant par `MoneyDto`).
4. **Mapper** `XxxMapper` (`toDto(array $row)`, `toDtos(array $rows)`) ;
   pour une ressource ecrite, `XxxCreateDto` (`RULES`) / `XxxUpdateDto` (`rules()` = `Validator::forUpdate(XxxCreateDto::RULES)`) et `fromArray($json)`, et `toRow` / `toUpdateRow` dans le mapper, construits sur une seule liste `columns()`.
5. **Controller** dans `src/Controller/` (herite de `App\Core\Controller`) ;
   recoit son service par le constructeur, logique HTTP seulement (`$this->idParam()` pour un `{id}`),
   **renvoie** une `Response`. Actions nommees comme le service (`findMany`, `findOne`, `create`...).
6. **Documentation** dans `docs/openapi/<ressource>.yaml` (sinon `OpenApiContractTest` echoue).
7. **Routes** dans `routes/<ressource>.php` (ex. `routes/users.php`), charge automatiquement par `routes/api.php`
   dans le groupe `/v1` (ne pas ecrire `/v1` dans le fichier).
8. **Middlewares** (optionnels) par route ou par groupe (`Authenticate::class`, `RequireRole('admin')`...).
9. **Tests** : au moins un test d'integration qui exerce le succes et les erreurs attendues.

---

## Migration vers /v1

Changement cassant du 2026-12-02 ([ADR 0002](../docs/adr/0002-G4B-51-contrat-api-v1.md)) : ce qui change pour un client
(front, collections Postman, scripts).

| Sujet | Avant | Depuis /v1 |
| ----- | ----- | ---------- |
| Prefixe | `/events`, `/users`, `/creators`... | `/v1/events`, `/v1/users`, `/v1/creators`... ; l'ancienne URL repond `404`. `/health`, `/docs`, `/openapi.json` ne changent pas |
| Casse | `start_at`, `has_more`, `sort_by=start_at`, `creator_id=2` | `startAt`, `hasMore`, `sortBy=startAt`, `creatorId=<uuid>` (corps, reponses **et** query string) ; valeurs d'enum inchangees |
| Erreurs | `{ "error": { code, message, details } }` en `application/json` | Problem Details en `application/problem+json` : `detail` (ancien `message`), `code` inchange, `errors[]` (ancien `details` de validation), autres details au premier niveau (`retryAfter`, ancien `details.retry_after_seconds`) |
| Prix (reponse) | `price_cents: 1500, currency: "EUR", is_paid: true` | `isPaid: true, price: { amount: "15.00", currency: "EUR" }` |
| Prix (requete) | `price_cents`, `currency`, `is_paid` | `price: { amount: "15.00", currency: "EUR" }` ; `isPaid` n'est plus envoye (derive, 422 s'il l'est) |
| Utilisateurs | `creator.id: 2`, `GET /creators` id entier, `creator_id=2`, `ids=2,3` | UUID v7 : `creator.id: "01a19467-..."`, `creatorId=<uuid>`, `ids=<uuid>,<uuid>` (un entier donne 422) |
| Tris | `sort_by=start_at` / `price_cents` / `display_name` / `sort_order` | `sortBy=startAt` / `price` / `displayName` / `sortOrder` |

Postman : remplacer la variable d'URL de base par `{{baseUrl}}/v1`, passer les corps et les parametres en camelCase,
tester `code` (inchange) au lieu de `error.code`, et lire les identifiants de createurs dans `GET /v1/creators`
(UUID fixes du seed : voir `back/tests/Support/SeedIds.php`).

---

## Ressources complementaires

- **Documentation API interactive** : `http://localhost:8000/docs` (si `DOCS_ENABLED=true`)
- **OpenAPI brute** : `http://localhost:8000/openapi.json`
- **Infra & migrations** : [`../infra/README.md`](../infra/README.md)
- **Front** : [`../front/README.md`](../front/README.md)

---

## Licence

Projet academique ISEP A1 — equipe listee dans le [README racine](../README.md).
