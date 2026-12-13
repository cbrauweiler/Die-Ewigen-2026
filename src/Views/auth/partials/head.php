<?php
/** Gemeinsamer Kopf der Anmeldeseiten. Erwartet $pageTitle. */
$__v = \DieEwigen\Core\Updater::currentVersion();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require ROOT . '/src/Views/partials/pwa_head.php'; ?>
    <title><?= htmlspecialchars($pageTitle ?? 'Die Ewigen') ?> – Die Ewigen</title>
    <link rel="stylesheet" href="<?= url('/assets/css/main.css') ?>?v=<?= $__v ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/theme.css') ?>?v=<?= $__v ?>">
</head>
<body>
<?php require ROOT . '/src/Views/partials/battle_bg.php'; ?>

<div class="auth-wrapper">
    <div class="auth-box">

        <div class="auth-logo">
            <span class="auth-logo-text">DIE EWIGEN</span>
            <span class="auth-logo-sub">Das ultimative Strategie-Browsergame</span>
        </div>
