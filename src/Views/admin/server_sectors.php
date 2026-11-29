<?php
$pageTitle = 'Sektoren – ' . htmlspecialchars($server['name']);
require ROOT . '/src/Views/partials/header.php';
?>

<div class="container">

    <div class="admin-header">
        <div>
            <h1 class="page-title">Sektoren – <?= htmlspecialchars($server['name']) ?></h1>
            <p class="page-subtitle" style="margin-bottom:0;"><?= count($sectors) ?> Sektoren</p>
        </div>
        <div style="display:flex; gap:0.75rem;">
            <a href="<?= url('/admin/sectors') ?>" class="btn btn-outline btn-sm">← Sektoren</a>
            <a href="<?= url('/admin/server/'.$server['id'].'/players') ?>" class="btn btn-ghost btn-sm">Spieler</a>
            <a href="<?= url('/admin/server/'.$server['id'].'/edit') ?>" class="btn btn-ghost btn-sm">Server-Einstellungen</a>
        </div>
    </div>

    <?php if ($error):   ?><div class="alert alert-error"><?=   htmlspecialchars($error)   ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <div class="card" style="padding:0; overflow:hidden;">
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">Nr.</th>
                    <th>Name</th>
                    <th>Sektorkommandant</th>
                    <th>Basiskommandant</th>
                    <th style="text-align:right;">Steuer</th>
                    <th style="text-align:right;">Spieler</th>
                    <th style="text-align:right;">Punkte</th>
                    <th style="text-align:right;">Gebäude</th>
                    <th style="text-align:right; width:80px;"></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($sectors)): ?>
                <tr><td colspan="9" style="text-align:center; padding:2rem; color:var(--text-muted);">
                    Keine Sektoren vorhanden.
                </td></tr>
            <?php endif; ?>
            <?php foreach ($sectors as $s): ?>
            <tr>
                <td style="font-family:var(--font-display); font-weight:700;"><?= (int)$s['number'] ?></td>
                <td style="font-weight:600;"><?= $s['sector_name'] ? htmlspecialchars($s['sector_name']) : '<span style="color:var(--text-muted);">–</span>' ?></td>
                <td style="font-size:0.82rem;">
                    <?php if (!empty($s['commander_name'])): ?>
                        <span style="color:var(--neon-green); font-weight:600;"><?= htmlspecialchars($s['commander_name']) ?></span>
                    <?php else: ?>
                        <span style="color:var(--text-muted);">–</span>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.82rem;">
                    <?php if (!empty($s['bk_name'])): ?>
                        <span style="color:var(--red); font-weight:600;"><?= htmlspecialchars($s['bk_name']) ?></span>
                    <?php else: ?>
                        <span style="color:var(--text-muted);">–</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:right; font-variant-numeric:tabular-nums;"><?= (int)$s['tax_pct'] ?>%</td>
                <td style="text-align:right; font-variant-numeric:tabular-nums;"><?= (int)$s['player_count'] ?></td>
                <td style="text-align:right; font-variant-numeric:tabular-nums;"><?= number_format((int)$s['total_points']) ?></td>
                <td style="text-align:right; font-variant-numeric:tabular-nums;"><?= (int)$s['building_count'] ?></td>
                <td style="text-align:right;">
                    <a href="<?= url('/admin/server/'.$server['id'].'/sector/'.$s['id']) ?>"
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
