<?php
/**
 * Admin: E-Mail & Newsletter. Variablen aus AdminPortalController::mail()
 */
use DieEwigen\Core\Csrf;

$pageTitle = 'E-Mail & Newsletter';
require ROOT . '/src/Views/partials/header.php';

$e   = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$dis = static fn(string $k) => in_array($k, $locked, true) ? 'disabled title="in config/portal.local.php festgelegt"' : '';
?>

<div class="container" style="max-width:980px;">

    <div class="admin-header">
        <div>
            <a href="<?= url('/admin') ?>" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">← Server-Admin</a>
            <h1 class="page-title">E-Mail &amp; Newsletter</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Mailversand für Registrierung, Passwort vergessen, Rundenerinnerungen und Newsletter</p>
        </div>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= $e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $e($success) ?></div><?php endif; ?>

    <!-- ── Einstellungen ─────────────────────────────────────────────────── -->
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-title">Versand
            <span class="badge <?= $enabled ? 'badge-active' : 'badge-closed' ?>" style="margin-left:.5rem;"><?= $enabled ? 'aktiv' : 'aus' ?></span></div>
        <p class="form-hint" style="margin-bottom:1rem;">
            Ohne aktiven Versand registrieren sich Spieler wie bisher mit selbst gewähltem Passwort, „Passwort vergessen“ ist ausgeblendet.
            Mit Versand gilt Double-Opt-In: Bestätigungslink → Passwort per Mail.
            <?php if ($locked): ?><br>Grau hinterlegte Felder sind in <code>config/portal.local.php</code> unter <code>'mail'</code> festgelegt.<?php endif; ?>
        </p>
        <form method="POST" action="<?= url('/admin/mail/settings') ?>" autocomplete="off">
            <?= Csrf::field() ?>
            <div class="form-grid">
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="site_url">Öffentliche Adresse der Seite</label>
                    <input type="url" id="site_url" name="site_url" value="<?= $e($cfg['site_url']) ?>" placeholder="<?= $e($suggestUrl) ?>" <?= $dis('site_url') ?>>
                    <div class="form-hint">Für Links in Mails und als Domain der Passkeys. Nur Schema + Domain, z. B. <code><?= $e($suggestUrl) ?></code>.
                        Passkeys funktionieren nur mit https. <strong>Domain später nicht mehr ändern</strong> – registrierte Passkeys gelten nur für diese Domain.</div>
                </div>
                <div class="form-group">
                    <label for="mail_transport">Transport</label>
                    <select id="mail_transport" name="mail_transport" <?= $dis('mail_transport') ?>>
                        <option value="off"  <?= $cfg['mail_transport'] === 'off'  ? 'selected' : '' ?>>Aus</option>
                        <option value="smtp" <?= $cfg['mail_transport'] === 'smtp' ? 'selected' : '' ?>>SMTP (empfohlen)</option>
                        <option value="mail" <?= $cfg['mail_transport'] === 'mail' ? 'selected' : '' ?>>PHP mail() des Servers</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="mail_rate">Mails pro Minute (Warteschlange)</label>
                    <input type="number" id="mail_rate" name="mail_rate" min="1" max="1000" value="<?= (int)$cfg['mail_rate'] ?>" <?= $dis('mail_rate') ?>>
                </div>
                <div class="form-group">
                    <label for="mail_from">Absenderadresse</label>
                    <input type="email" id="mail_from" name="mail_from" value="<?= $e($cfg['mail_from']) ?>" placeholder="noreply@domain.tld" <?= $dis('mail_from') ?>>
                </div>
                <div class="form-group">
                    <label for="mail_from_name">Absendername</label>
                    <input type="text" id="mail_from_name" name="mail_from_name" value="<?= $e($cfg['mail_from_name']) ?>" maxlength="64" <?= $dis('mail_from_name') ?>>
                </div>
                <div class="form-group">
                    <label for="smtp_host">SMTP-Server</label>
                    <input type="text" id="smtp_host" name="smtp_host" value="<?= $e($cfg['smtp_host']) ?>" placeholder="smtp.domain.tld" <?= $dis('smtp_host') ?>>
                </div>
                <div class="form-group" style="display:grid; grid-template-columns:1fr 1fr; gap:0 .75rem;">
                    <div>
                        <label for="smtp_port">Port</label>
                        <input type="number" id="smtp_port" name="smtp_port" value="<?= (int)$cfg['smtp_port'] ?>" <?= $dis('smtp_port') ?>>
                    </div>
                    <div>
                        <label for="smtp_secure">Verschlüsselung</label>
                        <select id="smtp_secure" name="smtp_secure" <?= $dis('smtp_secure') ?>>
                            <option value="tls"  <?= $cfg['smtp_secure'] === 'tls'  ? 'selected' : '' ?>>STARTTLS (587)</option>
                            <option value="ssl"  <?= $cfg['smtp_secure'] === 'ssl'  ? 'selected' : '' ?>>SSL/TLS (465)</option>
                            <option value="none" <?= $cfg['smtp_secure'] === 'none' ? 'selected' : '' ?>>Keine</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="smtp_user">SMTP-Benutzer</label>
                    <input type="text" id="smtp_user" name="smtp_user" value="<?= $e($cfg['smtp_user']) ?>" autocomplete="off" <?= $dis('smtp_user') ?>>
                </div>
                <div class="form-group">
                    <label for="smtp_pass">SMTP-Passwort</label>
                    <input type="password" id="smtp_pass" name="smtp_pass" value="" autocomplete="new-password"
                           placeholder="<?= $cfg['smtp_pass'] !== '' ? '•••••••• (gespeichert – leer lassen = unverändert)' : '' ?>" <?= $dis('smtp_pass') ?>>
                    <?php if ($cfg['smtp_pass'] !== '' && !in_array('smtp_pass', $locked, true)): ?>
                        <label class="check-line" style="margin-top:.35rem;"><input type="checkbox" name="smtp_pass_clear" value="1"><span>Gespeichertes Passwort löschen</span></label>
                    <?php endif; ?>
                    <div class="form-hint">Liegt in der Datenbank (portal_settings). Wer das nicht will: in <code>portal.local.php</code> unter <code>'mail' =&gt; ['smtp_pass' =&gt; '…']</code> eintragen.</div>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Speichern</button>
        </form>

        <form method="POST" action="<?= url('/admin/mail/test') ?>" style="margin-top:1.25rem; display:flex; gap:.5rem; align-items:flex-end; flex-wrap:wrap;">
            <?= Csrf::field() ?>
            <div class="form-group" style="margin:0; flex:1; min-width:220px;">
                <label for="test_to">Testmail an</label>
                <input type="email" id="test_to" name="to" value="<?= $e($myEmail) ?>" required>
            </div>
            <button type="submit" class="btn btn-outline" <?= $enabled ? '' : 'disabled' ?>>Testmail senden</button>
        </form>
    </div>

    <!-- ── Warteschlange ─────────────────────────────────────────────────── -->
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-title">Warteschlange</div>
        <div class="mail-stats">
            <span>Wartend: <strong><?= (int)($queue['pending'] ?? 0) ?></strong></span>
            <span>Fehlgeschlagen: <strong><?= (int)($queue['failed'] ?? 0) ?></strong></span>
            <span>Gesendet (24 h): <strong><?= (int)($queue['sent24'] ?? 0) ?></strong></span>
        </div>
        <?php if ($lastErrors): ?>
            <table class="table" style="font-size:.8rem; margin-bottom:.75rem;">
                <thead><tr><th>Empfänger</th><th>Betreff</th><th>Fehler</th><th>Versuche</th></tr></thead>
                <tbody>
                <?php foreach ($lastErrors as $le): ?>
                    <tr><td><?= $e($le['to_email']) ?></td><td><?= $e($le['subject']) ?></td><td><?= $e($le['last_error']) ?></td><td><?= (int)$le['attempts'] ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <form method="POST" action="<?= url('/admin/mail/retry') ?>" class="btn-row">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-outline btn-sm" <?= (int)($queue['failed'] ?? 0) ? '' : 'disabled' ?>>Fehlgeschlagene erneut versuchen</button>
            <button type="submit" class="btn btn-ghost btn-sm" formaction="<?= url('/admin/mail/discard') ?>"
                    onclick="return confirm('Alle noch nicht gesendeten Mails verwerfen?');">Wartende verwerfen</button>
        </form>
        <p class="form-hint" style="margin-top:.6rem;">Der Cron (<code>cron/cron.php</code>, jede Minute) verschickt die Warteschlange. Gesendete Einträge werden nach 30 Tagen gelöscht.</p>
    </div>

    <!-- ── Rundmail ──────────────────────────────────────────────────────── -->
    <div class="card" id="compose" style="margin-bottom:1.5rem;">
        <div class="card-title">Rundmail schreiben</div>
        <form method="POST" action="<?= url('/admin/mail/send') ?>" id="compose-form"
              onsubmit="return confirm('Rundmail jetzt an ' + document.getElementById('rcpt-count').textContent + ' Empfänger einreihen?');">
            <?= Csrf::field() ?>
            <div class="form-grid">
                <div class="form-group">
                    <label for="kind">Zielgruppe</label>
                    <select id="kind" name="kind" required>
                        <?php foreach ($kinds as $k => $def): ?>
                            <option value="<?= $k ?>" data-count="<?= (int)$counts[$k] ?>" <?= ($draft['kind'] ?? 'round') === $k ? 'selected' : '' ?>>
                                <?= $e($def['label']) ?> (<?= (int)$counts[$k] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint">Empfänger: <strong id="rcpt-count"><?= (int)$counts[$draft['kind'] ?? 'round'] ?></strong>
                        <span id="rcpt-hint">(nur bestätigte Accounts mit Abo, ohne NPCs/Gesperrte)</span></div>
                </div>
                <div class="form-group">
                    <label for="server_id">Nur Spieler von Server</label>
                    <select id="server_id" name="server_id">
                        <option value="">– alle Accounts –</option>
                        <?php foreach ($servers as $s): ?>
                            <option value="<?= (int)$s['id'] ?>" data-name="<?= $e($s['name']) ?>"
                                    data-start="<?= $s['next_round_start_at'] ? $e(date('d.m.Y \u\m H:i', strtotime($s['next_round_start_at']))) : '' ?>"
                                    <?= (int)($draft['serverId'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>>
                                <?= $e($s['name']) ?><?= $s['next_round_start_at'] ? ' – Start ' . $e(date('d.m. H:i', strtotime($s['next_round_start_at']))) : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint">Leer = alle mit Abo. Mit Server = nur Accounts, die dort schon gespielt haben.</div>
                </div>
                <div class="form-group" style="grid-column:1 / -1;">
                    <label for="subject">Betreff</label>
                    <input type="text" id="subject" name="subject" maxlength="150" required value="<?= $e($draft['subject'] ?? '') ?>">
                </div>
                <div class="form-group" style="grid-column:1 / -1;">
                    <label for="body" style="display:flex; justify-content:space-between; gap:1rem;">
                        <span>Text</span>
                        <button type="button" class="btn btn-ghost btn-sm" id="fill-round">Vorlage „Neue Runde“ einsetzen</button>
                    </label>
                    <textarea id="body" name="body" rows="12" required><?= $e($draft['body'] ?? '') ?></textarea>
                    <div class="form-hint"><code>{name}</code> wird durch den Benutzernamen ersetzt. Nur Text (kein HTML). Fußzeile mit Link zur Seite und – außer bei Service-Mails – Abmeldelink wird automatisch angehängt.</div>
                </div>
                <div class="form-group" id="service-confirm" style="grid-column:1 / -1;" hidden>
                    <label for="confirm_service">Service-Mail an ALLE – nur für wichtige Hinweise zum Konto/Dienst (z. B. geänderte Datenschutzerklärung), nicht für Werbung. Zum Bestätigen <code>ALLE</code> eintippen:</label>
                    <input type="text" id="confirm_service" name="confirm_service" autocomplete="off">
                </div>
            </div>
            <button type="submit" class="btn btn-primary" <?= $enabled ? '' : 'disabled' ?>>Einreihen &amp; versenden</button>
        </form>
    </div>

    <!-- ── Verlauf ───────────────────────────────────────────────────────── -->
    <div class="card">
        <div class="card-title">Bisherige Rundmails</div>
        <?php if (!$batches): ?>
            <p class="text-muted">Noch keine.</p>
        <?php else: ?>
        <div style="overflow-x:auto;">
        <table class="table" style="font-size:.85rem;">
            <thead><tr><th>Datum</th><th>Art</th><th>Betreff</th><th>Server</th><th>Gesendet</th><th>Von</th></tr></thead>
            <tbody>
            <?php foreach ($batches as $b): ?>
                <tr>
                    <td style="white-space:nowrap;"><?= date('d.m.Y H:i', strtotime($b['created_at'])) ?></td>
                    <td><?= $e($kinds[$b['kind']]['label'] ?? $b['kind']) ?></td>
                    <td><?= $e($b['subject']) ?></td>
                    <td><?= $e($b['server_name'] ?? '–') ?></td>
                    <td><?= (int)$b['sent'] ?> / <?= (int)$b['recipients'] ?></td>
                    <td><?= $e($b['author'] ?? '–') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    var kind = document.getElementById('kind'), srv = document.getElementById('server_id');
    var svc = document.getElementById('service-confirm'), cnt = document.getElementById('rcpt-count');
    var hint = document.getElementById('rcpt-hint');
    function upd() {
        var o = kind.options[kind.selectedIndex];
        svc.hidden = kind.value !== 'service';
        document.getElementById('confirm_service').required = kind.value === 'service';
        cnt.textContent = srv.value ? '?' : o.dataset.count;
        hint.textContent = srv.value ? '(wird beim Senden für den Server ermittelt)' :
            (kind.value === 'service' ? '(alle bestätigten Accounts, ohne NPCs/Gesperrte)' : '(nur bestätigte Accounts mit Abo, ohne NPCs/Gesperrte)');
    }
    kind.addEventListener('change', upd); srv.addEventListener('change', upd); upd();

    document.getElementById('fill-round').addEventListener('click', function () {
        var o = srv.options[srv.selectedIndex];
        var name = o && o.value ? o.dataset.name : 'Die Ewigen';
        var start = o && o.value ? o.dataset.start : '';
        kind.value = 'round'; upd();
        document.getElementById('subject').value = 'Neue Runde auf ' + name + (start ? ' – Start am ' + start : '');
        document.getElementById('body').value =
            'Hallo {name},\n\n' +
            'auf ' + name + ' beginnt eine neue Runde' + (start ? ' – Start ist am ' + start + ' Uhr' : '') + '.\n\n' +
            'Alle starten wieder bei null: neue Sektoren, neue Allianzen, neue Chancen auf den Titel des Erhabenen.\n' +
            'Melde dich an und sichere dir deinen Platz:\n<?= $e(\DieEwigen\Core\Mailer::absUrl('/portal')) ?>\n\n' +
            'Wir sehen uns im All!';
    });
})();
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
