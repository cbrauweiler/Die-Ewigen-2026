<?php
$pageTitle = 'Statistik';
require ROOT . '/src/Views/game/partials/layout_start.php';

use DieEwigen\Core\PlayerStats;

$h   = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$num = fn($v) => number_format((float)$v, 0, ',', '.');

require ROOT . '/src/Views/game/partials/st_chart.php';   // $short, $step, $chart

$weekday = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
?>

<div class="game-page-title">Statistik</div>
<?php $statView = 'mine'; require ROOT . '/src/Views/game/partials/st_switch.php'; ?>

<!-- ═══ Onlinezeiten ══════════════════════════════════════════════════════ -->
<div class="card st-card">
    <div class="st-head"><span class="st-title">Onlinezeiten</span><span class="text-muted st-sub">letzte <?= PlayerStats::ACTIVITY_DAYS ?> Tage, je Stunde</span></div>
    <div class="table-wrap">
    <div class="st-activity" role="table" aria-label="Onlinezeiten je Tag und Stunde">
        <span></span>
        <?php for ($hh = 0; $hh < 24; $hh++): ?><span class="st-hour"><?= $hh % 3 === 0 ? sprintf('%02d', $hh) : '' ?></span><?php endfor; ?>
        <?php foreach ($activity as $i => $day): $ts = strtotime($day['day']); $label = $i === 0 ? 'heute' : $weekday[(int)date('w', $ts)] . ' ' . date('d.m.', $ts); ?>
            <span class="st-day"><?= $h($label) ?></span>
            <?php foreach ($day['hours'] as $hh => $lvl): ?>
                <?php if ($lvl === null): ?>
                    <span class="st-cell st-future" title="<?= $h(date('d.m.', $ts) . ' ' . sprintf('%02d', $hh) . ' Uhr: noch nicht vergangen') ?>"></span>
                <?php else: ?>
                    <span class="st-cell st-lvl<?= (int)$lvl ?>" title="<?= $h(date('d.m.', $ts) . ' ' . sprintf('%02d', $hh) . ' Uhr: ' . PlayerStats::LEVELS[(int)$lvl]) ?>"></span>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>
    </div>
    <div class="st-legend">
        <?php foreach (PlayerStats::LEVELS as $lvl => $label): ?>
            <span><i class="st-cell st-lvl<?= $lvl ?>"></i><?= $h($label) ?></span>
        <?php endforeach; ?>
    </div>
</div>

<!-- ═══ Verlauf ═══════════════════════════════════════════════════════════ -->
<div class="st-charts">
    <?= $chart('Punkteverlauf', 'points', $series) ?>
    <?= $chart('Kollektorenverlauf', 'collectors', $series) ?>
</div>

<!-- ═══ Kämpfe ════════════════════════════════════════════════════════════ -->
<?php require ROOT . '/src/Views/game/partials/st_battles.php'; ?>

<?php require ROOT . '/src/Views/game/partials/st_chart_js.php'; ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
