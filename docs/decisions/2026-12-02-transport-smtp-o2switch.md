# Transport SMTP o2switch

- **Date :** 2026-12-02
- **Statut :** approuvé par le propriétaire
- **Contexte :** le propriétaire a fourni les paramètres Mail Client cPanel pour l'envoi des courriels transactionnels de la boutique.

## Décision

- Utiliser `avatar.o2switch.net` comme serveur SMTP sortant.
- Utiliser SSL/TLS implicite via SMTP sur le port `465` (`smtps://`).
- Authentifier avec l'adresse complète de la boîte et son mot de passe.
- Utiliser la boîte vérifiée comme expéditeur (`MAILER_FROM_ADDRESS`) et `Shop Everything Blossom` comme nom d'expéditeur.
- Garder le mot de passe et les identifiants de boîte dans cPanel ou `api/.env.local`, jamais dans Git. Encoder en URL les valeurs d'identification insérées dans `MAILER_DSN` (par exemple `@` devient `%40`).

Les ports IMAP `993` et POP3 `995` servent à la réception dans un client de messagerie; ils ne configurent pas Symfony Mailer.

## Conséquences et vérification

Le modèle `api/.env.production.example` et la procédure de déploiement décrivent le transport. L'envoi réel reste à vérifier après saisie du mot de passe de boîte sur le serveur; aucun identifiant ni courriel de test n'a été utilisé dans cette modification.
