<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Config, Database, HttpException, Util};
use App\Services\Payment\SimulationProvider;

/**
 * Boutique : commandes de Coins et confirmation de paiement.
 * Les Coins ne sont JAMAIS crédités sur la foi du navigateur : uniquement après une notification
 * signée du prestataire, dont la référence, le montant et le statut sont vérifiés côté serveur.
 * Le crédit est idempotent (référence unique purchase:{id}).
 */
final class PaymentService
{
    public static function quote(int $amountXaf): array
    {
        $min = (int) Config::get('app.min_purchase_xaf');
        $max = (int) Config::get('app.max_purchase_xaf');
        if ($amountXaf < $min || $amountXaf > $max) {
            throw new HttpException(422, 'Montant invalide.', 'validation', [
                'amount_xaf' => 'Saisissez un montant entre ' . number_format($min, 0, ',', ' ') . ' et ' . number_format($max, 0, ',', ' ') . ' FCFA.',
            ]);
        }
        $rate = (int) Config::get('app.coin_rate');
        return ['amount_xaf' => $amountXaf, 'rate' => $rate, 'coins' => $amountXaf * $rate, 'min' => $min, 'max' => $max];
    }

    public static function createOrder(int $userId, int $amountXaf, string $method): array
    {
        if (!Config::get('app.features.payments')) {
            throw new HttpException(403, 'Les paiements sont désactivés en attendant la validation réglementaire.', 'disabled');
        }
        if (!isset(Config::get('services.payment.methods')[$method])) {
            throw new HttpException(422, 'Moyen de paiement invalide.', 'validation', ['method' => 'Choisissez un moyen de paiement.']);
        }
        $q = self::quote($amountXaf);
        $ref = 'SIM-' . strtoupper(bin2hex(random_bytes(6)));
        $id = Database::insert(
            "INSERT INTO payments (user_id, provider, method, provider_reference, amount_xaf, coins_amount, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)",
            [$userId, SimulationProvider::NAME, $method, $ref, $q['amount_xaf'], $q['coins'], Util::now()]
        );
        return self::find($id, $userId);
    }

    /** Simule la réussite du paiement chez le prestataire, qui notifie ensuite le serveur. */
    public static function simulate(int $userId, int $paymentId): array
    {
        $p = Database::one('SELECT * FROM payments WHERE id = ? AND user_id = ?', [$paymentId, $userId]);
        if (!$p) {
            throw new HttpException(404, 'Commande introuvable.', 'not_found');
        }
        if ($p['status'] !== 'pending') {
            throw new HttpException(409, 'Cette commande a déjà été traitée.', 'already_processed');
        }
        [$body, $sig] = (new SimulationProvider())->buildNotification($p, 'success');
        self::handleNotification(SimulationProvider::NAME, $body, $sig);
        return self::find($paymentId, $userId);
    }

    /** Point d'entrée unique des confirmations de paiement (webhook prestataire). */
    public static function handleNotification(string $provider, string $rawBody, string $signature): array
    {
        if ($provider !== SimulationProvider::NAME) {
            throw new HttpException(404, 'Prestataire inconnu.', 'unknown_provider');
        }
        if (!(new SimulationProvider())->verifySignature($rawBody, $signature)) {
            throw new HttpException(403, 'Signature de notification invalide.', 'bad_signature');
        }
        $data = json_decode($rawBody, true);
        if (!is_array($data) || empty($data['reference'])) {
            throw new HttpException(400, 'Notification illisible.', 'bad_request');
        }

        $result = Database::transaction(function () use ($data) {
            $p = Database::one('SELECT * FROM payments WHERE provider_reference = ? FOR UPDATE', [$data['reference']]);
            if (!$p) {
                throw new HttpException(404, 'Paiement inconnu.', 'not_found');
            }
            if ((int) $p['amount_xaf'] !== (int) ($data['amount_xaf'] ?? -1)) {
                throw new HttpException(422, 'Montant incohérent.', 'amount_mismatch');
            }
            if ($p['status'] === 'confirmed') {
                return ['status' => 'confirmed', 'already' => true, 'user_id' => (int) $p['user_id']];   // idempotence
            }
            if ($p['status'] !== 'pending') {
                throw new HttpException(409, 'Paiement déjà clôturé.', 'already_processed');
            }
            if (($data['status'] ?? '') === 'success') {
                WalletService::credit((int) $p['user_id'], (int) $p['coins_amount'], 'purchase_credit', 'purchase:' . $p['id'], null, (int) $p['id']);
                Database::run("UPDATE payments SET status = 'confirmed', confirmed_at = ? WHERE id = ?", [Util::now(), $p['id']]);
                NotificationService::create(
                    (int) $p['user_id'], 'purchase', 'Achat confirmé',
                    coins((int) $p['coins_amount']) . ' Ravs ont été ajoutés à votre portefeuille.', url('portefeuille')
                );
                return ['status' => 'confirmed', 'already' => false, 'user_id' => (int) $p['user_id']];
            }
            Database::run("UPDATE payments SET status = 'failed' WHERE id = ?", [$p['id']]);
            return ['status' => 'failed', 'already' => false, 'user_id' => (int) $p['user_id']];
        });
        return $result;
    }

    public static function find(int $id, int $userId): array
    {
        $p = Database::one(
            'SELECT id, provider, method, provider_reference, amount_xaf, coins_amount, status, confirmed_at, created_at
             FROM payments WHERE id = ? AND user_id = ?',
            [$id, $userId]
        );
        if (!$p) {
            throw new HttpException(404, 'Commande introuvable.', 'not_found');
        }
        return self::format($p);
    }

    private static function format(array $p): array
    {
        $methods = Config::get('services.payment.methods');
        return [
            'id'           => (int) $p['id'],
            'method'       => $p['method'],
            'method_label' => $methods[$p['method']]['label'] ?? $p['method'],
            'reference'    => $p['provider_reference'],
            'amount_xaf'   => (int) $p['amount_xaf'],
            'coins'        => (int) $p['coins_amount'],
            'status'       => $p['status'],
            'confirmed_at_ms' => Util::ms($p['confirmed_at']),
            'created_at'   => $p['created_at'],
            'created_at_ms' => Util::ms($p['created_at']),
        ];
    }

    public static function orders(int $userId, int $page = 1, int $perPage = 10): array
    {
        $total = (int) Database::val('SELECT COUNT(*) FROM payments WHERE user_id = ?', [$userId]);
        $rows = Database::all(
            'SELECT id, provider, method, provider_reference, amount_xaf, coins_amount, status, confirmed_at, created_at
             FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage),
            [$userId]
        );
        return ['rows' => array_map([self::class, 'format'], $rows), 'total' => $total, 'pages' => max(1, (int) ceil($total / $perPage)), 'page' => $page];
    }
}
