<?php
$pageTitle = 'Schiffe & Verteidigung';
require ROOT . '/src/Views/partials/header.php';

use DieEwigen\Core\Csrf;

$__tplName = array_column($templates, 'name', 'id');
$__catLbl  = ['ships' => 'Schiff', 'defenses' => 'Verteidigung'];
?>

<div class="container">
    <div class="admin-header">
        <div>
            <h1 class="page-title">Schiffe &amp; Verteidigung</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Werte-Vorlagen (Kosten, Bauzeit, Kampfwerte, Ziellisten) – jeder Server nutzt eine davon</p>
        </div>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <!-- Vorlagen -->
    <div class="card" style="margin-bottom:1.25rem; padding:0; overflow:hidden;">
        <div class="card-title" style="padding:1rem 1.25rem 0;">Vorlagen</div>
        <div class="table-wrap">
        <table>
            <thead><tr><th>Name</th><th>Art</th><th>Genutzt von</th><th style="text-align:right;">Aktionen</th></tr></thead>
            <tbody>
            <?php foreach ($templates as $t): ?>
            <tr>
                <td>
                    <a href="<?= url('/admin/units/template/' . (int)$t['id']) ?>" style="font-weight:600; color:var(--text);"><?= htmlspecialchars($t['name']) ?></a>
                    <?php if ($t['description']): ?><div class="text-muted" style="font-size:0.75rem; max-width:560px;"><?= htmlspecialchars($t['description']) ?></div><?php endif; ?>
                </td>
                <td><?= $t['builtin'] ? '<span class="badge badge-closed" title="Vordefiniert – nicht bearbeitbar">🔒 Vordefiniert</span>' : '<span class="badge badge-active">Eigene</span>' ?></td>
                <td style="font-size:0.8rem;"><?= $t['servers'] ? htmlspecialchars(implode(', ', $t['servers'])) : '<span class="text-muted">–</span>' ?></td>
                <td style="text-align:right;">
                    <div style="display:flex; gap:0.4rem; justify-content:flex-end; flex-wrap:wrap;">
                        <a href="<?= url('/admin/units/template/' . (int)$t['id']) ?>" class="btn btn-outline btn-sm"><?= $t['builtin'] ? 'Ansehen' : 'Bearbeiten' ?></a>
                        <form method="POST" action="<?= url('/admin/units/template/copy') ?>">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="source" value="<?= (int)$t['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-sm" title="Als eigene, bearbeitbare Vorlage kopieren">Kopieren</button>
                        </form>
                        <?php if (!$t['builtin'] && !$t['servers']): ?>
                        <form method="POST" action="<?= url('/admin/units/template/' . (int)$t['id'] . '/delete') ?>" onsubmit="return confirm('Vorlage wirklich löschen?')">
                            <?= Csrf::field() ?>
                            <button type="submit" class="btn btn-danger btn-sm">✕</button>
                        </form>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <form method="POST" action="<?= url('/admin/units/template/copy') ?>" style="display:flex; gap:0.5rem; flex-wrap:wrap; align-items:center; padding:0.9rem 1.25rem; border-top:1px solid var(--border);">
            <?= Csrf::field() ?>
            <strong style="font-size:0.82rem;">Neue Vorlage</strong>
            <input type="text" name="name" placeholder="Name (z. B. Testserver-Balance)" maxlength="100" style="flex:1; min-width:200px;">
            <label style="font-size:0.8rem;">Kopie von</label>
            <select name="source">
                <?php foreach ($templates as $t): ?><option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary btn-sm">Anlegen</button>
        </form>
    </div>

    <!-- Server-Zuordnung -->
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-title">Werte je Server</div>
        <p class="text-muted" style="font-size:0.78rem; margin-bottom:0.75rem;">
            Gilt sofort für Bau, Militär, Kämpfe, NPCs und Punkte. Ein Wechsel während der Runde ändert auch den Punktewert vorhandener Schiffe.
            Auch einstellbar unter Server → Kampf.
        </p>
        <?php if (!$servers): ?>
            <p class="text-muted">Noch keine Server.</p>
        <?php else: ?>
        <form method="POST" action="<?= url('/admin/units/assign') ?>">
            <?= Csrf::field() ?>
            <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:0.75rem;">
            <?php foreach ($servers as $s): ?>
                <div class="form-group" style="margin:0;">
                    <label><?= htmlspecialchars($s['name']) ?> <span class="text-muted" style="font-size:0.72rem;">(<?= htmlspecialchars($s['slug']) ?>)</span></label>
                    <select name="server_tpl[<?= (int)$s['id'] ?>]">
                        <?php foreach ($templates as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= $assigned[(int)$s['id']] === (int)$t['id'] ? 'selected' : '' ?>><?= htmlspecialchars($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endforeach; ?>
            </div>
            <div style="text-align:right; margin-top:0.9rem;"><button type="submit" class="btn btn-primary">Zuordnung speichern</button></div>
        </form>
        <?php endif; ?>
    </div>

    <!-- Einheiten (Grunddaten) -->
    <div class="card" id="einheiten" style="padding:0; overflow:hidden;">
        <div class="card-title" style="padding:1rem 1.25rem 0;">Einheiten – Grunddaten</div>
        <p class="text-muted" style="font-size:0.78rem; padding:0 1.25rem; margin-bottom:0.5rem;">
            Namen, Beschreibung, Voraussetzungen, Reihenfolge und Aktiv-Status gelten für alle Vorlagen.
            Die Werte bearbeitest du in einer eigenen Vorlage.
        </p>
        <div class="table-wrap">
        <table>
            <thead><tr><th style="width:40px;">Sort</th><th>Key</th><th>Name</th><th>Art</th><th style="text-align:center;">Aktiv</th><th style="text-align:right;">Aktionen</th></tr></thead>
            <tbody>
            <?php foreach ($units as $u): ?>
            <tr style="<?= !$u['active'] ? 'opacity:0.45;' : '' ?>">
                <td class="text-muted" style="font-size:0.75rem;"><?= (int)$u['sort_order'] ?></td>
                <td><code style="font-size:0.75rem; color:var(--accent);"><?= htmlspecialchars($u['key']) ?></code></td>
                <td style="font-weight:600;"><?= htmlspecialchars($u['general_name']) ?></td>
                <td style="font-size:0.8rem;"><?= $__catLbl[$u['category']] ?? $u['category'] ?></td>
                <td style="text-align:center;">
                    <form method="POST" action="<?= url('/admin/units/unit/' . (int)$u['id'] . '/toggle') ?>">
                        <?= Csrf::field() ?>
                        <button type="submit" class="badge <?= $u['active'] ? 'badge-active' : 'badge-closed' ?>" style="cursor:pointer; border:0;"><?= $u['active'] ? 'Aktiv' : 'Inaktiv' ?></button>
                    </form>
                </td>
                <td style="text-align:right;"><a href="<?= url('/admin/units/unit/' . (int)$u['id']) ?>" class="btn btn-outline btn-sm">Grunddaten</a></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
