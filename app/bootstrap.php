<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
define('ASSET_VERSION', '1.5.0');

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    } elseif (str_starts_with($class, 'Games\\')) {
        // Games\Puissance4\GameEngine => games/puissance4/GameEngine.php
        $parts = explode('\\', substr($class, 6));
        $dir = strtolower((string) array_shift($parts));
        $file = ROOT . '/games/' . $dir . '/' . implode('/', $parts) . '.php';
    } else {
        return;
    }
    if (is_file($file)) {
        require $file;
    }
});

App\Core\Env::load(ROOT . '/.env');
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

// Chemin de base automatique : /plateforme (WampServer) ou '' (virtual host)
$__script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
$__dir = rtrim(dirname($__script), '/');
if (str_ends_with($__dir, '/public')) {
    $__dir = substr($__dir, 0, -7);
}
define('BASE_PATH', ($__dir === '.' || $__dir === '\\') ? '' : $__dir);
unset($__script, $__dir);

require ROOT . '/app/helpers.php';

if (App\Core\Config::get('app.debug')) {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
}
ini_set('log_errors', '1');
ini_set('error_log', ROOT . '/storage/logs/php-error.log');
