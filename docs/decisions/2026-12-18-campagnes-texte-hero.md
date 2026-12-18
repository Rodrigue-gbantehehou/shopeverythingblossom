# Décision — diapositives marketing sans image dans le hero

- Statut : approuvé par le propriétaire le 2026-12-18.
- Contexte : le propriétaire veut alterner les diapositives produit et des messages marketing sans devoir produire ou maintenir des visuels de campagne.
- Décision : le carrousel du hero accepte deux formats administrables : une campagne produit qui référence une photo déjà associée à un produit du catalogue API, et une campagne message qui compose un visuel avec la typographie et la palette Blossom, sans image.
- Contenu : les messages sont saisis en anglais (obligatoire) et en français (facultatif), avec titre, texte facultatif et libellé localisé du bouton. Le bouton mène à la boutique ou à une catégorie active sélectionnée depuis l’API. Aucun texte ni allégation commerciale n’est généré automatiquement.
- Publication : les deux formats partagent l’état actif, l’ordre et la programmation de début/fin déjà disponibles pour les campagnes.
- Interface : le carrousel automatique existant est conservé. Les messages n’affichent ni prix ni photographie de substitution. Ils utilisent une composition typographique faite de couleurs et formes CSS légères.
- Données : les campagnes existantes restent de type `product` par défaut. Les nouveaux messages portent `kind=message` et n’ont pas de chemin d’image. La migration `Version20261217232148` conserve les campagnes image en place.
- Conséquence : les textes, les traductions, les destinations et le calendrier peuvent être maintenus depuis l’administration sans charger de fichiers graphiques.
