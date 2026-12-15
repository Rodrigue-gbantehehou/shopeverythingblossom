# Catalogue produit sans variantes ni marchés

- Date : 2026-12-14
- Statut : approuvé par le propriétaire; le 2026-12-15, le propriétaire confirme que les variantes restantes peuvent être supprimées lors de la migration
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

## Traitement approuvé des anciennes variantes multiples (2026-12-15)

- Pour un produit ayant plusieurs variantes, ne pas choisir arbitrairement l'un de leurs prix ou stocks : le nouveau prix reste vide et le stock passe à zéro. Le propriétaire renseigne ensuite les valeurs du produit dans l'administration.
- Les lignes de panier de plusieurs variantes du même produit sont regroupées en une ligne produit et leurs quantités sont additionnées.
- Les instantanés des anciennes lignes de commande sont conservés; ils ne servent plus de variantes vendables.
- Les prix de marché divergents, promotions planifiées, réservations, paiements en attente et paniers checkout actifs restent des blocages de migration et doivent être résolus avant le DDL.

## Conséquences d'implémentation

- Adapter les entités, API, administration, storefront, panier et checkout au prix porté par le produit.
- Retirer les entités, tables et routes de variantes, marchés, prix de marché, promotions planifiées, mouvements de stock et stock par variante.
- Garder une préquantité par produit et restaurer cette quantité si un paiement échoue ou expire.
- Conserver le système de catégories et les instantanés des lignes de commande.
- Convertir les données avec une migration vers l'avant. Les produits avec plusieurs variantes sont autorisés selon le traitement approuvé ci-dessus; les conflits opérationnels encore ouverts sont contrôlés avant le DDL et interrompent la migration sans modification de schéma.
- Sauvegarder la base et vérifier les données de production avant d'appliquer la migration; aucune table de production n'est supprimée par cette décision documentaire.
