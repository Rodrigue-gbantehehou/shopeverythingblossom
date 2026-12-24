# Intégration FedaPay en production

- Date : 2026-12-18
- Statut : approuvé par le propriétaire
- Motif : utiliser le compte FedaPay Live pendant l'activation du compte Kkiapay, et permettre ensuite de choisir le prestataire activé dans les réglages commerciaux.

## Décision

- FedaPay est ajouté comme prestataire distinct de Kkiapay. L'intégration conserve les deux adaptateurs ; le propriétaire active et choisit le prestataire dans l'administration.
- Le checkout FedaPay utilise le paiement par redirection FedaPay avec le montant XOF recalculé par le backend.
- Le backend conserve la clé API secrète et le secret de signature propre au webhook. Le navigateur ne reçoit jamais ces secrets.
- Le paiement ne devient confirmé qu'après signature de webhook valide et relecture serveur-à-serveur de la transaction, avec rapprochement de la référence de commande, du montant et de XOF.
- L'activation Live attend la configuration de la clé API Live et la création du webhook public HTTPS FedaPay. L'endpoint attendu est `https://api.shopeverythingblossom.com/api/v1/payment-webhooks/fedapay`; les événements de transaction approuvée, déclinée et annulée doivent lui être envoyés.
- Le propriétaire pourra désactiver FedaPay et activer Kkiapay lorsque ce compte sera prêt. Aucun credential n'est versionné.

## Conséquences

- L'API et le checkout acceptent `fedapay` comme choix de fournisseur.
- Les clés sont saisies dans Réglages commerciaux > Prestataires de paiement et enregistrées de façon chiffrée en écriture seule.
- La mise en production nécessite les secrets de webhook `wh_live_...` associés exactement à l'endpoint Live.
- Un test de paiement Live ne doit être réalisé qu'après déploiement du backend, configuration du webhook et validation du compte marchand FedaPay.
