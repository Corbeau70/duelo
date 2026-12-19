-- =============================================================================
-- DUELO — Seeder 004 : données initiales du jeu Garam
-- À exécuter manuellement sur une base déjà installée (après 001/002/003).
-- Idempotent : les lignes déjà présentes ne sont pas dupliquées.
-- =============================================================================

-- 1) Jeu (module_path = dossier du module, cf. games/garam/README)
INSERT INTO games (name, slug, description, category, min_players, max_players, average_duration, rules, module_path, status, created_at)
SELECT 'Garam', 'garam',
       'Duel de cartes en manches : gardez la main à la fin du 5e tour pour marquer. Posez un 3 conservé en dernière carte et réalisez un KORA : victoire immédiate !',
       'Jeux de cartes', 2, 2, 8,
       'Règles installées avec le module du jeu.', 'games/garam', 'active', UTC_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM games WHERE slug = 'garam');

-- 2) Règles détaillées (source unique : games/garam/rules.php)
UPDATE games SET rules = 'Objectif
Garam est un duel de cartes en plusieurs manches. L''objectif : avoir la main au moment où la dernière carte de la manche est posée. Chaque manche remportée vaut 1 point, et la première partie est à 2 points.

Les cartes
Le jeu utilise 23 cartes : les cartes de 3 à 8 des quatre symboles (♠ ♡ ♦ ♣), le 8 de pique étant retiré. À chaque manche, les 23 cartes sont mélangées, vous recevez 5 cartes et les 13 restantes sont écartées. Vous ne voyez jamais les cartes de votre adversaire.

Déroulement d''un tour
Le joueur qui possède la main pose une carte : son symbole s''impose. L''adversaire doit alors jouer une carte du même symbole s''il en possède une ; sinon, il joue la carte de son choix. Vous disposez de 30 secondes par coup.

Prendre la main
Pour prendre la main, il faut répondre avec une carte du même symbole et de valeur supérieure. Jouer un symbole différent ou une valeur inférieure laisse la main à votre adversaire — c''est parfois la bonne stratégie !

Gagner une manche
Une manche comporte exactement 5 tours. À la fin du cinquième tour, celui qui possède la main remporte la manche et marque 1 point. Le perdant de la manche commence la suivante avec la main.

Le KORA
Si vous remportez la manche en posant un 3 comme dernière carte — en conservant la main à l''issue de ce tour —, vous réalisez un KORA : il vaut 2 points et vous offre la victoire immédiate. Attention : si votre adversaire peut suivre le symbole avec une carte supérieure, il prend la main et votre KORA échoue.

Fin de partie
Le premier joueur à atteindre 2 points gagne la partie et remporte la totalité des engagements. Deux manches classiques suffisent, ou un seul KORA !'
WHERE slug = 'garam' AND rules IN ('', 'Règles installées avec le module du jeu.');

-- 3) Files d'attente officielles F → S (même grille que les autres jeux)
INSERT INTO queues (game_id, name, min_level, entry_amount, status, created_at)
SELECT g.id, q.name, q.min_level, q.entry_amount, 'active', UTC_TIMESTAMP()
FROM games g
JOIN (
  SELECT 'F' AS name, 0 AS min_level, 1530 AS entry_amount
  UNION ALL SELECT 'E', 3, 2975
  UNION ALL SELECT 'D', 13, 5950
  UNION ALL SELECT 'C', 28, 11900
  UNION ALL SELECT 'B', 48, 23800
  UNION ALL SELECT 'A', 72, 44200
  UNION ALL SELECT 'S', 100, 85000
) q
WHERE g.slug = 'garam'
  AND NOT EXISTS (
    SELECT 1 FROM queues existing
    WHERE existing.game_id = g.id AND existing.name = q.name
  );

-- 4) Illustration (fichier optionnel dans public/uploads/games/ ; repli
--    vectoriel automatique si le fichier est absent)
UPDATE games SET illustration = 'garam.webp' WHERE slug = 'garam' AND illustration IS NULL;

-- Vérification rapide : 1 jeu actif et 7 files
SELECT g.slug, g.status, COUNT(q.id) AS queues
FROM games g LEFT JOIN queues q ON q.game_id = g.id
WHERE g.slug = 'garam'
GROUP BY g.id, g.slug, g.status;
-- =============================================================================
