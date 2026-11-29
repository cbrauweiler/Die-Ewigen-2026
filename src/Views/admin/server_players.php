<?php
$pageTitle = 'Spieler – ' . htmlspecialchars($server['name']);
require ROOT . '/src/Views/partials/header.php';
$races  = ['eternal' => 'Ewiger', 'ishtar' => 'Ishtar', 'ktharr' => "K'Tharr", 'ztahara' => "Z'tah-ara"];
$search = trim($_GET['q'] ?? '');
$filtered = $search
    ? array_filter($players, fn($p) => stripos($p['player_name'], $search) !== false)
    : $players;
?>

<div class="container">

    <div class="admin-header">
        <div>
            <h1 class="page-title">Spieler – <?= htmlspecialchars($server['name']) ?></h1>
            <p class="page-subtitle" style="margin-bottom:0;"><?= count($players) ?> Spieler registriert</p>
        </div>
        <div style="display:flex; gap:0.75rem;">
            <a href="<?= url('/admin/players') ?>" class="btn btn-outline btn-sm">← Spieler</a>
            <a href="<?= url('/admin/server/'.$server['id'].'/trade-audit') ?>" class="btn btn-ghost btn-sm">Handel-Audit</a>
            <a href="<?= url('/admin/server/'.$server['id'].'/edit') ?>" class="btn btn-ghost btn-sm">Server-Einstellungen</a>
        </div>
    </div>

    <?php if ($error):   ?><div class="alert alert-error"><?=   htmlspecialchars($error)   ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <details class="card" style="padding:0.75rem 1rem; margin-bottom:1rem;">
        <summary style="cursor:pointer; font-weight:600;">Massenaktionen — bei allen Spielern aufaddieren</summary>
        <form method="post"
              action="<?= url('/admin/server/'.$server['id'].'/players/bulk') ?>"
              style="margin-top:1rem; display:flex; flex-direction:column; gap:0.75rem;"
              onsubmit="return confirm('Massenaktion auf <?= count($players) ?> Spieler anwenden?');">

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(130px,1fr)); gap:0.5rem;">
                <label style="font-size:0.78rem; color:var(--text-dim);">
                    Kollektoren<br>
                    <input type="number" name="add_collectors" min="0" value="0" style="width:100%; padding:0.4rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-variant-numeric:tabular-nums;">
                </label>
                <label style="font-size:0.78rem; color:var(--text-dim);">
                    Multiplex<br>
                    <input type="number" name="add_multiplex" min="0" step="0.01" value="0" style="width:100%; padding:0.4rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-variant-numeric:tabular-nums;">
                </label>
                <label style="font-size:0.78rem; color:var(--text-dim);">
                    Dyharra<br>
                    <input type="number" name="add_dyharra" min="0" step="0.01" value="0" style="width:100%; padding:0.4rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-variant-numeric:tabular-nums;">
                </label>
                <label style="font-size:0.78rem; color:var(--text-dim);">
                    Iradium<br>
                    <input type="number" name="add_iradium" min="0" step="0.01" value="0" style="width:100%; padding:0.4rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-variant-numeric:tabular-nums;">
                </label>
                <label style="font-size:0.78rem; color:var(--text-dim);">
                    Eternium<br>
                    <input type="number" name="add_eternium" min="0" step="0.01" value="0" style="width:100%; padding:0.4rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-variant-numeric:tabular-nums;">
                </label>
                <label style="font-size:0.78rem; color:var(--text-dim);">
                    Tronic<br>
                    <input type="number" name="add_tronic" min="0" value="0" style="width:100%; padding:0.4rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-variant-numeric:tabular-nums;">
                </label>
            </div>

            <div style="display:flex; gap:1.5rem; flex-wrap:wrap; padding-top:0.25rem;">
                <label style="font-size:0.85rem;">
                    <input type="checkbox" name="unlock_buildings" value="1"> Alle Gebäude freischalten
                </label>
                <label style="font-size:0.85rem;">
                    <input type="checkbox" name="unlock_research" value="1"> Alle Forschungen freischalten
                </label>
            </div>

            <p style="font-size:0.72rem; color:var(--text-muted); margin:0;">
                Ressourcen und Kollektoren werden zum bestehenden Wert <strong>addiert</strong>.
                Gebäude/Forschungen werden auf Level 1 gesetzt (höhere Level bleiben unverändert).
                NPCs sind ausgeschlossen.
            </p>

            <div>
                <button type="submit" class="btn btn-primary btn-sm">Anwenden</button>
            </div>
        </form>
    </details>

    <form method="get" style="margin-bottom:1rem; display:flex; gap:0.5rem; max-width:400px;">
        <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Spieler suchen …"
               style="flex:1; padding:0.45rem 0.7rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem;">
        <button type="submit" class="btn btn-outline btn-sm">Suchen</button>
        <?php if ($search): ?>
        <a href="?" class="btn btn-ghost btn-sm">✕</a>
        <?php endif; ?>
    </form>

    <div class="card" style="padding:0; overflow:hidden;">
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Spieler</th>
                    <th>Rasse</th>
                    <th style="text-align:right;">Punkte</th>
                    <th>Rang</th>
                    <th>Koord.</th>
                    <th style="text-align:right; width:80px;"></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($filtered)): ?>
                <tr><td colspan="6" style="text-align:center; padding:2rem; color:var(--text-muted);">
                    <?= $search ? 'Keine Spieler gefunden.' : 'Keine Spieler vorhanden.' ?>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($filtered as $p): ?>
            <tr>
                <td style="font-weight:600;"><?= htmlspecialchars($p['player_name']) ?></td>
                <td>
                    <span style="font-size:0.78rem; font-weight:600; color:var(--race-<?= $p['race'] ?>);">
                        <?= htmlspecialchars($races[$p['race']] ?? $p['race']) ?>
                    </span>
                </td>
                <td style="text-align:right; font-variant-numeric:tabular-nums;"><?= number_format((int)$p['points']) ?></td>
                <td style="font-size:0.78rem; color:var(--text-dim);"><?= htmlspecialchars($p['rank_label'] ?? '–') ?></td>
                <td style="font-size:0.78rem; font-family:monospace; color:var(--text-muted);">
                    <?= $p['sector_num'] !== null ? $p['sector_num'].':'.$p['system_number'] : '–' ?>
                </td>
                <td style="text-align:right;">
                    <a href="<?= url('/admin/server/'.$server['id'].'/player/'.$p['id']) ?>"
                       class="btn btn-outline btn-sm">Bearbeiten</a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
