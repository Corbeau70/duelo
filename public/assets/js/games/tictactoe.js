/* Tik Tak Toe (morpion 3 × 3) — adaptateur de plateau pour match.js (window.MatchGame)
   X pour le joueur 1 (doré), O pour le joueur 2 (rubis), alternance serveur. */
(() => {
  'use strict';
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const $ = (s, r = document) => r.querySelector(s);
  let board = null, ctx = null;

  window.MatchGame = {
    canPlay(S, me) { return S.turn_user_id === me; },

    build(el, c) {
      board = el; ctx = c;
      board.classList.add('ttt');
      board.innerHTML = '<div class="ttt-grid" role="grid" aria-label="Grille de morpion"></div>'
        + '<div class="ttt-legend"><span class="ttt-sym ttt-x">✕</span> joueur 1 <i class="ttt-sep">·</i> <span class="ttt-sym ttt-o">◯</span> joueur 2</div>';
      const grid = $('.ttt-grid', board);
      for (let r = 0; r < 3; r++) {
        for (let k = 0; k < 3; k++) {
          const b = document.createElement('button');
          b.type = 'button'; b.className = 'ttt-cell'; b.dataset.r = r; b.dataset.c = k;
          b.setAttribute('aria-label', `Case ${r + 1}-${k + 1}`);
          b.addEventListener('click', () => ctx.play({ row: r, col: k }));
          grid.appendChild(b);
        }
      }
    },

    render(st, first, el, c) {
      if (!board) return;
      const grid = $('.ttt-grid', board);
      const win = new Set((st.line || []).map((x) => x.join(',')));
      const mineIdx = ctx.mine() && ctx.mine().index === 1 ? 1 : 2;
      $$('.ttt-cell', grid).forEach((cell) => {
        const r = +cell.dataset.r, k = +cell.dataset.c;
        const v = st.board[r][k];
        cell.innerHTML = v === 1 ? '<span class="ttt-mark ttt-x">✕</span>' : v === 2 ? '<span class="ttt-mark ttt-o">◯</span>' : '';
        cell.classList.toggle('taken', !!v);
        cell.classList.toggle('win', win.has(r + ',' + k));
        cell.classList.toggle('last', !!st.last && st.last[0] === r && st.last[1] === k && !win.size);
        cell.classList.toggle('mine', v === mineIdx);
        cell.disabled = !ctx.canPlay() || !!v;
      });
      grid.classList.toggle('my-turn', ctx.canPlay());
    },

    reason(r, op) { return r === 'win' ? 'Trois symboles alignés. Bien joué !' : `${op} a aligné trois symboles.`; },
  };
})();
