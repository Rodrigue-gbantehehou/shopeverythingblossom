# Choix des moyens de paiement et règle de livraison

- Date : 2026-12-02
- Statut : choix produit confirmé ; règle de livraison tarifée remplacée le 2026-12-06 par [`2026-12-05-livraison-organisee-apres-commande.md`](2026-12-05-livraison-organisee-apres-commande.md)
- Motif : cadrer le checkout sans inventer de frais, délais ou accès marchand.

## Choix confirmé

- Le choix initial Flutterwave et Kkiapay pour tous les marchés est historique ; le statut actuel du fournisseur est décrit dans `docs/project-status.md`.
- Le propriétaire indique qu'une commande est livrée après confirmation du paiement.
- La livraison et son montant sont convenus directement avec le client après la commande ; aucun tarif n'est ajouté au paiement en ligne selon la décision du 2026-12-06.

## Conséquences

- Le checkout reste désactivé tant que les tarifs/délais et devises acceptées ne sont pas configurés.
- Une intégration devra initier le paiement côté serveur, vérifier la transaction côté serveur et traiter les notifications sans faire confiance au seul retour navigateur.
- Les identifiants marchands et secrets seront configurés dans l'environnement sécurisé du backend ; ils ne doivent pas être transmis dans le chat ni enregistrés dans Git.
- Les politiques de livraison, remboursement et retour ne seront publiées qu'après validation de leurs textes et règles.
