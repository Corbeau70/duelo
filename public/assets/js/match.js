/* Espace de jeu : pré-session → session (plateau synchronisé, minuteur serveur) → résultat + revanche
   Le plateau et les actions sont délégués à l'adaptateur du jeu : window.MatchGame (js/games/<slug>.js). */
(() => {
  'use strict';
  const { api, toast, RT, D, fmt, esc, icon, url, refreshMe, goMatch, confirm: ask } = window.Duelo;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const root = $('#match'); if (!root) return;
  const G = window.MatchGame || null;
  const id = +root.dataset.matchId, me = D.user.id;
  const el = { p1: $('#p1'), p2: $('#p2'), board: $('#board'), banner: $('#turnBanner'), bar: $('#timerBar'), time: $('#timerText'), timer: $('.turn-timer'),
    conn: $('#connInfo'), pot: $('#potAmount'), potSub: $('#potSub'), intro: $('#intro'), result: $('#result'), reopen: $('#resultReopen'), pop: $('#rematchPop'), abandon: $('#abandonBtn') };
  let S = null, skew = 0, built = false, busy = false, introOn = false, introDone = false, resultShown = false, fails = 0, loading = false, pollT = null, lastForce = 0;
  const now = () => Date.now() + skew;
  const opp = () => S.players.find((p) => p.id !== me) || S.players[0];
  const mine = () => S.players.find((p) => p.id === me);

  const avatarHtml = (p, cls = 'avatar-lg') => p.avatar
    ? `<span class="avatar ${cls}"><img src="${esc(p.avatar)}" alt=""></span>`
    : `<span class="avatar ${cls}" style="--h:${p.hue}" aria-hidden="true"><b>${esc(p.username.slice(0, 2).toUpperCase())}</b></span>`;

  /* ---------------- chargement / synchronisation ---------------- */
  async function load(force) {
    if (loading) return; loading = true;
    try {
      const d = await api(`/matches/${id}/state`);
      if (fails >= 3) toast('ok', 'Reconnecté', 'Vous avez retrouvé la partie.');
      fails = 0; apply(d);
    } catch (e) {
      if (e.status === 403 || e.status === 404) { location.href = url('/'); return; }
      fails++;
    } finally { loading = false; }
  }
  function schedule() {
    clearTimeout(pollT);
    pollT = setTimeout(async () => {
      await load();
      const done = S && S.match.status === 'finished' && S.rematch && now() > S.rematch.request_until_ms + 14000 && !(S.rematch.rematch && S.rematch.rematch.status === 'pending');
      if (!done) schedule();
    }, RT.connected ? 3500 : 1000);
  }
  function apply(d) {
    skew = d.server_now_ms - Date.now();
    if (S && d.version < S.version && d.match.status === S.match.status) return;   // réponse périmée
    const first = !S; S = d;
    if (!built) buildBoard();
    renderPlayers(); renderBoard(first); renderBanner(); renderPot();
    el.abandon.hidden = S.match.status === 'finished';
    if (S.match.status === 'starting' && !introOn && !introDone && !resultShown) showIntro();
    if (S.match.status === 'finished' && !resultShown) { resultShown = true; setTimeout(showResult, S.state.line && S.state.line.length ? 1300 : 450); }
  }

  /* ---------------- joueurs, bandeau, cagnotte ---------------- */
  function renderPlayers() {
    [[1, el.p1], [2, el.p2]].forEach(([idx, box]) => {
      const p = S.players.find((x) => x.index === idx); if (!p) return;
      const turn = S.match.status === 'playing' && S.turn_user_id === p.id;
      box.className = `pcard pcard-${idx} ${turn ? 'is-turn' : ''} ${!p.connected && S.match.status !== 'finished' ? 'is-off' : ''}`;
      const sig = [p.id, p.connected, S.match.entry_amount].join('|');
      if (box.dataset.sig !== sig) {
        box.dataset.sig = sig;
        box.innerHTML = `<span class="token disc-${idx}"></span>${avatarHtml(p)}<div class="meta"><span class="name">${esc(p.username)}${p.id === me ? ' <small class="muted">(vous)</small>' : ''}</span>
          <span class="sub">Niveau ${p.level}</span><span class="stake">${icon('coin', 'ic-coin')} ${fmt(S.match.entry_amount)}</span></div>${!p.connected && S.match.status !== 'finished' ? '<span class="away">Déconnecté</span>' : ''}`;
      }
    });
  }
  function renderPot() { el.pot.textContent = fmt(S.match.total_reward); el.potSub.textContent = `File ${S.match.queue_name} · ${fmt(S.match.entry_amount)} chacun`; }
  function renderBanner() {
    const st = S.match.status, b = el.banner; b.classList.remove('is-mine');
    if (st === 'starting') b.textContent = 'La partie va commencer…';
    else if (st === 'playing') {
      if (G && G.banner) {
        const t = G.banner(S, me, opp());
        if (t) { b.textContent = t; b.classList.toggle('is-mine', canPlay()); return; }
      }
      if (S.turn_user_id === me) { b.textContent = 'À vous de jouer !'; b.classList.add('is-mine'); } else b.textContent = `Au tour de ${opp().username}…`;
    }
    else b.textContent = 'Partie terminée';
  }

  /* ---------------- plateau (adaptateur du jeu) ---------------- */
  function buildBoard() {
    built = true; el.board.innerHTML = '';
    if (G && G.build) { G.build(el.board, ctx); }
  }
  function renderBoard(first) {
    if (G && G.render) { G.render(S.state, first, el.board, ctx); }
  }
  function canPlay() {
    return S && S.match.status === 'playing' && !busy && now() >= S.match.starts_at_ms
      && (G && G.canPlay ? G.canPlay(S, me) : S.turn_user_id === me);
  }
  async function play(action) {
    if (!canPlay()) return;
    busy = true;
    if (G && G.render) G.render(S.state, false, el.board, ctx);
    try { apply(await api(`/matches/${id}/action`, { method: 'POST', body: action })); }
    catch (e) { toast('err', 'Coup refusé', e.message); await load(); }
    finally { busy = false; renderBoard(false); }
  }
  const ctx = { id, me, now, canPlay, play, opp, mine, $$ };

  /* ---------------- pré-session ---------------- */
  function showIntro() {
    const a = S.players.find((p) => p.index === 1), b = S.players.find((p) => p.index === 2);
    introOn = true; el.intro.hidden = false;
    const side = (p) => `<div class="intro-p">${avatarHtml(p, 'avatar-xl')}<b>${esc(p.username)}${p.id === me ? ' (vous)' : ''}</b><span>Niveau ${p.level}</span></div>`;
    el.intro.innerHTML = `<div class="intro-in">${side(a)}<div class="intro-vs"><strong>VS</strong></div>${side(b)}</div>
      <div class="intro-meta"><span>${esc(S.match.game_name)}</span><span>File <b>${esc(S.match.queue_name)}</b></span><span>Engagement <b>${fmt(S.match.entry_amount)}</b> chacun</span><span>Récompense potentielle <b>${fmt(S.match.total_reward)}</b></span></div>
      <div class="intro-count" id="introCount" aria-hidden="true"></div>`;
  }
  let lastCount = null;
  function tickIntro() {
    const remain = S.match.starts_at_ms - now();
    if (remain <= 0) { if (introOn) { introOn = false; introDone = true; el.intro.hidden = true; el.intro.innerHTML = ''; load(); } return; }
    const n = Math.ceil(remain / 1000);
    if (n <= 3 && n !== lastCount) { lastCount = n; const c = $('#introCount'); if (c) { c.textContent = n; c.style.animation = 'none'; void c.offsetWidth; c.style.animation = ''; } }
  }

  /* ---------------- minuteur, connexion (tick 200 ms) ---------------- */
  function tickUI() {
    if (!S) return;
    if (S.match.status === 'starting' || introOn) tickIntro();
    if (S.match.status === 'playing' && !introOn) {
      const total = S.match.turn_seconds * 1000, remain = Math.max(0, S.turn_deadline_ms - now());
      el.bar.style.transform = `scaleX(${Math.min(1, remain / total)})`;
      el.time.textContent = Math.ceil(remain / 1000) + ' s';
      el.timer.classList.toggle('is-low', remain < 10000);
      if (remain === 0 && Date.now() - lastForce > 1500) { lastForce = Date.now(); load(); }
    } else if (S.match.status !== 'playing') { el.time.textContent = ''; el.bar.style.transform = 'scaleX(1)'; el.timer.classList.remove('is-low'); }

    let msg = '';
    if (fails >= 2) msg = 'Connexion perdue… reconnexion en cours. Votre adversaire est prévenu.';
    else if (S.match.status !== 'finished') {
      const o = opp();
      if (!o.connected) msg = `${o.username} s'est déconnecté — forfait dans ${Math.max(0, Math.ceil((o.forfeit_at_ms - now()) / 1000))} s s'il ne revient pas.`;
    }
    el.conn.textContent = msg;
    if (S.match.status === 'finished') updateRematch();
    updatePop();
  }
  setInterval(tickUI, 200);

  /* ---------------- abandon ---------------- */
  el.abandon.addEventListener('click', async () => {
    if (!S || S.match.status === 'finished') return;
    if (!(await ask({ title: 'Abandonner la partie ?', text: `Vous serez déclaré perdant et ${opp().username} remportera la totalité des engagements.`, ok: 'Abandonner', danger: true }))) return;
    try { apply(await api(`/matches/${id}/abandon`, { method: 'POST' })); } catch (e) { toast('err', 'Abandon impossible', e.message); load(); }
  });

  /* ---------------- résultat ---------------- */
  function reasonText(o) {
    const m = S.match, op = opp().username, r = o.result, why = m.end_reason;
    if (r === 'draw') return G && G.drawReason ? G.drawReason(S) : 'La grille est pleine : égalité parfaite.';
    if (why === 'abandon') return r === 'win' ? `${op} a abandonné la partie.` : 'Vous avez abandonné la partie.';
    if (why === 'timeout') return r === 'win' ? `${op} n'a pas joué dans le temps imparti.` : 'Votre temps de réflexion est écoulé.';
    if (why === 'disconnect') return r === 'win' ? `${op} ne s'est pas reconnecté à temps.` : 'Vous ne vous êtes pas reconnecté à temps.';
    return G && G.reason ? G.reason(r, op) : (r === 'win' ? 'Bien joué !' : `${op} l'a emporté.`);
  }
  function showResult() {
    const o = S.outcome; if (!o) return;
    const cls = o.result === 'win' ? 'win' : o.result === 'draw' ? 'draw' : 'loss';
    const title = { win: 'Victoire !', loss: 'Défaite', draw: 'Match nul' }[o.result];
    const dur = Math.max(0, Math.round(((S.match.finished_at_ms || now()) - S.match.starts_at_ms) / 1000));
    const confetti = cls === 'win' ? '<div class="confetti" aria-hidden="true">' + Array.from({ length: 34 }, (_, i) => `<i style="left:${Math.random() * 100}%;background:${['#FFCB3D', '#19D395', '#4C8DFF', '#FF5D7A', '#fff'][i % 5]};animation-delay:${(Math.random() * 0.9).toFixed(2)}s;transform:rotate(${Math.round(Math.random() * 90)}deg)"></i>`).join('') + '</div>' : '';
    const gain = o.result === 'loss'
      ? `<div><small>Engagement</small><b class="neg">−${fmt(S.match.entry_amount)}</b></div>`
      : `<div><small>${o.result === 'draw' ? 'Remboursé' : 'Récompense'}</small><b class="pos">+<span id="cntCoins">0</span></b></div>`;
    el.result.hidden = false; el.reopen.hidden = true;
    el.result.innerHTML = `<div class="result-card ${cls}" role="dialog" aria-modal="true" aria-labelledby="rTitle">${confetti}
      <button class="result-close" id="resultClose" type="button" aria-label="Masquer les résultats">${icon('x')}</button>
      <div class="result-title" id="rTitle">${title}</div><p class="result-reason">${esc(reasonText(o))}</p>
      <div class="result-grid">${gain}<div><small>XP obtenus</small><b>+${o.xp}</b></div><div><small>Solde</small><b>${icon('coin', 'ic-coin')} <span data-bind="coins">${fmt(o.balance)}</span></b></div></div>
      <p class="muted small">${S.state.moves} coups · ${Math.floor(dur / 60)} min ${String(dur % 60).padStart(2, '0')} s · niveau ${o.level}</p>
      <div class="result-actions"><button class="btn btn-primary btn-lg btn-rematch" id="rematchBtn" type="button"><span id="rematchLbl">REVANCHE</span><i class="cd" id="rematchCd"></i></button>
      <a class="btn btn-ghost" href="${url('/')}">Retour à l'accueil</a></div></div>`;
    const cnt = $('#cntCoins');
    if (cnt) { const t0 = performance.now(); (function step(t) { const k = Math.min(1, (t - t0) / 1000); cnt.textContent = fmt(o.coins * (1 - Math.pow(1 - k, 3))); if (k < 1) requestAnimationFrame(step); })(t0); }
    $('#rematchBtn').addEventListener('click', requestRematch);
    $('#resultClose').addEventListener('click', () => { el.result.hidden = true; el.reopen.hidden = false; });
    refreshMe();
  }
  el.reopen.addEventListener('click', () => { el.reopen.hidden = true; el.result.hidden = false; });

  /* ---------------- revanche (délai de 6 s contrôlé par le serveur) ---------------- */
  function updateRematch() {
    const btn = $('#rematchBtn'); if (!btn || !S.rematch) return;
    const lbl = $('#rematchLbl'), cd = $('#rematchCd'), R = S.rematch, r = R.rematch, t = now();
    const set = (text, off, pct) => { lbl.textContent = text; btn.disabled = off; cd.style.transform = `scaleX(${pct})`; };
    const secs = D.rematchSeconds * 1000;
    if (r && r.status === 'pending' && r.expires_at_ms > t) {
      if (r.requester_id === me) set(`En attente de ${opp().username}…`, true, (r.expires_at_ms - t) / secs);
      else set('Répondez à la demande…', true, (r.expires_at_ms - t) / secs);
    } else if (r && r.status === 'accepted') set('Revanche lancée…', true, 0);
    else if (r && r.status === 'rejected') set('Revanche refusée', true, 0);
    else if (r && r.status === 'cancelled') set('Revanche annulée', true, 0);
    else if (!r || r.status === 'expired' || r.status === 'pending') {
      const left = R.request_until_ms - t;
      if (left > 0 && !(r && r.status === 'pending')) set('REVANCHE', false, left / secs); else set('Délai écoulé', true, 0);
    }
  }
  async function requestRematch() {
    const btn = $('#rematchBtn'); btn.disabled = true;
    try {
      const r = await api(`/matches/${id}/rematch`, { method: 'POST' });
      if (r.status === 'accepted' && r.match_id) { goMatch(r.match_id); return; }
      S.rematch.rematch = { id: r.id, requester_id: me, status: 'pending', expires_at_ms: now() + D.rematchSeconds * 1000 };
    } catch (e) { toast('err', 'Revanche', e.message); load(); }
  }
  let pop = null;
  function showPop(p) {
    pop = p; el.pop.hidden = false;
    el.pop.innerHTML = `<div><b>${esc(p.requester)} demande une revanche</b><p class="muted small" style="margin:4px 0 0">Même jeu, même file, même engagement (${fmt(S.match.entry_amount)} Coins).</p></div>
      <div class="bar"><i id="popBar"></i></div><div class="row"><button class="btn btn-ghost" id="popNo" type="button">Refuser</button><button class="btn btn-gold" id="popYes" type="button">Accepter</button></div>`;
    $('#popNo').addEventListener('click', async () => { hidePop(); try { await api(`/rematches/${p.rematch_id}/reject`, { method: 'POST' }); } catch (e) { /* ignoré */ } });
    $('#popYes').addEventListener('click', async () => {
      $('#popYes').disabled = true;
      try { const r = await api(`/rematches/${p.rematch_id}/accept`, { method: 'POST' }); hidePop(); goMatch(r.match_id); }
      catch (e) { hidePop(); toast('err', 'Revanche impossible', e.message); load(); }
    });
  }
  function hidePop() { pop = null; el.pop.hidden = true; el.pop.innerHTML = ''; }
  function updatePop() {
    if (!pop) return;
    const left = pop.expires_at_ms - now(); if (left <= 0) { hidePop(); return; }
    const b = $('#popBar'); if (b) b.style.transform = `scaleX(${left / (D.rematchSeconds * 1000)})`;
  }

  /* ---------------- événements temps réel ---------------- */
  ['game:state', 'game:finished', 'game:turn'].forEach((n) => RT.on(n, () => load()));
  RT.on('rematch:requested', (p) => { if (p.match_id === id) showPop(p); });
  RT.on('rematch:rejected', () => { toast('info', 'Revanche refusée', `${S ? opp().username : 'Votre adversaire'} préfère en rester là.`); load(); });
  RT.on('rematch:expired', () => { hidePop(); load(); });
  RT.on('rematch:cancelled', (p) => { hidePop(); toast('info', 'Revanche annulée', p.reason || ''); load(); });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) load(); });

  load().then(schedule);
})();
