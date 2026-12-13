<?php
$pageTitle = 'Mein Konto';
$battleBg = true;   // animierter Kampf-Hintergrund (partials/battle_bg.php)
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
            <?php if (!empty($pendingEmail)): ?>
                <p class="form-hint" style="margin-top:0.6rem;">Wartet auf Bestätigung: <strong><?= htmlspecialchars($pendingEmail) ?></strong></p>
            <?php elseif ($mailOn): ?>
                <p class="form-hint" style="margin-top:0.6rem;">Die neue Adresse gilt erst nach Klick auf den Bestätigungslink.</p>
            <?php endif; ?>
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

    <div class="account-grid">
        <form method="POST" action="<?= url('/portal/account/notify') ?>" class="card" id="notify">
            <div class="card-title">📬 Benachrichtigungen</div>
            <?= Csrf::field() ?>
            <label class="check-line"><input type="checkbox" name="notify_round" value="1" <?= !empty($account['notify_round']) ? 'checked' : '' ?>>
                <span><strong>Neue Runde</strong> – Mail, wenn auf einem Server eine neue Runde startet</span></label>
            <label class="check-line"><input type="checkbox" name="notify_newsletter" value="1" <?= !empty($account['notify_newsletter']) ? 'checked' : '' ?>>
                <span><strong>Newsletter</strong> – Neuigkeiten und größere Updates</span></label>
            <button type="submit" class="btn btn-primary" style="margin-top:.5rem;">Speichern</button>
            <p class="form-hint" style="margin-top:0.6rem;">
                <?php if (!$mailOn): ?>Der Mailversand ist auf dieser Installation noch nicht eingerichtet.
                <?php else: ?>Abbestellen geht jederzeit hier oder über den Link in jeder Mail.<?php endif; ?>
                Mails zu deinem Konto (Passwort, Sicherheit) bekommst du immer.
            </p>
        </form>

        <form method="POST" action="<?= url('/portal/account/export') ?>" class="card" id="export">
            <div class="card-title">📦 Datenauszug</div>
            <?= Csrf::field() ?>
            <p class="text-muted" style="font-size:.85rem; line-height:1.5; margin:0 0 1rem;">
                Alle zu deinem Account gespeicherten Daten als JSON-Datei: Konto, Anmeldungen und Protokoll,
                Spielerdaten aller Server, Nachrichten und Chat.
            </p>
            <?= $pw ?>
            <button type="submit" class="btn btn-outline">Herunterladen</button>
        </form>
    </div>

    <?php if ($attack !== null): ?>
    <div class="card" id="attack">
        <div class="card-title">🔔 Benachrichtigungen</div>
        <p class="text-muted" style="font-size:.85rem; line-height:1.5; margin:0 0 1rem;">
            <strong>⚔ Angriffswarnung:</strong> Sobald deine Scanner einen Angriff auf dein System entdecken, sagen wir dir auch außerhalb des Spiels Bescheid –
            mit Herkunft, Schiffszahl und ungefährer Einschlagszeit. Mehrere Flotten kurz hintereinander kommen als eine Meldung.
        </p>
        <form method="POST" action="<?= url('/portal/account/attack') ?>">
            <?= Csrf::field() ?>
            <label class="check-line"><input type="checkbox" name="attack_push" value="1" <?= !empty($attack['notify_attack_push']) ? 'checked' : '' ?>>
                <span><strong>Browser-Push</strong> – auf jedem Gerät, das du unten einschaltest (auch bei geschlossenem Tab)</span></label>
            <label class="check-line"><input type="checkbox" name="attack_mail" value="1" <?= !empty($attack['notify_attack_mail']) ? 'checked' : '' ?> <?= $mailOn ? '' : 'disabled' ?>>
                <span><strong>E-Mail</strong> an deine bestätigte Adresse<?= $mailOn ? '' : ' (Mailversand hier nicht eingerichtet)' ?></span></label>
            <div class="form-group" style="margin-top:.6rem;"><label>Discord-Webhook (optional)</label>
                <input type="url" name="discord_webhook" maxlength="255" placeholder="https://discord.com/api/webhooks/…"
                       value="<?= htmlspecialchars((string)($attack['notify_discord_webhook'] ?? '')) ?>" autocomplete="off">
                <p class="form-hint">Discord → Servereinstellungen → Integrationen → Webhooks → „Webhook-URL kopieren“. Ideal für einen privaten Kanal oder euren Allianzserver.</p>
            </div>
            <?php if (!empty($pushKinds)): ?>
            <div class="card-title" style="font-size:.95rem; margin-top:1rem;">Weitere Meldungen per Browser-Push</div>
            <p class="form-hint" style="margin:0 0 .4rem;">Nur auf Geräten, die du unten für Push eingeschaltet hast. Mehrere Meldungen kurz hintereinander kommen gebündelt.</p>
            <?php $hints = ['battle' => 'Ergebnis jedes Kampfs, an dem du beteiligt warst – Angriff, Verteidigung oder als Verbündeter',
                            'hyperfunk' => 'Direktnachrichten, Sektor- und Allianz-Funksprüche',
                            'mention' => '@DeinName in einem Chatkanal, den du lesen kannst']; ?>
            <?php foreach ($pushKinds as $kind => $k): ?>
            <label class="check-line"><input type="checkbox" name="push_<?= $kind ?>" value="1" <?= !empty($attack[$k['col']]) ? 'checked' : '' ?>>
                <span><strong><?= htmlspecialchars($k['label']) ?></strong> – <?= htmlspecialchars($hints[$kind] ?? '') ?></span></label>
            <?php endforeach; ?>
            <?php endif; ?>
            <label class="check-line" style="margin-top:.6rem;"><input type="checkbox" name="attack_offline" value="1" <?= !empty($attack['notify_attack_offline']) ? 'checked' : '' ?>>
                <span>Alle Meldungen nur, wenn ich gerade nicht spiele (letzte Aktivität vor mehr als <?= \DieEwigen\Core\AttackNotify::ONLINE_MIN ?> Minuten)</span></label>
            <div class="btn-row" style="margin-top:.6rem;">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <button type="submit" class="btn btn-outline" formaction="<?= url('/portal/account/attack/test') ?>">Testwarnung senden</button>
            </div>
        </form>

        <div class="push-devices" style="margin-top:1.25rem;">
            <div class="card-title" style="font-size:.95rem;">Geräte für Browser-Push</div>
            <?php if ($pushSubs): ?>
                <ul class="passkey-list">
                    <?php foreach ($pushSubs as $ps):
                        $ua = (string)$ps['user_agent'];
                        $dev = preg_match('~Android~', $ua) ? 'Android' : (preg_match('~iPhone|iPad~', $ua) ? 'iPhone/iPad'
                             : (preg_match('~Windows~', $ua) ? 'Windows' : (preg_match('~Mac OS~', $ua) ? 'Mac' : (preg_match('~Linux~', $ua) ? 'Linux' : 'Gerät'))));
                        $br  = preg_match('~Edg/~', $ua) ? 'Edge' : (preg_match('~Firefox/~', $ua) ? 'Firefox'
                             : (preg_match('~Chrome/~', $ua) ? 'Chrome' : (preg_match('~Safari/~', $ua) ? 'Safari' : '')));
                    ?>
                    <li>
                        <div>
                            <strong><?= htmlspecialchars(trim($br . ' · ' . $dev, ' ·')) ?></strong>
                            <span class="text-xs text-muted">seit <?= date('d.m.Y', strtotime($ps['created_at'])) ?>
                                <?php if ($ps['last_used_at']): ?> · zuletzt <?= date('d.m.Y H:i', strtotime($ps['last_used_at'])) ?><?php endif; ?>
                                <?php if ($ps['last_error']): ?> · <span class="text-red">Fehler: <?= htmlspecialchars($ps['last_error']) ?></span><?php endif; ?></span>
                        </div>
                        <form method="POST" action="<?= url('/portal/account/push/' . (int)$ps['id'] . '/delete') ?>">
                            <?= Csrf::field() ?>
                            <button type="submit" class="btn btn-sm btn-outline" title="Entfernen">✕</button>
                        </form>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="text-muted" style="font-size:.85rem;">Noch kein Gerät eingeschaltet.</p>
            <?php endif; ?>
            <?php if ($pushKey): ?>
                <button type="button" class="btn btn-outline" id="push-toggle" hidden></button>
                <p class="form-hint" id="push-status" style="margin-top:.5rem;"></p>
                <script src="<?= url('/assets/js/push.js') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>"></script>
                <script>
                    AttackPush.init({
                        button: document.getElementById('push-toggle'),
                        status: document.getElementById('push-status'),
                        key: <?= json_encode($pushKey) ?>,
                        swUrl: <?= json_encode(url('/sw.js')) ?>,
                        scope: <?= json_encode(rtrim(url('/'), '/') . '/') ?>,
                        subscribeUrl: <?= json_encode(url('/portal/account/push/subscribe')) ?>,
                        unsubscribeUrl: <?= json_encode(url('/portal/account/push/unsubscribe')) ?>,
                        csrf: <?= json_encode(Csrf::token()) ?>
                    });
                </script>
            <?php else: ?>
                <div class="alert alert-info" style="font-size:.85rem;">Browser-Push ist auf diesem Server nicht verfügbar (PHP-Erweiterung openssl fehlt).</div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <h2 class="account-section-title">🔐 Anmeldung absichern</h2>
    <div class="account-grid">
        <div class="card" id="mfa">
            <div class="card-title">Authenticator-App
                <?php if ($mfaEnabled): ?><span class="badge badge-active">aktiv</span><?php endif; ?></div>

            <?php if ($recoveryCodes): ?>
                <div class="alert alert-info">
                    <strong>Deine Wiederherstellungscodes</strong> – jetzt sicher aufbewahren, sie werden nur einmal angezeigt.
                    Jeder Code ersetzt einmal den App-Code.
                    <pre class="recovery-codes"><?= htmlspecialchars(implode("\n", $recoveryCodes)) ?></pre>
                </div>
            <?php endif; ?>

            <?php if ($mfaEnabled): ?>
                <p class="text-muted" style="font-size:.85rem; margin:0 0 1rem;">Bei der Anmeldung mit Passwort fragen wir zusätzlich nach dem 6-stelligen Code.
                    Offene Wiederherstellungscodes: <strong><?= (int)$recoveryLeft ?></strong></p>
                <form method="POST" action="<?= url('/portal/account/mfa/recovery') ?>">
                    <?= Csrf::field() ?><?= $pw ?>
                    <div class="btn-row">
                        <button type="submit" class="btn btn-outline">Neue Codes erzeugen</button>
                        <button type="submit" class="btn btn-danger" formaction="<?= url('/portal/account/mfa/disable') ?>"
                                onclick="return confirm('Zwei-Faktor-Anmeldung wirklich ausschalten?');">Ausschalten</button>
                    </div>
                </form>
            <?php elseif ($totpSetup): ?>
                <ol class="mfa-steps">
                    <li>Scanne den QR-Code mit einer Authenticator-App (z. B. Aegis, 2FAS, Google/Microsoft Authenticator, 1Password).</li>
                    <li>Gib den angezeigten 6-stelligen Code ein.</li>
                </ol>
                <div class="mfa-qr" id="mfa-qr" data-uri="<?= htmlspecialchars($totpUri) ?>"></div>
                <p class="form-hint" style="text-align:center;">Manuell: <code class="mfa-secret"><?= htmlspecialchars(trim(chunk_split($totpSetup, 4, ' '))) ?></code></p>
                <form method="POST" action="<?= url('/portal/account/mfa/enable') ?>">
                    <?= Csrf::field() ?>
                    <div class="form-group"><label>Code aus der App</label>
                        <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required class="mfa-code-input"></div>
                    <div class="btn-row">
                        <button type="submit" class="btn btn-primary">Aktivieren</button>
                        <button type="submit" class="btn btn-outline" formaction="<?= url('/portal/account/mfa/cancel') ?>" formnovalidate>Abbrechen</button>
                    </div>
                </form>
                <script src="<?= url('/assets/js/vendor/qrcode.js') ?>"></script>
                <script>
                    (function () {
                        var el = document.getElementById('mfa-qr');
                        var qr = qrcode(0, 'M');
                        qr.addData(el.dataset.uri);
                        qr.make();
                        el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 4, scalable: true });
                    })();
                </script>
            <?php else: ?>
                <p class="text-muted" style="font-size:.85rem; margin:0 0 1rem;">Zusätzlich zum Passwort ein Code aus einer App auf deinem Handy – schützt deinen Account, auch wenn jemand dein Passwort kennt.</p>
                <form method="POST" action="<?= url('/portal/account/mfa/setup') ?>">
                    <?= Csrf::field() ?><?= $pw ?>
                    <button type="submit" class="btn btn-primary">Einrichten</button>
                </form>
            <?php endif; ?>
        </div>

        <div class="card" id="passkeys">
            <div class="card-title">Passkeys</div>
            <p class="text-muted" style="font-size:.85rem; margin:0 0 1rem;">Anmelden ohne Passwort – per Fingerabdruck, Gesichtserkennung, Geräte-PIN oder Sicherheitsschlüssel.</p>
            <?php if ($passkeys): ?>
                <ul class="passkey-list">
                    <?php foreach ($passkeys as $pk): ?>
                    <li>
                        <div>
                            <strong><?= htmlspecialchars($pk['name']) ?></strong>
                            <span class="text-xs text-muted">seit <?= date('d.m.Y', strtotime($pk['created_at'])) ?>
                                <?php if ($pk['last_used_at']): ?> · zuletzt <?= date('d.m.Y H:i', strtotime($pk['last_used_at'])) ?><?php endif; ?></span>
                        </div>
                        <form method="POST" action="<?= url('/portal/account/passkey/' . (int)$pk['id'] . '/delete') ?>"
                              onsubmit="return confirm('Passkey „<?= htmlspecialchars(addslashes($pk['name'])) ?>“ entfernen?');">
                            <?= Csrf::field() ?>
                            <button type="submit" class="btn btn-sm btn-outline" title="Entfernen">✕</button>
                        </form>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($passkeysOn): ?>
                <div class="form-group"><label>Name (z. B. „Handy“, „Laptop“)</label>
                    <input type="text" id="passkey-name" maxlength="64" placeholder="Passkey"></div>
                <button type="button" class="btn btn-primary" id="passkey-add">🔑 Passkey hinzufügen</button>
                <div class="alert alert-error" id="passkey-error" hidden style="margin-top:.75rem;"></div>
                <script src="<?= url('/assets/js/passkey.js') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>"></script>
                <script>
                    Passkey.initRegister({
                        button: document.getElementById('passkey-add'),
                        nameInput: document.getElementById('passkey-name'),
                        error: document.getElementById('passkey-error'),
                        optionsUrl: <?= json_encode(url('/portal/account/passkey/options')) ?>,
                        verifyUrl: <?= json_encode(url('/portal/account/passkey/register')) ?>,
                        csrf: <?= json_encode(Csrf::token()) ?>
                    });
                </script>
            <?php else: ?>
                <div class="alert alert-info" style="font-size:.85rem;">Passkeys sind hier noch nicht verfügbar – sie brauchen HTTPS und eine im Admin eingetragene öffentliche Adresse.</div>
            <?php endif; ?>
        </div>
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
