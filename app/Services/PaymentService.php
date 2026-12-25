<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Config, Database, HttpException, Util};
use App\Services\Payment\{SasPayProvider, SimulationProvider};

/**
 * Boutique : commandes de Coins et confirmation de paiement.
 * Les Coins ne sont JAMAIS crédités sur la foi du navigateur : uniquement après une notification
 * signée du prestataire ou une vérification serveur-à-serveur (GET /payments/{id}/verify/),
 * dont la référence, le montant et le statut sont contrôlés côté serveur.
 * Le crédit est idempotent (référence unique purchase:{id}).
 * Les adaptateurs (SimulationProvider, SasPayProvider) partagent le contrat décrit dans SasPayProvider.
 */
final class PaymentService
{
    /** @return array<int|string, mixed> moyens de paiement utilisables selon la configuration SasPay. */
    public static function availableMethods(): array
    {
        $ready = (new SasPayProvider())->isConfigured();
        $methods = [];
        foreach ((array) Config::get('services.payment.methods', []) as $key => $m) {
            if (!is_array($m)) {
                continue;
            }
            if (($m['provider'] ?? SimulationProvider::NAME) === SasPayProvider::NAME && !$ready) {
                continue;   // SasPay non configuré : seuls les moyens de démonstration restent proposés
            }
            $methods[$key] = $m;
        }
        return $methods;
    }

    public static function providerForMethod(string $method): string
    {
        $cfg = Config::get('services.payment.methods')[$method] ?? null;
        return is_array($cfg) ? (string) ($cfg['provider'] ?? SimulationProvider::NAME) : SimulationProvider::NAME;
    }

    public static function provider(string $name): object
    {
        return match ($name) {
            SimulationProvider::NAME => new SimulationProvider(),
            SasPayProvider::NAME => new SasPayProvider(),
            default => throw new HttpException(404, 'Prestataire inconnu.', 'unknown_provider'),
        };
    }

    /**
     * Devis d'un dépôt : Coins crédités calculés sur le MONTANT DU DÉPÔT (hors frais), frais SasPay
     * (mode ADD_ON — payés en supplément par le payeur) estimés côté serveur à partir de la
     * configuration (SASPAY_FEE_PERCENT). Simulation : aucun frais.
     */
    public static function quote(int $amountXaf, string $method = ''): array
    {
        $min = (int) Config::get('app.min_purchase_xaf');
        $max = (int) Config::get('app.max_purchase_xaf');
        if ($amountXaf < $min || $amountXaf > $max) {
            throw new HttpException(422, 'Montant invalide.', 'validation', [
                'amount_xaf' => 'Saisissez un montant entre ' . number_format($min, 0, ',', ' ') . ' et ' . number_format($max, 0, ',', ' ') . ' FCFA.',
            ]);
        }
        $rate = (int) Config::get('app.coin_rate');
        $q = ['amount_xaf' => $amountXaf, 'rate' => $rate, 'coins' => $amountXaf * $rate, 'min' => $min, 'max' => $max, 'fee_percent' => 0.0, 'fee_xaf' => 0, 'total_xaf' => $amountXaf];
        if ($method !== '' && self::providerForMethod($method) === SasPayProvider::NAME) {
            $pct = (float) Config::get('services.payment.saspay.fee_percent', 0);
            $fee = $pct > 0 ? (int) ceil($amountXaf * $pct / 100) : 0;
            $q['fee_percent'] = $pct;
            $q['fee_xaf'] = $fee;
            $q['total_xaf'] = $amountXaf + $fee;
        }
        return $q;
    }

    public static function createOrder(int $userId, int $amountXaf, string $method, string $msisdn = ''): array
    {
        if (!Config::get('app.features.payments')) {
            throw new HttpException(403, 'Les paiements sont désactivés en attendant la validation réglementaire.', 'disabled');
        }
        if (!isset(self::availableMethods()[$method])) {
            throw new HttpException(422, 'Moyen de paiement invalide.', 'validation', ['method' => 'Choisissez un moyen de paiement.']);
        }
        $providerName = self::providerForMethod($method);
        $q = self::quote($amountXaf, $method);
        $msisdn = trim($msisdn);
        if ($providerName === SasPayProvider::NAME) {
            $msisdn = SasPayProvider::normalizeMsisdn($msisdn, (string) (Config::get('services.payment.saspay.dial_code') ?? '241'));
            if ($msisdn === '') {
                throw new HttpException(422, 'Numéro invalide.', 'validation', ['msisdn' => 'Saisissez un numéro au format international gabonais (+241XXXXXXXX).']);
            }
        }
        $ref = ($providerName === SasPayProvider::NAME ? 'DUELO-' : 'SIM-') . strtoupper(bin2hex(random_bytes(6)));
        $id = Database::insert(
            "INSERT INTO payments (user_id, provider, method, provider_reference, msisdn, amount_xaf, coins_amount, fee_xaf, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)",
            [$userId, $providerName, $method, $ref, $msisdn !== '' ? $msisdn : null, $q['amount_xaf'], $q['coins'], $providerName === SasPayProvider::NAME ? $q['fee_xaf'] : null, Util::now()]
        );
        if ($providerName === SasPayProvider::NAME) {
            self::startSasPay($id, $method);
        }
        return self::find($id, $userId);
    }

