# Limite d'utilisation des codes promo

- Date : 2026-12-31
- Statut : implémenté en local ; aucun nouveau réglage

## Règle

- Une commande compte pour une utilisation du code, si le code lui donne une réduction. La limite est celle du champ « Nombre maximal d'utilisations » ; il n'existe pas de limite par client.
- L'utilisation est réservée à la création de la commande. Elle est gardée si la commande est payée, et rendue une seule fois si le paiement échoue ou expire, si la commande est remplacée par un nouvel essai, ou si elle est annulée avant paiement.
- Une commande payée puis annulée par la boutique garde son utilisation.
- « Réessayer » reprend l'utilisation de la même commande : jamais deux pour une commande.
- Un paiement confirmé après l'expiration compte à nouveau, même au-delà de la limite : le client a payé le prix réduit.

## Quand le code est épuisé

- Au panier, le code est refusé (`coupon_exhausted`). S'il était déjà appliqué, le panier et la page de paiement indiquent que la réduction ne s'applique plus (`cart.exhaustedCoupon`).
- Au paiement, `expectedTotalMinor` est le total affiché au client. S'il diffère du total calculé, rien n'est envoyé : la réponse est `409 coupon_exhausted`, ou `409 order_total_changed` pour une autre cause (prix modifié, code expiré).

## Technique

- `CouponUsageService` écrit une ligne `coupon_redemption` par commande et déplace `coupon.usage_count` seulement quand cette ligne change d'état. Le coupon est verrouillé après les produits, avant le calcul du prix.
- La migration `Version20261231210000` ajoute `released_at`. Elle reprend les commandes en cours de paiement, dont le panier est verrouillé, et les commandes payées dont le panier porte encore un code qui donne exactement la réduction. Les autres commandes payées ne gardaient pas leur code : elles ne sont pas comptées.
