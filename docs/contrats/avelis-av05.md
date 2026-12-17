# AV05 — Administration AVELIS

## Périmètre
Dernier volet de la transition visuelle AV03–AV05 : reprise des écrans administratifs existants (contrats administration-validation-v3 et administration-argent-reglages-v3) avec la charte AV01 validée. Aucun changement de technologie, de rôles, de transaction, de règles financières, de validation ou de données. Pas de fusion des bases CET/AVELIS, ni de location de longue durée.

- Identité institutionnelle dans la coque admin, bleu nuit, sable et ivoire sur les écrans d'administration ; les statuts et alertes conservent leur sens.
- Tableau de bord : compteurs d'établissements enregistrés, publiés (scope métier existant) et unités actives de ces établissements. Une unité active n'est pas nécessairement disponible aux dates d'un séjour. Les indicateurs de réservations, litiges, alertes et commissions restent ceux du moteur existant. Le total des tâches n'est pas un lien vers un écran uniquement financier ; chaque tâche garde son lien opérationnel.
- Écran de vérification : catégories dans les dossiers ; un catalogue paginé en lecture seule permet de retrouver toutes les propriétés, y compris non classées et non publiées. Filtre de catégorie limité à cette liste, sans effet sur les dossiers à traiter. Les détails rappellent le contrôle d'absence de chevauchement physique entre les unités.
- Les réservations multi-unités montrent toutes les unités dans les tableaux admin, litiges et reversements, sans dupliquer le dossier ou son montant. Les tableaux de réservation utilisent les cartes mobiles existantes.
- Les accès et la séparation admin/super-admin restent identiques ; vérification supplémentaire des gates à chaque rendu des trois écrans enrichis.

## Recette
Sur la base isolée PostgreSQL uniquement : compiler les assets, exécuter AvelisAv05Test, AdministrationValidationV3Test, AdministrationArgentReglagesV3Test, puis toute la suite Pest. Vérifier visuellement les pages admin aux largeurs 1366 et 390, y compris catalogue vide et rempli, listes longues, dossiers groupés et écrans d'argent. Aucun acte financier réel. Aucune migration. Aucun GO PUBLIC.

La livraison sur branche reste à tester ; ne pas assimiler le succès de la compilation à une recette visuelle. La vulnérabilité Vite héritée d'AV03 reste séparée du changement de charte.
