# Décision — modale newsletter et offre de première commande

- Date : 2026-11-29
- Statut : approuvé par la demande explicite du propriétaire.
- Contexte : le propriétaire demande une modale avec un portrait de femme africaine, une inscription à la newsletter et une offre de réduction pour un premier achat.

## Choix

- Afficher une modale responsive après un court délai, une fois par session tant que la personne ne l'a pas fermée.
- Présenter l'offre propriétaire : réduction de 10 % sur la première commande du site ou le premier achat en boutique, avec code transmis par e-mail après inscription.
- Conserver les textes français fournis et proposer une version anglaise, l'anglais restant la langue par défaut du site.
- Garder l'image éditoriale distincte des visuels du catalogue. La provenance et la licence du portrait local doivent être confirmées avant publication ; elles ne sont pas documentées dans le dépôt.
- La route publique newsletter enregistre l'adresse normalisée, la langue et l'heure du consentement, avec réponse générique et limitation à cinq requêtes/minute/IP.
- Tant que l'envoi e-mail et la validation/rédemption des coupons ne sont pas raccordés, l'interface indique qu'aucun code n'a été envoyé. Ne pas annoncer une inscription finalisée côté marketing avant ce raccordement.

## Conséquences

- Le pop-up est limité à une apparition par session après fermeture.
- L'inscription est enregistrée en base, mais l'e-mail de confirmation/code n'est pas envoyé et le code n'est pas encore applicable au checkout.
- Le contrat de la remise (code, cumulabilité, durée et exceptions) reste à préciser avant l'activation commerciale de l'envoi de codes.

> Mise à jour du 2026-12-06 : les règles commerciales de l'offre en ligne ont été approuvées dans [`2026-12-06-offre-newsletter-bienvenue.md`](2026-12-06-offre-newsletter-bienvenue.md). Elles remplacent la portée « site ou boutique » ci-dessus. L'émission du code reste conditionnée à l'activation du checkout et à l'envoi des courriels.
