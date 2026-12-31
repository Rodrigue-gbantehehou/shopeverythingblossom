# Mise en ligne de FeexPay

Procédure préparée le 2026-12-31 pour le serveur O2switch. Elle suppose que le dépôt est cloné sur le serveur ; sinon, transférer les mêmes dossiers comme indiqué dans [`deploiement-production-o2switch.md`](deploiement-production-o2switch.md). Remplacer `<PROJET>`, `<BASE>` et `<UTILISATEUR>` par les valeurs du serveur. Ne jamais coller une clé dans une commande ou un message.

## 1. Sauvegarder

```bash
cd <PROJET>
git status --short
git rev-parse HEAD > ~/avant-feexpay-commit.txt
mysqldump --single-transaction --no-tablespaces -u <UTILISATEUR> -p <BASE> > ~/avant-feexpay.sql
cp api/.env.local ~/avant-feexpay.env.local
cp -r frontend/.next/standalone ~/avant-feexpay-site
```

Vérifier que `~/avant-feexpay.sql` n'est pas vide. Si `git status` montre des fichiers modifiés, s'arrêter : ils ont été changés directement sur le serveur.

## 2. Récupérer le code et les dépendances de l'API

```bash
git fetch origin
git checkout main
git pull --ff-only
cd api
composer install --no-dev --prefer-dist --no-interaction --classmap-authoritative
```

## 3. Renseigner FeexPay

Dans `api/.env.local` du serveur, avec l'éditeur de cPanel :

```text
CHECKOUT_PAYMENT_PROVIDERS=feexpay
FEEXPAY_ENV=live
FEEXPAY_API_KEY=
FEEXPAY_SHOP_ID=
FEEXPAY_WEBHOOK_SECRET=
FEEXPAY_CARD_ENABLED=false
FEEXPAY_COUNTRIES=BJ
FEEXPAY_DISABLED_NETWORKS=
```

Utiliser une nouvelle clé API. Tant qu'une des quatre premières valeurs FeexPay manque, le paiement reste fermé. `FEEXPAY_COUNTRIES` vaut `BJ` par défaut ; ajouter un pays seulement après la confirmation de FeexPay ([règles par pays](decisions/2026-12-31-paiement-par-pays.md)).

## 4. Base et cache

```bash
php bin/console doctrine:migrations:status --env=prod
php bin/console doctrine:migrations:migrate --env=prod
php bin/console cache:clear --env=prod
```

Quatre migrations sont attendues : `Version20261231090000`, `Version20261231100000`, `Version20261231110000` et `Version20261231130000`. Elles ajoutent une table et des colonnes facultatives, sans modifier les commandes existantes. Si d'autres migrations sont en attente, lire d'abord le guide principal.

## 5. Site

```bash
cd ../frontend
export NEXT_PUBLIC_API_BASE_URL=https://api.shopeverythingblossom.com
export NEXT_PUBLIC_SITE_URL=https://shopeverythingblossom.com
export API_BASE_URL=https://api.shopeverythingblossom.com
npm ci --include=dev
npm run build
```

Puis redémarrer l'application dans cPanel, « Setup Node.js App ». Si la compilation manque de mémoire, la faire sur un autre ordinateur et transférer `server.js` et `.next/standalone/`.

## 6. Tâche planifiée

Toutes les 5 minutes, dans « Tâches Cron » :

```text
php <PROJET>/api/bin/console app:payments:expire-pending --env=prod
```

Elle lit aussi le taux du naira une fois par jour : sans elle, le Nigeria reste fermé.

## 7. Réglages

- Réglages commerciaux (`/fr/admin?section=commerce`, absents du menu) : FeexPay activé et paiement ouvert. Produits avec prix XOF et stock réels.
- FeexPay, menu Webhook : `https://api.shopeverythingblossom.com/api/v1/payment-webhooks/feexpay`, événements `transaction.successful` et `transaction.failed`, « Signature HMAC » activée.

## 8. Contrôles

1. Une fausse signature doit être refusée. Cette commande doit afficher `401` ; `404` signifie que l'ancien code est encore en place, `503` que les variables FeexPay manquent :

   ```bash
   curl -s -o /dev/null -w '%{http_code}\n' -X POST -H 'Content-Type: application/json' -d '{}' https://api.shopeverythingblossom.com/api/v1/payment-webhooks/feexpay
   ```

2. Payer un article à 100 F (le minimum de FeexPay) et annuler sur le téléphone : « J'ai annulé » apparaît après 15 secondes, puis la commande passe en « paiement échoué ».
3. Payer 100 F et valider : la commande passe en « Payée, à préparer » et le panier se vide.
4. Refaire l'essai 3 en fermant la page juste après la demande : la commande doit être mise à jour par le webhook ou la tâche planifiée.

## Retour arrière

```bash
cd <PROJET>
git checkout $(cat ~/avant-feexpay-commit.txt)
cd api
composer install --no-dev --prefer-dist --no-interaction --classmap-authoritative
php bin/console cache:clear --env=prod
```

Remettre ensuite `~/avant-feexpay-site` à la place de `frontend/.next/standalone` et redémarrer l'application Node.js. Les nouvelles colonnes peuvent rester : l'ancien code les ignore. Ne restaurer la base que si elle est abîmée, car cela effacerait les commandes reçues depuis la sauvegarde. Pour fermer seulement le paiement, désactiver FeexPay dans l'administration.
