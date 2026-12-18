# État du projet

Dernière mise à jour : 2026-12-18

## Campagnes texte sans image dans le hero — 2026-12-18

- L’administration des campagnes accepte désormais le format « message texte », avec titre, texte facultatif, libellé de bouton et destination vers la boutique ou une catégorie active. Les textes sont bilingues EN/FR, anglais obligatoire et français facultatif ; aucun visuel n’est requis.
- Le carrousel présente ces diapositives avec une composition typographique de marque, en conservant le défilement automatique existant. Aucun texte promotionnel n’a été inventé ou publié par défaut.
- Migration `Version20261217232148` générée par Doctrine et appliquée à la base locale `shop_everything_blossom`. TypeScript, syntaxe PHP et cohérence du schéma ont été vérifiés. Aucun test applicatif n’a été ajouté ou exécuté.
- Le contrat est décrit dans [`api-contract.md`](api-contract.md) et la décision approuvée dans [`decisions/2026-12-18-campagnes-texte-hero.md`](decisions/2026-12-18-campagnes-texte-hero.md).

## Bandeau supérieur et mentions de livraison — 2026-12-18

- Le bandeau présente la diversité du catalogue (beauté, mode, maison et quotidien) sans revendiquer une zone de livraison. Il est placé dans l’en-tête collant, au-dessus du menu, et défile en anglais/français ; l’animation est suspendue au survol et désactivée lorsque le système demande une réduction des animations.
- Le pied de page n’annonce plus de pays desservis, de livraison depuis Cotonou ni de paiement sécurisé. Les modalités de livraison restent convenues après la commande, selon la décision métier existante.
- Voir [`decisions/2026-12-18-bandeau-defilant-et-mentions-livraison.md`](decisions/2026-12-18-bandeau-defilant-et-mentions-livraison.md).

## FAQ bilingue — 2026-12-17

- La commande `api/bin/console app:content:seed-faq` crée et publie huit FAQ anglais/français dans la base configurée. Elle préserve les entrées déjà présentes.
- Exécution locale confirmée en environnement `dev` : huit entrées créées. L’API publique `/api/v1/faqs` renvoie les huit questions dans les deux langues ; une seconde exécution a préservé les entrées sans en créer de doublons.
- Après déploiement du code et configuration de la base de production, lancer depuis `api` : `php bin/console app:content:seed-faq --env=prod --no-interaction`. Aucun schéma supplémentaire n’est ajouté par cette commande.

## Tri des produits publics — 2026-12-17

- L’API place les produits avec un prix courant avant les produits non tarifés. L’ordre du plus récent au plus ancien est conservé dans chacun des deux groupes ; modifier le prix seul ne change donc pas la position au sein du groupe.
- Comme le tri est appliqué dans la requête publique avant pagination, l’accueil et la boutique reçoivent les produits tarifés dans les premières pages. Voir [`decisions/2026-12-17-tri-public-produits-tarifes.md`](decisions/2026-12-17-tri-public-produits-tarifes.md).

## Correction du hero — 2026-12-17

- À la demande du propriétaire, la composition précédente est restaurée : carrousel à côté des tuiles « New in » et « Our pick / Promotions ». La décision temporaire de retrait de la colonne est marquée retirée.
- La tuile « New in » présente maintenant un produit du catalogue API sur une image pleine surface, avec un dégradé inférieur pour le nom et le prix lorsqu’il est fourni. Le produit le plus récent avec image est choisi selon l’ordre renvoyé par l’API.
- L’image du carrousel reprend le traitement des cartes produit : cadre carré ivoire, bordure discrète et image en `cover` sans marge intérieure.
- Sur les écrans jusqu’à 640 px, le carrousel de gauche reste visible ; les deux tuiles de droite « New in » et « Our pick » sont masquées. La navigation des catégories reste visible. L’affichage bureau ne change pas.
- Sur mobile, le header de l’accueil ne reste plus superposé au défilement et le menu ouvert réserve son espace avant le héros. Le héros est compact : image carrée de produit à gauche, nom, description, prix et bouton dans un panneau ivoire à droite ; l’étiquette de catégorie y est masquée.
- Les corrections indépendantes sont gardées : les diapositives utilisent les références, textes et prix reçus de l’API ; les produits de démonstration utilisent leurs propres images distantes. Sur mobile, seules le carrousel et les catégories restent visibles ; les tuiles « New in » et « Our pick » sont masquées.
- Vérifications : `npm run typecheck` passe ; `/en` répond HTTP 200 et le HTML contient le carrousel, les deux tuiles et le nouveau visuel unique pleine surface. `git diff --check` ciblé sur les fichiers du hero passe.

## Historique retiré — hero produit sans colonne latérale — 2026-12-17

