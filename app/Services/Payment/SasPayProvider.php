<?php
declare(strict_types=1);

namespace App\Services\Payment;

use App\Core\Config;
use App\Core\HttpException;

/**
 * Adaptateur SasPay (https://docs.saspay.me) — dépôts (SoftPay / checkout) et retraits (payouts).
 *
 * Contrat identique à SimulationProvider, complété pour le réel :
 *  - startPayment(array $payment, array $methodCfg) : lance un paiement, renvoie
 *    {provider_payment_id, checkout_url, status}.
 *  - verifyPayment(string $providerPaymentId) : {status: success|failed|pending}.
 *  - requestPayout(array $withdrawal, array $methodCfg) : lance un retrait,
 *    renvoie {provider_payout_id, status}.
 *  - verifyPayout(string $providerPayoutId) : {status: success|failed|pending}.
 *  - verifySignature(string $rawBody, string $signature, array $headers) : webhook HMAC.
 *  - parseNotification(string $rawBody) : événement normalisé ou null (ignoré).
 *
 * Sécurité : montants en chaîne décimale, clé d'idempotence par opération, webhook signé
 * HMAC SHA-256 sur "{timestamp}.{corps}" avec fenêtre de 300 s, échec fermé sans secret.
 */
final class SasPayProvider
{
    public const NAME = 'saspay';
    private const WEBHOOK_TOLERANCE = 300;

    /** Transport injectable pour les tests : fn(string $method, string $path, ?array $body, ?string $idempotencyKey): array */
    public static $transport = null;

    public function __construct(private readonly array $override = [])
    {
    }

    private function cfg(string $key): mixed
    {
        $cfg = Config::get('services.payment.saspay', []);
        $cfg = is_array($cfg) ? $cfg : [];
        return array_key_exists($key, $this->override) ? $this->override[$key] : ($cfg[$key] ?? null);
    }

    public function isConfigured(): bool
    {
        return (string) $this->cfg('api_key') !== '';
    }

