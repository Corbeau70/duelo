<?php
declare(strict_types=1);

/* Tests des moteurs Shi-Fu-Mi et Tik Tak Toe — exécution : php tests/engines_test.php */

error_reporting(E_ALL);

spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = __DIR__.'/../app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require $file; return; }
    }
    if (str_starts_with($class, 'Games\\')) {
        $parts = explode('\\', substr($class, 6));
        $dir = strtolower((string) array_shift($parts));
        $file = __DIR__.'/../games/'.$dir.'/'.implode('/', $parts).'.php';
        if (is_file($file)) { require $file; return; }
    }
});

$failures = 0;
$checks = 0;
function check(bool $cond, string $label): void {
    global $failures, $checks;
    $checks++;
    if (!$cond) { $failures++; echo "  FAIL: $label\n"; }
    else { echo "  ok: $label\n"; }
}
function ok(array $v): bool { return $v['ok'] === true; }
function err(array $v): bool { return $v['ok'] === false; }

/* ============ SHI-FU-MI ============ */
echo "SHI-FU-MI\n";
$e = new Games\Shifumi\GameEngine();
$P1 = 101; $P2 = 202;

// Référentiel complet des duels (Pierre/Papier/Ciseaux)
$expected = [
    ['rock', 'scissors', 1], ['paper', 'rock', 1], ['scissors', 'paper', 1],
    ['rock', 'paper', 2], ['paper', 'scissors', 2], ['scissors', 'rock', 2],
    ['rock', 'rock', 0], ['paper', 'paper', 0], ['scissors', 'scissors', 0],
];
foreach ($expected as [$a, $b, $winner]) {
    $s = $e->initialize([$P1, $P2]);
    check(ok($e->validateAction($s, $P1, ['choice' => $a])), "joueur 1 peut choisir $a");
    check(err($e->validateAction($s, 999, ['choice' => $a])), 'non-participant refusé');
    $s = $e->applyAction($s, $P1, ['choice' => $a]);
    check(!$e->checkResult($s), 'partie en cours avant le 2e choix');
    check(ok($e->validateAction($s, $P2, ['choice' => $b])), "joueur 2 peut choisir $b");
    $s = $e->applyAction($s, $P2, ['choice' => $b]);
    check($e->checkResult($s), "révélé et terminé ($a vs $b)");
    $res = $e->getResult($s);
    $w = $res['winner_id'] === null ? 0 : $res['winner_id'];
    check($res['result'] === ($winner === 0 ? 'draw' : 'win') && $w === ($winner === 0 ? 0 : ($winner === 1 ? $P1 : $P2)), "$a vs $b => gagnant attendu");
}

// Confidentialité : le choix de l'adversaire reste masqué avant la révélation
$s = $e->initialize([$P1, $P2]);
$s = $e->applyAction($s, $P1, ['choice' => 'rock']);
$v1 = $e->getState($s, $P1);
$v2 = $e->getState($s, $P2);
check($v1['choices']['1'] === 'rock', 'joueur 1 voit son propre choix');
check($v1['choices']['2'] === null, 'joueur 1 ne voit pas le choix du joueur 2');
check($v2['choices']['1'] === null, 'joueur 2 ne voit PAS le choix du joueur 1 avant révélation');
check($v2['choices']['2'] === null && $v2['my_seat'] === 2, 'joueur 2 : siège correct, aucun choix visible');
$v0 = $e->getState($s, null);
check($v0['choices']['1'] === null && $v0['choices']['2'] === null, 'spectacle neutre : tout masqué');

// Révélation simultanée après le second choix
$s = $e->applyAction($s, $P2, ['choice' => 'scissors']);
$v1 = $e->getState($s, $P1);
$v2 = $e->getState($s, $P2);
check($v1['choices']['2'] === 'scissors' && $v2['choices']['1'] === 'rock', 'après révélation, les deux choix sont visibles');
check($v1['winner'] === 1, 'pierre bat ciseaux');

// Choix verrouillé : impossible de modifier ou de rejouer
check(err($e->validateAction($s, $P1, ['choice' => 'paper'])), 'partie terminée : plus aucun coup');
$s2 = $e->initialize([$P1, $P2]);
$s2 = $e->applyAction($s2, $P1, ['choice' => 'rock']);
check(err($e->validateAction($s2, $P1, ['choice' => 'paper'])), 'choix verrouillé après validation');
check(err($e->validateAction($s2, $P1, ['choice' => 'rock'])), 'pas de second coup du même joueur');
check(err($e->validateAction($s2, $P2, ['choice' => 'bomb'])), 'coup inconnu refusé');
check(err($e->validateAction($s2, $P2, [])), 'coup absent refusé');

