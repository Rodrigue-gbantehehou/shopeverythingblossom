# Prix fixes au Nigeria et au Ghana

- Date : 2027-01-02
- Statut : approuvé par le propriétaire (« Prix fixes par pays ») ; mise en production non réalisée

## Règles

- Chaque produit peut porter un prix fixe en naira et un prix fixe en cedi, facultatifs, dans la fiche produit de l'administration.
- Nigeria : le prix fixe est utilisé tel quel au paiement et envoyé à FeexPay. Sans prix fixe, la conversion au taux du jour reste. Un panier peut mélanger les deux.
- Le prix fixe en naira remplace aussi le prix promo en FCFA. Un code promo retire la même part qu'en FCFA. Le total est arrondi au naira supérieur.
- Bénin, Togo, Côte d'Ivoire et autres pays en franc CFA : le prix de base ne change pas.
- Ghana : le prix est seulement enregistré. FeexPay n'a pas de paiement depuis le Ghana dans la liste du site (`FeexPayCatalog`).
- Le Nigeria reste fermé quand le taux du jour manque depuis 72 heures, même si tous les prix sont fixes.
- La boutique, la fiche produit et le panier affichent toujours les FCFA : le client choisit son pays de paiement au checkout.
- `payment.order_total_minor` garde le total de la commande au moment de la tentative : il sert à vérifier un paiement tardif.

## Mise en service

Depuis `api`, après déploiement du code :

1. `php bin/console doctrine:migrations:migrate --env=prod --no-interaction` (`Version20270102110000` : trois colonnes facultatives, aucune donnée effacée).
2. `php bin/console app:catalog:set-country-prices --env=prod` montre les prix des quatre produits Papaye Royale, puis la même commande avec `--apply` les enregistre. Un prix déjà saisi est gardé.
