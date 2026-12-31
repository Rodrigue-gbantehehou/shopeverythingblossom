# Accueil : bande d'informations, « Nos produits » et routine

- Date : 2026-12-31
- Statut : approuvé par le propriétaire. Il a demandé de ne pas changer le hero (carrousel, tuiles, catégories).

Sous le hero, dans l'ordre :

1. « Nos produits » : autant de colonnes que de produits jusqu'à cinq, sans case vide en fin de ligne (`homeGridSize`, `lib/home.ts`).
2. Routine : lue dans la description du premier produit en stock, avec prix et photo, qui contient au moins deux lignes « Étape 1 - Laver : … » (« Step 1 - Wash: … » en anglais). Sans ce format, ou si une étape parle d'éclaircir la peau, la section ne s'affiche pas.
3. Bande d'informations : livraison, paiement mobile money, aide WhatsApp. Les destinations sont celles de la FAQ publiée : modifier les deux ensemble (`homeFact…` dans `lib/i18n.ts`). Ne pas y annoncer la carte bancaire, un délai ou un prix. Elle ne doit pas toucher le bloc catégories du hero (demande du propriétaire).
4. FAQ.

Le fond de la FAQ rejoint le pied de page : la marge du pied de page est retirée quand la page d'accueil finit par la FAQ (`site-footer.module.css`). Les autres pages la gardent.
