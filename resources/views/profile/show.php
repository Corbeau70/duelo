<?php
$pr = $profile['progress']; $st = $profile['stats'];
?>
<header class="profile-hero">
  <div class="profile-id">
    <?= avatar(['username' => $profile['username'], 'avatar' => $profile['avatar']], 'xl') ?>
    <div>
      <span class="eyebrow"><?= $isMe ? 'Mon profil' : 'Profil joueur' ?></span>
      <h1><?= e($profile['username']) ?></h1>
      <p class="muted small">Identifiant #<?= (int) $profile['id'] ?> · Membre depuis le <?= fmt_date($profile['member_since'], 'd/m/Y') ?></p>
    </div>
  </div>
  <div class="profile-level">
    <div class="level-big"><span class="level-num"><?= $pr['level'] ?></span><span class="level-lbl">Niveau</span></div>
    <div class="grow">
      <div class="xpbar xpbar-lg"><i style="width:<?= $pr['percent'] ?>%"></i></div>
      <p class="muted small"><b><?= coins($pr['total_xp']) ?></b> XP au total · <?= $pr['xp_into_level'] ?> / <?= $pr['xp_needed'] ?> avant le niveau <?= $pr['level'] + 1 ?></p>
    </div>
  </div>
  <div class="profile-actions">
    <?php if ($isMe): ?>
      <span class="chip chip-static"><?= icon('coin', 'ic-coin') ?> <b><?= coins($wallet['available']) ?></b> Ravs</span>
      <a class="btn btn-ghost btn-sm" href="<?= url('parametres') ?>"><?= icon('sliders') ?> Modifier</a>
    <?php elseif ($relation === 'none'): ?>
      <button class="btn btn-primary btn-sm" type="button" data-add-friend="<?= (int) $profile['id'] ?>"><?= icon('plus') ?> Ajouter en ami</button>
    <?php elseif ($relation === 'sent'): ?><span class="badge badge-pending">Demande envoyée</span>
    <?php elseif ($relation === 'received'): ?><a class="btn btn-primary btn-sm" href="<?= url('social') ?>#demandes">Répondre à la demande</a>
    <?php else: ?><a class="btn btn-ghost btn-sm" href="<?= url('social') ?>"><?= icon('chat') ?> Messagerie</a><?php endif; ?>
  </div>
</header>

<section class="tiles tiles-5" aria-label="Statistiques générales">
  <article class="tile"><span class="tile-label">Parties</span><b class="tile-val"><?= $st['played'] ?></b></article>
  <article class="tile"><span class="tile-label">Victoires</span><b class="tile-val pos"><?= $st['wins'] ?></b></article>
  <article class="tile"><span class="tile-label">Défaites</span><b class="tile-val neg"><?= $st['losses'] ?></b></article>
  <article class="tile"><span class="tile-label">Matchs nuls</span><b class="tile-val"><?= $st['draws'] ?></b></article>
  <article class="tile tile-main"><span class="tile-label">Taux de victoire</span><b class="tile-val"><?= $st['win_rate'] ?> %</b></article>
</section>

<section class="section-tight">
  <h2 class="h-sm">Statistiques par jeu</h2>
  <div class="pergame">
    <?php foreach ($profile['per_game'] as $g): ?>
    <article class="card pg-card">
      <div class="pg-art"><?= game_art($g['slug']) ?></div>
      <div class="pg-body"><h3><?= e($g['name']) ?></h3>
        <dl class="pg-stats"><div><dt>Parties</dt><dd><?= $g['played'] ?></dd></div><div><dt>Victoires</dt><dd class="pos"><?= $g['wins'] ?></dd></div><div><dt>Défaites</dt><dd class="neg"><?= $g['losses'] ?></dd></div><div><dt>Nuls</dt><dd><?= $g['draws'] ?></dd></div><div><dt>Taux</dt><dd><?= $g['win_rate'] ?> %</dd></div></dl>
        <div class="winbar" aria-hidden="true"><i style="width:<?= $g['win_rate'] ?>%"></i></div></div>
    </article>
    <?php endforeach; ?>
  </div>
</section>

<section class="card">
  <h2 class="h-sm">Historique des parties</h2>
  <?php if (!$history['rows']): ?><p class="empty"><?= icon('swords') ?> Aucune partie terminée pour le moment.</p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Date</th><th>Jeu</th><th>Adversaire</th><th>Résultat</th><th>File</th><th class="num">Engagés</th><th class="num">Gagnés</th><th class="num">XP</th></tr></thead>
    <tbody>
    <?php foreach ($history['rows'] as $h): $res = $h['result']; ?>
      <tr>
        <td data-label="Date"><?= fmt_date($h['finished_at']) ?></td>
        <td data-label="Jeu"><?= e($h['game_name']) ?></td>
        <td data-label="Adversaire"><?php if ($h['opponent_id'] && $h['opponent_status'] !== 'deleted'): ?><a class="link-user" href="<?= url('joueur/' . (int) $h['opponent_id']) ?>"><?= e($h['opponent_name']) ?></a><?php else: ?><span class="muted"><?= e($h['opponent_name'] ?? '—') ?></span><?php endif; ?></td>
        <td data-label="Résultat"><span class="badge badge-<?= $res === 'win' ? 'win' : ($res === 'draw' ? 'draw' : 'loss') ?>"><?= $res === 'win' ? 'Victoire' : ($res === 'draw' ? 'Nul' : 'Défaite') ?></span><?php if ($h['end_reason'] && $h['end_reason'] !== 'normal'): ?> <span class="muted small">(<?= ['timeout' => 'temps écoulé', 'disconnect' => 'déconnexion', 'abandon' => 'abandon'][$h['end_reason']] ?? '' ?>)</span><?php endif; ?></td>
        <td data-label="File"><span class="rank-pill <?= rank_class($h['queue_name']) ?>"><?= e($h['queue_name']) ?></span></td>
        <td data-label="Engagés" class="num"><?= coins($h['entry_amount']) ?></td>
        <td data-label="Gagnés" class="num <?= $h['reward_amount'] > 0 ? 'pos' : '' ?>"><?= coins($h['reward_amount']) ?></td>
        <td data-label="XP" class="num">+<?= (int) $h['xp_earned'] ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php $page = $history['page']; $pages = $history['pages']; $path = url($isMe ? 'profil' : 'joueur/' . (int) $profile['id']); $query = []; include ROOT . '/resources/views/partials/pager.php'; ?>
  <?php endif; ?>
</section>
<?php if (!$isMe): ?><?php page_script('social.js'); ?><?php endif; ?>
