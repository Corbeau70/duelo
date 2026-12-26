<?php
declare(strict_types=1);

/* Diagnostic cURL vers l'API SasPay, identique aux appels de l'application.
   Exécution : php tests/saspay_ping.php */

error_reporting(E_ALL);

define('ROOT', dirname(__DIR__));

spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = __DIR__ . '/../app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) { require $file; return; }
    }
});

\App\Core\Env::load(ROOT . '/.env');

$cfg = \App\Core\Config::get('services.payment.saspay', []);
$base = rtrim((string) ($cfg['base_url'] ?? ''), '/');
$key = (string) ($cfg['api_key'] ?? '');

echo "URL visée      : {$base}/\n";
echo "Clé API        : " . ($key !== '' ? 'configurée (' . substr($key, 0, 8) . '…)' : 'ABSENTE — moyens SasPay masqués sur le site') . "\n";
echo "curl.cainfo    : " . (ini_get('curl.cainfo') ?: '(non défini)') . "\n";
echo "openssl.cafile : " . (ini_get('openssl.cafile') ?: '(non défini)') . "\n\n";

if (!function_exists('curl_init')) {
    echo "ÉCHEC : l'extension cURL de PHP n'est pas chargée.\n";
    echo "Wamp : icône → PHP → Extensions PHP → cochez « php_curl », puis « Redémarrer tous les services ».\n";
    exit(1);
}

$ch = curl_init($base . '/');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_NOBODY         => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_CONNECTTIMEOUT => 10,
]);
curl_exec($ch);
$errno = curl_errno($ch);
$err = curl_error($ch);
$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);

if ($errno === 0) {
    echo "OK : cURL PHP atteint l'API (HTTP $status). Le transport fonctionne — si le site échoue\n";
    echo "encore, c'est le php.ini d'Apache (et non celui du CLI) qui manque de CA, ou l'opcache\n";
    echo "qui n'a pas été rechargé après modification.\n";
    exit(0);
}

echo "ÉCHEC cURL #$errno : $err\n\n";
echo match (true) {
    $errno === 60 || $errno === 77 => "Cause : vérification du certificat TLS impossible — bundle CA manquant (classique sur Wamp).\n"
        . "Remède :\n"
        . "  1. Téléchargez https://curl.se/ca/cacert.pem (ex. vers C:\\wamp64\\bin\\php\\cacert.pem)\n"
        . "  2. Dans php.ini ET phpForApache.ini de votre version de PHP (C:\\wamp64\\bin\\php\\php8.x.x\\), ajoutez :\n"
        . "       curl.cainfo = \"C:\\wamp64\\bin\\php\\cacert.pem\"\n"
        . "       openssl.cafile = \"C:\\wamp64\\bin\\php\\cacert.pem\"\n"
        . "  3. Wamp : « Redémarrer tous les services »\n"
        . "  4. Relancez ce script — résultat attendu : OK (HTTP 401/404).\n",
    $errno === 6 => "Cause : DNS — api.saspay.me non résolu. Vérifiez la connexion et le DNS de la machine.\n",
    $errno === 7 || $errno === 35 || $errno === 28 => "Cause : connexion bloquée ou trop lente — pare-feu/antivirus/proxy qui filtre le trafic\n"
        . "sortant de php.exe/httpd.exe (Windows peut bloquer par application), ou VPN. curl.exe passe\n"
        . "mais pas PHP : cherchez du côté des règles par application et de l'inspection HTTPS de l'antivirus.\n",
    default => "Cause inattendue — copiez le message ci-dessus pour investigation.\n",
};
exit(1);