    /** Lance le paiement SasPay (SoftPay) après création de la commande ; échec => commande marquée échouée. */
    private static function startSasPay(int $id, string $method): void
    {
        $p = Database::one('SELECT * FROM payments WHERE id = ?', [$id]);
        $mCfg = Config::get('services.payment.methods')[$method] ?? [];
        $idem = 'duelo-pay-' . $id;
        Database::run('UPDATE payments SET idempotency_key = ? WHERE id = ?', [$idem, $id]);
        $p['customer'] = self::customerOf((int) $p['user_id'], (string) ($p['msisdn'] ?? ''));
        try {
            $res = (self::provider(SasPayProvider::NAME))->startPayment($p, is_array($mCfg) ? $mCfg : []);
        } catch (HttpException $e) {
            Database::run(
                "UPDATE payments SET status = 'failed', failure_reason = ? WHERE id = ? AND status = 'pending'",
                [mb_substr($e->getMessage(), 0, 255), $id]
            );
            throw $e;
        }
        Database::run(
            'UPDATE payments SET provider_payment_id = ?, checkout_url = ? WHERE id = ?',
            [$res['provider_payment_id'], $res['checkout_url'], $id]
        );
    }

    /** Profil client attendu par SasPay (email, prénom, nom, téléphone). */
    public static function customerOf(int $userId, string $phone): array
    {
        $u = Database::one('SELECT username, email FROM users WHERE id = ?', [$userId]);
        $name = mb_substr(trim((string) ($u['username'] ?? 'Client')), 0, 50) ?: 'Client';
        return [
            'email'      => (string) ($u['email'] ?? ''),
            'first_name' => $name,
            'last_name'  => $name,
            'phone'      => $phone,
        ];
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
        if ($p['provider'] !== SimulationProvider::NAME) {
            throw new HttpException(422, 'Simulation indisponible pour ce moyen de paiement.', 'validation');
        }
        [$body, $sig] = (new SimulationProvider())->buildNotification($p, 'success');
        self::handleNotification(SimulationProvider::NAME, $body, $sig);
        return self::find($paymentId, $userId);
    }

    /**
     * Vérification serveur-à-serveur d'une commande SasPay en attente (complément du webhook :
     * le webhook peut être perdu ou mal configuré, la vérification API reste la source fiable).
     */
    public static function refresh(int $userId, int $paymentId): array
    {
        $p = Database::one('SELECT * FROM payments WHERE id = ? AND user_id = ?', [$paymentId, $userId]);
        if (!$p) {
            throw new HttpException(404, 'Commande introuvable.', 'not_found');
        }
        if ($p['status'] === 'pending' && $p['provider'] === SasPayProvider::NAME && $p['provider_payment_id']) {
            try {
                $res = (self::provider(SasPayProvider::NAME))->verifyPayment((string) $p['provider_payment_id']);
            } catch (HttpException) {
                return self::find($paymentId, $userId);   // prestataire injoignable : reste en attente
            }
            if ($res['status'] !== 'pending') {
                self::applyNotification([
                    'reference'   => (string) $p['provider_reference'],
                    'payment_id'  => (string) $p['provider_payment_id'],
                    'status'      => $res['status'],
                    'amount_xaf'  => (int) $p['amount_xaf'],
                ]);
            }
        }
        return self::find($paymentId, $userId);
    }