- La colonne « New in / Our pick » est retirée. Le hero occupe toute la largeur et ses diapositives reprennent le nom, la catégorie, le prix disponible et la route produit renvoyés par l’API. Les fiches de démonstration affichent l’avis bilingue indiquant que prix et disponibilité sont à confirmer.
- Les visuels des produits de démonstration proviennent désormais des chemins d’images distants renvoyés pour le produit concerné ; le visuel local papaye partagé par Toy Story et Nike est écarté. L’image produit est présentée sans recadrage et le contenu mobile ne passe plus par-dessus le cadre.
- Vérification : `npm run typecheck` passe. La page locale répond HTTP 200 avec 24 produits API ; le HTML serveur ne contient plus la colonne et le premier visuel utilise l’image Open Products Facts du produit Nike.
- Limite constatée : sur le serveur PHP local courant, `/media/{fichier}` renvoie encore du HTML PHP au lieu du fichier image. Le hero de démonstration évite ces références locales, mais les autres visuels provenant de `/media` restent à corriger dans le démarrage/routage local.

## Mise à jour — SEO, catégories et accueil — 2026-12-14

- Les pages publiques définissent des titres et descriptions EN/FR, canoniques et hreflang par page. Les fiches produit utilisent aussi les métadonnées SEO localisées du catalogue public ; le sitemap expose les pages confirmées About, Contact et les FAQ publiées. Les vues privées et contenus non publiés sont exclus de l’indexation.
- La taxonomie utilise une seule table `Category` avec lien parent/enfant ; il n’existe pas de table `Department`. Les libellés frontend parlent uniquement de catégories.
- L’inspection mobile a trouvé un débordement horizontal de 16 px causé par le menu mobile fermé, dont le bord droit était décalé de `-1rem`. Le hero réservait aussi 27 rem même si aucun produit API n’avait d’image. Les deux comportements sont corrigés dans les styles et le rendu.
- Le bouton flottant WhatsApp dépend du numéro extrait de la page Contact publiée par l’API ; si l’API échoue ou si le numéro manque dans le texte Contact, le bouton est masqué. L’aperçu local était en état API indisponible au moment de l’observation.

## Changement de modèle demandé — 2026-12-14

- Le propriétaire confirme la suppression des variantes et marchés, le XOF comme devise unique, une quantité simple par produit, et le prix promotionnel actif tant qu'il est renseigné. Le code backend/frontend et la migration vers l'avant sont poussés dans `fbba2a9`. La migration a été appliquée à la base locale `shop_everything_blossom` après sauvegarde et précontrôle sans conflit; Doctrine confirme que le schéma est synchronisé et qu'aucune migration n'est en attente. La migration de production reste à exécuter après sauvegarde et contrôle des données serveur. Voir [`decisions/2026-12-14-catalogue-sans-variantes-ni-marches.md`](decisions/2026-12-14-catalogue-sans-variantes-ni-marches.md).
- Une section FAQ dépliable bilingue est ajoutée à l'accueil; elle affiche jusqu'à cinq entrées publiées par l'API et se masque si aucune FAQ n'est publiée.
- Les notes d'état datées ci-dessous décrivent l'historique au moment de leur rédaction. Toute mention antérieure de variantes, marchés, tarifs par variante ou de plusieurs devises est remplacée par la décision du 2026-12-14.

## Résolution du précontrôle de migration production — 2026-12-15

- La migration production `Version20261214120000` a interrompu son précontrôle car un produit possède plusieurs variantes. Le propriétaire confirme que ces variantes peuvent être supprimées. La migration est ajustée pour laisser sans prix et avec stock nul tout produit ayant plusieurs variantes, regrouper les quantités d'anciennes lignes de panier pour un même produit, et conserver les instantanés des commandes. Le propriétaire doit saisir le prix et le stock de ce produit après migration. Les autres blocages du précontrôle restent actifs.

## Mise à jour de préparation — 2026-12-09

