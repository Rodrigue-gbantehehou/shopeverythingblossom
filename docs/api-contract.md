# Contrat API actuel

Ce document décrit les routes effectivement enregistrées dans le backend au 2026-12-02. La spécification OpenAPI générée à `/api/doc.json` reste la référence machine. Les flux non listés ci-dessous font partie de la cible produit, mais ne sont pas encore implémentés.

## Conventions communes

- Préfixe métier : `/api/v1`.
- Les réponses suivent `{ "data": ..., "meta": ..., "errors": [] }` ; les erreurs suivent le même enveloppe avec `data: null` et des erreurs non sensibles.
- Les ressources et références exposées utilisent des UUID ; le produit fournit également son slug API.
- Les listes prennent `page` (défaut `1`) et `size` (taille maximale `100`) et renvoient `meta.pagination` avec page, taille, total d'éléments et nombre de pages.
- La langue explicite est transmise avec `?lang=en` ou `?lang=fr`. Si elle est absente ou invalide, l'API négocie `Accept-Language`, avec anglais par défaut. La réponse indique la langue choisie dans `Content-Language` ; `contentLocale` sur les données localisées indique la langue de la traduction utilisée après repli.

## Routes actuellement disponibles

| Méthode | Route | Accès | Fonction |
| --- | --- | --- | --- |
| `GET` | `/api/v1/health` | public | État de l'API |
| `POST` | `/api/v1/auth/login` | public | Connexion JSON par email et mot de passe ; access token et token CSRF dans la réponse, refresh token en cookie HttpOnly ; limite provisoire de 5 tentatives/minute par compte et adresse IP, réponse `429` avec `Retry-After` |
| `POST` | `/api/v1/auth/register?lang=en\|fr` | public | Corps `{email,password}` ; créer un compte sans rôle et envoyer un lien de vérification ; réponse générique `202`; 5 demandes/IP/heure |
| `POST` | `/api/v1/auth/verify-email/request?lang=en\|fr` | public | Corps `{email}` ; renvoyer un lien sans révéler si un compte non vérifié existe ; limites 5/IP/15 min et 3/adresse/15 min |
| `POST` | `/api/v1/auth/verify-email` | public | Corps `{token}` ; valider une fois un jeton stocké haché et valable une heure ; limite 10/IP/15 min |
| `POST` | `/api/v1/auth/forgot-password?lang=en\|fr` | public | Corps `{email}` ; demande de lien, réponse générique `202` sans révéler si le compte existe ; limites 5/IP/15 min et 3/adresse/15 min |
| `POST` | `/api/v1/auth/reset-password` | public | Corps `{token, password}` ; le jeton à usage unique dure 1 h ; limite 10/IP/15 min ; les sessions refresh sont révoquées |
| `GET` | `/api/v1/auth/csrf` | public | Émettre un token CSRF pour une session refresh active; répondre `204 No Content` et effacer un cookie obsolète si aucune session n'existe |
| `POST` | `/api/v1/auth/refresh` | refresh-cookie + `X-CSRF-Token` | Rotation du refresh token et émission d'un nouvel access token |
| `POST` | `/api/v1/auth/logout` | refresh-cookie + `X-CSRF-Token` | Révoquer la famille du refresh token et supprimer le cookie |
| `GET` | `/api/v1/products` | public | Liste paginée des produits actifs ; filtres combinables `market=<UUID>`, `q` (nom localisé, marque, slug ou code-barres, 120 caractères max), `category=<UUID>`, `brand` (correspondance exacte insensible à la casse, 180 caractères max), `inStock=true|false`. La réponse inclut `meta.facets.brands` pour le filtre de marque ; les métadonnées de pagination reflètent les filtres. Valeurs invalides : `400`. |
| `GET` | `/api/v1/products/{id}` | public | Détail par UUID ; accepte également `market=<UUID>` |
| `GET` | `/api/v1/products/{productId}/reviews?page=1&size=20` | public | Lister les avis approuvés du produit actif, sans identité d’auteur ; les avis en attente ou rejetés ne sont jamais exposés |
| `GET` | `/api/v1/markets` | public | Liste des marchés actifs (pays et devise), pays nommés selon `lang` |
| `GET` | `/api/v1/categories` | public | Liste paginée des catégories actives avec hiérarchie et `imagePath` média facultatif |
| `POST` | `/api/v1/contact/messages?lang=en|fr` | public, 5 demandes/heure/IP | Enregistrer un message Contact validé avec honeypot anti-spam ; réponse générique `202` |
| `GET` | `/api/v1/faqs?page=1&size=50&lang=en|fr` | public | Liste paginée des FAQ publiées, triées par position ; traduction demandée avec repli anglais, réponse vide si aucune question publiée |
| `POST` | `/api/v1/newsletter/subscriptions?lang=en\|fr` | public, 5 demandes/minute/IP | Enregistrer le consentement d'inscription ; réponse générique `202` pour ne pas révéler les e-mails déjà présents |
| `POST` | `/api/v1/newsletter/unsubscribe` | public, 10 demandes/heure/IP | Corps `{token}` ; appliquer la désinscription via un lien HMAC révocable ; réponse générique `202`, y compris pour un jeton inconnu ou déjà utilisé |
| `GET` | `/api/v1/account/addresses` | JWT | Liste paginée des adresses du compte courant |
| `GET` | `/api/v1/account/profile` | JWT | Lire l’UUID, l’e-mail, l’état de vérification et la date de création du compte courant |
| `GET` | `/api/v1/account/permissions` | JWT | Lister les codes permission actifs hérités des rôles actifs du compte courant, sans exposer les rôles ni d’autres données de compte |
| `PATCH` | `/api/v1/account/password` | JWT | Corps `{currentPassword,newPassword}` ; changer le mot de passe après vérification de l’ancien et révoquer toutes les sessions refresh |
| `POST` | `/api/v1/account/addresses` | JWT | Créer une adresse et définir au besoin ses usages par défaut |
| `GET` | `/api/v1/account/addresses/{id}` | JWT | Lire une adresse appartenant au compte courant |
| `PUT` | `/api/v1/account/addresses/{id}` | JWT | Remplacer une adresse appartenant au compte courant |
| `DELETE` | `/api/v1/account/addresses/{id}` | JWT | Supprimer une adresse appartenant au compte courant |
| `GET` | `/api/v1/account/orders?page=1&size=20` | JWT | Lister les commandes du compte courant avec pagination, montants, instantanés de lignes et état des expéditions |
| `GET` | `/api/v1/account/orders/{id}` | JWT | Lire le détail d'une commande appartenant au compte courant ; une commande absente ou appartenant à un autre compte renvoie `404` |
| `GET` | `/api/v1/admin/permissions` | permission `permissions.read` | Lister les permissions par module/action |
| `POST` | `/api/v1/admin/permissions` | permission `permissions.manage` | Créer une permission configurable |
| `PUT` | `/api/v1/admin/permissions/{id}` | permission `permissions.manage` | Modifier son libellé ou l'activer/désactiver |
| `GET` | `/api/v1/admin/roles` | permission `roles.read` | Lister les rôles et leurs permissions |
| `GET` | `/api/v1/admin/roles/{id}` | permission `roles.read` | Lire un rôle |
| `POST` | `/api/v1/admin/roles` | permission `roles.manage` | Créer un rôle librement nommé |
| `PUT` | `/api/v1/admin/roles/{id}` | permission `roles.manage` | Modifier le nom, l'état et les permissions du rôle |
| `PUT` | `/api/v1/admin/users/{id}/roles` | permission `users.assign_roles` | Remplacer les rôles affectés à un compte |
| `GET` | `/api/v1/admin/categories` | permission `catalog.read` | Lister toutes les catégories et traductions, actives ou non |
| `POST` | `/api/v1/admin/categories` | permission `catalog.manage` | Créer une catégorie, associer une image média facultative et fournir ses traductions |
| `GET` | `/api/v1/admin/categories/{id}` | permission `catalog.read` | Lire une catégorie par UUID |
| `PUT` | `/api/v1/admin/categories/{id}` | permission `catalog.manage` | Remplacer slug, état, parent, `imagePath` média facultatif et traductions |
| `GET` | `/api/v1/admin/products` | permission `catalog.read` | Lister les produits actifs ou non avec catégories, variantes, stock et `coverImagePath` pour leur tableau d'administration |
| `GET` | `/api/v1/admin/coupons` | permission `coupons.read` | Lister les coupons et leur compteur d'utilisation |
| `POST` | `/api/v1/admin/coupons` | permission `coupons.manage` | Créer un coupon (pourcentage ou montant fixe) |
| `GET` | `/api/v1/admin/coupons/{id}` | permission `coupons.read` | Lire un coupon par UUID |
| `PUT` | `/api/v1/admin/coupons/{id}` | permission `coupons.manage` | Remplacer les paramètres et traductions d'un coupon |
| `POST` | `/api/v1/admin/products` | permission `catalog.manage` | Créer un produit avec anglais requis, français facultatif, catégories et éventuellement `imagePath` d'une image média déjà téléversée |
| `GET` | `/api/v1/admin/products/{id}` | permission `catalog.read` | Lire un produit, ses traductions, catégories et variantes |
| `PUT` | `/api/v1/admin/products/{id}` | permission `catalog.manage` | Modifier le produit et éventuellement remplacer ou retirer son image principale gérée via `imagePath` / `removeImage` |
| `POST` | `/api/v1/admin/products/{productId}/variants` | permission `catalog.manage` | Créer une variante avec SKU, options, prix et devise ; stock initial à zéro ; `allowBackorder` facultatif et `false` par défaut |
| `PUT` | `/api/v1/admin/variants/{id}` | permission `catalog.manage` | Modifier SKU, options, prix, devise, état ou `allowBackorder` d'une variante |
| `GET` | `/api/v1/admin/promotions?page=1&size=50` | permission `catalog.read` | Lister les promotions programmées par variante |
| `POST` | `/api/v1/admin/promotions` | permission `catalog.manage` | Créer une promotion `percent` ou `fixed` pour une variante, avec dates ISO 8601 portant un fuseau |
| `GET` | `/api/v1/admin/promotions/{id}` | permission `catalog.read` | Lire une promotion programmée |
| `PUT` | `/api/v1/admin/promotions/{id}` | permission `catalog.manage` | Remplacer la variante, la réduction, les dates et l'état d'une promotion |
| `POST` | `/api/v1/admin/variants/{id}/inventory-adjustments` | permission `catalog.manage` | Ajuster le stock disponible et journaliser le mouvement |
| `GET` | `/api/v1/cart` | JWT ou cookie invité | Lire le panier courant et créer un panier si nécessaire |
| `GET` | `/api/v1/cart/checkout-quote` | JWT ou cookie invité | Lire sans mutation le panier courant et les bloqueurs checkout; ne crée pas de panier, commande ou paiement |
| `POST` | `/api/v1/payment-webhooks/{provider}` | webhook fournisseur | Vérifier signature et transaction via l'adaptateur serveur, appliquer l'état de paiement de manière idempotente; aucun retour navigateur ne peut confirmer le paiement |
| `POST` | `/api/v1/cart/items` | JWT ou cookie invité | Ajouter une variante au panier ; quantité et stock revérifiés côté serveur |
| `PUT` | `/api/v1/cart/items/{variantId}` | JWT ou cookie invité | Définir la quantité d'une variante déjà présente |
| `DELETE` | `/api/v1/cart/items/{variantId}` | JWT ou cookie invité | Retirer une variante du panier |
| `POST` | `/api/v1/cart/coupon` | JWT ou cookie invité | Valider et appliquer un coupon au panier courant, uniquement aux lignes sans promotion ; corps `{code}` ; erreur `422 coupon_no_eligible_items` si aucune ligne au prix normal n'est éligible |
| `DELETE` | `/api/v1/cart/coupon` | JWT ou cookie invité | Retirer le coupon du panier |
| `GET` | `/api/v1/admin/markets` | permission `catalog.read` | Lister les marchés configurés |
| `GET` | `/api/v1/admin/commerce-settings?lang=en\|fr` | permission `commerce_settings.read` | Lire paramètres checkout/livraison/politiques, marchés disponibles et métadonnées des adaptateurs; les secrets sont uniquement représentés par des indicateurs de configuration |
| `PUT` | `/api/v1/admin/commerce-settings` | permission `commerce_settings.manage` | Enregistrer les paramètres commerciaux et saisir/faire tourner les credentials de fournisseurs (write-only); les secrets sont chiffrés en base et ne sont jamais renvoyés |
| `GET` | `/api/v1/admin/markets/options` | permission `catalog.read` | Obtenir les listes localisées de pays et devises disponibles dans ICU/Intl |
| `POST` | `/api/v1/admin/markets` | permission `catalog.manage` | Créer un marché avec code pays, devise et état actif |
| `PUT` | `/api/v1/admin/markets/{marketId}` | permission `catalog.manage` | Modifier un marché ; pays/devise protégés tant que des tarifs existent |
| `GET` | `/api/v1/admin/markets/{marketId}/prices` | permission `catalog.read` | Lister les prix configurés dans ce marché |
| `PUT` | `/api/v1/admin/markets/{marketId}/variants/{variantId}/price` | permission `catalog.manage` | Définir ou remplacer un prix explicite |
| `DELETE` | `/api/v1/admin/markets/{marketId}/variants/{variantId}/price` | permission `catalog.manage` | Retirer un prix de variante |
| `GET` | `/api/v1/admin/pages?page=1&size=50` | permission `content.read` | Lister les pages CMS et traductions avec pagination (`size` maximum : 100) |
| `POST` | `/api/v1/admin/pages` | permission `content.manage` | Créer une page non publiée (anglais requis), possibilité de la publier |
| `PUT` | `/api/v1/admin/pages/{id}` | permission `content.manage` | Remplacer les traductions et l'état de publication d'une page |
| `GET` | `/api/v1/admin/faqs` | permission `content.read` | Lister les questions FAQ et traductions |
| `POST` | `/api/v1/admin/faqs` | permission `content.manage` | Créer une question FAQ (anglais requis), non publiée par défaut |
| `PUT` | `/api/v1/admin/faqs/{id}` | permission `content.manage` | Remplacer traductions, position et visibilité d'une question |
| `GET` | `/api/v1/admin/customers` | permission `customers.read` | Lister les comptes clients (page, size), avec email, actif, vérification et date de création |
| `GET` | `/api/v1/admin/customers/{id}` | permission `customers.read` | Lire un compte client par UUID |
| `GET` | `/api/v1/admin/customers/{id}/orders` | permission `orders.read` | Lister, avec pagination, les commandes rattachées à ce client ; pour les lignes d'une commande, utiliser le détail admin des commandes |
| `PUT` | `/api/v1/admin/customers/{id}` | permission `customers.manage` | Activer/désactiver un compte avec `{active:boolean}` ; n'affecte ni mot de passe ni jetons |
| `GET` | `/api/v1/admin/products/{productId}/images` | permission `catalog.read` | Lister les images et métadonnées d'un produit |
| `POST` | `/api/v1/admin/products/{productId}/images` | permission `catalog.manage` | Associer une image locale déjà téléversée, avec ordre, couverture, attribution/licence et textes alternatifs anglais/français |
| `PUT` | `/api/v1/admin/product-images/{id}` | permission `catalog.manage` | Remplacer les métadonnées d'une image ; le chemin doit référencer un fichier `/media/` local existant |
| `DELETE` | `/api/v1/admin/product-images/{id}` | permission `catalog.manage` | Retirer l'association image-produit sans supprimer le fichier média |
| `GET` | `/api/v1/admin/orders` | permission `orders.read` | Lister les commandes avec pagination et montants, sans e-mail ni adresses |
| `GET` | `/api/v1/admin/orders/{id}` | permission `orders.read` | Lire une commande et ses instantanés de lignes, sans adresses ni e-mail |
| `GET` | `/api/v1/admin/dashboard` | permission `dashboard.read` | Agrégats commandes par statut, ventes par devise (unités mineures), nombre de comptes, produits les plus vendus et variantes sans quantité disponible |
| `GET` | `/api/v1/admin/newsletter/subscribers` | permission `newsletter.read` | Lister les inscriptions et leur consentement/désinscription sans exposer de jeton de désinscription |
| `GET` | `/api/v1/admin/newsletter/campaigns?page=1&size=50` | permission `newsletter.read` | Lister les brouillons de campagnes localisés (anglais requis, français facultatif) |
| `POST` | `/api/v1/admin/newsletter/campaigns` | permission `newsletter.manage` | Créer un brouillon de campagne ; aucun envoi n'est disponible |
| `PUT` | `/api/v1/admin/newsletter/campaigns/{id}` | permission `newsletter.manage` | Modifier le nom et le contenu localisé d'un brouillon |
| `GET` | `/api/v1/admin/newsletter/campaigns/{id}/preview` | permission `newsletter.read` | Prévisualiser `eligibleRecipients` et `eligibleByLocale` pour les abonnés confirmés et non désinscrits ; aucune adresse n'est retournée et aucun courriel n'est envoyé |
| `GET` | `/api/v1/admin/contact-messages` | permission `contact.read` | Lister les messages de contact soumis, paginés |
| `PUT` | `/api/v1/admin/contact-messages/{id}` | permission `contact.manage` | Modifier le statut de suivi du message (`new`, `read`, `closed`) |
| `GET` | `/api/v1/admin/reviews` | permission `reviews.read` | Lister les avis soumis et leur état, paginés |
| `PUT` | `/api/v1/admin/reviews/{id}` | permission `reviews.manage` | Modérer un avis (`pending`, `approved`, `rejected`) |
| `GET` | `/api/v1/admin/orders/{orderId}/shipments` | permission `orders.read` | Lister les expéditions d'une commande |
| `POST` | `/api/v1/admin/orders/{orderId}/shipments` | permission `orders.manage` | Enregistrer une expédition avec méthode, coût et devise fournis par l'opérateur |
| `PUT` | `/api/v1/admin/shipments/{id}` | permission `orders.manage` | Mettre à jour les données de suivi et faire progresser l'expédition de `pending` à `shipped`, puis `delivered` |
| `GET` | `/api/v1/admin/media` | permission `media.read` | Lister les images chargées dans le stockage local |
| `POST` | `/api/v1/admin/media` | permission `media.manage` | Charger un multipart `file` (JPEG/PNG/WebP, maximum 5 Mio), nom serveur aléatoire, retourne `path` |
| `DELETE` | `/api/v1/admin/media/{name}` | permission `media.manage` | Supprimer une image non référencée par un produit, une bannière ou une catégorie |
| `GET` | `/api/v1/admin/banners` | permission `content.read` | Lister les bannières et traductions |
| `POST` | `/api/v1/admin/banners` | permission `content.manage` | Créer une bannière avec chemins `/media/` issus du service d'upload et contenu anglais requis |
| `PUT` | `/api/v1/admin/banners/{id}` | permission `content.manage` | Remplacer image, programmation, état et traductions |
| `DELETE` | `/api/v1/admin/banners/{id}` | permission `content.manage` | Supprimer une bannière |
| `GET` | `/api/v1/content/pages/{key}` | public | Lire une page CMS publiée dans la langue demandée (`lang=en|fr`), repli anglais si traduction absente ; page non publiée ou inconnue renvoie `404` |

