# Proposition — contenus initiaux de la FAQ et des pages publiques

- Date : 2026-12-17
- Statut : proposition de contenu à relire avant publication
- Portée : textes bilingues pour les entrées FAQ initiales et état des autres pages publiques
- Source des faits : informations métier confirmées dans `docs/business-inputs.md`, décisions de livraison et état technique courant

La commande Symfony `app:content:seed-faq` ajoute ces huit entrées publiées dans la base configurée. Elle a été exécutée en local le 2026-12-17 ; les API EN et FR renvoient chacune huit entrées. Pour une base de production après déploiement : depuis `api`, lancer `php bin/console app:content:seed-faq --env=prod --no-interaction`. Les entrées existantes sont préservées.

## FAQ — entrées prêtes à saisir dans l’administration

Créer une entrée par question. L’anglais est requis par le formulaire ; ajouter la traduction française avant publication.

### 1. What can I find in the shop? / Que puis-je trouver dans la boutique ?

**EN — Question**  
What can I find in the shop?

**EN — Answer**  
Browse the products currently listed in our online catalogue. Product details are shown on each product page. If you need more information about an item, contact us before placing your order.

**FR — Question**  
Que puis-je trouver dans la boutique ?

**FR — Réponse**  
Parcourez les produits actuellement présentés dans notre catalogue en ligne. Les détails sont indiqués sur chaque fiche produit. Si vous avez besoin d’une précision sur un article, contactez-nous avant de commander.

### 2. Where is Blossom Treasure Cosmetics based? / Où se trouve Blossom Treasure Cosmetics ?

**EN — Question**  
Where is Blossom Treasure Cosmetics based?

**EN — Answer**  
Blossom Treasure Cosmetics is an online shop based in Cotonou, Benin.

**FR — Question**  
Où se trouve Blossom Treasure Cosmetics ?

**FR — Réponse**  
Blossom Treasure Cosmetics est une boutique en ligne basée à Cotonou, au Bénin.

### 3. Where do you deliver? / Où livrez-vous ?

**EN — Question**  
Where do you deliver?

**EN — Answer**  
We deliver in Benin and ship to Nigeria, Ghana, Togo, Côte d’Ivoire and other destinations. Please contact us to confirm delivery availability for your location before ordering.

**FR — Question**  
Où livrez-vous ?

**FR — Réponse**  
Nous livrons au Bénin et expédions vers le Nigeria, le Ghana, le Togo, la Côte d’Ivoire et d’autres destinations. Contactez-nous pour confirmer la disponibilité de la livraison dans votre zone avant de commander.

### 4. How do I place an order? / Comment passer une commande ?

**EN — Question**  
How do I place an order?

**EN — Answer**  
Orders are placed on shopeverythingblossom.com. Add the products you want to your cart and follow the instructions shown by the shop. If checkout is temporarily unavailable, contact us for help.

**FR — Question**  
Comment passer une commande ?

**FR — Réponse**  
Les commandes se passent sur shopeverythingblossom.com. Ajoutez les produits souhaités au panier et suivez les instructions affichées par la boutique. Si le paiement est temporairement indisponible, contactez-nous.

### 5. Are delivery costs included in the online payment? / Les frais de livraison sont-ils inclus dans le paiement en ligne ?

**EN — Question**  
Are delivery costs included in the online payment?

**EN — Answer**  
No. Delivery arrangements and their cost are agreed with you after the order. The online payment covers the products and any discount shown at checkout; it does not include a delivery charge.

**FR — Question**  
Les frais de livraison sont-ils inclus dans le paiement en ligne ?

**FR — Réponse**  
Non. Les modalités et le montant de la livraison sont convenus avec vous après la commande. Le paiement en ligne couvre les produits et les réductions affichées au paiement ; il n’inclut pas les frais de livraison.

### 6. Which payment methods can I use? / Quels moyens de paiement puis-je utiliser ?

**EN — Question**  
Which payment methods can I use?

