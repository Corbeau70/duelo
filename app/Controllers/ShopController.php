<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Controller, Request, Response};
use App\Services\PaymentService;

final class ShopController extends Controller
{
    public function quote(Request $req, array $p): Response
    {
        return $this->ok(PaymentService::quote((int) $req->input('amount_xaf', 0), (string) $req->input('method', '')));
    }

    public function createOrder(Request $req, array $p): Response
    {
        $order = PaymentService::createOrder(
            $this->uid(),
            (int) $req->input('amount_xaf', 0),
            (string) $req->input('method', ''),
            trim((string) $req->input('msisdn', ''))
        );
        return $this->ok($order, 201);
    }

    public function orders(Request $req, array $p): Response
    {
        return $this->ok(PaymentService::orders($this->uid(), $this->page($req)));
    }

    public function order(Request $req, array $p): Response
    {
        return $this->ok(PaymentService::find((int) $p['id'], $this->uid()));
    }

    /** Simulation de réussite : le « prestataire » notifie le serveur par une confirmation signée. */
    public function simulate(Request $req, array $p): Response
    {
        return $this->ok(PaymentService::simulate($this->uid(), (int) $p['id']));
    }

    /** Webhook serveur-à-serveur des prestataires (signature vérifiée, jamais le navigateur). */
    public function webhook(Request $req, array $p): Response
    {
        $signature = (string) ($req->header('X-Webhook-Signature') ?: $req->header('X-Signature'));
        $r = PaymentService::handleNotification($p['provider'], $req->rawBody(), $signature, [
            'X-Webhook-Timestamp' => (string) ($req->header('X-Webhook-Timestamp') ?? ''),
        ]);
        return $this->ok(['status' => $r['status']]);
    }

    /** Sonde de disponibilité (validation d'URL par le tableau de bord du prestataire) : 200 sans aucun traitement. */
    public function webhookPing(Request $req, array $p): Response
    {
        return $this->ok(['status' => 'up', 'provider' => $p['provider']]);
    }

    /** Vérification serveur-à-serveur d'une commande SasPay en attente (complément du webhook). */
    public function refresh(Request $req, array $p): Response
    {
        return $this->ok(PaymentService::refresh($this->uid(), (int) $p['id']));
    }
}
