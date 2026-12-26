<?php
$filters = ['' => 'Tout', 'purchase_credit' => 'Achats', 'withdrawal' => 'Retraits', 'reservation' => 'Réservations', 'reservation_release' => 'Libérations', 'match_entry' => 'Engagements', 'match_reward' => 'Gains', 'match_refund' => 'Remboursements'];
$total = $summary['available'] + $summary['reserved'] + $summary['engaged'];
$wdStatus = ['pending' => 'En attente', 'processing' => 'En cours', 'completed' => 'Payé', 'failed' => 'Échoué', 'cancelled' => 'Annulé'];
?>
<header class="page-head"><div><span class="eyebrow">Portefeuille</span><h1>Mes Coins</h1></div>
  <div class="page-head-actions"><a class="btn btn-gold" href="<?= url('boutique') ?>"><?= icon('plus') ?> Acheter des Coins</a></div></header>

<section class="tiles" aria-label="Soldes">
  <article class="tile tile-main"><span class="tile-label">Disponibles</span><b class="tile-val"><?= icon('coin', 'ic-coin') ?><span data-bind="coins"><?= coins($summary['available']) ?></span></b><span class="muted small">Utilisables librement</span></article>
  <article class="tile"><span class="tile-label">Réservés</span><b class="tile-val"><?= coins($summary['reserved']) ?></b><span class="muted small">Immobilisés pendant une recherche d'adversaire ou un retrait</span></article>
  <article class="tile"><span class="tile-label">Engagés</span><b class="tile-val"><?= coins($summary['engaged']) ?></b><span class="muted small">Affectés à une partie en cours</span></article>
  <article class="tile"><span class="tile-label">Total</span><b class="tile-val"><?= coins($total) ?></b><span class="muted small">Disponibles + réservés + engagés</span></article>
</section>

<?php if ($withdrawEnabled && $wdMethods): ?>
<div class="shop">
  <section class="card buy-card" aria-labelledby="wd-title">
    <form id="wdForm" class="form" novalidate data-rate="<?= $wdRate ?>" data-min="<?= $wdMin ?>" data-max="<?= $wdMax ?>">
      <h2 id="wd-title">Retirer des Coins</h2>
      <div class="presets" role="group" aria-label="Montants rapides">
        <?php foreach ([48000, 95000, 190000, 475000] as $v): if ($v >= $wdMin && $v <= $wdMax): ?><button type="button" class="preset" data-amount="<?= $v ?>"><?= coins($v) ?> <small>Coins</small></button><?php endif; endforeach; ?>
      </div>
      <div class="field"><label for="wdCoins">Ou saisissez librement</label>
        <div class="amount-field"><input id="wdCoins" name="coins" type="number" inputmode="numeric" min="<?= $wdMin ?>" max="<?= $wdMax ?>" step="1" value="48000" required><span class="suffix">Coins</span></div></div>
      <div class="convert" aria-live="polite"><span class="muted">Vous recevrez</span><b><span id="wdOut">2 526</span></b><span class="muted">FCFA</span></div>
      <p class="hint"><?= $wdRate ?> Coins = 1 FCFA, arrondi à l'entier inférieur · de <?= coins($wdMin) ?> à <?= coins($wdMax) ?> Coins par retrait. Les Coins non convertis restent dans votre portefeuille.</p>
      <fieldset class="methods"><legend>Moyen de réception</legend>
        <?php $first = true; foreach ($wdMethods as $key => $m): ?>
          <label class="method"><input type="radio" name="method" value="<?= e($key) ?>" <?= $first ? 'checked' : '' ?>><span class="method-in"><b><?= e($m['label']) ?></b><small><?= e($m['hint']) ?></small></span></label>
        <?php $first = false; endforeach; ?>
      </fieldset>
      <div class="field"><label for="wdMsisdn">Numéro de réception</label>
        <div class="amount-field"><input id="wdMsisdn" name="msisdn" type="tel" inputmode="tel" placeholder="+241XXXXXXXX" autocomplete="tel" required><span class="suffix">Mobile</span></div>
        <p class="hint">Format international gabonais obligatoire (+241…). Les Coins restent réservés jusqu'à confirmation du paiement par le prestataire.</p></div>
      <p class="form-error" id="wdError" role="alert"></p>
      <button class="btn btn-gold btn-lg btn-block" id="wdBtn" type="submit"><?= icon('send') ?> Demander le retrait <span id="wdLabel">100 FCFA</span></button>
    </form>
  </section>

  <aside class="shop-side">
    <section class="card" id="withdrawalsCard">
      <h2 class="h-sm">Mes retraits</h2>
      <?php if (!$withdrawals['rows']): ?><p class="muted small">Aucun retrait pour le moment.</p><?php else: ?>
      <ul class="orders" id="wdList">
        <?php foreach ($withdrawals['rows'] as $w): ?>
        <li><div><b><?= number_format($w['amount_xaf'], 0, ',', ' ') ?> FCFA</b><span class="muted small"><?= fmt_date($w['created_at']) ?> · <?= e($w['method_label']) ?> · <?= e($w['msisdn']) ?></span>
          <?php if ($w['failure_reason']): ?><span class="muted small"><?= e($w['failure_reason']) ?></span><?php endif; ?></div>
          <div class="order-right"><b><?= coins($w['coins']) ?> Coins</b><span class="badge badge-<?= e($w['status']) ?>"><?= $wdStatus[$w['status']] ?? e($w['status']) ?></span></div></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </aside>
</div>
<?php endif; ?>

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

<dialog id="wdDialog" class="dialog" aria-labelledby="wdDlgTitle"><div class="dialog-in" id="wdBody"></div></dialog>
<?php page_script('wallet.js'); ?>
