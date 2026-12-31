# Paiement par pays avec FeexPay

- Date : 2026-12-31
- Statut : demandé par le propriétaire ; construit et testé avec un FeexPay simulé, aucun paiement réel, mise en production non réalisée
- Motif : une grande partie des clients se trouve hors du Bénin, surtout au Nigeria.

## Décision

- Le client choisit le pays depuis lequel il paie. Le choix est prérempli par l'adresse de livraison, jamais par l'adresse IP, et reste modifiable. Il ne crée aucune zone de livraison.
- La liste unique des pays et réseaux est `api/src/Payment/FeexPayCatalog.php`. Le checkout, les contrôles, les e-mails et l'administration la lisent.
- Les sept pays sont ouverts par défaut (demande du propriétaire du 2026-12-31, qui remplace « seul le Bénin est ouvert »). `FEEXPAY_DISABLED_COUNTRIES` et `FEEXPAY_DISABLED_NETWORKS` servent seulement à en fermer. Aucune page ni entrée de menu n'est ajoutée.
- Si FeexPay répond qu'un réseau est fermé pour la boutique (`NETWORK_UNAVAILABLE`, 403 `ACCESS_DENIED`, ou 404 « channel not configured »), la tentative est close sans débit, le panier et le stock sont rendus, et le réseau est masqué une heure. Le tableau de bord et l'historique de la commande le signalent. Un refus du client, une erreur de clé ou de boutique et une réponse incertaine ne masquent rien.
- Les prix et les statistiques restent en F CFA (XOF).

| Pays | Devise | Réseaux et parcours |
|---|---|---|
| Bénin | XOF | MTN, Moov, Celtiis : validation sur le téléphone |
| Nigeria | NGN | Virement bancaire ; Pay with Bank : page de la banque |
| Togo | XOF | Togocom, Moov : téléphone |
| Côte d'Ivoire | XOF | MTN : téléphone ; Wave, Orange, Djamo : page de paiement ; Moov : téléphone ou page |
| Sénégal | XOF | Orange, Wave : page de paiement ; Free : téléphone |
| Burkina Faso | XOF | Moov : téléphone ; Orange : code reçu avec `#144*4*6*montant#` ; Wave : page de paiement |
| Congo-Brazzaville | XAF | MTN : téléphone |

Coris et B-MO (Bénin) ne sont pas intégrés.

## Règles communes

- Chaque moyen de paiement a son logo et chaque pays son drapeau (demande du propriétaire). Les logos viennent des fichiers officiels de la documentation FeexPay (`docs.feexpay.me/operator/`), ramenés au même disque de 128 px ; les drapeaux sont des SVG locaux. Un pays ouvert mais momentanément indisponible reste dans la liste avec un message.
- Montants : 100 à 2 000 000 par paiement ; Nigeria 100 (virement) ou 200 (Pay with Bank) à 10 000 000 nairas. Un réseau hors limites n'est pas proposé.
- Un paiement n'est accepté que si la référence, le montant, la devise du pays et la commande correspondent. Le franc d'Afrique centrale (XAF) a la même valeur que le XOF : le montant ne change pas, mais XOF et XAF ne se remplacent jamais.
- Pages de paiement autorisées, en https et par nom exact : `feexpay.me` et ses sous-domaines pour tous ; `pay.wave.com` (Wave) ; `mpayment.orange-money.com` (Orange CI) ; `sugu.orange-sonatel.com` (Orange SN) ; `pay.djamo.com` (Djamo) ; `pay.moov.com` (Moov CI) ; `checkout.korapay.com` (Pay with Bank). Toute autre adresse fait échouer la tentative et son domaine est journalisé. Ces domaines viennent des exemples de la documentation : à vérifier au premier paiement réel.
- La documentation de Moov CI et de Free Sénégal est ambiguë (page ou téléphone) : les deux réponses sont acceptées.
- Le code d'Orange Burkina n'est ni enregistré ni journalisé. Une demande dont la réponse s'est perdue n'est donc pas renvoyée : elle se termine par le webhook ou après 15 minutes.
- Le stock est gardé 15 minutes, ou 30 minutes avec une page de paiement. Un paiement plus tardif est accepté et passe en vérification du stock.

## Nigeria

- Taux : `https://open.er-api.com/v6/latest/XOF`, une fois par jour, quand un client ouvre la page de paiement ou par la tâche `app:payments:expire-pending`. Un verrou évite les lectures simultanées ; la lecture dure 5 secondes au plus. Aucune donnée du client ou de la boutique n'est envoyée. Usage commercial permis avec le lien « Rates By Exchange Rate API », affiché au checkout. La source déconseille ses taux pour des transactions réelles et ne garantit rien : le taux est indicatif et peut différer de celui appliqué au retrait des nairas.
- Un taux nul, négatif ou qui varie de plus de 15 % est refusé et journalisé. Le dernier taux sert 72 heures au plus ; ensuite aucun paiement n'est accepté depuis le Nigeria, qui reste dans la liste avec un message, et la source est relue toutes les 5 minutes au plus.
- « Pay with Bank » : l'adresse de retour n'est envoyée que si le site a une adresse publique en https. Le 2026-12-31, FeexPay a refusé en HTTP 400 quatre essais faits depuis `http://localhost:3000` avec trois banques valides ; la cause exacte reste à confirmer par un nouvel essai.
- La raison donnée par FeexPay à chaque refus est gardée, sans donnée personnelle, dans l'historique de la commande et le journal.
- Montant arrondi au naira supérieur. Montant, devise et taux sont figés sur la tentative.
- FeexPay peut ajouter ses frais. Le montant exact du virement est celui qu'il renvoie ; un écart de plus de 10 % et 100 nairas est refusé.
- Virement : le compte, le montant et l'heure limite sont affichés, y compris après un rechargement. Le stock est gardé 10 minutes de plus que l'heure limite.
- Un paiement d'un autre montant ne valide pas la commande ; il est inscrit dans son historique, à vérifier avec FeexPay.

## Fermer un pays

Dans `api/.env.local` : `FEEXPAY_DISABLED_COUNTRIES=NG,CG` par exemple, puis vider le cache. Wave demande d'abord l'activation du compte Wave dans le tableau de bord FeexPay.

À confirmer avec FeexPay : réseaux actifs sur le compte ; pour le Nigeria, retrait des nairas vers le Bénin, taux et frais.
