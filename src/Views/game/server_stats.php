<?php
/**
 * Öffentliche Serverstatistik – anonyme Summen aller Spieler (Core\ServerStats).
 * Erwartet: $stats, $shipNames, $raceDefs
 */
$pageTitle = 'Serverstatistik';
require ROOT . '/src/Views/game/partials/layout_start.php';

$h   = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$num = fn($v) => number_format((float)$v, 0, ',', '.');
$pct = fn($a, $b) => $b > 0 ? round($a * 100 / $b, 1) : 0;
require ROOT . '/src/Views/game/partials/st_chart.php';   // $chart

$ov      = $stats['overview'];
$cols    = $stats['cols'];
$battles = $stats['battles'];

// Schiffsklassen in Techtree-Reihenfolge, unbekannte Klassen dahinter
$order = array_keys($shipNames);
foreach (array_keys($stats['classes']) as $k) if (!in_array($k, $order, true)) $order[] = $k;
$shipName = fn($k) => $shipNames[$k] ?? \DieEwigen\Core\ServerStats::CLASS_NAMES[$k] ?? ucfirst((string)$k);
$classTotal = array_sum($stats['classes']);
$classMax   = $stats['classes'] ? max($stats['classes']) : 0;

$raceTotal = 0;
foreach ($stats['races'] as $r) $raceTotal += $r['humans'] + $r['npcs'];
?>

<div class="game-page-title">Statistik</div>
<?php $statView = 'server'; require ROOT . '/src/Views/game/partials/st_switch.php'; ?>

<p class="st-note ss-note">Alle Werte sind Summen über den ganzen Server – ohne Namen und Koordinaten.
    Stand <?= $h(date('H:i', strtotime($stats['at']))) ?> Uhr, wird alle <?= (int)(\DieEwigen\Core\ServerStats::CACHE_SEC / 60) ?> Minuten aktualisiert.</p>

<!-- ═══ Überblick ═════════════════════════════════════════════════════════ -->
<div class="ss-kpis">
    <div class="card ss-kpi"><span class="ss-kpi-v"><?= $num($ov['humans']) ?></span><span class="ss-kpi-l">Spieler</span><small><?= $num($ov['active']) ?> aktiv in 24 h</small></div>
    <div class="card ss-kpi"><span class="ss-kpi-v"><?= $num($ov['npcs']) ?></span><span class="ss-kpi-l">NPCs</span></div>
    <div class="card ss-kpi"><span class="ss-kpi-v"><?= $num($ov['alliances']) ?></span><span class="ss-kpi-l">Allianzen</span></div>
    <div class="card ss-kpi"><span class="ss-kpi-v"><?= $num($ov['sectors']) ?></span><span class="ss-kpi-l">Belegte Sektoren</span></div>
    <div class="card ss-kpi"><span class="ss-kpi-v"><?= $num($ov['collectors']) ?></span><span class="ss-kpi-l">Kollektoren</span><small>Ø <?= number_format($cols['avg'], 1, ',', '.') ?> je System</small></div>
    <?php if (isset($ov['agents'])): /* fehlt im Cache älterer Versionen */ ?>
    <div class="card ss-kpi" title="Bestand aller Spieler und NPCs, ohne Agenten, die gerade auf Mission sind"><span class="ss-kpi-v"><?= $num($ov['agents']) ?></span><span class="ss-kpi-l">Vorhandene Geheimagenten</span><small>Ø <?= number_format($raceTotal > 0 ? $ov['agents'] / $raceTotal : 0, 1, ',', '.') ?> je System</small></div>
    <?php endif; ?>
    <div class="card ss-kpi"><span class="ss-kpi-v"><?= $num($battles['total']) ?></span><span class="ss-kpi-l">Kämpfe in dieser Runde</span><small><?= $num($battles['day']) ?> in 24 h</small></div>
</div>

