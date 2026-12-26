<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Request, Response};
use App\Services\WithdrawalService;

final class WithdrawalController extends Controller
{
    public function quote(Request $req, array $p): Response
    {
        return $this->ok(WithdrawalService::quote((int) $req->input('coins', 0)));
    }

    public function create(Request $req, array $p): Response
    {
        return $this->ok(WithdrawalService::request(
            $this->uid(),
            (int) $req->input('coins', 0),
            (string) $req->input('method', ''),
            (string) $req->input('msisdn', '')
        ), 201);
    }

    public function index(Request $req, array $p): Response
    {
        return $this->ok(WithdrawalService::list($this->uid(), $this->page($req)));
    }

    public function show(Request $req, array $p): Response
    {
        return $this->ok(WithdrawalService::find((int) $p['id'], $this->uid()));
    }

    public function refresh(Request $req, array $p): Response
    {
        return $this->ok(WithdrawalService::refresh($this->uid(), (int) $p['id']));
    }

    public function retry(Request $req, array $p): Response
    {
        return $this->ok(WithdrawalService::retry($this->uid(), (int) $p['id']));
    }

    public function cancel(Request $req, array $p): Response
    {
        return $this->ok(WithdrawalService::cancel($this->uid(), (int) $p['id']));
    }
}
