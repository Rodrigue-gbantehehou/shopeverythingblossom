# Marchés et prix par pays

**Statut : approuvé par la demande d'implémentation du propriétaire, 2026-11-29.**

## Contexte

La boutique doit pouvoir afficher ses prix selon des pays et devises configurables, sans créer de branches spécifiques pour le Nigeria, le Bénin ou tout autre pays. Le catalogue et les prix restent fournis par l'API.

## Décision

- Les marchés de vente sont des données administrées : un code pays ISO 3166-1 alpha-2, une devise ISO 4217 et un état actif.
- L'API est la source des marchés présentés au visiteur. Aucun pays actif n'est présumé par le code ou prérempli sans décision commerciale.
- Chaque variante peut recevoir un prix explicite par marché. Aucun taux de change ni prix local n'est inventé ou calculé automatiquement.
- Le prix de référence de variante existant demeure séparé et intact. Il est utilisé uniquement en l'absence de marché sélectionné.
- Le visiteur choisit un marché actif. La préférence est persistée dans un cookie du frontend, distincte de la langue `en`/`fr`.
- Les paniers portent leur marché. Le marché ne peut pas changer tant que le panier comporte des articles.
- Les options pays et devises de l'administration et les noms localisés viennent des données ICU livrées avec PHP `intl`. Le frontend utilise `Intl.NumberFormat` pour le formatage. Aucun pays ni devise n'est écrit en liste dans le code, et aucun service tiers ou géolocalisation n'est requis pour ce fonctionnement.

## Conséquences et limites

- Un administrateur doit créer un marché et saisir ses prix avant que ces prix soient disponibles au public.
- Les prix référence XOF existants ne constituent pas des tarifs par marché et ne sont pas convertis.
- Le choix automatique du marché selon la localisation, la liste normalisée des devises et les règles fiscales restent hors périmètre de cette décision.
