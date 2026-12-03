# Modèle de données cible

**Périmètre : boutique complète.** Les entités Doctrine du modèle ci-dessous sont présentes et leur mapping est reconnu. La migration initiale a été appliquée à la base MySQL locale.

## Identité et accès

- `user_account` : UUID, email, mot de passe haché, état, dates de création/validation, empreinte et date d’expiration facultatives du jeton de récupération.
- `user_role` : rôles dynamiques créés et gérés dans l'administration.
- `permission` : permission par module/action, administrable.
- `user_role_assignment` et `role_permission_assignment` : relations d'attribution.
- `address` : adresses client réutilisables.
- `refresh_token` : empreintes de tokens renouvelables, expiration, rotation, révocation et famille pour détecter le rejeu ; jamais le token brut.

## Catalogue et stock

- `category` (avec `parent_id` facultatif et `image_path` média facultatif pour une hiérarchie/illustration) et `category_translation` ; `product`, `product_translation`.
- `product_image`, `product_image_translation` : chemin média, texte alternatif traduit, attribution et licence de la photo.
- `product` inclut aussi, lorsque connus, la marque, le GTIN, le format du paquet et la source/licence des données catalogue.
- `product_variant` : SKU, options structurées, prix de référence en unité mineure et devise.
- `sales_market` : pays ISO 3166-1, devise ISO 4217 et activation ; un marché par pays.
- `product_variant_market_price` : prix explicite en unité mineure pour une paire variante/marché, unique par paire.
- `inventory_stock` : quantités disponibles/réservées par variante.
- `inventory_movement` : journal des ajustements et mouvements de stock.
- `product_category` : relation plusieurs-à-plusieurs.

## Vente

- `shopping_cart`, `cart_item` : panier client ou invité, expiration, marché de vente facultatif, coupon appliqué facultatif et lignes par variante.
- `customer_order`, `order_item`, `order_address`, `order_status_history` : commande et instantanés historiques, indépendants des futures modifications du catalogue et des adresses client.
- `payment` : prestataire, référence, statut et montants vérifiés côté serveur ; aucune donnée brute de carte.
- `shipment` : méthode, statut et informations de suivi, à intégrer après confirmation des arrangements de livraison.
- `coupon`, `coupon_translation`, `coupon_redemption` : règle de remise, contenu localisé et utilisation.
- `wishlist`, `wishlist_item` : favoris du client.
- `product_review` : note, texte, langue originale, modération et auteur éventuel.

## Contenu et communication

- `cms_page`, `cms_page_translation` : contenus de pages localisables.
- `faq_item`, `faq_translation` : questions et réponses localisées.
- `campaign_banner`, `campaign_banner_translation` : contenus de bannière.
- `newsletter_subscriber` : consentement, confirmation, langue et désinscription.
- `contact_message` : demandes entrantes et état de traitement.
- `site_setting` : paramètres commerciaux structurés et versionnés; les credentials fournisseur sont stockés séparément ou chiffrés par application avec une clé maîtresse uniquement côté serveur, et ne sont jamais sérialisés dans les réponses API.

## État d'implémentation (2026-11-28)

- 39 entités Doctrine sont actuellement reconnues, y compris les entités de contenu ainsi que les marchés et prix par marché.
- Doctrine valide les métadonnées de mapping ; les services et routes ne représentent pas encore l'implémentation complète de chaque domaine.
- La migration initiale est générée et appliquée dans la base MySQL locale ; la validation Doctrine confirme sa synchronisation avec les mappings.
- Les relations plusieurs-à-plusieurs créent aussi des tables physiques (`product_category`, attribution des rôles et permissions) même si elles ne sont pas des entités dédiées.
- La relation hiérarchique facultative entre catégories est déjà matérialisée ; sa validation métier reste proposée et doit être confirmée avant que le frontend ne s'appuie dessus.
- Les routes administratives permettent de gérer catégories et leurs images média locales, champs principaux des produits, variantes, prix et ajustements de stock journalisés.

## Règles communes

- Toutes les entités exposées publiquement utilisent des UUID ; les produits exposent aussi leur slug API.
- Tous les montants sont des entiers en unités monétaires mineures avec code ISO de devise ; aucune devise commerciale n'est supposée par ce modèle.
- Les traductions sont des tables relationnelles séparées pour les seuls contenus éditoriaux ; locale limitée à `en`/`fr` et contrainte unique par ressource + locale.
- Les champs transactionnels des commandes sont des instantanés ; supprimer/archiver un produit ne modifie pas l'historique d'achat.
- Les clés étrangères, contraintes d'unicité et index sont définis au fil des entités et migrations ; aucun SQL de schéma manuel.
- Les prestataires de paiement, livraison, devise d'exploitation, taux et règles commerciales restent configurables et à confirmer.
- Les marchés et leurs prix sont gérés via l'API. N'ajouter aucun pays commercial ou tarif par défaut dans le code ; les prix de référence historiques restent intacts.
