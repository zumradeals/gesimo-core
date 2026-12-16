# AVELIS — AV02, socle des établissements (16 décembre 2026)

## Décision du porteur

La maquette HTML AV01 est validée. AVELIS est la marque publique du pôle Immobilier & Patrimoine de C.E.T SARL. Six catégories de séjours : hôtels, villas, auberges, maisons d'hôtes, résidences touristiques, appartements meublés. Location résidentielle différée sur décision. Identité cible : bleu institutionnel #143457, sable #D9B67B, ivoire #FBFAF7, bleu minéral #647D83. La charte orange reste l'interface héritée jusqu’à AV03. Les noms GESIMO internes, les comptes, rôles et bases restent inchangés. Aucun GO PUBLIC.

## Constat sur main b658294

- `residence` représente déjà l'établissement, son gérant, ses justificatifs, son mode de paiement et ses paramètres d'annulation.
- `unite` représente une unité physique réservable avec capacité, équipements, photos, tarifs standard/week-end/fête ; un établissement possède plusieurs unités.
- `reservation` référence une seule unité. `occupation_unite` applique la contrainte d'exclusion PostgreSQL sur les périodes [arrivée, départ), pour réservations et blocages de calendrier. Le prix est calculé serveur et figé ; le paiement et les reversions sont attachés à une réservation.
- L'ancienne recherche sélectionne des unités, pas des établissements. Elle ne peut pas réserver plusieurs chambres dans un seul paiement. Il serait dangereux de simuler ce comportement en créant des réservations ou paiements indépendants.

## Mise en œuvre AV02 — premier incrément

- Migration additive : nouvelle catégorie nullable sur `residence`, contrôlée par PostgreSQL. Les anciennes offres restent non classées et visibles comme avant ; aucune déduction automatique ni donnée fictive.
- Catégorie indépendante du type de l'unité ; type supplémentaire `villa` pour une villa entière indépendante, sans réécriture de réservations ou de tarifs.
- Le gérant déjà autorisé peut déclarer la catégorie dans l’éditeur existant. Changer la catégorie d’une résidence vérifiée déclenche la procédure existante de nouvelle vérification. La catégorie reste facultative pour les données historiques et pendant cette transition.
- Filtre multi-catégorie sur le catalogue et la recherche datée (paramètre ajouté en dernier pour compatibilité). Les résultats conservent leurs contrôles de publication, occupation, capacité, tarif, sponsorisation et équipements. Les unités anciennes sans catégorie restent dans le catalogue non filtré. Pas de modification des routes, des droits, ni des flux d'argent.
- Une unité villa est un espace indépendant : ne pas présenter la villa entière ET ses chambres comme des unités vendables séparément. Le verrou existant porte sur l'identifiant physique, et ne sait pas déduire qu'une chambre appartient à une villa vendue en entier : le contrôle des inventaires par l'équipe reste nécessaire. Ne pas autoriser un inventaire mixte qui se recouvre.
- Retour de migration possible sans nouvelle donnée ; sinon arrêt explicite, pas de suppression des classifications ou villas. Sauvegarde et stratégie de reprise nécessaires.

## Suite nécessaire avant AV03 complet

L'offre publique AV01 regroupe les établissements et leurs unités ; le moteur actuel réserve une unité à la fois. AV02 doit encore couvrir le regroupement des unités physiques disponibles par type commercial, avec quantités réellement disponibles, et une réservation multi-unités atomique : toutes les unités verrouillées ou aucune ; montant détaillé par unité, total et conditions figés ; protection contre survente, répétition et concurrence ; confirmation, expiration, annulation et remboursements cohérents.

Ne pas raccorder le bouton multi-chambres de la maquette à un paiement tant que ce contrat transactionnel et les tests PostgreSQL correspondants ne sont pas réalisés. Les paiements sur place, favoris et autres interactions de la maquette sont des illustrations : ils ne modifient pas aujourd'hui les règles financières en vigueur.

## Recette

Exécuter sur clone isolé avec PostgreSQL et base de test dédiée (jamais la base `gesimo` activée sur le VPS). Vérifier explicitement la base réellement ouverte par Laravel ; exécuter `vendor/bin/pest tests/Feature/Refonte/AvelisAv02Test.php` puis toute la suite `vendor/bin/pest`. Vérifier également migration aller/retour sur données de test, éditeur du gérant, passage en vérification, filtres, hôtel à plusieurs chambres indépendantes et villa entière, sans paiement réel. Avant fusion : résultats verts, revue des changements et rapport final. Aucune migration sur VPS en consultation, aucun cron, worker ou webhook réactivé.

## Preuves et limites de cette livraison

Lecture du cahier des charges historique et des fichiers métier, migrations, contrôleurs Livewire et tests existants via GitHub. Les cinq tests nouvellement écrits ne sont pas exécutés : environnement sans PHP/Composer/PostgreSQL, clone Git direct indisponible. PR brouillon uniquement ; ne pas fusionner tant que la recette isolée n'est pas verte. Les décisions de transition technique (catégorie nullable, revalidation sur modification, type villa) sont prises pour limiter les effets sur l'historique. Le regroupement et la transaction multi-unités restent explicitement hors de ce premier incrément ; aucun changement de mode de paiement ni d'activation publique.
