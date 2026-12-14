<?php
declare(strict_types=1);

// Paramètres du module Tik Tak Toe (durées configurables par jeu — CDC fonctionnel §4.8.3)
return [
    'engine'       => \Games\TicTacToe\GameEngine::class,
    'rows'         => 3,
    'cols'         => 3,
    'turn_seconds' => 30,          // chronomètre de tour, cohérent avec le Puissance 4
    'on_timeout'   => 'forfeit',   // forfait si le chronomètre expire (règle du jeu)
];
