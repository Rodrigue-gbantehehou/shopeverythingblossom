# FeexPay, seul prestataire proposé au checkout

- Date : 2026-12-31
- Statut : demandé par le propriétaire ; mise en production non réalisée
- Motif : encaisser par mobile money béninois et par carte avec un seul prestataire.

## Décision

- Les nouvelles commandes n'acceptent que les prestataires de `CHECKOUT_PAYMENT_PROVIDERS` (`feexpay` par défaut). Kkiapay, FedaPay et Flutterwave sont masqués aux clients et refusés par l'API.
- Le code de Kkiapay et FedaPay est conservé. Leurs webhooks restent actifs pour les anciennes commandes.
- Moyens proposés : MTN, Moov, Celtiis et, si `FEEXPAY_CARD_ENABLED=true`, Visa/Mastercard. La carte exige un dossier « Cards KYB » validé par FeexPay.
- Les appels FeexPay partent uniquement du serveur. Le SDK navigateur n'est pas utilisé. Les données de carte sont saisies sur une page `feexpay.me`, jamais sur la boutique.

## Règles de paiement

- Le montant est recalculé par l'API, livraison exclue. Limites : 100 à 2 000 000 XOF.
- La commande est enregistrée avant l'appel à FeexPay. L'identifiant du paiement sert d'`Idempotency-Key` ; une réponse perdue est rejouée avec la même clé et le même contenu.
- Une commande n'est payée que si l'API de statut FeexPay renvoie `SUCCESSFUL` et que la référence, le montant, XOF et la commande correspondent. Le retour du navigateur et le contenu du webhook ne suffisent jamais.
- Le webhook est signé (HMAC-SHA256, tolérance de 5 minutes). La déduplication porte sur la référence et le statut : elle couvre aussi les renvois manuels, qui changent d'identifiant d'envoi.
- Une tentative expire après 15 minutes (mobile money) ou à la date donnée par FeexPay (carte, environ 60 minutes). Un succès tardif passe la commande en `paid_stock_review`.
- Constaté en réel (MTN, 2026-12-31) : après une annulation sur le téléphone, FeexPay est resté `PENDING` environ 4 min 30, puis a renvoyé `FAILED` avec `COULD_NOT_PERFORM_TRANSACTION`. Dès 15 secondes, la page propose donc « J’ai annulé, réessayer ou changer de numéro », puis, après 2 minutes, « Vérifier à nouveau » et « Réessayer ou changer de numéro ».
- Réessayer relit d'abord FeexPay. Si la réponse est encore « en attente », la tentative est seulement marquée `abandoned` : la commande et son stock ne changent pas. Elle passe à `expired` quand une nouvelle tentative la remplace et reprend son stock ; elle reste surveillée 3 heures. D'ici là, le panier est conservé mais non modifiable. Avant toute nouvelle demande, l'API relit les tentatives récentes du même panier.
- Si deux tentatives du même panier sont payées, la seconde confirmée passe en `paid_refund_due` : à rembourser depuis FeexPay, à ne pas expédier. Aucun remboursement n'est automatique.
- Les moyens de paiement affichés viennent de l'API ; leur nom et leur parcours viennent de `FeexPayCatalog`, leur logo de `frontend/src/lib/payment-methods.ts` (complété par [`2026-12-31-paiement-par-pays.md`](2026-12-31-paiement-par-pays.md)).
- La sandbox est refusée avec `APP_ENV=prod`, car ses numéros de test valideraient des commandes sans argent. Une clé `test_key_` est refusée en live, et une clé réelle en sandbox.

## Mise en service

1. Appliquer les migrations `Version20261231090000` et `Version20261231100000` (colonnes ajoutées à `payment`).
2. Renseigner `FEEXPAY_ENV`, `FEEXPAY_API_KEY`, `FEEXPAY_SHOP_ID` et `FEEXPAY_WEBHOOK_SECRET` dans `api/.env.local` (ignoré par Git) ou dans l'environnement du serveur.
3. Déclarer chez FeexPay `https://api.shopeverythingblossom.com/api/v1/payment-webhooks/feexpay`, avec « Signature HMAC » et les événements `transaction.successful` et `transaction.failed`.
4. Planifier `app:payments:expire-pending` toutes les 5 minutes. FeexPay ne retente un webhook qu'une fois : cette tâche rattrape les paiements dont la notification est perdue.

## À vérifier en sandbox

- Pour une carte, que le statut renvoie le montant de la commande et non le montant frais compris. Sinon la commande resterait en attente.
- Que `return_url` ramène bien le client sur la page de paiement : ce champ figure dans la documentation sandbox, mais pas dans le guide carte.

## Tests

Depuis `api/`, avec MySQL local. La base `<nom>_test` est séparée et vidée à chaque test ; aucun appel ne sort de la machine.

```
php bin/console doctrine:database:create --env=test --if-not-exists
php bin/console doctrine:migrations:migrate --env=test -n
php bin/phpunit
```
