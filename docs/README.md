# Documentation du projet

Cette documentation conserve les règles de travail et les décisions utiles aux personnes et agents qui contribueront au projet.

## Lire dans cet ordre

1. [`../AGENTS.md`](../AGENTS.md) — consignes communes du dépôt.
2. [`../SHOP_EVERYTHING_BLOSSOM_MASTER_SPECIFICATION.md`](../SHOP_EVERYTHING_BLOSSOM_MASTER_SPECIFICATION.md) — vision et exigences initiales.
3. [`project-status.md`](project-status.md) — état constaté et prochaines étapes.
4. [`brand-direction.md`](brand-direction.md) — thème copié et autres éléments créatifs proposés.
5. [`business-inputs.md`](business-inputs.md) — informations métier à obtenir.
6. [`decisions/`](decisions/) — décisions datées et leur statut.

Pour toute conception ou implémentation backend, lire également [`backend-api-architecture.md`](backend-api-architecture.md) ; les choix encore ouverts y sont identifiés comme tels.

Le contrat des routes backend réellement disponibles est résumé dans [`api-contract.md`](api-contract.md) et exposé en OpenAPI depuis l'application.

Les catégories utilisent désormais une icône vectorielle choisie obligatoirement dans l’administration, sans images de catégorie ; voir [`decisions/2026-12-17-illustrations-vectorielles-categories.md`](decisions/2026-12-17-illustrations-vectorielles-categories.md).

Le contenu bilingue initial de la FAQ et l’état des pages publiques sont dans [`proposals/2026-12-17-contenus-faq-et-pages-publiques.md`](proposals/2026-12-17-contenus-faq-et-pages-publiques.md). La commande `cd api; php bin/console app:content:seed-faq` crée et publie les questions FAQ en base ; elle conserve les entrées déjà existantes pour ne pas écraser les modifications du propriétaire. La page vitrine continue à lire les FAQ depuis l’API. Après déploiement et configuration de l’environnement serveur, lancer `php bin/console app:content:seed-faq --env=prod --no-interaction` depuis le dossier `api`.

Le catalogue public place les produits tarifés avant ceux dont le prix reste à confirmer, sans modifier le tri par date à l’intérieur de chaque groupe ; voir [`decisions/2026-12-17-tri-public-produits-tarifes.md`](decisions/2026-12-17-tri-public-produits-tarifes.md).

Le bandeau bilingue de la boutique défile au-dessus de l’en-tête principal et reste visible avec celui-ci pendant le défilement de la page. Il présente la diversité du catalogue. Le pied de page n’affiche pas de promesse de livraison ni de paiement sécurisé ; son bloc newsletter reste réduit à un titre, une phrase et le formulaire. Voir [`decisions/2026-12-18-bandeau-defilant-et-mentions-livraison.md`](decisions/2026-12-18-bandeau-defilant-et-mentions-livraison.md).

La soumission des avis clients, leur modération obligatoire et l'absence de vérification d'achat sont décrites dans [`decisions/2026-12-05-soumission-avis-clients.md`](decisions/2026-12-05-soumission-avis-clients.md) (proposition en attente de validation).

L'aperçu des coupons dans le panier et les questions commerciales encore ouvertes (premier achat, newsletters et rédemption) sont décrits dans [`decisions/2026-12-02-aperçu-coupon-panier.md`](decisions/2026-12-02-aperçu-coupon-panier.md).

Les règles approuvées des promotions produit, des dates au fuseau de Cotonou et du non-cumul avec les coupons sont dans [`decisions/2026-12-03-promotions-et-coupons.md`](decisions/2026-12-03-promotions-et-coupons.md).

L'espace d'administration utilise un cadre distinct de la boutique avec barre latérale; voir [`decisions/2026-12-02-interface-admin-independante.md`](decisions/2026-12-02-interface-admin-independante.md).

Les formulaires admin doivent rester compacts, avec des libellés courts, une seule rangée d’actions et les outils secondaires repliés par défaut ; voir [`decisions/2026-12-17-formulaires-admin-simples.md`](decisions/2026-12-17-formulaires-admin-simples.md).

Le panneau de filtres de la boutique reste compact sur ordinateur et téléphone, sans retirer de filtres ; voir [`decisions/2026-12-18-filtres-boutique-compacts.md`](decisions/2026-12-18-filtres-boutique-compacts.md).

