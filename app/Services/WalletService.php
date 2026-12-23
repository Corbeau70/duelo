<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Database, HttpException, Util};

/**
 * Portefeuille : toutes les opérations passent ici, dans une transaction SQL,
 * avec une référence unique par opération (anti double crédit / double débit).
 * Chaque écriture de solde laisse une trace dans wallet_transactions (RG-021).
 */
final class WalletService
{
    public static function summary(int $userId): array
    {
        $w = Database::one('SELECT balance_available, balance_reserved FROM wallets WHERE user_id = ?', [$userId]);
        $engaged = (int) Database::val(
            "SELECT COALESCE(SUM(mp.entry_amount), 0) FROM match_players mp
             JOIN matches m ON m.id = mp.match_id
             WHERE mp.user_id = ? AND m.status IN ('starting','playing')",
            [$userId]
        );
        return [
            'available' => (int) ($w['balance_available'] ?? 0),
            'reserved'  => (int) ($w['balance_reserved'] ?? 0),
            'engaged'   => $engaged,
        ];
    }

    /** Verrouille la ligne du portefeuille (à appeler dans une transaction). */
    public static function lock(int $userId): array
    {
        $w = Database::one('SELECT * FROM wallets WHERE user_id = ? FOR UPDATE', [$userId]);
        if (!$w) {
            throw new HttpException(404, 'Portefeuille introuvable.', 'wallet_not_found');
        }
        return $w;
    }

    private static function record(int $walletId, string $type, int $amount, string $ref, ?int $matchId = null, ?int $paymentId = null): void
    {
        try {
            Database::run(
                'INSERT INTO wallet_transactions (wallet_id, match_id, payment_id, type, amount, status, reference, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$walletId, $matchId, $paymentId, $type, $amount, 'completed', $ref, Util::now()]
            );
        } catch (\PDOException $e) {
            if (Database::isDuplicate($e)) {
                throw new HttpException(409, 'Opération déjà traitée.', 'duplicate_operation');
            }
            throw $e;
        }
    }

    /** Disponible → réservé (inscription en file). */
    public static function reserve(int $userId, int $amount, string $ref): void
    {
        Database::transaction(function () use ($userId, $amount, $ref) {
            $w = self::lock($userId);
            if ((int) $w['balance_available'] < $amount) {
                throw new HttpException(422, 'Solde insuffisant pour rejoindre cette file.', 'insufficient_funds');
            }
            self::record((int) $w['id'], 'reservation', $amount, $ref);
            Database::run(
                'UPDATE wallets SET balance_available = balance_available - ?, balance_reserved = balance_reserved + ?, updated_at = ? WHERE id = ?',
                [$amount, $amount, Util::now(), $w['id']]
            );
        });
    }

    /** Réservé → disponible (annulation / expiration). */
    public static function release(int $userId, int $amount, string $ref): void
    {
        Database::transaction(function () use ($userId, $amount, $ref) {
            $w = self::lock($userId);
            self::record((int) $w['id'], 'reservation_release', $amount, $ref);
            Database::run(
                'UPDATE wallets SET balance_available = balance_available + ?, balance_reserved = balance_reserved - ?, updated_at = ? WHERE id = ?',
                [$amount, $amount, Util::now(), $w['id']]
            );
        });
    }

    /**
     * Engagement définitif dans une partie.
     * $fromReserved = true  : les Coins étaient réservés (file d'attente).
     * $fromReserved = false : débit direct des Coins disponibles (revanche, invitation).
     */
    public static function commitEntry(int $userId, int $amount, int $matchId, bool $fromReserved): void
    {
        Database::transaction(function () use ($userId, $amount, $matchId, $fromReserved) {
            $w = self::lock($userId);
            $col = $fromReserved ? 'balance_reserved' : 'balance_available';
            if ((int) $w[$col] < $amount) {
                throw new HttpException(422, 'Solde insuffisant.', 'insufficient_funds');
            }
            self::record((int) $w['id'], 'match_entry', $amount, 'entry:' . $matchId . ':' . $userId, $matchId);
            Database::run("UPDATE wallets SET {$col} = {$col} - ?, updated_at = ? WHERE id = ?", [$amount, Util::now(), $w['id']]);
        });
    }

    /** Réservé → débité définitivement (retrait payé chez le prestataire). */
    public static function settleReserved(int $userId, int $amount, string $type, string $ref): void
    {
        Database::transaction(function () use ($userId, $amount, $type, $ref) {
            $w = self::lock($userId);
            if ((int) $w['balance_reserved'] < $amount) {
                throw new HttpException(422, 'Solde réservé insuffisant.', 'insufficient_funds');
            }
            self::record((int) $w['id'], $type, $amount, $ref);
            Database::run(
                'UPDATE wallets SET balance_reserved = balance_reserved - ?, updated_at = ? WHERE id = ?',
                [$amount, Util::now(), $w['id']]
            );
        });
    }

    /** Crédit des Coins disponibles (achat, gain, remboursement, correction). */
    public static function credit(int $userId, int $amount, string $type, string $ref, ?int $matchId = null, ?int $paymentId = null): void    {
        Database::transaction(function () use ($userId, $amount, $type, $ref, $matchId, $paymentId) {
            $w = self::lock($userId);
            self::record((int) $w['id'], $type, $amount, $ref, $matchId, $paymentId);
            Database::run(
                'UPDATE wallets SET balance_available = balance_available + ?, updated_at = ? WHERE id = ?',
                [$amount, Util::now(), $w['id']]
            );
        });
        EventService::emit($userId, 'wallet:updated', []);
    }

    public static function transactions(int $userId, int $page, int $perPage = 15, ?string $type = null): array
    {
        $wid = (int) Database::val('SELECT id FROM wallets WHERE user_id = ?', [$userId]);
        $where = 'wallet_id = ?';
        $params = [$wid];
        if ($type) {
            $where .= ' AND type = ?';
            $params[] = $type;
        }
        $total = (int) Database::val("SELECT COUNT(*) FROM wallet_transactions WHERE {$where}", $params);
        $offset = ($page - 1) * $perPage;
        $rows = Database::all(
            "SELECT id, type, amount, status, reference, match_id, payment_id, created_at
             FROM wallet_transactions WHERE {$where} ORDER BY id DESC LIMIT " . (int) $perPage . ' OFFSET ' . (int) $offset,
            $params
        );
        return ['rows' => $rows, 'total' => $total, 'pages' => max(1, (int) ceil($total / $perPage)), 'page' => $page];
    }
}