Les routes de panier acceptent `market=<UUID>` et enregistrent ce choix sur le panier. Changer de marché avec des articles retourne `409 cart_market_mismatch`. Sans marché choisi, les prix de référence existants restent utilisés. Aucun taux de change n'est appliqué.

Le panier peut retenir un code à la fois. `GET /api/v1/cart` renvoie `coupon` (ou `null`) et `totalsByCurrency` comprend `subtotalMinor`, `discountMinor` et `totalMinor`. Les types techniques pris en charge pour l'aperçu sont `percent` (entier 1–100) et `fixed` (montant en unité mineure avec devise obligatoire) ; le montant fixe est plafonné au sous-total et appliqué uniquement à la devise correspondante. La remise en pourcentage est arrondie à l'unité mineure inférieure. Les variantes `allowBackorder: true` peuvent être conservées au panier même si leur stock physique est inférieur à la quantité demandée ; l'API marque ces lignes `backorder: true` et ne modifie ni ne réserve le stock physique. Cette tolérance ne vaut pas commande et ne confirme aucun délai. `GET /api/v1/cart/checkout-quote` expose ce même instantané côté checkout et les bloqueurs de configuration ; il ne crée ni commande ni paiement. Son total reste un sous-total panier après remise : le payable final demeure `null` tant que le tarif de livraison, les marchés permis et les intégrations de paiement vérifiées côté serveur ne sont pas configurés. Le panier doit être revalidé transactionnellement au futur endpoint de commande. Il n'existe pas encore de rédemption ni d'incrément de compteur d'usage. La non-cumulabilité entre promotions produit et coupons, avec coupon limité aux lignes sans promotion, est approuvée et documentée dans la section « Promotions et coupons » ci-dessous ; les exclusions restantes, l'éligibilité premier achat et la durée de l'offre newsletter restent à définir ; les codes promotionnels ne sont donc pas encore envoyés par courriel.
| `GET` | `/api/doc.json` | public | Contrat OpenAPI JSON |

