# Proposition — aperçu de coupon dans le panier

- Date : 2026-12-02
- Statut : proposition technique, à confirmer comme règle commerciale avant activation du checkout.
- Contexte : le modèle contient les coupons mais ne disposait d'aucune route d'application au panier.

## Mécanique implémentée

- Un panier peut retenir un coupon à la fois et l'API peut le retirer.
- L'API vérifie l'activation, les dates et la limite globale d'utilisation à l'application.
- Les types techniques `percent` (1 à 100) et `fixed` (montant en unité mineure avec devise) calculent un aperçu à partir des prix serveur.
- La remise fixe est plafonnée au sous-total correspondant ; les montants restent séparés par devise.
- Le panier ne crée pas de rédemption et n'incrémente pas les utilisations. Ces opérations appartiennent au futur checkout transactionnel.

## À valider par le propriétaire

Cette mécanique ne décide pas la cumulabilité commerciale, les articles exclus, l'éligibilité premier achat, la durée du coupon newsletter, ni la rédemption en boutique. L'aperçu du panier ne suffit pas à activer ou annoncer l'offre newsletter. Le checkout devra reprendre ces règles après validation.
