# AV02-B — Réservation groupée

## Objet
Conserver le modèle de paiement, commission, droits et statut existant, en créant un dossier à plusieurs unités physiques indépendantes du même établissement, pour les mêmes dates. Une unité réservable représente un espace physique qui ne se recouvre pas avec une autre unité. Pas de location résidentielle.

## Modèle
- `reservation.unite_id` reste la première unité (identifiant le plus petit) pour préserver les relations, les droits et le rattachement au même gérant. Les réservations simples/historiques conservent `details_unites = NULL` et leur comportement historique.
- Le dossier groupe contient un instantané JSON immuable : identifiants et noms des unités, montant total de chacune et première nuit. Le prix est calculé sur le serveur, en FCFA entiers. Les montants, dates, unités et client du dossier groupe sont figés. La table relationnelle `reservation_unite` est dérivée par déclencheur PostgreSQL et retient les clés étrangères de toutes les unités ; elle ne se remplit pas à la main.
- Le verrou existant d'exclusion PostgreSQL reste en vigueur. Chaque unité du groupe possède sa ligne d'occupation pendant les statuts bloquants habituels. L'insertion, la libération à expiration/annulation et la reprise tardive des dates se font atomiquement ; un seul conflit fait échouer l'ensemble. Ordre stable pour la prise de verrous. L'idempotence du dossier en attente tient compte du client, des dates, des personnes et de l'ensemble trié des unités.
- Même établissement et même gérant : aucun panier multi-établissements. Limite technique de 50 unités par dossier pour ce premier moteur, minimum 2 ; pas de restriction tarifaire inventée. La capacité totale doit couvrir le nombre de voyageurs.
- Le paiement existant encaisse un acompte ou un total calculé sur le groupe ; un seul dossier, un seul circuit de paiement, aucune nouvelle commission ou règle de règlement. La retenue tardive utilise la somme des premières nuits figées à la création. Si la reprise d'un dossier expiré est impossible pour une seule chambre, le paiement tardif est remboursé selon le circuit existant, sans réservation partielle.
- Le calendrier d'une unité, même secondaire, expose le dossier. Les e-mails et le libellé du paiement mentionnent toutes les unités. `inventaireEtablissement` présente les unités libres groupées par type, avec les tarifs propres à chaque unité, sans supposer un prix uniforme.

## Périmètre et limites
Le service `garderDatesGroupe` n'est pas encore relié à une route publique : la maquette AV01 gouvernera AV03. Les écrans hérités qui affichent seulement le nom de l'unité principale devront afficher le détail du groupe dans la refonte voyageur, partenaire et administration. Le moteur ne crée aucun vrai paiement en recette. L'annulation et l'arrivée sont globales pour ce premier modèle ; pas de réservation partielle, changement de chambre ou annulation partielle, ni panier multi-établissements. Ne pas-activer de nouveau paiement sur le VPS avant recette et décision explicite. La limite de 50 est un choix technique réversible.

Migration additive : aucune réécriture des réservations anciennes. Retour bloqué si un groupe existe, pour ne pas perdre d'historique.

## Recette exigée
Sur clone PostgreSQL isolé : tests `tests/Feature/Sejours/ReservationGroupeTest.php` puis `tests/Concurrence/ReservationSimultaneeTest.php`, et suite complète. Vérifier la migration retour sur base vierge, ancienne réservation, échec du groupe avec deuxième unité déjà occupée, concurrence partagée, total, capacité, idempotence, expiration, paiement GeniusPay simulé, annulation et remboursement tardif. Aucune donnée ni clé réelle. À la livraison initiale de la PR, les tests ne sont pas exécutés faute de PHP/PostgreSQL dans l'environnement de travail.
