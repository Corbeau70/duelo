<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Config, Database, GameEngineInterface, HttpException, Util};

/**
 * Cycle de vie d'une partie : STARTING → PLAYING → FINISHED.
 * Le serveur est l'autorité unique : validation des actions, minuteurs, forfaits, résultat.
 */
final class GameService
{
    private static array $engines = [];
    private const PRESENCE_SECONDS = 10;

    public static function config(string $modulePath): array
    {
        return require ROOT . '/' . $modulePath . '/config.php';
    }

    public static function engine(string $modulePath): GameEngineInterface
    {
        if (!isset(self::$engines[$modulePath])) {
            $class = self::config($modulePath)['engine'];
            self::$engines[$modulePath] = new $class();
        }
        return self::$engines[$modulePath];
    }

    public static function activeMatchId(int $userId): ?int
    {
        $id = Database::val(
            "SELECT m.id FROM match_players mp JOIN matches m ON m.id = mp.match_id
             WHERE mp.user_id = ? AND m.status IN ('starting','playing') ORDER BY m.id DESC LIMIT 1",
            [$userId]
        );
        return $id ? (int) $id : null;
    }

    /**
     * Crée une partie (à appeler dans une transaction) : engage les Coins des joueurs,
     * crée les participants et l'état initial. Retourne l'identifiant de la partie.
     */
    public static function createMatch(int $queueId, array $userIds, bool $fromReserved): int
    {
        return Database::transaction(function () use ($queueId, $userIds, $fromReserved) {
            $q = Database::one(
                'SELECT q.*, g.module_path FROM queues q JOIN games g ON g.id = q.game_id WHERE q.id = ?',
                [$queueId]
            );
            $cfg = self::config($q['module_path']);
            $seasonId = (int) Database::val("SELECT id FROM seasons WHERE status = 'active' ORDER BY id DESC LIMIT 1");
            if (!$seasonId) {
                $seasonId = (int) RankingService::ensureActive()['id'];
            }
            $amount = (int) $q['entry_amount'];
            $pre = (int) Config::get('app.pre_session_seconds', 5);
            $now = Util::now();

            $ids = array_map('intval', $userIds);
            $matchId = Database::insert(
                "INSERT INTO matches (game_id, queue_id, season_id, status, total_reward, starts_at, created_at)
                 VALUES (?, ?, ?, 'starting', ?, ?, ?)",
                [$q['game_id'], $queueId, $seasonId, $amount * count($ids), Util::after($pre), $now]
            );

            // Verrouillage des portefeuilles dans un ordre constant (évite les deadlocks)
            $sorted = $ids;
            sort($sorted);
            foreach ($sorted as $uid) {
                WalletService::commitEntry($uid, $amount, $matchId, $fromReserved);
                Database::run(
                    'INSERT INTO match_players (match_id, user_id, entry_amount, last_seen_at, joined_at) VALUES (?, ?, ?, ?, ?)',
                    [$matchId, $uid, $amount, $now, $now]
                );
            }

            $order = $ids;
            shuffle($order);   // le premier joueur est tiré au sort
            $state = self::engine($q['module_path'])->initialize($order);
            Database::run(
                'INSERT INTO match_states (match_id, state_data, current_turn_user_id, turn_deadline, version, updated_at)
                 VALUES (?, ?, ?, ?, 1, ?)',
                [$matchId, json_encode($state), self::nextTurnUser($state), Util::after($pre + (int) $cfg['turn_seconds']), $now]
            );
            return $matchId;
        });
    }

    private static function matchRow(int $matchId): array
    {
        $m = Database::one(
            'SELECT m.*, g.slug, g.name AS game_name, g.module_path, q.name AS queue_name, q.entry_amount
             FROM matches m JOIN games g ON g.id = m.game_id JOIN queues q ON q.id = m.queue_id WHERE m.id = ?',
            [$matchId]
        );
        if (!$m) {
            throw new HttpException(404, 'Partie introuvable.', 'not_found');
        }
        return $m;
    }

    private static function assertPlayer(int $matchId, int $userId): void
    {
        if (!Database::val('SELECT 1 FROM match_players WHERE match_id = ? AND user_id = ?', [$matchId, $userId])) {
            throw new HttpException(403, 'Vous ne participez pas à cette partie.', 'forbidden');
        }
    }

