<?php
declare(strict_types=1);

namespace Games\Garam;

use App\Core\GameEngineInterface;

/**
 * Moteur de règles de Garam (jeu de cartes en duels de manches).
 *
 * Paquet : 23 cartes (3 à 8 dans les quatre symboles, 8 de pique retiré).
 * Manche : 5 cartes par joueur, 13 écartées ; 5 tours ; celui qui garde la main
 * au terme du 5e tour marque 1 point — 2 points (KORA) s'il pose un 3 comme
 * dernière carte en conservant la main. Première partie à 2 points.
 * Seul le serveur exécute ce moteur : le navigateur n'envoie que { card }.
 */
final class GameEngine implements GameEngineInterface
{
    public const SUITS = ['c', 'd', 'h', 's'];   // trèfle, carreau, cœur, pique
    public const RANKS = [3, 4, 5, 6, 7, 8];
    public const HAND_SIZE = 5;
    public const TRICKS_PER_ROUND = 5;
    public const TARGET_SCORE = 2;
    public const KORA_RANK = 3;
    public const REMOVED_CARD = '8s';            // le 8 de pique est retiré du jeu

    public function initialize(array $playerIds, array $options = []): array
    {
        $state = [
            'players'  => array_map('intval', array_values($playerIds)),
            'round'    => 1,
            'trick'    => 1,
            'scores'   => [0, 0],
            'hands'    => [1 => [], 2 => []],
            'lead'     => random_int(1, 2),      // première manche : main tirée au sort
            'turn'     => 0,
            'table'    => null,                  // carte d'entrée : ['seat' =>, 'card' =>, 'follow' => ?]
            'led_suit' => null,
            'last'     => null,                  // dernier tour résolu (affichage)
            'history'  => [],                    // tours résolus de la manche (cartes publiques)
            'played'   => 0,
            'kora'     => false,                 // dernière manche gagnée par KORA
            'finished' => false,
            'winner'   => null,
            'draw'     => false,
        ];
        $state = $this->deal($state);
        $state['turn'] = $state['lead'];
        return $state;
    }

    public function validateAction(array $state, int $userId, array $action): array
    {
        if ($state['finished']) {
            return ['ok' => false, 'error' => 'La partie est terminée.'];
        }
        $idx = array_search($userId, $state['players'], true);
        if ($idx === false) {
            return ['ok' => false, 'error' => 'Vous ne participez pas à cette partie.'];
        }
        $seat = $idx + 1;
        if ($seat !== (int) $state['turn']) {
            return ['ok' => false, 'error' => "Ce n'est pas votre tour."];
        }
        $card = $action['card'] ?? null;
        if (!is_string($card) || !preg_match('/^[3-8][cdhs]$/', $card)) {
            return ['ok' => false, 'error' => 'Carte invalide.'];
        }
        if (!in_array($card, $state['hands'][$seat], true)) {
            return ['ok' => false, 'error' => 'Vous ne possédez pas cette carte.'];
        }
        if ($state['table'] !== null && $this->hasSuit($state['hands'][$seat], $state['led_suit'])
            && $card[1] !== $state['led_suit']) {
            return ['ok' => false, 'error' => 'Vous devez suivre le symbole demandé.'];
        }
        return ['ok' => true, 'error' => null];
    }

    public function applyAction(array $state, int $userId, array $action): array
    {
        $seat = (int) (array_search($userId, $state['players'], true) + 1);
        $card = (string) $action['card'];
        $state['hands'][$seat] = array_values(array_diff($state['hands'][$seat], [$card]));
        $state['played']++;

        if ($state['table'] === null) {
            // Le joueur qui a la main ouvre le tour et impose son symbole.
            $state['table'] = ['seat' => $seat, 'card' => $card, 'follow' => null];
            $state['led_suit'] = $card[1];
            $state['turn'] = 3 - $seat;
            return $state;
        }

        // L'adversaire a répondu : le tour est résolu immédiatement.
        $state['table']['follow'] = ['seat' => $seat, 'card' => $card];
        $lead = $state['table']['seat'];
        $leadCard = $state['table']['card'];
        $takes = $card[1] === $leadCard[1] && (int) $card[0] > (int) $leadCard[0];
        $trickWinner = $takes ? $seat : $lead;
        $state['last'] = [
            'round'  => $state['round'],
            'trick'  => $state['trick'],
            'lead'   => ['seat' => $lead, 'card' => $leadCard],
            'follow' => ['seat' => $seat, 'card' => $card],
            'winner' => $trickWinner,
        ];
        $state['history'][] = $state['last'];
        $state['table'] = null;
        $state['led_suit'] = null;
        $state['trick']++;

        if ($state['trick'] <= self::TRICKS_PER_ROUND) {
            $state['lead'] = $trickWinner;
            $state['turn'] = $trickWinner;
            return $state;
        }
        return $this->endRound($state, $trickWinner);
    }