Pour créer un compte super administrateur local, lancer `cd api` puis `php bin/console app:security:create-super-admin`. La commande est interactive, demande un mot de passe d'au moins 14 caractères pour un nouveau compte, et associe le rôle `super_admin` avec les permissions couvrant les modules d'administration actuels, dont `dashboard.read`. Si l'adresse existe déjà, elle promeut ce compte sans changer son mot de passe. Le bootstrap générique `app:security:bootstrap-admin` reste disponible pour créer le premier compte avec un rôle et des permissions choisis; sélectionner `dashboard.read` pour afficher le dashboard.

Après connexion, le client garde `accessToken` et `csrfToken` en mémoire et envoie le cookie automatiquement via `credentials: include`. Après un rechargement, il peut récupérer un nouveau `csrfToken` avec `GET /api/v1/auth/csrf` (également avec `credentials: include`). Si aucun cookie de session valide n'est présent, l'API répond `204 No Content` et efface tout cookie obsolète; le frontend conserve alors l'état déconnecté sans déclencher de requête de rafraîchissement vouée à échouer. Il envoie le token dans `X-CSRF-Token` sur `refresh` et `logout`. Les réponses d'authentification sont marquées `Cache-Control: no-store`.

Les produits exposent la marque, le code-barres GTIN, le format du paquet et les informations de provenance du jeu source lorsqu'elles existent. Chaque image peut exposer son attribution, sa fiche source et sa licence afin que le frontend présente les crédits requis. Les produits importés depuis Open Beauty Facts sont aussi disponibles dans le fichier machine-readable `/open-data/open-beauty-facts-catalog.json` sous ODbL 1.0 ; les images sont identifiées individuellement sous CC BY-SA 3.0.

