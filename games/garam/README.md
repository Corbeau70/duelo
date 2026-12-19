# Garam

Duel de cartes en manches : ayez la main à la fin du 5e tour de la manche pour marquer 1 point.
Un **KORA** (manche remportée avec un 3 comme dernière carte conservée) vaut 2 points : victoire immédiate.

## Règles (résumé)

- Paquet de 23 cartes : rangs 3 → 8, quatre symboles, **8 de pique retiré**.
- Chaque manche : donne de 5 cartes par joueur, 13 écartées, donne neuve à chaque manche.
- Le joueur qui a la main ouvre le tour ; son symbole est **obligatoire** pour l'adversaire s'il en possède.
- Prise de main : même symbole **et** valeur strictement supérieure ; sinon l'ouvreur conserve la main.
- 5 tours par manche ; le perdant d'une manche démarre la suivante.
- Victoire : premier à 2 points.

## Fichiers

- `config.php` — moteur, durée de tour (30 s), règle d'expiration (forfait).
- `GameEngine.php` — règles intégralement serveur (paquet, distribution, suivi de symbole, plis, manches, KORA, confidentialité des mains via `getState($state, $viewerId)`).
- `rules.php` — règles affichées sur la page publique du jeu.

## Client

- `public/assets/js/games/garam.js` — adaptateur de plateau (`window.MatchGame`).
- `public/assets/css/games/garam.css` — styles dédiés (chargés uniquement sur l'espace de jeu de Garam).

## Données

`database/seeders/004_garam.sql` (jeu, files F → S, règles) — à exécuter manuellement.
`database/migrations/004_garam.sql` — aucune modification de schéma requise.
