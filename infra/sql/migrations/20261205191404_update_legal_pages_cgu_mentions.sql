-- update_legal_pages_cgu_mentions
-- Ne plus modifier une fois mergee : ecrire une nouvelle migration.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

INSERT INTO legal_pages (slug, title, body_md, updated_at) VALUES
(
  'cgu',
  'Conditions Generales d''Utilisation',
  '# Conditions Generales d''Utilisation (CGU) — DayOut

## 1. Objet de la plateforme
DayOut est une plateforme web etudiante permettant de decouvrir et d''organiser des evenements inter-ecoles (soirees, conferences, hackathons, sport, culture, vie associative).

## 2. Public concerne et verification de l''adresse e-mail
L''acces et l''inscription sur DayOut sont reserves aux etudiants d''ecoles d''ingenieurs et etablissements partenaires autorises. L''inscription necessite une adresse e-mail valide rattachée a un domaine d''ecole actif ainsi que la confirmation de cette adresse via le lien de verification envoye lors de l''inscription.

## 3. Creation de compte et roles
Chaque utilisateur cree un compte personnel avec des informations exactes et un mot de passe respectant les exigences de securite. La plateforme distingue notamment :
- **Participant** : consulte les evenements, gere ses interets et son planning, et s''inscrit aux evenements ouverts.
- **Createur** : soumet une demande de role createur (associee a son ecole et, le cas echeant, a son association/BDE/club ou a titre individuel) ; la publication d''evenements necessite la validation du compte et l''approbation du profil createur.
- **Administrateur** : assure la moderation, le traitement des signalements, la gestion des demandes createurs et la maintenance des referentiels.

## 4. Responsabilites des createurs d''evenements
Les createurs sont responsables des informations publiees (titre, description, dates, lieu, capacite, conditions d''acces et eventuelle restriction d''ecole), du bon deroulement de l''evenement, du respect de la legislation en vigueur et de l''accueil des participants. Tout contenu illicite, trompeur ou contraire aux regles de la plateforme peut entrainer le retrait de l''evenement ou des sanctions.

## 5. Evenements payants et billetterie externe
DayOut ne gere aucun paiement en ligne, aucun encaissement ni aucun remboursement. Pour les evenements payants, l''inscription ou l''achat de billet s''effectue exclusivement via la billetterie externe indiquee par l''organisateur, sous les conditions propres a ce prestataire.

## 6. QR code de presence
Chaque inscription validee dispose d''un identifiant associe a un QR code personnel permettant a l''organisateur de controler la presence a l''entree de l''evenement. Ce QR code est strictement personnel et ne doit pas etre partage ni duplique.

## 7. Score de fiabilite
Le score de fiabilite mesure l''assiduite et le respect des engagements de l''utilisateur vis-a-vis des evenements auxquels il s''inscrit :
- **Calcul** : il evolue selon le comportement enregistre (presence confirmee, absence non justifiee, annulation tardive ou interactions prevues).
- **Effets** : un score trop bas (notamment en dessous du seuil de 40) peut bloquer de nouvelles inscriptions aux evenements.
- **Correction** : en cas d''absence liee a un motif legitime (ex. urgence ou justificatif), une demande de correction peut etre examinee et, si elle est acceptee, donner lieu a un ajustement du score.

## 8. Moderation et signalements
Les utilisateurs peuvent signaler un message, un evenement ou un comportement inapproprie (spam, abus, non-respect des regles). Les administrateurs examinent les signalements et peuvent appliquer des mesures proportionnees allant de l''avertissement a la suspension du compte.

## 9. Donnees personnelles (RGPD)
DayOut applique une collecte minimisee conforme au RGPD :
- **Donnees collectees** : informations d''identification et de contact strictement necessaires au service, notamment l''adresse e-mail et l''ecole de rattachement (ainsi que les preferences choisies par l''utilisateur).
- **Geolocalisation** : la localisation n''est sollicitee qu''avec l''accord explicite de l''utilisateur (par exemple lors d''un clic de localisation) afin d''afficher les evenements a proximite et calculer les distances.
- **Droits et suppression du compte** : l''utilisateur dispose d''un droit d''acces, de rectification et de suppression de ses donnees, et peut demander la suppression de son compte selon les modalites prevues sur la plateforme.

## 10. Resiliation
L''utilisateur peut cesser d''utiliser le service ou demander la fermeture de son compte. DayOut se reserve le droit de suspendre ou resilier un compte en cas de manquement grave aux presentes CGU, d''usurpation d''identite ou d''atteinte a la securite de la plateforme.',
  '2026-12-05 20:00:00'
),
(
  'mentions-legales',
  'Mentions legales',
  '# Mentions legales — DayOut

## 1. Editeur du site
Le site **DayOut** est edite dans le cadre d''un projet etudiant (A1 — Developpement Web) a l''**ISEP** (Institut Superieur d''Electronique de Paris), realise par l''equipe projet DayOut.

## 2. Hebergement
En developpement local, l''application est executee sur l''environnement local de l''utilisateur (serveur web local / XAMPP et base de donnees MariaDB). En deploiement ou demonstration, l''hebergement est assure par le prestataire ou l''infrastructure definie lors de la mise en ligne.

## 3. Contact
Pour toute question, demande d''information ou signalement concernant le service ou vos donnees personnelles, vous pouvez contacter l''equipe via le formulaire de contact de la plateforme ou l''adresse de contact du projet.

## 4. Propriete intellectuelle
L''ensemble des contenus presents sur DayOut (textes, charte graphique, logos, interfaces, codes sources et bases de donnees, hors contenus publies par les organisateurs ou elements tiers) est protege par le droit de la propriete intellectuelle. Toute reproduction, representation ou adaptation non autorisee est interdite.

## 5. Credits et services tiers
DayOut s''appuie sur plusieurs services et ressources externes :
- **Cartographie** : donnees et tuiles cartographiques fournies par **OpenStreetMap** (et la bibliotheque Leaflet).
- **API meteo** : donnees meteorologiques associees aux evenements / lieux lorsque le service meteo est utilise.
- **API transports** : informations d''itineraires et de transports en commun pour faciliter l''acces aux lieux d''evenements.',
  '2026-12-05 20:00:00'
)
ON DUPLICATE KEY UPDATE
  title = VALUES(title),
  body_md = VALUES(body_md),
  updated_at = VALUES(updated_at);