- Le checkout Kkiapay et la réception de webhooks sont présents dans le code courant, avec vérification serveur avant confirmation. Cela ne constitue pas une validation du compte marchand, des clés/webhook de production, des notifications réseau O2switch ou d’un paiement réel. Flutterwave reste un choix commercial mais aucun adaptateur n’est livré dans `api/` ; ne pas le proposer comme opérationnel.
- Les migrations jusqu’à `Version20261206143000` sont présentes dans le dépôt. Leur présence ne confirme pas qu’elles ont été appliquées à une base de production. Sauvegarder puis exécuter Doctrine Migrations sur le serveur après configuration de l’environnement.
- Le frontend est préparé pour Next.js standalone/Passenger par `frontend/server.js` et `frontend/scripts/prepare-passenger.mjs`. Le transfert, l’association du domaine et le redémarrage cPanel restent à faire.
- Les paramètres de production, la clé de chiffrement des réglages marchands, la paire JWT, le SMTP, la base, les DNS/TLS, le stockage durable de `api/public/media`, la tâche cron `app:payments:expire-pending`, les sauvegardes et le retour arrière restent à configurer/vérifier côté serveur. Voir [`deploiement-production-o2switch.md`](deploiement-production-o2switch.md) et [`hebergement-o2switch-passenger.md`](hebergement-o2switch-passenger.md).
- Les brouillons de pages légales doivent être relus et approuvés par le propriétaire avant publication. Les destinations et frais de livraison, marchés/devises, identité légale, fiscalité, politique de retours/remboursements et heures de support ne peuvent pas être complétés par supposition.
- Les changements du 2026-12-09 sont rassemblés dans un commit local sur `main`. Le push vers `origin` reste à confirmer; aucun déploiement n’en découle.
- Aucun déploiement, changement DNS, paiement réel, envoi de courriel ou test applicatif n’a été effectué dans cette préparation. Les notes d’état plus anciennes ci-dessous sont historiques et peuvent précéder l’implémentation du checkout et les modifications courantes; vérifier le code et les guides avant de suivre une ancienne étape.

> Mise à jour du périmètre le 2026-12-04 : le propriétaire confirme un commerce à vendeur unique avec plusieurs familles de produits et aucun vendeur tiers. Les rayons viennent de l'API et sont accessibles par le méga-menu. Voir [`decisions/2026-12-04-boutique-multi-rayons-vendeur-unique.md`](decisions/2026-12-04-boutique-multi-rayons-vendeur-unique.md).

- Une commande Symfony idempotente crée les rayons bilingues Beauté, Vêtements, Maison et cuisine, Électronique et accessoires, Chaussures, Sacs et accessoires, Bébé et enfants ; elle rattache `skincare`/`makeup` sous Beauté sans remplacer les parents déjà configurés. L'aperçu est le mode par défaut ; le filtrage API d'un rayon inclut les descendants. Procédure cPanel dans `docs/deploiement-production-o2switch.md`.

## État observé

- La spécification maître est présente à la racine.
- Un squelette Symfony existe dans `api/`, avec dépendances installées dans `api/vendor/`.
- Les services Wamp Apache, MySQL et MariaDB ont été observés en fonctionnement. MySQL 8.4.7 et MariaDB 11.4.9 sont présents. La commande cliente MySQL n'est pas dans le PATH.
- Outils observés : Node.js 24.20.0, npm 11.19.0, PHP 8.5.0, Composer 2.10.3, Symfony CLI 5.20.0, Git 2.55.0.
- Au 2026-12-09, le dossier racine est un dépôt Git sur `main` avec un remote `origin` configuré. De nombreuses modifications locales sont présentes; voir la mise à jour de préparation ci-dessus. Aucun push n'est confirmé par ce constat.
- `api/AGENTS.md` contient des règles Symfony générées/spécifiques ; le lire avant tout changement dans `api/`.

## Travaux de cadrage

- Direction visuelle actuelle (2026-12-02) : transposer à tout le frontend la structure et le langage visuel du projet local Sikaluxart, en conservant la palette Blossom et les règles catalogue/API. La décision ClinicMaster est historique et ne décrit plus le thème courant.
- Logo et favicon graphiques fournis par le propriétaire le 2026-12-06 et intégrés au frontend.
- Palette mise à jour le 2026-12-06 depuis les derniers logos : bordeaux `#82032B`, bordeaux sombre `#4E0519`, or champagne `#D1AC5D`, rose poudré `#EE9FA8`, ivoire `#F8F5F1` et fond doux `#FFF8F7`. Logos recadrés et favicon remplacés ; rôles dans `docs/brand-direction.md`.
- Langues approuvées : anglais par défaut, français disponible. Les chaînes UI frontend sont centralisées en anglais et français ; les traductions métier proviennent de l'API.
- Produits cosmétiques du catalogue à charger depuis l'API ; aucune URL, aucun slug ni identifiant de produit ne doit être codé en dur dans le frontend.
- Persistance choisie pour l'API : MySQL avec Doctrine ORM. La connexion locale fonctionne et le schéma initial a été appliqué.
- Traduction API : une langue par réponse, choix explicite prioritaire puis négociation `Accept-Language`, anglais par défaut ; repli vers l'anglais si une traduction manque.
- Documentation du contrat API : OpenAPI/Swagger choisi ; ajout de l'outillage à planifier.
- Référence produit : l'API fournit un UUID stable et un slug lisible ; le frontend ne fabrique ni l'un ni l'autre.
- Toutes les ressources exposées par l'API utiliseront des UUID.
- Contrat HTTP : réponses JSON uniformes avec données, métadonnées et format d'erreur commun.
- Listes API : pagination par page et taille, avec total et métadonnées.
- CORS : liste explicite des origines autorisées par environnement.
- Hébergement envisagé : frontend et API chez O2Switch ; site `shopeverythingblossom.com`, API `api.shopeverythingblossom.com`.
- Authentification choisie : JWT, accès 15 min en mémoire, refresh 7 jours en cookie HttpOnly/Secure avec rotation ; rôles dynamiques gérés par admin.
- Les rôles métiers seront créés librement dans l'administration, avec permissions choisies par module/action ; aucun rôle métier ne sera figé dans le code.
- Le premier compte administrateur sera créé par une commande locale sécurisée.
- Protection CSRF : token dédié sur les opérations utilisant le cookie de renouvellement.
- Traductions métier : tables dédiées liées aux ressources, avec locale par traduction.
- Périmètre cible : boutique complète conforme à la spécification, pas un MVP ; réalisation progressive par domaines vérifiables.
- Slogan et direction finale du logo restent à valider.

