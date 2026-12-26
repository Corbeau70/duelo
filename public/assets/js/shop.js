/* Boutique : conversion FCFA → Coins et parcours de paiement SIMULÉ (réussite systématique) */
(() => {
  'use strict';
  const { api, toast, fmt, esc, icon, refreshMe } = window.Duelo;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const form = $('#buyForm'); if (!form) return;
  const rate = +form.dataset.rate, min = +form.dataset.min, max = +form.dataset.max;
  const amount = $('#amount'), out = $('#coinsOut'), label = $('#payLabel'), err = $('#buyError');
  const dlg = $('#payDialog'), body = $('#payBody');

  const value = () => Math.floor(Number(amount.value) || 0);
  const update = () => {
    const v = value();
    out.textContent = fmt(v * rate); label.textContent = fmt(v) + ' FCFA';
    $$('.preset').forEach((p) => p.classList.toggle('is-active', +p.dataset.amount === v));
  };
  amount.addEventListener('input', update);
  $$('.preset').forEach((p) => p.addEventListener('click', () => { amount.value = p.dataset.amount; update(); }));
  update();

  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const steps = ['Commande enregistrée', 'Connexion au prestataire', 'Validation du paiement', 'Confirmation vérifiée par le serveur', 'Crédit des Ravs'];
  const stepsHtml = (state) => `<ol class="pay-steps">${steps.map((s, i) => `<li class="${i < state ? 'is-done' : i === state ? 'is-active' : ''}"><span class="dotx">${i < state ? icon('check') : ''}</span>${esc(s)}</li>`).join('')}</ol>`;

  form.addEventListener('submit', async (e) => {
    e.preventDefault(); err.textContent = '';
    const v = value(), method = (form.elements.method.value || '');
    if (v < min || v > max) { err.textContent = `Saisissez un montant entre ${fmt(min)} et ${fmt(max)} FCFA.`; amount.focus(); return; }
    $('#payBtn').classList.add('is-busy');
    let order;
    try { order = await api('/shop/orders', { method: 'POST', body: { amount_xaf: v, method } }); }
    catch (ex) { err.textContent = (ex.fields && (ex.fields.amount_xaf || ex.fields.method)) || ex.message; $('#payBtn').classList.remove('is-busy'); return; }

    body.innerHTML = `<h2 id="payTitle">Paiement ${esc(order.method_label)}</h2>
      <p class="muted">Mode simulation — aucun débit réel. Référence <code class="ref">${esc(order.reference)}</code></p>
      <p><b>${fmt(order.amount_xaf)} FCFA</b> → <b class="pos">${fmt(order.coins)} Ravs</b></p><div id="payState">${stepsHtml(1)}</div>`;
    if (!dlg.open) dlg.showModal();
    dlg.addEventListener('cancel', (c) => c.preventDefault(), { once: true });   // pas de fermeture pendant le traitement
    const state = $('#payState');
    try {
      await sleep(700); state.innerHTML = stepsHtml(2);
      await sleep(1100); state.innerHTML = stepsHtml(3);
      await sleep(500);
      const done = await api(`/shop/orders/${order.id}/simulate`, { method: 'POST' });   // confirmation signée traitée côté serveur
      state.innerHTML = stepsHtml(4); await sleep(500);
      if (done.status !== 'confirmed') throw new Error('Paiement non confirmé.');
      body.innerHTML = `<div class="pay-success"><div class="big-ic is-ok">${icon('check')}</div>
        <h2 id="payTitle">Paiement confirmé</h2><div class="gain">+ ${fmt(done.coins)} Ravs</div>
        <p class="muted">Votre portefeuille a été crédité. Référence <code class="ref">${esc(done.reference)}</code></p>
        <div class="dialog-actions"><a class="btn btn-ghost" href="${window.Duelo.url('portefeuille')}">Voir le portefeuille</a><button class="btn btn-primary" id="payDone" type="button">Continuer</button></div></div>`;
      $('#payDone').addEventListener('click', () => location.reload());
      refreshMe();
    } catch (ex) {
      body.innerHTML = `<div class="pay-success"><div class="big-ic is-bad">${icon('x')}</div><h2 id="payTitle">Paiement non abouti</h2><p class="muted">${esc(ex.message)}</p>
        <div class="dialog-actions"><button class="btn btn-primary" id="payRetry" type="button">Fermer</button></div></div>`;
      $('#payRetry').addEventListener('click', () => location.reload());
    } finally { $('#payBtn').classList.remove('is-busy'); }
  });
})();
