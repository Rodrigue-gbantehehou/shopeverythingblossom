# Limitation du débit API

**Statut : proposée, seuils à confirmer par le propriétaire**  
**Date : 2026-11-27**

## Contexte

Le projet exige une protection contre les tentatives répétées d'authentification et les abus sur les opérations publiques. Symfony RateLimiter est installé dans `api/`.

## Proposition mise en œuvre pour la connexion

- Activer le throttling natif du firewall Symfony `api_login`.
- Autoriser cinq tentatives par minute par identité et adresse IP, avec une limite globale par IP cinq fois supérieure, selon les deux limiteurs fournis par Symfony.
- En cas de dépassement, répondre `429 rate_limit_exceeded` avec `Retry-After`.
- Utiliser le pool de cache `cache.rate_limiter` fourni par Symfony.
- Ajouter des limites propres aux formulaires publics et aux endpoints sensibles au moment où ces routes sont créées.

## Motif

Cette configuration utilise le mécanisme intégré au firewall JSON login et évite un compteur personnalisé. Les valeurs sont un point de départ prudent, pas une règle métier confirmée. Elles devront être revues selon le trafic attendu, la protection anti-automatisation et le stockage de cache prévu en production.

## Conséquences

- La configuration limite les essais de connexion sans modifier le modèle de comptes.
- La réponse `429` est documentée et distingue le blocage temporaire d'identifiants invalides.
- En production multi-instance, le pool devra être partagé entre les instances pour que les limites soient globales.
