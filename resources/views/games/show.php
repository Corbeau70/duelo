<?php
use App\Core\Auth;
$user = Auth::user();
$active = $game['status'] === 'active';
$illustration = upload_image('games', $game['illustration'] ?? null); // null -> repli vectoriel
?>
<section class="game-hero<?= $illustration ? ' has-img' : '' ?>"<?= $illustration ? ' style="--slide-img:url(\'' . e($illustration) . '\')"' : '' ?>>
  <div class="game-hero-copy">
    <a class="back-link" href="<?= url('/') ?>#catalogue"><?= icon('chevron-left') ?> Catalogue</a>
    <span class="tag"><?= e($game['category']) ?></span>
    <h1><?= e($game['name']) ?></h1>
    <p class="lead"><?= e($game['description']) ?></p>
    <ul class="facts">
      <li><?= icon('users') ?><span><b><?= (int) $game['min_players'] ?> joueurs</b> requis</span></li>
      <li><?= icon('clock') ?><span><b><?= (int) $game['average_duration'] ?> min</b> en moyenne</span></li>
      <li><?= icon('shield') ?><span>Résultats <b>validés par le serveur</b></span></li>
    </ul>
    <?php if ($user && $wallet): ?>
      <div class="wallet-line"><span class="muted small">Votre solde</span><b><?= icon('coin', 'ic-coin') ?> <span data-bind="coins"><?= coins($wallet['available']) ?></span> Coins</b>
        <span class="muted small">Niveau <b data-bind="level"><?= (int) $user['current_level'] ?></b></span></div>
    <?php endif; ?>
  </div>
  <?php if (!$illustration): ?><div class="game-hero-art"><?= game_art($game['slug']) ?></div><?php endif; ?>
</section>

<?php if (!$active): ?>
  <section class="card soon-panel"><?= icon('clock') ?><div><h2>Bientôt disponible</h2><p class="muted">Ce jeu rejoindra la plateforme prochainement avec ses propres files d'attente. En attendant, essayez Puissance 4.</p></div>
    <a class="btn btn-primary" href="<?= url('jeux/puissance4') ?>">Jouer à Puissance 4</a></section>
<?php else: ?>
  <section class="section-tight" aria-labelledby="queues-title">
    <header class="section-head-sm">
      <h2 id="queues-title">Choisissez votre file</h2>
      <p class="muted">L'engagement est fixé par la file. Vos Ravs sont <b>réservés</b> pendant la recherche et libérés si vous annulez.</p>
    </header>
    <?php if (!\App\Core\Config::get('app.features.paid_matches')): ?>
      <div class="notice notice-warn"><?= icon('info') ?><p>Les parties avec engagement sont momentanément désactivées en attendant la validation réglementaire.</p></div>
    <?php endif; ?>
    <div class="queue-grid">
      <?php foreach ($queues as $q) { include ROOT . '/resources/views/partials/rank_card.php'; } ?>
    </div>
  </section>

  <section class="section-tight">
    <details class="rules" open>
      <summary><?= icon('flag') ?> Règles du jeu <?= icon('chevron-down', 'chev') ?></summary>
      <div class="rules-body">
        <?php foreach ($rules as $para): $lines = explode("\n", $para, 2); ?>
          <div class="rule"><h3><?= e($lines[0]) ?></h3><?php if (isset($lines[1])): ?><p><?= e($lines[1]) ?></p><?php endif; ?></div>
        <?php endforeach; ?>
      </div>
    </details>
  </section>
<?php endif; ?>
