<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Config, Controller, Database, HttpException, Request, Response, Util, View};
use App\Models\{Banner, Game, Queue};
use App\Services\Payment\SasPayProvider;
use App\Services\{AuthService, ExperienceService, PaymentService, RankingService, StatsService, WalletService, WithdrawalService};

/** Pages HTML rendues côté serveur (les interactions passent ensuite par l'API JSON). */
final class PageController extends Controller
{
    private function safeNext(Request $req): string
    {
        $n = (string) $req->input('next', '');
        return ($n !== '' && $n[0] === '/' && !str_starts_with($n, '//')) ? $n : url('/');
    }

    public function home(Request $req, array $p): Response
    {
        $user = Auth::user();
        $season = RankingService::current();
        $games = Game::all();

        if (!$user) {
            return View::render('home/landing', [
                'title'  => 'Le duel en ligne où chaque partie compte',
                'games'  => $games,
                'ladder' => Queue::ladder('puissance4'),
                'season' => $season,
            ], 'public');
        }

        $uid = (int) $user['id'];
        $prog = ExperienceService::progress((int) $user['total_xp']);
        $next = Database::one(
            "SELECT q.name, q.min_level, q.entry_amount FROM queues q JOIN games g ON g.id = q.game_id
             WHERE q.status = 'active' AND g.status = 'active' AND q.min_level > ? ORDER BY q.min_level LIMIT 1",
            [$prog['level']]
        );
        if ($next) {
            $next['xp_missing'] = max(0, ExperienceService::totalXpForLevel((int) $next['min_level']) - $prog['total_xp']);
        }
        $daysLeft = max(0, (int) ceil((Util::ts($season['ends_at']) - time()) / 86400));

        // Diapositives issues de la table `banners` (actives uniquement, ordonnées par position).
        // L'image est optionnelle : sans fichier, on retombe sur le fond dégradé + art vectoriel.
        $slides = [];
        foreach (Banner::active() as $b) {
            $dest = trim((string) ($b['btn_direction'] ?? ''));
            $slides[] = [
                'kicker' => (string) ($b['pre_title'] ?? ''),
                'title'  => (string) $b['title'],
                'text'   => (string) ($b['text'] ?? ''),
                'cta'    => trim((string) ($b['btn_msg'] ?? '')) !== '' ? (string) $b['btn_msg'] : 'Découvrir',
                'href'   => $dest === '' ? url('/') : ($dest[0] === '/' ? $dest : url($dest)),
                'tone'   => 'azure',
                'art'    => 'coin',
                'img'    => upload_image('banners', $b['image'] ?? null),
            ];
        }

        // Bannière Saison (inchangée) — toujours en DERNIÈRE position du carousel.
        $slides[] = [
            'kicker' => $season['name'], 'title' => 'Grimpez au classement', 'text' => 'Plus que ' . $daysLeft . ' jour' . ($daysLeft > 1 ? 's' : '') . ' pour marquer un maximum de victoires.', 'cta' => 'Voir le classement', 'href' => url('classement'), 'tone' => 'gold', 'art' => 'trophy', 'img' => null,
        ];
        return View::render('home/index', [
            'title'    => 'Accueil',
            'games'    => $games,
            'season'   => $season,
            'daysLeft' => $daysLeft,
            'myPos'    => RankingService::position((int) $season['id'], $uid),
            'progress' => $prog,
            'next'     => $next,
            'slides'   => $slides,
            'activeNav' => 'home',
        ]);
    }

    public function login(Request $req, array $p): Response
    {
        return View::render('auth/login', ['title' => 'Connexion', 'next' => $this->safeNext($req)], 'public');
    }

    public function register(Request $req, array $p): Response
    {
        return View::render('auth/register', ['title' => 'Créer un compte', 'next' => $this->safeNext($req)], 'public');
    }

    public function verifyEmail(Request $req, array $p): Response
    {
        $ok = AuthService::verifyEmail($p['token']);
        return View::page('auth/verify', ['title' => 'Vérification de l\'adresse', 'ok' => $ok]);
    }

