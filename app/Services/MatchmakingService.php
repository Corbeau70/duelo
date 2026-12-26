<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Config, Database, HttpException, Util};

/**
 * Files d'attente et association automatique des joueurs (CDC fonctionnel §4.4).
 * Les Coins sont RÉSERVÉS à l'inscription (jamais débités définitivement tant qu'aucune partie n'existe).
 */
final class MatchmakingService
{
    private const FRESH_SECONDS = 20;   // un joueur n'est apparié que s'il a donné signe de vie récemment
    private const STALE_SECONDS = 45;   // au-delà, l'inscription est expirée et les Coins libérés

    public static function queue(int $queueId): array
    {
        $q = Database::one(
            'SELECT q.*, g.status AS game_status, g.name AS game_name, g.slug AS game_slug
             FROM queues q JOIN games g ON g.id = q.game_id WHERE q.id = ?',
            [$queueId]
        );
        if (!$q) {
            throw new HttpException(404, "File d'attente introuvable.", 'not_found');
        }
        return $q;
    }

    /**
     * Conditions d'accès (§4.4.3). $subject = pseudonyme si la vérification concerne un autre joueur.
     */
    public static function assertEligible(int $userId, array $queue, ?string $subject = null): void
    {
        $who = $subject ?? 'Vous';
        $verb = static fn(string $self, string $other) => $subject === null ? $self : $other;

        if (!Config::get('app.features.paid_matches')) {
            throw new HttpException(403, 'Les parties avec engagement sont désactivées en attendant la validation réglementaire.', 'disabled');
        }
        $u = Database::one(
            'SELECT u.status, p.current_level, w.balance_available
             FROM users u JOIN player_progress p ON p.user_id = u.id JOIN wallets w ON w.user_id = u.id WHERE u.id = ?',
            [$userId]
        );
        if (!$u || $u['status'] !== 'active') {
            throw new HttpException(403, $who . $verb(' ne pouvez pas jouer (compte inactif).', ' ne peut pas jouer (compte inactif).'), 'inactive');
        }
        if ($queue['status'] !== 'active' || $queue['game_status'] !== 'active') {
            throw new HttpException(409, "Cette file d'attente n'est pas disponible.", 'queue_unavailable');
        }
        if ((int) $u['current_level'] < (int) $queue['min_level']) {
            throw new HttpException(403, $who . $verb(' devez', ' doit') . ' atteindre le niveau ' . $queue['min_level'] . ' pour cette file.', 'level_required');
        }
        if (GameService::activeMatchId($userId)) {
            throw new HttpException(409, $who . $verb(' participez', ' participe') . ' déjà à une partie.', 'in_match');
        }
        if (Database::val("SELECT 1 FROM queue_entries WHERE user_id = ? AND status = 'searching' LIMIT 1", [$userId])) {
            throw new HttpException(409, $who . $verb(' êtes', ' est') . " déjà inscrit dans une file d'attente.", 'in_queue');
        }
        if ((int) $u['balance_available'] < (int) $queue['entry_amount']) {
            throw new HttpException(422, $subject === null ? 'Solde insuffisant pour rejoindre cette file.' : $subject . " n'a pas assez de Ravs.", 'insufficient_funds');
        }
    }

    public static function join(int $userId, int $queueId): array
    {
        $queue = self::queue($queueId);
        RankingService::ensureActive();
        self::expireStale();
        // Résout une éventuelle partie abandonnée du joueur avant de contrôler l'accès
        if ($stuck = GameService::activeMatchId($userId)) {
            GameService::tick($stuck);
        }
        self::assertEligible($userId, $queue);

        $amount = (int) $queue['entry_amount'];
        $entryId = Database::transaction(function () use ($userId, $queueId, $amount) {
            WalletService::lock($userId);
            $now = Util::now();
            try {
                $id = Database::insert(
                    "INSERT INTO queue_entries (user_id, queue_id, status, active_key, reserved_amount, last_ping_at, joined_at)
                     VALUES (?, ?, 'searching', 1, ?, ?, ?)",
                    [$userId, $queueId, $amount, $now, $now]
                );
            } catch (\PDOException $e) {
                if (Database::isDuplicate($e)) {
                    throw new HttpException(409, "Vous êtes déjà inscrit dans une file d'attente.", 'in_queue');
                }
                throw $e;
            }
            WalletService::reserve($userId, $amount, 'res:' . $id);
            return $id;
        });

        EventService::emit($userId, 'queue:joined', ['queue_id' => $queueId]);
        self::tryMatch($queueId);
        return self::current($userId);
    }

