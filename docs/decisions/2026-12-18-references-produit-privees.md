# Références privées du catalogue

- Date : 2026-12-18
- Statut : approuvé par le propriétaire
- Contexte : le champ « Code produit » de l’administration pouvait contenir un code-barres ou une référence de gestion. La réponse publique du catalogue le renvoyait et la fiche l’affichait.

## Choix

- Les codes-barres et références de gestion sont conservés dans le stockage et les réponses d’administration protégées par permission.
- Les endpoints publics de liste et de détail ne renvoient plus le champ `barcode`. La recherche publique porte seulement sur le nom localisé et la marque, pas sur les références ou les slugs de stockage.
- Les suffixes de code-barres connus dans les slugs issus des imports sont retirés de la représentation publique du slug. L’identifiant UUID de catalogue reste une référence publique nécessaire au routage et ne confère aucun droit d’accès.
- Les fiches produit n’affichent plus de « code produit ».
- Toute nouvelle référence interne doit être traitée comme confidentielle et ne doit pas être ajoutée aux champs publics (nom, slug, description, URL source ou texte alternatif).

## Conséquences

- La référence reste disponible à l’administration et pour la déduplication des imports.
- Le catalogue client continue d’identifier les produits avec UUID et slug public ; chaque endpoint privé conserve ses contrôles d’autorisation côté serveur.
- Cette modification réduit l’exposition des identifiants de catalogue ; elle ne remplace pas un audit global ni les contrôles d’accès.
