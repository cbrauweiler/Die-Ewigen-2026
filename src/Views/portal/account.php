<?php
$pageTitle = 'Mein Konto';
require ROOT . '/src/Views/partials/header.php';
use DieEwigen\Core\Csrf;

$pw = '<div class="form-group"><label>Aktuelles Passwort</label><input type="password" name="current_password" required autocomplete="current-password"></div>';
?>

<div class="container" style="max-width:820px;">

    <div style="margin:1.5rem 0 1.5rem;">
        <h1 class="page-title">Mein Konto</h1>
        <p class="page-subtitle" style="margin-bottom:0;">
            Angemeldet als <strong><?= htmlspecialchars($account['username']) ?></strong> ·
            registriert am <?= date('d.m.Y', strtotime($account['created_at'])) ?>
            <?php if (!empty($account['last_login'])): ?> · letzter Login <?= date('d.m.Y H:i', strtotime($account['last_login'])) ?><?php endif; ?>
        </p>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="account-grid">
        <form method="POST" action="<?= url('/portal/account') ?>" class="card">
            <div class="card-title">Benutzername</div>
            <?= Csrf::field() ?><input type="hidden" name="action" value="username">
            <div class="form-group"><label>Neuer Benutzername</label>
                <input type="text" name="username" value="<?= htmlspecialchars($account['username']) ?>" minlength="3" maxlength="32" required></div>
            <?= $pw ?>
            <button type="submit" class="btn btn-primary">Speichern</button>
            <p class="form-hint" style="margin-top:0.6rem;">Gilt für den Login im Portal. Spielernamen auf den Servern ändern sich dadurch nicht.</p>
        </form>

        <form method="POST" action="<?= url('/portal/account') ?>" class="card">
            <div class="card-title">E-Mail-Adresse</div>
            <?= Csrf::field() ?><input type="hidden" name="action" value="email">
            <div class="form-group"><label>Neue E-Mail-Adresse</label>
                <input type="email" name="email" value="<?= htmlspecialchars($account['email']) ?>" required autocomplete="email"></div>
            <?= $pw ?>
            <button type="submit" class="btn btn-primary">Speichern</button>
        </form>

        <form method="POST" action="<?= url('/portal/account') ?>" class="card">
            <div class="card-title">Passwort</div>
            <?= Csrf::field() ?><input type="hidden" name="action" value="password">
            <?= $pw ?>
            <div class="form-group"><label>Neues Passwort</label>
                <input type="password" name="new_password" required minlength="8" autocomplete="new-password"></div>
            <div class="form-group"><label>Neues Passwort wiederholen</label>
                <input type="password" name="new_password_confirm" required minlength="8" autocomplete="new-password"></div>
            <button type="submit" class="btn btn-primary">Passwort ändern</button>
            <p class="form-hint" style="margin-top:0.6rem;">Andere angemeldete Geräte werden dabei abgemeldet.</p>
        </form>
    </div>

    <form method="POST" action="<?= url('/portal/account/delete') ?>" class="card account-danger"
          onsubmit="return confirm('Account wirklich endgültig löschen? Das lässt sich nicht rückgängig machen.');">
        <div class="card-title">⚠ Account löschen</div>
        <?= Csrf::field() ?>
        <p>
            Löscht deinen Portal-Account <strong>sofort und endgültig</strong>, zusammen mit deinen Spielern auf allen Servern
            (System, Flotten, Rohstoffe, Nachrichten, Allianzmitgliedschaft). Bist du Allianz-Leader, geht die Leitung an das nächste Mitglied über.
            <?php if ($servers): ?><br>Betroffene Server: <strong><?= htmlspecialchars(implode(', ', array_column($servers, 'name'))) ?></strong>.<?php endif; ?>
        </p>
        <p class="text-muted" style="font-size:0.82rem;">
            Willst du nur auf einem Server aufhören, nutze dort im Spiel unter Optionen den <strong>Löschmodus</strong>
            (7 Tage Bedenkzeit, abbrechbar).
        </p>
        <?php if ($isStaff): ?>
            <div class="alert alert-info">Dein Account hat Admin- oder Supporterrechte und kann nicht selbst gelöscht werden.</div>
        <?php else: ?>
        <div class="account-danger-fields">
            <?= $pw ?>
            <div class="form-group"><label>Zur Bestätigung <code>LÖSCHEN</code> eintippen</label>
                <input type="text" name="confirm" required autocomplete="off" pattern="LÖSCHEN"></div>
        </div>
        <button type="submit" class="btn btn-danger">Account endgültig löschen</button>
        <?php endif; ?>
    </form>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
