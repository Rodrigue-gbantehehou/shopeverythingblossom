# Annuler une commande et noter un remboursement

- Date : 2026-12-31
- Statut : approuvé par le propriétaire (« fais les trois corrections »).

## Règles

- L'annulation se fait dans la page « Voir » de la commande, avec le droit « Commandes : Gérer », un motif et une confirmation. Aucune page ni entrée de menu nouvelle.
- Le motif reste dans l'administration (historique de la commande et journal d'activité). Il n'est jamais montré au client.
- Elle est possible tant que rien n'est expédié : statuts `pending`, `processing` et `paid_stock_review`. Un seul colis expédié suffit à la refuser. Une commande annulée ne peut plus être expédiée.
- Commande non payée : FeexPay est interrogé d'abord. S'il ne répond pas, rien n'est annulé. Si le client vient de payer, l'administrateur est prévenu et décide à nouveau.
- Commande non payée annulée : `cancelled`. Commande payée annulée : `cancelled_refund_due` (« Annulée, à rembourser »).
- Un paiement qui arrive après l'annulation fait passer la commande à `cancelled_refund_due`, avec une ligne dans l'historique et les e-mails « à rembourser ». Le stock ne bouge pas.
- **Le site n'envoie jamais d'argent.** Le commerce rembourse lui-même, puis note le montant, la date, le moyen et la référence (facultative en espèces). La commande passe à `refunded`.
- Un remboursement au plus par paiement (`order_refund`, clé unique). Il ne peut pas dépasser le paiement reçu.
- Un second paiement d'une commande valide se note de la même façon, sans annuler la commande.

## Stock

`order_item.stock_taken` garde la quantité vraiment retirée du stock par une commande payée. L'annulation rend cette quantité une seule fois. Quand un paiement tardif n'a rien pris, rien n'est rendu.
Les commandes déjà en « Payée, vérifier le stock » au moment de la migration gardent 0 : on ne sait pas ce qui avait été retiré. L'historique indique alors qu'aucun article n'a été remis en stock.

## Deux actions en même temps

Chaque action verrouille d'abord la commande. L'annulation est refusée si le statut n'est plus celui que l'administrateur voyait. Vérifié avec quatre demandes simultanées : un seul effet.

## Chiffres

Le tableau de bord ne compte que les commandes payées ni annulées ni remboursées, y compris dans le total des ventes et les meilleures ventes.

## E-mails au client

Annulation et remboursement effectué, en anglais ou en français, seulement si l'envoi d'e-mails est réglé sur le serveur. Sinon rien n'est mis en attente.

## Mise en service

Migration `Version20261231200000` (une table et une colonne, aucune donnée effacée). Les pages « Retours » et « Conditions » sont à relire par le commerce pour y écrire ses propres règles.
