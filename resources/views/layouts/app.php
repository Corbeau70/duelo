<?php
use App\Core\{Auth, Config, View};
$u = Auth::user();
$appName = Config::get('app.name');
$active = $activeNav ?? '';
$prog = \App\Services\ExperienceService::progress((int) $u['total_xp']);
$wallet = \App\Services\WalletService::summary((int) $u['id']);
$nav = [
    ['home',    'Accueil',     'home',   url('/')],
    ['ranking', 'Classement',  'trophy', url('classement')],
    ['shop',    'Boutique',    'bag',    url('boutique')],
    ['social',  'Social',      'users',  url('social')],
    ['wallet',  'Portefeuille', 'wallet', url('portefeuille')],
    ['profile', 'Profil',      'user',   url('profil')],
    ['settings', 'Paramètres', 'sliders', url('parametres')],
];
$bottom = ['home', 'ranking', 'shop', 'social', 'profile'];
?>
<!doctype html>
<html lang="fr">
<head>
<?= View::partial('head', ['title' => $title ?? '']) ?>
</head>
<body class="theme-app <?= e($bodyClass ?? '') ?>">
<?php include ROOT . '/resources/views/partials/icons.php'; ?>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="shell">
  <aside class="sidebar" aria-label="Navigation">
    <a class="brand" href="<?= url('/') ?>" aria-label="<?= e($appName) ?> — accueil"><?php include ROOT . '/resources/views/partials/logo.php'; ?><span class="brand-name"><?= e($appName) ?></span></a>
    <nav class="nav">
      <?php foreach ($nav as [$key, $label, $ic, $href]): ?>
        <a class="nav-item <?= $active === $key ? 'is-active' : '' ?>" href="<?= $href ?>" <?= $active === $key ? 'aria-current="page"' : '' ?>>
          <?= icon($ic) ?><span><?= e($label) ?></span>
          <?php if ($key === 'social'): ?><b class="nav-badge" data-bind="social-badge" hidden>0</b><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <div class="side-card">
        <div class="eyebrow">Saison en cours</div>
        <?php $s = \App\Services\RankingService::current(); $dl = max(0, (int) ceil((\App\Core\Util::ts($s['ends_at']) - time()) / 86400)); ?>
        <strong><?= e($s['name']) ?></strong>
        <span class="muted small"><?= $dl ?> jour<?= $dl > 1 ? 's' : '' ?> restant<?= $dl > 1 ? 's' : '' ?></span>
        <div class="tricolor" aria-hidden="true"></div>
      </div>
    </div>
  </aside>

  <div class="main-col">
    <header class="topbar">
      <a class="brand brand-mobile" href="<?= url('/') ?>" aria-label="Accueil"><?php include ROOT . '/resources/views/partials/logo.php'; ?></a>
      <div class="topbar-spacer"></div>
      <a class="chip level-chip" href="<?= url('profil') ?>" title="<?= $prog['xp_into_level'] ?> / <?= $prog['xp_needed'] ?> XP">
        <?= avatar($u, 'sm') ?>
        <span class="level-meta">
          <span class="level-name"><?= e($u['username']) ?></span>
          <span class="level-line"><b>Niv. <span data-bind="level"><?= $prog['level'] ?></span></b>
            <span class="xpbar" role="progressbar" aria-label="Progression d'expérience" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $prog['percent'] ?>"><i data-bind="xp-bar" style="width:<?= $prog['percent'] ?>%"></i></span>
            <small class="xp-text"><span data-bind="xp-into"><?= $prog['xp_into_level'] ?></span>/<span data-bind="xp-need"><?= $prog['xp_needed'] ?></span></small>
          </span>
        </span>
      </a>
      <a class="chip coin-chip" href="<?= url('portefeuille') ?>" title="Ravs disponibles" aria-label="Solde : <?= coins($wallet['available']) ?> Ravs">
        <?= icon('coin', 'ic-coin') ?><b data-bind="coins"><?= coins($wallet['available']) ?></b>
      </a>
      <div class="menu-wrap">
        <button class="icon-btn" id="notifBtn" type="button" aria-label="Notifications" aria-haspopup="true" aria-expanded="false">
          <?= icon('bell') ?><b class="badge-dot" data-bind="notif-badge" hidden>0</b>
        </button>
        <div class="popover" id="notifPanel" hidden role="region" aria-label="Notifications">
          <div class="popover-head"><strong>Notifications</strong><button class="link-btn" id="notifRead" type="button">Tout marquer comme lu</button></div>
          <div class="popover-body" id="notifList"><p class="muted small pad">Chargement…</p></div>
        </div>
      </div>
      <div class="menu-wrap">
        <button class="icon-btn" id="userBtn" type="button" aria-label="Menu du compte" aria-haspopup="true" aria-expanded="false"><?= icon('chevron-down') ?></button>
        <div class="popover popover-sm" id="userPanel" hidden>
          <a class="menu-link" href="<?= url('profil') ?>"><?= icon('user') ?> Mon profil</a>
          <a class="menu-link" href="<?= url('parametres') ?>"><?= icon('sliders') ?> Paramètres</a>
          <button class="menu-link" id="logoutBtn" type="button"><?= icon('logout') ?> Se déconnecter</button>
        </div>
      </div>
    </header>

    <div id="activityBar" class="activity-bar" hidden></div>
    <main id="main" class="page"><?= $content ?></main>
  </div>
</div>

<nav class="bottom-nav" aria-label="Navigation mobile">
  <?php foreach ($nav as [$key, $label, $ic, $href]): if (!in_array($key, $bottom, true)) continue; ?>
    <a class="bn-item <?= $active === $key ? 'is-active' : '' ?>" href="<?= $href ?>"><?= icon($ic) ?><span><?= e($label) ?></span>
      <?php if ($key === 'social'): ?><b class="nav-badge" data-bind="social-badge" hidden>0</b><?php endif; ?></a>
  <?php endforeach; ?>
</nav>

<div id="queueOverlay" class="queue-overlay" hidden></div>
<div id="toasts" class="toasts" aria-live="polite" aria-atomic="false"></div>
<?= View::partial('boot') ?>
<script src="<?= asset('js/app.js') ?>" defer></script>
<?php foreach (page_scripts() as $s): ?><script src="<?= asset('js/' . $s) ?>" defer></script><?php endforeach; ?>
</body>
</html>
