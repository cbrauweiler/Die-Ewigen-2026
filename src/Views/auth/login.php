<?php
use DieEwigen\Core\Csrf;

$pageTitle = 'Anmelden';
require __DIR__ . '/partials/head.php';

$notices = [
    'vacation_on'     => ['success', 'Urlaubsmodus aktiviert. Du wurdest abgemeldet. Frühestens nach 24 Stunden wieder deaktivierbar.'],
    'deletion_on'     => ['error',   'Löschmodus aktiviert. Du wurdest abgemeldet. Sektor-1-Verschiebung in 24 Stunden, finale Löschung in 7 Tagen. Auf der Portalseite kannst du den Modus abbrechen.'],
    'account_deleted' => ['success', 'Dein Account wurde gelöscht. Danke fürs Spielen!'],
    'password_reset'  => ['success', 'Dein Passwort wurde geändert. Du kannst dich jetzt anmelden.'],
    'confirmed'       => ['success', 'E-Mail-Adresse bestätigt! Dein Passwort ist unterwegs in dein Postfach.'],
    'email_changed'   => ['success', 'Neue E-Mail-Adresse bestätigt.'],
    'mfa_expired'     => ['error',   'Die Anmeldung hat zu lange gedauert. Bitte erneut anmelden.'],
];
$notice = $notices[$_GET['notice'] ?? ''] ?? null;
?>

        <h1 class="auth-title">Anmelden</h1>

        <?php if ($notice): ?>
            <div class="alert alert-<?= $notice[0] ?>"><?= htmlspecialchars($notice[1]) ?></div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="<?= url('/auth/login') ?>">
            <?= Csrf::field() ?>
            <div class="form-group">
                <label for="username">Benutzername oder E-Mail</label>
                <input type="text" id="username" name="username"
                       autocomplete="username webauthn" autofocus required>
            </div>

            <div class="form-group">
                <label for="password" style="display:flex; justify-content:space-between; gap:.5rem;">
                    <span>Passwort</span>
                    <?php if ($mailOn): ?><a href="<?= url('/auth/forgot') ?>" class="auth-forgot">Passwort vergessen?</a><?php endif; ?>
                </label>
                <input type="password" id="password" name="password"
                       autocomplete="current-password" required>
            </div>

            <button type="submit" class="btn btn-primary btn-full btn-lg">
                Anmelden →
            </button>
        </form>

        <?php if ($passkeysOn): ?>
            <div id="passkey-wrap" hidden>
                <div class="auth-or"><span>oder</span></div>
                <button type="button" class="btn btn-outline btn-full" id="passkey-login">🔑 Mit Passkey anmelden</button>
            </div>
            <div class="alert alert-error" id="passkey-error" hidden style="margin-top:.75rem;"></div>
            <script src="<?= url('/assets/js/passkey.js') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>"></script>
            <script>
                Passkey.initLogin({
                    wrap: document.getElementById('passkey-wrap'),
                    button: document.getElementById('passkey-login'),
                    error: document.getElementById('passkey-error'),
                    optionsUrl: <?= json_encode(url('/auth/passkey/options')) ?>,
                    verifyUrl: <?= json_encode(url('/auth/passkey/login')) ?>,
                    csrf: <?= json_encode(Csrf::token()) ?>
                });
            </script>
        <?php endif; ?>

        <div class="auth-footer">
            <?php if ($registrationOpen): ?>Noch kein Account? <a href="<?= url('/auth/register') ?>">Jetzt registrieren</a><?php endif; ?>
        </div>

<?php require __DIR__ . '/partials/foot.php'; ?>
