# Préparation de production — O2switch

Ce guide prépare un déploiement, sans activer les domaines, DNS, paiement ou envoi d’e-mails. Le déploiement reste à faire par le propriétaire après confirmation de l’offre et des paramètres marchands. Ne jamais envoyer de secrets par chat ni les committer.

## Architecture et prérequis à confirmer

| Service | Domaine prévu | Hébergement |
|---|---|---|
| Frontend Next.js SSR | `https://shopeverythingblossom.com` | Node.js 24 via cPanel Setup Node.js App / Passenger |
| API Symfony | `https://api.shopeverythingblossom.com` | PHP 8.4+ via Apache, document root `api/public` |
| Base de données | interne à l’hébergement | MySQL ou MariaDB compatible Doctrine, accès privé |

Avant de commencer, le propriétaire doit confirmer les quotas et fonctionnalités de l’offre O2switch (Node 24, PHP 8.4+, extensions, accès SSH/terminal, cron, stockage et sauvegardes), les domaines et leur DNS/TLS. Le catalogue utilise désormais uniquement XOF, sans marchés. La version DBAL doit être détectée automatiquement : ne pas imposer `serverVersion` dans `DATABASE_URL`.

## Préparer et transférer le frontend

Dans `frontend/`, avant chaque build de production, définir les URL publiques finales :

```text
NEXT_PUBLIC_API_BASE_URL=https://api.shopeverythingblossom.com
NEXT_PUBLIC_SITE_URL=https://shopeverythingblossom.com
API_BASE_URL=https://api.shopeverythingblossom.com
```

`NEXT_PUBLIC_*` est intégré aux fichiers navigateur à la compilation. Ne jamais y mettre de secret. La configuration Next refuse les URLs de production absentes, invalides ou locales.

```bash
export NEXT_PUBLIC_API_BASE_URL=https://api.shopeverythingblossom.com
export NEXT_PUBLIC_SITE_URL=https://shopeverythingblossom.com
export API_BASE_URL=https://api.shopeverythingblossom.com
npm ci --include=dev
npm run build
```

La version du runtime Node installé sur le serveur peut ne pas être compatible avec le binaire SWC natif; Next.js peut alors utiliser son fallback WebAssembly. Si le build échoue en signalant que `NEXT_PUBLIC_API_BASE_URL` manque, relancer après avoir exporté cette variable comme ci-dessus. `php bin/console cache:clear` est une commande à lancer uniquement depuis le dossier `api/`, jamais depuis `frontend/`.

`build` utilise Next.js avec Webpack et son `postbuild` prépare `.next/standalone/` avec ses assets et `public/`. Transférer le `frontend/server.js` suivi par Git et le répertoire généré `.next/standalone/` dans une release privée hors du document root public. Ne pas transférer `.next` de développement ni `node_modules` local.

Dans cPanel : créer l’application Node.js en mode production; choisir Node 24 si disponible; renseigner l’Application root privé, le fichier de démarrage `server.js`, le domaine frontend et `NODE_ENV=production`, `API_BASE_URL` et les deux variables `NEXT_PUBLIC_*` avec les mêmes URL finales qu'au build. Laisser Passenger gérer le processus et le port; redémarrer l’application après le transfert et vérifier le journal Passenger.

## Préparer l’API Symfony

Créer une release privée avec le code `api/`, Composer et les dépendances de production. Le sous-domaine doit pointer vers `api/public` uniquement, jamais vers le parent qui contient `.env`, `vendor`, les clés ou le code. Vérifier `mod_rewrite`, `AllowOverride`, HTTPS et que seuls les fichiers statiques publics sont servis directement.

Créer une base et un utilisateur dédiés depuis cPanel; attribuer les droits nécessaires à la base. Installer les dépendances dans la release :

```bash
composer install --no-dev --prefer-dist --no-interaction --classmap-authoritative
```

