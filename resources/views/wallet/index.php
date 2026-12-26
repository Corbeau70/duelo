<?php
$filters = ['' => 'Tout', 'purchase_credit' => 'Achats', 'reservation' => 'Réservations', 'reservation_release' => 'Libérations', 'match_entry' => 'Engagements', 'match_reward' => 'Gains', 'match_refund' => 'Remboursements'];
$total = $summary['available'] + $summary['reserved'] + $summary['engaged'];
?>
<header class="page-head"><div><span class="eyebrow">Portefeuille</span><h1>Mes Ravs</h1></div>
  <div class="page-head-actions"><a class="btn btn-gold" href="<?= url('boutique') ?>"><?= icon('plus') ?> Acheter des Ravs</a></div></header>

<section class="tiles" aria-label="Soldes">
  <article class="tile tile-main"><span class="tile-label">Disponibles</span><b class="tile-val"><?= icon('coin', 'ic-coin') ?><span data-bind="coins"><?= coins($summary['available']) ?></span></b><span class="muted small">Utilisables librement</span></article>
  <article class="tile"><span class="tile-label">Réservés</span><b class="tile-val"><?= coins($summary['reserved']) ?></b><span class="muted small">Immobilisés pendant une recherche d'adversaire</span></article>
  <article class="tile"><span class="tile-label">Engagés</span><b class="tile-val"><?= coins($summary['engaged']) ?></b><span class="muted small">Affectés à une partie en cours</span></article>
  <article class="tile"><span class="tile-label">Total</span><b class="tile-val"><?= coins($total) ?></b><span class="muted small">Disponibles + réservés + engagés</span></article>
</section>

<section class="card">
  <div class="card-head"><h2 class="h-sm">Historique des opérations</h2>
    <div class="filters" role="group" aria-label="Filtrer par type">
      <?php foreach ($filters as $k => $label): ?><a class="filter <?= $type === $k ? 'is-active' : '' ?>" href="<?= url('portefeuille') . ($k ? '?type=' . $k : '') ?>"><?= e($label) ?></a><?php endforeach; ?>
    </div>
  </div>
  <?php if (!$tx['rows']): ?><p class="empty"><?= icon('wallet') ?> Aucune opération.</p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Date</th><th>Opération</th><th class="num">Montant</th><th>Statut</th><th>Référence</th></tr></thead>
    <tbody>
    <?php foreach ($tx['rows'] as $t): $sg = tx_sign($t['type']); ?>
      <tr>
        <td data-label="Date"><?= fmt_date($t['created_at']) ?></td>
        <td data-label="Opération"><?= e(tx_label($t['type'])) ?><?php if ($t['match_id']): ?> <span class="muted small">· partie #<?= (int) $t['match_id'] ?></span><?php endif; ?></td>
        <td data-label="Montant" class="num <?= $sg > 0 ? 'pos' : ($sg < 0 ? 'neg' : 'neu') ?>"><?= $sg > 0 ? '+' : ($sg < 0 ? '−' : '→ ') ?><?= coins($t['amount']) ?></td>
        <td data-label="Statut"><span class="badge badge-confirmed">Terminée</span></td>
        <td data-label="Référence"><code class="ref"><?= e($t['reference']) ?></code></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php $page = $tx['page']; $pages = $tx['pages']; $path = url('portefeuille'); $query = ['type' => $type]; include ROOT . '/resources/views/partials/pager.php'; ?>
  <?php endif; ?>
</section>
