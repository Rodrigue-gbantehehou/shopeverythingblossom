# Interface d’administration indépendante

- Date : 2026-12-02
- Statut : approuvé par la demande explicite du propriétaire.
- Choix : l'espace `/[locale]/admin` possède son propre tableau de bord avec une barre latérale dédiée, son en-tête et sa zone de travail. Les ressources administratives sont présentées en tableaux structurés, avec l'édition séparée dans un formulaire. La navigation et le pied de page de la boutique publique sont masqués sur cette route.
- Référence d'usage : reprendre les motifs du projet Sikaluxart (`C:\projets\sikaluxart\frontend`) — navigation groupée et iconifiée, sidebar claire, topbar fixe, tables avec recherche, compteur de lignes, actions et état vide. Garder les couleurs approuvées Blossom; l'inspiration ne remplace pas la charte.
- Organisation des rubriques inspirée de Sikaluxart : Vue générale (dashboard), Catalogue (produits, catégories, stock), Ventes (commandes, clients, marchés et coupons), Contenus (pages, FAQ, bannières, médias, newsletter, contacts et avis) et Accès & sécurité. Les variantes se gèrent dans la fiche produit, sans rubrique de navigation dédiée; la liste des produits expose le nombre de variantes, le stock, les prix et le statut. Aucun prix de devises différentes n'est agrégé.
- Adaptation mobile : la barre latérale devient un tiroir ouvrable depuis l’en-tête, et les tables défilent horizontalement.
- Présentation des formulaires (modifiée le 2026-12-06 à la demande du propriétaire) : les formulaires de création et de modification s'ouvrent sur des routes dédiées sous `/[locale]/admin/forms/`. Les listes restent dans les rubriques admin; l'action « Créer » ouvre un formulaire vierge et « Modifier » ouvre l'enregistrement choisi. Chaque écran conserve la sidebar et la topbar d'administration, sans afficher le chrome de la vitrine. Les vues de détail en lecture seule des commandes et clients ne sont pas des formulaires et restent dans leurs listes.
- Gestion des images : les champs image des produits, catégories et bannières partagent un sélecteur de médiathèque visuel avec recherche, aperçu, sélection ou retrait, et téléversement intégré lorsque le compte possède le droit média. La galerie secondaire d'un produit est repliée par défaut et s’ouvre seulement à la demande pour garder le formulaire principal lisible.

La partie concernant les images de catégories est remplacée par la décision approuvée du 2026-12-17 : les catégories utilisent une icône vectorielle choisie dans un catalogue, sans image de catégorie.
- Réglages commerciaux masqués le 2026-12-06, puis réouverts le 2026-12-18 à la demande du propriétaire pour configurer FedaPay Live. Ils sont visibles dans la rubrique Réglages uniquement aux comptes disposant de `commerce_settings.read`; l’édition exige `commerce_settings.manage`. Voir [`2026-12-18-reouverture-reglages-commerciaux.md`](2026-12-18-reouverture-reglages-commerciaux.md). Les endpoints API restent protégés et ne retournent jamais les valeurs secrètes.
- Le tableau de bord affiche seulement des agrégats compréhensibles pour le propriétaire : commandes, comptes clients et produits actifs au catalogue. Les montants de commandes multi-devises ne sont pas additionnés ni présentés comme chiffre d'affaires comptable. Le suivi du stock se trouve dans la rubrique Stock, pas dans un compteur technique de variantes.
- Gestion des variantes (2026-12-06) : création et modification depuis la page dédiée de modification du produit. Les mouvements de stock restent dans la rubrique Stock et les tarifs par marché dans Marchés; leurs règles API et permissions restent inchangées.
- Portée : cette décision concerne le cadre visuel de l’administration. Les permissions et ressources continuent d’être vérifiées par les API existantes; elle ne crée aucun droit d’accès.

## Simplification des tâches fréquentes

- Date : 2026-12-06
- Statut : approuvé par la demande explicite du propriétaire de rendre l’administration simple pour une personne non technique.
- Choix : la vue générale propose des raccourcis selon les permissions disponibles. Les formulaires de variantes présentent des options nom/valeur et un prix dans la devise habituelle; les identifiants internes ne sont pas demandés à l’utilisateur. Le formulaire de stock demande une quantité positive et un sens d’opération, puis affiche le stock prévu. Les catégories de produit sont regroupées par rayon.
- Garde-fous : les références internes générées sont techniques et ne remplacent pas une décision métier. Les règles de paiement, livraison et prix localisés restent gérées par les rubriques/API existantes. Aucune valeur de stock ni donnée commerciale n’est créée automatiquement.
- Limite connue : la création complète d’un produit vendable reste répartie entre produit, variante et stock; les raccourcis réduisent la navigation mais ne remplacent pas encore ces écrans par un assistant guidé.
- Évolution Stock : la page présente les variantes et quantités disponibles/réservées, permet la recherche et le filtrage entre tous les produits, ceux en stock et les ruptures. L’action par ligne ouvre une boîte de dialogue native et accessible pour la variante choisie; la liste peut être complétée par pages. Aucun seuil de « stock faible » n’est affiché tant qu’un seuil métier n’a pas été défini.

## Gestion de l’équipe

- Date : 2026-12-06
- Statut : approuvé par la demande explicite du propriétaire de simplifier l’administration pour les usages d’une boutique en ligne.
- Choix : l’entrée de navigation s’appelle « Équipe ». La vue principale liste les comptes ayant déjà un rôle, avec leurs rôles et leur statut; le propriétaire peut attribuer des rôles à un compte existant recherché par e-mail. Les codes internes des rôles sont générés automatiquement et masqués. La gestion des rôles reste accessible comme réglage secondaire. La gestion des permissions système est repliée dans les réglages avancés.
- Limite : le produit ne possède pas de flux d’invitation ou de création de compte d’équipe par e-mail. Le membre doit d’abord posséder un compte boutique. Les permissions détaillées restent réservées aux comptes qui ont déjà les droits API appropriés.
