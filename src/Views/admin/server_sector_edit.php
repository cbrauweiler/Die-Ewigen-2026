<?php
$pageTitle = 'Sektor ' . (int)$sector['number'] . ' – Admin';
require ROOT . '/src/Views/partials/header.php';

$tab       = $_GET['tab'] ?? 'overview';
$validTabs = ['overview','buildings','resources'];
if (!in_array($tab, $validTabs)) $tab = 'overview';

$saveUrl   = url('/admin/server/'.$server['id'].'/sector/'.$sector['id'].'/save');
$tabLabels = [
    'overview'  => '◈ Übersicht',
    'buildings' => '⬢ Sektorgebäude',
    'resources' => '◆ Sektorlager',
];

$inp = 'style="width:100%; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem;"';
?>

<div class="container">

    <div class="admin-header">
        <div>
            <h1 class="page-title">
                Sektor <?= (int)$sector['number'] ?>
                <?php if (!empty($sector['sector_name'])): ?>
                    <span style="font-size:1rem; font-weight:400; color:var(--text-dim);">— <?= htmlspecialchars($sector['sector_name']) ?></span>
                <?php endif; ?>
            </h1>
            <p class="page-subtitle" style="margin-bottom:0;">
                <?= number_format((int)$sector['total_points']) ?> Punkte
                &nbsp;·&nbsp; <?= (int)$sector['player_count'] ?> Spieler
                &nbsp;·&nbsp; ID <?= (int)$sector['id'] ?>
            </p>
        </div>
        <a href="<?= url('/admin/server/'.$server['id'].'/sectors') ?>" class="btn btn-outline btn-sm">← Sektorliste</a>
    </div>

    <?php if ($error):   ?><div class="alert alert-error"><?=   htmlspecialchars($error)   ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <!-- Tabs -->
    <div style="display:flex; gap:0; border-bottom:1px solid var(--border); margin-bottom:1.25rem; flex-wrap:wrap;">
        <?php foreach ($tabLabels as $t => $label): ?>
        <a href="?tab=<?= $t ?>"
           style="padding:0.6rem 1rem; font-size:0.8rem; text-decoration:none; white-space:nowrap;
                  border-bottom:2px solid <?= $tab===$t?'var(--accent)':'transparent' ?>;
                  color:<?= $tab===$t?'var(--accent)':'var(--text-dim)' ?>;">
            <?= $label ?>
        </a>
        <?php endforeach; ?>
    </div>

    <?php if ($tab === 'overview'): ?>
    <form method="post" action="<?= $saveUrl ?>">
        <input type="hidden" name="section" value="overview">
        <div class="card">
            <div class="card-title">Sektordaten</div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Sektorname</label>
                    <input type="text" name="sector_name" maxlength="64" <?= $inp ?>
                           value="<?= htmlspecialchars($sector['sector_name'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Handelssteuer (0–10%)</label>
                    <input type="number" name="tax_pct" min="0" max="10" <?= $inp ?>
                           value="<?= (int)$sector['tax_pct'] ?>">
                </div>
                <div class="form-group">
                    <label style="color:var(--neon-green);">Sektorkommandant</label>
                    <select name="commander_id" <?= $inp ?>>
                        <option value="0">— keiner —</option>
                        <?php foreach ($sectorPlayers as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= (int)$sector['commander_id'] === (int)$p['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($p['player_name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label style="color:var(--red);">Basiskommandant</label>
                    <select name="base_commander_id" <?= $inp ?>>
                        <option value="0">— keiner —</option>
                        <?php foreach ($sectorPlayers as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= (int)$sector['base_commander_id'] === (int)$p['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($p['player_name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div style="margin-top:1rem; display:flex; justify-content:flex-end;">
                <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
            </div>
        </div>
    </form>
    <?php endif; ?>

    <?php if ($tab === 'buildings'): ?>
    <form method="post" action="<?= $saveUrl ?>">
        <input type="hidden" name="section" value="buildings">
        <div class="card">
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:0.75rem;">
                <div class="card-title" style="margin:0;">Sektorgebäude</div>
                <label style="font-size:0.78rem; color:var(--text-dim); display:flex; align-items:center; gap:0.4rem;">
                    <input type="checkbox" id="toggle-all-sb"
                           onclick="document.querySelectorAll('input.cb-sb').forEach(cb=>cb.checked=this.checked)">
                    Alle umschalten
                </label>
            </div>
            <?php if (empty($sectorBuildings)): ?>
                <p style="color:var(--text-muted); font-size:0.85rem;">Keine Sektorgebäude im Techtree definiert.</p>
            <?php else: ?>
            <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:0.5rem;">
                <?php foreach ($sectorBuildings as $b):
                    $key = htmlspecialchars($b['key']);
                    $isBuilt = isset($built[$b['key']]);
                ?>
                <label style="display:flex; align-items:center; gap:0.5rem; padding:0.5rem 0.75rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; cursor:pointer;">
                    <input type="hidden" name="buildings[<?= $key ?>]" value="0">
                    <input type="checkbox" class="cb-sb" name="buildings[<?= $key ?>]" value="1" <?= $isBuilt ? 'checked' : '' ?>>
                    <span style="font-size:0.85rem;"><?= htmlspecialchars($b['general_name']) ?></span>
                </label>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div style="margin-top:1rem; display:flex; justify-content:flex-end;">
                <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
            </div>
        </div>
    </form>
    <?php endif; ?>

    <?php if ($tab === 'resources'): ?>
    <form method="post" action="<?= $saveUrl ?>">
        <input type="hidden" name="section" value="resources">
        <div class="card">
            <div class="card-title">Sektorlager</div>
            <div class="form-grid">
                <?php foreach (['multiplex','dyharra','iradium','eternium','tronic'] as $r): ?>
                <div class="form-group">
                    <label><?= ucfirst($r) ?></label>
                    <input type="number" name="<?= $r ?>" min="0" step="<?= $r === 'tronic' ? 1 : '0.0001' ?>" <?= $inp ?>
                           value="<?= htmlspecialchars((string)$resources[$r]) ?>">
                </div>
                <?php endforeach; ?>
            </div>
            <div style="margin-top:1rem; display:flex; justify-content:flex-end;">
                <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
            </div>
        </div>
    </form>
    <?php endif; ?>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
