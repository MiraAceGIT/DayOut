# 0002 — Contrat de l'API v1 : `/v1`, camelCase, erreurs RFC 9457, prix décimal, UUID

- **Date** : 2026-12-02
- **Statut** : acceptée
- **Décidé via** : audit front + back du 2026-12-02 (écarts aux standards de l'équipe)

## Contexte

L'audit du 2026-12-02 a relevé que l'API s'écartait des standards retenus pour nos projets, sans décision écrite :
URLs sans version, JSON en snake_case, erreurs dans un format maison (`{ "error": { code, message, details } }`),
OpenAPI 3.0.3, prix en centimes entiers, identifiants auto-incrémentés exposés pour les utilisateurs.
Le login et le QR code ne sont pas encore codés : c'est le dernier moment où changer le contrat coûte peu
(un seul client, notre front).

## Options étudiées

1. **Garder le contrat actuel et l'assumer par ADR** : rien à migrer (+) ; mais deux conventions à connaître
   selon le projet, et des identifiants devinables quand le QR code arrivera (−).
2. **Migrer maintenant vers les standards** : une seule convention, contrat versionné, erreurs lisibles par
   n'importe quel client HTTP (+) ; changement cassant à faire en une fois côté back, front et collections
   Postman (−).

## Décision

On migre maintenant (option 2). Tout le contrat est sous **`/v1`** et suit les règles ci-dessous. Toute
évolution ultérieure de `/v1` doit être **compatible** (ajout de champ ou de route seulement) ; un changement
incompatible ouvrirait `/v2`.

### 1. Version dans l'URL
- Toutes les routes métier sont préfixées : `/v1/events`, `/v1/events/{id}`, `/v1/categories`, `/v1/creators`,
  `/v1/schools`, `/v1/faq`, `/v1/users`, `/v1/email-verifications`.
- Restent à la racine (exploitation et documentation, hors contrat métier) : `/health`, `/docs`, `/openapi.json`.
- Les anciennes routes sans préfixe répondent 404 (pas de double contrat).

### 2. Casse : camelCase partout côté JSON
- Corps de requête, corps de réponse **et** paramètres de requête : `startAt`, `hasMore`, `creatorId`, `sortBy`,
  `isFree`, `searchRadiusKm`, `demoConfirmationUrl`… La base reste en snake_case : la conversion est faite
  par les DTO / mappers du back et du front, jamais par un renommage automatique global.
- Les valeurs d'énumération ne changent pas (`published`, `draft`…) : écart assumé, voir Conséquences.
- Enveloppe de succès inchangée : `{ "data": ... }` ; liste paginée : `{ "data": { "items", "limit", "offset", "hasMore", "total" } }`.

### 3. Erreurs : Problem Details (RFC 9457)
- `Content-Type: application/problem+json`, sans enveloppe `data`.
- Corps :
  ```json
  {
    "type": "about:blank",
    "title": "Unprocessable Content",
    "status": 422,
    "detail": "Validation failed",
    "instance": "/v1/users",
    "code": "VALIDATION_ERROR",
    "requestId": "53a02c344276db71",
    "errors": [ { "field": "email", "message": "Must be a school address" } ]
  }
  ```
- `type` vaut `about:blank` (pas de page de documentation par problème) ; `title` est donc le libellé HTTP
  standard du statut ; `detail` porte le message lisible ; `code` reste le code **stable** que les clients testent
  (`VALIDATION_ERROR`, `EVENT_FULL`, `TOO_MANY_REQUESTS`…).
- `errors[]` seulement pour les erreurs par champ (`field` en camelCase, chemin pointé pour un objet : `price.amount`).
- Les autres informations utiles deviennent des membres d'extension en camelCase au premier niveau
  (ex. `retryAfter` pour un 429), sans jamais écraser un membre réservé ci-dessus.

### 4. Argent
- Réponse : `"isPaid": true, "price": { "amount": "15.00", "currency": "EUR" }` (montant en **chaîne décimale**,
  deux décimales, jamais un nombre flottant).
- Requête (création / modification d'événement) : `"price": { "amount": "15.00", "currency": "EUR" }`. `isPaid`
  n'est plus envoyé : il vaut `amount > 0`. Seule la devise `EUR` est acceptée.
- La base garde `price_cents` (entier) : conversion dans le DTO / mapper, sans calcul flottant.

### 5. Identifiants
- Les utilisateurs (et donc les créateurs, qui sont des utilisateurs) sont exposés par un **UUID v7**
  (`users.public_id`), jamais par l'id auto-incrémenté : `creator.id`, `GET /v1/creators`, filtre `creatorId`.
- Les inscriptions reçoivent aussi un `public_id` UUID v7, prêt pour le QR code (rien n'est encore exposé).
- Les contenus publics par nature (événements, FAQ, écoles, catégories) gardent leur id entier : il ne révèle
  rien et sert déjà dans les URLs partagées (`/event?id=5`).

### 6. Spécification
- OpenAPI **3.1.0** (`back/docs/openapi/`), YAML strictement valide (vérifié en CI par un parseur YAML standard).

## Conséquences

- Positives : une seule convention pour tous nos projets ; erreurs exploitables par n'importe quel client ;
  identifiants utilisateurs non devinables avant l'arrivée du QR code ; montants sans arrondi flottant.
- Négatives / dette acceptée :
  - changement cassant : collections Postman, scripts et branches en cours doivent passer à `/v1` et au camelCase ;
  - valeurs d'énumération restées en minuscules (le standard dit `UPPER_SNAKE_CASE`) : les changer toucherait la
    base, les triggers et les données pour un gain faible ;
  - pagination par `offset` conservée (le standard préfère un curseur) : volumes faibles, `total` utile à l'écran.
- Ce qui nous ferait revenir dessus : un client externe qui imposerait un autre format, ou un volume d'événements
  qui rendrait `offset` coûteux (passer alors à un curseur dans `/v2`).
