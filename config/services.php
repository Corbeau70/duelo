<?php
declare(strict_types=1);

use App\Core\Env;

// Prestataires de paiement (adaptateurs indépendants — CDC technique §9.4)
return [
    'payment' => [
        'methods' => [
            // Moyens réels (SasPay) — visibles uniquement quand SASPAY_API_KEY est configurée
            'mtn_momo'   => ['label' => 'MTN MoMo',       'hint' => 'Mobile money — dépôt et retrait', 'provider' => 'saspay', 'network' => 'mtn',  'payout' => true],
            'moov_money' => ['label' => 'Moov Money',     'hint' => 'Mobile money — dépôt et retrait', 'provider' => 'saspay', 'network' => 'moov', 'payout' => true],
            'card'       => ['label' => 'Carte bancaire', 'hint' => 'Visa / Mastercard — dépôt',       'provider' => 'saspay', 'network' => 'card', 'payout' => false],
            // Moyens de démonstration (aucun débit réel, même circuit de confirmation signée)
            'demo_airtel' => ['label' => 'Airtel Money (démo)', 'hint' => 'Mode simulation — aucun débit réel', 'provider' => 'simulation'],
            'demo_card'   => ['label' => 'Carte bancaire (démo)', 'hint' => 'Mode simulation — aucun débit réel', 'provider' => 'simulation'],
        ],
        'saspay' => [
            'api_key'        => Env::get('SASPAY_API_KEY', ''),
            'webhook_secret' => Env::get('SASPAY_WEBHOOK_SECRET', ''),
            'base_url'       => Env::get('SASPAY_BASE_URL', 'https://api.saspay.me/api/v1'),
            'country'        => Env::get('SASPAY_COUNTRY', 'BJ'),
            'currency'       => 'XAF',
            'return_url'     => Env::get('SASPAY_RETURN_URL', ''),
            'timeout'        => Env::int('SASPAY_TIMEOUT', 20),
        ],
    ],
];
