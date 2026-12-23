<?php
declare(strict_types=1);

namespace App\Services\Payment;

use App\Core\Config;

/**
 * Prestataire de paiement SIMULÉ (réussite systématique).
 * Il joue le rôle du prestataire réel : il produit une notification serveur-à-serveur SIGNÉE (HMAC)
 * que PaymentService vérifie exactement comme celle d'un vrai prestataire (même contrat que
 * SasPayProvider — voir sa doc-bloc pour le contrat complet des adaptateurs).
 */
final class SimulationProvider
{
    public const NAME = 'simulation';

    private function secret(): string
    {
        return hash_hmac('sha256', 'simulation-provider', (string) Config::get('app.secret'));
    }

    /** @return array{0: string, 1: string} [corps JSON, signature] */
    public function buildNotification(array $payment, string $status = 'success'): array
    {
        $body = json_encode([
            'reference'  => $payment['provider_reference'],
            'amount_xaf' => (int) $payment['amount_xaf'],
            'status'     => $status,
            'method'     => $payment['method'],
            'paid_at'    => gmdate('c'),
        ]);
        return [$body, hash_hmac('sha256', $body, $this->secret())];
    }

    public function verifySignature(string $rawBody, string $signature, array $headers = []): bool
    {
        return hash_equals(hash_hmac('sha256', $rawBody, $this->secret()), $signature);
    }

    /** @return null|array{reference: string, payment_id: ?string, status: string, amount_xaf: int} */
    public function parseNotification(string $rawBody): ?array
    {
        $d = json_decode($rawBody, true);
        if (!is_array($d) || empty($d['reference'])) {
            return null;
        }
        return [
            'reference'   => (string) $d['reference'],
            'payment_id'  => null,
            'status'      => (($d['status'] ?? '') === 'success') ? 'success' : 'failed',
            'amount_xaf'  => (int) ($d['amount_xaf'] ?? 0),
        ];
    }
}
