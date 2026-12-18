# Illustrations vectorielles obligatoires pour les catégories

- Date : 2026-12-17
- Statut : approuvé par le propriétaire
- Contexte : les images et les initiales utilisées comme solution de repli ne représentent pas clairement les catégories. Le propriétaire demande une illustration adaptée, choisie à la création de chaque catégorie.
- Décision : l’administration propose un catalogue bilingue d’icônes vectorielles dessinées pour la boutique. Une icône doit être choisie lors de la création et de chaque modification de catégorie. Le storefront, l’accueil, la liste des catégories et l’administration affichent cette icône ; aucune photo de catégorie ni photo de produit ne sert d’illustration de catégorie. Beauté utilise un portrait stylisé, sacs et accessoires un sac, et chaussures une chaussure.
- API : les routes de catégories exposent la clé d’icône et exigent une clé lors de la création ou de la mise à jour. `imagePath` n’est plus exposé ni accepté par ces routes.
- Données historiques : les anciennes catégories sans clé affichent provisoirement l’icône générique du catalogue jusqu’à ce que le propriétaire leur choisisse une illustration. Le code ne déduit pas de correspondance depuis un nom ou une image. La colonne de base contenant les anciens chemins d’image reste inutilisée afin de conserver les données existantes sans migration destructive.
- Conséquences : pas de dépendance à un service d’icônes distant, de téléversement ni de licence d’images pour illustrer les catégories ; les icônes restent légères, localisées et accessibles.
