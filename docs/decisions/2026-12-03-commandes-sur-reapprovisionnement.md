# Commandes sur réapprovisionnement

- Date : 2026-12-03
- Statut : approuvé par le propriétaire
- Motif : le propriétaire souhaite pouvoir accepter une commande lorsque le stock physique d'une variante est épuisé, puis servir le client après réapprovisionnement.

## Règle

- L'option est configurable par variante et désactivée par défaut.
- Une variante autorisée reste commandable quand son stock disponible est inférieur à la quantité demandée ; le stock physique et sa disponibilité réelle ne sont pas modifiés ni réservés.
- La boutique signale explicitement le réapprovisionnement et indique qu'aucun délai n'est confirmé. Aucun délai de livraison n'est inventé.
- Sans option, le panier refuse toujours une quantité supérieure au stock disponible.
- Le futur endpoint de création de commande devra revérifier ce droit sous transaction et enregistrer sur la ligne de commande le statut de réapprovisionnement. Le panier seul n'est pas une commande et ne garantit pas le stock.

## Limite actuelle

La création de commande et le checkout restent désactivés selon [`2026-12-02-paiements-et-livraison.md`](2026-12-02-paiements-et-livraison.md). L'option permet de sélectionner et conserver ces lignes dans le panier ; elle ne permet pas encore de payer ou de confirmer une commande. Le checkout attend toujours le tarif de livraison, la liste des marchés ouverts et les configurations marchandes et vérifications serveur Flutterwave/Kkiapay.
