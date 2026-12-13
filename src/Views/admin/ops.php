<?php
/**
 * Admin: Backups & Überwachung. Variablen aus AdminOpsController::index()
 */
use DieEwigen\Core\Alerts;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\DbBackup;
use DieEwigen\Core\TickLog;

$pageTitle = 'Backups & Überwachung';
require ROOT . '/src/Views/partials/header.php';

$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$cronAge = $cronLast ? time() - $cronLast : null;
$cronOk  = $cronAge !== null && $cronAge <= Alerts::CRON_GAP_MIN * 60;
$lastOk  = null;
foreach ($lastRuns as $r) if ($r['status'] === 'ok') { $lastOk = $r; break; }
$healthBase = ($siteUrl ?: '') . url('/health');
?>

<div class="container" style="max-width:980px;">

    <div class="admin-header">
        <div>
            <a href="<?= url('/admin') ?>" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">← Server</a>
            <h1 class="page-title">Backups &amp; Überwachung</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Tägliche Datenbank-Sicherung und Alarm, wenn Ticks, Cron oder Backups ausfallen</p>
        </div>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= $e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $e($success) ?></div><?php endif; ?>

    <!-- ── Zustand ─────────────────────────────────────────────────────── -->
    <div class="sp-kpis" style="margin-bottom:1.5rem;">
        <div class="sp-kpi<?= $cronOk ? '' : ' sp-bad' ?>">
            <span class="sp-kpi-lbl">Cron</span>
            <span class="sp-kpi-val"><?= $cronAge === null ? 'nie gelaufen' : ($cronOk ? 'läuft' : 'steht') ?></span>
            <span class="sp-kpi-sub"><?= $cronAge === null ? 'noch kein Lauf seit dem Update' : 'letzter Lauf vor ' . $e(Alerts::ago($cronLast)) ?></span>
        </div>
        <div class="sp-kpi<?= $problems ? ' sp-bad' : '' ?>">
            <span class="sp-kpi-lbl">Probleme</span>
            <span class="sp-kpi-val"><?= count($problems) ?: 'keine' ?></span>
            <span class="sp-kpi-sub">Ticks, Takt, Backup</span>
        </div>
        <div class="sp-kpi<?= $backup['enabled'] && !$lastOk ? ' sp-warn' : '' ?>">
            <span class="sp-kpi-lbl">Letztes Backup</span>
            <span class="sp-kpi-val"><?= $lastOk ? $e(date('d.m. H:i', strtotime($lastOk['started_at']))) : '–' ?></span>
            <span class="sp-kpi-sub"><?= $backup['enabled'] ? 'täglich ' . $e($backup['time']) . ' Uhr' : 'automatisch: aus' ?><?= $running ? ' · läuft gerade' : '' ?></span>
        </div>
        <div class="sp-kpi<?= !$channels['emails'] && !$channels['webhook'] ? ' sp-warn' : '' ?>">
            <span class="sp-kpi-lbl">Alarm an</span>
            <span class="sp-kpi-val"><?= ($channels['emails'] || $channels['webhook']) ? count($channels['emails']) + ($channels['webhook'] ? 1 : 0) . ' Kanal' . (count($channels['emails']) + ($channels['webhook'] ? 1 : 0) === 1 ? '' : 'e') : 'niemand' ?></span>
            <span class="sp-kpi-sub"><?= $channels['emails'] ? count($channels['emails']) . ' × E-Mail' : '' ?><?= $channels['emails'] && $channels['webhook'] ? ' · ' : '' ?><?= $channels['webhook'] ? 'Webhook' : '' ?><?= !$channels['emails'] && !$channels['webhook'] ? 'unten einrichten' : '' ?></span>
        </div>
    </div>

    <?php if ($problems): ?>
    <div class="alert alert-error" style="margin-bottom:1.5rem;">
        <?php foreach ($problems as $k => $t): ?>
            <div>🔴 <?= $e($t) ?><?php if (isset($state[$k])): ?> <span class="text-muted">(seit <?= $e(Alerts::ago((int)$state[$k]['since'])) ?>)</span><?php endif; ?></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- ── Backups ─────────────────────────────────────────────────────── -->
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-title">Datenbank-Backups</div>
        <p class="form-hint" style="margin-bottom:1rem;">
            Sichert die Portal-Datenbank und alle Server-Datenbanken als komprimiertes SQL nach <code>storage/db-backups/</code>
            (per <code>.htaccess</code> gesperrt) und prüft jede Datei nach dem Schreiben. Läuft als eigener Prozess – WT/KT warten nicht.
            <strong>Ein Backup auf demselben Server schützt nicht vor dessen Ausfall:</strong> Kopierziel (z. B. eingebundene NAS-Freigabe)
            angeben oder regelmäßig herunterladen.
        </p>
        <form method="POST" action="<?= url('/admin/ops/backup') ?>">
            <?= Csrf::field() ?>
            <div class="form-grid">
                <div class="form-group">
                    <label><input type="checkbox" name="backup_enabled" value="1" <?= $backup['enabled'] ? 'checked' : '' ?>> Täglich automatisch sichern</label>
                </div>
                <div class="form-group">
                    <label for="backup_time">Uhrzeit</label>
                    <input type="text" id="backup_time" name="backup_time" value="<?= $e($backup['time']) ?>" pattern="([01][0-9]|2[0-3]):[0-5][0-9]" placeholder="04:05" maxlength="5" inputmode="numeric">
                    <div class="form-hint">Am besten nachts, nicht zur vollen Stunde.</div>
                </div>
                <div class="form-group">
                    <label for="backup_keep">Aufbewahren (Anzahl Läufe)</label>
                    <input type="number" id="backup_keep" name="backup_keep" min="1" max="90" value="<?= (int)$backup['keep'] ?>">
                    <div class="form-hint">Ältere werden gelöscht (auch im Kopierziel).</div>
                </div>
                <div class="form-group">
                    <label for="backup_copy_dir">Kopierziel (optional)</label>
                    <input type="text" id="backup_copy_dir" name="backup_copy_dir" value="<?= $e($backup['copy_dir']) ?>" placeholder="/mnt/nas/die-ewigen-backups">
                    <div class="form-hint">Absoluter Pfad auf dem Webserver, für PHP beschreibbar.</div>
                </div>
            </div>
            <div style="display:flex; gap:.75rem; flex-wrap:wrap; align-items:center;">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <?php if ($freeDisk !== null): ?><span class="text-dim text-sm">Freier Speicher: <?= $e(DbBackup::size((int)$freeDisk)) ?></span><?php endif; ?>
            </div>
        </form>
        <form method="POST" action="<?= url('/admin/ops/backup/now') ?>" style="margin-top:.75rem;">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-outline" <?= $running ? 'disabled' : '' ?>><?= $running ? 'Backup läuft …' : 'Jetzt sichern' ?></button>
        </form>

        <?php if ($runs): ?>
        <div class="sp-subtitle">Vorhandene Backups</div>
        <div class="table-wrap">
        <table>
            <thead><tr><th>Zeitpunkt</th><th>Dateien</th><th class="num">Größe</th></tr></thead>
            <tbody>
            <?php foreach ($runs as $run): ?>
                <tr>
                    <td style="white-space:nowrap;"><?= $e(date('d.m.Y H:i', $run['time'])) ?></td>
                    <td style="font-size:.8rem;">
                        <?php foreach ($run['files'] as $f): ?>
                            <a class="sp-link" href="<?= url('/admin/ops/backup/' . $run['name'] . '/' . $f['name']) ?>" title="Herunterladen"><?= $e($f['name']) ?></a>
                            <span class="text-muted">(<?= $e(DbBackup::size($f['size'])) ?>)</span><br>
                        <?php endforeach; ?>
                    </td>
                    <td class="num"><?= $e(DbBackup::size($run['size'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>

        <?php if ($lastRuns): ?>
        <details style="margin-top:1rem;">
            <summary class="text-dim text-sm" style="cursor:pointer;">Letzte Läufe</summary>
            <div class="table-wrap" style="margin-top:.5rem;">
            <table>
                <thead><tr><th>Start</th><th>Status</th><th class="num">Dauer</th><th>Meldung</th></tr></thead>
                <tbody>
                <?php foreach ($lastRuns as $r): ?>
                    <tr>
                        <td style="white-space:nowrap; font-size:.8rem;"><?= $e(date('d.m.Y H:i', strtotime($r['started_at']))) ?></td>
                        <td><span class="badge <?= $r['status'] === 'ok' ? 'badge-active' : 'badge-closed' ?>"><?= $e(TickLog::STATUS[$r['status']] ?? $r['status']) ?></span></td>
                        <td class="num"><?= $r['duration_ms'] !== null ? number_format((int)$r['duration_ms'] / 1000, 1, ',', '.') . ' s' : '–' ?></td>
                        <td style="font-size:.8rem;"><?= $e($r['message']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </details>
        <?php endif; ?>

        <details style="margin-top:1rem;">
            <summary class="text-dim text-sm" style="cursor:pointer;">Wiederherstellen</summary>
            <p class="form-hint" style="margin-top:.5rem;">
                Bewusst nur per Kommandozeile (überschreibt alle Daten). Vorher Wartungsmodus an bzw. Ticks aus, dann je Datenbank:<br>
                <code>gunzip -c &lt;lauf&gt;/&lt;datenbank&gt;.sql.gz | mysql -h HOST -u BENUTZER -p &lt;datenbank&gt;</code><br>
                Jede Datei enthält <code>DROP TABLE</code> + <code>CREATE TABLE</code> + alle Zeilen und endet mit „-- Backup vollständig“.
                Tipp: einmal in eine leere Test-Datenbank einspielen, um sicher zu sein, dass es klappt.
            </p>
        </details>
    </div>

    <!-- ── Alarmierung ─────────────────────────────────────────────────── -->
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-title">Alarmierung</div>
        <p class="form-hint" style="margin-bottom:1rem;">
            Geprüft wird jede Minute: <?= Alerts::ALERT_ERRORS ?> fehlgeschlagene WT bzw. KT in Folge, ein Server ohne WT seit dem dreifachen Takt (mind. 15 min),
            ein fehlgeschlagenes bzw. seit 26 h fehlendes Backup und Cron-Pausen über <?= Alerts::CRON_GAP_MIN ?> Minuten.
            Meldung beim Auftreten, Erinnerung alle <?= Alerts::REPEAT_H ?> h, Entwarnung wenn behoben.
        </p>
        <form method="POST" action="<?= url('/admin/ops/alerts') ?>" autocomplete="off">
            <?= Csrf::field() ?>
            <div class="form-grid">
                <div class="form-group" style="grid-column:1 / -1;">
                    <label for="alert_emails">E-Mail-Adressen</label>
                    <input type="text" id="alert_emails" name="alert_emails" value="<?= $e($rawMails) ?>" placeholder="admin@domain.tld, zweite@domain.tld">
                    <div class="form-hint"><?= $mailOn ? 'Versand über die Einstellungen unter E-Mail & Newsletter.' : '<strong>Mailversand ist noch nicht eingerichtet</strong> (E-Mail & Newsletter) – bis dahin nur Webhook.' ?></div>
                </div>
                <div class="form-group" style="grid-column:1 / -1;">
                    <label for="alert_webhook">Webhook (Discord)</label>
                    <input type="url" id="alert_webhook" name="alert_webhook" value="<?= $e($rawHook) ?>" placeholder="https://discord.com/api/webhooks/…">
                    <div class="form-hint">Discord: Servereinstellungen → Integrationen → Webhooks → URL kopieren. Andere Dienste, die <code>{"content": "…"}</code> annehmen, gehen auch.</div>
                </div>
            </div>
            <div style="display:flex; gap:.75rem; flex-wrap:wrap;">
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </form>
        <form method="POST" action="<?= url('/admin/ops/alerts/test') ?>" style="margin-top:.75rem;">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-outline">Testalarm senden</button>
        </form>

        <div class="sp-subtitle">Externe Überwachung</div>
        <p class="form-hint" style="margin:0 0 .5rem;">
            Fällt der ganze Server aus, kann er sich nicht selbst melden. Dafür einen externen Dienst (z. B. Uptime Kuma auf dem NAS oder UptimeRobot)
            jede Minute diese Adresse abfragen lassen – Antwort 200 = alles in Ordnung, 503 = Cron steht oder ein Alarm ist offen:
        </p>
        <code style="display:block; word-break:break-all; margin-bottom:.4rem;"><?= $e($healthBase) ?></code>
        <p class="form-hint" style="margin:0 0 .5rem;">Mit Details (Probleme im Klartext, Version) – Token nicht weitergeben:</p>
        <code style="display:block; word-break:break-all;"><?= $e($healthBase . '?token=' . $token) ?></code>
        <form method="POST" action="<?= url('/admin/ops/alerts') ?>" style="margin-top:.5rem;">
            <?= Csrf::field() ?>
            <input type="hidden" name="alert_emails" value="<?= $e($rawMails) ?>">
            <input type="hidden" name="alert_webhook" value="<?= $e($rawHook) ?>">
            <button type="submit" name="new_token" value="1" class="btn btn-ghost btn-sm" onclick="return confirm('Neuen Token erzeugen? Die alte Adresse mit Token funktioniert dann nicht mehr.')">Neuen Token erzeugen</button>
        </form>
    </div>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