## Backend en cours

- Marchés et tarifs localisés : migration Doctrine `Version20261129140323` appliquée à la base locale. Les marchés (pays/devise/actif) et prix par variante sont gérés depuis l'admin ; catalogue et panier acceptent le marché via UUID. Aucun marché ni prix par pays n'a été préconfiguré et aucun change automatique n'est réalisé.

- Dépendances backend installées : Doctrine ORM/Migrations, JWT, CORS, Nelmio API Doc et Symfony RateLimiter. Swagger UI visuelle reste indisponible sans Twig/Asset ; le contrat JSON est exposé à `/api/doc.json`.
- Configuration Doctrine/MySQL, sécurité JWT avec émission/rotation du refresh cookie, throttling de connexion, endpoints CSRF/déconnexion, CORS, format de réponse, résolution de langue, endpoints publics santé/catalogue/catégories, gestion des adresses client, panier invité/client et API d'administration des permissions/rôles/affectations/catégories/produits/variantes/stock présents. Les mutations du stock sont transactionnelles et journalisées. La commande `app:security:bootstrap-admin` crée le premier compte en demandant les permissions configurables.
- 39 entités Doctrine couvrent comptes et permissions dynamiques, catalogue/traductions, marchés et prix par pays, stock, paniers, commandes, paiements, expéditions, coupons, souhaits, avis, CMS, FAQ, bannières, newsletter, contact et réglages.
- Migration `Version20261202113000` appliquée localement : les catégories peuvent référencer un média uploadé ; l'API publique renvoie `imagePath` et l'administration permet de sélectionner une image existante. Les médias utilisés par une catégorie ne peuvent pas être supprimés. Sans image dédiée, le frontend reprend l'image de couverture d'un produit associé par l'API.
- Migration initiale créée et appliquée : `migrations/Version20261127160705.php`. La base MySQL locale contient maintenant le schéma correspondant aux mappings. `doctrine:schema:validate` confirme que le schéma est synchronisé.
- Migration catalogue `migrations/Version20261129121233.php` appliquée : marques, GTIN, format, provenance/licence des données et crédits/licences d'images sont persistés. La commande `app:catalog:import-open-beauty-facts` a inséré neuf produits, neuf images et deux catégories.
- Prix catalogue : à la demande du propriétaire, les neuf références ont reçu une variante interne avec des prix relevés publiquement en XOF, consignés avec leurs limites dans `docs/proposals/2026-11-29-prix-catalogue-xof.md`. `app:catalog:seed-reference-prices` crée les offres via le service métier, de façon transactionnelle ; le stock initial est zéro et reste à confirmer avant toute vente.
- Le serveur local avait MyISAM comme moteur par défaut et une limite d'index qui a fait échouer la première application. Doctrine et la migration initiale imposent désormais InnoDB pour les tables métier, requis aussi par les clés étrangères.
- Validations effectuées : syntaxe PHP (`php -l`), mappings Doctrine, synchronisation du schéma MySQL, configuration du conteneur, génération OpenAPI et routes. Aucun test applicatif n'a été exécuté.
- Le contrat de routes actuellement exposées est conservé dans `docs/api-contract.md`.
- Le firewall de connexion applique le throttling Symfony RateLimiter (5 tentatives/minute par identité et IP, limite globale par IP cinq fois plus haute). Ces seuils sont provisoires et documentés comme proposition.

## Frontend en cours

- Les pages d'accès, compte et panier ont été restylées avec les motifs Sikaluxart adaptés : grille éditoriale, surfaces sobres et palette Blossom. Les parcours/API et leurs textes bilingues restent ceux de Blossom.

