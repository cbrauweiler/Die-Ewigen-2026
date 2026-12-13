<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require ROOT . '/src/Views/partials/pwa_head.php'; ?>
    <title>404 – Die Ewigen</title>
    <link rel="stylesheet" href="<?= url('/assets/css/main.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/theme.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
</head>
<body>
<div class="flex-center" style="min-height:100vh; flex-direction:column; gap:1rem; position:relative; z-index:1;">
    <div style="font-family:var(--font-display); font-size:5rem; font-weight:900; color:var(--border-bright); letter-spacing:0.1em;">404</div>
    <p class="text-dim">Diese Seite existiert nicht im Universum der Ewigen.</p>
    <a href="<?= url('/portal') ?>" class="btn btn-outline">Zurück zum Portal</a>
</div>
</body>
</html>