    /** Clôture la manche : points, KORA, nouvelle donne ou fin de partie. */
    private function endRound(array $state, int $roundWinner): array
    {
        // KORA : le vainqueur a ouvert le 5e tour avec un 3 ET conservé la main
        // (s'il l'avait perdu, le vainqueur serait l'autre joueur).
        $last = $state['last'];
        $kora = $last['lead']['seat'] === $roundWinner && (int) $last['lead']['card'][0] === self::KORA_RANK;
        $state['kora'] = $kora;
        $state['scores'][$roundWinner - 1] += $kora ? 2 : 1;

        if ($state['scores'][$roundWinner - 1] >= self::TARGET_SCORE) {
            $state['finished'] = true;
            $state['winner'] = $roundWinner;
            $state['trick'] = self::TRICKS_PER_ROUND;
            $state['turn'] = 0;
            return $state;
        }

        // Nouvelle manche : donne complète, le perdant de la manche démarre avec la main.
        $state['round']++;
        $state['trick'] = 1;
        $state['lead'] = 3 - $roundWinner;
        $state['turn'] = $state['lead'];
        return $this->deal($state);
    }

    /**
     * État destiné aux clients. Les cartes de l'adversaire ne sortent JAMAIS du
     * serveur : chaque spectateur ne reçoit que sa propre main et un compteur.
     */
    public function getState(array $state, ?int $viewerId = null): array
    {
        $seat = 0;
        if ($viewerId !== null) {
            $idx = array_search($viewerId, $state['players'], true);
            $seat = $idx === false ? 0 : $idx + 1;
        }
        $other = $seat === 1 ? 2 : 1;
        return [
            'round'     => $state['round'],
            'trick'     => $state['trick'],
            'scores'    => $state['scores'],
            'lead'      => $state['lead'],
            'turn'      => $state['turn'],
            'led_suit'  => $state['led_suit'],
            'table'     => $state['table'],
            'last'      => $state['last'],
            'history'   => $state['history'],
            'played'    => $state['played'],
            'moves'     => $state['played'],
            'kora'      => $state['kora'],
            'finished'  => $state['finished'],
            'winner'    => $state['winner'],
            'draw'      => $state['draw'],
            'my_seat'   => $seat,
            'hand'      => $seat > 0 ? $this->sortHand($state['hands'][$seat]) : [],
            'opp_count' => $seat > 0 ? count($state['hands'][$other]) : 0,
            'must_follow' => $seat > 0 && $seat === (int) $state['turn'] && $state['table'] !== null ? $state['led_suit'] : null,
        ];
    }

    public function checkResult(array $state): bool
    {
        return (bool) $state['finished'];
    }

    public function getResult(array $state): array
    {
        if ($state['winner'] !== null) {
            return ['result' => 'win', 'winner_id' => (int) $state['players'][$state['winner'] - 1]];
        }
        return ['result' => 'draw', 'winner_id' => null];
    }

    /** Paquet de Garam : rangs 3 à 8 dans les quatre symboles, sans le 8 de pique. */
    public static function deck(): array
    {
        $cards = [];
        foreach (self::SUITS as $suit) {
            foreach (self::RANKS as $rank) {
                $card = $rank . $suit;
                if ($card !== self::REMOVED_CARD) {
                    $cards[] = $card;
                }
            }
        }
        return $cards;
    }

    /** Mélange le paquet et distribue 5 cartes à chaque joueur (13 écartées). */
    private function deal(array $state): array
    {
        $deck = self::deck();
        shuffle($deck);
        $state['hands'] = [
            1 => array_values(array_slice($deck, 0, self::HAND_SIZE)),
            2 => array_values(array_slice($deck, self::HAND_SIZE, self::HAND_SIZE)),
        ];
        // Nouvelle manche : la table est vidée et l'historique des cartes jouées repart de zéro.
        $state['table'] = null;
        $state['led_suit'] = null;
        $state['last'] = null;
        $state['history'] = [];
        return $state;
    }

    private function hasSuit(array $hand, string $suit): bool
    {
        foreach ($hand as $card) {
            if ($card[1] === $suit) {
                return true;
            }
        }
        return false;
    }

    /** Main triée pour l'affichage : par symbole puis par valeur croissante. */
    private function sortHand(array $hand): array
    {
        usort($hand, fn(string $a, string $b): int => [$a[1], (int) $a[0]] <=> [$b[1], (int) $b[0]]);
        return array_values($hand);
    }
}
