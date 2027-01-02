# Manuel d'utilisation et document de livraison : point de reprise

- Date : 2027-01-02
- Statut : en pause, rien de rédigé, aucune capture prise

## Demande

1. Un manuel complet avec captures, assez simple pour un lycéen, pour que la cliente gère le site seule.
2. Un document de livraison que la cliente signe après la livraison. En pause jusqu'au feu vert d'Abdoul.

À respecter : le paiement est livré tel quel (FeexPay). Le Ghana et la carte Visa / Mastercard ne font pas partie de la livraison ; ne rien promettre à ce sujet.

## Déjà repéré

- Écrans de l'admin (`frontend/src/lib/admin-access.ts`) : tableau de bord, commandes, produits, catégories, stock, clients, messages, avis, pages, FAQ, bannières, médias, codes promo, newsletter, réglages commerciaux, équipe et rôles.
- Écrans lus dans le code : tableau de bord, détail d'une commande (expédition, annulation, remboursement), stock, liste des commandes, clients, codes promo et une partie des médias.
- Écrans client : accueil, boutique, fiche produit, panier, paiement, compte, commandes, favoris.

## Reste à faire

1. Lire les écrans restants : produits, catégories, pages, FAQ, bannières, newsletter, équipe, réglages.
2. Lancer une copie locale avec une base temporaire et des données d'essai, jamais le site en ligne.
3. Prendre les captures, sans donnée réelle de client.
4. Choisir la langue (la cliente écrit en anglais), rédiger, puis relire page par page.

Attention : les images ajoutées dans l'admin local sont enregistrées dans `api/public/media`.
