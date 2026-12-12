<?php
declare(strict_types=1);

namespace Games\Shifumi;

use App\Core\GameEngineInterface;

/**
 * Moteur de règles du Shi-Fu-Mi (Pierre, Papier, Ciseaux).
 * Confrontation simultanée : les deux joueurs verrouillent leur coup pendant la
 * même fenêtre de 15 secondes ; les choix restent secrets jusqu'à la révélation,
 * qui n'intervient que lorsque les deux coups sont posés (ou à l'expiration).
 * Seul le serveur exécute ce moteur : le navigateur n'envoie que le nom du coup.
 */
final class GameEngine implements GameEngineInterface
{
    public const CHOICES = ['rock', 'paper', 'scissors'];
    private const BEATS = ['rock' => 'scissors', 'paper' => 'rock', 'scissors' => 'paper'];

    public function initialize(array $playerIds, array $options = []): array
    {
        return [
            'players'  => array_map('intval', array_values($playerIds)),
            'choices'  => ['1' => null, '2' => null],
            'turn'     => 0,          // phase simultanée : aucun tour unique
            'moves'    => 0,
            'winner'   => null,       // siège gagnant (1 ou 2), null sinon
            'draw'     => false,
            'finished' => false,
        ];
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
        $choice = $action['choice'] ?? null;
        if (!is_string($choice) || !in_array($choice, self::CHOICES, true)) {
            return ['ok' => false, 'error' => 'Coup invalide.'];
        }
        if ($state['choices'][(string) ($idx + 1)] !== null) {
            return ['ok' => false, 'error' => 'Votre choix est déjà verrouillé.'];
        }
        return ['ok' => true, 'error' => null];
    }

    public function applyAction(array $state, int $userId, array $action): array
    {
        $idx = (int) array_search($userId, $state['players'], true);
        $state['choices'][(string) ($idx + 1)] = (string) $action['choice'];
        $state['moves']++;

        $c1 = $state['choices']['1'];
        $c2 = $state['choices']['2'];
        if ($c1 !== null && $c2 !== null) {
            $state['finished'] = true;
            if ($c1 === $c2) {
                $state['draw'] = true;
            } else {
                $state['winner'] = self::BEATS[$c1] === $c2 ? 1 : 2;
            }
        }
        return $state;
    }

    /**
     * Confidentialité : tant que la partie n'est pas terminée, chaque joueur ne
     * voit que son propre choix ; celui de l'adversaire reste masqué.
     */
    public function getState(array $state, ?int $viewerId = null): array
    {
        $revealed = (bool) $state['finished'];
        $idx = $viewerId !== null ? array_search($viewerId, $state['players'], true) : false;
        $seat = $idx === false ? 0 : (int) $idx + 1;
        return [
            'choices'  => [
                '1' => $revealed || $seat === 1 ? $state['choices']['1'] : null,
                '2' => $revealed || $seat === 2 ? $state['choices']['2'] : null,
            ],
            'my_seat'  => $seat,
            'turn'     => $state['turn'],
            'moves'    => $state['moves'],
            'winner'   => $state['winner'],
            'draw'     => $state['draw'],
            'finished' => $state['finished'],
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

    /**
     * Expiration du délai de choix (règle propre au Shi-Fu-Mi, appliquée par le
     * minuteur serveur) : le joueur qui a verrouillé son coup gagne ; si aucun
     * des deux n'a choisi, la partie est nulle.
     *
     * @return array{result: string, winner_id: ?int}|null
     */
    public function onTimeout(array $state): ?array
    {
        if ($state['finished']) {
            return null;
        }
        $c1 = $state['choices']['1'];
        $c2 = $state['choices']['2'];
        if ($c1 === null && $c2 === null) {
            return ['result' => 'draw', 'winner_id' => null];
        }
        $seat = $c1 === null ? 2 : 1;
        return ['result' => 'win', 'winner_id' => (int) $state['players'][$seat - 1]];
    }

    /**
     * Le délai de choix est une fenêtre unique : le premier coup verrouillé ne
     * repousse pas l'échéance commune.
     */
    public function nextDeadline(array $state, int $turnSeconds, ?int $currentDeadline): ?int
    {
        return $currentDeadline;
    }
}
