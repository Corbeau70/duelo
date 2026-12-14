<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Controller, Request, Response};
use App\Services\{GameService, RevancheService};

final class MatchController extends Controller
{
    public function show(Request $req, array $p): Response
    {
        return $this->ok(GameService::view((int) $p['id'], $this->uid()));
    }

    public function state(Request $req, array $p): Response
    {
        return $this->ok(GameService::view((int) $p['id'], $this->uid()));
    }

    public function action(Request $req, array $p): Response
    {
        return $this->ok(GameService::applyAction((int) $p['id'], $this->uid(), (array) $req->body));
    }

    public function abandon(Request $req, array $p): Response
    {
        return $this->ok(GameService::abandon((int) $p['id'], $this->uid()));
    }

    public function result(Request $req, array $p): Response
    {
        $v = GameService::view((int) $p['id'], $this->uid(), false);
        return $this->ok(['match' => $v['match'], 'outcome' => $v['outcome'] ?? null, 'players' => $v['players']]);
    }

    public function current(Request $req, array $p): Response
    {
        $id = GameService::activeMatchId($this->uid());
        if ($id) {
            GameService::tick($id);
            $id = GameService::activeMatchId($this->uid());
        }
        return $this->ok(['match_id' => $id]);
    }

    public function rematch(Request $req, array $p): Response
    {
        return $this->ok(RevancheService::request((int) $p['id'], $this->uid()));
    }

    public function accept(Request $req, array $p): Response
    {
        return $this->ok(RevancheService::accept((int) $p['id'], $this->uid()));
    }

    public function reject(Request $req, array $p): Response
    {
        return $this->ok(RevancheService::reject((int) $p['id'], $this->uid()));
    }
}
