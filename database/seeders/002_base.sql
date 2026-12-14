-- =============================================================================
-- DUELO — Seeder 002 : illustrations des jeux + bannières de démonstration
-- À exécuter manuellement après 002_schema.sql.
-- =============================================================================

-- 1) Illustrations des jeux (fichiers attendus dans public/uploads/games/)
--    Si le fichier est absent, une illustration vectorielle de secours est
--    utilisée : aucune erreur d'affichage possible.
UPDATE `games` SET `illustration` = 'puissance4.webp' WHERE `slug` = 'puissance4' AND `illustration` IS NULL;
UPDATE `games` SET `illustration` = 'awale.webp'      WHERE `slug` = 'awale'      AND `illustration` IS NULL;
UPDATE `games` SET `illustration` = 'dames.webp'      WHERE `slug` = 'dames'      AND `illustration` IS NULL;
UPDATE `games` SET `illustration` = 'yams.webp'       WHERE `slug` = 'yams'       AND `illustration` IS NULL;
UPDATE `games` SET `illustration` = 'belote.webp'     WHERE `slug` = 'belote'     AND `illustration` IS NULL;

-- 2) Bannières de démonstration (fichiers attendus dans public/uploads/banners/)
--    L'image est optionnelle : si le fichier manque, un fond dégradé + une
--    illustration vectorielle sont utilisés à la place.
INSERT INTO `banners` (`pre_title`, `title`, `text`, `btn_direction`, `btn_msg`, `image`, `status`, `position`) VALUES
('Nouveau', 'Puissance 4 est en ligne', 'Alignez quatre jetons avant votre adversaire. Duels en temps réel, files par niveau.', '/makasi/jeux/puissance4', 'Jouer maintenant', 'banner_puissance4.webp', 'active', 10),
('Boutique', 'Rechargez vos Coins', '1 FCFA = 17 Coins. Achetez en quelques secondes et rejoignez la file qui vous correspond.', '/makasi/boutique', 'Acheter des Coins', 'banner_boutique.webp', 'active', 20),
('Confrontations', 'Défiez les meilleurs joueurs', 'Rejoignez les files F à S, montez de rang et raflez le pot à chaque victoire.', '/makasi/jeux/puissance4', 'Participer maintenant', 'banner_confrontations.webp', 'active', 30),
('Bientôt', 'Awalé, Dames, Yams, Belote', 'De nouveaux jeux arrivent sur la plateforme. Restez à l''affût.', '/makasi/jeux/awale', 'Découvrir', 'banner_nouveaute.webp', 'inactive', 40);
-- La 4e bannière est inactive : elle démontre qu'une bannière désactivée
-- n'apparaît jamais dans le carousel. Passez son status à 'active' pour la voir.
