<?php
declare(strict_types=1);

use App\Core\Env;

// Prestataires de paiement (adaptateurs indépendants — CDC technique §9.4)
return [
    'payment' => [
        'methods' => [
            // Moyens réels (SasPay — Gabon) — visibles uniquement quand SASPAY_API_KEY est configurée
            // Codes réseau au format SasPay (pattern documenté : mtn_bj) — à confirmer via GET /countries/
            'airtel_money' => ['label' => 'Airtel Money',          'hint' => 'Mobile money — dépôt et retrait', 'provider' => 'saspay', 'network' => 'airtel_ga', 'payout' => true],
            'moov_money'   => ['label' => 'Moov Money (Mobicash)', 'hint' => 'Mobile money — dépôt et retrait', 'provider' => 'saspay', 'network' => 'moov_ga',   'payout' => true],
            // Moyens de démonstration (aucun débit réel, même circuit de confirmation signée)
            'demo_airtel' => ['label' => 'Airtel Money (démo)', 'hint' => 'Mode simulation — aucun débit réel', 'provider' => 'simulation'],
            'demo_card'   => ['label' => 'Carte bancaire (démo)', 'hint' => 'Mode simulation — aucun débit réel', 'provider' => 'simulation'],
        ],
        'saspay' => [
            'api_key'        => Env::get('SASPAY_API_KEY', ''),
            'webhook_secret' => Env::get('SASPAY_WEBHOOK_SECRET', ''),
            'base_url'       => Env::get('SASPAY_BASE_URL', 'https://api.saspay.me/api/v1'),
            'country'        => Env::get('SASPAY_COUNTRY', 'GA'),
            'dial_code'      => Env::get('SASPAY_DIAL_CODE', '241'),
            'fee_percent'    => (float) Env::get('SASPAY_FEE_PERCENT', '3.5'),   // frais affichés et facturés en ADD_ON
            'currency'       => 'XAF',
            'return_url'     => Env::get('SASPAY_RETURN_URL', ''),
            'timeout'        => Env::int('SASPAY_TIMEOUT', 20),
        ],
    ],
];
