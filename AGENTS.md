# SHOP EVERYTHING BLOSSOM — consignes du dépôt

Ces consignes s'appliquent à tout le dépôt. Les `AGENTS.md` dans un sous-dossier peuvent les préciser pour ce sous-projet.

## Avant toute intervention

- Lire `SHOP_EVERYTHING_BLOSSOM_MASTER_SPECIFICATION.md`, le présent fichier et le `AGENTS.md` du dossier concerné.
- Examiner l'existant avant de modifier ou générer des fichiers. Ne jamais remplacer du travail existant sans l'avoir lu.
- Consulter `docs/README.md` et les décisions liées au sujet ; mettre à jour la documentation lorsque le travail change une décision ou une règle.
- Distinguer faits confirmés, propositions et inconnues. Un catalogue de démonstration fictif est autorisé selon `docs/decisions/2026-11-26-catalogue-fictif.md` ; il doit être identifié comme fictif et ne jamais être présenté comme stock réel. Ne pas inventer allégations cosmétiques, politiques, paiements, livraisons, avis ou témoignages réels.

## Garde-fous produit et architecture

- Décision approuvée le 2026-12-04 : le projet est une boutique moderne, rapide, accessible et mobile-first à vendeur unique, qui peut vendre plusieurs familles de produits. Les rayons et sous-catégories viennent des catégories API. Ne pas inventer de familles ou d'articles ; conserver la direction visuelle Blossom sans imagerie florale.
- Langues du site : anglais par défaut et français disponible. Toute nouvelle interface ou tout nouveau contenu géré par le site doit être conçu pour l'internationalisation ; ne pas coder les textes d'interface de manière à empêcher leur traduction.
- Le catalogue vient exclusivement de l'API. Ne pas coder en dur ni inventer dans le frontend des URLs, slugs, identifiants ou liens de produits ; utiliser les références et routes renvoyées par l'API.
- Pas de Three.js, WebGL, shaders, scène 3D lourde, ni séquence de chargement décorative. Le rail « La collection » est un carrousel manuel avec deux boutons directionnels ; ne pas le faire défiler automatiquement.
- Frontend et backend restent indépendants. Le frontend communique avec le backend par API REST documentée ; jamais d'accès direct à MySQL depuis le navigateur.
- Ne pas déployer, acheter de service, ni utiliser de credentials réels sans demande explicite.
- Ne pas choisir une décision de marque majeure à la place du propriétaire : présenter les options et leur recommandation avant validation.
- Le design Sikaluxart est la référence structurelle de tout le frontend (décision du 2026-12-02), avec adaptation à la boutique et sans reprise de marque, contenus ou données sources. Conserver la palette Blossom : rose `#EE9FA8`, cacao `#35292B`, ivoire `#F8F5F1`, fond doux `#FFF8F7`, texte `#4D3B3F`, selon `docs/brand-direction.md`. ClinicMaster est une référence historique pour les composants déjà adaptés, pas la direction générale actuelle.
- Le hero sert la vente : afficher uniquement des produits issus de l'API, avec leurs données et références. Ne pas utiliser une photo éditoriale comme substitut aux produits.
- Ne pas utiliser la flèche diagonale `↗` comme icône décorative ou indicateur de lien dans l'interface ; le propriétaire a explicitement rejeté ce style.
- Vérifier les versions et dépendances réellement présentes dans les manifests avant d'utiliser une technologie prévue par la spécification.

## Façon de travailler

- Avancer par étapes petites et vérifiables ; rendre compte de ce qui a réellement été inspecté, modifié et vérifié.
- Ne pas prétendre qu'une fonctionnalité marche sans preuve. Ne pas ajouter ou exécuter de tests sauf demande de l'utilisateur ; si une consigne locale exige un test pour une fonctionnalité, signaler la contrainte et ne pas la revendiquer comme terminée sans validation.
- Garder secrets et données personnelles hors du dépôt. Utiliser les fichiers d'environnement locaux ignorés par Git pour les secrets.
- Documenter les hypothèses et décisions nouvelles dans `docs/decisions/` avec date, statut et motif.
- Les agents ne se délèguent pas le travail sans demande explicite de l'utilisateur.

## Documentation

Le point d'entrée est `docs/README.md`. Les décisions de marque, de produit et d'architecture sont conservées dans `docs/decisions/`. Les documents de propositions ne valent pas validation tant que leur statut n'est pas passé à « approuvé » par le propriétaire.
