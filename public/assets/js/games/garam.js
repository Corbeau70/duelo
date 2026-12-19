/* Garam — adaptateur de plateau pour match.js (window.MatchGame)
   Duel de cartes : suivez le symbole imposé, prenez la main, visez le KORA.
   Plateau : cartes jouées par l'adversaire en haut, tour en cours au centre,
   cartes jouées par le joueur en bas, main cliquable. Rendu des cartes en SVG. */
(() => {
  'use strict';
  const $ = (s, r = document) => (r || document).querySelector(s);
  let board = null, ctx = null, lastFollowSig = null;

  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const SUITS = {
    c: { name: 'Trèfle', symbol: '♣', color: '#181a20', key: 'clubs' },
    s: { name: 'Pique', symbol: '♠', color: '#181a20', key: 'spades' },
    h: { name: 'Cœur', symbol: '♥', color: '#c81e25', key: 'hearts' },
    d: { name: 'Carreau', symbol: '♦', color: '#c81e25', key: 'diamonds' },
  };

  const pipShape = (key) => {
    switch (key) {
      case 'hearts':
        return '<path d="M0 16 C-6 10 -16 2 -16 -6 C-16 -13 -10 -17 -5 -17 C-2 -17 0 -15 0 -12 C0 -15 2 -17 5 -17 C10 -17 16 -13 16 -6 C16 2 6 10 0 16 Z"/>';
      case 'diamonds':
        return '<path d="M0 -17 L13 0 L0 17 L-13 0 Z"/>';
      case 'spades':
        return '<path d="M0 -17 C-5 -8 -16 -1 -16 7 C-16 14 -10 17 -5 17 C-2 17 -1 15 0 13 C0 16 -3 19 -6 20 L6 20 C3 19 0 16 0 13 C1 15 2 17 5 17 C10 17 16 14 16 7 C16 -1 5 -8 0 -17 Z"/>';
      default:
        return '<path d="M0 -17 C-5 -17 -8 -13 -8 -9 C-8 -6 -6 -4 -4 -3 C-7 -5 -11 -5 -14 -3 C-18 0 -18 6 -15 9 C-11 13 -5 11 -2 7 C-2 13 -4 17 -7 19 L7 19 C4 17 2 13 2 7 C5 11 11 13 15 9 C18 6 18 0 14 -3 C11 -5 7 -5 4 -3 C6 -4 8 -6 8 -9 C8 -13 5 -17 0 -17 Z"/>';
    }
  };

  const PIPS = {
    3: [[50, 30, false], [50, 70, false], [50, 110, true]],
    4: [[34, 32, false], [66, 32, false], [34, 108, true], [66, 108, true]],
    5: [[34, 32, false], [66, 32, false], [50, 70, false], [34, 108, true], [66, 108, true]],
    6: [[34, 30, false], [66, 30, false], [34, 70, false], [66, 70, false], [34, 110, true], [66, 110, true]],
    7: [[34, 30, false], [66, 30, false], [50, 50, false], [34, 70, false], [66, 70, false], [34, 110, true], [66, 110, true]],
    8: [[34, 30, false], [66, 30, false], [50, 50, false], [34, 70, false], [66, 70, false], [50, 90, true], [34, 110, true], [66, 110, true]],
  };

  const pip = (suit, x, y, rotate) => `<g transform="translate(${x} ${y}) scale(0.6) ${rotate ? 'rotate(180)' : ''}" fill="${suit.color}">${pipShape(suit.key)}</g>`;
  const corner = (rank, suit, top) => `<g transform="${top ? '' : 'rotate(180 50 70)'}">
    <text x="11.5" y="21" text-anchor="middle" font-family="Georgia, 'Times New Roman', serif" font-size="15.5" font-weight="bold" fill="${suit.color}">${rank}</text>
    <g transform="translate(11.5 31) scale(0.32)" fill="${suit.color}">${pipShape(suit.key)}</g></g>`;

  const cardSVG = (card) => {
    const rank = card.slice(0, -1), suit = SUITS[card.slice(-1)];
    const pips = (PIPS[rank] || []).map(([x, y, rot]) => pip(suit, x, y, rot)).join('');
    return `<svg viewBox="0 0 100 140" role="img" aria-label="${rank} de ${suit.name}">
      <rect x="1" y="1" width="98" height="138" rx="6.5" fill="#fdfcf9" stroke="#cbd5e1" stroke-width="1.2"/>
      <rect x="4" y="4" width="92" height="132" rx="4.5" fill="none" stroke="#e2e8f0" stroke-width="0.6"/>
      ${corner(rank, suit, true)}${corner(rank, suit, false)}${pips}</svg>`;
  };

  const backSVG = () => `<svg viewBox="0 0 100 140" role="img" aria-label="Dos de carte">
    <rect x="1" y="1" width="98" height="138" rx="6.5" fill="#fdfcf9" stroke="#cbd5e1" stroke-width="1.2"/>
    <rect x="6" y="6" width="88" height="128" rx="4" fill="#173363"/>
    <rect x="8.5" y="8.5" width="83" height="123" rx="2.5" fill="url(#gram-lattice)"/>
    <rect x="8.5" y="8.5" width="83" height="123" rx="2.5" fill="none" stroke="#d4af37" stroke-width="1.1"/>
    <rect x="11" y="11" width="78" height="118" rx="1.5" fill="none" stroke="#d4af37" stroke-width="0.4" opacity="0.7"/>
    <g transform="translate(50 70)">
      <path d="M0 -22 L15 0 L0 22 L-15 0 Z" fill="#173363" stroke="#d4af37" stroke-width="1.2"/>
      <path d="M0 -16 L11 0 L0 16 L-11 0 Z" fill="none" stroke="#fef08a" stroke-width="0.5"/>
      <circle cx="0" cy="0" r="4.5" fill="#d4af37"/><circle cx="0" cy="0" r="2" fill="#173363"/></g>
    <circle cx="14" cy="14" r="1.5" fill="#d4af37"/><circle cx="86" cy="14" r="1.5" fill="#d4af37"/>
    <circle cx="14" cy="126" r="1.5" fill="#d4af37"/><circle cx="86" cy="126" r="1.5" fill="#d4af37"/></svg>`;

  const face = (card, extra = '') => `<span class="gram-card ${extra}">${cardSVG(card)}</span>`;
  const back = (extra = '') => `<span class="gram-card is-back ${extra}">${backSVG()}</span>`;

  window.MatchGame = {
    canPlay(S, me) { return !S.state.finished && S.turn_user_id === me; },

    banner(S, me, opp) {
      const st = S.state;
      if (st.finished || S.turn_user_id !== me) return '';
      return st.table
        ? `Symbole imposé : ${SUITS[st.led_suit].symbol} — jouez du même symbole si vous en possédez une.`
        : 'À vous de jouer — la carte posée impose son symbole.';
    },

    build(el, c) {
      board = el; ctx = c; lastFollowSig = null;
      board.classList.add('gram');
      board.innerHTML = `
        <svg width="0" height="0" aria-hidden="true" style="position:absolute">
          <defs><pattern id="gram-lattice" width="8" height="8" patternUnits="userSpaceOnUse">
            <path d="M4 0 L8 4 L4 8 L0 4 Z" fill="none" stroke="#2d5a9e" stroke-width="0.7"/>
            <circle cx="4" cy="4" r="0.8" fill="#d4af37" opacity="0.65"/>
          </pattern></defs>
        </svg>
        <div class="gram-head">
          <span class="gram-score" id="gram-opp"></span>
          <span class="gram-mid" id="gram-mid"></span>
          <span class="gram-score" id="gram-mine"></span>
        </div>
        <div class="gram-zone" id="gram-zone-opp">
          <span class="gram-zone-label" id="gram-zone-opp-label">Cartes de l'adversaire</span>
          <div class="gram-pile" id="gram-pile-opp"></div>
        </div>
        <div class="gram-table">
          <div class="gram-slot" id="gram-slot-lead"><span class="gram-slot-label">Main</span><span class="gram-slot-card"><span class="gram-empty">—</span></span></div>
          <div class="gram-vs" aria-hidden="true">VS</div>
          <div class="gram-slot" id="gram-slot-follow"><span class="gram-slot-label">Réponse</span><span class="gram-slot-card"><span class="gram-empty">—</span></span></div>
        </div>
        <div class="gram-zone" id="gram-zone-mine">
          <span class="gram-zone-label" id="gram-zone-mine-label">Vos cartes jouées</span>
          <div class="gram-pile" id="gram-pile-mine"></div>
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
      $('#gram-zone-opp-label', board).textContent = `Cartes jouées par ${oppName}`;
      $('#gram-zone-mine-label', board).textContent = `Vos cartes jouées — ${myName}`;

      // Zones de cartes jouées : un emplacement par tour résolu, carte gagnante en surbrillance.
      const hist = st.history || [];
      const pileOf = (seat) => hist.map((t) => ({
        card: t.lead.seat === seat ? t.lead.card : t.follow.card,
        winnerCard: t.winner === seat,
      }));
      const renderPile = (seat, id) => {
        const cards = pileOf(seat);
        $(id, board).innerHTML = cards.length
          ? cards.map((x) => face(x.card, x.winnerCard ? 'is-win' : '')).join('')
          : '<span class="gram-pile-empty">—</span>';
      };
      renderPile(oppIdx, '#gram-pile-opp');
      renderPile(myIdx, '#gram-pile-mine');
      $('#gram-zone-opp', board).classList.toggle('is-active', st.turn === oppIdx);
      $('#gram-zone-mine', board).classList.toggle('is-active', st.turn === myIdx);

      // Tour en cours : carte qui fait la main face à la réponse (dos tant qu'elle est secrète).
      const leadSlot = $('#gram-slot-lead', board), followSlot = $('#gram-slot-follow', board);
      if (st.table) {
        $('.gram-slot-card', leadSlot).innerHTML = face(st.table.card);
        leadSlot.classList.add('is-turn');
        followSlot.classList.toggle('is-turn', !!st.table.follow);
        const sig = st.table.follow ? `${st.round}-${st.trick}-${st.table.follow.card}` : null;
        if (st.table.follow) {
          $('.gram-slot-card', followSlot).innerHTML = face(st.table.follow.card, sig !== lastFollowSig ? 'is-reveal' : '');
        } else {
          $('.gram-slot-card', followSlot).innerHTML = back();
        }
        lastFollowSig = sig;
      } else {
        $('.gram-slot-card', leadSlot).innerHTML = '<span class="gram-empty">—</span>';
        $('.gram-slot-card', followSlot).innerHTML = '<span class="gram-empty">—</span>';
        leadSlot.classList.remove('is-turn');
        followSlot.classList.remove('is-turn');
        lastFollowSig = null;
      }

      const info = $('#gram-info', board);
      if (st.finished) {
        info.textContent = st.kora ? 'KORA ! Manche remportée avec un 3 conservé : victoire immédiate.' : 'Partie terminée.';
      } else if (st.table) {
        info.textContent = `Symbole demandé : ${SUITS[st.led_suit].symbol} — votre adversaire possède ${st.opp_count} carte(s).`;
      } else {
        info.textContent = `La main est à ${esc(seatName(st.lead))}.`;
      }

      const hand = $('#gram-hand', board);
      const canPlay = ctx.canPlay();
      const mustFollow = st.must_follow;
      const hasLed = mustFollow ? (st.hand || []).some((cd) => cd.slice(-1) === mustFollow) : false;
      hand.innerHTML = (st.hand || []).map((cd) => {
        const off = !!mustFollow && hasLed && cd.slice(-1) !== mustFollow;
        return `<button type="button" class="gram-cell" data-card="${cd}" ${!canPlay || off ? 'disabled' : ''} aria-label="Jouer ${cd.slice(0, -1)} de ${SUITS[cd.slice(-1)].name}${off ? ' (symbole imposé)' : ''}">${face(cd)}</button>`;
      }).join('') || '<p class="gram-empty-hand muted">Main vide.</p>';
      hand.classList.toggle('is-my-turn', canPlay);
    },

    reason(r, op) {
      return r === 'win' ? 'Premier à 2 points : la partie est à vous. Bien joué !' : `${op} atteint 2 points et remporte la partie.`;
    },

    drawReason() { return 'Partie nulle.'; },
  };
})();
