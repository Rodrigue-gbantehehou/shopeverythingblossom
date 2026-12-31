# Journal d'activité

- Date : 2026-12-31
- Statut : demandé par le propriétaire (« On doit tout retracer »)

## Décision

- Onglet « Activité » dans « Paramètres », sans nouvelle entrée de menu. Droit à part : « Journal d'activité : Voir » (`activity.read`), donné au rôle Super Administrator.
- Équipe : connexions acceptées ou refusées, déconnexions, mots de passe demandés ou changés, et toute création, modification ou suppression faite dans l'administration, avec les valeurs avant et après.
- Clients : connexions, déconnexions, mots de passe, commandes passées, essais de paiement et résultats. Les pages visitées ne sont pas suivies.
- Système : paiements confirmés par webhook ou tâche planifiée, commandes expirées, commandes lancées sur le serveur.
- Chaque ligne garde la date, l'auteur (e-mail et rôle copiés), l'action, l'objet, l'adresse IP, l'appareil et le pays s'il est connu du serveur.
- Les lignes sont effacées après 12 mois par la tâche planifiée `app:payments:expire-pending`. Cette purge laisse elle-même une ligne.

## Fonctionnement

- `api/src/Activity/ActivityFlushListener.php` écrit la ligne dans la même transaction que le changement, pour toutes les entités. Une nouvelle action d'administration est donc suivie sans code en plus.
- `api/src/Activity/ActivityFields.php` est la liste blanche des champs enregistrés. Un champ absent de la liste n'est jamais copié. Mots de passe, jetons, codes et clés ne sont jamais écrits.
- `api/tests/ActivityLogTest.php` appelle toutes les routes d'écriture de l'administration et échoue si l'une d'elles n'écrit aucune ligne.
- Si l'enregistrement d'une connexion échoue, la connexion continue et l'erreur va dans le journal technique.
- Aucune route ne modifie ni n'efface une ligne. Les lignes sont chaînées par empreinte signée avec `APP_SECRET`. Vérification : `php bin/console app:activity:verify --env=prod`.

## Appareils connectés

- La liste montre les sessions ouvertes de l'équipe. « Déconnecter » exige aussi le droit de gérer les rôles, et refuse un compte plus fort que le sien.
- La session est coupée tout de suite, mais l'accès déjà ouvert sur l'appareil dure encore 15 minutes au plus.

## Adresse IP sur l'hébergement

1. Ouvrir « Paramètres », « Activité » : l'adresse vue par le site est en bas de la page.
2. La comparer avec le résultat d'une recherche « mon adresse IP » sur le même appareil et la même connexion.
3. Si elles sont identiques, il n'y a rien à faire. Une adresse IPv4 et une adresse IPv6 peuvent aussi désigner la même connexion.
4. Sinon, demander à l'hébergeur l'adresse de son relais et l'écrire dans `api/.env.local` : `SYMFONY_TRUSTED_PROXIES=<adresse du relais>`, puis vider le cache. Ne jamais y mettre une adresse inconnue : l'en-tête `X-Forwarded-For` n'est cru que s'il vient de ce relais.

## Limites

- Un changement fait directement en base ou dans les fichiers du serveur n'est pas enregistré comme action. Une ligne du journal modifiée en base est repérée par la commande de vérification.
- Une personne qui a à la fois la base et `APP_SECRET` pourrait reconstruire un journal. Changer `APP_SECRET` fait échouer la vérification des anciennes lignes.
- Le modèle du téléphone n'est donné que par certains navigateurs Android. Un iPhone affiche seulement « iPhone ». Un navigateur peut mentir.
- Le pays reste inconnu, sauf si le serveur fournit `GEOIP_COUNTRY_CODE`. Aucune adresse IP n'est envoyée à un service extérieur.
- Les sessions ouvertes avant le journal ont un appareil inconnu jusqu'à leur renouvellement.
