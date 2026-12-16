<?php use App\Core\{Auth, Config}; ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e(!empty($title) ? $title . ' · ' . Config::get('app.name') : Config::get('app.name') . ' — Duels de jeux de société en ligne') ?></title>
<meta name="description" content="Affrontez des joueurs de votre niveau en temps réel, gagnez des Coins et grimpez dans les classements saisonniers.">
<meta name="theme-color" content="#070B16">
<meta name="color-scheme" content="dark">
<meta name="csrf-token" content="<?= e(Auth::csrf()) ?>">
<link rel="shortcut icon" href="public\uploads\logo\logo.webp" type="image/webp">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@500;600;700&family=Inter:wght@400;500;600&family=Carter+One&display=swap">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<?php foreach (page_styles() as $s): ?><link rel="stylesheet" href="<?= asset('css/' . $s) ?>">
<?php endforeach; ?>
