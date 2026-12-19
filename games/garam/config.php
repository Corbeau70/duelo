<?php
declare(strict_types=1);

// Paramètres du module Garam (durées configurables par jeu — CDC fonctionnel §4.8.3)
return [
    'engine'       => \Games\Garam\GameEngine::class,
    'turn_seconds' => 30,          // chronomètre de tour, cohérent avec les autres jeux de réflexion
    'on_timeout'   => 'forfeit',   // forfait si le chronomètre expire (règle du jeu)
];
