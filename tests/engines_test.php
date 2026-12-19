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

/* ============ GARAM ============ */
echo "GARAM\n";
$g = new Games\Garam\GameEngine();

/** État déterministe : mains imposées, meneur, scores, manche. */
function gstate(Games\Garam\GameEngine $g, array $h1, array $h2, int $lead = 1, array $scores = [0, 0], int $round = 1): array {
    $s = $g->initialize([101, 202]);
    $s['hands'] = [1 => $h1, 2 => $h2];
    $s['lead'] = $lead;
    $s['turn'] = $lead;
    $s['scores'] = $scores;
    $s['round'] = $round;
    $s['trick'] = 1;
    $s['table'] = null;
    $s['led_suit'] = null;
    $s['last'] = null;
    $s['played'] = 0;
    $s['kora'] = false;
    $s['finished'] = false;
    $s['winner'] = null;
    $s['draw'] = false;
    return $s;
}
function gplay(Games\Garam\GameEngine $g, array $s, int $uid, string $card): array {
    return $g->applyAction($s, $uid, ['card' => $card]);
}

// Paquet : 23 cartes, 8 de pique retiré, aucun doublon
$deck = Games\Garam\GameEngine::deck();
check(count($deck) === 23, 'paquet de exactement 23 cartes');
check(!in_array('8s', $deck, true), 'le 8 de pique est absent du paquet');
check(count(array_unique($deck)) === 23, 'aucun doublon dans le paquet');
foreach (['c', 'd', 'h'] as $su) {
    check(count(array_filter($deck, fn($c) => $c[1] === $su)) === 6, "6 cartes par symbole ($su)");
}
check(count(array_filter($deck, fn($c) => $c[1] === 's')) === 5, '5 cartes à pique (8 de pique retiré)');

// Distribution : 5 cartes chacun, aucune commune, meneur aléatoire
$s = $g->initialize([$P1, $P2]);
check(count($s['hands'][1]) === 5 && count($s['hands'][2]) === 5, '5 cartes par joueur à l initialisation');
$all = array_merge($s['hands'][1], $s['hands'][2]);
check(count($all) === count(array_unique($all)), 'aucune carte commune entre les mains');
check(in_array($s['lead'], [1, 2], true) && $s['turn'] === $s['lead'], 'premier joueur de la manche 1 tiré au sort');

// Confidentialité : la main adverse ne sort jamais du serveur
$s = gstate($g, ['7h', '3c', '8d', '4s', '5c'], ['4d', '5d', '6d', '7d', '5h']);
$v1 = $g->getState($s, $P1);
$v2 = $g->getState($s, $P2);
$v0 = $g->getState($s, null);
$enc = json_encode($v1);
check(count($v1['hand']) === 5 && in_array('3c', $v1['hand'], true), 'joueur 1 voit sa propre main');
check(!str_contains($enc, '"4d"') && !str_contains($enc, '"5d"') && !str_contains($enc, '"6d"') && !str_contains($enc, '"7d"') && !str_contains($enc, '"5h"'), 'main adverse absente des données du joueur 1');
check(!str_contains($enc, 'hands'), 'aucune clé de mains dans l état client');
check($v1['opp_count'] === 5, 'compteur de cartes adverses à 5');
check($v1['my_seat'] === 1 && $v2['my_seat'] === 2, 'sièges corrects pour chaque spectateur');
check($v0['hand'] === [] && $v0['opp_count'] === 0, 'spectateur neutre : aucune main exposée');
check($v1['hand'] === ['3c', '5c', '8d', '7h', '4s'], 'main triée par symbole puis par valeur');

// Tour, participation, validité des cartes
check(err($g->validateAction($s, 999, ['card' => '3c'])), 'non-participant refusé');
check(err($g->validateAction($s, $P2, ['card' => '4d'])), 'hors tour refusé (le joueur 2 attend)');
$s = gplay($g, $s, $P1, '7h');
check(err($g->validateAction($s, $P1, ['card' => '3c'])), 'un seul coup par tour (meneur)');
check(err($g->validateAction($s, $P2, ['card' => '7h'])), 'carte non possédée refusée');
check(err($g->validateAction($s, $P2, ['card' => '8s'])), '8 de pique refusé');
check(err($g->validateAction($s, $P2, ['card' => '9c'])), 'carte au format invalide refusée');
check(err($g->validateAction($s, $P2, [])), 'action vide refusée');

