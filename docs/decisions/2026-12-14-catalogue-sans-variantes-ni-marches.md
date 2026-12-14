# Catalogue produit sans variantes ni marchés

- Date : 2026-12-14
- Statut : approuvé par le propriétaire; code refactorisé et migration avec précontrôle ajoutée, données de production à vérifier avant application
- Motif : simplifier la gestion du catalogue et de la vente.

## Décision confirmée

- Les produits n'auront plus de variantes.
- Les marchés de vente et les prix distincts par marché seront supprimés.
- Les catégories restent le moyen d'organiser les produits.
- Chaque produit porte directement son prix de vente courant et peut porter un prix promotionnel facultatif.
- La devise unique est le XOF.
- Le stock est simplifié en une seule quantité par produit, sans journal de mouvements ni import d'inventaire par variante.
- Le prix promotionnel s'applique tant qu'il est renseigné; aucune date de début ou de fin n'est prévue.
- L'historique des commandes conserve les montants et informations instantanés enregistrés au moment de chaque commande.

## Règles restant à confirmer avant la migration

- Le traitement du stock, des prix et des promotions historiques lorsque plusieurs variantes d'un produit divergent.
- Le règlement ou l'expiration des paiements en attente avant migration.

## Conséquences d'implémentation

- Adapter les entités, API, administration, storefront, panier et checkout au prix porté par le produit.
- Retirer les entités, tables et routes de variantes, marchés, prix de marché, promotions planifiées, mouvements de stock et stock par variante.
- Garder une préquantité par produit et restaurer cette quantité si un paiement échoue ou expire.
- Conserver le système de catégories et les instantanés des lignes de commande.
- Convertir les données avec une nouvelle migration vers l'avant. Elle contrôle d'abord les variantes multiples, prix de marché divergents, promotions planifiées, réservations ou paiements en attente et interrompt sans suppression si elle rencontre un conflit.
- Sauvegarder la base et vérifier les données de production avant d'appliquer la migration; aucune table de production n'est supprimée par cette décision documentaire.
