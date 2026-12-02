# Décision technique — désinscription newsletter

- Date : 2026-12-02
- Statut : implémenté pour la gestion du consentement; l'envoi de campagnes reste désactivé.
- Contexte : la décision du 2026-11-29 demande que la désinscription soit raccordée avant l'activation des e-mails promotionnels.

## Choix

- Générer un jeton HMAC-SHA256 à partir de l'UUID d'abonné et d'un secret de version aléatoire stocké par abonné.
- Signer avec le secret applicatif; faire tourner le secret de version après désinscription et réinscription afin de révoquer les anciens liens.
- Placer le jeton dans le fragment de l'URL frontend, le retirer après chargement, puis envoyer en POST uniquement après confirmation explicite de l'utilisateur. L'ouverture automatique par un scanner de messagerie ne modifie pas le consentement.
- Répondre de façon générique que le lien a été traité, que l'abonné existe ou non. Limiter le endpoint à dix demandes par heure et par IP.
- Exposer une méthode backend pour générer le lien de désinscription à ajouter aux futurs e-mails newsletter.

## Conséquences et limites

- La route de désinscription est opérationnelle sans envoyer de courriel de marketing.
- Le jeton n'expire pas; il reste révoqué à la première désinscription ou à la réinscription. La rotation du secret applicatif invalide également les jetons actifs.
- Aucun e-mail newsletter ni code de remise n'est envoyé avant le raccordement du checkout et la confirmation de la durée, du cumul et des exceptions du coupon.
