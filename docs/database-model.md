# Modèle de données cible

**Périmètre : boutique complète.** Ce document décrit le modèle cible approuvé le 2026-12-14. La migration depuis le schéma historique est une migration vers l'avant; son précontrôle doit s'arrêter sans suppression si les données de production ne peuvent pas être converties sans perte. La migration n'a pas été appliquée à la base de production.

## Identité et accès

- `user_account` : UUID, email, mot de passe haché, état et dates de compte; tokens de récupération facultatifs.
- `user_role`, `permission`, `user_role_assignment`, `role_permission_assignment` : rôles dynamiques et permissions.
- `address` : adresses client réutilisables.
- `refresh_token` : empreintes de tokens renouvelables; jamais le token brut.

## Catalogue et stock

- `category` et `category_translation` organisent les produits; `product_category` relie les produits aux catégories.
- `product` porte directement son prix courant en unité mineure XOF, son prix promotionnel facultatif en XOF et `stock_quantity` (quantité entière non négative).
- `product_translation`, `product_image`, `product_image_translation` contiennent les traductions et médias du catalogue.
- Pas de variantes, marchés, prix par marché, réservations de stock séparées ni journal de mouvements dans le modèle cible.
- Un prix courant absent signifie que le produit n'est pas achetable. Le prix promotionnel, lorsqu'il est renseigné, s'applique sans période planifiée; il doit être inférieur au prix courant.

## Vente

- `shopping_cart`, `cart_item` : panier client ou invité et lignes référencées directement par produit avec quantité; aucun marché ni identifiant de variante.
- `customer_order`, `order_item`, `order_address`, `order_status_history` : commande et instantanés historiques indépendants du catalogue courant. Les anciens champs d'options/SKU peuvent rester dans l'instantané pour préserver les commandes historiques.
- `payment` : fournisseur, référence, état et montants vérifiés côté serveur; aucune donnée brute de carte.
- `shipment` : méthode, statut et informations de suivi.
- `coupon`, `coupon_translation`, `coupon_redemption` : règles de remise et utilisation. Les coupons ne se cumulent pas avec le prix promotionnel d'un produit.
- `wishlist`, `wishlist_item`, `product_review` : favoris et avis.

## Contenu et communication

- `cms_page`, `cms_page_translation`, `faq_item`, `faq_translation`, `campaign_banner`, `campaign_banner_translation` : contenus localisables.
- `newsletter_subscriber` : consentement, confirmation, langue et désinscription.
- `contact_message` : demandes entrantes et état de traitement.
- `site_setting` : paramètres structurés; secrets fournisseur séparés ou chiffrés côté serveur et jamais sérialisés dans les réponses API.

## Règles communes

- Les ressources exposées utilisent des UUID; les produits exposent également leur slug API.
- Les montants sont des entiers en unités mineures et la devise commerciale du catalogue est XOF.
- Les traductions éditoriales sont séparées, locale limitée à `en`/`fr` avec contrainte d'unicité par ressource et locale.
- Les commandes conservent les instantanés nécessaires à l'historique; les changements au catalogue ne réécrivent pas les achats passés.
- Les évolutions persistées passent par une migration Doctrine versionnée. La migration de retrait des anciennes tables doit précontrôler variantes multiples, prix divergents, promotions planifiées et paiements/réservations en attente, et refuser la conversion avec un rapport explicite en cas de conflit.

## Historique

Les migrations antérieures ont créé les anciennes structures de variantes, marchés et inventaire. Elles restent dans l'historique Doctrine; la migration de 2026-12-14 les retire après précontrôle et conversion des données compatibles. Les compteurs de migration et les données de production doivent être vérifiés sur le serveur avant toute application.
