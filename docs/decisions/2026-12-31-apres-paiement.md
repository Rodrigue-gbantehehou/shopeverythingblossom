# E-mails, reçu PDF et suivi après un paiement

- Date : 2026-12-31
- Statut : demandé par le propriétaire (e-mails après paiement, reçu en PDF avec Dompdf, une seule page « Paramètres »)

## Décision

- Quand une commande devient payée, le client reçoit un e-mail de confirmation avec un reçu PDF, dans sa langue. La boutique reçoit une alerte avec un lien vers la commande.
- Les adresses d'alerte se règlent dans l'administration : « Paramètres », onglet « Alertes de commande ». Rien n'est envoyé à la boutique tant qu'aucune adresse n'est enregistrée et activée.
- « Paramètres » remplace « Équipe » dans le menu et contient trois onglets : membres, rôles, alertes. Les réglages commerciaux restent masqués.
- Le numéro de commande s'affiche à l'écran après le paiement.
- Une commande payée passe à « Expédiée » puis « Livrée » quand toutes ses expéditions ont atteint cette étape. Une commande non payée, ou payée en double et à rembourser, ne peut plus recevoir d'expédition.
- Clients, avis et messages de contact ont une page « Voir », comme les commandes.

## Règles

- L'envoi est inscrit dans `order_notification` dans la même transaction que le paiement. Une clé unique par commande et par type empêche les doublons, que la confirmation vienne du webhook, de la page ou de la tâche planifiée.
- L'e-mail part après la réponse HTTP. En cas d'échec, `app:payments:expire-pending` le retente après 5 min, 15 min, 1 h, 4 h et 12 h. Aucun worker ni cron supplémentaire.
- Si le processus s'arrête entre l'envoi et son enregistrement, l'e-mail peut partir une seconde fois au prochain essai.
- Un échec d'e-mail ou de PDF ne modifie jamais la commande. Le journal ne contient ni adresse ni contenu.
- Le reçu n'est pas une facture : ni IFU ni RCCM. Les coordonnées viennent du premier paragraphe de la page « Contact » publiée.
- `templates/pdf/base.html.twig` et `PdfRenderer` servent de base à tout futur PDF. Ressources distantes, PHP et JavaScript y sont désactivés. Les tableaux remplacent flex et grid, que Dompdf ne gère pas.
- Les alertes utilisent les permissions `commerce_settings.read` et `commerce_settings.manage`.
- Les commandes payées avant cette version ne déclenchent aucun e-mail.

## Mise en ligne

Dans `api/` : `composer install`, migration `Version20261231110000`, vidage du cache. L'extension PHP `gd` est requise pour le logo du reçu ; sans elle, le nom de la boutique le remplace.
