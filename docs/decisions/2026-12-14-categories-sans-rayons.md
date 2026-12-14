# Catégories uniquement, sans rayons distincts

- Date : 2026-12-14
- Statut : approuvé par le propriétaire
- Choix : la boutique utilise uniquement la notion de catégorie. « Rayon » et « département » ne sont pas des types distincts dans le modèle ou dans l’interface.
- Modèle confirmé : une seule entité et table `Category`, avec une relation parent/enfant facultative pour organiser les catégories. Il n’existe pas de table `Department`.
- Conséquences : les libellés visibles emploient « catégorie » ; les catégories racines et leurs enfants restent des catégories ordinaires. Aucun changement de schéma n’est requis pour cette clarification.
- Motif : simplifier la gestion du catalogue et employer une même notion dans l’administration, la base et la boutique.
- Historique : cette décision précise la terminologie et remplace les libellés « rayons » de la décision [`2026-12-04-boutique-multi-rayons-vendeur-unique.md`](2026-12-04-boutique-multi-rayons-vendeur-unique.md). Le schéma `Category` parent/enfant demeure.
