<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Controller, Request, Response};
use App\Services\{GameService, WithdrawalService};

/** Appels serveur-à-serveur (service Node.js, tâche planifiée) protégés par X-Internal-Secret. */
final class InternalController extends Controller
{
    public function tick(Request $req, array $p): Response
    {
        return $this->ok(GameService::tickAll() + ['withdrawals_refreshed' => WithdrawalService::refreshAll()]);
    }
}
