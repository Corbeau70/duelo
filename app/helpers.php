<?php
declare(strict_types=1);

use App\Core\{Config, Response, View, HttpException, Request};

function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    $path = ltrim($path, '/');
    return BASE_PATH . '/' . $path;
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/')) . '?v=' . ASSET_VERSION;
}

/** Montant de Coins avec espace fine insécable : 85 000 */
function coins(int|string|null $n): string
{
    return str_replace(',', "\u{202F}", number_format((int) $n, 0, '.', ','));
}

function icon(string $name, string $class = ''): string
{
    if ($name === 'coin') {
        return '<img class="ic ' . e($class) . '" src="' . e(asset('img/piece.webp')) . '" alt="" aria-hidden="true" loading="lazy">';
    }
    return '<svg class="ic ' . e($class) . '" aria-hidden="true" focusable="false"><use href="#i-' . e($name) . '"/></svg>';
}

function hue_of(string $seed): int
{
    return crc32($seed) % 360;
}

function avatar_url(?string $file): ?string
{
    return $file ? url('uploads/avatars/' . $file) : null;
}

/** Avatar : photo si disponible, sinon initiales sur dégradé déterministe. */
function avatar(array $u, string $size = 'md'): string
{
    $name = (string) ($u['username'] ?? '?');
    $cls = 'avatar avatar-' . $size;
    if (!empty($u['avatar'])) {
        return '<span class="' . $cls . '"><img src="' . e(avatar_url($u['avatar'])) . '" alt="" loading="lazy"></span>';
    }
    $initials = mb_strtoupper(mb_substr($name, 0, 2));
    return '<span class="' . $cls . '" style="--h:' . hue_of($name) . '" aria-hidden="true"><b>' . e($initials) . '</b></span>';
}

function fmt_date(?string $utc, string $format = 'd/m/Y H:i'): string
{
    if (!$utc) {
        return '—';
    }
    try {
        $d = new DateTime($utc, new DateTimeZone('UTC'));
        $d->setTimezone(new DateTimeZone('Africa/Libreville'));
        return $d->format($format);
    } catch (Throwable) {
        return $utc;
    }
}

function rank_class(string $name): string
{
    return 'rk-' . strtolower(preg_replace('/[^A-Za-z]/', '', $name));
}

function tx_label(string $type): string
{
    return [
        'purchase_credit'     => 'Achat de Ravs',
        'reservation'         => 'Réservation (file d\'attente)',
        'reservation_release' => 'Libération de Ravs',
        'match_entry'         => 'Engagement dans une partie',
        'match_reward'        => 'Gain après victoire',
        'match_refund'        => 'Remboursement (match nul)',
        'correction'          => 'Correction administrative',
    ][$type] ?? $type;
}

/** Effet de l'opération sur les Coins disponibles : +1, -1 ou 0 (Coins réservés → engagés). */
function tx_sign(string $type): int
{
    return match ($type) {
        'purchase_credit', 'reservation_release', 'match_reward', 'match_refund' => 1,
        'reservation' => -1,
        default => 0,
    };
}

/** Déclare un script JS propre à la page (chargé par la mise en page après app.js). */
function page_script(string $file): void
{
    $GLOBALS['__page_scripts'][$file] = true;
}

function page_scripts(): array
{
    return array_keys($GLOBALS['__page_scripts'] ?? []);
}

/** Déclare une feuille de style propre à la page (chargée par la mise en page après app.css). */
function page_style(string $file): void
{
    $GLOBALS['__page_styles'][$file] = true;
}

function page_styles(): array
{
    return array_keys($GLOBALS['__page_styles'] ?? []);
}

function game_art(string $slug, string $class = ''): string
{
    return View::partial('game_art', ['slug' => $slug, 'class' => $class]);
}

/**
 * URL d'une image d'upload (public/uploads/<dir>/<file>), ou null si absente.
 * Retourne null si le nom est vide, non sûr (anti-traversée) ou si le fichier
 * manque : la vue applique alors son affichage de secours (jamais d'image cassée).
 */
function upload_image(string $dir, ?string $file): ?string
{
    $file = trim((string) $file);
    if ($file === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $file)
        || !str_contains($file, '.') || str_ends_with($file, '.')) {
        return null;
    }
    return is_file(ROOT . '/public/uploads/' . $dir . '/' . $file)
        ? url('uploads/' . $dir . '/' . $file)
        : null;
}

function json_attr(mixed $data): string
{
    return e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** Gestion centralisée des erreurs (JSON pour l'API, page HTML sinon). */
function error_response(Throwable $e, Request $req): Response
{
    $debug = (bool) Config::get('app.debug');

    if ($e instanceof HttpException) {
        $status = $e->status;
        $message = $e->getMessage();
        $code = $e->errorCode;
        $fields = $e->fields;
    } elseif ($e instanceof PDOException && in_array((string) $e->getCode(), ['1049', '42S02', '42S22'], true)) {
        if ($req->isApi()) {
            return Response::error(503, 'Base de données non installée.', 'not_installed');
        }
        return Response::redirect(url('install.php'));
    } else {
        error_log('[' . get_class($e) . '] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        $status = 500;
        $message = $debug ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')' : 'Une erreur est survenue. Réessayez dans un instant.';
        $code = 'server_error';
        $fields = [];
    }

    if ($req->isApi()) {
        return Response::error($status, $message, $code, $fields);
    }
    try {
        return View::render('errors/error', ['status' => $status, 'message' => $message, 'title' => 'Erreur ' . $status], App\Core\Auth::user() ? 'app' : 'public', $status);
    } catch (Throwable) {
        return Response::html('<h1>Erreur ' . $status . '</h1><p>' . e($message) . '</p>', $status);
    }
}
