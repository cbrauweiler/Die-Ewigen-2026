<?php
$pageTitle = 'Missionen';
require ROOT . '/src/Views/partials/header.php';

use DieEwigen\Core\Csrf;
use DieEwigen\Core\Missions;

$defaults = require ROOT . '/config/server_defaults.php';
$shipLabels = ['jaeger'=>'Jäger','jagdboot'=>'Jagdboot','zerstoerer'=>'Zerstörer','kreuzer'=>'Kreuzer',
               'schlachtschiff'=>'Schlachtschiff','bomber'=>'Bomber','transmitterschiff'=>'Transmitter','traeger'=>'Träger'];
$shipName = fn($k) => $shipLabels[$k] ?? $k;
$baseText = function (array $list) use ($shipName): string {
    $p = [];
    foreach ($list as $e) $p[] = number_format($e['base'], 0, ',', '.') . ' ' . Missions::label($e, $shipName);
    return implode(', ', $p);
};
?>

<div class="container">
    <div class="admin-header">
        <div>
            <h1 class="page-title">Missionen</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Missionskatalog für alle Server (Gebäude „Missionszentrale“, Menüpunkt „Missionen“)</p>
        </div>
        <div style="display:flex; gap:0.75rem;">
            <form method="POST" action="<?= url('/admin/missions/defaults') ?>">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-outline btn-sm" title="Fehlende Standardmissionen anlegen – bestehende bleiben unverändert">Standardmissionen ergänzen</button>
            </form>
            <a href="<?= url('/admin/missions/new') ?>" class="btn btn-primary">+ Neue Mission</a>
        </div>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <div class="card" style="margin-bottom:1.25rem; font-size:0.82rem; line-height:1.5;">
        <strong>So funktioniert's:</strong> Einsatz und Belohnung sind <em>Basiswerte</em>. Mit dem Rundenalter wächst beides:
        Faktor = 1 + Stufe% · log₂(1 + WT / Skalierungs-WT), gedeckelt. Einsatz und Ressourcen wachsen mit dem vollen Faktor,
        Tronic, Kollektoren und Agenten mit dem halben Zuwachs. Einstellbar pro Server unter
        <em>Server bearbeiten → Spielregeln → Missionen</em>.
        <div class="text-muted" style="margin-top:0.4rem;">Mit den Standardwerten:
            <?php foreach ([0, 500, 1500, 5000, 20000] as $w): ?>
                WT <?= number_format($w, 0, ',', '.') ?> = ×<?= str_replace('.', ',', (string)Missions::factor($w, $defaults)) ?><?= $w < 20000 ? ' · ' : '' ?>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th style="width:40px;">Sort</th>
                <th>Mission</th>
                <th>Einsatz (Basis)</th>
                <th>Belohnung (Basis)</th>
                <th style="text-align:center;">Dauer</th>
                <th style="text-align:center;">Abklingzeit</th>
                <th style="text-align:center;">Erfolg</th>
                <th style="text-align:center;">Ab WT</th>
                <th style="text-align:center;">Aktiv</th>
                <th style="text-align:right;">Aktion</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($missions as $m): ?>
        <tr style="<?= $m['active'] ? '' : 'opacity:0.5;' ?>">
            <td class="text-muted"><?= (int)$m['sort_order'] ?></td>
            <td>
                <div style="font-weight:600;"><?= htmlspecialchars($m['icon']) ?> <?= htmlspecialchars($m['name']) ?></div>
                <code style="font-size:0.7rem; color:var(--text-muted);"><?= htmlspecialchars($m['key']) ?></code>
            </td>
            <td style="font-size:0.78rem;"><?= htmlspecialchars(implode(', ', array_filter([
                $m['cargo'] > 0 ? '1 Flotte · ' . number_format($m['cargo'], 0, ',', '.') . ' Frachtraum' : '',
                $m['units'] ? $baseText($m['units']) : '',
            ]))) ?></td>
            <td style="font-size:0.78rem;"><?= htmlspecialchars($baseText($m['rewards'])) ?></td>
            <td style="text-align:center;"><?= (int)$m['duration_kt'] ?> KT</td>
            <td style="text-align:center;"><?= (int)$m['cooldown_kt'] ?> KT</td>
            <td style="text-align:center;"><?= (int)$m['success_pct'] ?> %</td>
            <td style="text-align:center;"><?= (int)$m['min_round_wt'] ?></td>
            <td style="text-align:center;">
                <form method="POST" action="<?= url('/admin/missions/' . (int)$m['id'] . '/toggle') ?>" style="display:inline;">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm" style="color:<?= $m['active'] ? 'var(--green)' : 'var(--text-muted)' ?>;"><?= $m['active'] ? '● an' : '○ aus' ?></button>
                </form>
            </td>
            <td style="text-align:right; white-space:nowrap;">
                <a href="<?= url('/admin/missions/' . (int)$m['id']) ?>" class="btn btn-outline btn-sm">Bearbeiten</a>
                <form method="POST" action="<?= url('/admin/missions/' . (int)$m['id'] . '/delete') ?>" style="display:inline;"
                      onsubmit="return confirm('Mission wirklich löschen?');">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--red);">✕</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$missions): ?>
        <tr><td colspan="10" class="text-muted" style="text-align:center; padding:1rem;">Keine Missionen angelegt.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
    </div>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
