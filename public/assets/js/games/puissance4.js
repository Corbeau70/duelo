/* Puissance 4 — adaptateur de plateau pour match.js (window.MatchGame) */
(() => {
  'use strict';
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  let board = null, ctx = null;

  function lowestEmpty(c) {
    const cells = $$('.cell', $$('.col', board)[c]);
    for (let r = 5; r >= 0; r--) if (!cells[r].firstElementChild) return cells[r];
    return null;
  }

  window.MatchGame = {
    canPlay(S, me) { return S.turn_user_id === me; },

    build(el, c) {
      board = el; ctx = c;
      const col = ctx.mine() && ctx.mine().index === 1 ? 'var(--gold)' : 'var(--ruby)';
      for (let i = 0; i < 7; i++) {
        const b = document.createElement('button'); b.type = 'button'; b.className = 'col'; b.dataset.c = i; b.setAttribute('aria-label', `Colonne ${i + 1}`);
        for (let r = 0; r < 6; r++) { const cell = document.createElement('div'); cell.className = 'cell'; cell.dataset.r = r; b.appendChild(cell); }
        const showPrev = () => { if (b.disabled) return; const cell = lowestEmpty(i); if (cell) { cell.style.setProperty('--pv', col); cell.classList.add('preview'); } };
        const hidePrev = () => $$('.cell.preview', board).forEach((x) => x.classList.remove('preview'));
        b.addEventListener('pointerenter', showPrev); b.addEventListener('pointerleave', hidePrev); b.addEventListener('focus', showPrev); b.addEventListener('blur', hidePrev);
        b.addEventListener('click', () => ctx.play({ column: i }));
        b.addEventListener('keydown', (e) => {
          if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { const n = $$('.col', board)[i + (e.key === 'ArrowRight' ? 1 : -1)]; if (n) { e.preventDefault(); n.focus(); } }
        });
        board.appendChild(b);
      }
      document.addEventListener('keydown', (e) => {
        if (/^[1-7]$/.test(e.key) && !e.ctrlKey && !e.metaKey && !e.target.closest('input,textarea')) ctx.play({ column: +e.key - 1 });
      });
    },

    render(st, first, el, c) {
      if (!board) return;
      const cols = $$('.col', board);
      const win = new Set((st.line || []).map((x) => x.join(',')));
      cols.forEach((col, i) => {
        $$('.cell', col).forEach((cell, r) => {
          const v = st.board[r][i]; let d = cell.firstElementChild;
          if (v && !d) { d = document.createElement('span'); d.className = `disc disc-${v}${first ? ' still' : ''}`; d.style.setProperty('--row', r); cell.appendChild(d); }
          if (d) {
            d.classList.toggle('last', !!st.last && st.last[0] === r && st.last[1] === i);
            d.classList.toggle('win', win.has(r + ',' + i));
          }
        });
        col.disabled = !ctx.canPlay() || st.board[0][i] !== 0;
      });
    },

    reason(r, op) { return r === 'win' ? 'Quatre jetons alignés. Bien joué !' : `${op} a aligné quatre jetons.`; },
  };
})();
