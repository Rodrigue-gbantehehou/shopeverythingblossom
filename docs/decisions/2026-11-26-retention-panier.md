# Proposition — conservation du panier

- Date : 2026-11-26
- Statut : proposée, non encore validée par le propriétaire
- Proposition : conserver un panier pendant 30 jours depuis sa création ou sa dernière modification ; durée configurable avec `CART_TTL`.
- Identité du panier invité : cookie aléatoire `HttpOnly`, `Secure`, `SameSite=Lax` ; seule l'empreinte SHA-256 est persistée.

## Motif

La durée permet de persister un panier entre visites sans transformer le panier en réservation de stock. Le stock est vérifié au moment des modifications et devra l'être de nouveau lors du checkout.

## Conséquence en attente

Confirmer ou modifier la durée avant le déploiement. Le nettoyage physique des paniers expirés pourra être ajouté après validation du besoin d'exploitation.