Les produits exposent `pricesFrom`, indexé par code de devise, car aucune devise commerciale unique n'a encore été confirmée. Chaque variante expose son prix en unités monétaires mineures et sa disponibilité observée. Le serveur devra recalculer prix et stock lors des futurs flux panier et commande. Un produit sans variante n'a pas d'offre tarifée : le frontend affiche le prix et la disponibilité comme « à confirmer » et désactive l'ajout au panier.

Les adresses sont toujours filtrées par l'identifiant du compte authentifié ; un UUID valide appartenant à un autre compte est traité comme introuvable. Une seule adresse de chaque compte peut être marquée par défaut pour la livraison et une pour la facturation ; les modifications sont sérialisées en base par verrouillage du compte. Les données d'adresse ne sont pas mises en cache.

Le panier invité est identifié par un cookie de capacité aléatoire `HttpOnly`, `Secure`, `SameSite=Lax` ; seule son empreinte SHA-256 est stockée. Après authentification, le panier invité est rattaché au compte ou fusionné avec son panier existant. Le panier n'est pas une réservation de stock : chaque réponse reflète le stock observé, et la commande devra le revalider sous transaction. `totalsByCurrency` sépare les sous-totaux lorsqu'un panier contient des variantes en devises différentes. Le frontend doit envoyer les cookies avec `credentials: include`.

