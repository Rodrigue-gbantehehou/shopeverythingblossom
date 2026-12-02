# Décision — hero commercial ancré dans le catalogue et rose `#EE9FA8`

- Date : 2026-11-29
- Statut : orientation commerciale corrigée par le propriétaire le 2026-11-29 ; l'image africaine est autorisée dans une section de campagne distincte du hero.
- Contexte : le propriétaire précise que le site doit vendre des cosmétiques, et non présenter la beauté africaine. Il préfère un autre style de hero.

## Choix

- Utiliser `#EE9FA8` comme fond rose exact du hero et couleur principale de la marque.
- Associer le rose au cacao `#35292B` pour le texte et les actions principales, à l'ivoire `#F8F5F1` pour les surfaces et au fond doux `#FFF8F7`.
- Construire le hero comme une vitrine commerciale : texte court et accès à la boutique à côté d'une rangée de produits issus du catalogue API.
- Pour chaque article montré, prendre l'image, le nom, le prix et les identifiants/slug de la réponse API. Construire la route produit à partir des références API. N'afficher aucun produit fictif en remplacement si l'API ne fournit rien.
- Le propriétaire a ensuite demandé que la section « La collection » ne défile plus automatiquement et dispose de deux boutons directionnels, un à chaque extrémité. Le défilement se fait uniquement sur action des boutons (et par geste tactile sur écran tactile), sans scrollbar visible. Cinq produits sont visibles par ligne sur grand écran ; la rangée s'adapte sur tablette et mobile. Sur téléphone, une carte occupe l'espace entre les boutons, avec image et informations côte à côte ; les boutons du panier, des favoris et de consultation apparaissent sous le prix. Les cartes ont des bords droits.
- Après la collection, reprendre la section « After Treatment » du template avec deux curseurs Before/After accessibles au pointeur, au toucher et au clavier.
- Les images Before/After présentes dans le template sont des placeholders gris, pas des photos de résultat. Elles sont provisoires et ne doivent pas être présentées comme preuve d'efficacité ; leur remplacement par des paires approuvées reste à faire.
- Les sections de la page d'accueil utilisent des conteneurs fluides sur toute la largeur du viewport, avec espacements latéraux et internes adaptatifs plutôt qu'une largeur maximale fixe.
- Pas de parallaxe ou de 3D.
- Garder l'anglais par défaut et fournir les chaînes françaises.
- Conserver l'origine API de toutes les fiches et images produit.

## Conséquences

- Cette décision remplace la palette `skin-3` validée le 2026-11-28 et le hero correspondant du template.
- Les parties non concernées du template ClinicMaster restent des références d'intégration.
- Les placeholders de comparaison sont documentés dans `frontend/public/images/campaign/SOURCES.md` ; ils ne sont pas des images produit du catalogue.