// Obligation de suivre le symbole
check(err($g->validateAction($s, $P2, ['card' => '4d'])), 'symbole possédé : doit suivre le cœur');
check(ok($g->validateAction($s, $P2, ['card' => '5h'])), 'suivre le symbole autorisé');
$s2 = gstate($g, ['5d', '3c', '7h', '4s', '6c'], ['6h', '5s', '4c', '8h', '7c']);
$s2 = gplay($g, $s2, $P1, '5d');
check(ok($g->validateAction($s2, $P2, ['card' => '6h'])), 'sans le symbole demandé : libre');
check(ok($g->validateAction($s2, $P2, ['card' => '7c'])), 'sans le symbole demandé : n importe quelle carte');

// Prise et conservation de la main
$s = gstate($g, ['5c', '3c', '7h', '4s', '6d'], ['4c', '8c', '6h', '5s', '7d']);
$s = gplay($g, $s, $P1, '5c');
$s = gplay($g, $s, $P2, '4c');
check($s['lead'] === 1 && $s['turn'] === 1 && $s['trick'] === 2, 'même symbole inférieur : l ouvreur garde la main');
$s = gplay($g, $s, $P1, '3c');
$s = gplay($g, $s, $P2, '8c');
check($s['lead'] === 2 && $s['turn'] === 2, 'même symbole supérieur : l adversaire prend la main');
$s = gplay($g, $s, $P2, '6h');
$s = gplay($g, $s, $P1, '7h');
check($s['lead'] === 1, 'même symbole supérieur en réponse : prise de main');
$s = gstate($g, ['5c', '3d', '7h', '4s', '6d'], ['8d', '6h', '5s', '4d', '3h']);
$s = gplay($g, $s, $P1, '5c');
$v2 = $g->getState($s, $P2);
$v1 = $g->getState($s, $P1);
check($v2['must_follow'] === 'c' && $v1['must_follow'] === null, 'symbole imposé visible du seul joueur qui répond');
$s = gplay($g, $s, $P2, '8d');
check($s['lead'] === 1, 'symbole différent : pas de prise même avec une valeur supérieure');
check($s['played'] === 2, 'compteur de coups à jour');

// Historique des cartes jouées : conservé, exposé au client, remis à zéro à chaque manche
$s = gstate($g, ['5c', '3d', '7h', '4s', '6d'], ['8d', '6h', '5s', '4d', '3h']);
$s = gplay($g, $s, $P1, '5c');
$s = gplay($g, $s, $P2, '8d');
check(count($s['history']) === 1 && $s['history'][0]['lead']['card'] === '5c' && $s['history'][0]['follow']['card'] === '8d', 'tour résolu ajouté à l historique');
check($s['history'][0]['winner'] === 1, 'historique : vainqueur du tour enregistré');
$vh = $g->getState($s, $P1);
check(count($vh['history']) === 1 && $vh['history'][0]['follow']['card'] === '8d', 'historique des cartes jouées exposé au client (cartes publiques une fois posées)');

// Manche : exactement 5 tours, +1 point, le perdant redémarre avec donne neuve
$p1 = ['8c', '7c', '6c', '5c', '4c'];
$p2 = ['3c', '3d', '3h', '3s', '4d'];
$s = gstate($g, $p1, $p2, 1);
for ($t = 0; $t < 5; $t++) {
    check($s['turn'] === 1, 'tour ' . ($t + 1) . ' : le joueur 1 a la main');
    $s = gplay($g, $s, $P1, $p1[$t]);
    $s = gplay($g, $s, $P2, $p2[$t]);
}
check($s['round'] === 2 && $s['trick'] === 1, 'manche terminée après exactement 5 tours');
check($s['scores'][0] === 1 && $s['scores'][1] === 0, 'victoire de manche : +1 point');
check($s['lead'] === 2 && $s['turn'] === 2, 'le perdant de la manche commence la suivante');
check(count($s['hands'][1]) === 5 && count($s['hands'][2]) === 5, 'nouvelle donne : 5 cartes par joueur');
check($s['played'] === 10, '10 cartes jouées sur la manche');
check($s['history'] === [] && $s['last'] === null, 'historique et table remis à zéro à la nouvelle manche');

