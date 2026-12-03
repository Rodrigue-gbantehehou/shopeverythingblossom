# Promotions produit et cumul des coupons

- Date : 2026-12-03
- Statut : approuvé par le propriétaire (« d'accord on fait les recommandations »)
- Motif : programmer des réductions sur les produits tout en évitant les prix ambigus ou les cumuls automatiques.

## Règles retenues

- Une promotion cible une variante précise et réduit son prix courant dans la devise du marché sélectionné.
- Les remises sont exprimées en pourcentage ou en montant fixe dans la devise concernée. Un montant fixe ne s'applique pas à une devise différente ; une remise ne peut pas rendre le prix inférieur à zéro.
- Les périodes sont saisies avec date et heure explicites au fuseau `Africa/Porto-Novo`, converties et persistées en UTC. La période est semi-ouverte : début inclus, fin exclue (`[startsAt, endsAt)`).
- Deux périodes de promotion d'une même variante ne peuvent pas se chevaucher. Une promotion inactive ou hors période ne modifie pas le prix.
- Les coupons et promotions ne se cumulent pas : le coupon ne s'applique qu'aux lignes sans promotion. Si aucune ligne n'est éligible, le coupon est refusé ou retiré de l'aperçu.
- Le prix effectif est calculé par l'API et accompagné du prix normal et de la promotion appliquée ; le frontend ne calcule ni ne déduit les prix commerciaux.
- La création de commande, la rédemption transactionnelle du coupon et le paiement restent conditionnés par l'activation du checkout ; l'aperçu panier ne garantit pas un prix futur.
