<?php use App\Core\Config; $appName = Config::get('app.name'); ?>
<!doctype html>
<html lang="fr">
<head>
<?= App\Core\View::partial('head', ['title' => $title ?? '']) ?>
</head>
<body class="theme-public <?= e($bodyClass ?? '') ?>">
<?php include ROOT . '/resources/views/partials/icons.php'; ?>
<a class="skip-link" href="#main">Aller au contenu</a>
<header class="pub-header">
  <div class="pub-header-in">
    <a class="brand" href="<?= url('/') ?>" aria-label="<?= e($appName) ?> — accueil"><?php include ROOT . '/resources/views/partials/logo.php'; ?><span class="brand-name"><?= e($appName) ?></span></a>
    <nav class="pub-nav" aria-label="Navigation principale">
      <a href="<?= url('/') ?>#jeux">Jeux</a>
      <a href="<?= url('/') ?>#files">Files</a>
      <a href="<?= url('/') ?>#fonctionnement">Comment ça marche</a>
    </nav>
    <div class="pub-actions">
      <a class="btn btn-primary btn-sm" href="<?= url('connexion') ?>">Connexion</a>
      <a class="btn btn-ghost btn-sm" href="<?= url('inscription') ?>">Créer un compte</a>
    </div>
  </div>
  <div class="tricolor" aria-hidden="true"></div>
</header>
<main id="main" class="pub-main"><?= $content ?></main>
<footer class="pub-footer">
  <div class="pub-footer-in">
    <div>
      <a class="brand" href="<?= url('/') ?>"><?php include ROOT . '/resources/views/partials/logo.php'; ?><span class="brand-name"><?= e($appName) ?></span></a>
      <p class="muted small">Plateforme de jeux de société en ligne et de défis compétitifs.</p>
    </div>
    <p class="muted small legal">
      <?= icon('info', 'ic-sm') ?>
      Les achats de Coins et les parties avec engagement sont soumis à une validation juridique préalable au Gabon.
      Les paiements affichés ici sont <strong>simulés</strong> (aucun débit réel).
      <a href="<?= url('conditions') ?>">Conditions d'utilisation</a>
    </p>
  </div>
</footer>
<div id="toasts" class="toasts" aria-live="polite" aria-atomic="false"></div>
<?= App\Core\View::partial('boot') ?>
<script src="<?= asset('js/app.js') ?>" defer></script>
<?php foreach (page_scripts() as $s): ?><script src="<?= asset('js/' . $s) ?>" defer></script><?php endforeach; ?>
</body>
</html>
