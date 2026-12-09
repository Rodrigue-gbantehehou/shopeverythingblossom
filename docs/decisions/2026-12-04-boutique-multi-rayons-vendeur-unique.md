# Boutique multi-rayons à vendeur unique

- Date : 2026-12-04
- Statut : approuvé par le propriétaire
- Motif : le propriétaire confirme qu’il vendra plusieurs types de produits qui lui appartiennent, et ne souhaite pas accueillir d’autres vendeurs.

## Décision

- La boutique est un commerce à vendeur unique : les produits, le stock et les commandes relèvent du propriétaire. Aucun compte vendeur tiers, espace vendeur, commission ou catalogue multi-marchands n’est prévu.
- Le catalogue doit pouvoir présenter plusieurs rayons. Les catégories racines publiées dans l’API représentent les rayons ; leurs enfants représentent les catégories et sous-catégories. Les noms, traductions, images et rattachements restent gérés dans le catalogue API et son administration.
- Le nom, le logo, le domaine et les coordonnées actuels restent inchangés tant que le propriétaire ne demande pas leur évolution.
- Le propriétaire a demandé plusieurs rayons supplémentaires sans fournir de liste détaillée. Un premier ensemble de rayons généraux (maison/cuisine, électronique/accessoires, chaussures, sacs/accessoires, bébé/enfants) est ajouté comme structure modifiable ; aucun produit ou stock fictif n'est créé. Les futurs rayons spécifiques restent à définir à partir de l'assortiment réel.
- Le modèle produit reste commun pour le moment. Des types et caractéristiques propres à un rayon ne seront conçus qu’après réception d’exemples de produits et de leurs informations réelles.
- Les politiques d’expédition et de paiement déjà confirmées continuent de s’appliquer ; leurs paramètres techniques de production restent à configurer selon les décisions existantes.

## Conséquences immédiates

- La vitrine emploie des textes génériques et présente les rayons renvoyés par l’API, sans remplacer le hero produit ni modifier son animation automatique.
- L’administration des catégories existante sert à créer les rayons racines et leurs sous-catégories. Aucune nouvelle table de vendeurs n’est requise.
- Le filtre catalogue sélectionné sur un rayon comprend ses sous-catégories afin que les produits classés dans celles-ci apparaissent aussi dans le résultat du rayon.
- La spécification maître, historiquement centrée sur les cosmétiques, doit être interprétée selon cette décision plus récente pour le périmètre commercial. La palette et les éléments de marque Blossom restent en vigueur.

## Informations encore nécessaires pour les évolutions suivantes

- Liste des rayons à lancer et exemples de produits réels pour chacun.
- Caractéristiques descriptives et options qui doivent être saisies et filtrées par rayon.
- Confirmation éventuelle d’un nouveau nom de marque ou d’un logo couvrant l’ensemble des rayons.
