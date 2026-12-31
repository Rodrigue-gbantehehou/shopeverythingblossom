# Adresse unique, en-têtes de sécurité et limites d'essais

- Date : 2026-12-31
- Statut : proposé, préparé en local

## Constat

- `www.shopeverythingblossom.com` et `http://` répondaient 200. L'API n'accepte que `https://shopeverythingblossom.com` : par `www`, le panier ne se chargeait pas.
- Ni le site ni l'API n'envoyaient d'en-têtes de sécurité. Les codes promo pouvaient être essayés sans limite.

## Décision

- `frontend/server.js` redirige `www` et `http` (308) vers l'adresse principale, avec le chemin et les paramètres. L'API et le webhook ne sont pas concernés.
- Le passage de `http` à `https` se fait seulement si l'hébergeur indique clairement `X-Forwarded-Proto: http`. Sans cette information, le site ne devine pas. Un cookie d'une minute empêche un navigateur de tourner en boucle.
- Site et API : HSTS de 30 jours (ni sous-domaines, ni « preload »), `nosniff`, interdiction d'afficher le site dans une autre page, `Referrer-Policy`. La politique de contenu complète du site est en mode rapport : elle ne bloque rien.
- Codes promo : 20 codes refusés par 15 minutes, par compte ou par adresse IP. Les codes valables ne comptent pas.
- Avis : 5 par heure et par compte.
- `/api/doc.json` n'existe plus en production.

## À vérifier après la mise en ligne

- `http://`, `https://` et `www` : une seule redirection, puis 200.
- Si `http://` répond encore 200, l'hébergeur ne transmet pas le protocole : activer « Force HTTPS Redirect » dans cPanel, rubrique Domaines.
