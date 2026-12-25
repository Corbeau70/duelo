<?php
declare(strict_types=1);

/* Tests des paiements et retraits (logique pure, sans base de données) — exécution : php tests/payments_test.php */

error_reporting(E_ALL);

define('ROOT', dirname(__DIR__));
if (!defined('BASE_PATH')) {
    define('BASE_PATH', '');
}
require __DIR__ . '/../app/helpers.php';

spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = __DIR__ . '/../app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) { require $file; return; }
    }
});

$failures = 0;
$checks = 0;
function check(bool $cond, string $label): void {
    global $failures, $checks;
    $checks++;
    if (!$cond) { $failures++; echo "  FAIL: $label\n"; }
    else { echo "  ok: $label\n"; }
}
function throws(callable $fn, int $status, string $label): void {
    try { $fn(); check(false, $label . ' (aucune exception)'); }
    catch (\App\Core\HttpException $e) { check($e->status === $status, "$label (statut {$e->status})"); }
    catch (\Throwable $e) { check(false, $label . ' (' . get_class($e) . ')'); }
}

/* ============ DÉPÔTS : conversion FCFA → Coins (1 FCFA = 17 Coins) ============ */
echo "DEPOTS — quote\n";
$q = \App\Services\PaymentService::quote(1000);
check($q['coins'] === 17000, '1 000 FCFA = 17 000 Coins');
check($q['fee_xaf'] === 0 && $q['total_xaf'] === 1000, 'sans moyen SasPay : aucun frais');
check(\App\Services\PaymentService::quote(500)['coins'] === 8500, '500 FCFA = 8 500 Coins');
check(\App\Services\PaymentService::quote(10000)['coins'] === 170000, '10 000 FCFA = 170 000 Coins');
throws(fn() => \App\Services\PaymentService::quote(499), 422, 'dépôt de 499 FCFA refusé (minimum 500)');
check(\App\Services\PaymentService::quote(500)['amount_xaf'] === 500, 'dépôt de 500 FCFA accepté');
throws(fn() => \App\Services\PaymentService::quote(600000), 422, 'montant au-dessus du maximum refusé');

/* Frais SasPay : calculés côté serveur, Coins crédités sur le MONTANT du dépôt (hors frais) */
echo "DEPOTS — frais (ADD_ON)\n";
$q = \App\Services\PaymentService::quote(1000, 'airtel_money');
check($q['fee_percent'] === 3.5, 'taux de frais depuis la configuration (3,5 %)');
check($q['fee_xaf'] === 35, 'frais de 1 000 FCFA = 35 FCFA (arrondi au centime supérieur)');
check($q['total_xaf'] === 1035, 'total à payer = 1 035 FCFA');
check($q['coins'] === 17000, 'Coins crédités calculés sur 1 000 FCFA, pas sur 1 035');
$q = \App\Services\PaymentService::quote(501, 'airtel_money');
check($q['fee_xaf'] === 18, 'frais arrondis au FCFA supérieur (17,535 → 18)');
check($q['total_xaf'] === 519, 'total à payer = 519 FCFA');

/* ============ RETRAITS : conversion Coins → FCFA (19 Coins = 1 FCFA, partie entière) ============ */
echo "RETRAITS — quote\n";
$q = \App\Services\WithdrawalService::quote(90000);
check($q['amount_xaf'] === 4736, '90 000 Coins = 4 736 FCFA (partie entière de 4 736,84)');
check($q['debited_coins'] === 89984, 'seuls 89 984 Coins sont débités (4 736 × 19), reliquat conservé');
$q = \App\Services\WithdrawalService::quote(48000);
check($q['amount_xaf'] === 2526 && $q['debited_coins'] === 47994, '48 000 Coins = 2 526 FCFA (minimum accepté)');
check(\App\Services\WithdrawalService::quote(95000)['amount_xaf'] === 5000, '95 000 Coins = 5 000 FCFA');
throws(fn() => \App\Services\WithdrawalService::quote(47999), 422, 'retrait de 47 999 Coins refusé (minimum 48 000)');
throws(fn() => \App\Services\WithdrawalService::quote(1000000), 422, 'montant au-dessus du maximum refusé');

/* Moyens de réception : uniquement les méthodes SasPay avec payout (simulation => aucun retrait) */
echo "RETRAITS — moyens de réception\n";
$methods = \App\Core\Config::get('services.payment.methods');
foreach ($methods as $key => $m) {
    if (($m['provider'] ?? 'simulation') !== 'saspay') {
        check(!isset(\App\Services\WithdrawalService::payoutMethods()[$key]), "retrait refusé pour le moyen de démonstration $key");
    }
}

