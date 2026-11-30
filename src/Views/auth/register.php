<?php $pageTitle = 'Registrieren'; ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrieren – Die Ewigen</title>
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

        <h1 class="auth-title">Account erstellen</h1>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="<?= url('/auth/register') ?>">
            <div class="form-group">
                <label for="username">Benutzername</label>
                <input type="text" id="username" name="username"
                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                       autocomplete="username" autofocus required
                       minlength="3" maxlength="32"
                       pattern="[a-zA-Z0-9_\-äöüÄÖÜ]+">
                <span class="form-hint">3–32 Zeichen, Buchstaben, Zahlen, _ und -</span>
            </div>

            <div class="form-group">
                <label for="email">E-Mail-Adresse</label>
                <input type="email" id="email" name="email"
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                       autocomplete="email" required>
            </div>

            <div class="form-group">
                <label for="password">Passwort</label>
                <input type="password" id="password" name="password"
                       autocomplete="new-password" required minlength="8">
                <span class="form-hint">Mindestens 8 Zeichen</span>
            </div>

            <button type="submit" class="btn btn-primary btn-full btn-lg">
                Account erstellen →
            </button>
        </form>

        <div class="auth-footer">
            Bereits registriert? <a href="<?= url('/auth/login') ?>">Anmelden</a>
        </div>

    </div>
</div>

</body>
</html>
