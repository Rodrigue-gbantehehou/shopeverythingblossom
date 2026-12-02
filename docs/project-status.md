# État du projet

Dernière mise à jour : 2026-11-29

## État observé

- La spécification maître est présente à la racine.
- Un squelette Symfony existe dans `api/`, avec dépendances installées dans `api/vendor/`.
- Les services Wamp Apache, MySQL et MariaDB ont été observés en fonctionnement. MySQL 8.4.7 et MariaDB 11.4.9 sont présents. La commande cliente MySQL n'est pas dans le PATH.
- Outils observés : Node.js 24.20.0, npm 11.19.0, PHP 8.5.0, Composer 2.10.3, Symfony CLI 5.20.0, Git 2.55.0.
- Le dossier racine n'était pas un dépôt Git au moment de l'inspection.
- `api/AGENTS.md` contient des règles Symfony générées/spécifiques ; le lire avant tout changement dans `api/`.

## Travaux de cadrage

- Direction visuelle demandée le 2026-11-28 : boutique de cosmétiques basée sur le template ClinicMaster déposé dans `docs/xhtml`. Hero, structure Shop/Contact, menu, police Poppins, animations et couleurs d'origine (`skin-3`) sont intégrés aux pages Next.js ; les scripts jQuery et les données commerciales du site source ne sont pas repris.
- Logo recommandé à explorer : mot-symbole éditorial associé à un emblème abstrait original.
- Palette précédente (Ivoire crème/Cacao/Rose nude) supersédée le 2026-11-28 par la palette `skin-3` du template choisi ; valeurs sources et règles dans `docs/brand-direction.md`.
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

- Les pages login et register reprennent la composition plein écran de Miksprit : visuel à gauche avec titre/texte en surimpression, panneau de formulaire à droite et contrôles de navigation dans le panneau droit ; sur mobile, visuel au-dessus du formulaire. La palette et les textes bilingues restent propres à Blossom. Le serveur local Miksprit n’a pas été accessible depuis le navigateur de cette session ; la comparaison reste basée sur ses composants et styles lus.

- Le sélecteur du header charge les marchés actifs depuis l'API ; la sélection persiste dans un cookie sans dépendre de la langue. Shop, accueil, fiche produit, panier et console admin prennent en charge les marchés et tarifs par variante.

