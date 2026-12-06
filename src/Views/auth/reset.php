<?php
use DieEwigen\Core\Csrf;

$pageTitle = 'Neues Passwort';
require __DIR__ . '/partials/head.php';
?>

        <h1 class="auth-title">Neues Passwort</h1>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($valid): ?>
        <form method="POST" action="<?= url('/auth/reset') ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="t" value="<?= htmlspecialchars($token) ?>">
            <div class="form-group">
                <label for="password">Neues Passwort</label>
                <input type="password" id="password" name="password" autocomplete="new-password" required minlength="<?= (int)$minLen ?>" autofocus>
                <span class="form-hint">Mindestens <?= (int)$minLen ?> Zeichen</span>
            </div>
            <div class="form-group">
                <label for="password2">Neues Passwort wiederholen</label>
                <input type="password" id="password2" name="password_confirm" autocomplete="new-password" required minlength="<?= (int)$minLen ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-full btn-lg">Passwort speichern →</button>
            <p class="form-hint" style="margin-top:.6rem;">Alle angemeldeten Geräte werden dabei abgemeldet.</p>
        </form>
        <?php else: ?>
            <div class="alert alert-error">Der Link ist ungültig oder abgelaufen.</div>
            <div class="auth-footer"><a href="<?= url('/auth/forgot') ?>">Neuen Link anfordern</a></div>
        <?php endif; ?>

        <div class="auth-footer"><a href="<?= url('/auth/login') ?>">Zurück zur Anmeldung</a></div>

<?php require __DIR__ . '/partials/foot.php'; ?>
