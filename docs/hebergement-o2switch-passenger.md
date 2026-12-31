# Préparer le frontend Next.js sur O2switch Passenger

Ce guide couvre uniquement le storefront Next.js. L’API, la base, les variables serveur, les sauvegardes et les étapes avant ouverture publique sont dans [`deploiement-production-o2switch.md`](deploiement-production-o2switch.md). Aucun transfert ni redémarrage de serveur n’a été effectué.

## Ce que contient le projet

- Next.js App Router avec rendu serveur : un export statique n’est pas suffisant.
- `frontend/next.config.ts` active `output: "standalone"`.
- `frontend/server.js` est le point d’entrée Passenger suivi par Git; il charge `.next/standalone/server.js`.
- `npm run build` lance `next build --webpack`; le `postbuild` exécute `scripts/prepare-passenger.mjs`, qui copie `.next/static` et `public/` dans `.next/standalone/`.
- La version du projet est Next 16, React 19 et Node types 24 dans `frontend/package.json`. L’offre doit confirmer la disponibilité et les quotas Node 24.

## Générer la release

À la racine `frontend/`, utiliser les domaines finaux pendant la compilation :

```text
NEXT_PUBLIC_API_BASE_URL=https://api.shopeverythingblossom.com
NEXT_PUBLIC_SITE_URL=https://shopeverythingblossom.com
API_BASE_URL=https://api.shopeverythingblossom.com
```

`NEXT_PUBLIC_*` est incorporé au code navigateur au build. `API_BASE_URL` sert aux requêtes côté serveur et doit également être fourni à Passenger au runtime. Ces variables ne contiennent aucun secret.

```bash
npm ci
npm run build
```

Transférer dans un dossier de release privé hors du document root public :

```text
server.js                    # frontend/server.js suivi par Git
canonical-host.js            # chargé par server.js : www et http vers l'adresse principale
.next/standalone/            # généré par le build; contient son server.js
```

Ne pas transférer `frontend/node_modules`, le `.next` de développement, les fichiers `.env` locaux ou les secrets API. Vérifier que la release contient aussi les assets publics copiés par le `postbuild`.

## Configurer cPanel

1. Dans **Setup Node.js App**, créer l’application en mode production avec Node 24 si l’offre le propose.
2. Définir l’Application root vers le dossier de release privé et le Startup file vers `server.js` à sa racine.
3. Associer le domaine `shopeverythingblossom.com` et laisser Passenger gérer le processus, le routage et le port. Ne pas lancer `next start`, ni fixer un port public ou un processus détaché.
4. Ajouter `NODE_ENV=production` et `API_BASE_URL=https://api.shopeverythingblossom.com`. Les variables `NEXT_PUBLIC_API_BASE_URL` et `NEXT_PUBLIC_SITE_URL` doivent correspondre aux valeurs utilisées au build; après changement, reconstruire la release.
5. Redémarrer depuis cPanel après chaque transfert. Consulter les journaux Passenger/cPanel en cas d’erreur.
6. Vérifier la page d’accueil, les routes FR/EN, le SSR, les images, les appels API navigateur/serveur et les cookies sécurisés sous HTTPS.

## Limites et dépendances

Le frontend ne parle qu’à l’API REST; il ne se connecte jamais directement à MySQL. Il ne faut pas ouvrir le site avec un catalogue, des stocks ou tarifs de démonstration présentés comme des faits réels. Le checkout réel dépend des données métier, paramètres Kkiapay, webhook et décision d’ouverture consignés dans le guide de déploiement principal.

Avant le premier transfert, confirmer au propriétaire l’offre Node.js O2switch et vérifier dans son cPanel la version, les limites de processus/mémoire, le domaine associé, TLS et les règles Passenger. Le fournisseur décrit Setup Node.js App et Passenger dans sa [documentation de déploiement Node.js](https://faq.o2switch.fr/cpanel/logiciels/hebergement-nodejs-multi-version/); seul le cPanel du compte confirme ce qui est disponible dans l’offre souscrite.