Les photos multiples des cartes produit défilent automatiquement tant que la carte est visible ; le compteur est supprimé et le rail « La collection » reste manuel. Voir [`decisions/2026-12-18-defilement-photos-cartes-produit.md`](decisions/2026-12-18-defilement-photos-cartes-produit.md).

Les codes-barres et références internes restent dans l’administration ; les réponses publiques du catalogue et les fiches ne les exposent pas. Voir [`decisions/2026-12-18-references-produit-privees.md`](decisions/2026-12-18-references-produit-privees.md).

Le gestionnaire bilingue de preferences cookies, son stockage de premiere partie et les regles d integration des futurs traceurs sont decrits dans [`decisions/2026-12-03-audit-cookies-et-traceurs.md`](decisions/2026-12-03-audit-cookies-et-traceurs.md). La qualification juridique et l inventaire de la production restent a confirmer.

FedaPay Live est ajouté comme prestataire de paiement distinct de Kkiapay. Le checkout utilise une redirection et la commande n'est confirmée qu'après webhook signé et vérification API de la transaction. Les prérequis de mise en service et l'URL webhook figurent dans [`decisions/2026-12-18-fedapay-live-provider.md`](decisions/2026-12-18-fedapay-live-provider.md).

FeexPay est le seul prestataire proposé pour les nouvelles commandes (mobile money ; carte masquée tant que `FEEXPAY_CARD_ENABLED=false`, et non annoncée sur le site). Kkiapay et FedaPay ne servent plus qu'aux anciennes commandes ; voir [`decisions/2026-12-31-feexpay-prestataire-unique.md`](decisions/2026-12-31-feexpay-prestataire-unique.md).

Les réglages commerciaux sont masqués du menu d’administration ; un compte autorisé les ouvre à `/fr/admin?section=commerce`. Voir [`decisions/2026-12-31-masquage-reglages-commerciaux.md`](decisions/2026-12-31-masquage-reglages-commerciaux.md).

Chaque commande a sa page « Voir » dans l’administration. Voir [`decisions/2026-12-31-page-detail-commande.md`](decisions/2026-12-31-page-detail-commande.md).

Le client choisit le pays depuis lequel il paie ; pays, réseaux, devises et taux naira : voir [`decisions/2026-12-31-paiement-par-pays.md`](decisions/2026-12-31-paiement-par-pays.md).

E-mails de commande payée, reçu PDF, alertes de la boutique et statut des expéditions : voir [`decisions/2026-12-31-apres-paiement.md`](decisions/2026-12-31-apres-paiement.md).
Une commande non payée peut être payée à nouveau pendant 24 heures : voir [`decisions/2026-12-31-reessayer-paiement-24h.md`](decisions/2026-12-31-reessayer-paiement-24h.md).
Les rôles de l'équipe se règlent rubrique par rubrique (aucun accès, voir, gérer) : voir [`decisions/2026-12-31-roles-par-rubrique.md`](decisions/2026-12-31-roles-par-rubrique.md).
Annuler une commande et noter un remboursement fait hors du site : voir [`decisions/2026-12-31-annulation-remboursement.md`](decisions/2026-12-31-annulation-remboursement.md).

Limite d'utilisation des codes promo : voir [`decisions/2026-12-31-limite-codes-promo.md`](decisions/2026-12-31-limite-codes-promo.md).
Connexions, actions de l'équipe et paiements sont tracés pendant 12 mois : voir [`decisions/2026-12-31-journal-activite.md`](decisions/2026-12-31-journal-activite.md).
Photos, bandeau cookies, réponses 404, données pour Google et newsletter : voir [`decisions/2026-12-31-finitions-affichage-google.md`](decisions/2026-12-31-finitions-affichage-google.md).

Commande, livraison, annulation et remboursement : voir [`decisions/2027-01-02-regles-commande-livraison-retours.md`](decisions/2027-01-02-regles-commande-livraison-retours.md).

Prix fixes en naira et en cedi par produit : voir [`decisions/2027-01-02-prix-fixes-par-pays.md`](decisions/2027-01-02-prix-fixes-par-pays.md).

Sections de l'accueil sous le hero : voir [`decisions/2026-12-31-accueil-sections.md`](decisions/2026-12-31-accueil-sections.md).

Le propriétaire a étendu Sikaluxart comme référence visuelle à tout le frontend tout en maintenant la palette Blossom et les règles métier/API ; voir [`decisions/2026-12-02-design-sikaluxart-frontend.md`](decisions/2026-12-02-design-sikaluxart-frontend.md).

