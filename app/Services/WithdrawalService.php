<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Config, Database, HttpException, Util};
use App\Services\Payment\SasPayProvider;

/**
 * Retraits : conversion Coins → FCFA et paiement vers le mobile money du joueur.
 *
 * Sécurité (aucun double débit, aucun retrait fantôme) :
 *  1. La demande réserve les Coins (disponible → réservé) dans la même transaction SQL que
 *     l'insertion du retrait : solde insuffisant => demande rejetée, rien n'est écrit.
 *  2. Le payout SasPay est appelé APRÈS validation, avec clé d'idempotence stable
 *     (duelo-wd:{id}) : une reprise après timeout ne peut pas créer un second payout.
 *  3. La confirmation ne vient JAMAIS du navigateur : uniquement GET /payouts/{id}/verify/
 *     (rafraîchissement manuel, polling client ou tick interne) ou un webhook vérifié.
 *     - payout confirmé  => les Coins réservés sont débités définitivement (settleReserved).
 *     - payout échoué    => les Coins réservés sont rendus (release), retrait marqué échoué.
 *  4. Tant que le payout n'est pas confirmé, les Coins restent réservés : impossible de
 *     rejouer un retrait ou de dépenser ces Coins ailleurs.
 *
 * Taux : 19 Coins = 1 FCFA (app.coin_withdraw_rate), montants multiples du taux.
 */
final class WithdrawalService
{
    /**
     * Devis d'un retrait : 19 Coins = 1 FCFA, montant FCFA arrondi à l'ENTIER INFÉRIEUR
     * (ex. 90 000 Coins → 4 736 FCFA). Seuls les Coins convertis (4 736 × 19 = 89 984) sont
     * débités : le reliquat (16 Coins) reste dans le portefeuille.
     */
    public static function quote(int $coins): array
    {
        $rate = (int) Config::get('app.coin_withdraw_rate');
        $min = (int) Config::get('app.min_withdraw_coins');
        $max = (int) Config::get('app.max_withdraw_coins');
        if ($coins < $min || $coins > $max) {
            throw new HttpException(422, 'Montant invalide.', 'validation', [
                'coins' => 'Saisissez un montant entre ' . coins($min) . ' et ' . coins($max) . ' Coins.',
            ]);
        }
        if ($rate <= 0) {
            throw new HttpException(500, 'Taux de conversion invalide.', 'config');
        }
        $xaf = intdiv($coins, $rate);
        return ['coins' => $coins, 'rate' => $rate, 'amount_xaf' => $xaf, 'debited_coins' => $xaf * $rate, 'min' => $min, 'max' => $max];
    }

    /** Moyens de réception acceptés pour un retrait (champ payout des méthodes SasPay). */
    public static function payoutMethods(): array
    {
        $methods = [];
        foreach (PaymentService::availableMethods() as $key => $m) {
            if (!empty($m['payout'])) {
                $methods[$key] = $m;
            }
        }
        return $methods;
    }

    public static function request(int $userId, int $coins, string $method, string $msisdn): array
    {
        if (!Config::get('app.features.withdrawals')) {
            throw new HttpException(403, 'Les retraits sont momentanément désactivés.', 'disabled');
        }
        $methods = self::payoutMethods();
        if (!isset($methods[$method])) {
            throw new HttpException(422, 'Moyen de réception invalide.', 'validation', ['method' => 'Choisissez un moyen de réception.']);
        }
        if ((string) ($methods[$method]['provider'] ?? '') !== SasPayProvider::NAME) {
            throw new HttpException(422, 'Retrait non pris en charge pour ce moyen.', 'validation', ['method' => 'Choisissez un moyen de réception compatible.']);
        }
        $msisdn = SasPayProvider::normalizeMsisdn(trim($msisdn), (string) (Config::get('services.payment.saspay.dial_code') ?? '241'));
        if ($msisdn === '') {
            throw new HttpException(422, 'Numéro invalide.', 'validation', ['msisdn' => 'Saisissez un numéro au format international gabonais (+241XXXXXXXX).']);
        }
        $q = self::quote($coins);

        $id = Database::transaction(function () use ($userId, $q, $method, $msisdn) {
            $id = Database::insert(
                "INSERT INTO withdrawals (user_id, provider, method, recipient_msisdn, amount_xaf, coins_amount, status, idempotency_key, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?)",
                [$userId, SasPayProvider::NAME, $method, $msisdn, $q['amount_xaf'], $q['debited_coins'], 'duelo-wd-' . bin2hex(random_bytes(8)), Util::now(), Util::now()]
            );
            WalletService::reserve($userId, $q['debited_coins'], 'withdrawal-hold:' . $id);
            return $id;
        });

        $mCfg = $methods[$method];
        try {
            $res = (new SasPayProvider())->requestPayout(
                [
                    'id'               => $id,
                    'amount_xaf'       => $q['amount_xaf'],
                    'recipient_msisdn' => $msisdn,
                    'customer'         => PaymentService::customerOf($userId, $msisdn),
                ],
                is_array($mCfg) ? $mCfg : []
            );
        } catch (HttpException $e) {
            if ($e->errorCode === 'provider_error') {
                self::failReserved($id, $e->getMessage());
                throw $e;
            }
            // Prestataire injoignable ou non configuré : Coins maintenus en réserve, reprise possible
            Database::run(
                "UPDATE withdrawals SET failure_reason = ?, updated_at = ? WHERE id = ? AND status = 'pending'",
                [mb_substr('Reprise nécessaire : ' . $e->getMessage(), 0, 255), Util::now(), $id]
            );
            throw new HttpException(502, 'Le prestataire est momentanément injoignable : votre retrait est enregistré et reprendra automatiquement. Vos Coins restent réservés.', 'provider_unreachable');
        }
        Database::run(
            "UPDATE withdrawals SET status = 'processing', provider_payout_id = ?, updated_at = ? WHERE id = ? AND status = 'pending'",
            [$res['provider_payout_id'], Util::now(), $id]
        );
        return self::find($id, $userId);
    }

