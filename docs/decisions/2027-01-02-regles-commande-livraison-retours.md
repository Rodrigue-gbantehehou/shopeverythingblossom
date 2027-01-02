# Règles de commande, livraison, annulation et remboursement

- Date : 2027-01-02
- Statut : règles fournies par la boutique et transmises par le propriétaire ; publication en ligne non réalisée

## Règles

- La boutique livre dans cinq pays : Bénin, Togo, Nigeria, Ghana et Côte d'Ivoire. La mention « autres destinations » est retirée.
- Le produit se paie en ligne ; la livraison se paie à l'arrivée du colis. La boutique appelle le client pour confirmer les frais avant l'envoi.
- Délais, frais estimés, annulation (2 heures), remboursement et remplacement (24 heures, vidéo) : le texte de référence est dans `api/src/Command/PublishShopPoliciesCommand.php`.
- Les pages Livraison, Retours et Conditions sont écrites. Confidentialité et Mentions légales s'y ajoutent, à la demande du propriétaire : elles décrivent ce que le site fait réellement et reprennent les coordonnées déjà publiées.
- Les pages Livraison, Retours, Conditions, Confidentialité et Mentions légales affichent la date de leur dernier enregistrement. La boutique les modifie dans l'administration, menu Pages.
- Les Conditions et les Mentions légales ne citent ni dénomination légale, ni immatriculation, ni droit applicable : ces informations ne sont pas sur le site.

## Mise en ligne

Après déploiement du code, depuis `api` : `php bin/console app:content:publish-policies --env=prod --no-interaction`.
La commande publie les cinq pages et remplace quatre réponses de la FAQ. Elle garde tout texte déjà publié ou modifié dans l'administration.

Dans le texte d'une page, une ligne « ## Titre » donne un titre et les lignes « - » donnent une liste.
