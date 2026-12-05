<?php $pageTitle = 'Anmelden'; ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Anmelden – Die Ewigen</title>
    <link rel="stylesheet" href="<?= url('/assets/css/main.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/theme.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
</head>
<body>

<div class="auth-wrapper">
    <div class="auth-box">

        <div class="auth-logo">
            <span class="auth-logo-text">DIE EWIGEN</span>
            <span class="auth-logo-sub">Das ultimative Strategie-Browsergame</span>
        </div>

        <h1 class="auth-title">Anmelden</h1>

        <?php
        $notice = $_GET['notice'] ?? '';
        if ($notice === 'vacation_on'): ?>
            <div class="alert alert-success">
                Urlaubsmodus aktiviert. Du wurdest abgemeldet. Frühestens nach 24 Stunden
                wieder deaktivierbar.
            </div>
        <?php elseif ($notice === 'deletion_on'): ?>
            <div class="alert alert-error" style="border-color:#7a1f1f;">
                Löschmodus aktiviert. Du wurdest abgemeldet. Sektor-1-Verschiebung in 24 Stunden,
                finale Löschung in 7 Tagen. Auf der Portalseite kannst du den Modus abbrechen.
            </div>
        <?php elseif ($notice === 'account_deleted'): ?>
            <div class="alert alert-success">
                Dein Account wurde gelöscht. Danke fürs Spielen!
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="<?= url('/auth/login') ?>">
            <div class="form-group">
                <label for="username">Benutzername oder E-Mail</label>
                <input type="text" id="username" name="username"
                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                       autocomplete="username" autofocus required>
            </div>

            <div class="form-group">
                <label for="password">Passwort</label>
                <input type="password" id="password" name="password"
                       autocomplete="current-password" required>
            </div>

            <button type="submit" class="btn btn-primary btn-full btn-lg">
                Anmelden →
            </button>
        </form>

        <div class="auth-footer">
            Noch kein Account? <a href="<?= url('/auth/register') ?>">Jetzt registrieren</a>
        </div>

    </div>
</div>

</body>
</html>
