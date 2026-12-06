<?php
use DieEwigen\Core\Csrf;

$pageTitle = 'Bestätigungscode';
require __DIR__ . '/partials/head.php';
?>

        <h1 class="auth-title">Zwei-Faktor-Anmeldung</h1>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="<?= url('/auth/mfa') ?>">
            <?= Csrf::field() ?>
            <div class="form-group">
                <label for="code">Code aus deiner Authenticator-App</label>
                <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code"
                       pattern="[0-9 ]{6,7}" maxlength="7" autofocus required class="mfa-code-input">
            </div>
            <button type="submit" class="btn btn-primary btn-full btn-lg">Bestätigen →</button>
        </form>

        <details class="auth-details">
            <summary>Kein Zugriff auf die App?</summary>
            <form method="POST" action="<?= url('/auth/mfa') ?>" style="margin-top:.75rem;">
                <?= Csrf::field() ?>
                <div class="form-group">
                    <label for="recovery">Wiederherstellungscode</label>
                    <input type="text" id="recovery" name="recovery" autocomplete="off" placeholder="xxxxx-xxxxx" maxlength="11">
                    <span class="form-hint">Jeder Code funktioniert nur einmal.</span>
                </div>
                <button type="submit" class="btn btn-outline btn-full">Mit Wiederherstellungscode anmelden</button>
            </form>
        </details>

        <div class="auth-footer"><a href="<?= url('/auth/logout') ?>">Abbrechen</a></div>

<?php require __DIR__ . '/partials/foot.php'; ?>
