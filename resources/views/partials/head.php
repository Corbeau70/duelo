<?php use App\Core\{Auth, Config}; ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e(!empty($title) ? $title . ' · ' . Config::get('app.name') : Config::get('app.name') . ' — Duels de jeux de société en ligne') ?></title>
<meta name="description" content="Affrontez des joueurs de votre niveau en temps réel, gagnez des Coins et grimpez dans les classements saisonniers.">
<meta name="theme-color" content="#070B16">
<meta name="color-scheme" content="dark">
<meta name="csrf-token" content="<?= e(Auth::csrf()) ?>">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 40 40'%3E%3Crect width='40' height='40' rx='11' fill='%230B1430'/%3E%3Ccircle cx='14' cy='14' r='6' fill='%23FFCB3D'/%3E%3Ccircle cx='26.5' cy='26.5' r='6' fill='%2319D395'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@500;600;700&family=Inter:wght@400;500;600&family=Carter+One&display=swap">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<?php foreach (page_styles() as $s): ?><link rel="stylesheet" href="<?= asset('css/' . $s) ?>">
<?php endforeach; ?>