La consultation des commandes filtre chaque requête par l'utilisateur JWT courant avant de lire les lignes ou expéditions. Les réponses ne contiennent ni e-mail de commande ni adresses. Les UUID absents et ceux d'un autre client partagent la même réponse `404`.

Chaque ligne panier contient aussi la liste `product.images` issue des images et de leurs textes alternatifs du catalogue, afin que le tiroir et la page panier utilisent les mêmes visuels que les fiches produit.

La wishlist présente dans le frontend est limitée au navigateur : elle conserve les UUID des produits choisis puis recharge chaque produit par l'API publique. Aucune route de wishlist ni synchronisation entre appareils/comptes n'est disponible côté backend.

Les codes permission requis par les routes d'administration sont vérifiés par le voter serveur. Les administrateurs peuvent créer librement les rôles et permissions, affecter les permissions aux rôles et remplacer les rôles d'un compte. Les codes permissions de contrôle de ces routes sont `dashboard.read`, `roles.read`, `roles.manage`, `permissions.read`, `permissions.manage` et `users.assign_roles`.

Les routes d'administration des catégories utilisent les permissions dynamiques `catalog.read` et `catalog.manage`. Une catégorie doit contenir une traduction anglaise ; la traduction française est facultative et les champs de traduction sont remplacés en bloc au `PUT`. Son `imagePath` facultatif doit référencer un média local existant sous `/media/`, chargé par l'API média. La suppression d'un média référencé par une catégorie est refusée. Les catégories ne sont pas supprimées par cette API : leur champ `active` permet de les désactiver sans effacer l'historique ni les références produits. Le parent doit être un UUID existant et ne peut pas être la catégorie elle-même ni l'un de ses descendants. La hiérarchie est implémentée dans le schéma et les routes, mais sa décision métier reste proposée et attend encore la validation du propriétaire.

