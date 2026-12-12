<?php
declare(strict_types=1);

namespace Games\TicTacToe;

use App\Core\GameEngineInterface;

/**
 * Moteur de règles du Tik Tak Toe (morpion 3 × 3).
 * Joueur 1 = X, joueur 2 = O, alternance stricte des tours.
 * Seul le serveur exécute ce moteur : le navigateur n'envoie que row/col.
 */
final class GameEngine implements GameEngineInterface
{
    public const ROWS = 3;
    public const COLS = 3;

    public function initialize(array $playerIds, array $options = []): array
    {
        return [
            'players'  => array_map('intval', array_values($playerIds)),
            'board'    => array_fill(0, self::ROWS, array_fill(0, self::COLS, 0)),
            'turn'     => 1,
            'moves'    => 0,
            'last'     => null,
            'line'     => [],
            'winner'   => null,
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
        if ($idx + 1 !== $state['turn']) {
            return ['ok' => false, 'error' => "Ce n'est pas votre tour."];
        }
        $cell = $this->cell($action);
        if ($cell === null) {
            return ['ok' => false, 'error' => 'Case invalide.'];
        }
        [$r, $c] = $cell;
        if ($state['board'][$r][$c] !== 0) {
            return ['ok' => false, 'error' => 'Cette case est déjà occupée.'];
        }
        return ['ok' => true, 'error' => null];
    }

    public function applyAction(array $state, int $userId, array $action): array
    {
        [$r, $c] = $this->cell($action);
        $p = $state['turn'];
        $state['board'][$r][$c] = $p;
        $state['moves']++;
        $state['last'] = [$r, $c];

        $line = $this->findLine($state['board'], $r, $c, $p);
        if ($line) {
            $state['finished'] = true;
            $state['winner'] = $p;
            $state['line'] = $line;
        } elseif ($state['moves'] >= self::ROWS * self::COLS) {
            $state['finished'] = true;
            $state['draw'] = true;
        } else {
            $state['turn'] = 3 - $p;
        }
        return $state;
    }

    /** Retourne les cases alignées (3) passant par (r, c), sinon []. */
    private function findLine(array $b, int $r, int $c, int $p): array
    {
        foreach ([[0, 1], [1, 0], [1, 1], [1, -1]] as [$dr, $dc]) {
            $cells = [[$r, $c]];
            foreach ([1, -1] as $sign) {
                $rr = $r + $dr * $sign;
                $cc = $c + $dc * $sign;
                while ($rr >= 0 && $rr < self::ROWS && $cc >= 0 && $cc < self::COLS && $b[$rr][$cc] === $p) {
                    $cells[] = [$rr, $cc];
                    $rr += $dr * $sign;
                    $cc += $dc * $sign;
                }
            }
            if (count($cells) >= 3) {
                return $cells;
            }
        }
        return [];
    }

    public function getState(array $state, ?int $viewerId = null): array
    {
        return [
            'rows'     => self::ROWS,
            'cols'     => self::COLS,
            'board'    => $state['board'],
            'turn'     => $state['turn'],
            'moves'    => $state['moves'],
            'last'     => $state['last'],
            'line'     => $state['line'],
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

    /** @return array{int, int}|null */
    private function cell(array $action): ?array
    {
        $r = $action['row'] ?? null;
        $c = $action['col'] ?? ($action['column'] ?? null);
        foreach ([$r, $c] as $v) {
            if (is_string($v) && ctype_digit($v)) {
                $v = (int) $v;
            }
            if (!is_int($v)) {
                return null;
            }
        }
        $r = (int) $r;
        $c = (int) $c;
        if ($r < 0 || $r >= self::ROWS || $c < 0 || $c >= self::COLS) {
            return null;
        }
        return [$r, $c];
    }
}