    public function game(Request $req, array $p): Response
    {
        $g = Game::bySlug($p['slug']) ?? throw new HttpException(404, 'Jeu introuvable.', 'not_found');
        $user = Auth::user();
        return View::page('games/show', [
            'title'  => $g['name'],
            'game'   => $g,
            'queues' => Game::queues((int) $g['id'], $user),
            'rules'  => array_values(array_filter(preg_split("/\R{2,}/", trim((string) $g['rules'])))),
            'wallet' => $user ? WalletService::summary((int) $user['id']) : null,
            'activeNav' => 'home',
        ]);
    }

    public function shop(Request $req, array $p): Response
    {
        $uid = (int) Auth::id();
        $game = Game::bySlug('puissance4');
        return View::render('shop/index', [
            'title'   => 'Boutique',
            'rate'    => (int) Config::get('app.coin_rate'),
            'min'     => (int) Config::get('app.min_purchase_xaf'),
            'max'     => (int) Config::get('app.max_purchase_xaf'),
            'methods' => PaymentService::availableMethods(),
            'orders'  => PaymentService::orders($uid, $this->page($req), 6),
            'queues'  => $game ? Game::queues((int) $game['id'], Auth::user()) : [],
            'wallet'  => WalletService::summary($uid),
            'enabled' => (bool) Config::get('app.features.payments'),
            'saspayReady' => (new SasPayProvider())->isConfigured(),
            'activeNav' => 'shop',
        ]);
    }

    public function wallet(Request $req, array $p): Response
    {
        $uid = (int) Auth::id();
        $type = (string) $req->input('type', '');
        return View::render('wallet/index', [
            'title'   => 'Portefeuille',
            'summary' => WalletService::summary($uid),
            'tx'      => WalletService::transactions($uid, $this->page($req), 12, $type ?: null),
            'type'    => $type,
            'withdrawEnabled' => (bool) Config::get('app.features.withdrawals'),
            'wdRate'  => (int) Config::get('app.coin_withdraw_rate'),
            'wdMin'   => (int) Config::get('app.min_withdraw_coins'),
            'wdMax'   => (int) Config::get('app.max_withdraw_coins'),
            'wdMethods' => WithdrawalService::payoutMethods(),
            'withdrawals' => WithdrawalService::list($uid, $this->page($req), 5),
            'activeNav' => 'wallet',
        ]);
    }

    public function social(Request $req, array $p): Response
    {
        $me = Auth::user();
        $games = [];
        foreach (Game::all() as $g) {
            if ($g['status'] !== 'active') {
                continue;
            }
            $games[] = Game::format($g) + [
                'illustration' => upload_image('games', $g['illustration'] ?? null),
                'art' => game_art($g['slug']),
                'queues' => Game::queues((int) $g['id'], $me),
            ];
        }
        return View::render('social/index', [
            'title'  => 'Social',
            'games'  => $games,
            'activeNav' => 'social',
        ]);
    }

    public function ranking(Request $req, array $p): Response
    {
        $uid = (int) Auth::id();
        $active = RankingService::current();
        $season = isset($p['id']) ? (RankingService::season((int) $p['id']) ?? throw new HttpException(404, 'Saison introuvable.', 'not_found')) : $active;
        return View::render('ranking/index', [
            'title'   => 'Classement',
            'season'  => $season,
            'seasons' => RankingService::seasons(),
            'rows'    => RankingService::leaderboard((int) $season['id'], 100),
            'me'      => RankingService::position((int) $season['id'], $uid),
            'total'   => RankingService::totalPlayers((int) $season['id']),
            'isCurrent' => (int) $season['id'] === (int) $active['id'],
            'activeNav' => 'ranking',
        ]);
    }

    public function settings(Request $req, array $p): Response
    {
        return View::render('settings/index', ['title' => 'Paramètres', 'activeNav' => 'settings']);
    }

    public function conditions(Request $req, array $p): Response
    {
        return View::page('pages/conditions', ['title' => "Conditions d'utilisation"]);
    }

    public function play(Request $req, array $p): Response
    {
        $uid = (int) Auth::id();
        $id = (int) $p['id'];
        $row = Database::one(
            'SELECT g.slug, g.name FROM match_players mp JOIN matches m ON m.id = mp.match_id JOIN games g ON g.id = m.game_id
             WHERE mp.match_id = ? AND mp.user_id = ?',
            [$id, $uid]
        );
        if (!$row) {
            return Response::redirect(url('/'));
        }
        return View::render('match/show', ['title' => $row['name'], 'matchId' => $id, 'game' => $row], 'game');
    }
}
