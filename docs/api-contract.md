# Contrat API actuel

Ce document décrit le contrat backend produit après la décision du 2026-12-14. La spécification OpenAPI générée à `/api/doc.json` reste la référence machine.

## Conventions communes

- Préfixe métier : `/api/v1`.
- Les requêtes cross-origin du checkout autorisent les en-têtes `Idempotency-Key` (création de paiement) et `X-Order-Access-Token` (lecture du statut de paiement), en plus des en-têtes d'authentification et de contenu.
- Les réponses suivent `{ "data": ..., "meta": ..., "errors": [] }` ; les erreurs suivent le même enveloppe avec `data: null` et des erreurs non sensibles. Le panier invité utilise un cookie `HttpOnly`, `SameSite=Lax`, limité à `/api/v1` ; `Secure` est obligatoire en production et suit HTTPS en développement local.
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
| `POST` | `/api/v1/auth/forgot-password?lang=en\|fr` | public | Corps `{email}` ; demande de lien, réponse générique `202` sans révéler si le compte existe ; `503 email_unavailable` pour toutes les adresses si l'envoi d'e-mails n'est pas configuré ; limites 5/IP/15 min et 3/adresse/15 min |
| `POST` | `/api/v1/auth/reset-password` | public | Corps `{token, password}` ; le jeton à usage unique dure 1 h ; limite 10/IP/15 min ; les sessions refresh sont révoquées |
| `GET` | `/api/v1/auth/csrf` | public | Émettre un token CSRF pour une session refresh active; répondre `204 No Content` et effacer un cookie obsolète si aucune session n'existe |
| `POST` | `/api/v1/auth/refresh` | refresh-cookie + `X-CSRF-Token` | Rotation du refresh token et émission d'un nouvel access token |
| `POST` | `/api/v1/auth/logout` | refresh-cookie + `X-CSRF-Token` | Révoquer la famille du refresh token et supprimer le cookie |
| `GET` | `/api/v1/products` | public | Liste paginée des produits actifs, avec les produits ayant un prix courant en premier ; chaque groupe conserve ensuite l’ordre du plus récent au plus ancien. Filtres combinables `q` (nom localisé ou marque, 120 caractères max), `category=<UUID>` (catégorie et sous-catégories), `brand` et `inStock=true|false`. Chaque produit expose `price` et `promotionPrice` en XOF, `stockQuantity`, `inStock`, ainsi que `seoTitle` et `seoDescription` localisés pour les métadonnées des fiches. Les références internes et code-barres ne sont pas renvoyés. Valeurs invalides : `400`. |
| `GET` | `/api/v1/products/{id}` | public | Détail public par UUID avec les données commerciales et photos destinées aux clients ; ni code-barres ni référence interne ne sont renvoyés |
| `GET` | `/api/v1/products/{productId}/reviews?page=1&size=20` | public | Lister les avis approuvés du produit actif, sans identité d’auteur ; les avis en attente ou rejetés ne sont jamais exposés |
| `POST` | `/api/v1/products/{productId}/reviews?lang=en\|fr` | client authentifié | Corps `{rating,title?,content}` ; note de 1 à 5, titre facultatif (180 caractères max), avis requis (5 000 caractères max). L’avis est enregistré en attente de modération ; la réponse privée `201` confirme la soumission sans publier l’avis. Aucun achat n’est vérifié. |
| `GET` | `/api/v1/categories` | public | Liste paginée des catégories actives avec hiérarchie et clé d’icône choisie dans le sélecteur |
| `POST` | `/api/v1/contact/messages?lang=en|fr` | public, 5 demandes/heure/IP | Enregistrer un message Contact validé avec honeypot anti-spam ; réponse générique `202` |
| `GET` | `/api/v1/faqs?page=1&size=50&lang=en|fr` | public | Liste paginée des FAQ publiées, triées par position ; traduction demandée avec repli anglais, réponse vide si aucune question publiée |
| `POST` | `/api/v1/newsletter/subscriptions?lang=en\|fr` | public, 5 demandes/minute/IP | Enregistrer le consentement d'inscription ; réponse générique `202` pour ne pas révéler les e-mails déjà présents |
| `POST` | `/api/v1/newsletter/unsubscribe` | public, 10 demandes/heure/IP | Corps `{token}` ; appliquer la désinscription via un lien HMAC révocable ; réponse générique `202`, y compris pour un jeton inconnu ou déjà utilisé |
| `GET` | `/api/v1/account/addresses` | JWT | Liste paginée des adresses du compte courant |
| `GET` | `/api/v1/account/profile` | JWT | Lire l’UUID, l’e-mail, une éventuelle nouvelle adresse en attente de vérification, l’état de vérification et la date de création du compte courant |
| `PATCH` | `/api/v1/account/profile?lang=en\|fr` | JWT | Corps `{email,currentPassword}` ; demander un changement d’e-mail après confirmation du mot de passe actuel. L’adresse active ne change qu’après vérification du lien envoyé à la nouvelle adresse ; 409 si l’adresse est déjà utilisée, 422 si le mot de passe est incorrect, 429 après 5 demandes/heure par compte et IP. |
| `GET` | `/api/v1/account/permissions` | JWT | Lister les codes permission actifs hérités des rôles actifs du compte courant, sans exposer les rôles ni d’autres données de compte |
| `PATCH` | `/api/v1/account/password` | JWT | Corps `{currentPassword,newPassword}` ; changer le mot de passe après vérification de l’ancien et révoquer toutes les sessions refresh |
| `POST` | `/api/v1/account/addresses` | JWT | Créer une adresse et définir au besoin ses usages par défaut |
| `GET` | `/api/v1/account/addresses/{id}` | JWT | Lire une adresse appartenant au compte courant |
| `PUT` | `/api/v1/account/addresses/{id}` | JWT | Remplacer une adresse appartenant au compte courant |
| `DELETE` | `/api/v1/account/addresses/{id}` | JWT | Supprimer une adresse appartenant au compte courant |
| `GET` | `/api/v1/account/orders?page=1&size=20` | JWT | Lister les commandes du compte courant avec pagination, montants, instantanés de lignes et état des expéditions |
| `GET` | `/api/v1/account/orders/{id}` | JWT | Lire le détail d'une commande appartenant au compte courant ; une commande absente ou appartenant à un autre compte renvoie `404` |
| `GET` | `/api/v1/account/orders/{id}/payment?lang=fr` | JWT | Devis pour payer à nouveau une commande non payée de moins de 24 heures : `order` (`totalMinor` précédent, `retryUntil`), `cart` et `checkout` recalculés, de même forme que le devis du panier |
| `POST` | `/api/v1/account/orders/{id}/payment?lang=fr` | JWT | Nouvel essai de paiement sur la même commande, avec `Idempotency-Key` et `{ feexPay: { channel, phone, bankCode, code }, expectedTotalMinor }` ; même réponse que `payment-intent` |
| `GET` | `/api/v1/admin/permissions` | permission `permissions.read` | Lister les permissions par module/action |
| `GET` | `/api/v1/admin/roles` | permission `roles.read` | Lister les rôles : nom, état, nombre de membres et niveau (`none`, `view`, `manage`) par rubrique |
| `GET` | `/api/v1/admin/roles/areas` | permission `roles.read` | Lister les rubriques, leurs niveaux et ceux que le compte courant peut donner |
| `GET` | `/api/v1/admin/roles/{id}` | permission `roles.read` | Lire un rôle, sa `version`, ses membres et leurs autres rôles |
| `POST` | `/api/v1/admin/roles` | permission `roles.manage` | Créer un rôle : `{ name, access: { rubrique: niveau } }` |
| `PUT` | `/api/v1/admin/roles/{id}` | permission `roles.manage` | Modifier un rôle : `{ name, active, access, version }` ; `409` si quelqu'un l'a modifié entre-temps |
| `POST` | `/api/v1/admin/roles/{id}/members` | permission `users.assign_roles` | Ajouter un compte existant : `{ email }` ; ses autres rôles sont conservés |
| `DELETE` | `/api/v1/admin/roles/{id}/members/{userId}` | permission `users.assign_roles` | Retirer ce rôle à un membre |
| `GET` | `/api/v1/admin/activity` | permission `activity.read` | Lire le journal d'activité : `page`, `size`, `person`, `type`, `from`, `to`, `q` ; aucune route ne modifie ni n'efface une ligne |
| `GET` | `/api/v1/admin/activity/export` | permission `activity.read` | Lire les lignes à exporter, 5 000 au plus, avec les mêmes filtres |
| `GET` | `/api/v1/admin/activity/sessions` | permission `activity.read` | Lister les sessions ouvertes de l'équipe |
| `DELETE` | `/api/v1/admin/activity/sessions/{id}` | permissions `activity.read` et `roles.manage` | Déconnecter une session ; accès déjà ouvert valable 15 minutes au plus |
| `PUT` | `/api/v1/admin/users/{id}/roles` | permission `users.assign_roles` | Remplacer les rôles d'un compte : `{ roleIds, version }` |
| `GET` | `/api/v1/admin/users/lookup?email=...` | permission `users.assign_roles` | Rechercher un compte par adresse e-mail et retourner ses affectations actuelles avant modification |
| `GET` | `/api/v1/admin/categories` | permission `catalog.read` | Lister toutes les catégories et traductions, actives ou non |
| `POST` | `/api/v1/admin/categories` | permission `catalog.manage` | Créer une catégorie avec une icône obligatoire choisie dans le catalogue d’illustrations, puis fournir ses traductions |
| `GET` | `/api/v1/admin/categories/{id}` | permission `catalog.read` | Lire une catégorie par UUID |
| `PUT` | `/api/v1/admin/categories/{id}` | permission `catalog.manage` | Remplacer slug, état, parent, icône obligatoire et traductions |
| `GET` | `/api/v1/admin/products` | permission `catalog.read` | Lister les produits actifs ou non avec catégories, prix XOF, stock et `coverImagePath` |
| `GET` | `/api/v1/admin/coupons` | permission `coupons.read` | Lister les coupons et leur compteur d'utilisation |
| `POST` | `/api/v1/admin/coupons` | permission `coupons.manage` | Créer un coupon (pourcentage ou montant fixe) |
| `GET` | `/api/v1/admin/coupons/{id}` | permission `coupons.read` | Lire un coupon par UUID |
| `PUT` | `/api/v1/admin/coupons/{id}` | permission `coupons.manage` | Remplacer les paramètres et traductions d'un coupon |
| `POST` | `/api/v1/admin/products` | permission `catalog.manage` | Créer un produit avec anglais requis, français facultatif, catégories, prix courant facultatif `priceMinor`, promo facultative `promotionPriceMinor` et `stockQuantity`; valeurs monétaires en XOF minor units |
| `GET` | `/api/v1/admin/products/{id}` | permission `catalog.read` | Lire les données du produit, ses traductions, catégories, prix et quantité de stock |
| `PUT` | `/api/v1/admin/products/{id}` | permission `catalog.manage` | Remplacer les champs produit, dont `priceMinor`, `promotionPriceMinor` et `stockQuantity`; une promo doit être inférieure au prix courant |
| `GET` | `/api/v1/cart` | JWT ou cookie invité | Lire `{cart,checkout}` et créer un panier si nécessaire |
| `GET` | `/api/v1/cart/checkout-quote` | JWT ou cookie invité | Lire sans mutation le panier courant et les bloqueurs checkout; ne crée pas de panier, commande ou paiement |
| `GET` | `/api/v1/checkout/availability` | public | Lire l'état global du checkout sans exiger une configuration de livraison |
| `POST` | `/api/v1/checkout/payment-intent` | JWT ou cookie invité | Recalculer le panier et créer commande/tentative idempotente; le paiement porte uniquement sur les articles après réductions, livraison convenue après commande |
| `POST` | `/api/v1/payment-webhooks/{provider}` | webhook fournisseur | Vérifier signature et transaction via l'adaptateur serveur, appliquer l'état de paiement de manière idempotente; aucun retour navigateur ne peut confirmer le paiement |
| `POST` | `/api/v1/cart/items` | JWT ou cookie invité | Ajouter un produit avec `{productId,quantity}` ; prix et stock revérifiés côté serveur ; succès : `data.cart` |
| `PUT` | `/api/v1/cart/items/{productId}` | JWT ou cookie invité | Définir la quantité d'un produit déjà présent ; succès : `data.cart` |
| `DELETE` | `/api/v1/cart/items/{productId}` | JWT ou cookie invité | Retirer un produit du panier ; succès : `data.cart` |
| `POST` | `/api/v1/cart/coupon` | JWT ou cookie invité | Valider et appliquer un coupon au panier courant, uniquement aux lignes sans promotion ; corps `{code}` ; succès : `data.cart` ; erreurs `422 coupon_no_eligible_items` si aucune ligne au prix normal n'est éligible, `422 coupon_exhausted` si la limite d'utilisation est atteinte |
| `DELETE` | `/api/v1/cart/coupon` | JWT ou cookie invité | Retirer le coupon du panier ; succès : `data.cart` |
| `GET` | `/api/v1/admin/commerce-settings?lang=en\|fr` | permission `commerce_settings.read` | Lire paramètres checkout/livraison/politiques et métadonnées des adaptateurs; les secrets sont uniquement représentés par des indicateurs de configuration |
| `PUT` | `/api/v1/admin/commerce-settings` | permission `commerce_settings.manage` | Enregistrer les paramètres commerciaux et saisir/faire tourner les credentials de fournisseurs (write-only); les secrets sont chiffrés en base et ne sont jamais renvoyés |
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
| `GET` | `/api/v1/admin/orders/{id}` | permission `orders.read` | Lire une commande : articles, client et adresse de livraison, historique et tentatives de paiement (`payments` : prestataire, réseau, référence, statut, montant, date ; jamais le numéro du payeur ni les données brutes) |
| `GET` | `/api/v1/admin/dashboard` | permission `dashboard.read` | Agrégats commandes par statut, ventes par devise historique, nombre de comptes, produits actifs et produits les plus vendus |
| `GET` | `/api/v1/admin/newsletter/subscribers` | permission `newsletter.read` | Lister les inscriptions et leur consentement/désinscription sans exposer de jeton de désinscription |
| `GET` | `/api/v1/admin/newsletter/campaigns?page=1&size=50` | permission `newsletter.read` | Lister les brouillons de campagnes localisés (anglais requis, français facultatif) |
| `POST` | `/api/v1/admin/newsletter/campaigns` | permission `newsletter.manage` | Créer un brouillon de campagne ; aucun envoi n'est disponible |
| `PUT` | `/api/v1/admin/newsletter/campaigns/{id}` | permission `newsletter.manage` | Modifier le nom et le contenu localisé d'un brouillon |
| `GET` | `/api/v1/admin/newsletter/campaigns/{id}/preview` | permission `newsletter.read` | Prévisualiser `eligibleRecipients` et `eligibleByLocale` pour les abonnés confirmés et non désinscrits ; aucune adresse n'est retournée et aucun courriel n'est envoyé |
| `GET` | `/api/v1/admin/contact-messages` | permission `contact.read` | Lister les messages de contact soumis, paginés |
| `GET` | `/api/v1/admin/contact-messages/{id}` | permission `contact.read` | Lire un message de contact |
| `PUT` | `/api/v1/admin/contact-messages/{id}` | permission `contact.manage` | Modifier le statut de suivi du message (`new`, `read`, `closed`) |
| `GET` | `/api/v1/admin/reviews` | permission `reviews.read` | Lister les avis soumis et leur état, paginés |
| `GET` | `/api/v1/admin/reviews/{id}` | permission `reviews.read` | Lire un avis complet, avec les noms du produit (`productNames`) |
| `PUT` | `/api/v1/admin/reviews/{id}` | permission `reviews.manage` | Modérer un avis (`pending`, `approved`, `rejected`) |
| `GET` | `/api/v1/admin/order-alerts` | permission `commerce_settings.read` | Lire les alertes de commande (`enabled`, `recipients`, `locale`) |
| `PUT` | `/api/v1/admin/order-alerts` | permission `commerce_settings.manage` | Enregistrer les alertes, 5 adresses au maximum |
| `POST` | `/api/v1/admin/order-alerts/test` | permission `commerce_settings.manage` | Envoyer un e-mail de test aux adresses enregistrées (`502` si le serveur d'envoi refuse) |
| `POST` | `/api/v1/admin/orders/{id}/cancellation` | permission `orders.manage` | Annuler une commande non expédiée : `reason`, `expectedStatus`. `409` : `order_changed`, `order_now_paid`, `order_shipped`, `order_not_cancellable`, `payment_unreadable`, `order_busy`. Aucun argent n'est envoyé |
| `POST` | `/api/v1/admin/orders/{id}/refunds` | permission `orders.manage` | Noter un remboursement déjà fait : `paymentId`, `amountMinor`, `refundedOn`, `method` (`mobile_money`, `bank_transfer`, `cash`, `other`), `reference`. `409` : `already_refunded`, `refund_not_due`, `order_busy` |
| `GET` | `/api/v1/admin/orders/{orderId}/shipments` | permission `orders.read` | Lister les expéditions d'une commande |
| `POST` | `/api/v1/admin/orders/{orderId}/shipments` | permission `orders.manage` | Enregistrer une expédition avec méthode, coût et devise fournis par l'opérateur ; `409 order_not_shippable` si la commande n'est pas payée |
| `PUT` | `/api/v1/admin/shipments/{id}` | permission `orders.manage` | Mettre à jour les données de suivi et faire progresser l'expédition de `pending` à `shipped`, puis `delivered` |
| `GET` | `/api/v1/admin/media` | permission `media.read` | Lister les images chargées dans le stockage local |
| `POST` | `/api/v1/admin/media` | permission `media.manage` | Charger un multipart `file` (JPEG/PNG/WebP, maximum 5 Mio), nom serveur aléatoire, retourne `path` |
| `DELETE` | `/api/v1/admin/media/{name}` | permission `media.manage` | Supprimer une image non référencée par un produit ou une bannière |
| `GET` | `/api/v1/admin/banners` | permission `content.read` | Lister les bannières et traductions |
| `POST` | `/api/v1/admin/banners` | permission `content.manage` | Créer une campagne produit (`kind=product`, image `/media/` requise) ou texte (`kind=message`, sans image) ; texte anglais requis, français facultatif |
| `PUT` | `/api/v1/admin/banners/{id}` | permission `content.manage` | Remplacer format, image éventuelle, programmation, état et traductions. Les diapositives message requièrent, par langue fournie, un libellé de bouton et une destination `shop` ou `category:<UUID>` vers une catégorie active |
| `DELETE` | `/api/v1/admin/banners/{id}` | permission `content.manage` | Supprimer une bannière |

`GET /api/v1/banners?lang=en|fr` expose aussi `kind` et, dans chaque campagne, `callToActionLabel` et `callToActionReference`. Pour `kind=message`, `imagePath` et `mobileImagePath` sont `null`; le frontend localise le lien boutique ou résout l’identifiant d’une catégorie API active. Les campagnes produit historiques gardent `kind=product` par défaut.
| `GET` | `/api/v1/content/pages/{key}` | public | Lire une page CMS publiée dans la langue demandée (`lang=en|fr`), repli anglais si traduction absente ; page non publiée ou inconnue renvoie `404` |

Les routes de panier sont sans marché et identifient chaque ligne par productId. Les quantités demandées ne peuvent dépasser le stock du produit. GET /api/v1/cart et GET /api/v1/cart/checkout-quote renvoient {cart,checkout}; les deux fournissent le total XOF, l’état de disponibilité et les bloqueurs de configuration.

Le panier retient un coupon à la fois. Les coupons percent (1–100) et fixed (XOF) s’appliquent uniquement aux lignes sans promotion produit; ils ne se cumulent jamais avec un prix promotionnel. Les réductions sont arrondies à l’unité mineure inférieure et le coupon fixe est plafonné au sous-total éligible. Le checkout crée l’instantané de commande et décrémente le stock dans une transaction; la quantité et l'utilisation du coupon sont restituées une seule fois si le paiement échoue ou expire. `cart.exhaustedCoupon` donne le code encore attaché au panier mais dont la limite d'utilisation est atteinte. `payment-intent` accepte `expectedTotalMinor`, le total affiché au client : s'il a changé, la réponse est `409 coupon_exhausted` ou `409 order_total_changed`, sans aucun débit.
| `GET` | `/api/doc.json` | développement seulement | Contrat OpenAPI JSON |

Pour créer un compte super administrateur local, lancer `cd api` puis `php bin/console app:security:create-super-admin`. La commande est interactive, demande un mot de passe d'au moins 14 caractères pour un nouveau compte, et associe le rôle `super_admin` avec les permissions couvrant les modules d'administration actuels, dont `dashboard.read` et `newsletter.read/manage`. Si l'adresse existe déjà, elle promeut ce compte sans changer son mot de passe. Le bootstrap générique `app:security:bootstrap-admin` reste disponible pour créer le premier compte avec un rôle et des permissions choisis; sélectionner `dashboard.read` pour afficher le dashboard.

La migration `Version20261206120000` ajoute les permissions `coupons.read` et `coupons.manage` au rôle existant `super_admin`, afin que les installations créées avant l’administration des coupons héritent des droits prévus par la commande de création du super administrateur. Les autres rôles ne sont pas modifiés.

La migration `Version20261206143000` ajoute de la même façon `newsletter.read` et `newsletter.manage` au rôle existant `super_admin`. Ces permissions rendent visible et administrable le module Newsletter sans modifier les autres rôles.

Après connexion, le client garde `accessToken` et `csrfToken` en mémoire et envoie le cookie automatiquement via `credentials: include`. Après un rechargement, il peut récupérer un nouveau `csrfToken` avec `GET /api/v1/auth/csrf` (également avec `credentials: include`). Si aucun cookie de session valide n'est présent, l'API répond `204 No Content` et efface tout cookie obsolète; le frontend conserve alors l'état déconnecté sans déclencher de requête de rafraîchissement vouée à échouer. Il envoie le token dans `X-CSRF-Token` sur `refresh` et `logout`. Les réponses d'authentification sont marquées `Cache-Control: no-store`.

Les produits exposent la marque, le format du paquet et les informations de provenance du jeu source lorsqu'elles existent. Le code-barres est réservé aux réponses d'administration et n'est pas inclus dans les réponses publiques du catalogue. Chaque image peut exposer son attribution, sa fiche source et sa licence afin que le frontend présente les crédits requis. Les produits importés depuis Open Beauty Facts sont aussi disponibles dans le fichier machine-readable `/open-data/open-beauty-facts-catalog.json` sous ODbL 1.0 ; les images sont identifiées individuellement sous CC BY-SA 3.0.

La décision approuvée du 2026-12-14 fixe XOF comme devise globale et retire variantes et marchés. Le produit expose `price: {amountMinor,currency:'XOF'} | null`, `promotionPrice` de même forme nullable, `stockQuantity` et `inStock`. Une promo renseignée est active sans période et doit être inférieure au prix courant. Un produit sans prix reste visible au catalogue, mais ne peut être ajouté au panier. Dans l'administration, `priceNgnMinor` (kobo, nairas entiers) et `priceGhsMinor` (pesewas) sont des prix fixes facultatifs ; le panier expose `fixedNgnMinor` par article, et `payCountries[].rate` vaut `null` quand aucun article n'est converti.

Les adresses sont toujours filtrées par l'identifiant du compte authentifié ; un UUID valide appartenant à un autre compte est traité comme introuvable. Une seule adresse de chaque compte peut être marquée par défaut pour la livraison et une pour la facturation ; les modifications sont sérialisées en base par verrouillage du compte. Les données d'adresse ne sont pas mises en cache.

Le panier invité utilise un cookie aléatoire HttpOnly, Secure et SameSite=Lax; seule son empreinte SHA-256 est stockée. Après connexion, son contenu est rattaché ou fusionné au panier du compte. Le panier n'est pas une réservation : l'API revalide le stock pendant le checkout. Les totaux panier sont toujours en XOF. Le frontend envoie les cookies avec credentials: include.

La consultation des commandes filtre chaque requête par l'utilisateur JWT courant avant de lire les lignes ou expéditions. Les réponses ne contiennent ni e-mail de commande ni adresses. Les UUID absents et ceux d'un autre client partagent la même réponse `404`.

Chaque ligne panier contient aussi la liste `product.images` issue des images et de leurs textes alternatifs du catalogue, afin que le tiroir et la page panier utilisent les mêmes visuels que les fiches produit.

La wishlist présente dans le frontend est limitée au navigateur : elle conserve les UUID des produits choisis puis recharge chaque produit par l'API publique. Aucune route de wishlist ni synchronisation entre appareils/comptes n'est disponible côté backend.

Les codes permission requis par les routes d'administration sont vérifiés par le voter serveur. `GET /api/v1/admin/users?page=&size=` liste de façon paginée les comptes possédant au moins un rôle, et `GET /api/v1/admin/users/{id}` lit un membre et ses rôles; ces deux routes ainsi que la recherche e-mail et le remplacement des rôles exigent `users.assign_roles`. Les clients sans rôle ne figurent pas dans cette liste. L'ajout dans l'équipe concerne un compte existant : aucune invitation ou création d'accès par e-mail n'est implémentée. Les rôles se règlent par rubrique ; les permissions ne se créent plus par l'API. Le serveur garde toujours un administrateur actif, empêche de retirer son propre accès à l'équipe et de donner un droit que l'on n'a pas : voir [`decisions/2026-12-31-roles-par-rubrique.md`](decisions/2026-12-31-roles-par-rubrique.md). Les codes permissions de contrôle de ces routes sont `dashboard.read`, `roles.read`, `roles.manage`, `permissions.read` et `users.assign_roles`.

Les routes d'administration des catégories utilisent les permissions dynamiques `catalog.read` et `catalog.manage`. Une catégorie doit contenir une traduction anglaise et une clé d’icône obligatoire choisie dans le sélecteur d’illustrations ; la traduction française est facultative et les champs de traduction sont remplacés en bloc au `PUT`. Aucune image de catégorie n’est exposée ni proposée dans l’administration. Les catégories ne sont pas supprimées par cette API : leur champ `active` permet de les désactiver sans effacer l'historique ni les références produits. Le parent doit être un UUID existant et ne peut pas être la catégorie elle-même ni l'un de ses descendants. La hiérarchie est implémentée dans le schéma et les routes, mais sa décision métier reste proposée et attend encore la validation du propriétaire.

L'administration produit utilise catalog.read/catalog.manage. Le produit porte priceMinor nullable, promotionPriceMinor nullable et stockQuantity entier non négatif. La promo est active sans dates et doit être inférieure au prix courant. Le stock est une quantité directe; il n'y a ni variante, ni journal de mouvements, ni ajustement CSV dédié. Les catégories et traductions restent modifiables.

La connexion utilise le throttling natif Symfony RateLimiter : cinq tentatives par minute pour une identité depuis une adresse IP, avec aussi une limite globale par IP cinq fois supérieure. L'inscription newsletter est limitée à cinq demandes par minute et par IP, avec `429 rate_limit_exceeded` et `Retry-After`. Le seuil newsletter est une protection initiale à réévaluer à partir de l'usage réel.

L'inscription newsletter enregistre l'adresse normalisée, la langue et l'heure du consentement dans `newsletter_subscriber`. Une demande répétée reçoit la même réponse que la création d'un nouvel abonnement ; un abonnement désinscrit est réactivé avec un nouveau consentement. La route ne renvoie jamais l'adresse. Le lien de désinscription signé est raccordé. L'administration permet un export CSV des consentements actifs (non désinscrits), en incluant la langue, la date du consentement et le statut de confirmation. Les campagnes peuvent être enregistrées comme brouillons traduits en/fr et l'aperçu ne compte que les abonnés confirmés et non désinscrits, sans révéler leurs adresses. Les règles de l'offre de bienvenue sont approuvées dans `docs/decisions/2026-12-06-offre-newsletter-bienvenue.md`; aucun code n'est encore émis tant que la liaison individuelle au client, la rédemption de coupon, le checkout et la configuration d'envoi ne sont pas opérationnels.

Le lien de désinscription utilise un jeton HMAC avec l'identifiant de l'abonné et un secret de version révocable. Le jeton est placé dans le fragment URL, retiré par le frontend, puis soumis au backend en POST après une confirmation explicite; la page ne se désabonne pas automatiquement à l'ouverture, afin que les scanners d'e-mail ne déclenchent pas l'action. La version du secret est tournée à chaque désinscription et réinscription. Le lien peut être généré par `NewsletterUnsubscribeService` pour un futur courriel.

L'inscription de compte renvoie un état générique, n'attribue aucun rôle et exige la vérification de l'adresse avant la connexion. Les jetons d'e-mail sont aléatoires, à usage unique, stockés sous forme SHA-256 et expirent après une heure. Les comptes préexistants ont été marqués vérifiés lors de la migration pour préserver leur accès. L'inscription, le renvoi et la confirmation sont limités par adresse IP (et par empreinte d'adresse pour les renvois). Les courriels de vérification sont envoyés en anglais ou français avec texte HTML et texte brut.

