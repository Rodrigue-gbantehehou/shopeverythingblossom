# Proposition — hiérarchie des catégories

- Date : 2026-11-26
- Statut : proposée, non encore validée par le propriétaire
- Proposition : autoriser une catégorie à référencer une catégorie parente facultative (`parent_id`) et exposer `parentId` dans les réponses API.

## Motif

Cette structure permet au catalogue de représenter des familles et sous-familles sans créer une table ou un niveau fixe pour chaque profondeur. La relation est matérialisée dans la migration initiale et prise en charge par les routes publiques et administratives des catégories depuis le 2026-11-27 ; la règle métier reste proposée.

## Conséquence en attente

Confirmer ou refuser cette règle métier avant que le frontend ne s'appuie dessus. Si elle est refusée, retirer la relation et adapter l'API dans une migration ultérieure.
