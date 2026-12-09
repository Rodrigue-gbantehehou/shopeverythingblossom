# Paramètres commerciaux administrables et connecteurs de paiement

- Date : 2026-12-03
- Statut : approuvé
- Motif : le propriétaire configure lui-même les paramètres d’exploitation depuis l’administration; le développeur fournit un cadre extensible et sécurisé.

## Réglages administrables

- Les marchés existants (`SalesMarket`) sont sélectionnés par UUID, sans saisir de destinations arbitraires.
- Le propriétaire peut créer plusieurs méthodes de livraison, chacune liée à un ou plusieurs marchés, avec gratuité ou tarif fixe, devise cohérente avec les marchés, libellés anglais/français et état actif.
- L’administration permet de saisir les politiques d’annulation et de remboursement en anglais et français. Leur publication et leur application effective sont une décision de l’exploitant.
- Le propriétaire peut activer/désactiver le checkout et configurer les fournisseurs disponibles dans le registre. Cette préférence n’ouvre pas le checkout si des prérequis techniques ou commerciaux sont absents.

## Secrets marchands

- Les clés secrètes PSP sont saisies par un administrateur autorisé mais ne sont jamais relues dans l’API.
- Les secrets sont chiffrés avec AES-256-GCM avant leur persistance. La clé racine `COMMERCE_SETTINGS_ENCRYPTION_KEY` est une variable d’environnement backend séparée, base64 d’exactement 32 octets; elle ne doit jamais être stockée dans la base ni dans Git.
- Les réponses d’administration exposent uniquement les indicateurs `secretConfigured` et `webhookSecretConfigured`. Le remplacement d’un secret est write-only; un indicateur explicite permet de le supprimer.
- Sans clé racine valide, les credentials ne peuvent pas être enregistrés/utilisés et le checkout reste fermé.

## Connecteurs et confirmation de paiement

- Un adaptateur de paiement est enregistré avec un identifiant stable et des métadonnées de champs; le checkout choisit un adaptateur via le registre, sans branchement conditionnel par fournisseur dans le domaine commande.
- Un retour navigateur/URL de redirection ne confirme jamais un paiement et ne peut jamais marquer une commande `paid`.
- Seul un webhook authentifié/signé, suivi d’une vérification serveur auprès du PSP du montant, de la devise, de la référence de transaction et de la commande, peut confirmer le paiement.
- La réception d’événements est idempotente : les doublons/relectures sont sans effet; l’événement vérifié, l’état de paiement et la transition de commande sont enregistrés en transaction.
- Les connecteurs Flutterwave et Kkiapay ne sont pas encore implémentés par ce socle de configuration; `checkoutSupported` reste faux tant que ces garanties n’existent pas dans chaque adaptateur.

## Mise à jour de livraison — 2026-12-06

Les méthodes et tarifs de livraison ne sont plus administrés ni proposés au checkout. La boutique convient des modalités et du montant directement avec le client après la commande; voir [`2026-12-05-livraison-organisee-apres-commande.md`](2026-12-05-livraison-organisee-apres-commande.md). Les paramètres de checkout et de paiement décrits ci-dessus restent administrables.
