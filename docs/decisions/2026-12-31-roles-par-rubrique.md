# Rôles : un niveau d'accès par rubrique

- Date : 2026-12-31
- Statut : approuvé par le propriétaire (choix « Une liste par rubrique », comme la fiche utilisateur d'Odoo)

## Décision

- Un rôle se règle rubrique par rubrique : « Aucun accès », « Voir » ou « Gérer ». « Gérer » inclut toujours « Voir ».
- Douze rubriques : tableau de bord (voir seulement), commandes, produits et stock, clients, avis, messages, contenu du site, médias, coupons, newsletter, paramètres, équipe et rôles.
- La fiche d'un rôle a deux onglets, « Droits d'accès » et « Membres ». Une personne peut avoir plusieurs rôles : ses droits s'additionnent, et ses autres rôles sont toujours affichés.
- Aucun code technique n'est affiché. Les permissions ne se créent plus à la main : elles viennent du code et des migrations.
- Pas de nouvelle entrée de menu : tout reste dans « Paramètres ».

## Protections du serveur

- Il reste toujours au moins un administrateur actif capable de gérer l'équipe.
- Personne ne peut se retirer cet accès soi-même, donner un droit qu'il n'a pas, ni modifier un rôle ou un compte plus fort que le sien.
- Les changements d'accès passent l'un après l'autre (verrou sur les rôles) ; une fiche modifiée entre-temps par quelqu'un d'autre est refusée et rechargée.
- Les menus masquent ce qui n'est pas accessible, mais c'est l'API qui protège.

## Données existantes

- La migration `Version20261231150000` crée les permissions déjà exigées par l'API mais absentes (clients, avis, messages) et les donne au rôle Super Administrator. Aucun droit n'est retiré.
- L'ancien rôle en double, de code `admin`, est conservé sous le nom « Tableau de bord seulement (ancien rôle) ».
- Correspondance entre rubriques et permissions : `api/src/Security/AccessAreas.php`.
