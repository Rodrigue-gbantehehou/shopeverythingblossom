# Architecture de l'API backend

**Statut : règles de base proposées pour cadrage ; les choix marqués « à décider » ne sont pas validés.**

> **Décision approuvée le 2026-12-14 :** Le catalogue est sans variantes ni marchés. Le produit porte le prix courant XOF, le prix promotionnel XOF facultatif et une quantité simple de stock. Les catégories restent. Cette décision remplace les règles historiques de variantes, marchés et prix par marché ci-dessous. Le modèle cible et la procédure de migration sont dans [`database-model.md`](database-model.md) et [`decisions/2026-12-14-catalogue-sans-variantes-ni-marches.md`](decisions/2026-12-14-catalogue-sans-variantes-ni-marches.md).

## 1. Rôle et frontières

- Le backend est une application Symfony indépendante qui expose une API REST JSON au frontend Next.js.
- L'API est la source de vérité pour le catalogue, les prix, la disponibilité, les commandes et les règles commerciales.
- Le frontend ne se connecte jamais directement à la base de données et ne déduit pas les données métier manquantes.
- Le backend ne dépend pas du rendu ou des composants du frontend.
- Contrat, règles de domaine et changements qui affectent le frontend doivent être documentés.

## 2. Conventions HTTP/API

- Préfixer les routes métier par `/api/v1` conformément à la spécification maître.
- Utiliser JSON UTF-8, des méthodes HTTP selon leur sémantique et des statuts HTTP appropriés.
- Toutes les réponses JSON suivent une structure cohérente avec données et, lorsque nécessaire, métadonnées ; les erreurs suivent un format uniforme. Les erreurs de validation identifient les champs concernés sans exposer de détails internes.
- Les collections utilisent une pagination par numéro de page et taille, avec total d'éléments et métadonnées de pagination ; les filtres et le tri sont définis explicitement dans le contrat.
- Documenter les paramètres, formats, réponses, erreurs, contraintes et règles d'accès des endpoints avec OpenAPI/Swagger ; garder la spécification à jour avec les changements de contrat.
- Ne pas exposer les traces, exceptions, secrets, entités Doctrine brutes ou données internes dans les réponses publiques.

## 3. Catalogue et URLs de produits

- Liste, détail, catégories, images, prix XOF, disponibilité et données de routage sont servis par l'API. Le prix et le stock résident directement sur le produit.
- Le frontend ne code en dur aucun produit, slug, identifiant ni URL de destination produit.
- L'API fournit un UUID stable et un slug lisible pour chaque produit. Le frontend construit sa route locale avec ces valeurs selon le contrat documenté ; l'identité du produit reste l'UUID, même si son slug change.
- Les références privées de gestion (SKU interne, code-barres renseigné comme référence privée et identifiants internes non nécessaires au parcours client) restent dans les réponses d'administration authentifiées et ne sont pas sérialisées par les routes publiques du catalogue. Les identifiants publics ne remplacent jamais l'autorisation.
- La résolution d'un produit inconnu ou indisponible est explicite et utilise une réponse HTTP appropriée.
- Le backend revérifie toujours le prix et le stock lors des opérations de panier et de commande ; les valeurs envoyées par le client ne sont pas considérées comme fiables.
- Les données de démonstration et celles de production doivent être séparables.

## 4. Langues

