# Décision — langue des réponses de l'API

- Date : 2026-11-26
- Statut : approuvée par le propriétaire (choix recommandé par l'assistant)
- Décision : l'API fournit une seule langue de contenu par réponse. Le choix explicite du visiteur prévaut ; `Accept-Language` négocie la langue lorsque le frontend n'a pas de choix explicite à transmettre. Langues prises en charge : anglais par défaut (`en`) et français (`fr`).
- Si une traduction manque, l'API utilise l'anglais pour le contenu concerné et indique la langue effective avec `Content-Language`.

## Conséquences

- Le frontend transmet la langue choisie de façon cohérente aux appels API sous forme du paramètre `lang=en|fr`.
- L'API confirme la langue du contenu dans `Content-Language`.
- Les caches doivent distinguer les variantes linguistiques ; indiquer `Vary: Accept-Language` si cet en-tête a influencé la réponse.
- Le stockage des traductions est décrit dans `decisions/2026-11-26-stockage-traductions.md`.
