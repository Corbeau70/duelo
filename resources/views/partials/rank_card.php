<?php
// $q (file), $user (joueur connecté ou null), $gameActive
$rk = rank_class($q['name']);
$locked = !empty($q['locked']);
$afford = !empty($q['affordable']);
?>
<article class="rank-card <?= $rk ?> <?= $locked ? 'is-locked' : '' ?>" data-queue-id="<?= (int) $q['id'] ?>">
  <?php if ($user): ?>
    <span class="status <?= $locked ? 'status-lock' : ($afford ? 'status-ok' : 'status-warn') ?>">
      <?= $locked ? 'Verrouillée' : ($afford ? 'Disponible' : 'Solde insuffisant') ?>
    </span>
  <?php endif; ?>
  <header class="rank-top">
    <div class="rank-emblem" aria-hidden="true"><span><?= e($q['name']) ?></span></div>
    <div>
      <h3>File <?= e($q['name']) ?></h3>
      <p class="muted small">Niveau <?= (int) $q['min_level'] ?> minimum</p>
    </div>
  </header>
  <div class="rank-stake"><?= icon('coin', 'ic-coin') ?><b><?= coins($q['entry_amount']) ?></b><span>Coins engagés</span></div>
  <p class="rank-reward small">Gain potentiel <b><?= coins($q['entry_amount'] * 2) ?></b> Coins · <?= number_format($q['entry_amount'] / (int) \App\Core\Config::get('app.coin_rate'), 0, ',', ' ') ?> FCFA</p>
  <?php if (!$user): ?>
    <a class="btn btn-ghost btn-block" href="<?= url('inscription') ?>">Créer un compte pour jouer</a>
  <?php elseif ($locked): ?>
    <div class="rank-lock"><?= icon('lock') ?><span>Niveau <?= (int) $q['min_level'] ?> requis — encore <?= (int) $q['levels_missing'] ?> niveau<?= $q['levels_missing'] > 1 ? 'x' : '' ?></span></div>
  <?php elseif (!$afford): ?>
    <a class="btn btn-gold btn-block" href="<?= url('boutique') ?>"><?= icon('coin') ?> Acheter des Ravs</a>
  <?php else: ?>
    <button class="btn btn-primary btn-block btn-join" type="button" data-join="<?= (int) $q['id'] ?>">REJOINDRE</button>
  <?php endif; ?>
</article>
