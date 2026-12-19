# Duelo — plateforme de jeux de société en ligne et de défis compétitifs

Implémentation des cahiers des charges **fonctionnel** et **technique** (v1.0) : PHP 8 (MVC) + MySQL + service temps réel Node.js/Socket.IO, interface responsive.
Jeux intégrés : **Puissance 4**, **Shi-Fu-Mi** et **Tik Tak Toe** (morpion).

---

## 1. Installation avec WampServer (5 minutes)

**Prérequis** : WampServer (PHP ≥ 8.1 avec `pdo_mysql`, Apache avec `mod_rewrite` — activés par défaut). Node.js est *optionnel*.

1. Copiez le dossier `plateforme` dans `C:\wamp64\www\` → `C:\wamp64\www\plateforme`.
2. Démarrez WampServer (icône **verte**).
3. Ouvrez **http://localhost/plateforme/install.php** et cliquez sur **Installer**
   (crée la base `duelo`, les 22 tables, Puissance 4 et ses 7 files F→S, la première saison, et 2 comptes de démonstration).
4. Ouvrez **http://localhost/plateforme/**

Comptes de démonstration (créés si la case est cochée) : `joueur1@duelo.test` et `joueur2@duelo.test` — mot de passe `Demo@1234` — 200 000 Coins, niveau 30.
**Pour tester un duel : ouvrez deux navigateurs différents (ou une fenêtre privée), connectez chaque joueur, rejoignez la même file.**

> Les paramètres de base de données se trouvent dans `.env` (par défaut : `root`, mot de passe vide, comme WampServer).
> Autre option : importer `database/migrations/001_schema.sql` puis `database/seeders/001_base.sql` dans phpMyAdmin.
> Un virtual host pointant sur `public/` fonctionne aussi (le chemin de base est détecté automatiquement).

### Temps réel (optionnel mais recommandé)
Le site fonctionne **sans Node.js** : les événements (partie trouvée, coups, revanche, messages, invitations) passent alors par un polling de 1–2 s.
Avec Node.js (≥ 18) installé, double-cliquez sur `websocket\start-websocket.bat` (ou `cd websocket && npm install && node server.js`) : Socket.IO prend le relais automatiquement.
Le service Node ne gère **jamais** de données financières ; il pousse seulement les événements émis par PHP et déclenche toutes les 5 s le « tick » des minuteurs.

### Tâche planifiée (facultative)
`cron/tick.php` applique minuteurs, files expirées, revanches et bascule de saison même si personne n'est connecté
(`php.exe C:\wamp64\www\plateforme\cron\tick.php`, toutes les minutes via le Planificateur de tâches Windows).

### En cas de problème
- Page blanche ou erreur 500 : consultez `storage/logs/php-error.log` (et passez `APP_DEBUG=true` dans `.env`).
- URL non reconnues : vérifiez que le module Apache `rewrite_module` est coché dans WampServer.
- « Base de données non installée » : relancez `install.php`.
- E-mails : en mode simulation (`MAIL_SIMULATION=true`), ils sont écrits dans `storage/logs/mail.log` et le lien de vérification est affiché sur le tableau de bord.

---

## 2. Ce qui est implémenté

| Module du CDC | Réalisation |
|---|---|
| Authentification & comptes | Inscription (pseudo/e-mail uniques, mot de passe fort, CGU, vérification d'e-mail simulée), connexion Argon2id/bcrypt, sessions HttpOnly + CSRF, limitation de tentatives, changement de pseudo (1 fois / 30 j), photo de profil, mot de passe, suppression (anonymisation) |
| Accueil | Barre supérieure (photo, pseudo, niveau, barre XP, Coins, notifications), carrousel, catalogue par catégories, recherche instantanée par nom + filtres |
| Présentation des jeux | Page par jeu : règles, durée, nombre de joueurs, files (verrouillées visibles avec le niveau requis) |
| Files & matchmaking | Conditions d'accès (§4.4.3), **Coins réservés** (jamais débités tant qu'aucune partie n'existe), écran d'attente (jeu, file, montant, chrono, annulation), appariement **atomique** (verrou MySQL par file, transactions, contrainte d'unicité d'inscription active) |
| Portefeuille | Coins disponibles / réservés / engagés, historique complet, références uniques anti-doublon, aucune modification de solde sans trace |
| Boutique | Conversion `1 FCFA = 17 Coins` (configurable), commande → **confirmation signée du prestataire vérifiée côté serveur** → crédit idempotent. **Paiement simulé : réussite systématique** |
| Progression | Barème 1/3/5 XP, `f(n) = 2 + 75·(n/85)^1,1` (service dédié), déblocage automatique des files, XP attribués une seule fois par partie |
| Espace de jeu | Pré-session animée, plateau synchronisé, chronomètre de tour **côté serveur** (30 s), déconnexion/reconnexion (30 s puis forfait), abandon, écran de fin (résultat, gain, XP, solde, stats) |
| Résultats & récompenses | Victoire = totalité des engagements, nul = remboursement, forfait = victoire de l'adversaire ; règlement atomique et idempotent (Coins + XP + stats + stats saisonnières) |
| Revanche | 6 s pour la demander (contrôlé serveur), popup chez l'adversaire, soldes et disponibilité revérifiés, demande expirée jamais acceptable |
| Profil & statistiques | Générales, par jeu, taux de victoire, historique paginé, profils publics |
| Social | Recherche, demandes d'ami, statuts (en ligne / en attente / en partie / hors ligne), messagerie temps réel réservée aux amis, invitations à jouer |
| Classement & saisons | Saisons de 25 jours automatiques et idempotentes, victoires → taux → parties, archivage des rangs finaux, consultation des saisons passées |

L'**administration** n'est pas incluse : le CDC technique (§1.3) prévoit un site distinct avec son propre cahier des charges. Les services centraux (`app/Services`) sont réutilisables par ses futures API.

### Décisions sur les points à arbitrer (§9 du CDC fonctionnel)
PA-001 reconnexion 30 s · PA-002 pas de limite d'attente (mais une inscription dont l'onglet est fermé expire après 45 s sans signe de vie, et ses Coins sont libérés — sinon un joueur « fantôme » pourrait être apparié) · PA-003 départage par taux de victoire puis parties · PA-004 formule de niveau telle que spécifiée · PA-005 invitations avec les mêmes engagements · PA-006 solde visible pendant la partie · PA-007 saisons automatiques de 25 jours · PA-008 aucune annulation après création de la partie · PA-009 Puissance 4 · PA-010 aucune commission.
Précisions retenues : la revanche se demande dans les 6 s après la fin ; l'adversaire dispose ensuite de 6 s pour répondre. Un chronomètre de tour expiré fait perdre la partie (règle de jeu configurable dans `games/puissance4/config.php`).

### Contraintes juridiques (CDC §15)
Les interrupteurs `PAYMENTS_ENABLED` et `PAID_MATCHES_ENABLED` du fichier `.env` désactivent les achats et les parties avec engagement. Le mode de paiement simulé est signalé dans l'interface. **Le modèle économique doit être validé juridiquement au Gabon avant toute activation réelle.**

---

## 3. Architecture

```
plateforme/
├── app/                 MVC : Controllers, Models, Services (logique métier), Middleware, Core
│   └── Services/        WalletService, PaymentService, MatchmakingService, GameService,
│                        RewardService, ExperienceService, RevancheService, RankingService, SocialService…
├── games/               Modules de jeu indépendants (config.php, GameEngine.php, rules.php) :
│   ├── puissance4/      — Puissance 4 (7×6, 30 s/coup)
│   ├── shifumi/         — Shi-Fu-Mi (choix simultanés secrets, 60 s, révélation serveur)
│   ├── tictactoe/       — Tik Tak Toe (morpion 3×3, 30 s/coup)
│   └── garam/           — Garam (duel de cartes, 5 tours/manche, KORA = 2 points, 30 s/coup)
├── resources/views/     Vues PHP (layouts, partials, pages)
├── public/              Point d'entrée (index.php), install.php, assets (css, js), uploads
├── routes/              web.php (pages) et api.php (API REST /api/v1)
├── database/            Migration SQL et seeders
├── websocket/           Service Node.js + Socket.IO (facultatif)
├── cron/tick.php        Tâche planifiée
└── config/, storage/, .env
```

- **Contrat d'un jeu** (`App\Core\GameEngineInterface`) : `initialize`, `validateAction`, `applyAction`, `getState`, `checkResult`, `getResult`. Pour ajouter un jeu : copier `games/puissance4/`, l'enregistrer dans la table `games` + ses files, ajouter son interface JS (voir `games/puissance4/README.md`). Deux hooks optionnels étendent le contrat pour les minuteurs : `onTimeout()` (règle d'expiration propre, ex. Shi-Fu-Mi) et `nextDeadline()` (échéance conservée au lieu d'être repoussée). Le client est piloté par un adaptateur `window.MatchGame` (`public/assets/js/games/<slug>.js`) chargé avant `match.js` ; les hooks `canPlay`, `build`, `render`, `banner`, `reason`, `drawReason` y sont reconnus.
- **Ajout d'un jeu sur une base existante** : exécuter le seeder correspondant (ex. `database/seeders/003_shifumi_tictactoe.sql`, idempotent — aucun changement de schéma nécessaire, l'état de partie est un JSON générique dans `match_states`).
- **Sécurité** : requêtes préparées, validation serveur, CSRF sur toutes les écritures API, mots de passe hashés, uploads contrôlés (type réel, taille, nom aléatoire, exécution interdite), débits/crédits uniquement par les services (références uniques, transactions, verrous de lignes), le client n'envoie que le numéro de colonne : tour, règles, minuteur et résultat sont décidés par le serveur.
- **Écarts assumés avec le CDC technique** : le modèle `Match` s'appelle `GameMatch` (`match` est un mot réservé en PHP 8) ; l'envoi d'avatar utilise `POST /users/me/avatar` (PHP n'analyse pas le multipart en `PUT`) ; les événements `game:action*` transitent par l'API REST (validation serveur) et non par le socket ; réinitialisation du mot de passe par e-mail hors périmètre, comme prévu.

## 4. Conception visuelle
Identité « arène nocturne » : encre profonde, **jade** (jeu et progression), **or** (Coins) et **azur** (social) — un clin d'œil aux couleurs du drapeau gabonais, repris dans le filet tricolore. Plateau tactile en relief, rangs F→S en hexagones colorés, typographies *Chakra Petch* (titres, chiffres) et *Inter* (texte) chargées depuis Google Fonts avec polices de secours système. Responsive (barre latérale → navigation basse sur mobile), contrastes AA, navigation clavier (flèches / touches 1-7 sur le plateau), `prefers-reduced-motion` respecté.