// Phase simultanée : aucun tour unique
check($e->initialize([$P1, $P2])['turn'] === 0, 'état initial sans tour unique');

// Expiration du délai : coup par défaut « abandon » (inférieur aux trois autres)
// Un seul a choisi => victoire du choix ; les deux en abandon => égalité.
check(err($e->validateAction($e->initialize([$P1, $P2]), $P1, ['choice' => 'abandon'])), '« abandon » refusé comme choix manuel');
$s = $e->initialize([$P1, $P2]);
$s = $e->applyAction($s, $P1, ['choice' => 'paper']);
$r = $e->onTimeout($s);
check(($r['result'] ?? null) === 'win' && ($r['winner_id'] ?? null) === $P1, 'choix isolé à l expiration => victoire du choix');
check(($r['state']['choices']['1'] ?? null) === 'paper' && ($r['state']['choices']['2'] ?? null) === 'abandon', 'état résolu : coup manquant remplacé par « abandon »');
check($r['state']['finished'] === true && $r['state']['winner'] === 1, 'état résolu : partie terminée, siège 1 gagnant');
$s = $e->initialize([$P1, $P2]);
$r = $e->onTimeout($s);
check(($r['result'] ?? null) === 'draw' && ($r['winner_id'] ?? null) === null, 'aucun choix à l expiration => deux abandons => égalité');
check(($r['state']['choices']['1'] ?? null) === 'abandon' && ($r['state']['choices']['2'] ?? null) === 'abandon', 'les deux sièges en « abandon »');
check($e->onTimeout($r['state']) === null, 'partie déjà résolue : onTimeout neutre');
// Duels avec abandon (via application directe des deux coups)
foreach ([['rock', 'abandon', 1], ['paper', 'abandon', 1], ['scissors', 'abandon', 1], ['abandon', 'rock', 2], ['abandon', 'paper', 2], ['abandon', 'scissors', 2], ['abandon', 'abandon', 0]] as [$a, $b, $winner]) {
    $s = $e->initialize([$P1, $P2]);
    $s['choices']['1'] = $a; $s['choices']['2'] = $b;
    $s = $e->applyAction($s, $P1, ['choice' => $a]);
    $s = $e->applyAction($s, $P2, ['choice' => $b]);
    $res = $e->getResult($s);
    $w = $res['winner_id'] === null ? 0 : $res['winner_id'];
    check($res['result'] === ($winner === 0 ? 'draw' : 'win') && $w === ($winner === 0 ? 0 : ($winner === 1 ? $P1 : $P2)), "abandon : $a vs $b => gagnant attendu");
}

// Fenêtre de choix unique : le premier coup ne repousse pas l'échéance
$s = $e->initialize([$P1, $P2]);
$s = $e->applyAction($s, $P1, ['choice' => 'rock']);
$deadline = 1700000000;
check($e->nextDeadline($s, 60, $deadline) === $deadline, 'échéance conservée après le premier choix');

/* ============ TIK TAK TOE ============ */
echo "TIK TAK TOE\n";
$t = new Games\TicTacToe\GameEngine();

// Victoire horizontale
$s = $t->initialize([$P1, $P2]);
foreach ([[0,0],[1,0],[0,1],[1,1],[0,2]] as [$r, $c]) {
    $uid = $s['turn'] === 1 ? $P1 : $P2;
    check(ok($t->validateAction($s, $uid, ['row' => $r, 'col' => $c])), "coup valide ($r,$c)");
    $s = $t->applyAction($s, $uid, ['row' => $r, 'col' => $c]);
}
check($t->checkResult($s) && $s['winner'] === 1, 'victoire horizontale joueur 1');
check(count($s['line']) === 3, '3 cases gagnantes surlignées');
check($t->getResult($s) === ['result' => 'win', 'winner_id' => $P1], 'résultat : victoire joueur 1');