    /** Point d'entrée unique des webhooks prestataires (signature vérifiée, jamais le navigateur). */
    public static function handleNotification(string $provider, string $rawBody, string $signature, array $headers = []): array
    {
        $adapter = self::provider($provider);
        if (!$adapter->verifySignature($rawBody, $signature, $headers)) {
            throw new HttpException(403, 'Signature de notification invalide.', 'bad_signature');
        }
        $notif = $adapter->parseNotification($rawBody);
        if ($notif === null) {
            return ['status' => 'ignored'];   // événement sans effet : acquitté sans action
        }
        return self::applyNotification($notif);
    }

    /** Application atomique et idempotente d'une confirmation (webhook signé ou verify API). */
    private static function applyNotification(array $notif): array
    {
        $result = Database::transaction(function () use ($notif) {
            $p = $notif['reference'] !== ''
                ? Database::one('SELECT * FROM payments WHERE provider_reference = ? FOR UPDATE', [$notif['reference']])
                : null;
            if (!$p && !empty($notif['payment_id'])) {
                $p = Database::one('SELECT * FROM payments WHERE provider_payment_id = ? FOR UPDATE', [$notif['payment_id']]);
            }
            if (!$p) {
                throw new HttpException(404, 'Paiement inconnu.', 'not_found');
            }
            // SasPay (ADD_ON) peut rapporter le montant de base ou le montant débité au payeur (base + frais)
            $expected = [(int) $p['amount_xaf']];
            if ($p['fee_xaf'] !== null) {
                $expected[] = (int) $p['amount_xaf'] + (int) $p['fee_xaf'];
            }
            if (!in_array((int) $notif['amount_xaf'], $expected, true)) {
                throw new HttpException(422, 'Montant incohérent.', 'amount_mismatch');
            }
            if ($p['status'] === 'confirmed') {
                return ['status' => 'confirmed', 'already' => true, 'user_id' => (int) $p['user_id']];   // idempotence
            }
            if ($p['status'] !== 'pending') {
                throw new HttpException(409, 'Paiement déjà clôturé.', 'already_processed');
            }
            if ($notif['status'] === 'success') {
                WalletService::credit((int) $p['user_id'], (int) $p['coins_amount'], 'purchase_credit', 'purchase:' . $p['id'], null, (int) $p['id']);
                Database::run("UPDATE payments SET status = 'confirmed', confirmed_at = ? WHERE id = ?", [Util::now(), $p['id']]);
                NotificationService::create(
                    (int) $p['user_id'], 'purchase', 'Achat confirmé',
                    coins((int) $p['coins_amount']) . ' Coins ont été ajoutés à votre portefeuille.', url('portefeuille')
                );
                return ['status' => 'confirmed', 'already' => false, 'user_id' => (int) $p['user_id']];
            }
            Database::run(
                "UPDATE payments SET status = 'failed', failure_reason = ? WHERE id = ?",
                ['Paiement refusé par le prestataire.', $p['id']]
            );
            return ['status' => 'failed', 'already' => false, 'user_id' => (int) $p['user_id']];
        });
        return $result;
    }

    public static function find(int $id, int $userId): array
    {
        $p = Database::one(
            'SELECT id, provider, method, provider_reference, amount_xaf, coins_amount, fee_xaf, status, checkout_url, confirmed_at, created_at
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
            'provider'     => $p['provider'],
            'method'       => $p['method'],
            'method_label' => $methods[$p['method']]['label'] ?? $p['method'],
            'reference'    => $p['provider_reference'],
            'amount_xaf'   => (int) $p['amount_xaf'],
            'coins'        => (int) $p['coins_amount'],
            'fee_xaf'      => (int) ($p['fee_xaf'] ?? 0),
            'total_xaf'    => (int) $p['amount_xaf'] + (int) ($p['fee_xaf'] ?? 0),
            'status'       => $p['status'],
            'checkout_url' => $p['checkout_url'] ?? null,
            'confirmed_at_ms' => Util::ms($p['confirmed_at']),
            'created_at'   => $p['created_at'],
            'created_at_ms' => Util::ms($p['created_at']),
        ];
    }

    public static function orders(int $userId, int $page = 1, int $perPage = 10): array
    {
        $total = (int) Database::val('SELECT COUNT(*) FROM payments WHERE user_id = ?', [$userId]);
        $rows = Database::all(
            'SELECT id, provider, method, provider_reference, amount_xaf, coins_amount, fee_xaf, status, checkout_url, confirmed_at, created_at
             FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage),
            [$userId]
        );
        return ['rows' => array_map([self::class, 'format'], $rows), 'total' => $total, 'pages' => max(1, (int) ceil($total / $perPage)), 'page' => $page];
    }
}