- Le socle `frontend/` est créé avec Next.js App Router, TypeScript et Tailwind CSS ; les dépendances sont présentes dans `node_modules`.
- La page d'accueil, la boutique et le détail produit consomment les routes publiques de catalogue du backend, avec anglais par défaut et français disponible. Les chemins produit sont générés à partir du slug et de l'UUID fournis par l'API.
- La skin-3 du template est intégrée, avec les animations WOW/Animate, le hero, le header à deux menus et le footer `style-1` repris dans leur structure et leur style. Shop et Contact reprennent également le template. Les zones Contact et Newsletter restent signalées comme non publiées faute de données et d'API confirmées ; les moyens de paiement et heures d'ouverture d'exemple ne sont pas affichés. Le frontend n'a pas de catalogue local de démonstration.
- La page Shop a été refaite sans bannière de campagne : une introduction éditoriale compacte, le fil d’Ariane et les accès Catégories/Liste de souhaits structurent la grille API. Les cartes conservent leur cadre avec des angles droits. Un composant catalogue réutilisable ajoute recherche et filtres catégorie/marque/disponibilité à partir des données API ; sur mobile, le filtre s’ouvre dans un tiroir latéral avec voile et bouton d’application du nombre de résultats. Le filtrage reste limité aux produits de la page API chargée, car la route ne propose pas encore de filtres serveur. Les styles du carrousel d’accueil et de la wishlist restent indépendants.
- La fiche produit ajoute une variante disponible au panier API ; panier invité/client, compteur partagé, connexion et rotation JWT avec access token en mémoire, ainsi que le CRUD des adresses sont intégrés au code frontend.
- La gestion admin des coupons (liste, création, édition, période, valeur, devise, compteur/limite et traductions) et leur application/retrait sur le panier sont raccordées. Le serveur vérifie l'état, la période et la limite, puis calcule l'aperçu par devise. L'utilisation n'est comptabilisée qu'au futur checkout; le coupon newsletter n'est pas envoyé avant validation de ses conditions. La migration panier-coupon est appliquée localement.
- L'administration frontend propose des formulaires bilingues pour les routes disponibles : produits, catégories et leurs images, variantes, stock, coupons, rôles, permissions et affectations de rôles. Les médias peuvent être chargés par l'API puis associés aux catégories. Les actions Créer sont dans l'en-tête des sections. Les formulaires courts s'ouvrent dans un tiroir ; produit, bannière, page et FAQ remplacent la liste par une vue d'édition sans modale. Le tiroir prend l'écran sur mobile et se ferme par Annuler, Échap ou clic extérieur. Les listes de produits, catégories, rôles et permissions chargent les résultats suivants par lots de 100.
- Accueil, catalogue paginé, catégories paginées, fiches produit, wishlist locale (détails toujours relus depuis l'API), panier, connexion JWT et carnet d'adresses sont présents. Le sitemap, robots, canonical/hreflang, Open Graph et données structurées catalogue sont générés sans catalogue statique.
- La fiche produit affiche la galerie d'images disponibles depuis l'API et les pages catalogue normalisent les paramètres de pagination invalides. Navigation courante accessible, mise à jour du panier après validation, états de chargement/erreur/reprise du carnet d'adresses.
- Un catalogue initial de neuf cosmétiques réels (CeraVe, NIVEA, Garnier, Maybelline et L'Oréal Paris) est importé dans MySQL depuis Open Beauty Facts, avec GTIN, marque, format, noms anglais/français, catégories et photos. L'API expose la provenance et les licences, et publie le manifeste machine-readable sous `/open-data/open-beauty-facts-catalog.json`. Des prix de référence XOF sont enregistrés en variantes ; ils ne sont pas un coût d'approvisionnement calculé. Le stock reste zéro jusqu'à saisie d'un inventaire physique. La commande `app:inventory:sync-stock` génère un CSV à partir des SKU actifs, simule par défaut puis applique les cibles données en une transaction avec journal des mouvements.
- Les cartes et fiches affichent l'attente de prix et d'offre pour les fiches sans variante. Les crédits du catalogue et des images sont regroupés sur la route `/[locale]/sources`, liée dans le footer, au lieu d'être répétés dans le parcours d'achat.
- L'icône panier du header ouvre un tiroir latéral reprenant le comportement offcanvas du template ; les commandes clavier et fermeture sont gérées. Le tiroir et la page panier complète montrent les images, options, prix, disponibilité et totaux reçus de l'API. Le contrat panier a été étendu pour renvoyer les images catalogue et leurs textes alternatifs. Les actions de modification et suppression passent par l'API ; checkout reste non opérationnel faute de routes de commande/paiement.
- La dernière section éditoriale d'accueil combine un texte bilingue avec appel vers Shop et la photo fournie par le propriétaire, créditée dans `frontend/public/images/campaign/SOURCES.md`. La légende précise que les contenants photographiés ne sont pas des articles du catalogue. Elle est suivie d'une bande rose compacte, sans titre, avec un texte bilingue et un lien vers Shop. Les cartes de la page Catégories utilisent l'image de catégorie de l'API ou, à défaut, la photo d'un produit associé.
- La modale newsletter responsive présente l'offre de première commande et enregistre le consentement via `POST /api/v1/newsletter/subscriptions`. Une page bilingue de désinscription traite les liens HMAC révocables par clic explicite. Aucun courriel newsletter ni coupon n'est encore émis : le checkout et les conditions du coupon doivent être définis avant l'activation. Détails dans `docs/decisions/2026-11-29-modale-newsletter-offre-premiere-commande.md`.
- Les pages de connexion, création de compte, vérification d’adresse, mot de passe oublié et nouveau mot de passe sont bilingues et adaptées aux mobiles. Inscription, renvoi et confirmation utilisent l'API Symfony ; la connexion refuse les comptes non vérifiés. Les e-mails transactionnels s'appuient sur un expéditeur partagé, une mise en page Twig et des variantes HTML/texte brut EN/FR pour la vérification, la récupération et l'expédition. Les jetons de vérification/récupération sont aléatoires, stockés hachés et expirent après une heure. La migration `Version20261202055359` couvre la récupération; les migrations suivantes ajoutent la vérification, la désinscription révocable et la langue de commande, toutes appliquées à la base locale. Les styles d'accès utilisent les rôles de couleurs approuvés.
- L’espace compte affiche maintenant son historique de commandes et leurs lignes/montants/expéditions depuis les routes JWT; la lecture filtre strictement par propriétaire. Les administrateurs peuvent enregistrer et suivre une expédition, ce qui déclenche un e-mail factuel aux changements vers `shipped` et `delivered`. Les commandes existantes sans locale utilisent l’anglais par défaut.
- Une photo éditoriale de soin cosmétique sous licence Pexels reste documentée dans `frontend/public/images/campaign/SOURCES.md` pour les emplacements éditoriaux du template ; elle ne représente aucun article et n'est pas affichée sur la page Shop. Les images catalogue viennent de l'API. Une inspection antérieure du navigateur a confirmé l'affichage du hero, de la boutique et des blocs Contact ; le catalogue affichait l'état d'indisponibilité parce que l'API n'était pas joignable pendant cette inspection.
- Le checkout ne crée toujours ni commande ni paiement : le propriétaire a indiqué le 2026-12-02 que le fournisseur de paiement, les marchés et règles de livraison restent « à définir ». Le coupon 10 % s'applique aussi en boutique, mais sa durée, son cumul, ses exclusions et sa validation au point de vente restent inconnus. Le stock de démonstration reste nul. L’API du profil en lecture seule et le changement authentifié de mot de passe sont disponibles ; prénom/nom et préférences de compte ne sont pas présents dans le modèle. L'accès public invité au suivi, la recherche/filtres avancés, le CMS, contact, l'émission/rédemption newsletter et l'upload média restent à construire.
- Le manifest, `.env.example` et les dépendances frontend sont présents. Le contrôle TypeScript et le build frontend passent ; aucun test applicatif frontend n'a été exécuté.
- L'hébergement O2Switch du serveur Next.js SSR doit être confirmé avant de figer l'exploitation.

## Prochaines étapes

1. Démarrer le backend et vérifier le chargement réel du catalogue depuis l'API dans `npm run dev`.
2. Construire les APIs manquantes (checkout/commandes, recherche et filtres, contenus publics, etc.) et raccorder les interfaces correspondantes.
3. Valider visuellement les parcours dans un navigateur après installation des dépendances frontend.
4. Charger puis associer, si souhaité, des images de couverture dédiées aux catégories depuis l'administration.
5. Confirmer l'hébergement SSR O2Switch et les détails commerciaux de paiement/livraison avant intégration.

## Limites de vérification

Ce statut reflète les inspections et validations effectuées jusqu'au 2026-12-02. `lint:container`, `lint:twig templates/emails`, la syntaxe YAML/PHP, le dump OpenAPI et la validation de synchronisation Doctrine passent. `npm run typecheck` et `npm run build` passent après le raccordement des parcours compte, commandes et désinscription. Aucun e-mail réel ni test applicatif n'a été exécuté.

La hiérarchie des catégories est présente dans le schéma et l'API mais sa décision métier reste à valider dans `docs/decisions/2026-11-26-hierarchie-categories.md`.