- Prendre en charge l'anglais par défaut et le français.
- Les champs de contenu traduisible (produits, catégories, contenu éditorial et SEO) doivent avoir un format défini dans le contrat API ; ne pas créer des champs `nameFr`/`nameEn` ad hoc endpoint par endpoint.
- La langue demandée par le client et le comportement de repli doivent être cohérents et documentés.
- Les messages techniques et erreurs sont stables et exploitables par le frontend ; leur présentation est localisée côté client ou selon une règle explicitement choisie.
- L'API renvoie une seule langue de contenu par réponse. Résoudre la locale depuis `?lang=en|fr`, choix explicite du visiteur transmis par le frontend ; `Accept-Language` sert de mécanisme de négociation/préférence lorsque ce choix n'est pas déjà fixé. Langues prises en charge : `en` (par défaut) et `fr`.
- Inclure `Content-Language` dans les réponses localisées et faire varier le cache selon le mécanisme de négociation (`Vary: Accept-Language` si cet en-tête a déterminé la réponse).
- Si une traduction demandée manque, utiliser l'anglais pour le contenu concerné et indiquer la langue réellement renvoyée dans `Content-Language`.
- Stocker les traductions métier dans des tables dédiées liées aux ressources parentes (par exemple produit, catégorie et contenu éditorial), avec une contrainte d'unicité par ressource et locale. Seuls les contenus rédactionnels visibles sont traduits ; pas une table de traduction pour chaque table métier (commandes, stocks, paiements, comptes et identifiants ne sont pas du contenu à traduire). Le schéma précis reste à concevoir avec les entités.

## 5. Organisation Symfony et responsabilités

- Les contrôleurs HTTP restent minces : lecture/validation de l'entrée, appel à un service applicatif, choix de la réponse HTTP.
- Les DTO définissent les entrées/sorties API quand cela clarifie le contrat ; validation via Symfony Validator.
- Les services applicatifs portent les cas d'usage et la logique métier ; les contrôleurs et entités ne contiennent pas de logique de workflow dispersée.
- Les repositories encapsulent les requêtes de persistance ; éviter les requêtes N+1 et charger uniquement le nécessaire.
- Les sérialiseurs/transformateurs API contrôlent explicitement les données exposées. Ne pas sérialiser aveuglément les entités ou leurs relations.
- Utiliser les mécanismes Symfony existants, l'autowiring et les attributs du projet. Ajouter une dépendance seulement pour un besoin identifié, via Composer/Flex.
- Préserver une séparation claire entre les domaines catalogue, panier/commande, comptes et administration, sans imposer prématurément des microservices.

## 6. Données et persistance

- Toute évolution de schéma persisté passe par une migration versionnée et relue ; pas de mise à jour de schéma implicite en production.
- Utiliser contraintes, index et relations cohérents avec les accès attendus. Configurer InnoDB pour les tables MySQL afin de prendre en charge les clés étrangères et les transactions métier.
- Les commandes conservent un instantané des informations de ligne nécessaires à l'historique (nom, éventuels SKU/options/variantId historiques, prix et devise au moment de l'achat), même si le catalogue évolue ensuite. Les nouvelles commandes peuvent ne pas avoir de SKU ni d'options.
- Les prix catalogue et panier sont entiers en unités mineures XOF; l'API retourne toujours `currency: 'XOF'` lorsqu'un prix est présent. Les autres montants historiques gardent la devise de leur instantané.
- Définir explicitement transactions et invariants pour la création de commande, réservation/décrément de stock et confirmation de paiement.
- MySQL est le moteur de base de données choisi et Doctrine ORM est confirmé. L'environnement local contient MySQL et MariaDB, mais l'application devra être configurée pour MySQL.
- Décision approuvée le 2026-12-14 : XOF est l'unique devise catalogue; aucune entité marché ni prix de marché.
- Le produit a un prix courant nullable, un prix promotionnel nullable sans période et un entier de stock direct non négatif. Une promo doit être strictement inférieure au prix courant.
- Le panier identifie les lignes par `productId`, sans marché ni variante. À la création d'une tentative de paiement, le backend décrémente le stock sous transaction et restaure la quantité une seule fois en cas d'échec ou d'expiration.

## 7. Sécurité et accès

