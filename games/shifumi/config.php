<?php
declare(strict_types=1);

// Paramètres du module Shi-Fu-Mi (durées configurables par jeu — CDC fonctionnel §4.8.3)
return [
    'engine'       => \Games\Shifumi\GameEngine::class,
    'turn_seconds' => 60,          // délai de choix simultané, compte à rebours visible
    'on_timeout'   => 'abandon',   // à l'expiration : coup « abandon » (inférieur à tous les autres)
];
