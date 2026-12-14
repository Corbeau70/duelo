<?php
declare(strict_types=1);

namespace Games\Shifumi;

use App\Core\GameEngineInterface;

/**
 * Moteur de règles du Shi-Fu-Mi (Pierre, Papier, Ciseaux).
 * Confrontation simultanée : les deux joueurs verrouillent leur coup pendant la
 * même fenêtre de 60 secondes ; les choix restent secrets jusqu'à la révélation,
 * qui n'intervient que lorsque les deux coups sont posés (ou à l'expiration).
 * Seul le serveur exécute ce moteur : le navigateur n'envoie que le nom du coup.
 *
 * Valeur par défaut « abandon » : un joueur sans choix à l'expiration du délai
 * reçoit ce coup, inférieur à la pierre, au papier et aux ciseaux. Deux « abandon »
 * s'affrontent en égalité. Ce coup n'est jamais proposé ni accepté comme choix.
 */
final class GameEngine implements GameEngineInterface
{
    public const CHOICES = ['rock', 'paper', 'scissors'];
    public const ABANDON = 'abandon';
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
        return $this->resolveIfReady($state);
    }

    /** Si les deux coups sont posés, révèle et détermine le résultat. */
    private function resolveIfReady(array $state): array
    {
        $c1 = $state['choices']['1'];
        $c2 = $state['choices']['2'];
        if ($c1 === null || $c2 === null) {
            return $state;
        }
        $state['finished'] = true;
        $winner = $this->winnerSeat((string) $c1, (string) $c2);
        if ($winner === 0) {
            $state['draw'] = true;
        } else {
            $state['winner'] = $winner;
        }
        return $state;
    }

    /** Siège gagnant (1 ou 2), 0 pour une égalité. « abandon » perd toujours. */
    private function winnerSeat(string $a, string $b): int
    {
        if ($a === $b) {
            return 0;
        }
        if ($a === self::ABANDON) {
            return 2;
        }
        if ($b === self::ABANDON) {
            return 1;
        }
        return self::BEATS[$a] === $b ? 1 : 2;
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
     * Expiration du délai de choix (appliquée par le minuteur serveur) : chaque
     * joueur sans choix reçoit le coup « abandon », inférieur aux trois autres.
     * Deux « abandon » font égalité. L'état résolu est retourné pour être persisté.
     *
     * @return array{result: string, winner_id: ?int, state: array}|null
     */
    public function onTimeout(array $state): ?array
    {
        if ($state['finished']) {
            return null;
        }
        if ($state['choices']['1'] === null) {
            $state['choices']['1'] = self::ABANDON;
        }
        if ($state['choices']['2'] === null) {
            $state['choices']['2'] = self::ABANDON;
        }
        $state = $this->resolveIfReady($state);
        $res = $this->getResult($state);
        return ['result' => $res['result'], 'winner_id' => $res['winner_id'], 'state' => $state];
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
