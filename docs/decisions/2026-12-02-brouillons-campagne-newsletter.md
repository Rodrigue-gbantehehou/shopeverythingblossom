# Brouillons de campagne newsletter

- Date : 2026-12-02
- Statut : approuvé pour le périmètre brouillon et aperçu uniquement

## Décision

L'administration peut créer et modifier des brouillons de campagne avec contenu anglais requis et français facultatif. L'aperçu de destinataires retourne seulement des nombres par langue. Il compte les abonnés dont le consentement est confirmé (`confirmedAt` présent) et qui ne se sont pas désinscrits (`unsubscribedAt` absent). Il ne retourne aucune adresse.

Aucune route d'envoi, programmation ou export de destinataires n'est ajoutée. Le statut reste `draft` et les réponses indiquent `sendEnabled: false`.

## Motif et conditions restantes

Le propriétaire a demandé la gestion complète, mais les règles de coupon/offre, le checkout, les conditions de confidentialité et la configuration de délivrabilité ne sont pas tous définis/validés. Le brouillon et le comptage permettent de préparer le contenu sans déclencher d'envoi ou promettre une offre. La levée du blocage d'envoi nécessite une décision ultérieure explicite ainsi que les conditions opérationnelles correspondantes.
