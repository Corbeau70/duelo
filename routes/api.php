<?php
declare(strict_types=1);

use App\Controllers\{
    AuthController, GameController, InternalController, MatchController, NotificationController,
    QueueController, RankingController, RealtimeController, ShopController, SocialController,
    UserController, WalletController, WithdrawalController
};
use App\Core\Router;

return function (Router $r): void {
    $v = '/api/v1';

    // Authentification
    $r->post("$v/auth/register", [AuthController::class, 'register'], ['rate:register:10:3600']);
    $r->post("$v/auth/login", [AuthController::class, 'login']);
    $r->post("$v/auth/logout", [AuthController::class, 'logout']);
    $r->get("$v/auth/me", [AuthController::class, 'me'], ['auth']);
    $r->put("$v/auth/password", [AuthController::class, 'password'], ['auth', 'rate:password:6:600']);
    $r->post("$v/auth/verify", [AuthController::class, 'verify']);
    $r->post("$v/auth/verify/resend", [AuthController::class, 'resend'], ['auth', 'rate:resend:5:600']);

    // Utilisateurs
    $r->get("$v/users/me", [UserController::class, 'me'], ['auth']);
    $r->put("$v/users/me", [UserController::class, 'update'], ['auth']);
    $r->delete("$v/users/me", [UserController::class, 'destroy'], ['auth', 'rate:delete:5:600']);
    $r->post("$v/users/me/avatar", [UserController::class, 'avatar'], ['auth', 'rate:avatar:20:600']);
    $r->delete("$v/users/me/avatar", [UserController::class, 'removeAvatar'], ['auth']);
    $r->get("$v/users/me/history", [UserController::class, 'history'], ['auth']);
    $r->get("$v/users/{id:\d+}", [UserController::class, 'show'], ['auth']);
    $r->get("$v/users/{id:\d+}/stats", [UserController::class, 'stats'], ['auth']);

    // Jeux
    $r->get("$v/games", [GameController::class, 'index']);
    $r->get("$v/games/search", [GameController::class, 'search']);
    $r->get("$v/games/{slug}", [GameController::class, 'show']);
    $r->get("$v/games/{slug}/queues", [GameController::class, 'queues']);

    // Portefeuille
    $r->get("$v/wallet", [WalletController::class, 'show'], ['auth']);
    $r->get("$v/wallet/transactions", [WalletController::class, 'transactions'], ['auth']);
    $r->get("$v/wallet/transactions/{id:\d+}", [WalletController::class, 'transaction'], ['auth']);

    // Boutique
    $r->post("$v/shop/quote", [ShopController::class, 'quote'], ['auth']);
    $r->post("$v/shop/orders", [ShopController::class, 'createOrder'], ['auth', 'rate:order:20:600']);
    $r->get("$v/shop/orders", [ShopController::class, 'orders'], ['auth']);
    $r->get("$v/shop/orders/{id:\d+}", [ShopController::class, 'order'], ['auth']);
    $r->post("$v/shop/orders/{id:\d+}/simulate", [ShopController::class, 'simulate'], ['auth']);
    $r->post("$v/shop/orders/{id:\d+}/refresh", [ShopController::class, 'refresh'], ['auth']);
    $r->post("$v/shop/webhook/{provider}", [ShopController::class, 'webhook'], ['nocsrf']);
    $r->get("$v/shop/webhook/{provider}", [ShopController::class, 'webhookPing'], ['nocsrf']);

    // Retraits (Coins → FCFA)
    $r->post("$v/shop/withdrawals/quote", [WithdrawalController::class, 'quote'], ['auth']);
    $r->post("$v/shop/withdrawals", [WithdrawalController::class, 'create'], ['auth', 'rate:withdraw:10:600']);
    $r->get("$v/shop/withdrawals", [WithdrawalController::class, 'index'], ['auth']);
    $r->get("$v/shop/withdrawals/{id:\d+}", [WithdrawalController::class, 'show'], ['auth']);
    $r->post("$v/shop/withdrawals/{id:\d+}/refresh", [WithdrawalController::class, 'refresh'], ['auth']);
    $r->post("$v/shop/withdrawals/{id:\d+}/retry", [WithdrawalController::class, 'retry'], ['auth', 'rate:withdrawretry:10:600']);
    $r->post("$v/shop/withdrawals/{id:\d+}/cancel", [WithdrawalController::class, 'cancel'], ['auth']);

    // Files d'attente
    $r->get("$v/queues/current", [QueueController::class, 'current'], ['auth']);
    $r->delete("$v/queues/current", [QueueController::class, 'cancel'], ['auth']);
    $r->post("$v/queues/{id:\d+}/join", [QueueController::class, 'join'], ['auth', 'rate:join:30:300']);

    // Parties
    $r->get("$v/matches/current", [MatchController::class, 'current'], ['auth']);
    $r->get("$v/matches/{id:\d+}", [MatchController::class, 'show'], ['auth']);
    $r->get("$v/matches/{id:\d+}/state", [MatchController::class, 'state'], ['auth']);
    $r->post("$v/matches/{id:\d+}/action", [MatchController::class, 'action'], ['auth']);
    $r->post("$v/matches/{id:\d+}/abandon", [MatchController::class, 'abandon'], ['auth']);
    $r->get("$v/matches/{id:\d+}/result", [MatchController::class, 'result'], ['auth']);

    // Revanches
    $r->post("$v/matches/{id:\d+}/rematch", [MatchController::class, 'rematch'], ['auth']);
    $r->post("$v/rematches/{id:\d+}/accept", [MatchController::class, 'accept'], ['auth']);
    $r->post("$v/rematches/{id:\d+}/reject", [MatchController::class, 'reject'], ['auth']);

    // Social
    $r->get("$v/friends", [SocialController::class, 'friends'], ['auth']);
    $r->get("$v/friends/search", [SocialController::class, 'search'], ['auth']);
    $r->get("$v/friends/requests", [SocialController::class, 'requests'], ['auth']);
    $r->post("$v/friends/requests", [SocialController::class, 'sendRequest'], ['auth', 'rate:friendreq:30:600']);
    $r->post("$v/friends/requests/{id:\d+}/accept", [SocialController::class, 'accept'], ['auth']);
    $r->post("$v/friends/requests/{id:\d+}/reject", [SocialController::class, 'reject'], ['auth']);
    $r->delete("$v/friends/{id:\d+}", [SocialController::class, 'remove'], ['auth']);
    $r->get("$v/messages/{userId:\d+}", [SocialController::class, 'conversation'], ['auth']);
    $r->post("$v/messages", [SocialController::class, 'send'], ['auth', 'rate:message:60:60']);
    $r->post("$v/invitations", [SocialController::class, 'invite'], ['auth', 'rate:invite:20:300']);
    $r->post("$v/invitations/{id:\d+}/accept", [SocialController::class, 'acceptInvitation'], ['auth']);
    $r->post("$v/invitations/{id:\d+}/reject", [SocialController::class, 'rejectInvitation'], ['auth']);

    // Classements
    $r->get("$v/ranking/current", [RankingController::class, 'current'], ['auth']);
    $r->get("$v/ranking/seasons", [RankingController::class, 'seasons'], ['auth']);
    $r->get("$v/ranking/seasons/{id:\d+}", [RankingController::class, 'season'], ['auth']);
    $r->get("$v/ranking/seasons/{id:\d+}/me", [RankingController::class, 'me'], ['auth']);

    // Notifications & temps réel
    $r->get("$v/notifications", [NotificationController::class, 'index'], ['auth']);
    $r->post("$v/notifications/read", [NotificationController::class, 'read'], ['auth']);
    $r->get("$v/events", [RealtimeController::class, 'events'], ['auth']);
    $r->get("$v/realtime/token", [RealtimeController::class, 'token'], ['auth']);

    // Interne (Node.js / cron)
    $r->post("$v/internal/tick", [InternalController::class, 'tick'], ['internal', 'nocsrf']);
};
