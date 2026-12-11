# 0007 — QR code de présence : jeton en clair, scan par le créateur le jour J

- **Date** : 2026-12-11
- **Statut** : acceptée
- **Décidé via** : ticket G4B-74 (exigence D13)

## Contexte
Un participant à un événement gratuit doit présenter un QR code à l'entrée ; le créateur le scanne, et les inscrits non scannés deviennent absents après l'événement (base du score de fiabilité, D14). Le schéma prévoyait un `qr_code_hash` (empreinte du jeton). Or le QR code doit être **réaffiché** à tout moment dans « Mes événements » : une empreinte ne le permet pas.

## Options étudiées
1. **Empreinte seule** (`qr_code_hash`) : rien d'exploitable en cas de fuite de la base (+) ; le QR ne peut être montré qu'une fois, dans le mail ; un mail perdu = entrée impossible (−).
2. **Jeton en clair** `check_in_token CHAR(32)` (128 bits aléatoires, unique) : réaffichable, recherche directe par index (+) ; lisible par qui lit la base (−).
3. **Jeton signé (HMAC) recalculé** à partir de l'id d'inscription : rien à stocker (+) ; rotation de clé délicate, un jeton fuité ne se révoque qu'en changeant la clé pour tout le monde (−).

## Décision
Option 2. Le jeton ne donne accès à aucun compte : il ne sert qu'à **une** validation, sur **un** événement, **le jour J**, faite **par son créateur** (`POST /v1/events/{id}/check-ins`). Celui qui lit la base peut déjà bien pire. Une réinscription tire un nouveau jeton.

Choix associés :
- **Fenêtre** : de minuit (Europe/Paris) le jour du début jusqu'à `end_at`. Hors fenêtre : `409 CHECK_IN_NOT_OPEN`.
- **Réponses** : jeton mal formé, inconnu, d'un autre événement ou d'une inscription annulée → même `422 CHECK_IN_TOKEN_INVALID` (on ne révèle pas lequel). Déjà scanné → `409 ALREADY_CHECKED_IN` avec qui et quand, pour repérer une capture d'écran partagée.
- **Concurrence** : `UPDATE … WHERE status = 'registered'` ; le perdant d'un double scan reçoit le 409.
- **Anti-énumération** : 60 échecs / 15 min par créateur (`CheckInRateLimit`).
- **Absents** : `AttendanceClosureService` passe en `no_show` les inscrits non scannés des événements terminés, sans cron : à la demande, juste avant de lire une donnée qui dépend des absences (chaque inscription, où la base vérifie le score de fiabilité ; l'ouverture de « Mes événements » côté créateur et côté participant ; demain le calcul du score, D14, et le suivi des inscrits, D5). Idempotent. Les désinscrits (`cancelled`) ne sont jamais absents.
- **Mail** : HTML avec le QR code en image PNG intégrée (`cid:`, généré côté serveur par chillerlan/php-qrcode : les clients mail n'affichent pas le SVG), plus une version texte. Les deux donnent aussi le code en groupes de 4, saisissable à la main. Envoi réel par Symfony Mailer (`MAIL_DSN`), obligatoire en prod.
- **Accès au scan** : bouton « Scanner les entrées » sur la page de l'événement (vue par son créateur) et dans « Mes événements », le jour J seulement.
- **Scan** : `BarcodeDetector` natif si présent, sinon jsQR (servi par le site, SRI) ; QR généré en SVG par qrcode-generator (servi par le site, SRI). Pas de html5-qrcode (non maintenu, lourd).

## Conséquences
- Positives : QR toujours disponible, sans dépendance au mail ; une seule requête indexée par scan ; règles testées (unitaires, intégration avec scans concurrents, E2E).
- Négatives / dette acceptée : jeton lisible en base ; un absent n'est marqué qu'à la prochaine lecture qui en dépend (sans effet visible : rien ne le lit entre-temps) ; l'administrateur ne peut pas scanner à la place du créateur ; l'extension GD devient nécessaire pour l'image du QR (sans elle, le mail part avec le code en texte).
- Ce qui nous ferait revenir dessus : un jeton qui donnerait un jour d'autres droits (paiement, accès à un compte), ou une exigence de chiffrement des données au repos.
