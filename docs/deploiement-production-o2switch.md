# Préparation de production — O2switch

## Architecture des domaines

| Service | Domaine | Déploiement prévu |
|---|---|---|
| Boutique Next.js | `https://shopeverythingblossom.com` | Application Node.js persistante gérée par Setup Node.js App / Passenger |
| API Symfony | `https://api.shopeverythingblossom.com` | Sous-domaine Apache/PHP pointant vers `api/public` |
| Base de données | MySQL/MariaDB O2switch | Identifiants fournis par cPanel, jamais enregistrés dans Git |

Le frontend et l'API restent deux applications autonomes. La préparation Passenger est détaillée dans [`hebergement-o2switch-passenger.md`](hebergement-o2switch-passenger.md). Les domaines sont ceux fournis par le propriétaire; aucun DNS ni hébergement n'a été modifié.

## Configuration frontend

Avant chaque build destiné à la production :

```text
NEXT_PUBLIC_API_BASE_URL=https://api.shopeverythingblossom.com
NEXT_PUBLIC_SITE_URL=https://shopeverythingblossom.com
API_BASE_URL=https://api.shopeverythingblossom.com
```

Les valeurs `NEXT_PUBLIC_*` sont intégrées au build; reconstruire après un changement. La configuration runtime Passenger contient `NODE_ENV=production` et `API_BASE_URL`. Les secrets n'appartiennent jamais au frontend.

## Configuration Symfony

Un modèle de variables sans secrets est fourni dans [`../api/.env.production.example`](../api/.env.production.example). Définir les valeurs réelles dans les variables d'environnement cPanel ou un `.env.local` non suivi :

- `APP_ENV=prod`, `APP_DEBUG=0`, `APP_SECRET` aléatoire unique;
- `DATABASE_URL` de la base de production;
- clés RSA JWT privées/publiques hors dépôt et `JWT_PASSPHRASE`;
- `CORS_ALLOW_ORIGIN='^https://shopeverythingblossom\.com$'`;
- `MAILER_DSN=smtps://<identifiant-URL-encode>:<mot-de-passe-URL-encode>@avatar.o2switch.net:465`, avec l'identifiant complet de la boîte et son mot de passe; `@` dans l'identifiant doit notamment être encodé en `%40`. Garder les identifiants dans cPanel ou `api/.env.local`, jamais dans Git;
- `MAILER_FROM_ADDRESS` égal à la boîte vérifiée et `MAILER_FROM_NAME="Shop Everything Blossom"`, ainsi que `APP_FRONTEND_URL=https://shopeverythingblossom.com`.

Pour `DATABASE_URL` en production, ne pas fixer `serverVersion` : DBAL détecte le moteur et sa version depuis la connexion. Le serveur O2switch observé le 2026-12-04 répond `11.4.14-MariaDB`; il ne faut donc pas lui annoncer MySQL 8.4.7.

Le sous-domaine API doit servir la racine `api/public`, jamais le dossier parent contenant le code, `.env`, les clés ou `vendor`. Le fichier `api/public/.htaccess` redirige HTTP vers HTTPS puis fait suivre à Symfony les routes qui ne correspondent pas à un fichier statique; vérifier que `mod_rewrite` et `AllowOverride` sont actifs chez l'hébergeur. Forcer également HTTPS sur le domaine de la boutique dans son propre document root : la configuration CORS de l'API n'autorise que l'origine `https://shopeverythingblossom.com`, et les cookies d'authentification sont sécurisés. Confirmer que la version PHP disponible satisfait `api/composer.json` (PHP 8.4+) et que les extensions requises, notamment PDO MySQL, sodium/openssl, fileinfo, intl et mbstring, sont actives.

## Déploiements et rollback

Le modèle SikaLuxArt de releases séparées, données persistantes partagées, sauvegarde avant migration, bascule puis redémarrage Passenger est adapté en principe. Pour Blossom, les dossiers persistants doivent au minimum couvrir les variables `.env.local`, les clés JWT, `var/` approprié et les médias `api/public/media`. Vérifier la prise en charge et les permissions des symlinks dans l'offre cPanel avant de retenir une bascule atomique; sinon déployer par répertoire versionné et utiliser la procédure de redémarrage cPanel.

Avant la première mise en ligne, établir des sauvegardes indépendantes vérifiées de la base et des médias, appliquer les migrations sur une base de production vide/sauvegardée, réchauffer le cache Symfony, puis redémarrer Passenger après le transfert de la release frontend contenant `server.js` à la racine et `.next/standalone/`. Garder la dernière release connue et son schéma compatible pour pouvoir revenir en arrière.

Les achats, paiements et livraisons réels ne sont pas activés par ce document. Aucun déploiement, achat ou changement DNS n'a été exécuté.

## Contrôles bloquants avant ouverture publique

- Confirmer l'offre O2switch, les quotas CPU/mémoire/processus et la disponibilité de Node 24/PHP 8.4/MySQL compatible.
- Activer HTTPS sur les deux domaines et vérifier les redirections canoniques.
- Installer les clés JWT, un secret Symfony et des identifiants DB dédiés, tous uniques à la production.
- Configurer le mailer vérifié, le stockage durable des médias, les sauvegardes automatiques et la rétention des journaux.
- Exécuter les migrations approuvées, créer l'administrateur, attribuer les permissions et vérifier les parcours navigateur/API.
- Régénérer tout identifiant mailer qui a été exposé dans l'ancien fichier d'environnement local avant sa réutilisation.
