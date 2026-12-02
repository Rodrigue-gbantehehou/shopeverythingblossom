# Décision — données catalogue Open Beauty Facts

- Date : 2026-11-29
- Statut : source retenue à la demande du propriétaire pour amorcer le catalogue local
- Contexte : le propriétaire a demandé d'aller chercher sur Internet de vrais produits cosmétiques, images et données, puis de remplir la base.
- Source : neuf fiches Open Beauty Facts sélectionnées pour CeraVe, NIVEA, Garnier, Maybelline New York et L'Oréal Paris. Le manifeste conservé dans `api/public/open-data/open-beauty-facts-catalog.json` contient les GTIN, marques, contenances, noms localisés, catégories et URL d'image, avec date de récupération.
- Licences : les données source Open Beauty Facts sont identifiées ODbL 1.0 et les photos CC BY-SA 3.0. La provenance et les liens de licence accompagnent les réponses API ; la copie machine-readable du sous-ensemble est publiée sur le domaine API.
- Présentation : sur demande du propriétaire, les crédits ne sont pas répétés sur cartes, fiches ou panier. La page localisée `/{locale}/sources`, accessible depuis le footer, centralise les sources et liens de licence par produit/image afin de conserver une attribution accessible.
- Import : `cd api` puis `php bin/console app:catalog:import-open-beauty-facts`. La commande est idempotente sur le GTIN ; elle ne remplace pas les produits déjà présents.
- Tarifs initiaux : à la demande du propriétaire du 2026-11-29, neuf variantes ont été créées avec des prix de référence observés publiquement en XOF ; la grille et les limites de correspondance sont consignées dans `docs/proposals/2026-11-29-prix-catalogue-xof.md`. Ce sont les tarifs courants enregistrés au catalogue, mais les relevés ne constituent pas un calcul du coût rendu, des frais, de la marge ou du prix de réapprovisionnement.
- SKU et stock : chaque variante reçoit un SKU boutique interne dérivé du GTIN et l'option de format issue du catalogue. L'API laisse le stock initial à zéro ; elles restent donc non commandables avant enregistrement d'un stock physique réel.
- Vérification de source : les neuf enregistrements de produit et les neuf images ont répondu avec succès lors de la récupération locale. Les prix ont été relevés sur des boutiques tierces en réponse à la demande ultérieure explicite du propriétaire.
