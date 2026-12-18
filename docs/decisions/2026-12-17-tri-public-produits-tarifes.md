# Tri public des produits tarifés

- Date : 2026-12-17
- Statut : approuvé par le propriétaire
- Contexte : les produits sans prix courant occupaient les premières positions du catalogue public, reléguant les produits commandables en fin de liste et les tenant hors des sections d’accueil limitées aux premiers résultats.
- Décision : l’API publique place d’abord les produits dont le prix courant est renseigné. Dans chacun des deux groupes (tarifés et sans prix), l’ordre reste du plus récent au plus ancien, avec l’identifiant comme départage stable.
- Portée : ce tri s’applique aux listes publiques paginées et à leurs filtres. Les pages de détail ne changent pas. Un prix promotionnel seul ne suffit pas à classer un produit comme tarifé : le prix courant reste la référence.
- Motif : rendre les produits tarifés visibles plus tôt, sans retirer du catalogue ceux dont le prix doit encore être confirmé.