    public static function view(int $matchId, int $userId, bool $heartbeat = true): array
    {
        $m = self::matchRow($matchId);
        self::assertPlayer($matchId, $userId);
        if (in_array($m['status'], ['starting', 'playing'], true)) {
            if ($heartbeat) {
                Database::run('UPDATE match_players SET last_seen_at = ? WHERE match_id = ? AND user_id = ?', [Util::now(), $matchId, $userId]);
            }
            self::tick($matchId);
            $m = self::matchRow($matchId);
        }
        return self::payload($m, $userId);
    }

    private static function payload(array $m, int $viewerId): array
    {
        $engine = self::engine($m['module_path']);
        $cfg = self::config($m['module_path']);
        $st = Database::one('SELECT * FROM match_states WHERE match_id = ?', [$m['id']]);
        $state = json_decode($st['state_data'], true);
        $finished = $m['status'] === 'finished';
        $reconnect = (int) Config::get('app.reconnect_seconds', 30);
        $now = time();

        $rows = Database::all(
            'SELECT mp.user_id, mp.entry_amount, mp.result, mp.xp_earned, mp.reward_amount, mp.last_seen_at,
                    u.username, u.avatar, u.status, p.current_level
             FROM match_players mp JOIN users u ON u.id = mp.user_id JOIN player_progress p ON p.user_id = u.id
             WHERE mp.match_id = ? ORDER BY mp.id',
            [$m['id']]
        );
        $order = $state['players'] ?? [];
        $players = [];
        $me = null;
        foreach ($rows as $r) {
            $uid = (int) $r['user_id'];
            $seen = Util::ts($r['last_seen_at']);
            $idx = array_search($uid, $order, true);
            $p = [
                'id'        => $uid,
                'username'  => $r['status'] === 'deleted' ? 'Compte supprimé' : $r['username'],
                'avatar'    => avatar_url($r['status'] === 'deleted' ? null : $r['avatar']),
                'hue'       => hue_of((string) $r['username']),
                'level'     => (int) $r['current_level'],
                'index'     => $idx === false ? 0 : $idx + 1,
                'connected' => $finished || ($now - $seen) <= self::PRESENCE_SECONDS,
                'forfeit_at_ms' => $finished ? null : ($seen + $reconnect) * 1000,
                'result'    => $r['result'],
            ];
            $players[] = $p;
            if ($uid === $viewerId) {
                $me = $r + ['index' => $p['index']];
            }
        }

        $out = [
            'match' => [
                'id'            => (int) $m['id'],
                'status'        => $m['status'],
                'game_slug'     => $m['slug'],
                'game_name'     => $m['game_name'],
                'queue_name'    => $m['queue_name'],
                'entry_amount'  => (int) $m['entry_amount'],
                'total_reward'  => (int) $m['total_reward'],
                'starts_at_ms'  => Util::ms($m['starts_at']),
                'finished_at_ms' => Util::ms($m['finished_at']),
                'result'        => $m['result'],
                'end_reason'    => $m['end_reason'],
                'winner_id'     => $m['winner_id'] !== null ? (int) $m['winner_id'] : null,
                'turn_seconds'  => (int) $cfg['turn_seconds'],
                'reconnect_seconds' => $reconnect,
            ],
            'players'         => $players,
            'state'           => $engine->getState($state, $viewerId),
            'turn_user_id'    => $finished ? null : Util::intOrNull($st['current_turn_user_id']),
            'turn_deadline_ms' => $finished ? null : Util::ms($st['turn_deadline']),
            'version'         => (int) $st['version'],
            'server_now_ms'   => Util::nowMs(),
            'me'              => ['id' => $viewerId, 'index' => (int) ($me['index'] ?? 0)],
        ];

        if ($finished) {
            $wallet = WalletService::summary($viewerId);
            $out['outcome'] = [
                'result'  => $me['result'],
                'coins'   => (int) $me['reward_amount'],
                'xp'      => (int) $me['xp_earned'],
                'balance' => $wallet['available'],
                'level'   => (int) $me['current_level'],
            ];
            $out['rematch'] = RevancheService::info($m, $viewerId);
        }
        return $out;
    }