/* ============ ADAPTATEUR SASPAY : statuts ============ */
echo "SASPAY — statuts\n";
check(\App\Services\Payment\SasPayProvider::mapStatus('SUCCESS') === 'success', 'SUCCESS => success');
check(\App\Services\Payment\SasPayProvider::mapStatus('Completed') === 'success', 'COMPLETED => success');
check(\App\Services\Payment\SasPayProvider::mapStatus('FAILED') === 'failed', 'FAILED => failed');
check(\App\Services\Payment\SasPayProvider::mapStatus('cancelled') === 'failed', 'CANCELLED => failed');
check(\App\Services\Payment\SasPayProvider::mapStatus('PENDING') === 'pending', 'PENDING => pending');
check(\App\Services\Payment\SasPayProvider::mapStatus('') === 'pending', 'statut inconnu => pending (aucun crédit prématuré)');

/* ============ ADAPTATEUR SASPAY : webhook signé ============ */
echo "SASPAY — signature de webhook\n";
$provider = new \App\Services\Payment\SasPayProvider(['webhook_secret' => 'whsec_test_123', 'api_key' => 'sk_test_x']);
$ts = (string) time();
$body = json_encode(['event' => 'transaction.success', 'data' => ['id' => 'pay_1', 'amount' => '1000.00', 'metadata' => ['payment_ref' => 'DUELO-ABC123']]]);
$sig = hash_hmac('sha256', $ts . '.' . $body, 'whsec_test_123');
check($provider->verifySignature($body, $sig, ['X-Webhook-Timestamp' => $ts]), 'signature valide acceptée');
check(!$provider->verifySignature($body, $sig, ['X-Webhook-Timestamp' => (string) (time() - 400)]), 'horodatage hors fenêtre 300 s refusé');
check(!$provider->verifySignature($body . ' ', $sig, ['X-Webhook-Timestamp' => $ts]), 'corps modifié refusé');
check(!$provider->verifySignature($body, hash_hmac('sha256', $ts . '.' . $body, 'autre_secret'), ['X-Webhook-Timestamp' => $ts]), 'mauvais secret refusé');
check(!$provider->verifySignature($body, $sig, []), 'horodatage manquant refusé');
check(!(new \App\Services\Payment\SasPayProvider(['webhook_secret' => '', 'api_key' => 'k']))->verifySignature($body, $sig, ['X-Webhook-Timestamp' => $ts]), 'secret non configuré : échec fermé');

/* ============ ADAPTATEUR SASPAY : événements webhook ============ */
echo "SASPAY — événements\n";
$n = $provider->parseNotification($body);
check($n !== null && $n['status'] === 'success', 'transaction.success => confirmation');
check($n !== null && $n['reference'] === 'DUELO-ABC123', 'référence extraite des metadata');
check($n !== null && $n['amount_xaf'] === 1000, 'montant décimal "1000.00" converti en 1000');
$n = $provider->parseNotification(json_encode(['event' => 'transaction.failed', 'data' => ['id' => 'pay_1', 'amount' => '1000.00', 'metadata' => ['payment_ref' => 'DUELO-ABC123']]]));
check($n !== null && $n['status'] === 'failed', 'transaction.failed => échec');
check($provider->parseNotification(json_encode(['event' => 'transaction.created', 'data' => []])) === null, 'transaction.created ignoré');
check($provider->parseNotification(json_encode(['event' => 'settlement.completed', 'data' => []])) === null, 'settlement.* ignoré');
check($provider->parseNotification('not json') === null, 'corps illisible ignoré');
$n = $provider->parseNotification(json_encode(['event' => 'transaction.success', 'data' => ['id' => 'pay_9', 'amount' => '2500.00']]));
check($n !== null && $n['reference'] === '' && $n['payment_id'] === 'pay_9', 'sans metadata : rattrapage par identifiant prestataire');

/* ============ ADAPTATEUR SASPAY : validation des numéros (+241XXXXXXXX exclusif) ============ */
echo "SASPAY — validation MSISDN\n";
$norm = '\App\Services\Payment\SasPayProvider::normalizeMsisdn';
check($norm('+24106000000') === '+24106000000', 'format international gabonais accepté (+241 + 8 chiffres)');
check($norm('+2411234567') === '+2411234567', 'format international gabonais accepté (+241 + 7 chiffres)');
check($norm('07 12 34 56') === '', 'format local refusé');
check($norm('24107123456') === '', 'indicatif sans « + » refusé');
check($norm('+33612345678') === '', 'mauvais indicatif refusé');
check($norm('+241123456789') === '', 'nombre de chiffres incorrect refusé');
check($norm('') === '', 'numéro vide refusé');

