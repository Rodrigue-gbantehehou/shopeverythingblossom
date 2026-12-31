# Aperçu de coupon dans le panier

- Date : 2026-12-02
- Statut : aperçu technique implémenté ; règles de cumul mises à jour et approuvées le 2026-12-03.
- Contexte : le modèle contient les coupons mais ne disposait d'aucune route d'application au panier.

## Mécanique implémentée

- Un panier peut retenir un coupon à la fois et l'API peut le retirer.
- L'API vérifie l'activation, les dates et la limite globale d'utilisation à l'application.
- Les types techniques `percent` (1 à 100) et `fixed` (montant en unité mineure avec devise) calculent un aperçu à partir des prix serveur.
- La remise fixe est plafonnée au sous-total correspondant ; les montants restent séparés par devise.
- Le panier ne crée pas de rédemption et n'incrémente pas les utilisations : la création de la commande s'en charge, voir [`2026-12-31-limite-codes-promo.md`](2026-12-31-limite-codes-promo.md).

## Règles restant à valider

Cette mécanique ne décide pas la cumulabilité commerciale, les articles exclus, l'éligibilité premier achat, la durée du coupon newsletter, ni la rédemption en boutique. L'aperçu du panier ne suffit pas à activer ou annoncer l'offre newsletter. Le checkout devra reprendre ces règles après validation.

La non-cumulabilité des coupons avec les promotions produit et l'éligibilité limitée aux lignes au prix normal sont désormais approuvées et implémentées ; voir [`2026-12-03-promotions-et-coupons.md`](2026-12-03-promotions-et-coupons.md). Cette décision ne valide pas les autres règles commerciales ci-dessus.
