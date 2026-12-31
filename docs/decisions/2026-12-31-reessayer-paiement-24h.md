# Réessayer le paiement d'une commande pendant 24 heures

- Date : 2026-12-31
- Statut : approuvé par le propriétaire (option « Bouton Réessayer pendant 24 h »)

## Décision

- Une commande dont le paiement a échoué ou expiré reste 24 heures dans l'historique du client, avec le statut « Paiement non abouti » et un bouton « Réessayer le paiement ». Les 24 heures partent de la création de la commande. Ensuite, la commande quitte l'historique du client ; l'administration garde tout.
- Le nouvel essai porte sur la même commande : une seule ligne et un seul numéro, quel que soit le nombre d'essais.
- Un paiement encore en attente affiche « Paiement en cours de vérification », sans bouton.
- Seul le propriétaire connecté de la commande peut la payer. Une commande payée, annulée, remboursée ou de plus de 24 heures est refusée par le serveur. Le parcours des invités ne change pas.

## Règles de sécurité du paiement

- Avant un nouvel essai, les essais précédents sont relus chez FeexPay. S'ils sont payés, aucun nouvel envoi n'a lieu ; si la lecture échoue, le client est invité à réessayer plus tard.
- Le stock est contrôlé et réservé à nouveau. Le prix, les promotions et le taux du naira sont recalculés. Si le total a changé, l'ancien et le nouveau sont affichés et le client doit accepter le nouveau.
- Si deux essais finissent payés, la commande n'est expédiée qu'une fois : l'administration signale le second paiement à rembourser (`failureCode: refund_due`).

## Textes

La vérification des types échoue si un texte de `frontend/src/lib/i18n.ts` n'existe que dans une des deux langues.
