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
FEEXPAY_DISABLED_COUNTRIES=
FEEXPAY_DISABLED_NETWORKS=
```

Utiliser une nouvelle clé API. Tant qu'une des quatre premières valeurs FeexPay manque, le paiement reste fermé. Les sept pays sont ouverts ; `FEEXPAY_DISABLED_COUNTRIES` et `FEEXPAY_DISABLED_NETWORKS` servent à en fermer ([règles par pays](decisions/2026-12-31-paiement-par-pays.md)).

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

Elle met aussi à jour le taux du naira, en complément de la page de paiement qui le lit elle-même.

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

## Essai réel de chaque pays

À faire par le propriétaire ou un proche qui possède un compte dans le pays, avec un article à 100 F. Tout n'a été prouvé qu'avec un FeexPay simulé avant cet essai.

1. Choisir le pays et le réseau, saisir le numéro du payeur, puis payer 100 F.
2. Vérifier que la commande passe en « Payée, à préparer », que le réseau et le montant sont justes dans « Voir », et que l'e-mail et le reçu arrivent.
3. Dans le tableau de bord FeexPay, comparer la référence, le montant, la devise et les frais.
4. Si « Moyens de paiement refusés par FeexPay » apparaît dans le tableau de bord, demander l'activation du réseau à FeexPay. La boutique le propose à nouveau après une heure.

| Pays | Réseaux à essayer | Ce que fait le payeur |
|---|---|---|
| Bénin | MTN, Moov, Celtiis | valide sur le téléphone |
| Nigeria | virement ; Pay with Bank | vire le montant exact ; valide sur la page de sa banque |
| Togo | Togocom, Moov | valide sur le téléphone |
| Côte d'Ivoire | MTN, Moov ; Wave, Orange, Djamo | téléphone ; page de l'opérateur |
| Sénégal | Orange, Wave ; Free | page de l'opérateur ; téléphone |
| Burkina Faso | Moov ; Orange ; Wave | téléphone ; code reçu avec le numéro affiché ; page de l'opérateur |
| Congo-Brazzaville | MTN | valide sur le téléphone |

Si une page d'opérateur ne s'ouvre pas, chercher « its answer cannot be shown » dans le journal d’erreurs PHP du serveur (cPanel, « Erreurs ») : le domaine reçu y est écrit et doit être ajouté à la liste autorisée. Le payeur peut alors avoir une demande ouverte chez l'opérateur ; ne pas la valider.

## Retour arrière

```bash
cd <PROJET>
git checkout $(cat ~/avant-feexpay-commit.txt)
cd api
composer install --no-dev --prefer-dist --no-interaction --classmap-authoritative
php bin/console cache:clear --env=prod
```

Remettre ensuite `~/avant-feexpay-site` à la place de `frontend/.next/standalone` et redémarrer l'application Node.js. Les nouvelles colonnes peuvent rester : l'ancien code les ignore. Ne restaurer la base que si elle est abîmée, car cela effacerait les commandes reçues depuis la sauvegarde. Pour fermer seulement le paiement, désactiver FeexPay dans l'administration.
