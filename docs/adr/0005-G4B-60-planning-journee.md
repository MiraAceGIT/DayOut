# 0005 — Planning d'une journée : ordre déduit des horaires, trajets en deux temps

- **Date** : 2026-12-06
- **Statut** : acceptée
- **Décidé via** : ticket G4B-60 (planifier une journée complète)

## Contexte
Un étudiant regroupe plusieurs événements d'une même journée dans un planning. La page *Mon planning* les affiche dans l'ordre, donne le temps de trajet entre deux événements consécutifs et signale les conflits : chevauchement, ou trajet trop long pour arriver à l'heure. Le ticket proposait une table `planning_evenement` avec une colonne d'ordre, et deux niveaux de calcul : une estimation (Haversine et vitesse moyenne), puis un vrai calcul d'itinéraire (OSRM / OpenRouteService). L'ancien schéma (`planning_items`, avec un titre libre ou un événement) n'était utilisé par aucun code.

## Options étudiées
1. **Ordre choisi par l'utilisateur** (colonne `position`) : liberté totale (+) ; un ordre qui contredit les horaires n'a pas de sens pour des événements à heure fixe, il faut renuméroter à chaque ajout ou retrait, et les conflits dépendraient d'un ordre arbitraire (−).
2. **Ordre déduit des horaires** (début, puis fin, puis id) : toujours cohérent, aucun état à maintenir, les conflits se lisent directement (+) ; impossible d'inverser deux événements, ce qui n'aurait de toute façon aucun sens (−).

Pour les trajets :
1. **Itinéraire calculé à chaque lecture** : exact (+) ; 7 appels externes au plus par affichage, lents et soumis aux quotas, et une page vide si le fournisseur tombe (−).
2. **Estimation immédiate, itinéraire ensuite** : le détail répond tout de suite avec l'estimation, puis une seconde route remplace les trajets par l'itinéraire (+) ; deux requêtes, et des chiffres qui peuvent bouger à l'écran (−).

## Décision
Ordre option 2, trajets option 2.

- Tables `plannings` (user, name, **day**, travel_mode) et `planning_events` (planning, event, added_at), sans colonne d'ordre. `planning_items`, sa procédure et ses triggers sont supprimés.
- **Une journée = minuit à minuit, heure de Paris** (`PlanningDay`), quel que soit le fuseau du serveur. Un événement y entre s'il chevauche cette journée : une soirée qui finit à 2 h entre dans les plannings des deux jours.
- `GET /v1/plannings/{id}` : trajets estimés par `CrowFlyTravelTimer` (Haversine × 1,3 de détour, vitesse et temps fixe par mode). `GET /v1/plannings/{id}/legs` : `RoutedTravelTimer`, qui appelle `RouteService::between` (PRIM en transports, avec arrivée visée au début de l'événement suivant, OSRM sinon : cache, disjoncteur et `RouteRateLimit` de l'ADR 0004). Il revient à l'estimation, trajet par trajet, si le fournisseur échoue. `source` (`routing` / `estimate`) dit d'où vient chaque durée.
- Statut d'un trajet (`LegStatus`) : `overlap` si le suivant commence avant la fin du précédent, `late` si la marge est négative, `tight` sous 10 min de marge, `unknown` sans coordonnées, sinon `ok`. `late` et `overlap` sont des **conflits**. Un événement annulé reste affiché mais sort du calcul.
- Seul le propriétaire voit ou modifie un planning : pour les autres, **404** (pas 403), afin de ne pas révéler qu'il existe. Ajout réservé aux événements publiés, idempotent ; 8 événements au plus (`409 PLANNING_FULL`) : le service refuse avant d'écrire, et le trigger `trg_planning_events_bi` (errno 50501, verrou `FOR UPDATE` sur le planning) tient la limite face à deux ajouts simultanés.
- La règle (ordre, trajets, conflits) vit dans le service PHP, testée sur SQLite ; le front ne fait que l'afficher.
- `infra/sql/seed_demo.sql` ajoute une journée de démonstration (4 événements, deux conflits). `reset_db.sh` la joue par défaut, les tests la sautent (`--no-demo`).

## Conséquences
- Positives : aucune donnée d'ordre à garder cohérente ; la page s'affiche même sans fournisseur d'itinéraire ; une seule implémentation du calcul (`TravelTimer`), remplaçable (OpenRouteService, instance OSRM dédiée) sans toucher au planning.
- Négatives / dette acceptée : une estimation peut annoncer un conflit que l'itinéraire lève, ou l'inverse, le temps que `/legs` réponde ; `/legs` compte pour un seul appel dans `RouteRateLimit` mais peut en faire 7 vers les fournisseurs (cache de 3 min) ; le trajet suppose qu'on part de l'événement précédent à sa fin.
- Ce qui nous ferait revenir dessus : des activités sans horaire fixe (pause déjeuner, temps libre), qui demanderaient un ordre manuel ; des plannings sur plusieurs jours.