// Victoire verticale
$s = $t->initialize([$P1, $P2]);
foreach ([[0,0],[0,1],[1,0],[1,1],[2,0]] as [$r, $c]) {
    $uid = $s['turn'] === 1 ? $P1 : $P2;
    $s = $t->applyAction($s, $uid, ['row' => $r, 'col' => $c]);
}
check($t->checkResult($s) && $s['winner'] === 1, 'victoire verticale');

// Victoires diagonales
$s = $t->initialize([$P1, $P2]);
foreach ([[0,0],[0,1],[1,1],[1,0],[2,2]] as [$r, $c]) {
    $uid = $s['turn'] === 1 ? $P1 : $P2;
    $s = $t->applyAction($s, $uid, ['row' => $r, 'col' => $c]);
}
check($t->checkResult($s) && $s['winner'] === 1, 'victoire diagonale');
$s = $t->initialize([$P1, $P2]);
foreach ([[0,2],[0,1],[1,1],[1,0],[2,0]] as [$r, $c]) {
    $uid = $s['turn'] === 1 ? $P1 : $P2;
    $s = $t->applyAction($s, $uid, ['row' => $r, 'col' => $c]);
}
check($t->checkResult($s) && $s['winner'] === 1, 'victoire diagonale inversée');

// Match nul
$s = $t->initialize([$P1, $P2]);
foreach ([[0,0],[1,1],[0,2],[0,1],[2,0],[1,0],[1,2],[2,2],[2,1]] as [$r, $c]) {
    $uid = $s['turn'] === 1 ? $P1 : $P2;
    if (ok($t->validateAction($s, $uid, ['row' => $r, 'col' => $c]))) {
        $s = $t->applyAction($s, $uid, ['row' => $r, 'col' => $c]);
    }
}
check($t->checkResult($s) && $s['draw'] === true, 'match nul grille pleine');
check($t->getResult($s) === ['result' => 'draw', 'winner_id' => null], 'résultat : égalité');

// Alternance stricte : case occupée, hors tour, hors grille
$s = $t->initialize([$P1, $P2]);
$s = $t->applyAction($s, $P1, ['row' => 0, 'col' => 0]);
check(err($t->validateAction($s, $P2, ['row' => 0, 'col' => 0])), 'case occupée refusée');
check(err($t->validateAction($s, $P1, ['row' => 1, 'col' => 1])), 'hors tour refusé (joueur 1)');
check(ok($t->validateAction($s, $P2, ['row' => 1, 'col' => 1])), 'joueur 2 autorisé à son tour');
check(err($t->validateAction($s, $P2, ['row' => 3, 'col' => 0])), 'ligne hors grille refusée');
check(err($t->validateAction($s, $P2, ['row' => 0, 'col' => -1])), 'colonne hors grille refusée');
check(err($t->validateAction($s, $P2, ['row' => 0])), 'coordonnée manquante refusée');
check(err($t->validateAction($s, $P2, [])), 'action vide refusée');
check(err($t->validateAction($s, 999, ['row' => 2, 'col' => 2])), 'non-participant refusé');

// Partie terminée : plus aucun coup accepté
$s = $t->initialize([$P1, $P2]);
foreach ([[0,0],[1,0],[0,1],[1,1],[0,2]] as [$r, $c]) {
    $uid = $s['turn'] === 1 ? $P1 : $P2;
    $s = $t->applyAction($s, $uid, ['row' => $r, 'col' => $c]);
}
check(err($t->validateAction($s, $P2, ['row' => 1, 'col' => 2])), 'aucun coup après victoire');

// Alternance maintenue tout au long d'une partie complète
$s = $t->initialize([$P1, $P2]);
$last = 0; $alt = true;
for ($i = 0; $i < 9 && !$s['finished']; $i++) {
    $uid = $s['turn'] === 1 ? $P1 : $P2;
    if ($uid === $last) { $alt = false; break; }
    $last = $uid;
    $done = false;
    foreach ([[0,0],[0,1],[0,2],[1,0],[1,1],[1,2],[2,0],[2,1],[2,2]] as [$r, $c]) {
        if (ok($t->validateAction($s, $uid, ['row' => $r, 'col' => $c]))) { $s = $t->applyAction($s, $uid, ['row' => $r, 'col' => $c]); $done = true; break; }
    }
    if (!$done) { $alt = false; break; }
}
check($alt, 'alternance stricte respectée sur une partie complète');

echo "\n$checks vérifications, $failures échec(s)\n";
exit($failures > 0 ? 1 : 0);
