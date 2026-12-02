# Proposition — architecture du frontend

- Date : 2026-11-28
- Statut : proposition de mise en œuvre, choix détaillés à confirmer
- Socle approuvé dans la spécification maître : Next.js, TypeScript et Tailwind CSS ; le frontend demeure indépendant du backend REST.
- Proposition technique implémentée : Next.js App Router, rendu serveur des pages de catalogue, routes localisées `/en` et `/fr`, langue anglaise par défaut, API serveur via `API_BASE_URL`, API navigateur via `NEXT_PUBLIC_API_BASE_URL`, origine SEO canonique via `NEXT_PUBLIC_SITE_URL`.

## Catalogue et routes

- Les pages lisent le catalogue depuis l'API et n'ajoutent aucun produit local de remplacement.
- Les routes produit frontend sont composées depuis le slug et l'UUID renvoyés par l'API ; les détails sont résolus par UUID.
- Le client ne se connecte jamais à MySQL.
- Le panier invité/client, la connexion JWT et le carnet d'adresses utilisent les routes actuellement exposées par l'API. L'interface `/[locale]/admin` propose des formulaires pour les opérations disponibles ; l'autorisation est contrôlée par l'API.
- La boutique/catégories utilisent la pagination API. La liste de souhaits est locale au navigateur et ne stocke que les UUID sélectionnés depuis le catalogue ; le détail visible est rechargé via l'API. Cette solution n'est ni partagée entre appareils ni synchronisée avec le compte.
- L'administration possède des formulaires bilingues pour les routes de gestion disponibles. Les pages About, Contact, FAQ et de politiques sont des états « non publiés » jusqu'à réception de contenus confirmés ; elles ne contiennent aucun texte légal ou commercial supposé.
- Les métadonnées localisées, canonical/hreflang, Open Graph, sitemap, robots et données structurées produit sont dérivés des routes ou données API. Les images catalogue utilisent `next/image` sans optimiseur distant tant que l'origine de média et sa politique ne sont pas définies.
- Le checkout ne soumet rien : il signale que les routes de commande et les règles de paiement/livraison manquent. Les comptes ne disposent pas encore de routes d'inscription, récupération, profil ou commandes.
- Les dépendances navigateur ont été limitées au manifest existant ; les access tokens ne quittent pas la mémoire de l'application et les refresh tokens restent dans le cookie HttpOnly de l'API.

## Décisions encore ouvertes

- Hébergement de Next.js SSR chez O2switch : préparation Passenger approuvée le 2026-12-02. Confirmer que l'offre active autorise l'application Node.js persistante et les ressources nécessaires avant déploiement.
- Logo, slogan et contenu éditorial : les propositions actuelles ne valent pas validation de marque.

## Dépendances

Le manifest initial prévoit Next.js 16, React 19 et Tailwind CSS 4, compatibles avec le runtime Node.js 24 observé localement. Aucune dépendance frontend n'a encore été installée et aucun lockfile n'a été généré.