L'administration des produits utilise également `catalog.read` et `catalog.manage`. Les produits ont un UUID attribué par l'API et un slug fourni par l'administrateur ; l'API refuse les doublons. Toute ressource produit nécessite une traduction anglaise ; les traductions française et les références à des catégories actives sont facultatives. Le `PUT` remplace les catégories et traductions, sans toucher aux variantes ni à leur stock. Les variantes sont gérées par des endpoints distincts ; chaque SKU doit être unique. Une variante commence avec un stock nul. Les changements de quantité sont des ajustements signés et chaque ajustement est conservé dans `inventory_movement`, sous transaction et verrouillage pessimiste ; le stock ne peut descendre sous la quantité réservée. Pour reprendre l'inventaire physique en production, la commande CLI `app:inventory:sync-stock` exporte un CSV des variantes actives (`--export-template=PATH`) puis compare les colonnes `sku,target_on_hand`. L'import est une simulation par défaut ; `--apply --reference="inventaire-AAAA-MM-JJ"` applique les quantités absolues en une seule transaction et journalise uniquement les écarts comme corrections. Les lignes sans cible restent ignorées. La commande ne crée aucun produit ni SKU et refuse les références inconnues, les doublons et les cibles sous le stock réservé. Les images ne sont pas modifiables via ces routes : aucune interface d'upload ni stockage média n'est encore configuré, et une URL arbitraire n'est donc pas acceptée comme image.

