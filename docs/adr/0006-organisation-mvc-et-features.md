# 0006 — Controllers regroupés, modèle découpé par fonctionnalité

- **Date** : 2026-12-06
- **Statut** : acceptée
- **Décidé via** : audit d'architecture du back

## Contexte
Le standard d'équipe range un backend « par feature » : un dossier contient tout ce qui concerne une fonctionnalité, routes et controller compris. Le back DayOut suit le MVC attendu par l'APP : `src/Controller/` regroupe les controllers, `src/Model/<Feature>/` contient service, règles, DAO, DTO et mapper de chaque fonctionnalité, et `routes/` a un fichier par ressource. L'audit a relevé cet écart ; il fallait le trancher plutôt que le laisser implicite.

## Options étudiées
1. **Tout déplacer par feature** (`src/Feature/Event/EventController.php`, ses routes, son modèle) : conforme au standard (+) ; s'éloigne du MVC présenté en soutenance, déplace une trentaine de fichiers en fin de projet, et un controller fait 60 à 85 lignes sans logique (−).
2. **Garder le MVC** : controllers et routes par type, modèle par feature (+ lisible pour le jury, rien à déplacer) ; le code HTTP d'une fonctionnalité est dans trois dossiers (−).

## Décision
Option 2. Le découpage par fonctionnalité est déjà là où se trouve la logique (`Model/<Feature>`). Les controllers sont minces : ils lisent la requête, appellent un service et répondent ; les droits sont déclarés dans les fichiers de routes.

Ce qui garde la structure propre est vérifié par `tests/Unit/ArchitectureTest.php` :
- Core et Shared ne dépendent pas de l'application ;
- le modèle ne dépend ni des controllers ni de `Core\Http` ;
- un controller n'utilise aucun DAO ;
- une fonctionnalité passe par le service d'une autre, jamais par son DAO (seule exception : Session → User) ;
- les fonctionnalités dépendent les unes des autres sans boucle.

## Conséquences
- Positives : structure MVC reconnaissable ; règles de dépendance tenues par un test plutôt que par la relecture.
- Négatives / dette acceptée : ajouter une ressource touche trois dossiers (`routes/`, `src/Controller/`, `src/Model/<Feature>/`).
- Ce qui nous ferait revenir dessus : des controllers qui grossissent (logique d'orchestration, plusieurs services), ou un back découpé en modules déployés séparément.