    public static function cancel(int $userId): void
    {
        $done = Database::transaction(function () use ($userId) {
            $e = Database::one("SELECT * FROM queue_entries WHERE user_id = ? AND status = 'searching' FOR UPDATE", [$userId]);
            if (!$e) {
                return false;
            }
            Database::run("UPDATE queue_entries SET status = 'cancelled', active_key = NULL WHERE id = ?", [$e['id']]);
            WalletService::release($userId, (int) $e['reserved_amount'], 'rel:' . $e['id']);
            return true;
        });
        if (!$done) {
            // Déjà apparié : l'annulation classique n'est plus possible (PA-008)
            if (GameService::activeMatchId($userId)) {
                throw new HttpException(409, 'La partie est déjà créée : jouez ou abandonnez.', 'already_matched');
            }
            throw new HttpException(404, "Aucune recherche en cours.", 'no_entry');
        }
        EventService::emit($userId, 'queue:cancelled', []);
    }

    /** État de recherche du joueur (appelé en boucle par le client : sert aussi de signe de vie). */
    public static function current(int $userId): array
    {
        $e = Database::one(
            "SELECT e.id, e.queue_id, e.joined_at, q.name AS queue_name, q.entry_amount, g.name AS game_name, g.slug AS game_slug
             FROM queue_entries e JOIN queues q ON q.id = e.queue_id JOIN games g ON g.id = q.game_id
             WHERE e.user_id = ? AND e.status = 'searching' LIMIT 1",
            [$userId]
        );
        if ($e) {
            Database::run('UPDATE queue_entries SET last_ping_at = ? WHERE id = ?', [Util::now(), $e['id']]);
            self::tryMatch((int) $e['queue_id']);
            $e = Database::one(
                "SELECT e.id, e.queue_id, e.joined_at, q.name AS queue_name, q.entry_amount, g.name AS game_name, g.slug AS game_slug
                 FROM queue_entries e JOIN queues q ON q.id = e.queue_id JOIN games g ON g.id = q.game_id
                 WHERE e.user_id = ? AND e.status = 'searching' LIMIT 1",
                [$userId]
            );
        }
        $matchId = GameService::activeMatchId($userId);
        return [
            'entry' => $e ? [
                'id'           => (int) $e['id'],
                'queue_id'     => (int) $e['queue_id'],
                'queue_name'   => $e['queue_name'],
                'entry_amount' => (int) $e['entry_amount'],
                'game_name'    => $e['game_name'],
                'game_slug'    => $e['game_slug'],
                'joined_at_ms' => Util::ms($e['joined_at']),
            ] : null,
            'match_id'      => $matchId,
            'server_now_ms' => Util::nowMs(),
        ];
    }

    /** Apparie les joueurs de la file tant qu'au moins deux inscriptions valides existent (création atomique). */
    public static function tryMatch(int $queueId): void
    {
        $lock = 'duelo_mm_' . $queueId;
        if (!Database::lock($lock, 3)) {
            return;
        }
        try {
            for ($i = 0; $i < 25; $i++) {
                $created = Database::transaction(function () use ($queueId) {
                    $rows = Database::all(
                        "SELECT * FROM queue_entries WHERE queue_id = ? AND status = 'searching' AND last_ping_at >= ?
                         ORDER BY joined_at, id LIMIT 2 FOR UPDATE",
                        [$queueId, gmdate('Y-m-d H:i:s', time() - self::FRESH_SECONDS)]
                    );
                    if (count($rows) < 2 || (int) $rows[0]['user_id'] === (int) $rows[1]['user_id']) {
                        return null;
                    }
                    $users = [(int) $rows[0]['user_id'], (int) $rows[1]['user_id']];
                    $matchId = GameService::createMatch($queueId, $users, true);
                    Database::run(
                        "UPDATE queue_entries SET status = 'matched', active_key = NULL, match_id = ? WHERE id IN (?, ?)",
                        [$matchId, $rows[0]['id'], $rows[1]['id']]
                    );
                    EventService::emit($users, 'match:found', ['match_id' => $matchId]);
                    return $matchId;
                });
                if (!$created) {
                    break;
                }
            }
        } finally {
            Database::unlock($lock);
        }
    }

    /** Libère les Coins des inscriptions abandonnées (onglet fermé) : jamais de joueur fantôme apparié. */
    public static function expireStale(): void
    {
        $stale = Database::all(
            "SELECT id FROM queue_entries WHERE status = 'searching' AND last_ping_at < ? LIMIT 50",
            [gmdate('Y-m-d H:i:s', time() - self::STALE_SECONDS)]
        );
        foreach ($stale as $row) {
            Database::transaction(function () use ($row) {
                $e = Database::one("SELECT * FROM queue_entries WHERE id = ? AND status = 'searching' FOR UPDATE", [$row['id']]);
                if (!$e) {
                    return;
                }
                Database::run("UPDATE queue_entries SET status = 'expired', active_key = NULL WHERE id = ?", [$e['id']]);
                WalletService::release((int) $e['user_id'], (int) $e['reserved_amount'], 'rel:' . $e['id']);
            });
        }
    }
}
