/* DUELO — noyau front : API, toasts, formulaires, notifications, temps réel, file d'attente */
(() => {
  'use strict';
  const D = window.DUELO;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const nf = new Intl.NumberFormat('fr-FR');
  const fmt = (n) => nf.format(Math.round(Number(n) || 0));
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icon = (n, c = '') => n === 'coin'
    ? `<img class="ic ${c}" src="${url('assets/img/piece.webp')}?v=${D.v}" alt="" aria-hidden="true" loading="lazy">`
    : `<svg class="ic ${c}" aria-hidden="true" focusable="false"><use href="#i-${n}"/></svg>`;
  const url = (p) => D.base + '/' + String(p).replace(/^\//, '');
  const onMatchPage = () => !!$('#match');

  /* ---------------- API ---------------- */
  class ApiError extends Error {
    constructor(message, status, code, fields) { super(message); this.status = status; this.code = code; this.fields = fields || null; }
  }
  async function api(path, { method = 'GET', body, form } = {}) {
    const opt = { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': D.csrf } };
    if (form) opt.body = form;
    else if (body !== undefined) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
    let res;
    try { res = await fetch(D.api + path, opt); } catch (e) { throw new ApiError('Connexion impossible. Vérifiez votre réseau.', 0, 'network'); }
    let json = null;
    try { json = await res.json(); } catch (e) { /* réponse non JSON */ }
    if (!res.ok || !json || json.ok === false) {
      const er = (json && json.error) || {};
      throw new ApiError(er.message || 'Erreur inattendue (' + res.status + ').', res.status, er.code, er.fields);
    }
    return json.data;
  }

  /* ---------------- Toasts & dialogues ---------------- */
  function toast(type, title, text = '', opts = {}) {
    const box = $('#toasts'); if (!box) return null;
    const ic = { ok: 'check', err: 'x', info: 'info' }[type] || 'info';
    const el = document.createElement('div');
    el.className = 'toast toast-' + type;
    el.setAttribute('role', type === 'err' ? 'alert' : 'status');
    el.innerHTML = `${icon(ic)}<div class="grow"><b>${esc(title)}</b>${text ? `<p>${esc(text)}</p>` : ''}<div class="t-actions"></div></div>`;
    const acts = $('.t-actions', el);
    (opts.actions || []).forEach((a) => {
      const b = document.createElement('button'); b.type = 'button';
      b.className = 'btn btn-sm ' + (a.cls || 'btn-ghost'); b.textContent = a.label;
      b.addEventListener('click', () => { Promise.resolve(a.onClick && a.onClick(el)).finally(() => close()); });
      acts.appendChild(b);
    });
    if (!acts.children.length) acts.remove();
    const close = () => { el.classList.add('is-out'); setTimeout(() => el.remove(), 300); };
    box.appendChild(el);
    if (opts.timeout !== 0) setTimeout(close, opts.timeout || (type === 'err' ? 7000 : 5000));
    return { el, close };
  }

  function confirmDialog({ title, text, ok = 'Confirmer', cancel = 'Annuler', danger = false }) {
    return new Promise((resolve) => {
      const d = document.createElement('dialog'); d.className = 'dialog';
      d.innerHTML = `<div class="dialog-in"><h2>${esc(title)}</h2><p class="muted">${esc(text || '')}</p>
        <div class="dialog-actions"><button class="btn btn-ghost" data-v="0" type="button">${esc(cancel)}</button>
        <button class="btn ${danger ? 'btn-danger' : 'btn-primary'}" data-v="1" type="button">${esc(ok)}</button></div></div>`;
      document.body.appendChild(d);
      d.addEventListener('click', (e) => { const b = e.target.closest('[data-v]'); if (b) { d.close(); resolve(b.dataset.v === '1'); } });
      d.addEventListener('cancel', () => resolve(false));
      d.addEventListener('close', () => setTimeout(() => d.remove(), 50));
      d.showModal();
    });
  }

  /* ---------------- Formulaires data-api ---------------- */
  function clearErrors(f) {
    $$('[data-error-for]', f).forEach((e) => (e.textContent = ''));
    $$('[aria-invalid]', f).forEach((e) => e.removeAttribute('aria-invalid'));
    const fe = $('[data-form-error]', f); if (fe) fe.textContent = '';
  }
  function showFieldErrors(f, err) {
    let shown = false;
    Object.entries(err.fields || {}).forEach(([k, m]) => {
      const p = $(`[data-error-for="${k}"]`, f), i = f.elements[k];
      if (p) { p.textContent = m; shown = true; }
      if (i && i.setAttribute) i.setAttribute('aria-invalid', 'true');
    });
    const fe = $('[data-form-error]', f);
    if (fe && (!shown || !err.fields)) fe.textContent = err.message;
    else if (fe && err.code !== 'validation') fe.textContent = err.message;
    const first = $('[aria-invalid="true"]', f); if (first) first.focus();
  }
  function formBody(f) {
    const o = {};
    Array.from(f.elements).forEach((el) => {
      if (!el.name || el.type === 'submit' || el.type === 'button' || el.type === 'file') return;
      o[el.name] = el.type === 'checkbox' ? el.checked : el.value;
    });
    return o;
  }
  document.addEventListener('submit', async (e) => {
    const f = e.target.closest('form[data-api]'); if (!f) return;
    e.preventDefault(); clearErrors(f);
    const btn = $('[type=submit]', f); btn && btn.classList.add('is-busy');
    try {
      const r = await api(f.dataset.api, { method: f.dataset.method || 'POST', body: formBody(f) });
      if (r && r.csrf) D.csrf = r.csrf;
      const then = f.dataset.then || 'toast';
      if (then === 'register') { if (r.verification_url) sessionStorage.setItem('duelo.verifyUrl', r.verification_url); location.href = f.dataset.redirect || url('/'); return; }
      if (then === 'redirect') { location.href = f.dataset.redirect || url('/'); return; }
      toast('ok', f.dataset.message || 'Enregistré.');
      if (f.hasAttribute('data-reset')) f.reset();
      if (f.hasAttribute('data-reload')) setTimeout(() => location.reload(), 700);
    } catch (err) { showFieldErrors(f, err); }
    finally { btn && btn.classList.remove('is-busy'); }
  });

  document.addEventListener('click', async (e) => {
    const eye = e.target.closest('[data-toggle-pass]');
    if (eye) { const i = $('input', eye.parentElement); i.type = i.type === 'password' ? 'text' : 'password'; eye.setAttribute('aria-label', i.type === 'password' ? 'Afficher le mot de passe' : 'Masquer le mot de passe'); return; }
    const cl = e.target.closest('[data-close]'); if (cl) { cl.closest('dialog').close(); return; }
    const join = e.target.closest('[data-join]'); if (join) { joinQueue(+join.dataset.join, join); return; }
    const af = e.target.closest('[data-add-friend]');
    if (af) {
      af.classList.add('is-busy');
      try { await api('/friends/requests', { method: 'POST', body: { user_id: +af.dataset.addFriend } }); toast('ok', 'Demande envoyée'); af.outerHTML = '<span class="badge badge-pending">Demande envoyée</span>'; }
      catch (err) { toast('err', 'Impossible', err.message); af.classList.remove('is-busy'); }
    }
  });

  /* ---------------- Menus, notifications, déconnexion ---------------- */
  function popover(btnSel, panelSel, onOpen) {
    const b = $(btnSel), p = $(panelSel); if (!b || !p) return;
    const set = (open) => { p.hidden = !open; b.setAttribute('aria-expanded', String(open)); if (open && onOpen) onOpen(); };
    b.addEventListener('click', (e) => { e.stopPropagation(); set(p.hidden); });
    document.addEventListener('click', (e) => { if (!p.hidden && !p.contains(e.target)) set(false); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !p.hidden) { set(false); b.focus(); } });
  }
  async function loadNotifications() {
    const list = $('#notifList'); if (!list) return;
    try {
      const d = await api('/notifications');
      list.innerHTML = d.items.length ? d.items.map((n) => `<a class="notif ${n.unread ? 'is-unread' : ''}" href="${esc(n.link || '#')}">${icon(n.type === 'level_up' ? 'bolt' : n.type === 'purchase' ? 'coin' : 'bell')}<div><b>${esc(n.title)}</b><span>${esc(n.body)}</span></div></a>`).join('')
        : '<p class="muted small pad">Aucune notification pour le moment.</p>';
    } catch (e) { list.innerHTML = '<p class="muted small pad">Impossible de charger les notifications.</p>'; }
  }
  popover('#notifBtn', '#notifPanel', loadNotifications);
  popover('#userBtn', '#userPanel');
  const nr = $('#notifRead');
  nr && nr.addEventListener('click', async () => { try { await api('/notifications/read', { method: 'POST' }); } catch (e) { /* ignoré */ } setBind('notif-badge', 0); loadNotifications(); });
  const lo = $('#logoutBtn');
  lo && lo.addEventListener('click', async () => { try { await api('/auth/logout', { method: 'POST' }); } finally { location.href = url('/'); } });

  /* ---------------- Liaisons de données (solde, niveau…) ---------------- */
  function setBind(name, v) {
    $$(`[data-bind="${name}"]`).forEach((el) => {
      if (name === 'xp-bar') el.style.width = v + '%';
      else if (name.endsWith('badge')) { el.textContent = v > 99 ? '99+' : v; el.hidden = !v; }
      else el.textContent = (name === 'coins' || name.startsWith('xp')) ? fmt(v) : v;
    });
  }
  let me = null;
  async function refreshMe() {
    if (!D.user) return null;
    try {
      me = await api('/auth/me');
      setBind('coins', me.wallet.available); setBind('level', me.user.level);
      setBind('xp-bar', me.user.xp_percent); setBind('xp-into', me.user.xp_into_level); setBind('xp-need', me.user.xp_needed);
      setBind('notif-badge', me.unread_notifications); setBind('social-badge', me.unread_messages + me.pending_requests);
      applyActivity(me.activity);
      return me;
    } catch (e) { return null; }
  }
  let meTimer = null;
  const refreshSoon = () => { clearTimeout(meTimer); meTimer = setTimeout(refreshMe, 250); };

  /* ---------------- Activité : file d'attente et partie en cours ---------------- */
  const Q = { entry: null, offset: 0, tick: null, poll: null, min: false, found: false };
  function goMatch(id) {
    if (Q.found || (onMatchPage() && +$('#match').dataset.matchId === id)) return;
    Q.found = true; stopQueueTimers();
    const ov = $('#queueOverlay');
    if (ov) { ov.hidden = false; ov.classList.remove('is-min'); ov.innerHTML = `<div class="queue-card"><div class="radar"><i></i><i></i><i></i></div><h2>Adversaire trouvé !</h2><p class="muted">Préparation de la partie…</p></div>`; }
    setTimeout(() => { location.href = url('partie/' + id); }, 650);
  }
  function stopQueueTimers() { clearInterval(Q.tick); clearTimeout(Q.poll); Q.tick = Q.poll = null; }
  function hideQueue() { stopQueueTimers(); Q.entry = null; const ov = $('#queueOverlay'); if (ov) { ov.hidden = true; ov.innerHTML = ''; } }
  function showQueue(entry, serverNow) {
    const ov = $('#queueOverlay'); if (!ov || onMatchPage()) return;
    Q.offset = (serverNow || Date.now()) - Date.now();
    const same = Q.entry && Q.entry.id === entry.id; Q.entry = entry;
    if (!same) {
      ov.classList.toggle('is-min', Q.min);
      ov.innerHTML = `<div class="queue-card" role="dialog" aria-modal="${Q.min ? 'false' : 'true'}" aria-labelledby="qTitle">
        <div class="radar"><i></i><i></i><i></i><div class="rank-emblem rk-${esc(entry.queue_name.toLowerCase())}"><span>${esc(entry.queue_name)}</span></div></div>
        <div class="queue-text"><h2 id="qTitle">Recherche d'un adversaire…</h2><p class="muted">Vos Ravs sont <b>réservés</b> : ils ne sont débités qu'au début de la partie.</p></div>
        <div class="queue-time" id="qTime" aria-live="off">00:00</div>
        <div class="queue-facts"><div><small>Jeu</small><b>${esc(entry.game_name)}</b></div><div><small>File</small><b>${esc(entry.queue_name)}</b></div><div><small>Engagé</small><b>${fmt(entry.entry_amount)}</b></div></div>
        <div class="queue-actions"><button class="btn btn-ghost btn-sm" id="qMin" type="button">${icon('minimize')} <span>${Q.min ? 'Agrandir' : 'Réduire'}</span></button><button class="btn btn-danger btn-sm" id="qCancel" type="button">Annuler la recherche</button></div></div>`;
      $('#qCancel').addEventListener('click', cancelQueue);
      $('#qMin').addEventListener('click', () => { Q.min = !Q.min; ov.classList.toggle('is-min', Q.min); $('#qMin span').textContent = Q.min ? 'Agrandir' : 'Réduire'; });
    }
    ov.hidden = false;
    clearInterval(Q.tick);
    const upd = () => { const s = Math.max(0, Math.floor((Date.now() + Q.offset - entry.joined_at_ms) / 1000)); const t = $('#qTime'); if (t) t.textContent = String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); };
    upd(); Q.tick = setInterval(upd, 1000);
    schedulePoll();
  }
  function schedulePoll() { clearTimeout(Q.poll); Q.poll = setTimeout(pollQueue, 3000); }
  async function pollQueue() {
    try { handleQueueState(await api('/queues/current')); } catch (e) { if (e.status === 401) return; schedulePoll(); }
  }
  function handleQueueState(st) {
    if (st.match_id) return goMatch(st.match_id);
    if (st.entry) showQueue(st.entry, st.server_now_ms); else hideQueue();
  }
  async function joinQueue(queueId, btn) {
    if (!D.features.paidMatches) return toast('err', 'Parties désactivées', 'Les parties avec engagement sont désactivées en attendant la validation réglementaire.');
    btn.classList.add('is-busy');
    try { handleQueueState(await api(`/queues/${queueId}/join`, { method: 'POST' })); refreshSoon(); }
    catch (e) { toast('err', 'Impossible de rejoindre la file', e.message); }
    finally { btn.classList.remove('is-busy'); }
  }
  async function cancelQueue() {
    const b = $('#qCancel'); b && b.classList.add('is-busy');
    try { await api('/queues/current', { method: 'DELETE' }); hideQueue(); toast('ok', 'Recherche annulée', 'Vos Ravs ont été libérés.'); refreshSoon(); }
    catch (e) {
      if (e.code === 'already_matched' || e.code === 'no_entry') { pollQueue(); } else toast('err', 'Annulation impossible', e.message);
      b && b.classList.remove('is-busy');
    }
  }
  function applyActivity(a) {
    if (!a || onMatchPage()) return;
    const bar = $('#activityBar');
    if (a.match_id) {
      if (bar) { bar.hidden = false; bar.innerHTML = `${icon('swords')}<span><b>Une partie est en cours.</b> Votre adversaire vous attend.</span><a class="btn btn-primary btn-sm" href="${url('partie/' + a.match_id)}">Reprendre</a>`; }
      return;
    }
    if (bar) bar.hidden = true;
    if (a.entry) showQueue(a.entry, a.server_now_ms); else if (Q.entry && !Q.found) hideQueue();
  }

  /* ---------------- Temps réel : Socket.IO si disponible, sinon polling ---------------- */
  const RT = {
    handlers: {}, connected: false, seen: new Set(),
    on(ev, fn) { (this.handlers[ev] = this.handlers[ev] || []).push(fn); },
    dispatch(ev) {
      if (ev.id) { if (this.seen.has(ev.id)) return; this.seen.add(ev.id); if (this.seen.size > 400) this.seen.delete(this.seen.values().next().value); }
      (this.handlers[ev.event] || []).forEach((fn) => { try { fn(ev.payload || {}); } catch (e) { console.error(e); } });
      (this.handlers['*'] || []).forEach((fn) => { try { fn(ev.event, ev.payload || {}); } catch (e) { console.error(e); } });
    },
  };
  const SOCKET_EVENTS = ['user:status', 'session:restored', 'queue:joined', 'queue:cancelled', 'match:found', 'match:ready', 'game:state', 'game:turn', 'game:finished',
    'game:player_disconnected', 'game:player_reconnected', 'rematch:requested', 'rematch:accepted', 'rematch:rejected', 'rematch:expired', 'rematch:created', 'rematch:cancelled',
    'message:new', 'friend:request', 'friend:accepted', 'invitation:new', 'invitation:rejected', 'wallet:updated', 'level:up', 'notification:new'];
  let lastId = null, pollTimer = null;
  async function pollEvents() {
    try {
      const d = await api('/events' + (lastId === null ? '' : '?after=' + lastId));
      lastId = d.last_id;
      (d.events || []).forEach((ev) => RT.dispatch(ev));
    } catch (e) { if (e.status === 401) return; }
    pollTimer = setTimeout(pollEvents, RT.connected ? 8000 : (onMatchPage() ? 900 : 2000));
  }
  async function connectSocket() {
    if (!D.ws) return;
    try {
      const t = await api('/realtime/token'); if (!t.enabled) return;
      await new Promise((ok, ko) => { const s = document.createElement('script'); s.src = t.url.replace(/\/$/, '') + '/socket.io/socket.io.js'; s.onload = ok; s.onerror = ko; document.head.appendChild(s); setTimeout(ko, 4000); });
      if (!window.io) return;
      let token = t.token;
      const sock = window.io(t.url, { auth: (cb) => cb({ token }), transports: ['websocket', 'polling'], reconnectionDelayMax: 5000 });
      sock.on('connect', () => { RT.connected = true; });
      sock.on('disconnect', () => { RT.connected = false; });
      sock.on('connect_error', async (err) => { RT.connected = false; if (err && err.message === 'unauthorized') { try { token = (await api('/realtime/token')).token; } catch (e) { /* ignoré */ } } });
      SOCKET_EVENTS.forEach((name) => sock.on(name, (msg) => RT.dispatch({ id: msg && msg.id, event: name, payload: (msg && msg.payload) || {} })));
    } catch (e) { /* Node.js absent : le polling suffit */ }
  }

  // Réactions globales
  RT.on('match:found', (p) => goMatch(p.match_id));
  RT.on('wallet:updated', refreshSoon);
  RT.on('notification:new', refreshSoon);
  RT.on('level:up', (p) => toast('ok', 'Niveau ' + p.level + ' atteint !', 'De nouvelles files ont peut-être été débloquées.'));
  RT.on('friend:request', (p) => { toast('info', "Demande d'ami", p.from + ' souhaite vous ajouter.'); refreshSoon(); });
  RT.on('friend:accepted', refreshSoon);
  RT.on('message:new', (p) => { if (window.DUELO_CHAT_OPEN === p.from_id) return; toast('info', p.from, p.preview); refreshSoon(); });
  RT.on('invitation:rejected', (p) => toast('info', 'Invitation', p.reason || 'Invitation refusée.'));
  RT.on('invitation:new', (p) => {
    if (onMatchPage()) return;
    const secs = Math.max(5, Math.round((p.expires_at_ms - Date.now()) / 1000));
    toast('info', p.from + ' vous invite à jouer', `${p.game} · file ${p.queue} · ${fmt(p.amount)} Ravs (niveau ${p.min_level}+)`, {
      timeout: secs * 1000, actions: [
        { label: 'Accepter', cls: 'btn-primary', onClick: async () => { try { const r = await api(`/invitations/${p.invitation_id}/accept`, { method: 'POST' }); goMatch(r.match_id); } catch (e) { toast('err', 'Invitation', e.message); } } },
        { label: 'Refuser', onClick: () => api(`/invitations/${p.invitation_id}/reject`, { method: 'POST' }).catch(() => {}) },
      ],
    });
  });

  window.Duelo = { api, toast, confirm: confirmDialog, RT, D, fmt, esc, icon, url, refreshMe, ApiError, goMatch };

  if (D.user) {
    refreshMe(); pollEvents(); connectSocket();
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { refreshSoon(); } });
  }
})();