/* ============ ADAPTATEUR SASPAY : appels API (transport simulé) ============ */
echo "SASPAY — appels API\n";
$captured = [];
\App\Services\Payment\SasPayProvider::$transport = function (string $method, string $path, ?array $body, ?string $idem) use (&$captured) {
    $captured[] = compact('method', 'path', 'body', 'idem');
    if ($path === '/payments/softpay/') {
        return ['data' => ['id' => 'pay_77', 'status' => 'PENDING', 'checkout_url' => 'https://checkout.saspay.me/s/abc']];
    }
    if ($path === '/payments/pay_77/verify/') {
        return ['data' => ['status' => 'SUCCESS']];
    }
    if ($path === '/payouts/initialize/') {
        return ['data' => ['id' => 'po_55', 'status' => 'PENDING']];
    }
    if ($path === '/payouts/po_55/verify/') {
        return ['data' => ['status' => 'FAILED']];
    }
    return [];
};
$p = $provider->startPayment(['id' => 12, 'amount_xaf' => 2500, 'provider_reference' => 'DUELO-XYZ', 'msisdn' => '0197000000', 'customer' => ['email' => 'joueur@duelo.test', 'first_name' => 'Corbeau', 'last_name' => 'Corbeau', 'phone' => '+2410197000000']], ['network' => 'airtel_ga']);
check($p === ['provider_payment_id' => 'pay_77', 'checkout_url' => 'https://checkout.saspay.me/s/abc', 'status' => 'pending'], 'startPayment : identifiant + checkout_url + statut');
check($captured[0]['method'] === 'POST' && $captured[0]['path'] === '/payments/softpay/', 'dépôt : POST /payments/softpay/');
check($captured[0]['idem'] === 'duelo-pay-12', 'dépôt : clé d\'idempotence stable par commande');
check($captured[0]['body']['amount'] === '2500.00', 'dépôt : montant en chaîne décimale');
check($captured[0]['body']['metadata']['payment_ref'] === 'DUELO-XYZ', 'dépôt : référence interne dans metadata');
check($captured[0]['body']['country'] === 'GA', 'dépôt : pays Gabon');
check($captured[0]['body']['fee_charge_mode'] === 'ADD_ON', 'dépôt : frais en ADD_ON (payés en supplément par le payeur)');
check(($captured[0]['body']['customer']['email'] ?? '') === 'joueur@duelo.test' && ($captured[0]['body']['customer']['phone'] ?? '') === '+2410197000000', 'dépôt : profil client complet (email, téléphone)');
check($provider->verifyPayment('pay_77')['status'] === 'success', 'verifyPayment : SUCCESS => success');
$w = $provider->requestPayout(['id' => 7, 'amount_xaf' => 500, 'recipient_msisdn' => '0197111122', 'customer' => ['email' => 'joueur@duelo.test', 'first_name' => 'Corbeau', 'last_name' => 'Corbeau', 'phone' => '+2410197111122']], ['network' => 'moov_ga']);
check($w['provider_payout_id'] === 'po_55', 'requestPayout : identifiant du payout');
check($captured[2]['path'] === '/payouts/initialize/' && $captured[2]['idem'] === 'duelo-wd-7', 'retrait : POST /payouts/initialize/ avec clé duelo-wd:{id}');
check($captured[2]['body']['amount'] === '500.00' && ($captured[2]['body']['recipient']['msisdn'] ?? '') === '0197111122', 'retrait : montant et recipient.msisdn');
check($captured[2]['body']['method'] === 'moov_ga' && ($captured[2]['body']['customer']['email'] ?? '') === 'joueur@duelo.test', 'retrait : method (code réseau) et profil client');
check($provider->verifyPayout('po_55')['status'] === 'failed', 'verifyPayout : FAILED => failed');
\App\Services\Payment\SasPayProvider::$transport = null;

/* Non configuré : aucune requête ne doit partir (503 explicite). */
$unconfigured = new \App\Services\Payment\SasPayProvider(['webhook_secret' => 'whsec_test_123', 'api_key' => '']);
throws(fn() => $unconfigured->request('POST', '/payments/softpay/', [], null), 503, 'adaptateur non configuré : 503 sans appel réseau');

/* ============ SÉLECTION DES PRESTATAIRES ============ */
echo "PRESTATAIRES\n";
$anySaspay = array_key_first(array_filter($methods, fn($m) => ($m['provider'] ?? '') === 'saspay'));
$anySim = array_key_first(array_filter($methods, fn($m) => ($m['provider'] ?? '') === 'simulation'));
if ($anySaspay !== null) {
    check(\App\Services\PaymentService::providerForMethod($anySaspay) === 'saspay', "méthode $anySaspay => prestataire saspay");
    check(!isset(\App\Services\PaymentService::availableMethods()[$anySaspay]), 'méthodes SasPay masquées tant que la clé API n\'est pas configurée (les moyens de démonstration restent seuls proposés)');
    check(count(\App\Services\PaymentService::availableMethods()) > 0, 'au moins un moyen de paiement reste disponible sans configuration SasPay');
}
if ($anySim !== null) {
    check(\App\Services\PaymentService::providerForMethod($anySim) === 'simulation', "méthode $anySim => prestataire simulation");
}

echo "\n$checks vérifications, $failures échec(s)\n";
exit($failures > 0 ? 1 : 0);