    /** Reprise d'une demande restée en attente (timeout réseau) : même clé d'idempotence, pas de doublon. */
    public static function retry(int $userId, int $id): array
    {
        $w = Database::one('SELECT * FROM withdrawals WHERE id = ? AND user_id = ?', [$id, $userId]);
        if (!$w) {
            throw new HttpException(404, 'Retrait introuvable.', 'not_found');
        }
        if ($w['status'] !== 'pending') {
            throw new HttpException(409, 'Ce retrait a déjà été transmis au prestataire.', 'already_processed');
        }
        $mCfg = Config::get('services.payment.methods')[$w['method']] ?? [];
        $res = (new SasPayProvider())->requestPayout(
            [
                'id'               => (int) $w['id'],
                'amount_xaf'       => (int) $w['amount_xaf'],
                'recipient_msisdn' => (string) $w['recipient_msisdn'],
                'customer'         => PaymentService::customerOf((int) $w['user_id'], (string) $w['recipient_msisdn']),
            ],
            is_array($mCfg) ? $mCfg : []
        );
        Database::run(
            "UPDATE withdrawals SET status = 'processing', provider_payout_id = ?, failure_reason = NULL, updated_at = ? WHERE id = ? AND status = 'pending'",
            [$res['provider_payout_id'], Util::now(), $id]
        );
        return self::refresh($userId, $id);
    }

    /** Annulation d'une demande jamais transmise au prestataire : les Coins réservés sont rendus. */
    public static function cancel(int $userId, int $id): array
    {
        $w = Database::one('SELECT * FROM withdrawals WHERE id = ? AND user_id = ?', [$id, $userId]);
        if (!$w) {
            throw new HttpException(404, 'Retrait introuvable.', 'not_found');
        }
        if ($w['status'] !== 'pending' || $w['provider_payout_id']) {
            throw new HttpException(409, 'Ce retrait est déjà en cours de traitement chez le prestataire.', 'already_processed');
        }
        $updated = Database::transaction(function () use ($w) {
            WalletService::release((int) $w['user_id'], (int) $w['coins_amount'], 'withdrawal-release:' . $w['id']);
            Database::run(
                "UPDATE withdrawals SET status = 'cancelled', updated_at = ? WHERE id = ? AND status = 'pending' AND provider_payout_id IS NULL",
                [Util::now(), $w['id']]
            );
            return true;
        });
        if (!$updated) {
            throw new HttpException(409, 'Ce retrait a déjà été traité.', 'already_processed');
        }
        return self::find($id, $userId);
    }

