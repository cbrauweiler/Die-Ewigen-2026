<?php
$pageTitle = 'Fortschrittsbelohnungen';
require ROOT . '/src/Views/partials/header.php';

use DieEwigen\Core\Csrf;
use DieEwigen\Core\ProgressRewards;

$h  = fn($v) => htmlspecialchars((string)$v);
$nf = fn($n) => number_format((int)$n, 0, ',', '.');
?>

<div class="container">
    <div class="admin-header">
        <div>
            <h1 class="page-title">Fortschrittsbelohnungen</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Ziele mit Stufen für alle Server – Anzeige und Gutschrift auf der Übersicht</p>
        </div>
        <div style="display:flex; gap:0.75rem;">
            <form method="POST" action="<?= url('/admin/progress/defaults') ?>">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-outline btn-sm" title="Fehlende Beispielziele anlegen – bestehende bleiben unverändert">Beispielziele ergänzen</button>
            </form>
            <a href="<?= url('/admin/progress/new') ?>" class="btn btn-primary">+ Neues Ziel</a>
        </div>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $h($success) ?></div><?php endif; ?>

    <div class="card" style="margin-bottom:1.25rem; font-size:0.82rem; line-height:1.5;">
        <strong>So funktioniert's (wie im Original):</strong> Jedes Ziel misst eine Kennzahl des Spielers und hat mehrere Stufen.
        Eine Stufe ist ab dem Rundenalter <em>„frei ab WT“</em> freigeschaltet. Erreicht der Spieler den Zielwert einer
        freigeschalteten Stufe, wird die Belohnung beim nächsten Aufruf der Übersicht gutgeschrieben und per Nachricht gemeldet –
        jede Stufe genau einmal pro Runde. Beim Rundenreset beginnen alle wieder bei Stufe 0.
    </div>

    <div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th style="width:40px;">Sort</th>
                <th>Ziel</th>
                <th>Kennzahl</th>
                <th style="text-align:center;">Stufen</th>
                <th>Zielwerte</th>
                <th>Belohnungen</th>
                <th style="text-align:center;">Aktiv</th>
                <th style="text-align:right;">Aktion</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($goals as $g):
            $st = $g['stages']; $first = $st[0] ?? null; $last = $st ? $st[count($st) - 1] : null; ?>
        <tr style="<?= $g['active'] ? '' : 'opacity:0.5;' ?>">
            <td class="text-muted"><?= (int)$g['sort_order'] ?></td>
            <td style="font-weight:600;"><?= $h($g['name']) ?></td>
            <td style="font-size:0.78rem;"><?= $h(ProgressRewards::METRICS[$g['metric']]['label'] ?? $g['metric'] . ' (unbekannt)') ?></td>
            <td style="text-align:center;"><?= count($st) ?></td>
            <td style="font-size:0.78rem;"><?= $first ? $nf($first['target']) . ' … ' . $nf($last['target']) : '–' ?></td>
            <td style="font-size:0.78rem;"><?= $first ? $nf($first['amount']) . ' … ' . $nf($last['amount']) . ' ' . $h(ProgressRewards::rewardLabel($last)) : '–' ?></td>
            <td style="text-align:center;">
                <form method="POST" action="<?= url('/admin/progress/' . (int)$g['id'] . '/toggle') ?>" style="display:inline;">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm" style="color:<?= $g['active'] ? 'var(--green)' : 'var(--text-muted)' ?>;"><?= $g['active'] ? '● an' : '○ aus' ?></button>
                </form>
            </td>
            <td style="text-align:right; white-space:nowrap;">
                <a href="<?= url('/admin/progress/' . (int)$g['id']) ?>" class="btn btn-outline btn-sm">Bearbeiten</a>
                <form method="POST" action="<?= url('/admin/progress/' . (int)$g['id'] . '/delete') ?>" style="display:inline;"
                      onsubmit="return confirm('Ziel wirklich löschen?');">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--red);">✕</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$goals): ?>
        <tr><td colspan="8" class="text-muted" style="text-align:center; padding:1rem;">Keine Ziele angelegt.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
    </div>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
