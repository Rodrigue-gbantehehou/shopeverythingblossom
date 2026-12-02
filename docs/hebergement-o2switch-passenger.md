# Préparer le frontend sur O2switch avec Passenger

Le frontend utilise Next.js 16 App Router avec rendu serveur. Il doit tourner comme application Node.js persistante via l'outil **Setup Node.js App** de cPanel; un export statique ne couvre pas toutes les routes dynamiques et fonctions serveur utilisées.

## Ce qui est préparé dans le dépôt

- `next.config.ts` active `output: "standalone"`.
- `frontend/server.js` est le point d'entrée Passenger suivi par Git. Il charge le serveur Next.js autonome généré dans `.next/standalone/server.js`.
- `npm run build` produit la sortie Next.js; `postbuild` copie les assets statiques et `public` dans `.next/standalone/`.
- La racine de l'application cPanel est `frontend/` dans la release transférée; le fichier de démarrage est `server.js`. Ce répertoire doit être hors du document root public.
- Node.js 24 est la version actuellement utilisée par le projet; choisir une version Node 24 dans cPanel si elle est disponible et compatible avec l'offre.

## Build de production

Dans `frontend/`, fournir au build les URL publiques finales :

```text
NEXT_PUBLIC_API_BASE_URL=https://api.shopeverythingblossom.com
NEXT_PUBLIC_SITE_URL=https://shopeverythingblossom.com
API_BASE_URL=https://api.shopeverythingblossom.com
```

`NEXT_PUBLIC_*` est compilé dans les bundles navigateur au moment du build. `API_BASE_URL` est aussi utilisé au runtime pour les requêtes effectuées côté serveur. Ne mettre aucun secret dans `NEXT_PUBLIC_*`.

La configuration Next.js refuse maintenant le démarrage/build en production si `NEXT_PUBLIC_API_BASE_URL` est absent, invalide ou pointe vers localhost. Cela évite de publier silencieusement un bundle navigateur qui cible l'ordinateur du visiteur.

```bash
npm ci
npm run build
```

Le script `build` appelle Next.js avec `--webpack`. Certains serveurs O2switch ont une version de glibc trop ancienne pour le binaire natif SWC requis par Turbopack ; le build Webpack fonctionne avec les bindings WASM disponibles sur ces hôtes.

Transférer le code frontend requis et le répertoire généré `frontend/.next/standalone/` après un build réussi, sans transférer les sources `.next` de développement. Les dépendances natives, s'il y en a à l'avenir, doivent être construites dans un environnement compatible avec le Node.js/OS du serveur.

## Configuration cPanel

1. Créer l'application via **Setup Node.js App** et sélectionner Node.js 24 et le mode production.
2. Choisir un répertoire de release privé distinct du document root du domaine. Y transférer `server.js` à la racine et le dossier `.next/standalone/` généré; la structure doit donc contenir `server.js` et `.next/standalone/server.js`.
3. Régler l'Application root sur ce répertoire privé et le fichier de démarrage sur `server.js`.
4. Associer l'application au domaine frontend. Laisser cPanel gérer le routage Passenger et le fichier `.htaccess` du domaine.
5. Ajouter `NODE_ENV=production`, `NEXT_PUBLIC_API_BASE_URL`, `NEXT_PUBLIC_SITE_URL` et `API_BASE_URL` dans les variables de l'application; les deux variables publiques doivent toutefois déjà avoir été définies au build.
6. Redémarrer l'application depuis cPanel après chaque transfert d'une nouvelle version.
7. Vérifier les pages localisées, SSR, les images, les cookies d'authentification et les appels navigateur vers l'API.

Ne pas démarrer l'application avec un port public fixe ni avec un processus détaché. Passenger intercepte l'écoute Node et gère le raccord au domaine. Le `server.js` racine délègue au serveur standalone généré de Next.js.

## API et prérequis de mise en ligne

L'API Symfony est séparée et doit avoir sa propre configuration de production : `APP_ENV=prod`, un `APP_SECRET` aléatoire, `DATABASE_URL` de production, les clés JWT, `CORS_ALLOW_ORIGIN` limité au domaine frontend en HTTPS, et les paramètres du mailer. Les secrets vont dans les variables cPanel ou `.env.local` non suivi par Git, jamais dans les exemples ou le dépôt.

Avant une mise en production, il faut encore confirmer l'offre O2switch et ses quotas, configurer domaines et TLS, créer la base de production, générer/installer les clés JWT, appliquer les migrations, définir les comptes et permissions, configurer l'e-mail, valider les sauvegardes et contrôler le parcours en navigateur. Le stockage média actuellement documenté est local au serveur et doit être adapté si son emplacement n'est pas persistant.

## Vérification fournisseur

La documentation O2switch décrit Setup Node.js App, les versions Node disponibles, le choix du répertoire racine et du fichier de démarrage Passenger, et recommande de laisser Passenger gérer le processus et le port : [Déployer une application NodeJS chez O2switch](https://faq.o2switch.fr/cpanel/logiciels/hebergement-nodejs-multi-version/). L'application spécifique, la version réellement disponible et ses quotas doivent être validés dans le cPanel du compte avant le transfert.