    /**
     * Appel HTTP vers l'API SasPay. Lève HttpException : 502 prestataire injoignable / refus,
     * 503 si l'adaptateur n'est pas configuré.
     */
    public function request(string $method, string $path, ?array $body, ?string $idempotencyKey = null): array
    {
        if (self::$transport !== null) {
            return (self::$transport)($method, $path, $body, $idempotencyKey);
        }
        if (!$this->isConfigured()) {
            throw new HttpException(503, 'SasPay n\'est pas configuré (clé API manquante).', 'provider_not_configured');
        }
        $url = rtrim((string) $this->cfg('base_url'), '/') . $path;
        $headers = [
            'Authorization: Bearer ' . $this->cfg('api_key'),
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        if ($idempotencyKey !== null) {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => (int) ($this->cfg('timeout') ?: 20),
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }
        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            $errno = curl_errno($ch);
            curl_close($ch);
            self::log("transport_error $method $path curl#$errno $err");
            $detail = Config::get('app.debug') ? " (erreur cURL #$errno : $err)" : '';
            throw new HttpException(502, 'Le prestataire SasPay est injoignable' . $detail . '.', 'provider_unreachable');
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $data = json_decode((string) $raw, true);
        if ($status < 200 || $status >= 300) {
            $code = is_array($data) ? ($data['error']['code'] ?? $data['code'] ?? null) : null;
            $msg = self::providerMessage($data);
            self::log("http_error $method $path status=$status code=" . var_export($code, true) . ' body=' . substr((string) $raw, 0, 500));
            throw new HttpException(502, 'SasPay a refusé l\'opération' . ($msg ? ' : ' . $msg : '.'), 'provider_error', [
                'http_status'   => $status,
                'provider_code' => $code,
            ]);
        }
        return is_array($data) ? $data : [];
    }

    /** Extrait un message lisible de l'enveloppe d'erreur SasPay (detail, message ou erreurs de champs). */
    private static function providerMessage(mixed $data): string
    {
        if (!is_array($data)) {
            return '';
        }
        $err = $data['error'] ?? null;
        if (is_string($err)) {
            return $err;
        }
        if (is_array($err)) {
            if (isset($err['detail']) && is_string($err['detail'])) {
                return $err['detail'];
            }
            if (isset($err['message']) && is_string($err['message'])) {
                return $err['message'];
            }
            $parts = [];
            foreach ($err as $field => $msgs) {
                if (is_array($msgs)) {
                    $parts[] = $field . ' : ' . implode(', ', array_map('strval', $msgs));
                }
            }
            if ($parts !== []) {
                return implode(' ; ', $parts);
            }
        }
        return (string) ($data['message'] ?? '');
    }

    private static function unwrap(array $res): array
    {
        $d = $res['data'] ?? $res;
        return is_array($d) ? $d : [];
    }

    /** Journal des erreurs prestataire (storage/logs/saspay.log) pour le diagnostic. */
    private static function log(string $line): void
    {
        $dir = ROOT . '/storage/logs';
        if (is_dir($dir)) {
            @file_put_contents($dir . '/saspay.log', '[' . gmdate('c') . '] ' . $line . PHP_EOL, FILE_APPEND);
        }
    }

    private static function amount(int $xaf): string
    {
        return number_format($xaf, 2, '.', '');
    }

    /**
     * Dépôt : lance un SoftPay (push mobile money) ; checkout_url peut être fourni pour une redirection.
     * Contrat API : amount (chaîne décimale), currency, country, network, customer (email, first_name,
     * last_name, phone) requis ; description, metadata optionnels.
     */
    public function startPayment(array $payment, array $methodCfg): array
    {
        $payload = [
            'amount'      => self::amount((int) $payment['amount_xaf']),
            'currency'    => (string) ($this->cfg('currency') ?: 'XAF'),
            'country'     => (string) ($this->cfg('country') ?: 'GA'),
            'network'     => (string) ($methodCfg['network'] ?? ''),
            'description' => 'Achat de Coins Duelo',
            'customer'    => is_array($payment['customer'] ?? null) ? $payment['customer'] : [],
            'metadata'    => ['payment_ref' => (string) $payment['provider_reference'], 'payment_id' => (int) $payment['id']],
        ];
        $returnUrl = (string) ($this->cfg('return_url') ?: '');
        if ($returnUrl !== '') {
            $payload['return_url'] = $returnUrl;
        }
        $res = $this->request('POST', '/payments/softpay/', $payload, 'duelo-pay-' . $payment['id']);
        $d = self::unwrap($res);
        return [
            'provider_payment_id' => (string) ($d['id'] ?? $d['payment_id'] ?? ''),
            'checkout_url'        => isset($d['checkout_url']) && $d['checkout_url'] !== '' ? (string) $d['checkout_url'] : null,
            'status'              => self::mapStatus((string) ($d['status'] ?? '')),
        ];
    }

    /** Vérifie l'état réel d'un paiement — seule source fiable pour livrer les Coins (jamais le navigateur). */
    public function verifyPayment(string $providerPaymentId): array
    {
        $res = $this->request('GET', '/payments/' . rawurlencode($providerPaymentId) . '/verify/', null);
        return ['status' => self::mapStatus((string) (self::unwrap($res)['status'] ?? ''))];
    }

    /**
     * Retrait : initialise un payout vers le numéro du joueur (IP du serveur whitelistée chez SasPay).
     * Contrat API : amount, currency, country, customer, method (code réseau du pays) et
     * recipient {msisdn} requis ; metadata optionnel.
     */
    public function requestPayout(array $withdrawal, array $methodCfg): array
    {
        $payload = [
            'amount'    => self::amount((int) $withdrawal['amount_xaf']),
            'currency'  => (string) ($this->cfg('currency') ?: 'XAF'),
            'country'   => (string) ($this->cfg('country') ?: 'GA'),
            'customer'  => is_array($withdrawal['customer'] ?? null) ? $withdrawal['customer'] : [],
            'method'    => (string) ($methodCfg['network'] ?? ''),
            'recipient' => ['msisdn' => (string) $withdrawal['recipient_msisdn']],
            'metadata'  => ['withdrawal_id' => (int) $withdrawal['id']],
        ];
        $res = $this->request('POST', '/payouts/initialize/', $payload, 'duelo-wd-' . $withdrawal['id']);
        $d = self::unwrap($res);
        return [
            'provider_payout_id' => (string) ($d['id'] ?? $d['payout_id'] ?? ''),
            'status'             => self::mapStatus((string) ($d['status'] ?? '')),
        ];
    }

    public function verifyPayout(string $providerPayoutId): array
    {
        $res = $this->request('GET', '/payouts/' . rawurlencode($providerPayoutId) . '/verify/', null);
        return ['status' => self::mapStatus((string) (self::unwrap($res)['status'] ?? ''))];
    }

    /**
     * Normalise un numéro vers le MSISDN international attendu par SasPay :
     * « 07 12 34 56 » → « +2417123456 » (indicatif du pays configuré), « +241… » et « 00241… » inchangés
     * (espaces et séparateurs retirés). Renvoie « » si le résultat est hors bornes (8 à 15 chiffres).
     */
    public static function normalizeMsisdn(string $raw, string $dialCode = '241'): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if ($raw[0] === '+') {
            $digits = '+' . preg_replace('/\D+/', '', $raw);
        } elseif (str_starts_with($raw, '00')) {
            $digits = '+' . preg_replace('/\D+/', '', substr($raw, 2));
        } else {
            $digits = preg_replace('/\D+/', '', $raw);
            if ($digits !== '' && $digits[0] === '0') {
                $digits = substr($digits, 1);
            }
            if (strlen($digits) < 6) {
                return '';
            }
            $digits = ($dialCode !== '' && str_starts_with($digits, $dialCode) && strlen($digits) > strlen($dialCode))
                ? '+' . $digits
                : '+' . $dialCode . $digits;
        }
        return preg_match('/^\+\d{8,15}$/', $digits) ? $digits : '';
    }

