# Décision — template visuel du frontend

- Date : 2026-11-28
- Statut : remplacée pour la direction visuelle générale par la décision approuvée [`2026-12-02-design-sikaluxart-frontend.md`](2026-12-02-design-sikaluxart-frontend.md)
- Contexte : le propriétaire a ajouté dans `docs/xhtml` le template ClinicMaster SkinCare et a demandé de l'utiliser pour le frontend de la boutique. Cette décision conserve sa valeur historique pour les composants déjà adaptés ; elle ne pilote plus le design global.
- Décision historique : copier dans l'application Next.js les pages et éléments nécessaires du template, en particulier le hero, Shop, Contact, menu, polices, animations et sa variante `skin-3`. Le 2026-11-29, le propriétaire a remplacé la palette et demandé de refaire entièrement le hero ; le nouveau périmètre est décrit dans `2026-11-29-hero-beaute-africaine-rose.md`. Les autres éléments du template demeurent la référence lorsqu'ils ne contredisent pas cette décision plus récente.

## Périmètre d'adaptation

- Copier fidèlement le markup, les classes, les styles, scripts, polices et assets nécessaires des pages source du template dans les routes Next existantes.
- Préserver les deux menus indépendants du header ClinicMaster : le hamburger latéral desktop ouvre le panneau d'informations distinct du menu principal ; le hamburger principal s'affiche au breakpoint mobile/tablette et ouvre les liens de navigation. Ne pas réutiliser les liens du menu mobile dans le panneau latéral.
- L'icône panier reprend le comportement `offcanvas` du template : clic ouvre un tiroir depuis la droite, avec fermeture par bouton, clic sur fond et touche Échap. Le focus clavier reste dans le tiroir tant qu'il est ouvert. Le lien « View Cart » mène à la page panier complète.
- Le tiroir et la page panier affichent les mêmes lignes, quantités, prix, disponibilités et images issues de l'API. Les images et textes alternatifs sont ajoutés à la réponse du panier depuis les enregistrements catalogue ; aucun visuel ou lien produit local de démonstration n'est ajouté.
- Les contrôles de quantité et de suppression appellent les routes panier API. Les totaux restent séparés par devise. Le bouton checkout est visible selon le template, mais la création de commande et le paiement ne sont pas annoncés comme opérationnels tant que les routes backend ne sont pas disponibles.
- Le panneau latéral reprend les sections Contact et Newsletter du template ; tant que les coordonnées et l'API newsletter ne sont pas validées, ces sections affichent l'état localisé « information non publiée » et ne proposent ni adresse de démonstration ni formulaire factice.
- Les cartes produit reprennent la composition `shop-card`/`dz-media`/`shop-meta`/`dz-content` du Shop ClinicMaster : actions au survol (visibles au toucher), accès rapide, favoris, ajout panier et bouton rond vers la fiche. Le prix, l'image, le nom, l'identifiant et le slug viennent de l'API ; la carte omet les badges de remise et autres contenus promotionnels d'exemple. Sans variante disponible, l'action panier reste désactivée et le prix non fourni affiche l'état localisé de confirmation. Les crédits des données et photos restent visibles.
- Garder Next.js et React comme socle du site ; copier les plugins Bootstrap/jQuery du template seulement lorsqu'ils sont nécessaires à un élément repris et compatibles avec le rendu React.
- Garder le catalogue, ses images, ses identifiants, slugs, routes et prix exclusivement issus de l'API.
- Ne pas reprendre les textes, services médicaux, résultats de soins, prix, réductions, stocks, avis, témoignages, filtres ou liens d'exemple du template.
- Ne pas utiliser ses assets de produit de démonstration comme catalogue. Les médias de campagne peuvent être utilisés séparément s'ils respectent la direction cosmétique sans fleurs et si leur source/licence sont documentées.
- Respecter le rendu mobile, l'accessibilité, la localisation anglais/français et les préférences de mouvement réduit. Copier les animations de présentation ponctuelles du template ; les effets continus et parallax restent exclus selon les règles générales.

## Conséquences

- Les pages frontend reprennent les fichiers sources utiles du template, tout en reliant données et actions de boutique à l'API existante.
- Toute autre adaptation garde les données et comportements métier de l'application, plutôt que les exemples statiques de ClinicMaster.