- Refuser par défaut les opérations administratives et les données personnelles ; appliquer une autorisation côté serveur à chaque endpoint privé.
- Les rôles métiers ne sont pas codés en dur : ils sont créés, modifiés et attribués depuis une interface d'administration. Les permissions sont choisies par module et action, puis vérifiées côté serveur pour chaque endpoint protégé.
- Créer le premier compte administrateur uniquement par une commande locale sécurisée, sans identifiants par défaut ni endpoint public de bootstrap.
- Valider toutes les entrées, limiter les opérations sensibles et configurer CORS via une liste explicite d'origines autorisées par environnement ; ne jamais autoriser toutes les origines avec des credentials.
- Hacher les mots de passe avec les mécanismes Symfony ; ne jamais stocker de mot de passe en clair.
- Ne pas journaliser secrets, tokens, données de carte ou données personnelles superflues.
- Authentification choisie : JWT. Le jeton d'accès expire après 15 minutes et reste en mémoire côté frontend. Le jeton de renouvellement expire après 7 jours, est stocké dans un cookie `HttpOnly`, `Secure`, `SameSite=Lax`, et fait l'objet d'une rotation. Révoquer le jeton de renouvellement lors de la déconnexion et détecter la réutilisation d'un ancien jeton. Ne jamais stocker les tokens sensibles dans `localStorage`. Les opérations utilisant le cookie de renouvellement (notamment renouvellement et déconnexion) exigent un token CSRF dédié.
- Paiements : ne jamais stocker les données brutes de carte. Le retour frontend et toute donnée envoyée par le navigateur sont informatifs et ne peuvent jamais confirmer un paiement. Seul un webhook authentifié par l'adaptateur du prestataire, dont l'événement et la transaction sont vérifiés côté serveur (référence, commande, montant et devise), peut confirmer le paiement. Le traitement est idempotent, protégé contre le rejeu et transactionnel; les événements invalides ou dupliqués ne changent pas l'état de commande.
- Toutes les ressources exposées par l'API utilisent des UUID. Un identifiant difficile à deviner ne remplace jamais l'autorisation.

## 8. Opérations, erreurs et observabilité

- Les appels de paiement, création de commande et webhooks doivent être idempotents là où une répétition est possible.
- Les erreurs internes sont journalisées côté serveur avec contexte utile, sans données sensibles ; le client reçoit une erreur stable et non une trace.
- Prévoir des limites de débit pour authentification, formulaires publics et opérations sensibles ; seuils à définir.
- Toute tâche asynchrone, cache ou système de fichiers doit répondre à un besoin concret et être documenté avant ajout.

## 9. Périmètre cible

- La cible est le produit e-commerce complet décrit dans la spécification, pas un MVP limité au catalogue.
- Le périmètre comprend le catalogue, catégories, recherche/filtres, panier, checkout, commandes, comptes clients, historique/suivi, administration, stocks, promotions, avis, newsletter et contenus/configuration du site.
- Intégrer paiements et livraisons selon les prestataires et conditions commerciales confirmés ; XOF est la devise globale décidée.
- Le produit est construit par domaines et étapes vérifiables, mais les décisions d'architecture doivent viser la solution complète et éviter les choix temporaires propres à un MVP.

## 10. Points à préciser à l'implémentation

- Implémenter et vérifier le flux complet CSRF/JWT, les cookies et CORS dans les navigateurs avec les domaines retenus.
- Frontend et API sont prévus chez O2Switch, sur `shopeverythingblossom.com` et `api.shopeverythingblossom.com`. Ils partagent le même domaine enregistrable ; configurer les cookies en `SameSite=Lax` et vérifier le comportement dans les navigateurs lors de l'intégration.

## 11. État actuel du code

État architectural constaté le 2026-12-14 : `api/` utilise Symfony, Doctrine ORM/MySQL, migrations Doctrine, JWT, CORS et OpenAPI JSON. Les routes métier couvrent le catalogue/catégories, panier invité/client, comptes, commandes, administration, newsletter, contenus CMS et paiement Kkiapay avec webhook vérifié. Le catalogue produit est sans variantes ni marchés et fixe XOF. Toute divergence résiduelle entre le code et ces règles doit être corrigée avant migration de base. Les secrets de paiement doivent être configurés côté serveur avant un déploiement transactionnel. Le contrat est détaillé dans `docs/api-contract.md`.
