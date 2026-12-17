# AV07 — Alignement visuel du compte voyageur

Constat de recette VPS du 17 décembre 2026 : le client restait sur la coque orange, contrairement à l’administration et à l’espace partenaire.

- Même signature AVELIS / Une marque de C.E.T SARL en ordinateur et téléphone.
- Bleu institutionnel, ivoire, sable et typographie de la charte AV01 ; styles confinés à `espace-client`.
- Compte, réservations, détail, profil et autres pages de la coque client : mêmes routes, mêmes droits, mêmes actions et statuts.
- Les pages du parcours public, les reçus et les e-mails ne sont pas modifiés.
- Aucun changement de données, migration ou dépendance ; aucun changement Nginx, aucun GO PUBLIC.

Recette : compiler les actifs, exécuter AvelisAv07Test et la suite Pest sur une base de test. Sur ordinateur et téléphone, ouvrir le compte client, les réservations, un détail et le profil, vérifier la marque, les boutons lisibles, la navigation et l’absence de débordement. Vérifier également que les espaces gérant et admin restent inchangés.
