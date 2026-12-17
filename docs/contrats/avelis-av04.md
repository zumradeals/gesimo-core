# AV04 — Espace partenaire

## Contrat
- AVELIS est une marque de C.E.T SARL. La charte professionnelle reprend le bleu nuit, le sable et l’ivoire de la maquette AV01.
- Le gérant propriétaire retrouve une vue d’ensemble, ses établissements, ses disponibilités et ses réservations. Les accès à l’argent, la vérification, au personnel, à l’aide et aux arrivées restent disponibles.
- Le personnel conserve uniquement les accès opérationnels déjà autorisés. La vue d’ensemble et les données économiques ne lui sont pas ouvertes.
- Les indicateurs sont calculés sur les vrais établissements et dossiers du propriétaire. Le montant total des séjours confirmés à venir/en cours ne représente ni des fonds encaissés ni un solde à reverser.
- Les six catégories AV02 et les unités physiques restent les références ; un dossier multi-unités AV02-B apparaît une fois dans les réservations et sur chaque calendrier concerné.
- Aucun changement de moteur, de paiement, de migration, de publication, de permissions métier ou d’infrastructure. Le loyer longue durée est hors périmètre.

## Recette
Sur une copie isolée avec base PostgreSQL dédiée uniquement : compiler les assets, exécuter AvelisAv04Test, GerantGestionV3Test, GerantQuotidienV3Test, ConnexionTest puis toute la suite. Vérifier visuellement le partenaire propriétaire à 1366 et 390 px (vide puis alimenté), le calendrier de deux chambres d’un même dossier et le personnel sans accès aux indicateurs financiers. Aucun paiement réel.
