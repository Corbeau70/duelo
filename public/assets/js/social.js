/* Social : amis, demandes, recherche, messagerie, invitations à jouer */
(() => {
  'use strict';
  const { api, toast, RT, esc, icon, fmt, url } = window.Duelo;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const root = $('#social'); if (!root) return;
  let friends = [], requests = [], active = null, searchT = null, shownInv = new Set();

  const avatar = (u, cls = '') => u.avatar_url
    ? `<span class="avatar ${cls}"><img src="${esc(u.avatar_url)}" alt=""></span>`
    : `<span class="avatar ${cls}" style="--h:${u.hue}" aria-hidden="true"><b>${esc(u.username.slice(0, 2).toUpperCase())}</b></span>`;
  const STATUS = { online: 'En ligne', offline: 'Hors ligne', waiting: "En attente d'une partie", in_game: 'En partie' };
  const person = (u) => `<span class="avatar-wrap">${avatar(u)}<i class="status-dot st-${u.status || 'offline'}" title="${STATUS[u.status] || ''}"></i></span>`;

  /* ---- onglets ---- */
  function tab(name) {
    $$('.tab', root).forEach((t) => { const on = t.dataset.tab === name; t.classList.toggle('is-active', on); t.setAttribute('aria-selected', String(on)); });
    ['friends', 'requests', 'search'].forEach((n) => ($('#panel-' + n).hidden = n !== name));
    if (name === 'search') $('#friendSearch').focus();
  }
  $$('.tab', root).forEach((t) => t.addEventListener('click', () => tab(t.dataset.tab)));
  if (location.hash === '#demandes') tab('requests');

  /* ---- amis & demandes ---- */
  async function load() {
    try {
      const d = await api('/friends');
      friends = d.friends; requests = d.requests;
      renderFriends(); renderRequests();
      d.invitations.forEach((i) => { if (shownInv.has(i.invitation_id)) return; shownInv.add(i.invitation_id); window.Duelo.RT.dispatch({ event: 'invitation:new', payload: i }); });
    } catch (e) { $('#friendList').innerHTML = `<li class="muted pad">${esc(e.message)}</li>`; }
  }
  function renderFriends() {
    const ul = $('#friendList');
    if (!friends.length) { ul.innerHTML = '<li class="empty">Aucun ami pour le moment. Utilisez l\'onglet « Rechercher ».</li>'; return; }
    ul.innerHTML = friends.map((f) => `<li class="person ${active && active.id === f.id ? 'is-active' : ''}" data-id="${f.id}" tabindex="0" role="button" aria-label="Ouvrir la conversation avec ${esc(f.username)}">
      ${person(f)}<div class="meta"><span class="name">${esc(f.username)}</span><span class="sub">Niv. ${f.level} · ${STATUS[f.status]}</span></div>
      ${f.unread ? `<b class="count">${f.unread}</b>` : ''}</li>`).join('');
  }
  function renderRequests() {
    const c = $('#reqCount'); c.textContent = requests.length; c.hidden = !requests.length;
    const ul = $('#reqList');
    ul.innerHTML = requests.length ? requests.map((r) => `<li class="person" data-req="${r.request_id}">${avatar(r)}<div class="meta"><a class="name link-user" href="${url('joueur/' + r.id)}">${esc(r.username)}</a><span class="sub">Niveau ${r.level}</span></div>
      <div class="acts"><button class="btn btn-primary btn-sm" data-act="accept" type="button" aria-label="Accepter">${icon('check')}</button><button class="btn btn-ghost btn-sm" data-act="reject" type="button" aria-label="Refuser">${icon('x')}</button></div></li>`).join('')
      : '<li class="empty">Aucune demande en attente.</li>';
  }
  $('#friendList').addEventListener('click', (e) => { const li = e.target.closest('.person'); if (li) open(+li.dataset.id); });
  $('#friendList').addEventListener('keydown', (e) => { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.person')) { e.preventDefault(); open(+e.target.dataset.id); } });
  $('#reqList').addEventListener('click', async (e) => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const id = b.closest('[data-req]').dataset.req;
    try { await api(`/friends/requests/${id}/${b.dataset.act}`, { method: 'POST' }); toast('ok', b.dataset.act === 'accept' ? 'Ami ajouté' : 'Demande refusée'); load(); window.Duelo.refreshMe(); }
    catch (ex) { toast('err', 'Erreur', ex.message); }
  });

  /* ---- recherche ---- */
  $('#friendSearch').addEventListener('input', (e) => {
    clearTimeout(searchT);
    const q = e.target.value.trim(), ul = $('#searchList');
    if (q.length < 2) { ul.innerHTML = '<li class="muted small pad">Saisissez au moins 2 caractères.</li>'; return; }
    searchT = setTimeout(async () => {
      try {
        const rows = await api('/friends/search?q=' + encodeURIComponent(q));
        ul.innerHTML = rows.length ? rows.map((u) => `<li class="person" data-uid="${u.id}">${avatar(u)}<div class="meta"><a class="name link-user" href="${url('joueur/' + u.id)}">${esc(u.username)}</a><span class="sub">Niveau ${u.level}</span></div>
          <div class="acts">${{ none: `<button class="btn btn-primary btn-sm" data-add="1" type="button">${icon('plus')} Ajouter</button>`, sent: '<span class="badge badge-pending">Envoyée</span>', received: `<button class="btn btn-primary btn-sm" data-add="1" type="button">Accepter</button>`, friend: '<span class="badge badge-confirmed">Ami</span>' }[u.relation]}</div></li>`).join('')
          : '<li class="empty">Aucun joueur trouvé.</li>';
      } catch (ex) { ul.innerHTML = `<li class="muted pad">${esc(ex.message)}</li>`; }
    }, 300);
  });
  $('#searchList').addEventListener('click', async (e) => {
    const b = e.target.closest('[data-add]'); if (!b) return;
    b.classList.add('is-busy');
    try {
      const r = await api('/friends/requests', { method: 'POST', body: { user_id: +b.closest('[data-uid]').dataset.uid } });
      b.parentElement.innerHTML = r.status === 'accepted' ? '<span class="badge badge-confirmed">Ami</span>' : '<span class="badge badge-pending">Envoyée</span>';
      if (r.status === 'accepted') load();
    } catch (ex) { toast('err', 'Impossible', ex.message); b.classList.remove('is-busy'); }
  });

  /* ---- messagerie ---- */
  const hhmm = (ms) => new Date(ms).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Libreville' });
  const msgHtml = (m) => `<div class="msg ${m.mine ? 'mine' : ''}"><span>${esc(m.content)}</span><time>${hhmm(m.created_at_ms)}</time></div>`;
  async function open(id) {
    active = friends.find((f) => f.id === id); if (!active) return;
    window.DUELO_CHAT_OPEN = id; active.unread = 0;
    root.classList.add('in-chat'); $('#chatEmpty').hidden = true; $('#chatPane').hidden = false;
    $('#chatWho').innerHTML = `${person(active)}<div><b><a class="link-user" href="${url('joueur/' + id)}">${esc(active.username)}</a></b><div class="muted small">Niv. ${active.level} · ${STATUS[active.status]}</div></div>`;
    renderFriends(); await loadMsgs(); $('#msgInput').focus({ preventScroll: true });
  }
  async function loadMsgs() {
    if (!active) return;
    try {
      const rows = await api('/messages/' + active.id);
      const box = $('#msgs'); box.innerHTML = rows.length ? rows.map(msgHtml).join('') : '<p class="msg-empty">Dites bonjour à ' + esc(active.username) + ' 👋</p>';
      box.scrollTop = box.scrollHeight; window.Duelo.refreshMe();
    } catch (e) { toast('err', 'Messagerie', e.message); }
  }
  $('#chatBack').addEventListener('click', () => { root.classList.remove('in-chat'); active = null; window.DUELO_CHAT_OPEN = null; $('#chatPane').hidden = true; $('#chatEmpty').hidden = false; renderFriends(); });
  $('#composer').addEventListener('submit', async (e) => {
    e.preventDefault(); if (!active) return;
    const input = $('#msgInput'), text = input.value.trim(); if (!text) return;
    input.value = '';
    try {
      const m = await api('/messages', { method: 'POST', body: { receiver_id: active.id, content: text } });
      const box = $('#msgs'); const empty = $('.msg-empty', box); if (empty) empty.remove();
      box.insertAdjacentHTML('beforeend', msgHtml(m)); box.scrollTop = box.scrollHeight;
    } catch (ex) { input.value = text; toast('err', 'Message non envoyé', ex.message); }
  });
  RT.on('message:new', (p) => { if (active && active.id === p.from_id) loadMsgs(); else load(); });
  RT.on('friend:request', load); RT.on('friend:accepted', load);

  /* ---- invitations : étape 1 (jeu) puis étape 2 (file) ---- */
  const dlg = $('#inviteDialog');
  const gamesBox = $('#inviteGames'), queuesBox = $('#inviteQueues'), backBtn = $('#inviteBack');
  const games = JSON.parse(root.dataset.games || '[]');
  let pickedGame = null;

  const gameCard = (g) => `<button class="invite-game${g.illustration ? ' has-img' : ''}" type="button" role="option" data-game="${g.id}" aria-label="Inviter à ${esc(g.name)}">
    <span class="invite-game-art" aria-hidden="true">${g.illustration ? `<img src="${esc(g.illustration)}" alt="">` : g.art}</span>
    <span class="invite-game-body"><b>${esc(g.name)}</b><small class="muted">${esc(g.description)}</small>
    <span class="invite-game-meta">${g.queues.length ? g.queues.length + (g.queues.length > 1 ? ' files disponibles' : ' file disponible') : 'Aucune file'}</span></span>
    <span class="invite-game-cta" aria-hidden="true">${icon('arrow-right')}</span></button>`;

  const queueBtn = (q) => `<button class="invite-q" type="button" data-q="${q.id}" ${q.locked || !q.affordable ? 'disabled' : ''}>
      <span class="rank-pill rk-${q.name.toLowerCase()}">${esc(q.name)}</span><span class="grow"><b>File ${esc(q.name)}</b><small class="muted">Niveau ${q.min_level} · ${fmt(q.entry_amount)} Coins</small></span>
      <small class="muted">${q.locked ? 'Verrouillée' : !q.affordable ? 'Solde insuffisant' : 'Inviter'}</small></button>`;

  function showGameStep() {
    pickedGame = null;
    gamesBox.innerHTML = games.map(gameCard).join('') || '<p class="muted pad">Aucun jeu disponible pour le moment.</p>';
    gamesBox.hidden = false; queuesBox.hidden = true; backBtn.hidden = true;
    $('#invSub').textContent = `Inviter ${active.username} — choisissez le jeu de la confrontation.`;
  }

  function showQueueStep(g) {
    pickedGame = g;
    gamesBox.hidden = true; queuesBox.hidden = false; backBtn.hidden = false;
    $('#invSub').textContent = `Inviter ${active.username} à ${g.name} — les deux joueurs doivent remplir les conditions de la file.`;
    queuesBox.innerHTML = g.queues.map(queueBtn).join('') || '<p class="muted pad">Aucune file disponible pour ce jeu.</p>';
  }

  $('#inviteBtn').addEventListener('click', () => {
    if (!active) return;
    $('#inviteError').textContent = '';
    showGameStep();
    dlg.showModal();
  });

  backBtn.addEventListener('click', () => { $('#inviteError').textContent = ''; showGameStep(); });

  gamesBox.addEventListener('click', (e) => {
    const b = e.target.closest('[data-game]'); if (!b || !active) return;
    const g = games.find((x) => x.id === +b.dataset.game); if (!g) return;
    $('#inviteError').textContent = '';
    showQueueStep(g);
  });

  queuesBox.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-q]'); if (!b || !active || !pickedGame) return;
    b.disabled = true;
    try {
      const r = await api('/invitations', { method: 'POST', body: { receiver_id: active.id, queue_id: +b.dataset.q } });
      dlg.close(); toast('ok', 'Invitation envoyée', `${r.to} a 60 secondes pour répondre.`);
    }
    catch (ex) { $('#inviteError').textContent = ex.message; b.disabled = false; }
  });

  load(); setInterval(load, 20000);
})();
