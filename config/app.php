<?php
declare(strict_types=1);

use App\Core\Env;

return [
    'name'   => Env::get('APP_NAME', 'Duelo'),
    'env'    => Env::get('APP_ENV', 'production'),
    'debug'  => Env::bool('APP_DEBUG', false),
    'secret' => Env::get('APP_SECRET', 'change-me'),

    // Économie (configurable — RG-004) : dépôt 1 FCFA = 17 Coins, retrait 19 Coins = 1 FCFA
    'coin_rate'          => Env::int('COIN_RATE', 17),
    'min_purchase_xaf'   => 500,
    'max_purchase_xaf'   => 500000,
    'coin_withdraw_rate' => Env::int('COIN_WITHDRAW_RATE', 19),
    'min_withdraw_coins' => Env::int('MIN_WITHDRAW_COINS', 48000),
    'max_withdraw_coins' => Env::int('MAX_WITHDRAW_COINS', 950000),

    // Règles
    'reconnect_seconds'   => Env::int('RECONNECT_SECONDS', 30),   // PA-001
    'season_days'         => Env::int('SEASON_DAYS', 25),         // RG-017
    'rematch_seconds'     => Env::int('REMATCH_SECONDS', 6),      // RG-019
    'pre_session_seconds' => 5,
    'invitation_seconds'  => 60,
    'presence_seconds'    => 60,

    // Barème XP (RG-013 à RG-015)
    'xp' => ['loss' => 1, 'draw' => 3, 'win' => 5],

    // Courbe de progression (PA-004) : f(n) = base + scale × (n / divisor)^exponent
    'xp_curve' => ['base' => 2, 'scale' => 75, 'divisor' => 85, 'exponent' => 1.1],

    // Interrupteurs fonctionnels (contraintes juridiques — CDC technique §15)
    'features' => [
        'payments'           => Env::bool('PAYMENTS_ENABLED', true),
        'withdrawals'        => Env::bool('WITHDRAWALS_ENABLED', true),
        'paid_matches'       => Env::bool('PAID_MATCHES_ENABLED', true),
        'email_verification' => Env::bool('REQUIRE_EMAIL_VERIFICATION', false),
        'mail_simulation'    => Env::bool('MAIL_SIMULATION', true),
    ],

    'ws' => [
        'enabled'      => Env::bool('WS_ENABLED', true),
        'public_url'   => Env::get('WS_PUBLIC_URL', 'http://localhost:3001'),
        'internal_url' => Env::get('WS_INTERNAL_URL', 'http://127.0.0.1:3001'),
        'secret'       => Env::get('WS_SECRET', 'change-me'),
    ],
];
