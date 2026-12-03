# Choix des moyens de paiement et règle de livraison

- Date : 2026-12-02
- Statut : choix produit confirmé ; intégration et paramètres opérationnels en attente
- Motif : cadrer le checkout sans inventer de frais, délais ou accès marchand.

## Choix confirmé

- Le checkout devra proposer Flutterwave et Kkiapay à tous les marchés activés.
- Le propriétaire indique qu'une commande est livrée après confirmation du paiement.
- Une même règle de livraison doit s'appliquer partout ; le tarif exact et le délai ne sont pas encore fournis.

## Conséquences

- Le checkout reste désactivé tant que les tarifs/délais et devises acceptées ne sont pas configurés.
- Une intégration devra initier le paiement côté serveur, vérifier la transaction côté serveur et traiter les notifications sans faire confiance au seul retour navigateur.
- Les identifiants marchands et secrets seront configurés dans l'environnement sécurisé du backend ; ils ne doivent pas être transmis dans le chat ni enregistrés dans Git.
- Les politiques de livraison, remboursement et retour ne seront publiées qu'après validation de leurs textes et règles.
