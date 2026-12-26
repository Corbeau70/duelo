<?php
declare(strict_types=1);

/**
 * Installateur local : crée la base de données, les tables, les jeux/files d'attente,
 * la première saison et (optionnellement) deux comptes de démonstration.
 * Ouvrir : http://localhost/plateforme/install.php
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\{Config, Database, Util};
use App\Services\{AuthService, ExperienceService, RankingService};

$cfg = Config::get('database');
$lock = ROOT . '/storage/installed.lock';
$isLocal = Config::get('app.env') === 'local';
$log = [];
$error = null;
$done = false;

function split_sql(string $sql): array
{
    $lines = array_filter(explode("\n", $sql), fn($l) => !str_starts_with(trim($l), '--'));
    $parts = preg_split('/;\s*\n/', implode("\n", $lines));
    return array_values(array_filter(array_map('trim', $parts), fn($s) => $s !== ''));
}

$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['action'] ?? '') : '';
if ($action && (is_file($lock) && !$isLocal)) {
    $error = "Le site est déjà installé. Supprimez storage/installed.lock pour relancer l'installation.";
    $action = '';
}

if ($action === 'install' || $action === 'reset') {
    try {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $cfg['host'], $cfg['port']);
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db = preg_replace('/[^A-Za-z0-9_]/', '', (string) $cfg['name']);

        if ($action === 'reset') {
            if (!$isLocal) {
                throw new RuntimeException('Réinitialisation autorisée uniquement avec APP_ENV=local.');
            }
            $pdo->exec("DROP DATABASE IF EXISTS `{$db}`");
            $log[] = "Base « {$db} » supprimée.";
        }
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$db}`");
        $log[] = "Base « {$db} » prête.";

        foreach (['database/migrations/001_schema.sql', 'database/seeders/001_base.sql'] as $file) {
            $already = $file !== 'database/migrations/001_schema.sql'
                && (int) $pdo->query('SELECT COUNT(*) FROM games')->fetchColumn() > 0;
            if ($already) {
                $log[] = 'Jeux déjà présents : seeders ignorés.';
                continue;
            }
            foreach (split_sql((string) file_get_contents(ROOT . '/' . $file)) as $stmt) {
                $pdo->exec($stmt);
            }
            $log[] = basename($file) . ' exécuté.';
        }

        // Règles du module Puissance 4 (source unique : games/puissance4/rules.php)
        $rules = implode("\n\n", require ROOT . '/games/puissance4/rules.php');
        $st = $pdo->prepare("UPDATE games SET rules = ? WHERE slug = 'puissance4'");
        $st->execute([$rules]);
        $log[] = 'Règles du Puissance 4 installées.';

        // À partir d'ici on utilise l'application elle-même
        $season = RankingService::ensureActive();
        $log[] = $season['name'] . ' créée (' . Config::get('app.season_days') . ' jours).';

        if (!empty($_POST['demo'])) {
            $now = Util::now();
            $xp = ExperienceService::totalXpForLevel(30);
            $ids = [];
            foreach (['Joueur1', 'Joueur2'] as $name) {
                $email = strtolower($name) . '@duelo.test';
                if (Database::val('SELECT 1 FROM users WHERE email = ?', [$email])) {
                    $ids[] = (int) Database::val('SELECT id FROM users WHERE email = ?', [$email]);
                    continue;
                }
                $id = Database::insert(
                    "INSERT INTO users (username, email, password, status, email_verified_at, last_seen_at, created_at, updated_at) VALUES (?, ?, ?, 'active', ?, ?, ?, ?)",
                    [$name, $email, AuthService::hash('Demo@1234'), $now, $now, $now, $now]
                );
                Database::run('INSERT INTO wallets (user_id, balance_available, balance_reserved, created_at, updated_at) VALUES (?, 200000, 0, ?, ?)', [$id, $now, $now]);
                Database::run('INSERT INTO player_progress (user_id, total_xp, current_level, updated_at) VALUES (?, ?, ?, ?)', [$id, $xp, ExperienceService::levelFromXp($xp), $now]);
                Database::run("INSERT INTO player_game_stats (user_id, game_id) SELECT ?, id FROM games WHERE status = 'active'", [$id]);
                Database::run('INSERT INTO season_player_stats (season_id, user_id) VALUES (?, ?)', [$season['id'], $id]);
                Database::run(
                    "INSERT INTO wallet_transactions (wallet_id, type, amount, status, reference, created_at)
                     SELECT id, 'correction', 200000, 'completed', CONCAT('demo-credit:', user_id), ? FROM wallets WHERE user_id = ?",
                    [$now, $id]
                );
                $ids[] = $id;
            }
            if (count($ids) === 2) {
                $key = min($ids) . '-' . max($ids);
                if (!Database::val('SELECT 1 FROM friendships WHERE pair_key = ?', [$key])) {
                    Database::run("INSERT INTO friendships (requester_id, receiver_id, pair_key, status, created_at, updated_at) VALUES (?, ?, ?, 'accepted', ?, ?)", [$ids[0], $ids[1], $key, $now, $now]);
                }
            }
            $log[] = 'Comptes de démonstration créés (Joueur1 / Joueur2, 200 000 Ravs, niveau ' . ExperienceService::levelFromXp($xp) . ').';
        }
        @file_put_contents($lock, gmdate('c'));
        $done = true;
    } catch (Throwable $e) {
        $error = $e->getMessage();
        if ($e instanceof PDOException && str_contains($e->getMessage(), '2002')) {
            $error .= ' — Vérifiez que WampServer est démarré (icône verte) et que MySQL tourne.';
        }
    }
}
$installed = is_file($lock);
$base = BASE_PATH;
?><!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Installation — <?= htmlspecialchars((string) Config::get('app.name')) ?></title>
<style>
:root{color-scheme:dark}*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;font:16px/1.55 system-ui,Segoe UI,sans-serif;color:#F2F5FB;
background:radial-gradient(900px 500px at 90% -10%,rgba(25,211,149,.16),transparent 60%),radial-gradient(800px 500px at -10% 0,rgba(76,141,255,.16),transparent 60%),#070B16}
.card{width:min(620px,100%);background:#111A2E;border:1px solid rgba(160,180,230,.16);border-radius:22px;padding:32px;box-shadow:0 30px 80px -30px #000}
.bar{height:4px;border-radius:4px;background:linear-gradient(90deg,#19D395 0 33%,#FFCB3D 0 66%,#4C8DFF 0);margin-bottom:22px}
h1{margin:0 0 6px;font-size:1.7rem;letter-spacing:.01em}p{color:#AAB6CF;margin:.4rem 0 1rem}
code{background:#1F2D4D;padding:2px 7px;border-radius:6px;color:#FFCB3D}
label{display:flex;gap:10px;align-items:center;margin:14px 0;color:#F2F5FB}
button,.btn{appearance:none;border:0;cursor:pointer;display:inline-block;text-decoration:none;padding:13px 22px;border-radius:12px;font-weight:700;font-size:1rem;color:#04221A;background:linear-gradient(180deg,#2BE3A7,#12B885)}
button.ghost{background:transparent;color:#FF8CA0;border:1px solid rgba(255,93,122,.4);margin-left:8px}
ul{padding-left:20px;color:#AAB6CF}li{margin:4px 0}.ok{color:#19D395}.err{background:rgba(255,93,122,.12);border:1px solid rgba(255,93,122,.4);padding:12px 14px;border-radius:12px;color:#FFB3C0;margin-bottom:16px}
table{width:100%;border-collapse:collapse;margin-top:10px}td{padding:6px 0;border-bottom:1px solid rgba(160,180,230,.12)}td:last-child{text-align:right;color:#FFCB3D}
</style></head><body><div class="card"><div class="bar"></div>
<h1>Installation de <?= htmlspecialchars((string) Config::get('app.name')) ?></h1>
<?php if ($error): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($done): ?>
  <p class="ok"><strong>Installation terminée.</strong></p>
  <ul><?php foreach ($log as $l): ?><li><?= htmlspecialchars($l) ?></li><?php endforeach; ?></ul>
  <?php if (!empty($_POST['demo'])): ?>
  <table><tr><td>Joueur1</td><td>joueur1@duelo.test</td></tr><tr><td>Joueur2</td><td>joueur2@duelo.test</td></tr><tr><td>Mot de passe</td><td>Demo@1234</td></tr></table>
  <p>Astuce : ouvrez deux navigateurs différents (ou une fenêtre privée) pour jouer l'un contre l'autre.</p>
  <?php endif; ?>
  <p><a class="btn" href="<?= $base ?>/">Ouvrir le site</a></p>
<?php else: ?>
  <p>Paramètres lus dans <code>.env</code> : base <code><?= htmlspecialchars((string) $cfg['name']) ?></code> sur <code><?= htmlspecialchars($cfg['host'] . ':' . $cfg['port']) ?></code>, utilisateur <code><?= htmlspecialchars((string) $cfg['user']) ?></code>.</p>
  <p>L'installation crée la base, les tables, le jeu Puissance 4 et ses 7 files (F → S), puis la première saison.</p>
  <form method="post">
    <label><input type="checkbox" name="demo" value="1" checked> Créer deux comptes de démonstration (200 000 Ravs, niveau 30)</label>
    <button name="action" value="install" type="submit"><?= $installed ? "Relancer l'installation" : 'Installer' ?></button>
    <?php if ($isLocal): ?><button class="ghost" name="action" value="reset" type="submit" onclick="return confirm('Supprimer toute la base et repartir de zéro ?')">Tout réinitialiser</button><?php endif; ?>
  </form>
  <?php if ($installed): ?><p>Le site semble déjà installé. <a style="color:#19D395" href="<?= $base ?>/">Ouvrir le site</a></p><?php endif; ?>
<?php endif; ?>
</div></body></html>