// KORA réussi : 3 conservé en dernière carte => 2 points, victoire immédiate
$s = gstate($g, ['3c', '8d', '8h', '8s', '7c'], ['4d', '5d', '6d', '7d', '5h'], 1);
$s = gplay($g, $s, $P1, '8d');  $s = gplay($g, $s, $P2, '4d');
$s = gplay($g, $s, $P1, '8h');  $s = gplay($g, $s, $P2, '5d');
$s = gplay($g, $s, $P1, '8s');  $s = gplay($g, $s, $P2, '6d');
$s = gplay($g, $s, $P1, '7c');  $s = gplay($g, $s, $P2, '7d');
check($s['trick'] === 5 && $s['round'] === 1 && $s['turn'] === 1, 'avant le KORA : 5e tour, main au joueur 1');
$s = gplay($g, $s, $P1, '3c');
$s = gplay($g, $s, $P2, '5h');
check($s['kora'] === true, 'KORA validé : 3 conservé en dernière carte');
check(count($s['history']) === 5, 'les 5 tours de la manche figurent dans l historique');
check($s['finished'] === true && $s['winner'] === 1 && $s['scores'][0] === 2, 'KORA : 2 points et victoire immédiate');
check($g->getResult($s) === ['result' => 'win', 'winner_id' => $P1], 'résultat : victoire du joueur 1');
check(err($g->validateAction($s, $P2, ['card' => '5h'])), 'partie terminée : plus aucun coup accepté');

// KORA échoué : l adversaire suit le 3 avec une carte supérieure
$s = gstate($g, ['3c', '8d', '8h', '8s', '7d'], ['6c', '5d', '6d', '7d', '5h'], 1);
$s = gplay($g, $s, $P1, '8d');  $s = gplay($g, $s, $P2, '5d');
$s = gplay($g, $s, $P1, '8h');  $s = gplay($g, $s, $P2, '6d');
$s = gplay($g, $s, $P1, '8s');  $s = gplay($g, $s, $P2, '7d');
$s = gplay($g, $s, $P1, '7d');  $s = gplay($g, $s, $P2, '5h');
$s = gplay($g, $s, $P1, '3c');  $s = gplay($g, $s, $P2, '6c');
check($s['kora'] === false && $s['finished'] === false, 'KORA échoué : l adversaire a pris la main au 5e tour');
check($s['scores'][1] === 1 && $s['scores'][0] === 0, 'l adversaire remporte la manche : 1 point');
check($s['lead'] === 1 && $s['round'] === 2, 'le perdant (tentative de KORA) commence la manche suivante');

// Partie complète : 2 manches classiques suffisent (1-1 puis 2-1)
$s = gstate($g, ['8c', '7c', '6c', '5c', '4c'], ['3c', '3d', '3h', '3s', '4d'], 1);
for ($t = 0; $t < 5; $t++) { $s = gplay($g, $s, $P1, ['8c', '7c', '6c', '5c', '4c'][$t]); $s = gplay($g, $s, $P2, ['3c', '3d', '3h', '3s', '4d'][$t]); }
check($s['scores'] === [1, 0] && $s['finished'] === false, 'manche 1 : 1-0, la partie continue');
$s['hands'] = [1 => ['3c', '3d', '3h', '3s', '4d'], 2 => ['8c', '7c', '6c', '5c', '4c']];
for ($t = 0; $t < 5; $t++) { $s = gplay($g, $s, $P2, ['8c', '7c', '6c', '5c', '4c'][$t]); $s = gplay($g, $s, $P1, ['3c', '3d', '3h', '3s', '4d'][$t]); }
check($s['scores'] === [1, 1] && $s['lead'] === 1, 'manche 2 : égalité 1-1, le perdant redémarre');
$s['hands'] = [1 => ['8c', '7c', '6c', '5c', '4c'], 2 => ['3c', '3d', '3h', '3s', '4d']];
for ($t = 0; $t < 5; $t++) { $s = gplay($g, $s, $P1, ['8c', '7c', '6c', '5c', '4c'][$t]); $s = gplay($g, $s, $P2, ['3c', '3d', '3h', '3s', '4d'][$t]); }
check($s['finished'] === true && $s['winner'] === 1 && $s['scores'] === [2, 1], 'partie complète : victoire à 2 points');

echo "\n$checks vérifications, $failures échec(s)\n";
exit($failures > 0 ? 1 : 0);
