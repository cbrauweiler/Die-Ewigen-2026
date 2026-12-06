<?php
use DieEwigen\Core\Csrf;

$pageTitle = 'Passwort vergessen';
require __DIR__ . '/partials/head.php';
?>

        <h1 class="auth-title">Passwort vergessen</h1>

        <?php if (!empty($sent)): ?>
            <div class="alert alert-success">
                Falls ein Account mit diesen Angaben existiert, haben wir dir einen Link zum Zurücksetzen geschickt.
                Er ist eine Stunde gültig. Schau auch im Spam-Ordner nach.
            </div>
        <?php else: ?>
            <p class="text-muted" style="margin-bottom:1rem;">Gib deinen Benutzernamen oder deine E-Mail-Adresse ein. Wir schicken dir einen Link, mit dem du ein neues Passwort setzen kannst.</p>
            <form method="POST" action="<?= url('/auth/forgot') ?>">
                <?= Csrf::field() ?>
                <div class="form-group">
                    <label for="login">Benutzername oder E-Mail</label>
                    <input type="text" id="login" name="login" autocomplete="username" autofocus required>
                </div>
                <button type="submit" class="btn btn-primary btn-full btn-lg">Link anfordern →</button>
            </form>
        <?php endif; ?>

        <div class="auth-footer"><a href="<?= url('/auth/login') ?>">Zurück zur Anmeldung</a></div>

<?php require __DIR__ . '/partials/foot.php'; ?>
