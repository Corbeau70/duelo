<?php page_script('shop.js'); ?>
<header class="page-head"><div><span class="eyebrow">Boutique</span><h1>Acheter des Coins</h1></div>
  <div class="page-head-actions"><span class="chip chip-static"><?= icon('coin', 'ic-coin') ?> <b data-bind="coins"><?= coins($wallet['available']) ?></b> Coins</span></div></header>

<div class="notice notice-info"><?= icon('info') ?>
  <p><?php if ($saspayReady): ?><strong>Paiement réel via SasPay.</strong> Vos Coins sont crédités uniquement après confirmation vérifiée côté serveur. <?php endif; ?>Les moyens marqués <em>simulation</em> ne débitent rien : ils suivent le même circuit complet — commande, confirmation signée du prestataire, crédit idempotent.</p></div>

<?php if (!$enabled): ?><div class="notice notice-warn"><?= icon('lock') ?><p>Les achats sont momentanément désactivés en attendant la validation réglementaire.</p></div><?php endif; ?>

<div class="shop">
  <section class="card buy-card" aria-labelledby="buy-title">
    <form id="buyForm" class="form" novalidate data-rate="<?= $rate ?>" data-min="<?= $min ?>" data-max="<?= $max ?>">
      <h2 id="buy-title">Montant à convertir</h2>
      <div class="presets" role="group" aria-label="Montants rapides">
        <?php foreach ([500, 1000, 2500, 5000] as $v): ?><button type="button" class="preset" data-amount="<?= $v ?>"><?= number_format($v, 0, ',', ' ') ?> <small>FCFA</small></button><?php endforeach; ?>
      </div>
      <div class="field"><label for="amount">Ou saisissez librement</label>
        <div class="amount-field"><input id="amount" name="amount" type="number" inputmode="numeric" min="<?= $min ?>" max="<?= $max ?>" step="1" value="1000" required><span class="suffix">FCFA</span></div></div>
      <div class="convert" aria-live="polite"><span class="muted">Vous recevrez</span><b><?= icon('coin', 'ic-coin') ?><span id="coinsOut">17 000</span></b><span class="muted">Coins</span></div>
      <div class="fee-break" id="feeBreak" aria-live="polite">
        <div class="fee-row"><span>Montant du dépôt</span><b id="feeBase">1 000 FCFA</b></div>
        <div class="fee-row" id="feeRow" hidden><span>Frais de transaction (<span id="feePct">3,5 %</span>)</span><b id="feeVal">35 FCFA</b></div>
        <div class="fee-row fee-total"><span>Total à payer</span><b id="feeTotal">1 000 FCFA</b></div>
        <div class="fee-row"><span>Coins crédités</span><b id="feeCoins">17 000 Coins</b></div>
      </div>
      <p class="hint">1 FCFA = <?= $rate ?> Coins · de <?= number_format($min, 0, ',', ' ') ?> à <?= number_format($max, 0, ',', ' ') ?> FCFA par commande. Les Coins sont calculés sur le montant du dépôt, hors frais.</p>
      <fieldset class="methods"><legend>Moyen de paiement</legend>
        <?php $first = true; foreach ($methods as $key => $m): ?>
          <label class="method"><input type="radio" name="method" value="<?= e($key) ?>" data-provider="<?= e($m['provider'] ?? 'simulation') ?>" <?= $first ? 'checked' : '' ?>><span class="method-in"><b><?= e($m['label']) ?></b><small><?= e($m['hint']) ?></small></span></label>
        <?php $first = false; endforeach; ?>
      </fieldset>
      <div class="field" id="msisdnField" hidden><label for="msisdn">Numéro de téléphone mobile</label>
        <div class="amount-field"><input id="msisdn" name="msisdn" type="tel" inputmode="tel" placeholder="+241XXXXXXXX" autocomplete="tel"><span class="suffix">Mobile</span></div>
        <p class="hint">Format international gabonais obligatoire (+241…). Le paiement vous sera envoyé sur ce numéro.</p></div>
      <p class="form-error" id="buyError" role="alert"></p>
      <button class="btn btn-gold btn-lg btn-block" id="payBtn" type="submit" <?= $enabled ? '' : 'disabled' ?>>Payer <span id="payLabel">1 000 FCFA</span></button>
    </form>
  </section>

  <aside class="shop-side">
    <section class="card">
      <h2 class="h-sm">Engagement par file</h2>
      <table class="mini-table"><thead><tr><th>File</th><th>Niveau</th><th>Coins</th><th>≈ FCFA</th></tr></thead><tbody>
        <?php foreach ($queues as $q): ?><tr><td><span class="rank-pill <?= rank_class($q['name']) ?>"><?= e($q['name']) ?></span></td><td><?= $q['min_level'] ?></td><td><?= coins($q['entry_amount']) ?></td><td><?= number_format($q['entry_amount'] / $rate, 0, ',', ' ') ?></td></tr><?php endforeach; ?>
      </tbody></table>
    </section>
    <section class="card" id="ordersCard">
      <h2 class="h-sm">Mes achats</h2>
      <?php if (!$orders['rows']): ?><p class="muted small">Aucun achat pour le moment.</p><?php else: ?>
      <ul class="orders" id="ordersList" data-pending-ids="<?= e(implode(',', array_map(fn($o) => $o['provider'] === 'saspay' && $o['status'] === 'pending' ? $o['id'] : '', $orders['rows']))) ?>">
        <?php foreach ($orders['rows'] as $o): ?>
        <li><div><b><?= coins($o['coins']) ?> Coins</b><span class="muted small"><?= fmt_date($o['created_at']) ?> · <?= e($o['method_label']) ?></span><code class="ref"><?= e($o['reference']) ?></code></div>
          <div class="order-right"><b><?= number_format($o['amount_xaf'], 0, ',', ' ') ?> FCFA</b><span class="badge badge-<?= e($o['status']) ?>"><?= ['pending' => 'En attente', 'confirmed' => 'Confirmé', 'failed' => 'Échoué', 'cancelled' => 'Annulé', 'refunded' => 'Remboursé'][$o['status']] ?? e($o['status']) ?></span></div></li>
        <?php endforeach; ?>
      </ul>
      <?php $page = $orders['page']; $pages = $orders['pages']; $path = url('boutique'); $query = []; include ROOT . '/resources/views/partials/pager.php'; ?>
      <?php endif; ?>
    </section>
  </aside>
</div>

<dialog id="payDialog" class="dialog" aria-labelledby="payTitle"><div class="dialog-in" id="payBody"></div></dialog>
