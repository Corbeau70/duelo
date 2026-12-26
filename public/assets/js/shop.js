/* Boutique : conversion FCFA → Coins, paiement simulation (réussite systématique) ou réel via SasPay. */
(() => {
  'use strict';
  const { api, toast, fmt, esc, icon, refreshMe } = window.Duelo;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const form = $('#buyForm'); if (!form) return;
  const rate = +form.dataset.rate, min = +form.dataset.min, max = +form.dataset.max;
  const amount = $('#amount'), out = $('#coinsOut'), label = $('#payLabel'), err = $('#buyError');
  const msisdnField = $('#msisdnField'), msisdn = $('#msisdn');
  const dlg = $('#payDialog'), body = $('#payBody');

  const value = () => Math.floor(Number(amount.value) || 0);
  const update = () => {
    const v = value();
    out.textContent = fmt(v * rate); label.textContent = fmt(v) + ' FCFA';
    $$('.preset').forEach((p) => p.classList.toggle('is-active', +p.dataset.amount === v));
  };
  amount.addEventListener('input', update);
  $$('.preset').forEach((p) => p.addEventListener('click', () => { amount.value = p.dataset.amount; update(); refreshQuote(); }));
  update();

  const selectedMethod = () => form.elements.method.value || '';
  const providerOf = (key) => {
    const r = form.querySelector(`input[name="method"][value="${CSS.escape(key)}"]`);
    return r ? r.dataset.provider : 'simulation';
  };
  const syncMsisdn = () => { msisdnField.hidden = providerOf(selectedMethod()) !== 'saspay'; };
  $$('input[name="method"]').forEach((r) => r.addEventListener('change', () => { syncMsisdn(); refreshQuote(); }));
  syncMsisdn();

  /* Règle des frais : calculée par le serveur (POST /shop/quote) — le JS ne fait qu'afficher. */
  const feeBase = $('#feeBase'), feeRow = $('#feeRow'), feePct = $('#feePct'), feeVal = $('#feeVal'), feeTotal = $('#feeTotal'), feeCoins = $('#feeCoins');
  let quoteTimer = null;
  const refreshQuote = async () => {
    const v = value();
    if (feeBase) feeBase.textContent = fmt(v) + ' FCFA';
    if (feeTotal) feeTotal.textContent = fmt(v) + ' FCFA';
    if (feeCoins) feeCoins.textContent = fmt(v * rate) + ' Coins';
    if (v < min || v > max || providerOf(selectedMethod()) !== 'saspay') { if (feeRow) feeRow.hidden = true; return; }
    clearTimeout(quoteTimer);
    quoteTimer = setTimeout(async () => {
      try {
        const q = await api('/shop/quote', { method: 'POST', body: { amount_xaf: v, method: selectedMethod() } });
        feePct.textContent = String(q.fee_percent).replace('.', ',') + ' %';
        feeVal.textContent = fmt(q.fee_xaf) + ' FCFA';
        feeTotal.textContent = fmt(q.total_xaf) + ' FCFA';
        feeCoins.textContent = fmt(q.coins) + ' Coins';
        feeRow.hidden = q.fee_xaf <= 0;
      } catch { /* hors bornes : le serveur refuse, on garde l'affichage local */ }
    }, 250);
  };
  amount.addEventListener('input', refreshQuote);
  refreshQuote();

  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const simSteps = ['Commande enregistrée', 'Connexion au prestataire', 'Validation du paiement', 'Confirmation vérifiée par le serveur', 'Crédit des Coins'];
  const saspaySteps = ['Commande enregistrée', 'Connexion à SasPay', 'Validation du paiement sur votre téléphone', 'Confirmation vérifiée par le serveur', 'Crédit des Coins'];
  const stepsHtml = (state, list) => `<ol class="pay-steps">${list.map((s, i) => `<li class="${i < state ? 'is-done' : i === state ? 'is-active' : ''}"><span class="dotx">${i < state ? icon('check') : ''}</span>${esc(s)}</li>`).join('')}</ol>`;

  const paySuccess = (done) => `<div class="pay-success"><div class="big-ic is-ok">${icon('check')}</div>
    <h2 id="payTitle">Paiement confirmé</h2><div class="gain">+ ${fmt(done.coins)} Coins</div>
    <p class="muted">Votre portefeuille a été crédité. Référence <code class="ref">${esc(done.reference)}</code></p>
    <div class="dialog-actions"><a class="btn btn-ghost" href="${window.Duelo.url('portefeuille')}">Voir le portefeuille</a><button class="btn btn-primary" id="payDone" type="button">Continuer</button></div></div>`;

  const payFailure = (msg) => `<div class="pay-success"><div class="big-ic is-bad">${icon('x')}</div><h2 id="payTitle">Paiement non abouti</h2><p class="muted">${esc(msg)}</p>
    <div class="dialog-actions"><button class="btn btn-primary" id="payRetry" type="button">Fermer</button></div></div>`;

  const closeOn = (id) => $(id).addEventListener('click', () => location.reload());

  /* Interroge le serveur (vérification SasPay serveur-à-serveur) jusqu'à clôture de la commande. */
  const pollOrder = async (order, state, list) => {
    for (let i = 0; i < 60; i++) {
      await sleep(4000);
      let o;
      try { o = await api(`/shop/orders/${order.id}/refresh`, { method: 'POST' }); }
      catch { continue; }
      if (state) state.innerHTML = stepsHtml(Math.min(3 + i, 4), list);
      if (o.status === 'confirmed') { state.innerHTML = stepsHtml(5, list); return o; }
      if (o.status === 'failed' || o.status === 'cancelled') throw new Error('Le paiement a été refusé ou annulé.');
    }
    throw new Error('Paiement toujours en attente : il sera crédité dès confirmation du prestataire.');
  };

  form.addEventListener('submit', async (e) => {
    e.preventDefault(); err.textContent = '';
    const v = value(), method = selectedMethod(), provider = providerOf(method);
    if (v < min || v > max) { err.textContent = `Saisissez un montant entre ${fmt(min)} et ${fmt(max)} FCFA.`; amount.focus(); return; }
    if (provider === 'saspay' && !/^\+241\d{7,8}$/.test(msisdn.value.trim())) {
      err.textContent = 'Saisissez un numéro au format international gabonais (+241XXXXXXXX).'; msisdn.focus(); return;
    }
    $('#payBtn').classList.add('is-busy');
    let order;
    try {
      order = await api('/shop/orders', { method: 'POST', body: { amount_xaf: v, method, msisdn: msisdn.value.trim() } });
    } catch (ex) {
      err.textContent = (ex.fields && (ex.fields.amount_xaf || ex.fields.method || ex.fields.msisdn)) || ex.message;
      $('#payBtn').classList.remove('is-busy'); return;
    }

    const list = provider === 'saspay' ? saspaySteps : simSteps;
    const feeLine = order.fee_xaf > 0
      ? `<div class="fee-break"><div class="fee-row"><span>Montant du dépôt</span><b>${fmt(order.amount_xaf)} FCFA</b></div>
         <div class="fee-row"><span>Frais de transaction</span><b>${fmt(order.fee_xaf)} FCFA</b></div>
         <div class="fee-row fee-total"><span>Total à payer</span><b>${fmt(order.total_xaf)} FCFA</b></div>
         <div class="fee-row"><span>Coins crédités</span><b>${fmt(order.coins)} Coins</b></div></div>`
      : `<p><b>${fmt(order.amount_xaf)} FCFA</b> → <b class="pos">${fmt(order.coins)} Coins</b></p>`;
    body.innerHTML = `<h2 id="payTitle">Paiement ${esc(order.method_label)}</h2>
      <p class="muted">${provider === 'saspay' ? 'Paiement réel via SasPay — ' : 'Mode simulation — aucun débit réel. '}Référence <code class="ref">${esc(order.reference)}</code></p>
      ${feeLine}<div id="payState">${stepsHtml(1, list)}</div>`;
    if (!dlg.open) dlg.showModal();
    dlg.addEventListener('cancel', (c) => c.preventDefault(), { once: true });
    const state = $('#payState');

    try {
      if (provider === 'saspay' && order.checkout_url) {
        state.innerHTML = `<p class="muted">Vous allez être redirigé vers la page de paiement sécurisée. Vos Coins seront crédités dès confirmation vérifiée par le serveur.</p>
          <div class="dialog-actions"><a class="btn btn-primary" href="${esc(order.checkout_url)}">Continuer vers le paiement ${icon('arrow-right')}</a></div>`;
        $('#payBtn').classList.remove('is-busy');
        return;
      }
      if (provider === 'saspay') {
        state.innerHTML = stepsHtml(2, list);
        const done = await pollOrder(order, state, list);
        body.innerHTML = paySuccess(done);
        closeOn('#payDone'); refreshMe();
      } else {
        await sleep(700); state.innerHTML = stepsHtml(2, list);
        await sleep(1100); state.innerHTML = stepsHtml(3, list);
        await sleep(500);
        const done = await api(`/shop/orders/${order.id}/simulate`, { method: 'POST' });
        state.innerHTML = stepsHtml(4, list); await sleep(500);
        if (done.status !== 'confirmed') throw new Error('Paiement non confirmé.');
        body.innerHTML = paySuccess(done);
        closeOn('#payDone'); refreshMe();
      }
    } catch (ex) {
      body.innerHTML = payFailure(ex.message);
      closeOn('#payRetry');
    } finally { $('#payBtn').classList.remove('is-busy'); }
  });

  /* Commandes SasPay en attente : vérification régulière (le webhook peut ne pas être encore reçu). */
  const ordersList = $('#ordersList');
  if (ordersList && ordersList.dataset.pendingIds) {
    (async () => {
      const ids = ordersList.dataset.pendingIds.split(',').filter(Boolean);
      for (let i = 0; i < 12; i++) {
        await sleep(15000);
        for (const id of ids) {
          try {
            const o = await api(`/shop/orders/${id}/refresh`, { method: 'POST' });
            if (o.status !== 'pending') { location.reload(); return; }
          } catch { /* réessai au prochain tour */ }
        }
      }
    })();
  }
})();
