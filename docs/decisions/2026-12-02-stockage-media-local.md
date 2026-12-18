# Stockage média local pour le développement

- Date : 2026-12-02
- Statut : approuvé pour le développement local
- Décision : les uploads d'images d'administration sont écrits dans `api/public/media` et servis sous `/media/`. Le nom est généré aléatoirement par le serveur. Le navigateur ne fournit jamais un chemin de fichier à enregistrer.
- Formats : JPEG, PNG et WebP uniquement, déterminés par le MIME détecté côté serveur ; limite de 5 Mio par fichier. SVG, URL distante et chemin arbitraire sont refusés.
- Références : les catégories, bannières et produits peuvent réutiliser un chemin média existant ; une image référencée par un produit, une bannière (desktop ou mobile) ou une catégorie ne peut pas être supprimée. Le formulaire produit accepte une image principale de la médiathèque dès la création.

La référence des catégories est historique et n'est plus utilisée : la décision approuvée du 2026-12-17 remplace les images de catégories par des icônes vectorielles sélectionnées dans l'administration. La règle de protection des médias référencés continue de s'appliquer aux produits et aux bannières.
- Limite : ce stockage local convient au développement sur une instance unique. Avant un hébergement multi-instance ou une production, choisir et configurer un stockage persistant adapté ; cette décision n'autorise aucun déploiement.
- Motif : fournir aux pages d'administration une gestion d'images bornée et éviter l'enregistrement de chemins ou d'URLs externes non vérifiés.