L'administration peut enregistrer des expéditions à partir des valeurs de méthode, coût et devise saisies par l'opérateur. Les transitions autorisées sont `pending` → `shipped` → `delivered`; chaque transition réelle vers `shipped` ou `delivered` déclenche un e-mail factuel bilingue, sans estimation de délai ni lien de suivi inventé. `customer_order.locale` détermine la langue et vaut `en` par défaut; le checkout devra y enregistrer la langue choisie par le client. Les routes de consultation client ne montrent que ses commandes, lignes et suivis, sans adresse ni e-mail; une commande absente et une commande d'un autre client partagent la même réponse `404`. Les migrations des jetons de vérification, du jeton de désinscription et de la langue de commande sont appliquées à la base locale.

## Périmètre restant

Le checkout et les paramètres commerciaux sont contrôlés dans `GET/PUT /api/v1/admin/commerce-settings` (`commerce_settings.read/manage`). XOF est la seule devise. L'API recalcule le panier, vérifie prix, disponibilité et adresse; la livraison reste convenue après commande et n'est pas débitée au checkout. Une intention de paiement idempotente crée des instantanés de commande et décrémente le stock produit sous verrou transactionnel. La quantité décrémentée est suivie dans `order_item.reserved_quantity`, puis restaurée une fois lors d'un échec/expiration. Le panier est verrouillé pendant 30 minutes; `app:payments:expire-pending` doit être planifiée. Le webhook authentifié et idempotent confirme seul le paiement. Les lignes de commande historiques préservent leurs snapshots SKU/options/variantId; les nouvelles lignes peuvent avoir ces champs vides.

