/* Portefeuille : demande de retrait Coins → FCFA (réservation serveur, paiement SasPay vérifié). */
(() => {
  'use strict';
  const { api, fmt, esc, icon, refreshMe } = window.Duelo;
  const $ = (s, r = document) => r.querySelector(s);
  const form = $('#wdForm'); if (!form) return;
  const rate = +form.dataset.rate, min = +form.dataset.min, max = +form.dataset.max;
  const coinsIn = $('#wdCoins'), out = $('#wdOut'), label = $('#wdLabel'), err = $('#wdError'), msisdn = $('#wdMsisdn');
  const dlg = $('#wdDialog'), body = $('#wdBody');

  const value = () => Math.floor(Number(coinsIn.value) || 0);
  const update = () => {
    const v = value();
    out.textContent = fmt(v >= rate ? Math.floor(v / rate) : 0);
    label.textContent = fmt(v >= rate ? Math.floor(v / rate) : 0) + ' FCFA';
    document.querySelectorAll('.preset').forEach((p) => p.classList.toggle('is-active', +p.dataset.amount === v));
  };
  coinsIn.addEventListener('input', update);
  document.querySelectorAll('.preset').forEach((p) => p.addEventListener('click', () => { coinsIn.value = p.dataset.amount; update(); }));
  update();

  form.addEventListener('submit', async (e) => {
    e.preventDefault(); err.textContent = '';
    const v = value(), method = (form.elements.method.value || ''), phone = msisdn.value.replace(/[\s.-]/g, '');
    if (v < min || v > max) { err.textContent = `Saisissez un montant entre ${fmt(min)} et ${fmt(max)} Coins.`; coinsIn.focus(); return; }
    if (v % rate !== 0) { err.textContent = `Le montant doit être un multiple de ${rate} Coins (${rate} Coins = 1 FCFA).`; coinsIn.focus(); return; }
    if (!/^\+?\d{8,15}$/.test(phone)) { err.textContent = 'Saisissez un numéro de téléphone valide.'; msisdn.focus(); return; }
    $('#wdBtn').classList.add('is-busy');
    let wd;
    try {
      wd = await api('/shop/withdrawals', { method: 'POST', body: { coins: v, method, msisdn: phone } });
    } catch (ex) {
      err.textContent = (ex.fields && (ex.fields.coins || ex.fields.method || ex.fields.msisdn)) || ex.message;
      $('#wdBtn').classList.remove('is-busy'); return;
    }
    const confirmed = wd.status === 'completed';
    body.innerHTML = `<div class="pay-success"><div class="big-ic ${confirmed ? 'is-ok' : ''}">${confirmed ? icon('check') : icon('clock')}</div>
      <h2 id="wdDlgTitle">${confirmed ? 'Retrait payé' : 'Retrait enregistré'}</h2>
      <div class="gain">− ${fmt(wd.coins)} Coins</div>
      <p>${fmt(wd.amount_xaf)} FCFA vers ${esc(wd.msisdn)} (${esc(wd.method_label)}).</p>
      <p class="muted">${confirmed ? 'Le paiement a été confirmé.' : 'Les Coins restent réservés jusqu\'à confirmation du paiement par le prestataire. Vous pourrez suivre l\'état du retrait ici.'}</p>
      <div class="dialog-actions"><button class="btn btn-primary" id="wdDone" type="button">Terminer</button></div></div>`;
    if (!dlg.open) dlg.showModal();
    dlg.addEventListener('cancel', (c) => c.preventDefault(), { once: true });
    $('#wdDone').addEventListener('click', () => location.reload());
    refreshMe();
  });
})();
