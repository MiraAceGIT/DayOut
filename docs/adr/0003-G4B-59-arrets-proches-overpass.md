# 0003 — Arrêts de transport proches via Overpass, côté serveur

- **Date** : 2026-12-03
- **Statut** : remplacée par [0004](0004-G4B-59-itineraires-cote-serveur.md) (arrêts proches retirés : l'itinéraire donne directement la ligne à prendre)
- **Décidé via** : discussion (ticket D8 Transports)

## Contexte
La page détail doit afficher les 3 arrêts de transport en commun les plus proches d'un événement (métro, RER, bus), avec la distance à pied, sans casser la page si la source de données ne répond pas. L'appel doit être fait côté serveur et mis en cache.

## Options étudiées
1. **PRIM (Île-de-France Mobilités)** : données officielles, horaires temps réel possibles (+) ; clé d'API à gérer, quotas, Île-de-France seulement (−).
2. **Overpass (OpenStreetMap)** : sans clé, couverture mondiale, déjà la source de la carte (+) ; instances publiques souvent saturées, pas d'horaires (−).

## Décision
Overpass, appelé par `GET /v1/events/{id}/transit-stops`, réponse gardée 24 h en cache fichier par position. Source sans clé, suffisante pour lister les arrêts ; le cache rend la charge sur Overpass négligeable (un appel par lieu et par jour).

La distance à pied est une estimation (vol d'oiseau × 1,3 à 4,5 km/h), pas un itinéraire : le calcul exact est laissé à Google Maps (lien « Itinéraire »).

Overpass en panne → `503 TRANSIT_UNAVAILABLE` (Problem Details), le front affiche un message neutre ; l'itinéraire reste disponible.

## Conséquences
- Positives : aucun secret à gérer ; la page reste utilisable sans Overpass ; l'instance est configurable (`OVERPASS_URL`).
- Négatives / dette acceptée : les échecs ne sont pas mis en cache (chaque visite retente, limitée par `PublicSearchRateLimit`) ; pas d'horaires ; qualité dépendante des balises OSM (`route_ref` parfois absent).
- Ce qui nous ferait revenir dessus : besoin d'horaires temps réel ou de trajets depuis l'école → PRIM.
