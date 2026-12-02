# Hébergement du frontend sur O2switch avec Passenger

- Date : 2026-12-02
- Statut : approuvé par le propriétaire pour préparer le déploiement
- Décision : conserver Next.js en rendu serveur et préparer une sortie `standalone` que l'outil Setup Node.js App de cPanel peut démarrer avec Passenger.
- Domaines confirmés par le propriétaire : boutique `shopeverythingblossom.com`, API `api.shopeverythingblossom.com`.
- Version runtime visée : Node.js 24, à sélectionner dans cPanel et à confirmer sur l'offre active.
- Fichier de démarrage Passenger suivi par Git : `frontend/server.js`; il charge `.next/standalone/server.js` généré par le build. Le répertoire de release racine sert de Application root cPanel, hors du document root public.
- Les variables `NEXT_PUBLIC_API_BASE_URL` et `NEXT_PUBLIC_SITE_URL` doivent être présentes lors du build. `API_BASE_URL` doit être renseignée dans l'environnement Passenger pour les appels serveur.
- L'API REST reste un service distinct. Cette décision ne configure ni domaine, ni base de données, ni mailer, ni certificats, et n'autorise pas le déploiement.
- Les quotas de processus/mémoire, versions Node disponibles, support Next.js 16 et accès persistant à l'application doivent être confirmés dans le cPanel/offre O2switch du propriétaire.
- Motif : l'application utilise App Router, SSR et routes dynamiques; un export statique ne couvre pas les fonctions utilisées. Le serveur Node.js maintenu par Passenger convient si l'offre autorise le processus web Node persistant.
