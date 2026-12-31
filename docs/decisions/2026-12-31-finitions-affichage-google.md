# Finitions : photos, bandeau cookies, Google, newsletter

- Date : 2026-12-31
- Statut : approuvé par le propriétaire (« Tout corriger, newsletter masquée »).

## Affichage

- Photos de l'accueil et des fiches de liste : cadre 14:17, un dixième de la photo coupé au plus. L'espace restant est rempli par la même photo floutée (`components/whole-photo.tsx`).
- Téléphone : bandeau cookies plus court, « Refuser » et « Accepter » côte à côte, même taille et même couleur.

## Google

- Une page ou un produit absent répond 404, un ancien nom de produit répond 308. L'écran d'attente global (`loading.tsx`) l'empêchait : il est remplacé par une ligne en haut de l'écran pendant le changement de page. Ne pas remettre de `loading.tsx` au-dessus de pages qui peuvent répondre 404 ou rediriger.
- Si l'API est en panne, la fiche produit affiche une erreur, pas une 404 : Google ne doit pas oublier la page.
- `/orders` et `/order-tracking` mènent aux commandes du compte.
- `x-default` (anglais), titres sans nom de boutique répété, données Organization (nom, logo et adresse du site seulement), fil d'Ariane, marque et référence (identifiant du produit) dans Product.
- Image de partage et `favicon.ico` : produits par `frontend/scripts/make-share-image.mjs` à partir du logo et de vraies photos de produits.

## Newsletter

- L'administration ne montre plus que la liste des inscrits et son export CSV. Les brouillons de campagne ne partaient jamais : leur écran est masqué, sans rien supprimer (données, API et composant conservés).
- Rôles : le niveau « Gérer » de la rubrique Newsletter n'est plus proposé, sauf aux rôles qui l'ont déjà. Aucun droit n'est retiré.
