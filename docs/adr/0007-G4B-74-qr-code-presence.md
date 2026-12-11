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
- **Absents** : `bin/close-attendance.php` (cron, idempotent) passe en `no_show` les inscrits non scannés des événements terminés. Les désinscrits (`cancelled`) ne sont jamais absents.
- **Mail** : texte seul (le mailer n'envoie pas d'image) : lien vers « Mes événements » et code lisible en groupes de 4, saisissable à la main.
- **Scan** : `BarcodeDetector` natif si présent, sinon jsQR (servi par le site, SRI) ; QR généré en SVG par qrcode-generator (servi par le site, SRI). Pas de html5-qrcode (non maintenu, lourd).

## Conséquences
- Positives : QR toujours disponible, sans dépendance au mail ; une seule requête indexée par scan ; règles testées (unitaires, intégration avec scans concurrents, E2E).
- Négatives / dette acceptée : jeton lisible en base ; un cron à installer en prod ; l'administrateur ne peut pas scanner à la place du créateur.
- Ce qui nous ferait revenir dessus : un jeton qui donnerait un jour d'autres droits (paiement, accès à un compte), ou une exigence de chiffrement des données au repos.
