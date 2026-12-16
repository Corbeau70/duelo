/* Shi-Fu-Mi — adaptateur de plateau pour match.js (window.MatchGame)
   Choix simultanés et secrets : Pierre ✊🏾 / Papier ✋🏾 / Ciseaux ✌🏾️, révélation serveur. */
(() => {
  'use strict';
  const $ = (sel, root) => (root || document).querySelector(sel);
  const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));
  const GLYPHS = { rock: '✊🏾', paper: '✋🏾', scissors: '✌🏾️', abandon: '🏳️' };
  const NAMES = { rock: 'Pierre', paper: 'Papier', scissors: 'Ciseaux', abandon: 'Abandon' };
  const KEYS = ['rock', 'paper', 'scissors'];
  let board = null, ctx = null, revealed = false;

  const seat = (S, me) => (S.state.my_seat || (S.players.find((p) => p.id === me) || {}).index || 0);
  const myChoice = (S, me) => S.state.choices[String(seat(S, me))] || null;

  window.MatchGame = {
    canPlay(S, me) { return !S.state.finished && !myChoice(S, me); },

    banner(S, me, opp) {
      if (S.state.finished) return '';
      if (myChoice(S, me)) return 'Coup verrouillé — en attente de votre adversaire…';
      return seat(S, me) ? 'Choisissez votre coup : Pierre, Papier ou Ciseaux' : '';
    },

    build(el, c) {
      board = el; ctx = c;
      board.classList.add('sfm');
      board.innerHTML = `
        <div class="sfm-hands">
          <div class="sfm-hand" id="sfm-mine"><span class="sfm-label">Votre coup</span><span class="sfm-glyph" id="sfm-glyph-mine">❔</span><span class="sfm-name" id="sfm-name-mine">—</span></div>
          <div class="sfm-flash" id="sfm-flash">VS</div>
          <div class="sfm-hand" id="sfm-opp"><span class="sfm-label">Adversaire</span><span class="sfm-glyph is-mystery" id="sfm-glyph-opp">❔</span><span class="sfm-name" id="sfm-name-opp">Masqué</span></div>
        </div>
        <div class="sfm-choices" role="group" aria-label="Choix du coup">
          ${KEYS.map((k) => `<button type="button" class="sfm-choice" data-choice="${k}" aria-label="${NAMES[k]}"><span class="sfm-icon">${GLYPHS[k]}</span><span class="sfm-cname">${NAMES[k]}</span></button>`).join('')}
        </div>
        <p class="sfm-status" id="sfm-status" aria-live="polite"></p>`;
      $$('.sfm-choice', board).forEach((b) => b.addEventListener('click', () => ctx.play({ choice: b.dataset.choice })));
    },

    render(st, first, el, c) {
      if (!board || !st.choices) return;
      const mine = st.choices[String(st.my_seat)] || null;
      const theirs = st.choices[st.my_seat === 1 ? '2' : '1'] || null;
      const done = !!st.finished;

      const gM = $('#sfm-glyph-mine', board), nM = $('#sfm-name-mine', board);
      const gO = $('#sfm-glyph-opp', board), nO = $('#sfm-name-opp', board);
      if (mine) { gM.textContent = GLYPHS[mine]; nM.textContent = NAMES[mine]; gM.classList.add('is-locked'); }
      if (theirs && done && !revealed) { revealed = true; gO.classList.remove('is-mystery'); gO.classList.add('reveal'); }
      if (theirs && done) { gO.textContent = GLYPHS[theirs]; nO.textContent = NAMES[theirs]; }

      const flash = $('#sfm-flash', board), handM = $('#sfm-mine', board), handO = $('#sfm-opp', board);
      if (done && !flash.classList.contains('is-set')) {
        flash.classList.add('is-set');
        if (st.draw) { flash.textContent = 'ÉGALITÉ'; flash.classList.add('is-draw'); handM.classList.add('is-draw'); handO.classList.add('is-draw'); }
        else if (st.winner === st.my_seat) { flash.textContent = 'GAGNÉ !'; flash.classList.add('is-win'); handO.classList.add('is-loser'); }
        else { flash.textContent = 'PERDU…'; flash.classList.add('is-lose'); handM.classList.add('is-loser'); }
      }

      $$('.sfm-choice', board).forEach((b) => {
        b.classList.toggle('is-selected', b.dataset.choice === mine);
        b.disabled = !!mine || done;
      });

      const status = $('#sfm-status', board);
      if (!done) status.textContent = mine ? '🔒 Coup verrouillé — révélé dès que votre adversaire a choisi.' : '👉 Votre choix reste secret jusqu\'à la révélation.';
      else status.textContent = '';
    },

    reason(r, op) {
      return r === 'win' ? 'Votre coup bat celui de votre adversaire. Bien joué !' : 'Le coup de votre adversaire bat le vôtre.';
    },

    drawReason(S) {
      return S.match.end_reason === 'timeout'
        ? 'Aucun coup choisi à temps : égalité, engagements remboursés.'
        : 'Les deux coups sont identiques : égalité.';
    },
  };
})();