`GET /api/v1/cart/checkout-quote` fournit un aperçu en lecture seule du panier courant et des méthodes de paiement compatibles. Les frais de livraison n'entrent pas dans le devis : ils sont convenus directement avec le client après commande. Le montant des articles/remises est recalculé à nouveau par l'API lors de la création de l'intention de paiement. Cet aperçu ne réserve pas le stock et ne garantit ni le prix ni la disponibilité au moment de la commande.

Dans l'historique du compte, chaque commande porte `payment` : `null`, ou `{ state: "verifying" | "failed", canRetry, retryUntil }`. Une commande non payée de plus de 24 heures n'est plus renvoyée au client. Le nouvel essai répond `404` (`order_not_found`) ou `409` : `order_not_payable`, `previous_payment_confirmed`, `previous_payment_unreadable`, `checkout_payment_pending`, `order_total_changed`, `insufficient_stock`, `cart_item_unavailable`. Dans l'administration, un paiement dont `failureCode` vaut `refund_due` est un second paiement à rembourser.

Depuis le 2026-12-31, `payment-intent` n'accepte que `provider: "feexpay"` avec `feexPay: { channel, phone, bankCode, code }`. Les valeurs de `channel` sont les réseaux de `checkout.payCountries` (devis du panier), plus `card`. `phone` suit le format du pays ; `bankCode` sert à `pay_with_bank_ng` ; `code` au réseau dont `flow` vaut `code`. `payCountries` donne par pays : `code`, `name`, `currency`, `amountMinor` (en kobo pour NGN), `dialCode`, `phonePattern`, `phoneExample`, `rate` et `networks: [{ code, name, flow, ussd }]`, avec `flow` = `phone`, `redirect`, `code`, `bank_transfer` ou `bank_page`. `GET /api/v1/checkout/nigeria-banks` renvoie `[{ code, name }]`, 409 si ce moyen est fermé ou 503 si la liste est illisible. La réponse contient `mode` (`mobile_money`, `bank_transfer` ou `redirect`), `redirectUrl` et `paymentStatus`. `payment-status` relit FeexPay et renvoie aussi `failureCode`, `flow`, `redirectUrl` et `bankTransfer: { bankName, accountNumber, accountName, amountMinor, currency, deadline }`. Voir [`decisions/2026-12-31-paiement-par-pays.md`](decisions/2026-12-31-paiement-par-pays.md). `POST /api/v1/checkout/payment-status/{orderId}/{paymentId}/abandon` (même jeton `X-Order-Access-Token`) relit FeexPay ; si la tentative est encore en attente, elle est marquée `failureCode: "abandoned"` et un nouvel essai peut la remplacer. Le stock n'est pas libéré par cet appel. Webhook : `/api/v1/payment-webhooks/feexpay`. Voir [`decisions/2026-12-31-feexpay-prestataire-unique.md`](decisions/2026-12-31-feexpay-prestataire-unique.md). Le paragraphe suivant décrit les adaptateurs conservés pour les anciennes commandes.

Le checkout et le workflow de commandes prennent en charge Kkiapay et FedaPay via des adaptateurs séparés, avec création idempotente et confirmation uniquement par webhook vérifié. La livraison est convenue après commande et aucun frais n'est facturé au checkout. Les clés et secrets FedaPay sont saisis en écriture seule dans les paramètres commerciaux ; l'URL webhook Live est `https://api.shopeverythingblossom.com/api/v1/payment-webhooks/fedapay`. La configuration et les tests de bout en bout en production restent nécessaires avant tout encaissement réel. Le contrat de la nouvelle structure catalogue et panier prévaut sur les descriptions historiques antérieures à la décision du 2026-12-14.

## Promotions et coupons — règle approuvée le 2026-12-14

Le prix promotionnel est un montant XOF enregistré directement sur le produit. Lorsqu'il est renseigné, il s'applique immédiatement et reste actif jusqu'à sa suppression; aucune date ou promotion planifiée n'existe. Il doit être inférieur au prix courant. Un coupon n'est appliqué qu'aux lignes sans prix promotionnel. Le panier expose les prix unitaires normal et effectif, les totaux XOF et les remises produit/coupon séparément.