    /** Applique une action de jeu envoyée par un joueur. */
    public static function applyAction(int $matchId, int $userId, array $action): array
    {
        self::assertPlayer($matchId, $userId);
        Database::run('UPDATE match_players SET last_seen_at = ? WHERE match_id = ? AND user_id = ?', [Util::now(), $matchId, $userId]);
        self::tick($matchId);

        $playerIds = Database::transaction(function () use ($matchId, $userId, $action) {
            $m = Database::one('SELECT m.*, g.module_path FROM matches m JOIN games g ON g.id = m.game_id WHERE m.id = ? FOR UPDATE', [$matchId]);
            if (!$m || $m['status'] !== 'playing') {
                throw new HttpException(409, "La partie n'est pas en cours.", 'not_playing');
            }
            $st = Database::one('SELECT * FROM match_states WHERE match_id = ? FOR UPDATE', [$matchId]);
            $engine = self::engine($m['module_path']);
            $cfg = self::config($m['module_path']);
            $state = json_decode($st['state_data'], true);

            $check = $engine->validateAction($state, $userId, $action);
            if (!$check['ok']) {
                throw new HttpException(422, (string) $check['error'], 'invalid_action');
            }
            $new = $engine->applyAction($state, $userId, $action);
            $over = $engine->checkResult($new);
            $next = $over ? null : self::nextTurnUser($new);

            // Échéance du prochain coup : le moteur peut imposer sa propre règle
            // (ex. Shi-Fu-Mi : fenêtre de choix unique non repoussée par le 1er coup).
            $deadline = Util::after((int) $cfg['turn_seconds']);
            if (method_exists($engine, 'nextDeadline')) {
                $kept = $engine->nextDeadline(
                    $new,
                    (int) $cfg['turn_seconds'],
                    $st['turn_deadline'] !== null ? Util::ts($st['turn_deadline']) : null
                );
                if ($kept !== null) {
                    $deadline = gmdate('Y-m-d H:i:s', $kept);
                }
            }

            Database::run(
                'UPDATE match_states SET state_data = ?, current_turn_user_id = ?, turn_deadline = ?, version = version + 1, updated_at = ? WHERE match_id = ?',
                [json_encode($new), $next, $deadline, Util::now(), $matchId]
            );
            if ($over) {
                $res = $engine->getResult($new);
                RewardService::settle($matchId, $res['result'] === 'draw' ? 'draw' : 'win', $res['winner_id'], 'normal');
            }
            $ids = array_map('intval', array_column(Database::all('SELECT user_id FROM match_players WHERE match_id = ?', [$matchId]), 'user_id'));
            EventService::emit($ids, 'game:state', ['match_id' => $matchId]);
            return $ids;
        });
        unset($playerIds);
        return self::view($matchId, $userId, false);
    }

    private static function nextTurnUser(array $state): ?int
    {
        $turn = (int) ($state['turn'] ?? 0);
        return $turn > 0 ? (int) ($state['players'][$turn - 1] ?? 0) : null;
    }

    public static function abandon(int $matchId, int $userId): array
    {
        self::assertPlayer($matchId, $userId);
        Database::transaction(function () use ($matchId, $userId) {
            $m = Database::one('SELECT * FROM matches WHERE id = ? FOR UPDATE', [$matchId]);
            if (!$m || !in_array($m['status'], ['starting', 'playing'], true)) {
                throw new HttpException(409, 'Cette partie est déjà terminée.', 'finished');
            }
            $winner = self::opponentOf($matchId, $userId);
            RewardService::settle($matchId, 'forfeit', $winner, 'abandon');
        });
        return self::view($matchId, $userId, false);
    }

    private static function opponentOf(int $matchId, int $userId): int
    {
        return (int) Database::val('SELECT user_id FROM match_players WHERE match_id = ? AND user_id <> ? LIMIT 1', [$matchId, $userId]);
    }

