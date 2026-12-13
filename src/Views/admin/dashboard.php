<?php
$pageTitle = 'Server';
require ROOT . '/src/Views/partials/header.php';
$isSuper = $isSuper ?? $auth->isSuperAdmin();
// Toggle-Badges: Super-Admins schalten per Klick, Server-Admins sehen nur den Stand.
$badgeTag = $isSuper ? 'button type="submit"' : 'span';
$badgeEnd = $isSuper ? 'button' : 'span';
?>

<div class="container">

    <div class="admin-header">
        <div>
            <h1 class="page-title">Server</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Serververwaltung: Status, Einstellungen, Rundensteuerung, Protokolle</p>
        </div>
        <?php if ($isSuper): ?>
        <div style="display:flex; gap:0.75rem; flex-wrap:wrap;">
            <a href="<?= url('/admin/server/create') ?>" class="btn btn-primary">+ Neuer Server</a>
        </div>
        <?php endif; ?>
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
                        <?php if ($isSuper): ?><th style="width:1.5rem;" title="Ziehen zum Sortieren (Produktiv und Dev getrennt)"></th><?php endif; ?>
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
                        <td colspan="<?= $isSuper ? 9 : 8 ?>" style="text-align:center; padding:2rem; color:var(--text-muted);">
                            <?= $isSuper ? 'Noch keine Server angelegt.' : 'Dir ist noch kein Server zugewiesen.' ?>
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($servers as $srv):
                    $cfg      = (new \DieEwigen\Models\Server())->config($srv['id']);
                    $capacity = (int)($cfg['sector_count'] ?? 5) * (int)($cfg['systems_per_sector'] ?? 100);
                    $tid = (int)$srv['id'];
                    $ticksOn = (bool)($srv['ticks_enabled'] ?? 1);
                ?>
                    <tr data-id="<?= $tid ?>" data-type="<?= htmlspecialchars($srv['type']) ?>">
                        <?php if ($isSuper): ?><td class="srv-drag" title="Ziehen zum Sortieren">⠿</td><?php endif; ?>
                        <td>
                            <strong><?= htmlspecialchars($srv['name']) ?></strong>
                            <div class="text-xs text-dim"><?= htmlspecialchars($srv['slug']) ?> · <?= htmlspecialchars($srv['galaxy_name']) ?></div>
                        </td>

                        <!-- Status – klickbar -->
                        <td>
                            <?php if ($isSuper): ?><form method="post" action="<?= url("/admin/server/{$tid}/toggle/status") ?>" style="display:inline;"><?php endif; ?>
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
                                <<?= $badgeTag ?> class="badge <?= $sStyle ?>"
                                        <?= $isSuper ? 'title="Klicken → '.$nextStatus.'"' : '' ?>>
                                    <?= $sLabel ?>
                                </<?= $badgeEnd ?>>
                            <?php if ($isSuper): ?></form><?php endif; ?>
                        </td>

                        <!-- Registrierung – klickbar -->
                        <td>
                            <?php if ($isSuper): ?><form method="post" action="<?= url("/admin/server/{$tid}/toggle/registration") ?>" style="display:inline;"><?php endif; ?>
                                <?php
                                    [$rLabel, $rClass, $rNext] = match($srv['registration']) {
                                        'open'   => ['Offen',      'badge-open',   'Einladung'],
                                        'invite' => ['Einladung',  'badge-invite', 'Geschlossen'],
                                        default  => ['Geschlossen','badge-closed', 'Offen'],
                                    };
                                ?>
                                <<?= $badgeTag ?> class="badge <?= $rClass ?>"
                                        <?= $isSuper ? 'title="Klicken → '.$rNext.'"' : '' ?>>
                                    <?= $rLabel ?>
                                </<?= $badgeEnd ?>>
                            <?php if ($isSuper): ?></form><?php endif; ?>
                        </td>

                        <!-- Ticks – klickbar -->
                        <td>
                            <?php if ($isSuper): ?><form method="post" action="<?= url("/admin/server/{$tid}/toggle/ticks") ?>" style="display:inline;"><?php endif; ?>
                                <<?= $badgeTag ?>
                                        class="badge <?= $ticksOn ? 'badge-active' : 'badge-inactive' ?>"
                                        <?= $isSuper ? 'title="Klicken → Ticks '.($ticksOn ? 'deaktivieren' : 'aktivieren').'"' : '' ?>>
                                    <?= $ticksOn ? 'Aktiv' : 'Inaktiv' ?>
                                </<?= $badgeEnd ?>>
                            <?php if ($isSuper): ?></form><?php endif; ?>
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
                                <?php if ($isSuper && $srv['type'] === 'dev'): ?>
                                <form method="post" action="<?= url("/admin/server/{$tid}/reset") ?>"
                                      onsubmit="return confirm('Server wirklich zurücksetzen? Alle Spielerdaten werden gelöscht!')">
                                    <button type="submit" class="btn btn-danger btn-sm">Reset</button>
                                </form>
                                <?php endif; ?>
                                <?php if ($isSuper): ?>
                                <form method="post" action="<?= url("/admin/server/{$tid}/delete") ?>"
                                      onsubmit="return confirm('SERVER WIRKLICH LÖSCHEN?\n\nDatenbank und alle Daten werden unwiderruflich gelöscht!\n\nServer: <?= htmlspecialchars(addslashes($srv['name'])) ?>')">
                                    <button type="submit" class="btn btn-danger btn-sm">Löschen</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php if ($isSuper && count($servers) > 1): ?>
