<?php
use App\Core\Config;
$rate = (int) Config::get('app.coin_rate');
// Mini-partie de démonstration : le joueur doré aligne quatre jetons verticalement
$seq = [[3, 'g'], [2, 'r'], [3, 'g'], [4, 'r'], [3, 'g'], [2, 'r'], [3, 'g']];
$h = array_fill(0, 7, 0);
$discs = [];
foreach ($seq as $i => [$c, $k]) { $row = 5 - $h[$c]; $h[$c]++; $discs[] = [$c, $row, $k, $i]; }
?>
<section class="hero">
  <div class="hero-copy">
    <span class="pill pill-live"><i class="live-dot"></i> Duels en temps réel</span>
    <h1>Chaque partie est <em>un duel.</em></h1>
    <p class="lead">Affrontez des joueurs de votre niveau, gagnez des Ravs et grimpez de la file <b>F</b> jusqu'à la légendaire file <b>S</b>. Des saisons de <?= (int) Config::get('app.season_days') ?> jours, un classement qui repart de zéro à chaque fois.</p>
    <div class="hero-cta">
      <a class="btn btn-primary btn-lg" href="<?= url('inscription') ?>">Créer mon compte <?= icon('arrow-right') ?></a>
      <a class="btn btn-ghost btn-lg" href="#jeux">Découvrir les jeux</a>
    </div>
    <ul class="hero-stats">
      <li><b>7</b><span>files par niveau</span></li>
      <li><b>1 FCFA = <?= $rate ?></b><span>Ravs</span></li>
      <li><b><?= (int) Config::get('app.season_days') ?> jours</b><span>par saison</span></li>
    </ul>
  </div>
  <div class="hero-visual" aria-hidden="true">
    <div class="hero-glow"></div>
    <div class="hero-board">
      <div class="hb-grid"><?php for ($i = 0; $i < 42; $i++): ?><i></i><?php endfor; ?></div>
      <div class="hb-discs"><?php foreach ($discs as [$c, $r, $k, $i]): ?><span class="disc disc-<?= $k ?> <?= $i === 6 ? 'is-last' : '' ?>" style="grid-column:<?= $c + 1 ?>;grid-row:<?= $r + 1 ?>;--row:<?= $r ?>;--i:<?= $i ?>"></span><?php endforeach; ?></div>
    </div>
    <div class="float-card fc-1"><?= icon('trophy') ?><div><b>Victoire</b><span>+<?= coins(2 * 1530) ?> Coins</span></div></div>
    <div class="float-card fc-2"><?= icon('bolt') ?><div><b>Niveau 3</b><span>File E débloquée</span></div></div>
  </div>
</section>

<section class="section" id="fonctionnement">
  <header class="section-head"><span class="eyebrow">Comment ça marche</span><h2>De l'inscription à la victoire en quatre étapes</h2></header>
  <ol class="steps">
    <li><span class="step-n">1</span><?= icon('user') ?><h3>Créez votre compte</h3><p>Pseudonyme, e-mail et mot de passe : votre portefeuille et votre progression sont créés automatiquement.</p></li>
    <li><span class="step-n">2</span><?= icon('coin') ?><h3>Rechargez en Ravs</h3><p>1 FCFA = <?= $rate ?> Ravs. Le crédit est automatique dès que le paiement est confirmé par le serveur.</p></li>
    <li><span class="step-n">3</span><?= icon('swords') ?><h3>Rejoignez une file</h3><p>Chaque file a son engagement fixe. Le système vous associe à un adversaire de la même file en quelques secondes.</p></li>
    <li><span class="step-n">4</span><?= icon('trophy') ?><h3>Gagnez et progressez</h3><p>Le vainqueur remporte les deux engagements. Chaque partie rapporte de l'XP pour débloquer les files supérieures.</p></li>
  </ol>
</section>

<section class="section" id="files">
  <header class="section-head"><span class="eyebrow">Files d'attente</span><h2>Sept rangs, une progression naturelle</h2>
    <p class="muted">Les files verrouillées restent visibles pour vous montrer le chemin à parcourir. Un joueur de haut niveau peut toujours rejoindre une file inférieure.</p></header>
  <div class="ladder">
    <?php foreach ($ladder as $q): ?>
      <article class="rank-card rank-mini <?= rank_class($q['name']) ?>">
        <div class="rank-emblem" aria-hidden="true"><span><?= e($q['name']) ?></span></div>
        <div class="rank-mini-body">
          <h3>File <?= e($q['name']) ?></h3>
          <p class="muted small">Dès le niveau <?= (int) $q['min_level'] ?></p>
          <p class="rank-stake-sm"><?= icon('coin', 'ic-coin') ?><b><?= coins($q['entry_amount']) ?></b> Coins</p>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<section class="section" id="jeux">
  <header class="section-head"><span class="eyebrow">Catalogue</span><h2>Les jeux de la plateforme</h2></header>
  <div class="game-grid"><?php foreach ($games as $g) { include ROOT . '/resources/views/partials/game_card.php'; } ?></div>
</section>

<section class="cta-band">
  <div>
    <span class="eyebrow"><?= e($season['name']) ?> en cours</span>
    <h2>Votre place est dans le classement.</h2>
    <p class="muted">Les victoires de la saison déterminent le classement. En cas d'égalité : taux de victoire, puis nombre de parties.</p>
  </div>
  <a class="btn btn-gold btn-lg" href="<?= url('inscription') ?>">Rejoindre l'arène <?= icon('arrow-right') ?></a>
</section>