Configurer les variables du modèle [`../api/.env.production.example`](../api/.env.production.example) dans l’environnement PHP/cPanel ou dans `api/.env.local` non suivi. Minimum requis : `APP_ENV=prod`, `APP_DEBUG=0`, `APP_SECRET` unique, `DATABASE_URL`, `DEFAULT_URI=https://api.shopeverythingblossom.com`, `APP_FRONTEND_URL=https://shopeverythingblossom.com`, `CORS_ALLOW_ORIGIN='^https://shopeverythingblossom\.com$'`, les clés JWT RSA et `JWT_PASSPHRASE` uniques à la production. Activer les extensions PHP exigées par `api/composer.json`, notamment PDO MySQL, `ctype`, `iconv`, OpenSSL, sodium, intl, mbstring et fileinfo.

La configuration chiffrée des secrets de paiement en administration requiert aussi `COMMERCE_SETTINGS_ENCRYPTION_KEY`, générée depuis exactement 32 octets aléatoires puis encodée en base64. Garder cette clé et toutes les clés privées hors du document root, des logs, du dépôt et des sauvegardes non chiffrées. Prévoir une procédure de sauvegarde/restauration pour ces secrets : la base chiffrée ne sera pas déchiffrable sans la clé correspondante.

**Depuis le 2026-12-31, FeexPay est le seul prestataire proposé** : variables, webhook et étapes dans [`decisions/2026-12-31-feexpay-prestataire-unique.md`](decisions/2026-12-31-feexpay-prestataire-unique.md). Marche à suivre : [`mise-en-ligne-feexpay.md`](mise-en-ligne-feexpay.md). Le paragraphe suivant ne concerne plus que les anciennes commandes.

Le dépôt fournit actuellement l’adaptateur Kkiapay. L’éligibilité du compte, le mode sandbox/production, les clés privée et secrète, le secret de webhook et l’URL de rappel `https://api.shopeverythingblossom.com/api/v1/payment-webhooks/kkiapay` doivent être configurés par le propriétaire et vérifiés avec le prestataire. Ne pas activer Flutterwave : le choix commercial est documenté, mais son adaptateur n’est pas fourni par le modèle de variables actuel. Le checkout doit rester désactivé jusqu’à la configuration et la validation bout en bout du paiement et de la livraison. La boutique convient les modalités et frais de livraison après la commande; aucun tarif ne doit être inventé.

Pour les courriels, créer/vérifier la boîte choisie et renseigner `MAILER_DSN` SMTP SSL/TLS sur `avatar.o2switch.net:465`, ainsi que `MAILER_FROM_ADDRESS`, `MAILER_FROM_NAME` et `APP_FRONTEND_URL`. Encoder en URL le nom de boîte complet et son mot de passe dans le DSN. Les courriels transactionnels ne sont pas validés en production tant qu’un envoi et les liens HTTPS n’ont pas été contrôlés. Les campagnes newsletter restent des brouillons et ne doivent pas être envoyées sans validation.

En production, un `MAILER_DSN` absent ou resté à `null://null` n'est plus accepté en silence : aucun e-mail ne part et la cause est écrite dans le journal d'erreurs PHP. Depuis `api/`, contrôler les réglages sans afficher leur valeur, puis envoyer un essai :

```bash
php bin/console app:email:check --env=prod
php bin/console app:email:check adresse@exemple.com --env=prod
```

## Première installation de la base

1. Avant toute migration, sauvegarder la base et confirmer qu’il s’agit de la bonne base de production. Pour une base existante, la migration `Version20261214120000` supprime les variantes et leurs tables. Si un produit a plusieurs variantes, son nouveau prix reste vide et son stock passe à zéro; renseigner ensuite ses valeurs dans l’administration. Les lignes de panier du même produit sont regroupées et leurs quantités additionnées. Les prix de marché incompatibles, promotions planifiées, stocks réservés, paiements en attente et paniers checkout actifs restent des blocages : si le contrôle échoue, traiter les cas signalés, refaire une sauvegarde et relancer. Les migrations de cette version ne sont pas réversibles; ne jamais supprimer les anciennes tables manuellement. Une base neuve peut appliquer toutes les migrations après configuration.
2. Avec les variables de production chargées, appliquer les migrations Doctrine versionnées :

   ```bash
   php bin/console doctrine:migrations:migrate --no-interaction --env=prod
   php bin/console cache:clear --env=prod
   ```