La règle approuvée pour les cartes et panneaux à coins droits s'applique au site entier ; voir [`decisions/2026-12-02-cartes-a-coins-droits.md`](decisions/2026-12-02-cartes-a-coins-droits.md).

Les motifs d'interface Sikaluxart adaptés à Blossom sont décrits dans [`decisions/2026-12-02-inspiration-design-sikaluxart.md`](decisions/2026-12-02-inspiration-design-sikaluxart.md). La navigation actuelle utilise un lien direct « Shop » sans sous-menu, selon la décision approuvée du 2026-12-17 dans [`decisions/2026-12-17-navigation-sans-menu-deroulant.md`](decisions/2026-12-17-navigation-sans-menu-deroulant.md). L’ancienne décision du méga-menu est conservée comme historique.

Le hero de l’accueil conserve le carrousel des produits API avec les tuiles « New in » et « Our pick / Promotions » à droite ; il accepte aussi des campagnes textuelles bilingues sans image. La proposition temporaire de retrait de cette colonne a été retirée par le propriétaire ; son historique est conservé dans [`decisions/2026-12-17-hero-carrousel-sans-colonne-laterale.md`](decisions/2026-12-17-hero-carrousel-sans-colonne-laterale.md).

Le carrousel peut également afficher des campagnes textuelles bilingues sans image, administrées avec une destination vers la boutique ou une catégorie active ; voir [`decisions/2026-12-18-campagnes-texte-hero.md`](decisions/2026-12-18-campagnes-texte-hero.md).

Le modèle relationnel complet à implémenter est décrit dans [`database-model.md`](database-model.md).

La direction approuvée le 2026-12-14 retire les variantes et les marchés; les prix courant et promotionnel résident directement sur le produit en XOF, avec une quantité simple de stock par produit. Les règles de contrôle des anciennes données avant suppression des tables sont dans [`decisions/2026-12-14-catalogue-sans-variantes-ni-marches.md`](decisions/2026-12-14-catalogue-sans-variantes-ni-marches.md).

La décision du 2026-12-04 a établi le modèle de boutique à vendeur unique et l’organisation des catégories. Sa terminologie « rayons » est remplacée par la décision du 2026-12-14, qui confirme un seul type de catégorie ; l’ancien cadrage reste consultable dans [`decisions/2026-12-04-boutique-multi-rayons-vendeur-unique.md`](decisions/2026-12-04-boutique-multi-rayons-vendeur-unique.md) et [`proposals/2026-12-03-audit-boutique-multi-rayons.md`](proposals/2026-12-03-audit-boutique-multi-rayons.md).

La décision du 2026-12-14 précise que l’interface et la base utilisent uniquement des catégories, sans entité « rayon » ou « département » distincte. Le modèle reste une table `Category` avec parent facultatif ; voir [`decisions/2026-12-14-categories-sans-rayons.md`](decisions/2026-12-14-categories-sans-rayons.md), qui remplace la terminologie de la décision précédente.

Les fiches externes issues d’Open Products Facts servent uniquement à illustrer la démonstration : elles sont signalées, sans prix ni stock, et ne représentent pas l’assortiment confirmé de la boutique. Voir [`decisions/2026-12-04-catalogue-demo-open-products-facts.md`](decisions/2026-12-04-catalogue-demo-open-products-facts.md).

Les règles du catalogue et de ses URLs sont cadrées par [`decisions/2026-11-26-catalogue-fictif.md`](decisions/2026-11-26-catalogue-fictif.md) et [`decisions/2026-11-26-catalogue-api.md`](decisions/2026-11-26-catalogue-api.md). Les choix MySQL, JWT, langue API, OpenAPI, stockage des traductions et périmètre complet sont documentés dans [`decisions/2026-11-26-mysql.md`](decisions/2026-11-26-mysql.md), [`decisions/2026-11-26-auth-jwt.md`](decisions/2026-11-26-auth-jwt.md), [`decisions/2026-11-26-langue-api.md`](decisions/2026-11-26-langue-api.md), [`decisions/2026-11-26-openapi.md`](decisions/2026-11-26-openapi.md), [`decisions/2026-11-26-stockage-traductions.md`](decisions/2026-11-26-stockage-traductions.md) et [`decisions/2026-11-26-perimetre-produit-complet.md`](decisions/2026-11-26-perimetre-produit-complet.md). La hiérarchie des catégories et la conservation de 30 jours des paniers restent proposées dans [`decisions/2026-11-26-hierarchie-categories.md`](decisions/2026-11-26-hierarchie-categories.md) et [`decisions/2026-11-26-retention-panier.md`](decisions/2026-11-26-retention-panier.md).

