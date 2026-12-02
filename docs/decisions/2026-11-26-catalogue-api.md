# Décision — API source du catalogue et des URLs produits

- Date : 2026-11-26
- Statut : approuvée par le propriétaire
- Décision : les produits et leurs informations de routage proviennent de l'API ; le frontend ne crée pas de liens produit à l'aveugle.

## Conséquences

- Le frontend récupère la liste, les détails et les références de routage des produits depuis l'API.
- Ne pas écrire en dur dans le frontend des URLs externes, slugs, identifiants, fiches produit ou liens de catalogue.
- Construire la navigation produit à partir des identifiants ou slugs renvoyés par l'API et du contrat d'API documenté.
- L'API renvoie les deux valeurs : UUID stable pour l'identité et slug lisible pour l'adresse publique/SEO. L'UUID permet de résoudre le produit si le slug évolue.
- Les autres ressources exposées par l'API utilisent également des UUID.
- Si l'API ne fournit pas les données nécessaires au lien, traiter cela comme un manque du contrat ou des données API ; ne pas deviner une URL.
- Les URLs d'écran génériques (accueil, panier, compte) peuvent être définies par le frontend ; cette règle concerne les routes/destinations de produits et le catalogue.
