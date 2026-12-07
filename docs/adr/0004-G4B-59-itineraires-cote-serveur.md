# 0004 — Itinéraires vers un événement calculés côté serveur (PRIM + OSRM)

- **Date** : 2026-12-05
- **Statut** : acceptée
- **Décidé via** : audit du ticket G4B-59 (transports)

## Contexte
La page détail propose un itinéraire vers l'événement pour quatre modes : transports en commun, voiture, vélo, à pied. La première version appelait OSRM directement depuis le navigateur (position GPS exacte envoyée à un tiers, CSP élargie, aucun cache) et PRIM via une route `/journey` à part, avec un 503 unique pour toutes les erreurs. La position de l'utilisateur est une donnée personnelle : elle doit être minimisée.

## Options étudiées
1. **Navigateur → OSRM, serveur → PRIM** (existant) : simple (+) ; position exacte chez un tiers, deux contrats, pas de cache ni de protection du quota (−).
2. **Une route serveur par mode** (`GET /v1/events/{id}/routes?mode=…`) : un seul contrat, arrondi et cache centralisés, fournisseur remplaçable sans toucher au front (+) ; le serveur porte la charge et la latence des appels externes (−).

## Décision
Option 2. `RouteService` choisit l'adaptateur : `PrimRoutePlanner` (Navitia `/journeys`) pour `transit`, `OsrmRoutePlanner` (`routing.openstreetmap.de`, un serveur par profil) sinon. Les traductions propres à chaque fournisseur restent dans son adaptateur ; le domaine (`TravelMode`, `TransitMode`, `SectionType`, `RouteDto`) n'en dépend pas.

- Position arrondie à 4 décimales (~10 m) dès la validation (`RouteQuery`), jamais journalisée ; les erreurs HTTP ne citent que l'hôte appelé.
- Transports : arrivée visée à l'heure de début si l'événement commence dans plus d'une heure, sinon départ immédiat ; si PRIM n'a pas encore les horaires, départ immédiat.
- Erreurs : `422 EVENT_LOCATION_MISSING`, `404 ROUTE_NOT_FOUND`, `503 ROUTE_UNAVAILABLE` + `Retry-After`.
- Cache 3 min par (événement, mode, origine arrondie, horaire visé) ; disjoncteur par fournisseur (3 pannes en 60 s → 60 s sans appel) ; limite dédiée `RATE_LIMIT_ROUTES_PER_HOUR` (60).
- `IDFM_API_KEY` obligatoire en prod ; vide en dev = mode transports en 503.
- Départ : le point déjà choisi sur l'accueil, sinon la position de l'appareil (cherchée au chargement sauf refus de la permission), avec l'école de l'utilisateur connecté en attendant ; adresse affichée via le géocodage inverse de l'IGN (position arrondie à ~10 m).

## Conséquences
- Positives : le front ne parle qu'à notre API ; CSP réduite ; quota PRIM protégé ; changement de fournisseur sans toucher au front.
- Négatives / dette acceptée : `routing.openstreetmap.de` est un serveur associatif sans garantie de service (`OSRM_URL` permet de passer sur une instance dédiée) ; cache et disjoncteur en fichiers, propres à une seule instance du back ; un seul itinéraire renvoyé (la réponse est une liste pour pouvoir en proposer plusieurs plus tard).
- Ce qui nous ferait revenir dessus : plusieurs instances du back (cache partagé, Redis) ; besoin d'itinéraires hors Île-de-France en transports.
