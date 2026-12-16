<?php page_script('social.js'); ?>
<header class="page-head"><div><span class="eyebrow">Social</span><h1>Amis &amp; messages</h1></div></header>
<div class="social" id="social" data-games="<?= json_attr($games) ?>">
  <section class="card friends-col" aria-label="Amis">
    <div class="tabs" role="tablist" aria-label="Sections sociales">
      <button class="tab is-active" role="tab" type="button" data-tab="friends" aria-selected="true">Amis</button>
      <button class="tab" role="tab" type="button" data-tab="requests" aria-selected="false">Demandes <b class="count" id="reqCount" hidden>0</b></button>
      <button class="tab" role="tab" type="button" data-tab="search" aria-selected="false">Rechercher</button>
    </div>
    <div class="tabpanel" id="panel-friends" role="tabpanel"><ul class="people" id="friendList"><li class="muted pad">Chargement…</li></ul></div>
    <div class="tabpanel" id="panel-requests" role="tabpanel" hidden><ul class="people" id="reqList"></ul></div>
    <div class="tabpanel" id="panel-search" role="tabpanel" hidden>
      <label class="search" for="friendSearch"><?= icon('search') ?><input id="friendSearch" type="search" placeholder="Pseudonyme du joueur…" autocomplete="off"></label>
      <ul class="people" id="searchList"><li class="muted small pad">Saisissez au moins 2 caractères.</li></ul>
    </div>
  </section>

  <section class="card chat-col" id="chat" aria-label="Conversation">
    <div class="chat-empty" id="chatEmpty"><?= icon('chat') ?><h2>Vos conversations</h2><p class="muted">Sélectionnez un ami pour discuter ou l'inviter à jouer. La messagerie est réservée aux amis qui ont accepté la demande.</p></div>
    <div class="chat-pane" id="chatPane" hidden>
      <header class="chat-head">
        <button class="icon-btn chat-back" type="button" id="chatBack" aria-label="Retour à la liste"><?= icon('chevron-left') ?></button>
        <div class="chat-who" id="chatWho"></div>
        <div class="chat-tools"><button class="btn btn-primary btn-sm" type="button" id="inviteBtn"><?= icon('swords') ?> Inviter à jouer</button></div>
      </header>
      <div class="msgs" id="msgs" role="log" aria-live="polite"></div>
      <form class="composer" id="composer" autocomplete="off">
        <input id="msgInput" type="text" maxlength="1000" placeholder="Écrire un message…" aria-label="Message">
        <button class="btn btn-primary" type="submit" aria-label="Envoyer"><?= icon('send') ?></button>
      </form>
    </div>
  </section>
</div>

<dialog id="inviteDialog" class="dialog" aria-labelledby="invTitle"><div class="dialog-in">
  <h2 id="invTitle">Inviter à jouer</h2>
  <p class="muted" id="invSub">Choisissez le jeu, puis la file : les deux joueurs doivent remplir ses conditions d'accès.</p>
  <div class="invite-games" id="inviteGames" role="listbox" aria-label="Choix du jeu"></div>
  <div class="invite-queues" id="inviteQueues" hidden></div>
  <p class="form-error" id="inviteError" role="alert"></p>
  <div class="dialog-actions">
    <button class="btn btn-ghost" type="button" id="inviteBack" hidden><?= icon('chevron-left') ?> Autre jeu</button>
    <button class="btn btn-ghost" type="button" data-close>Annuler</button>
  </div>
</div></dialog>