- Le sélecteur du header charge les marchés actifs depuis l'API ; la sélection persiste dans un cookie sans dépendre de la langue. Shop, accueil, fiche produit, panier et console admin prennent en charge les marchés et tarifs par variante.

- Le socle `frontend/` est créé avec Next.js App Router, TypeScript et Tailwind CSS ; les dépendances sont présentes dans `node_modules`.
- La page d'accueil, la boutique et le détail produit consomment les routes publiques de catalogue du backend, avec anglais par défaut et français disponible. Les chemins produit sont générés à partir du slug et de l'UUID fournis par l'API.
- Le thème Sikaluxart est adapté à l'ensemble du frontend : typographies Open Sans/Playfair Display, en-tête à deux niveaux, navigation/mega-menu, hero, catalogue, fiches produit, compte, accès, panier, pages éditoriales et footer. Les données, routes et actions de la boutique restent celles de Blossom/API ; la palette Blossom est conservée. Le carrousel de produits est manuel, sans ticker ni lecture automatique.
- La page Shop a été refaite sans bannière de campagne : une introduction éditoriale compacte, le fil d’Ariane et les accès Catégories/Liste de souhaits structurent la grille API. Les cartes conservent leur cadre avec des angles droits. Un composant catalogue réutilisable ajoute recherche et filtres catégorie/marque/disponibilité à partir des données API ; sur mobile, le filtre s’ouvre dans un tiroir latéral avec voile et bouton d’application du nombre de résultats. Le filtrage reste limité aux produits de la page API chargée, car la route ne propose pas encore de filtres serveur. Les styles du carrousel d’accueil et de la wishlist restent indépendants.
- La fiche produit ajoute une variante disponible au panier API ; panier invité/client, compteur partagé, connexion et rotation JWT avec access token en mémoire, ainsi que le CRUD des adresses sont intégrés au code frontend.
- La gestion admin des coupons (liste, création, édition, période, valeur, devise, compteur/limite et traductions) et leur application/retrait sur le panier sont raccordées. Le serveur vérifie l'état, la période et la limite, puis calcule l'aperçu par devise. L'utilisation n'est comptabilisée qu'au futur checkout; le coupon newsletter n'est pas envoyé avant validation de ses conditions. La migration panier-coupon est appliquée localement.
- L'administration frontend propose des formulaires bilingues pour les routes disponibles : produits, catégories et leurs images, variantes, stock, coupons, rôles, permissions et affectations de rôles. Les médias peuvent être chargés par l'API puis associés aux catégories. Les actions Créer et Modifier ouvrent les routes dédiées `/[locale]/admin/forms/{resource}/{new|id}` dans le shell admin, séparé de la vitrine. Les listes de produits, catégories, rôles et permissions chargent les résultats suivants par lots de 100.
- L'accueil affiche avant « THE COLLECTION » une grille statique de cinq produits API, distincts du hero, en cinq colonnes sur ordinateur et une seule sur mobile. Accueil, catalogue paginé, catégories paginées, fiches produit, wishlist locale (détails toujours relus depuis l'API), panier, connexion JWT et carnet d'adresses sont présents. Le sitemap, robots, canonical/hreflang, Open Graph et données structurées catalogue sont générés sans catalogue statique.
- La fiche produit affiche la galerie d'images disponibles depuis l'API et les pages catalogue normalisent les paramètres de pagination invalides. Navigation courante accessible, mise à jour du panier après validation, états de chargement/erreur/reprise du carnet d'adresses.
- Un catalogue initial de neuf cosmétiques réels (CeraVe, NIVEA, Garnier, Maybelline et L'Oréal Paris) est importé dans MySQL depuis Open Beauty Facts, avec GTIN, marque, format, noms anglais/français, catégories et photos. L'API expose la provenance et les licences, et publie le manifeste machine-readable sous `/open-data/open-beauty-facts-catalog.json`. Des prix de référence XOF sont enregistrés en variantes ; ils ne sont pas un coût d'approvisionnement calculé. Le stock reste zéro jusqu'à saisie d'un inventaire physique. La commande `app:inventory:sync-stock` génère un CSV à partir des SKU actifs, simule par défaut puis applique les cibles données en une transaction avec journal des mouvements.
- Les cartes et fiches affichent l'attente de prix et d'offre pour les fiches sans variante. Les crédits du catalogue et des images sont regroupés sur la route `/[locale]/sources`, liée dans le footer, au lieu d'être répétés dans le parcours d'achat.
- L'icône panier du header ouvre un tiroir latéral reprenant le comportement offcanvas du template ; les commandes clavier et fermeture sont gérées. Le tiroir et la page panier complète montrent les images, options, prix, disponibilité et totaux reçus de l'API. La page checkout bilingue prépare les coordonnées, l'adresse de livraison et le récapitulatif. `GET /api/v1/cart/checkout-quote` expose le panier en lecture seule ; saisie adresse/email reste locale, sans création de commande. Les options de paiement restent désactivées jusqu'à la configuration métier et serveur.
- La dernière section éditoriale d'accueil combine un texte bilingue avec appel vers Shop et la photo fournie par le propriétaire, créditée dans `frontend/public/images/campaign/SOURCES.md`. La légende précise que les contenants photographiés ne sont pas des articles du catalogue. Elle est suivie d'une bande rose compacte, sans titre, avec un texte bilingue et un lien vers Shop. Les cartes de la page Catégories utilisent l'image de catégorie de l'API ou, à défaut, la photo d'un produit associé.
- La modale newsletter enregistre le consentement ; le panneau admin exporte en CSV les abonnés actifs avec le statut de confirmation. L'offre est approuvée à 10 % sur la première commande en ligne, une fois par client, 30 jours, hors articles en promotion et non cumulable. Le code individuel et son émission par e-mail restent à raccorder ; le checkout est encore désactivé. Voir `docs/decisions/2026-12-06-offre-newsletter-bienvenue.md`.
- Les pages de connexion, création de compte, vérification d’adresse, mot de passe oublié et nouveau mot de passe sont bilingues et adaptées aux mobiles. Inscription, renvoi et confirmation utilisent l'API Symfony ; la connexion refuse les comptes non vérifiés. Les e-mails transactionnels s'appuient sur un expéditeur partagé, une mise en page Twig et des variantes HTML/texte brut EN/FR pour la vérification, la récupération et l'expédition. Les jetons de vérification/récupération sont aléatoires, stockés hachés et expirent après une heure. La migration `Version20261202055359` couvre la récupération; les migrations suivantes ajoutent la vérification, la désinscription révocable et la langue de commande, toutes appliquées à la base locale. Les styles d'accès utilisent les rôles de couleurs approuvés.
- L’espace compte affiche maintenant son historique de commandes et leurs lignes/montants/expéditions depuis les routes JWT; la lecture filtre strictement par propriétaire. Les administrateurs peuvent enregistrer et suivre une expédition, ce qui déclenche un e-mail factuel aux changements vers `shipped` et `delivered`. Les commandes existantes sans locale utilisent l’anglais par défaut.
- Une photo éditoriale de soin cosmétique sous licence Pexels reste documentée dans `frontend/public/images/campaign/SOURCES.md` pour les emplacements éditoriaux du template ; elle ne représente aucun article et n'est pas affichée sur la page Shop. Les images catalogue viennent de l'API. Une inspection antérieure du navigateur a confirmé l'affichage du hero, de la boutique et des blocs Contact ; le catalogue affichait l'état d'indisponibilité parce que l'API n'était pas joignable pendant cette inspection.
- L'administration couvre maintenant le tableau de bord, le catalogue avec médias produit, catégories, variantes, stock, marchés, coupons, commandes/expéditions, clients (activation), accès et rôles, CMS/FAQ/bannières, newsletter, contacts et avis (modération). La navigation est filtrée selon les permissions API. Les avis approuvés sont lus depuis l'API publique sur la fiche produit ; un client connecté peut soumettre un avis, qui reste en attente de modération et n'est pas présenté comme achat vérifié. Le panneau client affiche ses commandes paginées et ouvre le détail en lecture seule, si `orders.read` est accordée. L'écran newsletter permet les brouillons localisés EN/FR et l'aperçu des nombres d'abonnés admissibles sans révéler d'adresses ; l'envoi de campagne est indisponible.
- Le checkout Kkiapay crée une commande et une intention idempotente, avec prix/stock recalculés côté API et confirmation uniquement après vérification serveur/webhook. Le paiement inclut uniquement les articles après remises et coupons. Les modalités et le montant de livraison sont convenus directement avec le client après la commande; aucun tarif n'est demandé ni encaissé au checkout. Le marché est facultatif quand les prix de variantes partagent une devise prise en charge. Le remboursement est confirmé comme traitement manuel admin, sans intégration d'exécution prestataire. Les montants du dashboard sont des totaux par devise, pas un revenu comptable. Le stock initial reste à saisir depuis un inventaire physique. Le profil ne contient pas prénom/nom ni préférences.
- Le manifest, `.env.example` et les dépendances frontend sont présents. Le contrôle TypeScript et le build frontend passent ; aucun test applicatif frontend n'a été exécuté.
- L'hébergement O2Switch du serveur Next.js SSR doit être confirmé avant de figer l'exploitation.

## Prochaines étapes

1. Démarrer le backend et vérifier le chargement réel du catalogue depuis l'API dans `npm run dev`.
2. Configurer les identifiants privés et le webhook Kkiapay réels avant toute transaction de production ; la livraison peut être organisée après commande si son tarif reste absent.
3. Valider visuellement les parcours dans un navigateur après installation des dépendances frontend.
4. Charger puis associer, si souhaité, des images de couverture dédiées aux catégories depuis l'administration.
5. Confirmer l'hébergement SSR O2Switch et les détails commerciaux de paiement/livraison avant intégration.

## Limites de vérification

Ce statut reflète les inspections et validations effectuées jusqu'au 2026-12-02. `lint:container`, `lint:twig templates/emails`, la syntaxe YAML/PHP, le dump OpenAPI et la validation de synchronisation Doctrine passent. `npm run typecheck` et `npm run build` passent après le raccordement des parcours compte, commandes et désinscription. Aucun e-mail réel ni test applicatif n'a été exécuté.

La hiérarchie des catégories est présente dans le schéma et l'API mais sa décision métier reste à valider dans `docs/decisions/2026-11-26-hierarchie-categories.md`.

## Mise à jour — 2026-12-02

- Le catalogue public prend maintenant les filtres serveur de recherche, catégorie, marque et disponibilité ; sa réponse comprend les facettes de marque. Le frontend conserve ces filtres dans la pagination.
- Contact enregistre les demandes avec validation, champ honeypot et limitation de débit. La FAQ publique renvoie les entrées publiées et le frontend affiche les contenus CMS publiés pour About, Contact et les pages d'information concernées.
- Le propriétaire a confirmé Flutterwave et Kkiapay comme deux choix disponibles dans tous les marchés activés, ainsi qu'une règle de livraison uniforme et une remise au transport après confirmation du paiement. Le tarif fixe est à renseigner, les marchés à ouvrir doivent être sélectionnés, et devises, éligibilité marchande, secrets d'environnement et vérification serveur restent nécessaires. Les remboursements seront traités manuellement par un administrateur ; aucun remboursement prestataire n'est automatisé. Les pages de politique et les conditions de l'offre newsletter attendent leurs règles/textes validés.
- Mise à jour du 2026-12-06 : le client paie uniquement les produits et leurs réductions. Le montant et les modalités de livraison sont convenus directement avec lui après la commande; les tarifs hérités ne sont jamais ajoutés au paiement.
- Le catalogue public accepte les filtres serveur de recherche, catégorie, marque et disponibilité, et la boutique conserve les critères dans la pagination. Contact/FAQ publics sont raccordés. L'API newsletter prend en charge des brouillons de campagne localisés et un aperçu du nombre d'abonnés admissibles sans exposer d'adresses ni envoyer de courriel. La migration `Version20261202124500` est appliquée localement.
- Vérifications du 2026-12-02 : `npm run typecheck` passe ; `php -l` passe sur les contrôleurs/migrations API concernés ; les routes newsletter, commandes client et disponibilité checkout sont enregistrées et présentes dans le dump OpenAPI ; les migrations `Version20261202124500` et `Version20261202133000` ont été appliquées, et Doctrine confirme que le schéma local correspond aux mappings. Aucun test applicatif ni envoi réel de courriel n'a été exécuté.

## Mise à jour visuelle — 2026-12-02

- L'inspiration Sikaluxart est étendue à la vitrine : méga-menu Catégories bilingue et responsive, catégories parent/enfant et produit mis en avant chargés depuis l'API.
- Les cartes et panneaux du storefront, compte, panier et administration utilisent des angles droits ; les formes circulaires restent pour les icônes, avatars et compteurs. La page Contact conserve sa mise en page sans bannière et ses coordonnées CMS.
- `npm run typecheck` et `git diff --check` passent. Aucun test applicatif ni inspection navigateur n'a été effectué.

## Mise à jour navigation — 2026-12-02

- Le propriétaire a demandé de différer le méga-menu jusqu'à une conception responsive aboutie. La navigation présente maintenant un lien « Shop » direct ; les filtres du catalogue restent dans la page boutique. Sur mobile, le nom est centré, le hamburger est à gauche et le panneau descend sous l'en-tête.

## Mise à jour fiche produit — 2026-12-03

- La fiche détail reprend une composition éditoriale inspirée des fiches Sikaluxart, adaptée aux cosmétiques : grande galerie catalogue, marque et titre, prix et disponibilité, zone d'achat, informations produit et crédits. Les variantes, images, prix, textes et identifiants restent issus de l'API. La page reste responsive et utilise des angles droits.
- Le prix et la disponibilité de la variante choisie se mettent à jour ; un bandeau d'achat reste accessible au bas de l'écran mobile. Les recommandations utilisent les catégories et marques du catalogue API. Les avis approuvés sont chargés par lots depuis l'API. Aucun bloc non documenté de livraison, ingrédients ou promesses n'est inventé.
- Vérifications : le typage et `git diff --check` sont exécutés pour cette modification ; aucun test applicatif ni contrôle visuel navigateur n'est effectué.


## Mise à jour — 2026-12-03

- L’audit des stockages navigateur n’a trouvé aucun SDK d’analyse/publicité tiers dans le code inspecté. Les cookies d’authentification et panier, le marché choisi, les souhaits sauvegardés et le stockage de la fermeture newsletter sont recensés dans `decisions/2026-12-03-audit-cookies-et-traceurs.md`.
- La fenetre newsletter reste fermee en memoire pendant la navigation courante. Le gestionnaire de preferences cookies EN/FR affiche les categories necessaires, mesure d audience et marketing, memorise le choix dans un cookie de premiere partie six mois et se rouvre depuis le pied de page. Aucun SDK analytique ou publicitaire n est installe ; leurs preferences n activent donc aucun service. Aucun stockage backend n est ajoute. Les injections de production et la qualification juridique par marche restent a verifier.

## Mise à jour — 2026-12-17

### Formulaires admin

- Le gestionnaire de galerie secondaire est ouvert depuis le champ photo dans une fenêtre séparée ; il ne s’affiche plus sous les boutons du formulaire produit. Les explications SEO automatiques et le texte d’aide de description ont été retirés du formulaire produit.
- Les formulaires dédiés partagent une seule rangée d’actions en bas ; « Annuler » revient à la liste au lieu d’afficher un second bouton dans le titre. La largeur de formulaire et les aides ont été compactées pour garder les écrans de saisie lisibles.
- La direction générale de simplification des formulaires admin est approuvée et consignée dans `decisions/2026-12-17-formulaires-admin-simples.md`. Après déplacement de la galerie, `npm run typecheck` et `git diff --check` passent. Aucun test applicatif ni contrôle visuel navigateur n’est effectué.

- Les catégories utilisent des icônes vectorielles choisies dans l’administration ; le choix est obligatoire pour créer ou modifier une catégorie. L’accueil et la page Catégories n’affichent plus d’image de catégorie ni d’image de produit en remplacement. Les neuf catégories présentes en local ont reçu une illustration adaptée via la commande d’initialisation idempotente.
- Le contrat API des catégories ne renvoie plus ni n’accepte `imagePath`. Les chemins historiques en base sont conservés mais inutilisés pour éviter une suppression de données. Les icônes sont locales au frontend, bilingues et sans service tiers.
- Le panneau déroulant sous « Shop » et le tiroir de navigation secondaire ont été retirés. « Shop » ouvre directement la boutique ; la navigation reste horizontale sur ordinateur et utilise un panneau compact sur mobile/tablette. Le header ne charge plus les catégories ni un produit vedette.
- `npm run typecheck` et `php -l` sur les DTO, services et contrôleur média concernés passent. Une ancienne espace finale dans `frontend/src/components/product-card.tsx` a depuis été retirée. Aucun test applicatif n’est exécuté.

## Mise à jour — 2026-12-18

- Les photos des cartes produit tournent automatiquement toutes les quatre secondes lorsque la carte est visible. La rotation marque une pause au survol et au focus, s’arrête lorsque l’onglet est masqué et respecte `prefers-reduced-motion`.
- Le compteur numérique des cartes est supprimé ; les boutons directionnels et le geste tactile restent disponibles. Le rail « La collection » demeure manuel conformément aux consignes.
- Décision : `decisions/2026-12-18-defilement-photos-cartes-produit.md`. Vérification : `npm run typecheck` passe ; aucune suite de tests n’est exécutée.
- Les codes-barres/références ne sont plus présents dans les réponses publiques ni les détails ou filtres publics du catalogue. L’API d’administration conserve la valeur ; les slugs publics retirent le suffixe qui correspond exactement au code-barres.
- Décision : `decisions/2026-12-18-references-produit-privees.md`. Vérifications : `npm run typecheck`, `php -l` et `git diff --check` passent ; la lecture du produit par l’API locale ne contient plus `barcode`, la recherche publique par l’ancien code renvoie zéro résultat et le slug public n’en porte plus le suffixe. Aucun test applicatif n’est exécuté.
- Le panneau de filtres public est resserré sur ordinateur. Sur téléphone, il s’ouvre comme une boîte de dialogue centrée, plus courte, avec les filtres Catégorie et Marque côte à côte ; les commandes d’effacement et d’application sont regroupées.
- Le nombre à côté du bouton de filtre est libellé « résultats » en anglais et en français pour le distinguer du panier.
- Décision : `decisions/2026-12-18-filtres-boutique-compacts.md`. Vérifications : typage passe, `git diff --check` passe et les pages `/en/shop` et `/fr/shop` répondent HTTP 200. Aucun test applicatif ni contrôle visuel navigateur n’est effectué.
