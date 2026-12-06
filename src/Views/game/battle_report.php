<?php
$pageTitle = 'Kampfbericht';
require ROOT . '/src/Views/game/partials/layout_start.php';
require_once ROOT . '/src/Core/BattleReportRenderer.php';

$db = \DieEwigen\Core\Database::server($slug);
?>

<div class="game-page-title" style="display:flex; align-items:center; gap:1rem; margin-bottom:1rem;">
    <span>⚔ Kampfbericht #<?= $report['id'] ?></span>
    <span style="font-size:0.75rem; color:var(--text-muted); font-weight:400;">
        <?= date('d.m.Y H:i', strtotime($report['happened_at'])) ?>
    </span>
    <a href="javascript:history.back()" class="btn btn-ghost btn-sm" style="margin-left:auto;">← Zurück</a>
</div>

<?= \DieEwigen\Core\BattleReportRenderer::render($result, false, $db, (int)$player['id']) ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
