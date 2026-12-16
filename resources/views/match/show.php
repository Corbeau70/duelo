<?php
$gameSlug = preg_replace('/[^a-z0-9]/', '', (string) $game['slug']);
page_style('games/' . $gameSlug . '.css');
page_script('games/' . $gameSlug . '.js');
page_script('match.js');
?>
<div class="match" id="match" data-match-id="<?= (int) $matchId ?>" data-game="<?= e($game['slug']) ?>">
  <section class="duel" aria-label="Participants">
    <div class="pcard pcard-1" id="p1"></div>
    <div class="pot" aria-live="polite">
      <span class="pot-label">Récompense potentielle</span>
      <b class="pot-amount"><?= icon('coin', 'ic-coin') ?><span id="potAmount">—</span></b>
      <span class="pot-sub" id="potSub"></span>
    </div>
    <div class="pcard pcard-2" id="p2"></div>
  </section>

  <section class="stage">
    <div class="turn-banner" id="turnBanner" aria-live="polite">Connexion à la partie…</div>
    <div class="board-shell"><div class="board" id="board" role="group" aria-label="Plateau de <?= e($game['name']) ?>"></div></div>
    <div class="turn-timer" aria-hidden="true"><div class="timer-bar"><i id="timerBar"></i></div><span id="timerText"></span></div>
    <p class="conn-info" id="connInfo" aria-live="polite"></p>
    <div class="match-actions"><button class="btn btn-ghost btn-sm" id="abandonBtn" type="button"><?= icon('flag') ?> Abandonner</button></div>
  </section>

  <div class="intro" id="intro" hidden aria-live="assertive"></div>
  <div class="result-overlay" id="result" hidden></div>
  <button class="result-reopen" id="resultReopen" type="button" hidden><?= icon('trophy') ?> Résultats</button>
  <div class="rematch-pop" id="rematchPop" hidden role="alertdialog" aria-live="assertive"></div>
</div>
