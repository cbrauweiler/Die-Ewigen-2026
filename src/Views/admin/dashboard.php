<?php
$pageTitle = 'Server-Admin';
require ROOT . '/src/Views/partials/header.php';
?>

<div class="container">

    <div class="admin-header">
        <div>
            <h1 class="page-title">Server-Admin</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Serververwaltung und Systemkonfiguration</p>
        </div>
        <div style="display:flex; gap:0.75rem; flex-wrap:wrap;">
            <a href="<?= url('/admin/admins') ?>" class="btn btn-outline btn-sm">Admins verwalten</a>
            <a href="<?= url('/admin/announcements') ?>" class="btn btn-outline btn-sm">Kristallpalast</a>
            <a href="<?= url('/admin/mail') ?>" class="btn btn-outline btn-sm">E-Mail &amp; Newsletter</a>
            <a href="<?= url('/admin/legal') ?>" class="btn btn-outline btn-sm">Rechtliches</a>
            <?php $sysUpdate = \DieEwigen\Core\Updater::cachedAvailableVersion(); ?>
            <a href="<?= url('/admin/system') ?>" class="btn btn-outline btn-sm">
                System &amp; Updates<?php if ($sysUpdate): ?> <span class="badge badge-maint"><?= htmlspecialchars($sysUpdate) ?> verfügbar</span><?php endif; ?>
            </a>
            <a href="<?= url('/admin/server/create') ?>" class="btn btn-primary">+ Neuer Server</a>
        </div>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <div class="card" style="padding:0; overflow:hidden;">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Server</th>
                        <th>Status</th>
                        <th>Registrierung</th>
                        <th>Ticks</th>
                        <th>Typ</th>
                        <th>Kapazität</th>
                        <th>DB</th>
                        <th style="text-align:right;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($servers)): ?>
                    <tr>
                        <td colspan="8" style="text-align:center; padding:2rem; color:var(--text-muted);">
                            Noch keine Server angelegt.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($servers as $srv):
                    $cfg      = (new \DieEwigen\Models\Server())->config($srv['id']);
                    $capacity = (int)($cfg['sector_count'] ?? 5) * (int)($cfg['systems_per_sector'] ?? 100);
                    $tid = (int)$srv['id'];
                    $ticksOn = (bool)($srv['ticks_enabled'] ?? 1);
                ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($srv['name']) ?></strong>
                            <div class="text-xs text-dim"><?= htmlspecialchars($srv['slug']) ?> · <?= htmlspecialchars($srv['galaxy_name']) ?></div>
                        </td>

                        <!-- Status – klickbar -->
                        <td>
                            <form method="post" action="<?= url("/admin/server/{$tid}/toggle/status") ?>" style="display:inline;">
                                <?php
                                    [$sLabel, $sStyle] = match($srv['status']) {
                                        'active'      => ['Aktiv',       'badge-active'],
                                        'maintenance' => ['Wartung',     'badge-maint'],
                                        default       => ['Geschlossen', 'badge-closed'],
                                    };
                                    $nextStatus = match($srv['status']) {
                                        'active'      => 'Wartung',
                                        'maintenance' => 'Geschlossen',
                                        default       => 'Aktiv',
                                    };
                                ?>
                                <button type="submit" class="badge <?= $sStyle ?>"
                                        title="Klicken → <?= $nextStatus ?>">
                                    <?= $sLabel ?>
                                </button>
                            </form>
                        </td>

                        <!-- Registrierung – klickbar -->
                        <td>
                            <form method="post" action="<?= url("/admin/server/{$tid}/toggle/registration") ?>" style="display:inline;">
                                <?php
                                    [$rLabel, $rClass, $rNext] = match($srv['registration']) {
                                        'open'   => ['Offen',      'badge-open',   'Einladung'],
                                        'invite' => ['Einladung',  'badge-invite', 'Geschlossen'],
                                        default  => ['Geschlossen','badge-closed', 'Offen'],
                                    };
                                ?>
                                <button type="submit" class="badge <?= $rClass ?>"
                                        title="Klicken → <?= $rNext ?>">
                                    <?= $rLabel ?>
                                </button>
                            </form>
                        </td>

                        <!-- Ticks – klickbar -->
                        <td>
                            <form method="post" action="<?= url("/admin/server/{$tid}/toggle/ticks") ?>" style="display:inline;">
                                <button type="submit"
                                        class="badge <?= $ticksOn ? 'badge-active' : 'badge-inactive' ?>"
                                        title="Klicken → Ticks <?= $ticksOn ? 'deaktivieren' : 'aktivieren' ?>">
                                    <?= $ticksOn ? 'Aktiv' : 'Inaktiv' ?>
                                </button>
                            </form>
                        </td>

                        <!-- Typ -->
                        <td>
                            <?php if ($srv['type'] === 'production'): ?>
                                <span class="badge badge-prod">Prod</span>
                            <?php else: ?>
                                <span class="badge badge-dev">Dev</span>
                            <?php endif; ?>
                        </td>

                        <td class="text-dim"><?= number_format($capacity) ?> Spieler</td>
                        <td class="text-xs text-dim"><?= htmlspecialchars($srv['db_name']) ?></td>

                        <td style="text-align:right;">
                            <div style="display:flex; gap:0.5rem; justify-content:flex-end;">
                                <a href="<?= url("/admin/server/{$tid}/logs") ?>" class="btn btn-ghost btn-sm" title="Protokoll der WT/KT-Läufe">Log</a>
                                <a href="<?= url("/admin/server/{$tid}/bots") ?>" class="btn btn-ghost btn-sm" title="Botschutz: auffällige Spieler">Bots</a>
                                <a href="<?= url("/admin/server/{$tid}/edit") ?>" class="btn btn-outline btn-sm">Bearbeiten</a>
                                <?php if ($srv['type'] === 'dev'): ?>
                                <form method="post" action="<?= url("/admin/server/{$tid}/reset") ?>"
                                      onsubmit="return confirm('Server wirklich zurücksetzen? Alle Spielerdaten werden gelöscht!')">
                                    <button type="submit" class="btn btn-danger btn-sm">Reset</button>
                                </form>
                                <?php endif; ?>
                                <form method="post" action="<?= url("/admin/server/{$tid}/delete") ?>"
                                      onsubmit="return confirm('SERVER WIRKLICH LÖSCHEN?\n\nDatenbank und alle Daten werden unwiderruflich gelöscht!\n\nServer: <?= htmlspecialchars(addslashes($srv['name'])) ?>')">
                                    <button type="submit" class="btn btn-danger btn-sm">Löschen</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
