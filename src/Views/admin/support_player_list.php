<?php
$pageTitle = 'Support – ' . htmlspecialchars($server['name']);
require ROOT . '/src/Views/partials/header.php';
$races = ['eternal' => 'Ewiger', 'ishtar' => 'Ishtar', 'ktharr' => "K'Tharr", 'ztahara' => "Z'tah-ara"];
?>

<div class="container">

    <div class="admin-header">
        <div>
            <h1 class="page-title">Support – <?= htmlspecialchars($server['name']) ?></h1>
            <p class="page-subtitle" style="margin-bottom:0;"><?= count($players) ?> Spieler</p>
        </div>
        <a href="<?= url('/admin/support') ?>" class="btn btn-outline btn-sm">← Support</a>
    </div>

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
                    <th>Status</th>
                    <th style="text-align:right; width:80px;"></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($players)): ?>
                <tr><td colspan="5" style="text-align:center; padding:2rem; color:var(--text-muted);">
                    <?= $search ? 'Keine Spieler gefunden.' : 'Keine Spieler vorhanden.' ?>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($players as $p): ?>
            <?php
                $hfBan       = !empty($p['hyperfunk_banned_until']) && strtotime($p['hyperfunk_banned_until']) > time();
                $vacation    = !empty($p['vacation_until']) && strtotime($p['vacation_until']) > time();
                $manualVac   = !empty($p['vacation_started_at']);
                $deletion    = !empty($p['deletion_at']);
            ?>
            <tr>
                <td style="font-weight:600;"><?= htmlspecialchars($p['player_name']) ?></td>
                <td>
                    <span style="font-size:0.78rem; font-weight:600; color:var(--race-<?= $p['race'] ?>);">
                        <?= htmlspecialchars($races[$p['race']] ?? $p['race']) ?>
                    </span>
                </td>
                <td style="text-align:right; font-variant-numeric:tabular-nums;"><?= number_format((int)$p['points']) ?></td>
                <td>
                    <?php if ($hfBan): ?>
                    <span class="badge badge-closed" style="font-size:0.7rem;">HF-Sperre</span>
                    <?php endif; ?>
                    <?php if ($vacation): ?>
                    <span class="badge badge-invite" style="font-size:0.7rem;">Urlaub</span>
                    <?php endif; ?>
                    <?php if ($manualVac): ?>
                    <span class="badge badge-invite" style="font-size:0.7rem;" title="Manueller Urlaubsmodus seit <?= date('d.m.Y H:i', strtotime($p['vacation_started_at'])) ?>">🌴 Urlaub (manuell)</span>
                    <?php endif; ?>
                    <?php if ($deletion): ?>
                    <span class="badge badge-closed" style="font-size:0.7rem;" title="Löschmodus seit <?= date('d.m.Y H:i', strtotime($p['deletion_at'])) ?>">⚠ Löschmodus</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:right;">
                    <a href="<?= url('/admin/support/'.$server['id'].'/player/'.$p['id']) ?>"
                       class="btn btn-outline btn-sm">Prüfen</a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