3. Créer le premier administrateur avec `php bin/console app:security:bootstrap-admin --env=prod` depuis un terminal interactif sécurisé. Le mot de passe est demandé sans argument de commande. N’accorder que les permissions nécessaires; protéger immédiatement le compte par un mot de passe unique.
4. Exécuter `php bin/console app:catalog:ensure-categories --env=prod` pour voir l’aperçu des catégories initiales. Après revue, ajouter `--apply` pour les créer. La commande ne crée pas de stock ni d’assortiment réel. L’ancien nom `ensure-departments` fonctionne encore comme alias.
5. Charger le catalogue réel, les prix XOF, les quantités de stock, catégories, contenus CMS et paramètres commerciaux depuis l’administration, après confirmation des données par le propriétaire. Ne pas publier les brouillons légaux avant relecture et validation.

La commande `app:payments:expire-pending` libère le stock réservé par les paiements non terminés au bout de 30 minutes. Configurer une tâche cron cPanel, par exemple toutes les 5 minutes, vers `php <CHEMIN_RELEASE_API>/bin/console app:payments:expire-pending --env=prod`, avec le bon répertoire de travail et les variables de production. Vérifier le journal de la tâche après activation.

## Médias, journaux et sauvegardes

Les images administrées sont stockées sous `api/public/media/` et servies publiquement. Vérifier que ce chemin est inscriptible par PHP et persistant entre releases, sans permettre l’exécution de fichiers uploadés. Garder ce répertoire séparé du déploiement de code. Mettre en place des sauvegardes automatiques chiffrées et testées de la base, des médias, des clés JWT, de `COMMERCE_SETTINGS_ENCRYPTION_KEY`, des variables d’environnement et des configurations DNS/cPanel. Définir la rétention et les accès; ne pas garder les exports de base dans le webroot.

Avant une migration ou un transfert : créer une sauvegarde fraîche et vérifier qu’elle est récupérable. Conserver la dernière release frontend/API connue et les médias indépendants. Un rollback du code n’annule pas une migration de schéma; documenter les migrations irréversibles et prévoir une restauration cohérente base + fichiers avant chaque déploiement. Vérifier la prise en charge des liens symboliques par l’offre avant toute bascule atomique. La stratégie exacte dépend de l’accès cPanel confirmé.

## Vérifications avant ouverture

- TLS actif sur les deux domaines, redirections HTTPS, CORS limité à l’origine exacte du storefront.
- `/api/v1/health` répond et `/api/doc.json` donne 404 (fermé en production); les logs ne révèlent ni secret ni trace de débogage.
- Les parcours FR/EN, inscription/vérification/récupération de compte, images et cookies HTTPS sont contrôlés en navigateur.
- L’administrateur est créé et ses permissions validées; aucun utilisateur initial ou secret par défaut ne reste actif.
- Les prix XOF et stocks de chaque produit correspondent aux données réelles; le produit reste indisponible à l'achat sans prix ou stock suffisant.
- FeexPay est validé en sandbox, webhook authentifié et idempotent vérifié, puis mode réel configuré par le propriétaire. Ne pas faire de paiement de production de validation sans son accord.
- E-mail de vérification et récupération testé avec boîte autorisée; les politiques CMS et l’offre newsletter sont approuvées avant publication/émission.
- Sauvegardes et restauration, cron d’expiration, journaux et procédure de retour arrière sont documentés.

Aucun déploiement, changement DNS, achat ou usage de credentials réels n’a été effectué par la rédaction de ce guide.