    /** Normalise les statuts SasPay vers success | failed | pending. */    public static function mapStatus(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'SUCCESS', 'SUCCESSFUL', 'COMPLETED', 'PAID' => 'success',
            'FAILED', 'FAILURE', 'CANCELLED', 'CANCELED', 'EXPIRED', 'REJECTED' => 'failed',
            default => 'pending',
        };
    }

    /**
     * Webhook SasPay : HMAC SHA-256 du corps brut préfixé par l'horodatage, fenêtre de 300 s,
     * en-têtes X-Webhook-Signature / X-Webhook-Timestamp. Échec fermé si aucun secret configuré.
     */
    public function verifySignature(string $rawBody, string $signature, array $headers = []): bool
    {
        $secret = (string) $this->cfg('webhook_secret');
        if ($secret === '' || $signature === '') {
            return false;
        }
        $ts = '';
        foreach ($headers as $k => $v) {
            if (strtolower((string) $k) === 'x-webhook-timestamp') {
                $ts = trim((string) $v);
            }
        }
        if ($ts === '' || !ctype_digit($ts) || abs(time() - (int) $ts) > self::WEBHOOK_TOLERANCE) {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $ts . '.' . $rawBody, $secret), $signature);
    }

    /**
     * Normalise un événement webhook. Renvoie null pour les événements sans effet
     * (transaction.created, settlement.*, wallet_transfer.*) : ils sont acquittés (2xx) sans action.
     *
     * @return null|array{reference: string, payment_id: ?string, status: string, amount_xaf: int}
     */
    public function parseNotification(string $rawBody): ?array
    {
        $d = json_decode($rawBody, true);
        if (!is_array($d)) {
            return null;
        }
        $status = match ((string) ($d['event'] ?? '')) {
            'transaction.success' => 'success',
            'transaction.failed', 'transaction.cancelled' => 'failed',
            default => '',
        };
        if ($status === '') {
            return null;
        }
        $data = is_array($d['data'] ?? null) ? $d['data'] : [];
        $meta = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];
        $ref = trim((string) ($meta['payment_ref'] ?? ''));
        if ($ref === '') {
            $ref = trim((string) ($data['reference'] ?? ''));
        }
        return [
            'reference'   => $ref,
            'payment_id'  => isset($data['id']) ? (string) $data['id'] : null,
            'status'      => $status,
            'amount_xaf'  => (int) round((float) ($data['amount'] ?? 0)),
        ];
    }
}
