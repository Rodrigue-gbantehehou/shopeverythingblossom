# Audit technique des cookies et traceurs

- Date : 2026-12-03
- Statut : audit technique effectue et gestionnaire de preferences implemente a la demande du proprietaire ; qualification juridique a valider pour les pays effectivement desservis.
- Portée : code versionné frontend et backend consulté le 2026-12-03 ; cet audit ne remplace pas l’inventaire en production ni un avis juridique.

## Éléments constatés

- `cart_token` : cookie HttpOnly, Secure et SameSite=Lax, limité aux routes API du panier ; il identifie le panier invité.
- `refresh_token` : cookie HttpOnly, Secure et SameSite=Lax, limité aux routes API d’authentification ; il maintient la session et permet son renouvellement.
- `sales_market` : cookie de première partie lisible par JavaScript, posé lors du choix explicite d’un marché et utilisé pour conserver le pays/devise sélectionné.
- La liste de souhaits (UUID des produits) est conservée en `localStorage` après action de l’utilisateur.
- La fenêtre newsletter était mémorisée comme fermée dans `sessionStorage`. Le 2026-12-03, cette écriture persistante a été supprimée : le composant conserve sa fermeture en mémoire pendant la navigation courante.
- Le jeton d’accès et le jeton CSRF sont conservés en mémoire dans le frontend.
- Le script `wow.min.js` est servi depuis le frontend lui-même pour les animations ; les polices sont installées dans les dépendances frontend. Aucun Google Analytics/Tag Manager, pixel publicitaire, outil de rejeu de session ou script d’analyse tiers n’a été trouvé dans le code inspecté.
- WhatsApp apparaît sous forme de lien externe activé par clic ; aucune iframe ou ressource de suivi tierce intégrée n’a été trouvée dans le code inspecté.
- Le backend utilise des cookies fonctionnels pour panier invité et renouvellement JWT. Les routes d’authentification et de panier sont configurées stateless ; aucun usage applicatif de session serveur n’a été trouvé dans `api/src`.

## Correctif local du panier invité — 2026-12-18

Le cookie `cart_token` était marqué `Secure` même quand l’API locale répondait en HTTP. Les clients HTTP ne le renvoyaient alors pas entre l’ajout d’articles et la lecture du panier, ce qui créait des paniers invités distincts et donnait l’impression que les articles se remplaçaient. En environnement local, `Secure` suit désormais le schéma de la requête ; en environnement `prod`, il reste toujours activé. `HttpOnly`, `SameSite=Lax` et le chemin limité à `/api/v1` sont conservés.

## Décision de mise en œuvre

- A la demande du proprietaire, afficher un bandeau bilingue de preferences meme si aucun traceur analytique ou publicitaire n est actuellement installe. Le bandeau annonce clairement cette limite et ne laisse pas croire qu un service facultatif est actif.
- Ne pas ajouter de table de consentement à ce stade.
- Avant d’ajouter un outil d’analyse, de publicité, d’intégration embarquée ou un autre stockage non nécessaire, inventorier son comportement et ses fournisseurs, déterminer les pays concernés, puis le bloquer jusqu’au choix valide lorsque le consentement préalable s’applique.
- Le gestionnaire frontend EN/FR propose accepter toutes les categories facultatives, les refuser ou choisir par finalite. Les choix sont conserves dans le cookie de premiere partie `seb_cookie_preferences` pendant 180 jours ; aucun enregistrement backend ni table de consentement n est ajoute a ce stade. Le pied de page permet de rouvrir les reglages.
- Les categories necessaires sont toujours actives. Les preferences analytiques et marketing n activent pas de service a elles seules. Toute future integration doit verifier son fournisseur et sa finalite, puis attendre l autorisation correspondante avant de charger le moindre SDK. Incrementer la version des preferences si les finalites ou fournisseurs changent pour demander un nouveau choix.
- Décider d’une preuve côté serveur seulement si le cadre légal, le contrat fournisseur ou le besoin d’audit applicable l’exige ; privilégier jusque-là une persistance de première partie limitée aux préférences nécessaires.
- Revalider la qualification de `sales_market`, de `localStorage` pour la liste de souhaits et des éventuels scripts après inventaire de la production et confirmation des marchés juridiques.

## Limites

Cet audit décrit le code du dépôt, pas les éventuels scripts injectés par l’hébergeur, le DNS/CDN, un gestionnaire de balises en production ou des extensions du navigateur. Il ne qualifie pas définitivement les exemptions légales pour tous les pays.