La proposition de limitation des tentatives de connexion est décrite dans [`decisions/2026-11-27-limitation-debit.md`](decisions/2026-11-27-limitation-debit.md) ; les seuils restent à confirmer.

La modale newsletter et le parcours de désinscription sont décrits dans [`decisions/2026-11-29-modale-newsletter-offre-premiere-commande.md`](decisions/2026-11-29-modale-newsletter-offre-premiere-commande.md) et [`decisions/2026-12-02-desinscription-newsletter.md`](decisions/2026-12-02-desinscription-newsletter.md). Les règles approuvées de l'offre de bienvenue, l'export CSV des abonnés actifs et les prérequis techniques d'émission des codes sont dans [`decisions/2026-12-06-offre-newsletter-bienvenue.md`](decisions/2026-12-06-offre-newsletter-bienvenue.md).

Le socle mail backend utilise `api/src/Service/TransactionalEmailSender.php` et la mise en page Twig commune `api/templates/emails/base.html.twig`. Les courriels transactionnels de compte et d'expédition existent en HTML et texte brut, en anglais et français. Les campagnes newsletter restent des brouillons. Les règles du code de bienvenue sont approuvées dans [`decisions/2026-12-06-offre-newsletter-bienvenue.md`](decisions/2026-12-06-offre-newsletter-bienvenue.md), mais l'émission automatique attend encore la liaison coupon/client, la rédemption au paiement, l'activation du checkout et un transport courriel configuré. Aucun envoi promotionnel n'est déclenché.

Le transport SMTP de production fourni par le propriétaire utilise `avatar.o2switch.net` en SSL/TLS sur le port 465. La configuration sans secrets et les étapes d'activation sont dans [`deploiement-production-o2switch.md`](deploiement-production-o2switch.md) et la décision [`2026-12-02-transport-smtp-o2switch.md`](decisions/2026-12-02-transport-smtp-o2switch.md). Le mot de passe reste à saisir sur le serveur; l'envoi n'a pas été testé.

La décision [`decisions/2026-11-29-marches-et-prix-par-pays.md`](decisions/2026-11-29-marches-et-prix-par-pays.md) conserve l'historique de l'ancien modèle de marchés et tarifs par variante; ce modèle est remplacé par la décision approuvée du 2026-12-14 décrite plus haut.

Les moyens de paiement choisis et la règle de livraison confirmée, ainsi que leurs paramètres manquants, sont consignés dans [`decisions/2026-12-02-paiements-et-livraison.md`](decisions/2026-12-02-paiements-et-livraison.md).

La livraison peut être organisée manuellement après paiement lorsque l'administration n'a pas configuré de méthode ou de tarif ; elle n'est pas incluse dans le paiement en ligne. Voir [`decisions/2026-12-05-livraison-organisee-apres-commande.md`](decisions/2026-12-05-livraison-organisee-apres-commande.md).

Les réglages commerciaux administrables par le propriétaire, le registre extensible des connecteurs et les invariants de vérification des paiements sont cadrés par [`decisions/2026-12-03-parametres-commerce-admin.md`](decisions/2026-12-03-parametres-commerce-admin.md).

Le propriétaire configure depuis l'administration les paramètres de livraison, fournisseurs de paiement et politiques opérationnelles ; l'architecture d'adaptateurs et la protection des secrets sont approuvées dans [`decisions/2026-12-03-configuration-commerce-proprietaire.md`](decisions/2026-12-03-configuration-commerce-proprietaire.md). Le contrat actuel est décrit dans [`api-contract.md`](api-contract.md).

La commande idempotente de création des catégories initiales, son mode aperçu et les commandes cPanel de production sont décrits dans [`deploiement-production-o2switch.md`](deploiement-production-o2switch.md). L’ancien nom de commande reste disponible comme alias de compatibilité.

La décision [`decisions/2026-12-03-commandes-sur-reapprovisionnement.md`](decisions/2026-12-03-commandes-sur-reapprovisionnement.md) décrivait les variantes de l'ancien modèle et ne s'applique plus au catalogue actuel.

