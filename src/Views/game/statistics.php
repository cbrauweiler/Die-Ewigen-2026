<?php
$pageTitle = 'Statistik';
require ROOT . '/src/Views/game/partials/layout_start.php';

use DieEwigen\Core\PlayerStats;

$h   = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$num = fn($v) => number_format((float)$v, 0, ',', '.');

require ROOT . '/src/Views/game/partials/st_chart.php';   // $short, $step, $chart

$weekday = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
$stolenSum = array_sum(array_column($thefts['stolen'], 'quantity'));
$lostSum   = array_sum(array_column($thefts['lost'], 'quantity'));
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

<!-- ═══ Kollektorenraub ═══════════════════════════════════════════════════ -->
<div class="card st-card" style="padding:0; overflow:hidden;">
    <div class="st-tabs" role="tablist">
        <a href="?tab=stolen" class="st-tab<?= $tab === 'stolen' ? ' active' : '' ?>" role="tab" data-tab="stolen" aria-selected="<?= $tab === 'stolen' ? 'true' : 'false' ?>">
            Erbeutete Kollektoren <span class="st-count"><?= $num($stolenSum) ?></span>
        </a>
        <a href="?tab=lost" class="st-tab<?= $tab === 'lost' ? ' active' : '' ?>" role="tab" data-tab="lost" aria-selected="<?= $tab === 'lost' ? 'true' : 'false' ?>">
            Verlorene Kollektoren <span class="st-count"><?= $num($lostSum) ?></span>
        </a>
    </div>
    <?php foreach (['stolen' => 'Ziel', 'lost' => 'Angreifer'] as $key => $who): $list = $thefts[$key]; ?>
    <div class="st-pane" data-pane="<?= $key ?>" <?= $tab === $key ? '' : 'hidden' ?>>
        <?php if (!$list): ?>
            <p class="text-muted" style="padding:1rem; margin:0; font-size:0.85rem;">
                <?= $key === 'stolen' ? 'Bei deinen Angriffen wurden in dieser Runde noch keine Kollektoren erbeutet.' : 'Dir wurden in dieser Runde noch keine Kollektoren geraubt.' ?>
            </p>
        <?php else: ?>
        <div class="table-wrap">
        <table class="st-list">
            <thead><tr><th>Zeitpunkt</th><th><?= $who ?></th><th>Koordinaten</th><th class="num">Kollektoren</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($list as $r): $sec = (int)explode(':', $r['coord'])[0]; ?>
                <tr>
                    <td style="white-space:nowrap;"><?= $h(date('d.m.Y H:i', strtotime($r['time']))) ?></td>
                    <td><?= $r['name'] !== '' ? $h($r['name']) : '<span class="text-muted">gelöschter Spieler</span>' ?></td>
                    <td><?php if ($sec > 0): ?><a href="<?= url('/game/' . $slug . '/sector/' . $sec) ?>"><?= $h($r['coord']) ?></a><?php else: ?><?= $h($r['coord'] ?: '–') ?><?php endif; ?></td>
                    <td class="num"><b><?= $num($r['quantity']) ?></b></td>
                    <td style="text-align:right;"><a href="<?= url('/game/' . $slug . '/battle-report/' . (int)$r['report_id']) ?>" class="btn btn-ghost btn-sm">Bericht</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <p class="st-note" style="padding:0 1rem 0.8rem;">Koordinaten zum Zeitpunkt des Kampfes.</p>
</div>

<script>
(function () {
    // Tabs ohne Neuladen umschalten (Links funktionieren auch ohne JS)
    document.querySelectorAll('.st-tab').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            var t = a.dataset.tab;
            document.querySelectorAll('.st-tab').forEach(function (b) {
                b.classList.toggle('active', b === a);
                b.setAttribute('aria-selected', b === a ? 'true' : 'false');
            });
            document.querySelectorAll('.st-pane').forEach(function (p) { p.hidden = p.dataset.pane !== t; });
            history.replaceState(null, '', '?tab=' + t);
        });
    });

})();
</script>
<?php require ROOT . '/src/Views/game/partials/st_chart_js.php'; ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