**EN — Answer**  
The payment methods available for your order are shown at checkout. Please use only the payment options presented by the shop.

**FR — Question**  
Quels moyens de paiement puis-je utiliser ?

**FR — Réponse**  
Les moyens de paiement disponibles pour votre commande sont affichés au moment du paiement. Utilisez uniquement les options proposées par la boutique.

### 7. How can I contact you about a product or order? / Comment vous contacter au sujet d’un produit ou d’une commande ?

**EN — Question**  
How can I contact you about a product or order?

**EN — Answer**  
Message us on WhatsApp at +229 01 51 31 39 44 or email ebereemmanuel072@gmail.com. Please include your order reference if your question is about an order.

**FR — Question**  
Comment vous contacter au sujet d’un produit ou d’une commande ?

**FR — Réponse**  
Écrivez-nous sur WhatsApp au +229 01 51 31 39 44 ou par e-mail à ebereemmanuel072@gmail.com. Pour une question sur une commande, ajoutez sa référence à votre message.

### 8. What should I do if I have a question about a return or refund? / Que faire si j’ai une question sur un retour ou un remboursement ?

**EN — Question**  
What should I do if I have a question about a return or refund?

**EN — Answer**  
Contact us before sending an item back or assuming that a refund is available. We will review your order and confirm the applicable options with you.

**FR — Question**  
Que faire si j’ai une question sur un retour ou un remboursement ?

**FR — Réponse**  
Contactez-nous avant de renvoyer un article ou de considérer qu’un remboursement est possible. Nous examinerons votre commande et vous confirmerons les options applicables.

## Consentement aux cookies

Le site possède déjà un panneau de préférences accessible depuis le pied de page. Il n’y a pas de page publique distincte « Consentements » à créer. Le texte actuel indique que le stockage nécessaire fait fonctionner les fonctions essentielles, et qu’aucun outil d’analyse ou de publicité facultatif n’est actuellement actif. Les préférences facultatives ne chargent aucun service à elles seules.

Avant la mise en production, vérifier les scripts réellement ajoutés par l’hébergeur, le CDN et les intégrations. Toute nouvelle technologie de suivi doit être ajoutée au panneau et au texte de confidentialité avant son activation.

## État des autres pages publiques

| Page | État constaté | Suite proposée |
| --- | --- | --- |
| À propos | Texte bilingue déjà servi par l’API | Relire le rendu et les faits en production |
| Contact | Coordonnées et texte bilingue déjà servis par l’API | Vérifier l’e-mail et le numéro avant production |
| FAQ | Aucune entrée publiée dans la base au moment de l’inspection | Saisir les entrées ci-dessus puis publier |
| Promotions | Gérée comme contenu CMS | Publier uniquement une présentation générique des réductions visibles au catalogue ; ne pas annoncer une offre sans règle active |
| Livraison | Page CMS sans texte confirmé constaté | Peut expliquer que les frais et modalités sont convenus après commande ; les pays actifs et délais doivent être confirmés |
| Retours et remboursements | Règles d’éligibilité et délais non définis | Ne pas publier de promesse ; le propriétaire doit décider des conditions |
| Confidentialité | Le panneau cookies décrit les stockages techniques observés, mais ne constitue pas une politique complète | Confirmer l’identité du responsable, les coordonnées, finalités, durées et demandes relatives aux données avant publication |
| Conditions d’utilisation | Informations d’identité légale, droit applicable et litiges non confirmées | Faire relire et compléter le brouillon avant publication |

## Validations requises avant de publier toutes les pages

Les textes FAQ ci-dessus n’ajoutent ni délais de livraison, ni frais chiffrés, ni promesse de remboursement. Pour rendre les pages de Livraison, Retours, Confidentialité et Conditions réellement complètes, il reste à confirmer les pays desservis au lancement, les délais, la règle d’annulation/retour/remboursement, l’identité légale du vendeur, les durées de conservation des données et le cadre juridique applicable. Ces éléments ne doivent pas être remplacés par des valeurs inventées.
