# AV03 — Expérience voyageur, première livraison
Contrat AV01 : maquette HTML approuvée, identité AVELIS, une marque de C.E.T SARL. AV02 et AV02-B restent les sources de vérité métier.

- Palette voyageur scoped, typographie éditoriale et images d'inspiration originales (AV01). Les illustrations ne sont jamais des annonces.
- Accueil, six catégories reliées à la recherche réelle, état sans offre et accès au site institutionnel.
- Catalogue et fiche unitaire existants conservés ; lien établissement, inventaire daté des unités physiques, sélection et total réel. Les anciennes URL restent utilisables.
- Le récapitulatif valide les unités, la capacité et les tarifs côté serveur. Création via garderDatesGroupe, paiement existant, affichage du libellé groupé aux écrans voyageurs.
- Aucun changement de migration, de fournisseur de paiement, de règles financières, de droits ni d'exploitation VPS.
- Limites explicitement assumées : recherche historique demeure par unité (pour plusieurs chambres, aller à la fiche établissement) ; arrivée + nombre de nuits conservés pour le moteur de recherche historique, la fiche établissement accepte arrivée et départ. Favoris, refonte de l'espace client et agrégation de recherche au niveau établissement non livrés dans ce lot. Les espaces professionnels relèvent d'AV04/AV05. Les écrans de gestion et reçus restent à auditer pour la présentation multi-unités avant GO PUBLIC.
- Recette : tests/Feature/Refonte/AvelisAv03Test.php, LogementsV3Test.php, suite complète PostgreSQL, npm ci && npm run build. Vérifier accueil vide et peuplé, six catégories, mobile 390 px et desktop, fiche établissement, deux chambres libres et capacité insuffisante. Aucun appel GeniusPay réel. Recette isolée uniquement.