Le nom Blossom Treasure Cosmetics, le sigle BTC, les destinations annoncées et les coordonnées fournies le 2026-12-02 sont consignés dans [`decisions/2026-12-02-identite-et-coordonnees-commerciales.md`](decisions/2026-12-02-identite-et-coordonnees-commerciales.md) et [`business-inputs.md`](business-inputs.md). About et Contact sont publiées en anglais/français via le CMS/API.

Les pages CMS publiques About et Contact sont exposées par `GET /api/v1/content/pages/{key}` et le frontend les lit via l'API ; voir [`api-contract.md`](api-contract.md). Pour actualiser et publier le contenu bilingue factuel de la page About sans remplacer Contact, exécuter `cd api; php bin/console app:content:update-about` (puis ajouter `--env=prod --no-interaction` sur le serveur). Les coordonnées de contact utilisées dans le texte proviennent des informations métier confirmées.

Les prix de référence XOF enregistrés pour les neuf références du catalogue de démonstration, avec leurs sources et incertitudes, sont dans [`proposals/2026-11-29-prix-catalogue-xof.md`](proposals/2026-11-29-prix-catalogue-xof.md). Ils ne valent pas validation des prix de vente réels; le stock doit être renseigné par produit à partir d'un inventaire confirmé.

La palette mise à jour depuis les derniers logos conserve le bordeaux `#82032B` et le bordeaux sombre `#4E0519`, avec or champagne `#D1AC5D`, rose poudré `#EE9FA8` et surfaces ivoire/douce. Elle actualise la décision [`2026-12-06-palette-logo-champagne-rose.md`](decisions/2026-12-06-palette-logo-champagne-rose.md) et remplace l’accent ambre de la décision précédente. Le hero reste une vitrine de vente alimentée par l'API.

Le stockage local des images d'administration pour le développement, ses formats et ses limites sont définis dans [`decisions/2026-12-02-stockage-media-local.md`](decisions/2026-12-02-stockage-media-local.md).

ClinicMaster est une référence d'intégration historique pour certains composants ; la décision Sikaluxart du 2026-12-02 étend la référence visuelle à tout le frontend. Voir [`decisions/2026-11-28-template-frontend.md`](decisions/2026-11-28-template-frontend.md) et [`decisions/2026-12-02-design-sikaluxart-frontend.md`](decisions/2026-12-02-design-sikaluxart-frontend.md).

La proposition d'architecture du frontend Next.js et de ses routes localisées est décrite dans [`decisions/2026-11-28-architecture-frontend.md`](decisions/2026-11-28-architecture-frontend.md). L'état précis des parcours intégrés, des pages non publiées et des limites front/API figure dans [`../frontend/README.md`](../frontend/README.md).

La préparation du frontend Next.js pour Passenger sur O2switch et les étapes cPanel sont documentées dans [`hebergement-o2switch-passenger.md`](hebergement-o2switch-passenger.md), selon la décision [`2026-12-02-hebergement-frontend-o2switch-passenger.md`](decisions/2026-12-02-hebergement-frontend-o2switch-passenger.md). Aucun déploiement n'a été effectué.

La préparation conjointe des domaines `shopeverythingblossom.com` et `api.shopeverythingblossom.com`, des environnements de production, des sauvegardes et du rollback O2switch est décrite dans [`deploiement-production-o2switch.md`](deploiement-production-o2switch.md).

Le catalogue réel importé depuis Open Beauty Facts, ses licences et sa commande de réimport sont documentés dans [`decisions/2026-11-29-source-catalogue-open-beauty-facts.md`](decisions/2026-11-29-source-catalogue-open-beauty-facts.md) ; le manifeste machine-readable est servi dans `api/public/open-data/`.

Les parcours frontend actuellement raccordés et leurs limites sont documentés dans [`../frontend/README.md`](../frontend/README.md) ; comparer avec [`api-contract.md`](api-contract.md) avant tout nouvel écran afin de ne pas simuler une route absente.

## Règles de maintenance

- Modifier ces documents au fil des décisions, pas en recopiant toute la spécification.
- Toute proposition doit être étiquetée « proposée » ; seule une validation explicite du propriétaire permet de la marquer « approuvée ».
- Ajouter une décision importante dans `decisions/` avec date, statut, contexte, choix et conséquences.
- Conserver les inconnues visibles. Ne pas les remplir par des suppositions.
- Actualiser `project-status.md` après une étape significative et indiquer les vérifications réellement faites.
