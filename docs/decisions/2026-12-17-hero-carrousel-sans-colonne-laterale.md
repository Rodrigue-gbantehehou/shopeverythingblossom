# Décision — hero produit sans colonne latérale

- Date : 2026-12-17
- Statut : retiré par le propriétaire le 2026-12-17
- Contexte : la colonne « New in / Our pick » prend de la place à côté du carrousel et n’apporte pas assez de valeur. Les visuels de produits du hero étaient parfois absents ou associés à un autre produit.

## Choix retiré

- Le hero utilise toute la largeur pour un carrousel de produits issus de l’API. La colonne latérale « New in / Our pick » est retirée.
- Chaque diapositive indique le nom et la catégorie du produit, son prix uniquement si l’API en fournit un, et mène à la fiche produit construite depuis les références de l’API.
- Les fiches de démonstration restent identifiées comme démonstrations et signalent que prix et disponibilité sont à confirmer.
- Les images des produits de démonstration sont choisies parmi les images distantes renvoyées par leur source produit. Les images locales restent utilisées pour les produits gérés par la boutique.
- Sur téléphone, l’image et les informations produit occupent des zones séparées afin d’éviter tout chevauchement. L’image conserve ses proportions et n’est pas recadrée.
- Le carrousel avance toutes les cinq secondes, se suspend quand le clavier entre dans le carrousel et respecte la préférence de réduction du mouvement. Le survol ne suspend pas la rotation.
- Les catégories API restent affichées sous le hero. Aucun visuel ou produit de remplacement n’est inventé si l’API n’en fournit pas.

## Conséquences historiques

- Les tuiles « New in », « Our pick » et « Promotions » ne sont plus affichées dans l’accueil.
- Les bannières administratives ne peuvent promouvoir dans le hero qu’un produit dont l’image est déjà associée dans l’API ; le hero reprend alors les données et la route de ce produit.
- La direction visuelle de la boutique et les limites du catalogue restent celles des décisions existantes.

Le propriétaire a ensuite demandé de revenir à la composition précédente avec les tuiles « New in » et « Our pick / Promotions » à droite du carrousel. Cette décision ne décrit plus l'interface actuelle ; les corrections de données produit et de sources d'images restent conservées.
