# Soumission des avis clients

- Date : 2026-12-05
- Statut : proposition implémentée localement, à valider par le propriétaire

## Contexte

Le catalogue permet déjà de consulter les avis approuvés et l'administration de les modérer, mais la boutique n'avait aucun parcours de soumission. Le checkout et le suivi d'achat ne permettent pas de vérifier qu'un auteur a acheté le produit.

## Proposition

- Un client doit être connecté à un compte dont l'adresse e-mail est vérifiée pour soumettre un avis.
- Chaque avis créé reste en attente jusqu'à sa modération dans l'administration ; seuls les avis approuvés sont publics.
- La boutique ne prétend pas qu'un achat a été vérifié et n'affiche aucun badge « achat vérifié ».

## Motif et conséquences

Cette règle utilise l'identité client déjà disponible et le workflow de modération existant, sans fabriquer d'avis ni de preuve d'achat. Si le propriétaire souhaite autoriser les avis invités ou exiger un achat vérifié, cette politique devra être décidée et implémentée séparément.