    /**
     * Applique les règles de temps : démarrage après la pré-session, expiration du chronomètre de tour
     * et forfait après dépassement du délai de reconnexion. Appelé à chaque lecture / action.
     */
    public static function tick(int $matchId): void
    {
        $m = Database::one('SELECT id, status, starts_at FROM matches WHERE id = ?', [$matchId]);
        if (!$m || !in_array($m['status'], ['starting', 'playing'], true)) {
            return;
        }
        $now = time();
        $reconnect = (int) Config::get('app.reconnect_seconds', 30);
        $st = Database::one('SELECT turn_deadline FROM match_states WHERE match_id = ?', [$matchId]);
        $needStart = $m['status'] === 'starting' && Util::ts($m['starts_at']) <= $now;
        $expired = $st && Util::ts($st['turn_deadline']) < $now;
        $stale = (int) Database::val(
            'SELECT COUNT(*) FROM match_players WHERE match_id = ? AND last_seen_at < ?',
            [$matchId, gmdate('Y-m-d H:i:s', $now - $reconnect)]
        ) > 0;
        if (!$needStart && !$expired && !$stale) {
            return;
        }

        Database::transaction(function () use ($matchId, $reconnect) {
            $m = Database::one(
                'SELECT m.*, g.module_path FROM matches m JOIN games g ON g.id = m.game_id WHERE m.id = ? FOR UPDATE',
                [$matchId]
            );
            if (!$m || !in_array($m['status'], ['starting', 'playing'], true)) {
                return;
            }
            $now = time();
            if ($m['status'] === 'starting' && Util::ts($m['starts_at']) <= $now) {
                Database::run("UPDATE matches SET status = 'playing', started_at = ? WHERE id = ?", [Util::now(), $matchId]);
                $m['status'] = 'playing';
            }
            $st = Database::one('SELECT * FROM match_states WHERE match_id = ? FOR UPDATE', [$matchId]);
            $current = (int) $st['current_turn_user_id'];

            $stale = [];
            foreach (Database::all('SELECT user_id, last_seen_at FROM match_players WHERE match_id = ?', [$matchId]) as $p) {
                if ($now - Util::ts($p['last_seen_at']) > $reconnect) {
                    $stale[] = (int) $p['user_id'];
                }
            }
            if ($stale) {
                // Déconnexion : le joueur absent (ou, si les deux le sont, celui dont c'est le tour) est déclaré forfait
                $loser = (count($stale) === 1) ? $stale[0] : $current;
                if ($loser > 0) {
                    RewardService::settle($matchId, 'forfeit', self::opponentOf($matchId, $loser), 'disconnect');
                } else {
                    // Phase simultanée sans tour unique (ex. Shi-Fu-Mi) : égalité
                    RewardService::settle($matchId, 'draw', null, 'disconnect');
                }
            } elseif ($m['status'] === 'playing' && Util::ts($st['turn_deadline']) < $now) {
                // Chronomètre expiré : le moteur peut appliquer sa propre règle
                // (ex. Shi-Fu-Mi : coup « abandon » par défaut), sinon forfait du
                // joueur dont c'était le tour.
                $engine = self::engine($m['module_path']);
                $res = null;
                if (method_exists($engine, 'onTimeout')) {
                    $res = $engine->onTimeout(json_decode($st['state_data'], true));
                }
                if ($res !== null) {
                    if (isset($res['state'])) {
                        // L'état résolu est persisté : la révélation reste visible des deux côtés.
                        Database::run(
                            'UPDATE match_states SET state_data = ?, current_turn_user_id = NULL, version = version + 1, updated_at = ? WHERE match_id = ?',
                            [json_encode($res['state']), Util::now(), $matchId]
                        );
                    }
                    RewardService::settle($matchId, $res['result'] === 'draw' ? 'draw' : 'win', $res['winner_id'], 'timeout');
                } else {
                    RewardService::settle($matchId, 'forfeit', self::opponentOf($matchId, $current), 'timeout');
                }
            }
        });
    }

    /** Maintenance périodique (cron / service Node) : minuteurs, files, revanches, saisons. */
    public static function tickAll(): array
    {
        RankingService::ensureActive();
        MatchmakingService::expireStale();
        RevancheService::expireStale();
        SocialService::expireInvitations();
        $ids = Database::all("SELECT id FROM matches WHERE status IN ('starting','playing') ORDER BY id LIMIT 200");
        foreach ($ids as $r) {
            self::tick((int) $r['id']);
        }
        return ['matches_checked' => count($ids)];
    }
}
