# Configuration évolutive du commerce par le propriétaire

- Date : 2026-12-03
- Statut : approuvé par le propriétaire
- Motif : le propriétaire du site doit pouvoir configurer les règles opérationnelles depuis l'administration sans demander au développeur de modifier le code pour chaque changement.

## Règle

- L'administration permet de renseigner les méthodes de livraison, leurs tarifs par marché, devises et délais éventuels, les marchés desservis, les moyens de paiement disponibles et les politiques d'annulation/remboursement publiées.
- Les paramètres commerciaux appartiennent au propriétaire. Aucun pays, tarif, délai, devise ou texte de politique n'est présumé ni prérempli comme vérité commerciale.
- Le bouton d'ouverture du checkout exprime une décision du propriétaire, mais ne peut pas contourner les contrôles serveur : tous les moyens proposés doivent avoir un adaptateur et une configuration valides; les montants et le marché sont revérifiés côté serveur.
- Le domaine checkout dépend d'une interface de fournisseur de paiement et d'un registre d'adaptateurs. La logique commande/panier ne dépend pas directement de Flutterwave, Kkiapay ou d'un autre fournisseur. Un nouveau fournisseur s'ajoute par un adaptateur conforme au contrat commun.
- Les clés de fournisseur peuvent être saisies dans l'admin par une personne autorisée. Elles sont chiffrées en base avec une clé maîtresse disponible uniquement dans l'environnement serveur; elles ne sont jamais renvoyées par l'API ni exposées au frontend. Les rotations et suppressions sont explicites.
- Le système ne conserve aucune donnée brute de carte. Chaque adaptateur initie le paiement côté serveur, vérifie le statut auprès du fournisseur et traite les notifications de façon idempotente.
- Les remboursements restent exécutés manuellement par un administrateur. L'application peut enregistrer leur suivi, mais ne déclare pas qu'un prestataire a remboursé sans preuve de son API.
- Les permissions `commerce_settings.read/manage` sont ajoutées par migration et attribuées au rôle intégré `super_admin`; l'administrateur peut les attribuer aux autres rôles selon sa politique d'accès.

## Règle de livraison mise à jour

La saisie de méthodes et tarifs de livraison n'est plus une responsabilité de l'administration : la livraison et son montant sont convenus avec le client après sa commande, selon la décision [`2026-12-05-livraison-organisee-apres-commande.md`](2026-12-05-livraison-organisee-apres-commande.md). Les autres réglages commerciaux, notamment l'accès au checkout et les identifiants du prestataire, restent administrables.

## Limites

Cette décision autorise la configuration par l'administration; elle ne valide aucun montant, marché, délai, texte de politique, compte marchand ou secret réel. Le propriétaire les renseignera dans l'interface. Le checkout reste fermé tant qu'un adaptateur configuré et vérifié ainsi que les règles nécessaires ne sont pas prêts.
