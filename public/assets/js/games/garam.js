/* Garam — adaptateur de plateau pour match.js (window.MatchGame)
   Duel de cartes : suivez le symbole imposé, prenez la main, visez le KORA. */
(() => {
  'use strict';
  const $ = (s, r = document) => (r || document).querySelector(s);
  const SUITS = { c: '♣', d: '♦', h: '♡', s: '♠' };
  const RED = { d: true, h: true };
  let board = null, ctx = null;

  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const glyph = (card) => `${card.slice(0, -1)}${SUITS[card.slice(-1)]}`;
  const cardHtml = (card) => `<span class="gram-card ${RED[card.slice(-1)] ? 'is-red' : ''}"><b>${glyph(card)}</b></span>`;
  const backHtml = () => '<span class="gram-card is-back"><b>?</b></span>';

  window.MatchGame = {
    canPlay(S, me) { return !S.state.finished && S.turn_user_id === me; },

    banner(S, me, opp) {
      const st = S.state;
      if (st.finished || S.turn_user_id !== me) return '';
      return st.table
        ? `Symbole imposé : ${SUITS[st.led_suit]} — jouez du même symbole si vous en possédez une.`
        : 'À vous de jouer — la carte posée impose son symbole.';
    },

    build(el, c) {
      board = el; ctx = c;
      board.classList.add('gram');
      board.innerHTML = `
        <div class="gram-head">
          <span class="gram-score" id="gram-opp"></span>
          <span class="gram-mid" id="gram-mid"></span>
          <span class="gram-score" id="gram-mine"></span>
        </div>
        <div class="gram-table">
          <div class="gram-slot" id="gram-slot-lead"><span class="gram-slot-label">Main</span><span class="gram-slot-card"><span class="gram-empty">—</span></span></div>
          <div class="gram-vs" aria-hidden="true">VS</div>
          <div class="gram-slot" id="gram-slot-follow"><span class="gram-slot-label">Réponse</span><span class="gram-slot-card"><span class="gram-empty">—</span></span></div>
        </div>
        <p class="gram-info" id="gram-info" aria-live="polite"></p>
        <div class="gram-hand" id="gram-hand" role="group" aria-label="Votre main"></div>`;
      $('#gram-hand', board).addEventListener('click', (e) => {
        const b = e.target.closest('[data-card]');
        if (b && !b.disabled) ctx.play({ card: b.dataset.card });
      });
    },

    render(st, first, el, c) {
      if (!board) return;
      const myIdx = (ctx.mine() || {}).index || st.my_seat || 1;
      const oppIdx = myIdx === 1 ? 2 : 1;
      const myName = ctx.mine() ? ctx.mine().username : 'Vous';
      const oppName = ctx.opp() ? ctx.opp().username : 'Adversaire';
      const seatName = (seat) => (seat === myIdx ? 'Vous' : oppName);
      const pts = (n) => `${n} pt${n > 1 ? 's' : ''}`;

      $('#gram-opp', board).innerHTML = `${esc(oppName)} · <b class="is-p${oppIdx}">${pts(st.scores[oppIdx - 1])}</b>`;
      $('#gram-mine', board).innerHTML = `<b class="is-p${myIdx}">${pts(st.scores[myIdx - 1])}</b> · ${esc(myName)}`;
      $('#gram-mid', board).textContent = `Manche ${st.round} · Tour ${Math.min(st.trick, 5)}/5${st.kora ? ' · KORA' : ''}`;

      const leadSlot = $('#gram-slot-lead', board), followSlot = $('#gram-slot-follow', board);
      if (st.table) {
        $('.gram-slot-card', leadSlot).innerHTML = cardHtml(st.table.card);
        leadSlot.classList.toggle('is-turn', st.table.seat === myIdx);
        $('.gram-slot-card', followSlot).innerHTML = st.table.follow ? cardHtml(st.table.follow.card) : backHtml();
        followSlot.classList.toggle('is-turn', !!st.table.follow && st.table.follow.seat === myIdx);
      } else {
        $('.gram-slot-card', leadSlot).innerHTML = '<span class="gram-empty">—</span>';
        $('.gram-slot-card', followSlot).innerHTML = '<span class="gram-empty">—</span>';
        leadSlot.classList.remove('is-turn');
        followSlot.classList.remove('is-turn');
      }

      const info = $('#gram-info', board);
      if (st.finished) {
        info.textContent = st.kora ? 'KORA ! Manche remportée avec un 3 conservé : victoire immédiate.' : 'Partie terminée.';
      } else if (st.last && st.last.round === st.round && !st.table) {
        const won = st.last.winner === myIdx;
        info.innerHTML = `Tour ${st.last.trick} : ${glyph(st.last.lead.card)} contre ${glyph(st.last.follow.card)} — ${won ? '<b>vous prenez la main</b>' : esc(seatName(st.last.winner)) + ' garde la main'}.`;
      } else if (st.table) {
        info.textContent = `Symbole demandé : ${SUITS[st.led_suit]} — votre adversaire possède ${st.opp_count} carte(s).`;
      } else {
        info.textContent = `La main est à ${esc(seatName(st.lead))}.`;
      }

      const hand = $('#gram-hand', board);
      const canPlay = ctx.canPlay();
      const mustFollow = st.must_follow;
      const hasLed = mustFollow ? (st.hand || []).some((cd) => cd.slice(-1) === mustFollow) : false;
      hand.innerHTML = (st.hand || []).map((cd) => {
        const off = !!mustFollow && hasLed && cd.slice(-1) !== mustFollow;
        return `<button type="button" class="gram-cell" data-card="${cd}" ${!canPlay || off ? 'disabled' : ''} aria-label="Jouer ${glyph(cd)}${off ? ' (symbole imposé)' : ''}">${cardHtml(cd)}</button>`;
      }).join('') || '<p class="gram-empty-hand muted">Main vide.</p>';
      hand.classList.toggle('is-my-turn', canPlay);
    },

    reason(r, op) {
      return r === 'win' ? 'Premier à 2 points : la partie est à vous. Bien joué !' : `${op} atteint 2 points et remporte la partie.`;
    },

    drawReason() { return 'Partie nulle.'; },
  };
})();
