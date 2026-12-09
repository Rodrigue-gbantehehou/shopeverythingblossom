# Audit et proposition — boutique multi-rayons

- Date : 2026-12-03
- Statut : audit partiellement mis en œuvre ; le périmètre vendeur unique est approuvé par la décision du 2026-12-04. Les familles, les types de produits et les attributs restent à définir.
- Motif : la propriétaire rapporte que l'entreprise prévoit de vendre diverses familles de produits, au-delà des cosmétiques et vêtements.

> La comparaison de marques ci-dessous précède la confirmation du propriétaire. Pour le périmètre retenu (un commerce, un stock propriétaire, aucun vendeur tiers et catégories API utilisées comme rayons), suivre la décision approuvée du 2026-12-04.

## Constat vérifié dans le dépôt

### Base déjà générique

- Le catalogue API a des produits avec nom et description bilingues, images, marque facultative, code-barres et quantité de paquet facultatifs, catégories multiples, variantes à options JSON, prix par marché, stock, promotions et disponibilité.
- Les catégories ont une relation parent/enfant, des traductions, une image facultative et peuvent regrouper plusieurs produits. Le storefront charge les catégories et produits depuis l'API ; la recherche, les filtres et les routes de détail sont fondés sur les références de l'API.
- Le panier, la liste de souhaits, le prix, le stock, les variantes et les promotions utilisent des identifiants de variantes sans imposer dans le modèle un rayon cosmétique.

### Couplages cosmétiques confirmés

- La spécification maître et `docs/brand-direction.md` cadrent explicitement la marque comme boutique de cosmétiques. Cette orientation ne doit pas être remplacée techniquement sans validation de positionnement.
- Le texte de la page d'accueil, son éditorial, son annonce, le pied de page, la newsletter et plusieurs libellés i18n parlent de beauté, de skincare, de routine ou d'essentiels de beauté (`frontend/src/lib/i18n.ts`, page d'accueil et styles du hero).
- La fiche produit donne des noms fixes à la quantité (`Size`), au code produit et aux catégories. La quantité de paquet est plutôt cosmétique ; elle ne décrit ni matière/vêtement, ni dimensions/maison, ni compatibilité/autre rayon.
- L'administration des produits gère actuellement traductions, catégories, image, état et mise en avant. Les options de variante sont du JSON libre : techniquement souple, mais non guidé ni validé selon des tailles, couleurs, matières, capacités ou autres attributs.
- La page des sources mentionne Open Beauty Facts comme provenance générale (`frontend/src/components/catalog-sources.tsx` et i18n), ce qui deviendrait inexact dès qu'elle liste d'autres familles. Les licences et sources par produit sont déjà disponibles pour produire un affichage conditionnel.
- Aucune famille de produits, aucune liste de rayons future, aucun changement de nom et aucune politique différenciée par type de produit ne sont documentés comme approuvés.

## Comparaison des approches de marque

1. **Rester spécialisé** : continuer d'exploiter cette boutique pour la beauté et ouvrir une seconde boutique ou sous-marque pour les autres rayons. C'est le plus clair pour la clientèle existante, avec un coût d'exploitation plus élevé.
2. **Boutique généraliste sous une marque ombrelle** : organiser le site en rayons et conserver « Blossom Treasure Cosmetics » comme sous-marque ou rayon beauté. C'est l'approche recommandée si la propriétaire confirme une activité durablement multi-produits ; le nom ombrelle reste à choisir par elle.
3. **Extension provisoire de la boutique beauté** : mettre en place une expérimentation limitée avec quelques nouveaux rayons tout en signalant clairement leur séparation. À utiliser seulement si la propriétaire confirme que c'est une phase transitoire et accepte le risque de positionnement flou.

Ne pas renommer l'entreprise, le domaine, le logo, les coordonnées, le contenu CMS ou la palette sans décision de la propriétaire.

## Architecture retenue et propositions techniques restantes

1. Garder une seule API et un catalogue commun, organisé avec des catégories de premier niveau utilisées comme **rayons**, puis des sous-catégories métier. Les noms et la hiérarchie restent administrables et traduits dans l'API. Ne pas semer de rayons ou produits fictifs avant réception de la liste réelle.
2. Introduire un type de produit administrable — par exemple vêtement, soin, maison ou électronique uniquement si ces rayons sont confirmés — qui détermine les attributs produit disponibles et leurs validations.
3. Séparer les **caractéristiques descriptives** (matière, dimensions, contenance, compatibilité, entretien, etc.) des **options de variante** qui identifient réellement une unité stockable ou tarifable (taille/couleur, format, configuration). Les noms et valeurs d'options doivent être lisibles et localisés plutôt qu'un JSON brut présenté à l'administrateur.
4. Rendre les sections de la fiche adaptatives aux données/type de produit, en présentant les caractéristiques disponibles sans étiquettes cosmétiques fixes. N'afficher ni attribut vide ni promesse non confirmée.
5. Garder filtres, catégories, prix, coupons, promotions, stock et commandes dans le modèle commun ; ajouter des filtres spécifiques par type seulement quand les rayons et les attributs auront été confirmés.
6. Revoir les contraintes transversales avant d'ajouter des produits réels : expédition et frais, retours, garanties, articles réglementés, description des matières/tailles et règles d'inventaire. Le checkout est actuellement bloqué par ses décisions de livraison et de configuration de paiement, indépendamment de l'extension du catalogue.

## Ordre de travail proposé

- **Étape 1 — validation métier** : propriétaire confirme les familles, la marque ombrelle ou le maintien de sous-marques, et les pays d'exploitation.
- **Étape 2 — audit de données/API** : fixer schéma de type produit, attributs descriptifs, variantes tarifables/stockables, facettes de recherche et contrat admin/API ; préparer migrations réversibles.
- **Étape 3 — administration** : créer les types et attributs, leurs traductions, règles de validation et saisie structurée des options.
- **Étape 4 — vitrine** : libeller la navigation en rayons réels, rendre la page d'accueil pluraliste, créer des filtres de type et des fiches qui exposent les caractéristiques du rayon.
- **Étape 5 — politiques et opérations** : valider livraison, retours et contraintes par famille, puis vérifier le checkout et la commande avec les nouveaux articles.
- **Étape 6 — contenu réel** : importer les produits fournis et approuvés par le propriétaire, avec leurs images, attributs, variantes, prix et sources/licences.

## Décisions nécessaires avant l'implémentation multi-rayons

- Quelles sont les familles à lancer réellement et lesquelles sont une possibilité future ?
- La beauté demeure-t-elle une sous-marque identifiée « Blossom Treasure Cosmetics » ?
- La propriétaire souhaite-t-elle une marque ombrelle, et qui fournit le nom, logo et texte approuvés ?
- Quelles règles d'expédition/retour/garantie diffèrent entre familles, et où seront vendus les articles ?

## Limite

Cette proposition est un audit d'architecture et de contenu basé sur le dépôt ; elle ne vérifie ni un assortiment réel, ni les exigences légales propres à une future famille. Les choix de marque et les produits réels restent à fournir et valider.
