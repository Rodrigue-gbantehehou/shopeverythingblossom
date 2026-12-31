# Page de détail d'une commande dans l'administration

- Date : 2026-12-31
- Statut : approuvé par le propriétaire (choix « Une page séparée »)

## Décision

Dans la liste des commandes, le bouton « Edit » devient « View » / « Voir ». Il ouvre une page propre à la commande : `/{locale}/admin/orders/{id}`.

## Motif

« Edit » était trompeur : on ne modifie pas une commande, et le détail s'affichait sous la liste. Une page se lit bien sur téléphone et a sa propre adresse.

## Règles

- Lecture seule, avec la permission `orders.read` de la liste. L'enregistrement et le suivi d'une expédition demandent `orders.manage`.
- Le formulaire d'expédition n'apparaît que pour les commandes payées. Il est absent pour « Payée en double, à rembourser ». Les expéditions déjà enregistrées restent visibles.
- La page montre le réseau et la référence du paiement, jamais le numéro du payeur, une clé ou une donnée brute du prestataire.
- Le retour garde l'onglet, la recherche et les lignes chargées de la liste.
- `AdminDetailPage` et `AdminDetailCard` servent de base aux futures pages « Voir » des autres sections.
