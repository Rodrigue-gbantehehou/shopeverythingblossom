# Réouverture des réglages commerciaux

- Date : 2026-12-18
- Statut : approuvé par la demande du propriétaire de retrouver la page de configuration FedaPay Live.
- Motif : le composant des réglages commerciaux existait, mais n’était relié à aucune rubrique du menu d’administration.

## Décision

- Ajouter « Réglages commerciaux » au groupe Réglages de l’administration.
- Afficher l’écran aux comptes ayant `commerce_settings.read`; autoriser l’enregistrement seulement avec `commerce_settings.manage`.
- Conserver les contrôles d’accès API et le stockage chiffré en écriture seule des credentials.
