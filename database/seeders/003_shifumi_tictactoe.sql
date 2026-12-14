-- =============================================================================
-- DUELO — Seeder 003 : données initiales des jeux Shi-Fu-Mi et Tik Tak Toe
-- À exécuter manuellement sur une base déjà installée (après 001/002).
-- Idempotent : les lignes déjà présentes ne sont pas dupliquées.
-- =============================================================================

-- 1) Jeux (module_path = dossier du module, cf. games/<slug>/README)
INSERT INTO games (name, slug, description, category, min_players, max_players, average_duration, rules, module_path, status, created_at)
SELECT 'Shi-Fu-Mi', 'shifumi',
       'Pierre, Papier ou Ciseaux : un seul choix, une fenêtre de 60 secondes, révélation simultanée. Le duel le plus direct de la plateforme.',
       'Jeux de réflexion', 2, 2, 3,
       'Règles installées avec le module du jeu.', 'games/shifumi', 'active', UTC_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM games WHERE slug = 'shifumi');

INSERT INTO games (name, slug, description, category, min_players, max_players, average_duration, rules, module_path, status, created_at)
SELECT 'Tik Tak Toe', 'tictactoe',
       'Le morpion classique en duel compétitif : alignez trois symboles avant votre adversaire sur la grille 3 × 3.',
       'Jeux de réflexion', 2, 2, 5,
       'Règles installées avec le module du jeu.', 'games/tictactoe', 'active', UTC_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM games WHERE slug = 'tictactoe');

-- 2) Règles détaillées (source unique : games/<slug>/rules.php, même mécanisme que le Puissance 4)
UPDATE games SET rules = 'Objectif
Battre votre adversaire au Pierre, Papier, Ciseaux : la pierre écrase les ciseaux, les ciseaux coupent le papier, le papier enveloppe la pierre.

Déroulement
Les deux joueurs choisissent leur coup en même temps, sans jamais voir celui de l''autre. Les trois choix sont toujours affichés à l''écran : cliquez sur Pierre, Papier ou Ciseaux pour verrouiller votre coup.

Chronomètre
Vous disposez de 60 secondes pour choisir. Une fois validé, votre coup est verrouillé : impossible de le modifier. Il reste secret jusqu''à la révélation.

Révélation
Dès que les deux coups sont posés, ils sont révélés simultanément et le serveur désigne le gagnant, ou prononce l''égalité si les coups sont identiques.

Expiration
Si le délai expire sans que vous ayez choisi, le coup « abandon » vous est attribué automatiquement : il perd face à la pierre, au papier et aux ciseaux. Si les deux joueurs sont en abandon, la partie est nulle et chacun récupère son engagement.'
WHERE slug = 'shifumi' AND rules IN ('', 'Règles installées avec le module du jeu.');

-- Mise à jour des bases déjà seedées avec l''ancienne fenêtre de 15 secondes
UPDATE games SET description = REPLACE(description, 'une fenêtre de 15 secondes', 'une fenêtre de 60 secondes') WHERE slug = 'shifumi' AND description LIKE '%15 secondes%';
UPDATE games SET rules = REPLACE(rules, 'Vous disposez de 15 secondes pour choisir.', 'Vous disposez de 60 secondes pour choisir.') WHERE slug = 'shifumi' AND rules LIKE '%15 secondes%';
UPDATE games SET rules = 'Expiration
Si le délai expire sans que vous ayez choisi, le coup « abandon » vous est attribué automatiquement : il perd face à la pierre, au papier et aux ciseaux. Si les deux joueurs sont en abandon, la partie est nulle et chacun récupère son engagement.'
WHERE slug = 'shifumi' AND rules LIKE '%vous perdez la manche par forfait%';

UPDATE games SET rules = 'Objectif
Aligner trois de vos symboles, à l''horizontale, à la verticale ou en diagonale, sur la grille de 3 × 3 cases.

Déroulement
Le joueur 1 joue avec les X, le joueur 2 avec les O, chacun son tour. Le premier joueur est tiré au sort. À chaque tour, cliquez sur une case libre pour y poser votre symbole.

Chronomètre
Vous disposez de 30 secondes par coup, comme au Puissance 4. Si le temps expire, vous êtes déclaré perdant.

Fin de partie
Le premier à aligner trois symboles gagne la totalité des engagements. Si les neuf cases sont remplies sans alignement, le match est nul : chaque joueur récupère son engagement.

Déconnexion et abandon
Si vous perdez la connexion, la partie continue : vous disposez de 30 secondes pour revenir. Passé ce délai, ou si vous abandonnez, vous perdez la partie.'
WHERE slug = 'tictactoe' AND rules IN ('', 'Règles installées avec le module du jeu.');

-- 3) Files d'attente officielles F → S (même grille que le Puissance 4)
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
WHERE g.slug IN ('shifumi', 'tictactoe')
  AND NOT EXISTS (
    SELECT 1 FROM queues existing
    WHERE existing.game_id = g.id AND existing.name = q.name
  );

-- 4) Illustrations (fichiers optionnels dans public/uploads/games/ ; repli
--    vectoriel automatique si le fichier est absent)
UPDATE games SET illustration = 'shifumi.webp'    WHERE slug = 'shifumi'    AND illustration IS NULL;
UPDATE games SET illustration = 'tictactoe.webp'  WHERE slug = 'tictactoe'  AND illustration IS NULL;

-- Vérification rapide : 2 jeux actifs et 7 files chacun
SELECT g.slug, g.status, COUNT(q.id) AS queues
FROM games g LEFT JOIN queues q ON q.game_id = g.id
WHERE g.slug IN ('shifumi', 'tictactoe')
GROUP BY g.id, g.slug, g.status;
-- =============================================================================
