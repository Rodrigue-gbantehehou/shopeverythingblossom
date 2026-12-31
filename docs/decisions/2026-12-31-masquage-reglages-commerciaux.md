# Réglages commerciaux masqués du menu d'administration

- Date : 2026-12-31
- Statut : approuvé par la demande du propriétaire (« masque Commerce settings de l'administration »).
- Remplace l'affichage au menu décidé dans [`2026-12-18-reouverture-reglages-commerciaux.md`](2026-12-18-reouverture-reglages-commerciaux.md).

## Décision

- « Réglages commerciaux » n'apparaît plus dans le menu, pour tous les comptes, en français et en anglais.
- L'écran reste accessible à `/fr/admin?section=commerce` ou `/en/admin?section=commerce`, car il ouvre et ferme le paiement en ligne.
- Les droits ne changent pas : `commerce_settings.read` pour voir, `commerce_settings.manage` pour enregistrer. Les réglages et l'API sont conservés.
