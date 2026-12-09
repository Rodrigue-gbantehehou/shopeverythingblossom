# Fiches de démonstration issues d’Open Products Facts

- Date : 2026-12-04
- Statut : approuvé pour alimenter la démonstration du catalogue
- Motif : le propriétaire demande plusieurs exemples de produits illustrés et choisit d’utiliser des images ouvertes.

## Règles

- Les noms, marques, codes et images proviennent des fiches référencées par Open Products Facts ; ce catalogue expérimental ne confirme pas que la boutique possède ou vend ces articles.
- Toute fiche importée porte une source `DEMO: Open Products Facts`, une mention visible en anglais et en français, et un lien de provenance. Les crédits et licences apparaissent dans une section repliable de la fiche produit, pas sur les cartes.
- Aucune variante, aucun prix et aucun stock ne sont créés pour ces fiches. Elles ne sont donc pas commandables. Le propriétaire doit confirmer chaque article et ses informations commerciales avant de créer ses variantes dans l’administration.
- Import idempotent : `cd api` puis `php bin/console app:catalog:import-open-products-facts-demo`. La commande ne remplace pas les produits existants.
- Les données et images Open Products Facts sont soumises aux règles de licence du projet Open Food Facts, notamment ODbL/DbCL pour les données et CC BY-SA pour les images ; les crédits source et liens vers les licences restent attachés aux fiches.
- Open Products Facts est une source expérimentale et hétérogène. Les catégories du manifeste sont attribuées manuellement pour ce sous-ensemble ; elles doivent être revues par le propriétaire avant toute mise en vente.
