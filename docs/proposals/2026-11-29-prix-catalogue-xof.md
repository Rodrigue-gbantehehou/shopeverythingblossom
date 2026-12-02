# Proposition — prix de référence du catalogue en XOF

- Date : 2026-11-29
- Statut : approuvée par instruction du propriétaire du 2026-11-29 d'enregistrer les prix dans la base
- Contexte : le propriétaire demande d'enregistrer des prix pour les neuf produits importés dans MySQL. Le prix et la devise résident sur une variante vendable ; aucun prix ni devise commerciale n'avait été défini.
- Méthode : relevé de prix publics visibles sur des boutiques en ligne d'Afrique de l'Ouest. Ces montants sont des références de marché, pas des tarifs validés pour Shop Everything Blossom. Ils ne comprennent pas nécessairement le transport, les frais d'importation, taxes, marge, ou coût d'approvisionnement de la boutique.

| GTIN | Produit | Prix initial inscrit (XOF) | Source et remarque |
|---|---|---:|---|
| 3337875597180 | CeraVe Hydrating Cleanser 236 ml | 10 000 | [Sengarmi](https://sengarmi.sn/produit/cerave-hydratant-nettoyant-peaux-normales-a-seches-236ml/) affiche 10 000 CFA et ce GTIN. Autre relevé : [Univers Beauté](https://www.phfacultes.com/shop/cerave-creme-lavante-hydra-236ml-16569?page=2&search=Cerave), 10 290 XAF. |
| 3337875597197 | CeraVe Foaming Cleanser 236 ml | 13 860 | [Pharmacie Cristale](https://www.pharmacie-cristale.com/fr/boutique/cerave-nettoyants-gel-moussant-peaux-normales-%C3%A0-grasses-236ml.html) affiche ce montant avec le même GTIN. [Maxisolde](https://boutiques.maxisolde.store/shop/3337875597197-cerave-foaming-cleanser-gel-moussant-sans-parfum-236ml-62196?search=CeraVe) affiche 10 800 XOF, en promotion depuis 12 000. |
| 3337875597388 | CeraVe Moisturising Cream 454 g | 13 500 | [Sengarmi](https://sengarmi.sn/produit/cerave-creme-hydratante-peaux-seches-454g/) affiche 13 500 CFA et le même GTIN. |
| 3337875784054 | CeraVe Blemish Control Cleanser 236 ml | 14 650 | [Pharmacie Shell](https://www.pharmacieshell.com/products/cerave-blemish-control-cleanser-f-236ml) affiche ce montant pour le produit correspondant. [Maxisolde](https://boutiques.maxisolde.store/shop/3337875784054-cerave-blemish-control-cleanser-gel-moussant-anti-imperfections-236ml-62198?search=CeraVe) affiche 10 800 XOF en promotion depuis 12 000. |
| 3337875597395 | CeraVe Moisturising Lotion 473 ml | 12 500 | [Pharmec](https://pharmec.sn/marques/cerave/) affiche 12 500 CFA ; [Blue Bazar](https://bluebazar.sn/product/cerave-daily-moisturizing-lotion-lait-hydratant-visage-corps-pour-peaux-normales-a-seches-473-ml/) affiche 12 000 CFA. Les pages détaillant le prix ne montrent pas le GTIN. |
| 4005808890576 | NIVEA Soft 75 ml | 3 960 | [Fast And Fresh Senegal](https://www.fastandfreshsn.com/produit/nivea-soft-creme-75ml/) affiche ce produit 75 ml à 3 960 FCFA ; le GTIN n'est pas affiché sur la page. |
| 3600542541633 | Garnier Vitamin C Night Serum 30 ml | 12 500 | [MHT Multi Services](https://www.mhtmultiservice.com/collections/collection-garnier) affiche 12 500 FCFA ; [Binta Beauty](https://bintabeauty.com/collections/serum/products/garnier-skinactive-vitamine-c-serum-nuit-booster-declat) affiche 10 000 FCFA et une offre [Jumia Sénégal](https://www.jumia.sn/garnier-skinactive-serum-de-nuit-booster-declat-10-vitamine-c-pure-30ml-12847851.html) 15 000 FCFA. Les pages ne montrent pas le GTIN. |
| 3600531411107 | Maybelline SuperStay Matte Ink 15 Lover 5 ml | 6 800 | [Cerise Côte d'Ivoire](https://cerise.ci/maquillage/17473-24492-super-stay-matte-ink-encre-a-levres.html) propose bien la teinte 15 Lover, à 6 800 CFA hors promotion et 3 400 CFA en promotion. La page ne montre pas le GTIN ; le prix promotionnel n'est pas retenu. |
| 3600521893500 | L'Oréal Paris Volume Million Lashes Extra Black Mascara | 9 000 | [Univers Cosmetix](https://www.universcosmetix.com/product/loreal-paris-volume-million-lashes-mascara-9ml/) affiche 9 000 CFA pour le mascara Extra Black 9 ml ; la page ne montre pas le GTIN et indique une rupture. Le format catalogue indique 10,7 ml, cette référence est donc un comparatif proche et incertain. |

## Conséquences proposées

- Le propriétaire a demandé d'enregistrer les prix de référence XOF ci-dessus pour le catalogue initial. Ils sont les montants effectifs de variante, pas un calcul de coût rendu, frais, marge ou de futur approvisionnement.
- Une variante est créée par produit avec un SKU interne dérivé du GTIN et les options de format. L'API initialise son stock à zéro ; aucun produit ne devient disponible à la commande sans ajustement de stock réel.
- Ne pas réutiliser une valeur issue d'une promotion expirée. Les prix de référence peuvent évoluer et devront être revérifiés avant publication.

## Validation attendue

Le propriétaire peut modifier les prix via l'administration catalogue. Le dernier tarif est un comparable incertain ; il reste à confirmer avec le format exact à l'approvisionnement.
