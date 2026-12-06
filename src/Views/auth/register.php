<?php
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Legal;

$pageTitle = 'Registrieren';
require __DIR__ . '/partials/head.php';
$old = $old ?? [];
?>

        <h1 class="auth-title">Account erstellen</h1>

        <?php if (!$registrationOpen): ?>
            <div class="alert alert-error">Die Registrierung ist derzeit geschlossen.</div>
        <?php else: ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="<?= url('/auth/register') ?>">
            <?= Csrf::field() ?>
            <div class="form-group">
                <label for="username">Benutzername</label>
                <input type="text" id="username" name="username"
                       value="<?= htmlspecialchars($old['username'] ?? '') ?>"
                       autocomplete="username" autofocus required
                       minlength="3" maxlength="32"
                       pattern="[a-zA-Z0-9_\-äöüÄÖÜ]+">
                <span class="form-hint">3–32 Zeichen, Buchstaben, Zahlen, _ und -</span>
            </div>

            <div class="form-group">
                <label for="email">E-Mail-Adresse</label>
                <input type="email" id="email" name="email"
                       value="<?= htmlspecialchars($old['email'] ?? '') ?>"
                       autocomplete="email" required>
                <?php if ($optIn): ?>
                    <span class="form-hint">Du bekommst einen Bestätigungslink und danach dein Passwort per Mail.</span>
                <?php endif; ?>
            </div>

            <?php if (!$optIn): ?>
            <div class="form-group">
                <label for="password">Passwort</label>
                <input type="password" id="password" name="password"
                       autocomplete="new-password" required minlength="8">
                <span class="form-hint">Mindestens 8 Zeichen</span>
            </div>
            <?php endif; ?>

            <div class="form-group auth-checks">
                <?php if ($optIn): ?>
                <label class="check-line"><input type="checkbox" name="notify_round" value="1" <?= !empty($old['notify_round']) ? 'checked' : '' ?>>
                    <span>Erinnerung per Mail, wenn eine neue Runde startet</span></label>
                <label class="check-line"><input type="checkbox" name="notify_newsletter" value="1" <?= !empty($old['notify_newsletter']) ? 'checked' : '' ?>>
                    <span>Newsletter mit Neuigkeiten zum Spiel</span></label>
                <?php endif; ?>
                <?php if (Legal::hasPrivacy()): ?>
                <label class="check-line"><input type="checkbox" name="privacy" value="1" required>
                    <span>Ich habe die <a href="<?= url('/datenschutz') ?>" target="_blank">Datenschutzerklärung</a> gelesen.</span></label>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary btn-full btn-lg">
                Account erstellen →
            </button>
        </form>
        <?php endif; ?>

        <div class="auth-footer">
            Bereits registriert? <a href="<?= url('/auth/login') ?>">Anmelden</a>
        </div>

<?php require __DIR__ . '/partials/foot.php'; ?>