<!-- ═══ Verlauf ═══════════════════════════════════════════════════════════ -->
<div class="st-charts">
    <?= $chart('Punkte aller Spieler', 'points', $stats['series']) ?>
    <?= $chart('Kollektoren aller Spieler', 'collectors', $stats['series']) ?>
</div>

<div class="ss-grid">
    <!-- ═══ Rassenverteilung ══════════════════════════════════════════════ -->
    <div class="card st-card">
        <div class="st-head"><span class="st-title">Rassenverteilung</span><span class="text-muted st-sub"><?= $num($raceTotal) ?> Systeme</span></div>
        <?php foreach ($raceDefs as $rk => $rd):
            $r = $stats['races'][$rk] ?? ['humans' => 0, 'npcs' => 0];
            $all = $r['humans'] + $r['npcs'];
            $rc  = $rd['color'] ?? '#888'; ?>
        <div class="ss-bar-row">
            <span class="ss-bar-l"><i class="ss-dot" style="--c:<?= $h($rc) ?>"></i><?= $h($rd['name'] ?? $rk) ?></span>
            <span class="ss-bar"><i style="--c:<?= $h($rc) ?>; width:<?= $pct($all, $raceTotal) ?>%"></i></span>
            <span class="ss-bar-v"><?= $pct($all, $raceTotal) ?> %</span>
            <small class="ss-bar-sub"><?= $num($r['humans']) ?> Spieler · <?= $num($r['npcs']) ?> NPCs</small>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- ═══ Kollektoren ═══════════════════════════════════════════════════ -->
    <div class="card st-card">
        <div class="st-head"><span class="st-title">Kollektoren</span></div>
        <table class="ss-facts">
            <tr><th>Bestand auf dem Server</th><td><?= $num($cols['total']) ?></td></tr>
            <tr><th>In Kämpfen erbeutet (Runde)</th><td><?= $num($cols['stolen']) ?></td></tr>
            <tr><th class="ss-indent">… von Spielern</th><td><?= $num($cols['by_humans']) ?></td></tr>
            <tr><th class="ss-indent">… von NPCs</th><td><?= $num($cols['by_npcs']) ?></td></tr>
            <tr><th>Erbeutet in 24 h</th><td><?= $num($cols['stolen_day']) ?></td></tr>
            <tr><th>Erfolgreiche Raubzüge</th><td><?= $num($cols['raids']) ?></td></tr>
            <tr><th>Größte Beute in einem Kampf</th><td><?= $num($cols['biggest']) ?></td></tr>
            <tr><th>Siege der Angreifer</th><td><?= $num($battles['won']) ?> von <?= $num($battles['total']) ?> (<?= $pct($battles['won'], $battles['total']) ?> %)</td></tr>
        </table>
    </div>
</div>

<!-- ═══ Schiffsklassen ════════════════════════════════════════════════════ -->
<div class="card st-card">
    <div class="st-head"><span class="st-title">Schiffsklassen</span><span class="text-muted st-sub"><?= $num($classTotal) ?> Schiffe auf dem Server</span></div>
    <?php if (!$classTotal): ?>
        <p class="st-note">Noch keine Schiffe gebaut.</p>
    <?php endif; ?>
    <?php foreach ($order as $k): if (empty($stats['classes'][$k])) continue; $n = $stats['classes'][$k]; ?>
    <div class="ss-bar-row">
        <span class="ss-bar-l"><?= $h($shipName($k)) ?></span>
        <span class="ss-bar"><i style="width:<?= $classMax > 0 ? round($n * 100 / $classMax, 1) : 0 ?>%"></i></span>
        <span class="ss-bar-v"><?= $num($n) ?></span>
        <small class="ss-bar-sub"><?= $pct($n, $classTotal) ?> %</small>
    </div>
    <?php endforeach; ?>
</div>

<?php require ROOT . '/src/Views/game/partials/st_chart_js.php'; ?>
<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