La connexion utilise le throttling natif Symfony RateLimiter : cinq tentatives par minute pour une identité depuis une adresse IP, avec aussi une limite globale par IP cinq fois supérieure. L'inscription newsletter est limitée à cinq demandes par minute et par IP, avec `429 rate_limit_exceeded` et `Retry-After`. Le seuil newsletter est une protection initiale à réévaluer à partir de l'usage réel.

L'inscription newsletter enregistre l'adresse normalisée, la langue et l'heure du consentement dans `newsletter_subscriber`. Une demande répétée reçoit la même réponse que la création d'un nouvel abonnement ; un abonnement désinscrit est réactivé avec un nouveau consentement. La route ne renvoie jamais l'adresse. Le lien de désinscription signé est raccordé. Les campagnes peuvent être enregistrées comme brouillons traduits en/fr et l'aperçu ne compte que les abonnés confirmés et non désinscrits, sans révéler leurs adresses. Aucun endpoint d'envoi n'existe : les campagnes et le code de réduction restent bloqués jusqu'à validation des règles de coupon et au raccordement du checkout, des conditions de confidentialité et de la configuration de délivrabilité.

Le lien de désinscription utilise un jeton HMAC avec l'identifiant de l'abonné et un secret de version révocable. Le jeton est placé dans le fragment URL, retiré par le frontend, puis soumis au backend en POST après une confirmation explicite; la page ne se désabonne pas automatiquement à l'ouverture, afin que les scanners d'e-mail ne déclenchent pas l'action. La version du secret est tournée à chaque désinscription et réinscription. Le lien peut être généré par `NewsletterUnsubscribeService` pour un futur courriel.

L'inscription de compte renvoie un état générique, n'attribue aucun rôle et exige la vérification de l'adresse avant la connexion. Les jetons d'e-mail sont aléatoires, à usage unique, stockés sous forme SHA-256 et expirent après une heure. Les comptes préexistants ont été marqués vérifiés lors de la migration pour préserver leur accès. L'inscription, le renvoi et la confirmation sont limités par adresse IP (et par empreinte d'adresse pour les renvois). Les courriels de vérification sont envoyés en anglais ou français avec texte HTML et texte brut.

L'administration peut enregistrer des expéditions à partir des valeurs de méthode, coût et devise saisies par l'opérateur. Les transitions autorisées sont `pending` → `shipped` → `delivered`; chaque transition réelle vers `shipped` ou `delivered` déclenche un e-mail factuel bilingue, sans estimation de délai ni lien de suivi inventé. `customer_order.locale` détermine la langue et vaut `en` par défaut; le checkout devra y enregistrer la langue choisie par le client. Les routes de consultation client ne montrent que ses commandes, lignes et suivis, sans adresse ni e-mail; une commande absente et une commande d'un autre client partagent la même réponse `404`. Les migrations des jetons de vérification, du jeton de désinscription et de la langue de commande sont appliquées à la base locale.

## Périmètre restant

Le checkout et les paramètres commerciaux sont contrôlés par le propriétaire dans l'administration : `GET/PUT /api/v1/admin/commerce-settings` exige `commerce_settings.read/manage`. Les réglages couvrent l'ouverture du checkout, des méthodes de livraison tarifées et rattachées aux marchés/devise existants, les textes d'annulation/remboursement et les fournisseurs enregistrés par adaptateurs. Les champs secrets sont write-only, chiffrés avec AES-256-GCM en base, et nécessitent `COMMERCE_SETTINGS_ENCRYPTION_KEY` configurée uniquement côté serveur. Une migration ajoute les permissions à une base déjà installée et les affecte au rôle intégré `super_admin`; les autres rôles les reçoivent explicitement via l'administration. `POST /api/v1/payment-webhooks/{provider}` et son traitement idempotent sont en place : l'adaptateur doit authentifier le webhook et vérifier la transaction côté fournisseur (référence, commande, montant et devise) avant qu'un statut de paiement soit appliqué; l'ID d'événement est persisté avec une contrainte unique et la mise à jour est transactionnelle. Flutterwave et Kkiapay sont présents comme définitions configurables, mais aucun adaptateur transactionnel vérifié n'est encore implémenté; leurs webhooks répondent donc `503` jusqu'à cette intégration. `GET /api/v1/checkout/availability` et le devis panier restent `available: false`; la création de commande et l'initiation de paiement ne sont pas encore livrées. Aucun statut `paid` n'est déterminé par le frontend ou un retour navigateur.

