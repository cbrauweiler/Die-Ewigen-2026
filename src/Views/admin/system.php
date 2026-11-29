<?php
/**
 * Admin: System & Updates
 * Variablen aus SystemController::index()
 */
use DieEwigen\Core\Csrf;

$pageTitle = 'System & Updates';
require ROOT . '/src/Views/partials/header.php';

$e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$fmtDate = static function (?string $iso): string {
    if (!$iso) return '–';
    $ts = strtotime($iso);
    return $ts ? date('d.m.Y H:i', $ts) : $iso;
};
$pendingCount = array_sum(array_map('count', $pending));
?>

<div class="container">

    <div class="admin-header">
        <div>
            <a href="<?= url('/admin') ?>" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">← Server-Admin</a>
            <h1 class="page-title">System &amp; Updates</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Installierte Version, Update-Quelle und Datenbank-Migrationen</p>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= $e($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><?= $e($success) ?></div>
    <?php endif; ?>
    <?php if ($log): ?>
        <div class="alert alert-info" style="font-family:monospace; font-size:0.82rem; white-space:pre-wrap;"><?= $e(implode("\n", $log)) ?></div>
    <?php endif; ?>

    <?php if ($maintenance): ?>
        <div class="alert alert-error" style="display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap;">
            <span><strong>Wartungsmodus aktiv</strong> – Spieler sehen eine Wartungsseite, Ticks pausieren.
            <?php if ($pendingCount): ?>Es stehen noch <?= $pendingCount ?> Migration(en) aus.<?php endif; ?></span>
            <span style="display:flex; gap:0.5rem;">
                <?php if ($pendingCount): ?>
                <form method="POST" action="<?= url('/admin/system/finalize') ?>">
                    <?= Csrf::field() ?>
                    <button class="btn btn-primary btn-sm">Migrationen ausführen &amp; beenden</button>
                </form>
                <?php endif; ?>
                <form method="POST" action="<?= url('/admin/system/maintenance') ?>">
                    <?= Csrf::field() ?><input type="hidden" name="mode" value="off">
                    <button class="btn btn-outline btn-sm">Wartungsmodus beenden</button>
                </form>
            </span>
        </div>
    <?php endif; ?>

    <!-- ── Version & Update ─────────────────────────────────────────────── -->
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-title">Version</div>

        <div class="form-grid" style="margin-bottom:1rem;">
            <div>
                <div class="text-xs text-muted">INSTALLIERT</div>
                <div style="font-size:1.4rem; font-weight:600;"><?= $e($currentVersion) ?></div>
            </div>
            <div>
                <div class="text-xs text-muted">NEUESTES RELEASE</div>
                <div style="font-size:1.4rem; font-weight:600;" class="<?= $updateAvailable ? 'text-gold' : '' ?>">
                    <?= $release ? $e($release['version']) : '–' ?>
                </div>
                <?php if ($release): ?>
                    <div class="text-xs text-muted"><?= $fmtDate($release['published_at']) ?>
                        · <a href="<?= $e($release['html_url']) ?>" target="_blank" rel="noopener">Release ansehen</a></div>
                <?php endif; ?>
            </div>
            <div>
                <div class="text-xs text-muted">ZULETZT GEPRÜFT</div>
                <div><?= date('d.m.Y H:i', (int) $check['checked_at']) ?></div>
                <form method="POST" action="<?= url('/admin/system/check') ?>" style="margin-top:0.35rem;">
                    <?= Csrf::field() ?>
                    <button class="btn btn-outline btn-sm">Jetzt prüfen</button>
                </form>
            </div>
        </div>

        <?php if ($check['error']): ?>
            <div class="alert alert-error"><?= $e($check['error']) ?></div>
        <?php elseif ($release && !$updateAvailable): ?>
            <div class="alert alert-success">Die Installation ist auf dem neuesten Stand.</div>
        <?php endif; ?>

        <?php if ($updateAvailable): ?>
            <div class="form-section">
                <div class="form-section-title">Update auf <?= $e($release['version']) ?> – <?= $e($release['name']) ?></div>
                <?php if (trim($release['notes']) !== ''): ?>
                    <div style="white-space:pre-wrap; font-size:0.85rem; max-height:320px; overflow:auto; padding:0.75rem 1rem;
                                background:rgba(0,0,0,0.25); border:1px solid var(--border); border-radius:4px; margin-bottom:1rem;"><?= $e($release['notes']) ?></div>
                <?php endif; ?>

                <?php if ($problems): ?>
                    <div class="alert alert-error">
                        <strong>Automatisches Update nicht möglich:</strong>
                        <ul style="margin:0.4rem 0 0 1.2rem;">
                            <?php foreach ($problems as $p): ?><li><?= $e($p) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php else: ?>
                    <p class="form-hint" style="margin-bottom:0.75rem;">
                        Ablauf: Wartungsmodus an → Download → Backup der überschriebenen Dateien nach
                        <code>storage/backups/</code> → Dateien einspielen → Datenbank-Migrationen → Wartungsmodus aus.
                        <code>config/portal.local.php</code>, <code>storage/</code> und Logs bleiben unberührt.
                    </p>
                    <form method="POST" action="<?= url('/admin/system/update') ?>"
                          onsubmit="return confirm('Update auf <?= $e($release['version']) ?> jetzt einspielen? Das Spiel ist währenddessen im Wartungsmodus.');">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="version" value="<?= $e($release['version']) ?>">
                        <button class="btn btn-primary">Update auf <?= $e($release['version']) ?> installieren</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ── Update-Quelle ────────────────────────────────────────────────── -->
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-title">Update-Quelle</div>
        <p class="form-hint" style="margin-bottom:1rem;">
            Geprüft wird das neueste veröffentlichte Release (keine Pre-Releases) des Repositorys.
            Wer das Projekt forkt, trägt hier sein eigenes Repository ein. Unterstützt: GitHub und Gitea/Forgejo.
        </p>
        <form method="POST" action="<?= url('/admin/system/settings') ?>">
            <?= Csrf::field() ?>
            <div class="form-grid">
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="repo_url">Repository-URL</label>
                    <input type="url" id="repo_url" name="repo_url" value="<?= $e($repoUrl) ?>" required
                           placeholder="https://github.com/owner/repo">
                    <div class="form-hint">
                        Standard: <code><?= $e($defaultRepoUrl) ?></code>
                        <?php if ($repoInfo): ?> · erkannt als <strong><?= $repoInfo['type'] === 'github' ? 'GitHub' : 'Gitea/Forgejo' ?></strong>,
                            API: <code><?= $e($repoInfo['api']) ?></code><?php endif; ?>
                    </div>
                </div>
                <div class="form-group">
                    <label for="provider">Anbieter</label>
                    <select id="provider" name="provider">
                        <option value="auto"   <?= $provider === 'auto'   ? 'selected' : '' ?>>Automatisch (github.com → GitHub, sonst Gitea)</option>
                        <option value="github" <?= $provider === 'github' ? 'selected' : '' ?>>GitHub / GitHub Enterprise</option>
                        <option value="gitea"  <?= $provider === 'gitea'  ? 'selected' : '' ?>>Gitea / Forgejo</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="token">Zugriffstoken (nur für private Repos)</label>
                    <?php if ($tokenFromCfg): ?>
                        <input type="password" id="token" disabled placeholder="aus config/portal.local.php bzw. DE_UPDATE_TOKEN">
                        <div class="form-hint">Token ist in der Server-Konfiguration hinterlegt und hat Vorrang.</div>
                    <?php else: ?>
                        <input type="password" id="token" name="token" autocomplete="new-password"
                               placeholder="<?= $hasToken ? '•••••••• (gespeichert – leer lassen zum Behalten)' : 'leer = öffentliches Repo' ?>">
                        <div class="form-hint">
                            GitHub: Fine-grained Token mit „Contents: Read-only“. Gitea: Token mit Repository-Leserecht.
                            <?php if ($hasToken): ?>
                                <label class="form-check" style="display:inline-flex; margin-left:0.5rem;">
                                    <input type="checkbox" name="token_clear" value="1"> Token entfernen
                                </label>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div style="display:flex; gap:0.5rem;">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <?php if ($repoUrl !== $defaultRepoUrl): ?>
                    <button type="submit" name="reset_default" value="1" class="btn btn-ghost" formnovalidate>Auf Standard zurücksetzen</button>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- ── Datenbank-Migrationen ─────────────────────────────────────────── -->
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-title">Datenbank-Migrationen</div>
        <?php if ($migrationError): ?>
            <div class="alert alert-error"><?= $e($migrationError) ?></div>
        <?php elseif (!$pending): ?>
            <p class="text-dim" style="margin:0;">Alle Datenbanken (Portal + Server) sind auf dem aktuellen Stand.</p>
        <?php else: ?>
            <ul style="margin:0 0 1rem 1.2rem; font-family:monospace; font-size:0.85rem;">
                <?php foreach ($pending as $db => $names): foreach ($names as $n): ?>
                    <li><?= $e($db) ?>: <?= $e($n) ?></li>
                <?php endforeach; endforeach; ?>
            </ul>
            <form method="POST" action="<?= url('/admin/system/finalize') ?>">
                <?= Csrf::field() ?>
                <button class="btn btn-primary btn-sm"><?= $pendingCount ?> Migration(en) ausführen</button>
            </form>
        <?php endif; ?>
        <?php if ($invalidMigrations): ?>
            <div class="alert alert-error" style="margin-top:1rem;">
                Ohne <code>-- @target: portal|server</code>-Kopfzeile, werden ignoriert:
                <?= $e(implode(', ', $invalidMigrations)) ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ── Backups & Wartung ────────────────────────────────────────────── -->
    <div class="card">
        <div class="card-title">Backups &amp; Wartung</div>
        <?php if (!$backups): ?>
            <p class="text-dim">Noch keine Update-Backups vorhanden.</p>
        <?php else: ?>
            <p class="form-hint">Vor jedem Update werden die überschriebenen Dateien gesichert (die letzten 5 bleiben erhalten).
                Eine Wiederherstellung setzt nur Dateien zurück, keine Datenbank-Änderungen.</p>
            <div class="table-wrap" style="margin-bottom:1rem;">
                <table>
                    <thead><tr><th>Backup</th><th>Erstellt</th><th class="text-right">Größe</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($backups as $b): ?>
                        <tr>
                            <td><code><?= $e($b['name']) ?></code></td>
                            <td><?= date('d.m.Y H:i', $b['mtime']) ?></td>
                            <td class="text-right"><?= number_format($b['size'] / 1048576, 1, ',', '.') ?> MB</td>
                            <td class="text-right">
                                <form method="POST" action="<?= url('/admin/system/restore') ?>"
                                      onsubmit="return confirm('Dateistand aus <?= $e($b['name']) ?> wiederherstellen?');">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="backup" value="<?= $e($b['name']) ?>">
                                    <button class="btn btn-ghost btn-sm">Wiederherstellen</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if (!$maintenance): ?>
            <form method="POST" action="<?= url('/admin/system/maintenance') ?>"
                  onsubmit="return confirm('Wartungsmodus aktivieren? Spieler sehen dann eine Wartungsseite.');">
                <?= Csrf::field() ?><input type="hidden" name="mode" value="on">
                <button class="btn btn-outline btn-sm">Wartungsmodus manuell aktivieren</button>
            </form>
        <?php endif; ?>
    </div>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
