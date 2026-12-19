<?php
/** Illustrations vectorielles des jeux (aucune image externe). $slug, $class */
$cls = 'art ' . ($class ?? '');
switch ($slug):
    case 'puissance4':
        $grid = ['.......', '.......', '...R...', '..GR...', '.GRGR..', 'RGGRGR.'];
        echo '<svg class="' . e($cls) . '" viewBox="0 0 300 260" role="img" aria-label="Plateau de Puissance 4"><rect x="10" y="10" width="280" height="240" rx="26" class="art-board"/>';
        foreach ($grid as $r => $row) {
            foreach (str_split($row) as $c => $ch) {
                $cx = 42 + $c * 36;
                $cy = 42 + $r * 36;
                $k = $ch === 'G' ? 'art-gold' : ($ch === 'R' ? 'art-ruby' : 'art-hole');
                echo '<circle cx="' . $cx . '" cy="' . $cy . '" r="14.5" class="' . $k . '"/>';
                if ($ch === 'G') echo '<circle cx="' . $cx . '" cy="' . $cy . '" r="8" class="art-ring"/>';
                if ($ch === 'R') echo '<circle cx="' . $cx . '" cy="' . $cy . '" r="5" class="art-dimple"/>';
            }
        }
        echo '</svg>';
        break;
    case 'tictactoe':
        $marks = [['X', 0, 0], ['X', 0, 1], ['X', 0, 2], ['O', 1, 0], ['O', 1, 2], ['X', 2, 0], ['O', 2, 2]];
        echo '<svg class="' . e($cls) . '" viewBox="0 0 300 260" role="img" aria-label="Grille de morpion"><rect x="40" y="10" width="220" height="240" rx="18" class="art-board"/>';
        echo '<path d="M120 20v210M190 20v210M60 158h180M55 80h190" class="art-ttt-grid"/>';
        foreach ($marks as [$m, $r, $c]) {
            $cx = 97 + $c * 60;
            $cy = 53 + $r * 65;
            if ($m === 'X') {
                echo '<path d="M' . ($cx - 14) . ' ' . ($cy - 14) . 'l28 28M' . ($cx + 14) . ' ' . ($cy - 14) . 'l-28 28" class="art-ttt-x"/>';
            } else {
                echo '<circle cx="' . $cx . '" cy="' . $cy . '" r="17" class="art-ttt-o"/>';
            }
        }
        echo '</svg>';
        break;
    case 'shifumi':
        echo '<text x="150" y="200" text-anchor="middle" font-family="inherit" font-size="75" font-weight="800" class="art-suit">✊ ✌🏾️ ✋🏾</text>';
        break;
    case 'awale':
        echo '<svg class="' . e($cls) . '" viewBox="0 0 300 200" role="img" aria-label="Plateau d\'Awalé"><rect x="8" y="30" width="284" height="140" rx="30" class="art-wood"/>';
        for ($r = 0; $r < 2; $r++) {
            for ($c = 0; $c < 6; $c++) {
                $cx = 48 + $c * 41; $cy = 70 + $r * 60;
                echo '<ellipse cx="' . $cx . '" cy="' . $cy . '" rx="17" ry="17" class="art-pit"/>';
                $n = ($r * 6 + $c) % 4;
                for ($s = 0; $s < $n; $s++) echo '<circle cx="' . ($cx - 6 + ($s % 2) * 10) . '" cy="' . ($cy - 5 + intdiv($s, 2) * 9) . '" r="3.6" class="' . ($s % 2 ? 'art-gold' : 'art-jade') . '"/>';
            }
        }
        echo '</svg>';
        break;
    case 'dames':
        echo '<svg class="' . e($cls) . '" viewBox="0 0 300 260" role="img" aria-label="Damier"><rect x="40" y="10" width="220" height="240" rx="18" class="art-board"/>';
        for ($r = 0; $r < 6; $r++) for ($c = 0; $c < 6; $c++) {
            echo '<rect x="' . (52 + $c * 33) . '" y="' . (22 + $r * 36) . '" width="33" height="36" class="' . (($r + $c) % 2 ? 'art-dark' : 'art-light') . '"/>';
        }
        foreach ([[1, 1, 'art-gold'], [3, 1, 'art-gold'], [2, 4, 'art-ruby'], [4, 4, 'art-ruby'], [1, 3, 'art-ruby']] as [$c, $r, $k]) {
            echo '<circle cx="' . (68.5 + $c * 33) . '" cy="' . (40 + $r * 36) . '" r="12" class="' . $k . '"/>';
        }
        echo '</svg>';
        break;
    case 'yams':
        echo '<svg class="' . e($cls) . '" viewBox="0 0 300 220" role="img" aria-label="Dés"><g transform="rotate(-12 100 110)"><rect x="40" y="50" width="110" height="110" rx="24" class="art-die"/>';
        foreach ([[70, 80], [120, 80], [95, 105], [70, 130], [120, 130]] as [$x, $y]) echo '<circle cx="' . $x . '" cy="' . $y . '" r="8" class="art-pip"/>';
        echo '</g><g transform="rotate(14 210 120)"><rect x="160" y="70" width="100" height="100" rx="22" class="art-die art-die-2"/>';
        foreach ([[190, 100], [230, 140], [210, 120]] as [$x, $y]) echo '<circle cx="' . $x . '" cy="' . $y . '" r="8" class="art-pip"/>';
        echo '</g></svg>';
        break;
    case 'garam':
        echo '<svg class="' . e($cls) . '" viewBox="0 0 300 220" role="img" aria-label="Cartes de Garam">';
        foreach ([[-20, 'art-card-a'], [0, 'art-card-b'], [20, 'art-card-c']] as [$rot, $k]) {
            echo '<g transform="rotate(' . $rot . ' 150 215)"><rect x="102" y="28" width="96" height="150" rx="13" class="art-card ' . $k . '"/></g>';
        }
        echo '<text x="124" y="86" font-size="30" font-weight="800" class="art-suit">3</text><text x="124" y="124" font-size="36" class="art-suit">♣</text>';
        echo '<text x="166" y="86" font-size="30" font-weight="800" class="art-ruby">7</text><text x="166" y="124" font-size="36" class="art-ruby">♦</text>';
        echo '</svg>';
        break;
    case 'belote':
        echo '<svg class="' . e($cls) . '" viewBox="0 0 300 220" role="img" aria-label="Cartes">';
        foreach ([[-24, 'art-card-a'], [0, 'art-card-b'], [24, 'art-card-c']] as [$rot, $k]) {
            echo '<g transform="rotate(' . $rot . ' 150 200)"><rect x="100" y="30" width="100" height="150" rx="14" class="art-card ' . $k . '"/>';
            echo '<path d="M150 98c-8-14-26-6-20 8 3 7 12 12 20 20 8-8 17-13 20-20 6-14-12-22-20-8Z" class="' . ($rot === 0 ? 'art-ruby' : 'art-suit') . '"/></g>';
        }
        echo '</svg>';
        break;
    case 'trophy':
        echo '<svg class="' . e($cls) . '" viewBox="0 0 300 240" role="img" aria-label="Trophée"><path d="M95 30h110v62c0 32-24 56-55 56s-55-24-55-56V30Z" class="art-gold"/><path d="M95 48H56v14c0 22 16 38 39 40M205 48h39v14c0 22-16 38-39 40" class="art-handle"/><rect x="138" y="146" width="24" height="38" class="art-gold-d"/><rect x="104" y="184" width="92" height="22" rx="8" class="art-gold"/><path d="M150 52l8 17 19 2-14 13 4 19-17-9-17 9 4-19-14-13 19-2Z" class="art-star"/></svg>';
        break;
    case 'coin':
        echo '<svg class="' . e($cls) . '" viewBox="0 0 300 240" role="img" aria-label="Coins"><circle cx="150" cy="120" r="82" class="art-gold"/><circle cx="150" cy="120" r="62" class="art-coin-in"/><path d="M150 82v76M126 108l24-26 24 26" class="art-coin-mark"/><ellipse cx="70" cy="196" rx="34" ry="12" class="art-gold-d"/><ellipse cx="70" cy="186" rx="34" ry="12" class="art-gold"/><ellipse cx="236" cy="206" rx="28" ry="10" class="art-gold-d"/><ellipse cx="236" cy="197" rx="28" ry="10" class="art-gold"/></svg>';
        break;
    default:
        echo '<svg class="' . e($cls) . '" viewBox="0 0 300 200"><rect x="40" y="30" width="220" height="140" rx="24" class="art-board"/></svg>';
endswitch;