`GET /api/v1/cart/checkout-quote` fournit un aperçu de préparation strictement en lecture seule du panier courant (invité ou authentifié), sans création de panier, commande ni paiement. Il expose le panier localisé, les totaux observés séparément par devise, la disponibilité observée de chaque ligne et les bloqueurs. Les frais de livraison et le payable final restent `null`. Cet aperçu ne réserve pas le stock et ne garantit ni le prix ni la disponibilité au moment d'une commande future.

Le checkout et la création de commandes restent désactivés. Les paramètres commerciaux sont configurables par le propriétaire, mais aucun adaptateur de paiement transactionnel, webhook ni workflow de commande n'est encore actif. L'administration permet de lire les commandes et expéditions, gérer les comptes clients et consulter leurs commandes, administrer les médias/images produits, les pages/FAQ/bannières, les coupons, les abonnés newsletter et brouillons de campagnes, les contacts, les avis et les permissions. Les avis approuvés seulement sont exposés sur l'API publique sans identité d'auteur. L'API catalogue permet de rechercher par nom localisé, marque, slug ou code-barres et de filtrer par catégorie, marque exacte et disponibilité observée ; la boutique transmet ces filtres à l'API et conserve les critères dans la pagination. L'aperçu de campagne newsletter ne retourne que les nombres d'abonnés confirmés et non désinscrits ; aucun envoi de campagne n'est implémenté. L'émission/rédemption du coupon à la commande reste à construire. Aucun statut de commande payée n'est modifiable depuis le navigateur; la confirmation ne sera ajoutée qu'avec vérification serveur, réception webhook authentifiée et traitement idempotent. Le remboursement manuel confirmé reste une opération de l'administrateur; l'enregistrement interne ne vaudra pas preuve d'exécution chez le fournisseur. La récupération et la vérification du compte utilisent des jetons aléatoires dont seule l'empreinte SHA-256 est stockée ; ils expirent après une heure et ne sont utilisables qu'une fois. Le transport prend `MAILER_DSN`, `MAILER_FROM_ADDRESS`, `MAILER_FROM_NAME` et `APP_FRONTEND_URL` depuis l'environnement. Les parcours présents n'ont pas tous été validés de bout en bout ; les entités de données seules ne signifient pas que les fonctions métier sont terminées.

## Promotions et coupons — règle mise à jour du 2026-12-03

Les promotions de prix visent une variante précise. Le catalogue renvoie pour chaque variante un `regularPrice`, le `price` effectif et `promotion` si une remise active s'applique. Le prix fixe de promotion est un montant de réduction plafonné au prix régulier et ne s'applique que dans sa devise ; les promotions en pourcentage fonctionnent avec le prix configuré du marché. L'aperçu `pricesFrom` conserve le prix promo minimal ainsi que `regularAmountMinor` et la promotion correspondante.

Les périodes sont transmises avec un fuseau ISO 8601, persistées en UTC, et suivent l'intervalle `[startsAt, endsAt)` ; l'interface admin saisit les heures d'`Africa/Porto-Novo`. Une variante ne peut pas avoir de périodes actives qui se chevauchent.

Un coupon ne se cumule pas avec une promotion produit : le coupon s'applique uniquement au sous-total des lignes sans promo. Le panier expose `regularUnitPrice`, `unitPrice` effectif et `promotion` par ligne, puis `promotionDiscountMinor` (économie déjà incluse au sous-total), `couponDiscountMinor` (déduction suivante), `discountMinor` (économie totale informative) et `totalMinor` (sous-total après coupon). Cette information est un aperçu ; aucune rédemption n'est enregistrée tant qu'une commande payée n'est pas possible.

L'admin gère les promotions par `GET/POST /api/v1/admin/promotions` et `GET/PUT /api/v1/admin/promotions/{id}`. Cette API n'active pas le checkout : la livraison, les marchés autorisés et la vérification réelle des paiements restent à configurer.
