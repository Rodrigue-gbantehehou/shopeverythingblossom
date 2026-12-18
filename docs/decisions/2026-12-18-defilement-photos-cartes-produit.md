# Défilement des photos dans les cartes produit

- Date : 2026-12-18
- Statut : approuvé par le propriétaire
- Contexte : les cartes produit peuvent contenir plusieurs photos, mais la vitrine n’en montrait qu’une jusqu’à l’action manuelle ; le compteur de photos était jugé inutile.

## Choix

- Les photos disponibles dans la galerie API d’un produit défilent automatiquement dans la carte produit, toutes les quatre secondes.
- Le défilement commence quand la carte entre dans la zone visible, s’arrête au survol ou au focus clavier, et respecte la préférence système de réduction du mouvement.
- Les boutons précédent/suivant et le geste tactile restent disponibles.
- Aucun compteur de position ou de nombre de photos n’est affiché.
- Seules les photos de la carte changent ; le rail « La collection » reste manuel.

## Conséquences

- La même carte étant réutilisée dans la boutique, l’accueil, les recommandations et les listes enregistrées, son comportement est commun à ces emplacements.
- Le catalogue et les photos continuent de provenir de l’API.
