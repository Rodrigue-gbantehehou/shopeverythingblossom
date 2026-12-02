# Décision — stockage des traductions métier

- Date : 2026-11-26
- Statut : approuvée par le propriétaire
- Décision : stocker les contenus traduits dans des tables dédiées reliées à leurs ressources (ex. produit, catégorie), avec une entrée par locale.
- Cette règle concerne uniquement les ressources éditoriales localisables ; elle ne crée pas une table de traduction pour toutes les tables de la base.

## Conséquences

- Modéliser les traductions comme entités Doctrine dédiées, avec relation vers la ressource et unicité `(ressource, locale)`.
- Les endpoints renvoient la traduction de la locale sélectionnée par la négociation API, pas toutes les langues ensemble.
- Commandes, stocks, paiements, comptes, identifiants et autres données transactionnelles ne sont pas dupliqués par langue.
- Définir le comportement si une traduction manque pour une locale avant de finaliser le contrat produit.
