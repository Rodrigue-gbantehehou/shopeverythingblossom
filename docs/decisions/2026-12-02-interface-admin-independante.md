# Interface d’administration indépendante

- Date : 2026-12-02
- Statut : approuvé par la demande explicite du propriétaire.
- Choix : l'espace `/[locale]/admin` possède son propre tableau de bord avec une barre latérale dédiée, son en-tête et sa zone de travail. Les ressources administratives sont présentées en tableaux structurés, avec l'édition séparée dans un formulaire. La navigation et le pied de page de la boutique publique sont masqués sur cette route.
- Référence d'usage : reprendre les motifs du projet Sikaluxart (`C:\projets\sikaluxart\frontend`) — navigation groupée et iconifiée, sidebar claire, topbar fixe, tables avec recherche, compteur de lignes, actions et état vide. Garder les couleurs approuvées Blossom; l'inspiration ne remplace pas la charte.
- Adaptation mobile : la barre latérale devient un tiroir ouvrable depuis l’en-tête, et les tables défilent horizontalement.
- Présentation des formulaires (2026-12-02) : les actions « Créer » sont placées dans l'en-tête de leur section. Les formulaires courts s'ouvrent en tiroir latéral; les fiches produit, bannière, page et FAQ remplacent la liste par une vue d'édition dans l'espace de travail, sans modale. Sur mobile, le tiroir court occupe l'écran et les vues longues restent des pages défilantes. Échap, clic sur le voile et « Annuler » ferment le tiroir; le focus reste contenu dans celui-ci.
- Le tableau de bord affiche seulement les agrégats du backend déjà disponibles. Les montants de commandes multi-devises ne sont pas additionnés ni présentés comme chiffre d'affaires comptable.
- Portée : cette décision concerne le cadre visuel de l’administration. Les permissions et ressources continuent d’être vérifiées par les API existantes; elle ne crée aucun droit d’accès.