<style>
.srv-drag { cursor: grab; user-select: none; touch-action: none; color: var(--text-muted); text-align: center; font-size: 1.1rem; }
tr.srv-dragging { opacity: .6; background: rgba(var(--accent-rgb), .12); }
tr.srv-dragging .srv-drag { cursor: grabbing; }
.srv-order-msg { position: fixed; right: 1rem; bottom: 1rem; z-index: 50; padding: .5rem .9rem; border-radius: 8px; background: rgba(var(--deep-rgb), .92); border: 1px solid rgba(var(--accent-rgb), .5); font-size: .85rem; }
</style>
<script>
(() => {
    const tbody = document.querySelector('tr[data-id]')?.parentElement;
    if (!tbody) return;
    const token = <?= json_encode(\DieEwigen\Core\Csrf::token()) ?>;
    const endpoint = <?= json_encode(url('/admin/servers/order')) ?>;
    let row = null, before = '';
    const order = type => [...tbody.querySelectorAll(`tr[data-type="${type}"]`)].map(r => r.dataset.id).join(',');
    const msg = (text, bad) => {
        let el = document.querySelector('.srv-order-msg');
        if (!el) { el = document.createElement('div'); el.className = 'srv-order-msg'; document.body.appendChild(el); }
        el.textContent = text; el.style.color = bad ? 'var(--red, #f66)' : '';
        clearTimeout(el._t); el._t = setTimeout(() => el.remove(), 2500);
    };
    tbody.addEventListener('pointerdown', e => {
        const h = e.target.closest('.srv-drag');
        if (!h || e.button !== 0) return;
        row = h.closest('tr'); before = order(row.dataset.type);
        row.classList.add('srv-dragging'); h.setPointerCapture(e.pointerId); e.preventDefault();
    });
    tbody.addEventListener('pointermove', e => {
        if (!row) return;
        // Nur zwischen Zeilen desselben Typs verschieben
        for (const r of tbody.querySelectorAll(`tr[data-type="${row.dataset.type}"]`)) {
            if (r === row) continue;
            const b = r.getBoundingClientRect();
            if (e.clientY < b.top || e.clientY > b.bottom) continue;
            const after = e.clientY > b.top + b.height / 2;
            if (after && r.nextElementSibling !== row) r.after(row);
            else if (!after && r.previousElementSibling !== row) r.before(row);
            break;
        }
    });
    const drop = () => {
        if (!row) return;
        const r = row; row = null; r.classList.remove('srv-dragging');
        const type = r.dataset.type, ids = order(type);
        if (ids === before) return;
        const body = new URLSearchParams({ _csrf: token, type, ids });
        fetch(endpoint, { method: 'POST', body, credentials: 'same-origin' })
            .then(res => res.json().catch(() => ({ ok: false })))
            .then(j => j.ok ? msg('Reihenfolge gespeichert') : Promise.reject(j.error))
            .catch(err => { msg(err || 'Speichern fehlgeschlagen', true); setTimeout(() => location.reload(), 1500); });
    };
    tbody.addEventListener('pointerup', drop);
    tbody.addEventListener('pointercancel', drop);
})();
</script>
<?php endif; ?>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
