# AV09 — environnement privé de présentation

**Jamais de chargement ni de remise à zéro dans les applications existantes.**
Les images sont générées, les établissements, prix, avis et personnes sont fictifs.
La commande et les boutons de remise à zéro n'acceptent que l'instance dédiée :
APP_ENV=demo, DEMO_ENABLED=true, mot de passe aléatoire de 16 caractères minimum,
racine d'application et stockage contrôlés, base et rôle PostgreSQL strictement nommés.
Le rôle ne doit avoir aucun droit d'administration du cluster.

## Installation isolée (à organiser sur le VPS)

- Clone neuf, compte Unix dédié, aucune copie de .env ou de storage de production.
- Base PostgreSQL vide et rôle de connexion propriétaire dédiés. Révoquer CONNECT à PUBLIC.
- APP_ENV=demo, APP_DEBUG=false, DEMO_ENABLED=true, DEMO_PASSWORD aléatoire non commité.
- DB_CONNECTION=pgsql, DB_DATABASE et DB_USERNAME identiques au nom dédié.
- SESSION_DRIVER=file, CACHE_STORE=file, QUEUE_CONNECTION=sync, MAIL_MAILER=array.
- APP_KEY propre, cookie de session propre au domaine, stockage local propre.
- Répertoires storage/app/private, storage/app/public et storage/framework/sessions réels, non symlinks.
- Accès HTTPS protégé (authentification HTTP ou VPN), noindex, pas de webhooks, pas de cron.
- Les deux liens institutionnels doivent pointer vers les deux instances de présentation, et non les sites actifs, grâce à DEMO_CET_URL et DEMO_AVELIS_URL.
- Interdire les sorties réseau aux services de présentation au niveau infrastructure pour éviter tout flux externe.
- N'exécuter aucune de ces commandes sur les applications de chantier existantes.

## Actions

- `php artisan presentation:reset` : recrée le schéma de **la base démo dédiée**, recrée les comptes et le catalogue.
- `php artisan presentation:reset --empty` : recrée le schéma, le compte opérateur et les seuls référentiels essentiels.
- Les mêmes actions existent au tableau de bord de l'opérateur, avec confirmation, POST CSRF et vérification du rôle.
- Opération réservée à une présentation sans autres utilisateurs simultanés. Après reset, reconnexion obligatoire. En cas de panne, relancer la commande isolée.
- Le reset n'est pas une suppression par filtre dans la base active : il reconstruit la base de démonstration.
- Le module loyer longue durée AVELIS reste hors périmètre.

## Recette exigée avant fusion / ouverture des démos

1. Suite existante sur la base de recette habituelle, test de refus AV09.
2. Instance dédiée : reset initial, vérification des effectifs, pages publiques, comptes et scénario métier, sans mail ni paiement réseau.
3. Reset vide : zéro annonce et zéro dossier, opérateur toujours accessible, photos supprimées.
4. Recharger : effectifs identiques, aucun doublon. Vérifier l'accès interdit hors rôle et hors environnement.
5. Vérifier les sites actifs, les deux bases et leurs stockages inchangés.