    /**
     * Rafraîchit l'état d'un retrait auprès de SasPay (verify) et applique la conséquence
     * wallet correspondante. Idempotent : peut être appelé par le client, le tick interne
     * ou un webhook sans risque de double effet.
     */
    public static function refresh(int $userId, int $id): array
    {
        $w = $userId > 0
            ? Database::one('SELECT * FROM withdrawals WHERE id = ? AND user_id = ?', [$id, $userId])
            : Database::one('SELECT * FROM withdrawals WHERE id = ?', [$id]);
        if (!$w) {
            throw new HttpException(404, 'Retrait introuvable.', 'not_found');
        }
        if (in_array($w['status'], ['pending', 'processing'], true) && $w['provider_payout_id']) {
            try {
                $res = (new SasPayProvider())->verifyPayout((string) $w['provider_payout_id']);
            } catch (HttpException) {
                return self::find($id, $userId);   // prestataire injoignable : état inchangé
            }
            if ($res['status'] === 'success') {
                WalletService::settleReserved((int) $w['user_id'], (int) $w['coins_amount'], 'withdrawal', 'withdrawal:' . $w['id']);
                Database::run(
                    "UPDATE withdrawals SET status = 'completed', completed_at = ?, updated_at = ? WHERE id = ? AND status IN ('pending','processing')",
                    [Util::now(), Util::now(), $w['id']]
                );
                NotificationService::create(
                    (int) $w['user_id'], 'withdrawal', 'Retrait confirmé',
                    'Votre retrait de ' . number_format((int) $w['amount_xaf'], 0, ',', ' ') . ' FCFA a été payé.', url('portefeuille')
                );
            } elseif ($res['status'] === 'failed') {
                self::failReserved((int) $w['id'], 'Paiement refusé par le prestataire.');
                NotificationService::create(
                    (int) $w['user_id'], 'withdrawal', 'Retrait échoué',
                    'Votre retrait a été refusé : les ' . coins((int) $w['coins_amount']) . ' Coins ont été remis dans votre portefeuille.', url('portefeuille')
                );
            }
        }
        return self::find($id, $userId);
    }

    /** Tick interne : vérifie les retraits en cours de traitement (webhook éventuellement manqué). */
    public static function refreshAll(): int
    {
        if (!Config::get('app.features.withdrawals')) {
            return 0;
        }
        $rows = Database::all(
            "SELECT id FROM withdrawals WHERE status IN ('pending','processing') AND provider_payout_id IS NOT NULL
             AND updated_at < (NOW() - INTERVAL 2 MINUTE) ORDER BY id LIMIT 25"
        );
        $done = 0;
        foreach ($rows as $r) {
            try {
                self::refresh(0, (int) $r['id']);
                $done++;
            } catch (\Throwable) {
                continue;   // un retrait injoignable ne bloque pas les autres
            }
        }
        return $done;
    }

    /** Payout définitivement refusé : rend les Coins réservés et clôture le retrait. */
    private static function failReserved(int $id, string $reason): void
    {
        $w = Database::one('SELECT * FROM withdrawals WHERE id = ? FOR UPDATE', [$id]);
        if (!$w || !in_array($w['status'], ['pending', 'processing'], true)) {
            return;
        }
        WalletService::release((int) $w['user_id'], (int) $w['coins_amount'], 'withdrawal-release:' . $id);
        Database::run(
            "UPDATE withdrawals SET status = 'failed', failure_reason = ?, updated_at = ? WHERE id = ? AND status IN ('pending','processing')",
            [mb_substr($reason, 0, 255), Util::now(), $id]
        );
    }

    public static function find(int $id, int $userId): array
    {
        $w = Database::one('SELECT * FROM withdrawals WHERE id = ? AND user_id = ?', [$id, $userId]);
        if (!$w) {
            throw new HttpException(404, 'Retrait introuvable.', 'not_found');
        }
        return self::format($w);
    }

    private static function format(array $w): array
    {
        $methods = Config::get('services.payment.methods');
        return [
            'id'               => (int) $w['id'],
            'method'           => $w['method'],
            'method_label'     => $methods[$w['method']]['label'] ?? $w['method'],
            'msisdn'           => self::maskMsisdn((string) $w['recipient_msisdn']),
            'amount_xaf'       => (int) $w['amount_xaf'],
            'coins'            => (int) $w['coins_amount'],
            'status'           => $w['status'],
            'failure_reason'   => $w['failure_reason'],
            'created_at'       => $w['created_at'],
            'created_at_ms'    => Util::ms($w['created_at']),
            'completed_at_ms'  => Util::ms($w['completed_at'] ?? null),
        ];
    }

    private static function maskMsisdn(string $msisdn): string
    {
        $len = strlen($msisdn);
        return $len <= 4 ? str_repeat('•', $len) : str_repeat('•', max(0, $len - 4)) . substr($msisdn, -4);
    }

    public static function list(int $userId, int $page = 1, int $perPage = 10): array
    {
        $total = (int) Database::val('SELECT COUNT(*) FROM withdrawals WHERE user_id = ?', [$userId]);
        $rows = Database::all(
            'SELECT * FROM withdrawals WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage),
            [$userId]
        );
        return ['rows' => array_map([self::class, 'format'], $rows), 'total' => $total, 'pages' => max(1, (int) ceil($total / $perPage)), 'page' => $page];
    }
}
