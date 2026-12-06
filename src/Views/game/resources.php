<?php
$pageTitle = 'Ressourcen';
require ROOT . '/src/Views/game/partials/layout_start.php';

$db = \DieEwigen\Core\Database::server($slug);

// Kollektoren
$collectorCount = $collectors;
$costParams     = \DieEwigen\Core\CollectorCost::params($serverCfg);
$energyPerWt    = (float)($serverCfg['collector_energy_per_wt'] ?? 10);
// Geheimdienst-Sabotage „Kollektoren“: weniger Energie je Kollektor (wie cron/wt.php)
$colSabotage    = \DieEwigen\Core\Intel::activeAgainst(\DieEwigen\Core\Database::server($slug), (int)$player['id'], \DieEwigen\Core\Missions::roundWt(\DieEwigen\Core\Database::server($slug)))['collector'] ?? 0;
if ($colSabotage) $energyPerWt = max(0.0, $energyPerWt - \DieEwigen\Core\Intel::sabotageParams('collector', $serverCfg)['effect']);

$collectorMax   = (int)($serverCfg['collector_max'] ?? 0); // 0 = unbegrenzt
$hardCap        = $collectorMax > 0 ? $collectorMax : 999999;
$inQueue = (int)$db->fetchValue(
    "SELECT COALESCE(SUM(quantity),0) FROM build_queue WHERE player_id = ? AND type = 'collector'",
    [$player['id']]
);
// Baugruppen: GROUP BY ticks_remaining (jede Gruppe = eigener Bauauftrag)
$collectorGroups = $db->fetchAll(
    "SELECT SUM(quantity) AS qty, ticks_remaining, ticks_total, MIN(started_at) AS started_at
     FROM build_queue
     WHERE player_id = ? AND type = 'collector'
     GROUP BY ticks_remaining, ticks_total
     ORDER BY ticks_remaining ASC",
    [$player['id']]
);
$buildWt = (int)($serverCfg['collector_build_wt'] ?? 4);
$effectiveCount = $collectorCount + $inQueue;

// Kosten für Kollektor #1
$nextCost  = \DieEwigen\Core\CollectorCost::single($effectiveCount, $serverCfg);
$nextCostM = $nextCost['multiplex'];
$nextCostD = $nextCost['dyharra'];

// Sektorartefakt-Boost auf Kollektor-Output (selbe Formel wie processPlayerWT in cron/wt.php)
$artifactBoostPct = (float)($artifactEffects['collector_pct'] ?? 0);
$baseEnergy       = $collectorCount * $energyPerWt;
$collectorEnergy  = $artifactBoostPct > 0
    ? round($baseEnergy * (1.0 + $artifactBoostPct / 100.0), 1)
    : $baseEnergy;
// Kriegsartefakte: fester Energiestrom je Artefakt (wie cron/wt.php, ohne Boost/Sabotage)
$warArtifacts     = (int)($player['war_artifacts'] ?? 0);
$warEnergyPer     = max(0.0, (float)($serverCfg['war_artifact_energy_per_wt'] ?? 100));
$warEnergy        = $warArtifacts * $warEnergyPer;
$totalEnergy      = $collectorEnergy + $warEnergy;

$bld = $buildings;
$hasKollektorfabrik = isset($bld['kollektorfabrik']);
$wandlerStatus = [
    'multiplex' => isset($bld['hochleistungsumwandler_m']) ? 'advanced' : (isset($bld['umwandler_m']) ? 'standard' : 'none'),
    'dyharra'   => isset($bld['hochleistungsumwandler_d']) ? 'advanced' : (isset($bld['umwandler_d']) ? 'standard' : 'none'),
    'iradium'   => isset($bld['hochleistungsumwandler_i']) ? 'advanced' : (isset($bld['umwandler_i']) ? 'standard' : 'none'),
    'eternium'  => isset($bld['hochleistungsumwandler_e']) ? 'advanced' : (isset($bld['umwandler_e']) ? 'standard' : 'none'),
];
$hasAnyWandler = in_array('standard', $wandlerStatus) || in_array('advanced', $wandlerStatus);
// Solange nur ein Wandler steht, bekommt er fest 100 % (Converters-Regel) – nicht verstellbar
$builtRes     = array_keys(array_filter($wandlerStatus, fn($s) => $s !== 'none'));
$convLocked   = count($builtRes) === 1;

// Wandler-Verhältnisse
$ratios = [
    'multiplex' => ['std' => (float)($serverCfg['converter_ratio_multiplex'] ?? 2),  'adv' => (float)($serverCfg['converter_adv_ratio_multiplex'] ?? 1),  'color' => '#4a9eff', 'label' => 'Multiplex'],
    'dyharra'   => ['std' => (float)($serverCfg['converter_ratio_dyharra']   ?? 4),  'adv' => (float)($serverCfg['converter_adv_ratio_dyharra']   ?? 2),  'color' => '#2ecc71', 'label' => 'Dyharra'],
    'iradium'   => ['std' => (float)($serverCfg['converter_ratio_iradium']   ?? 6),  'adv' => (float)($serverCfg['converter_adv_ratio_iradium']   ?? 3),  'color' => '#e67e22', 'label' => 'Iradium'],
    'eternium'  => ['std' => (float)($serverCfg['converter_ratio_eternium']  ?? 8),  'adv' => (float)($serverCfg['converter_adv_ratio_eternium']  ?? 4),  'color' => '#8e44ad', 'label' => 'Eternium'],
];

// Aktive Wandler-Einstellungen
$converterRows = $converters;
$convMap = [];
foreach ($converterRows as $c) {
    $convMap[$c['active_resource']] = $c;
}

// Wie viele Kollektoren kann sich der Spieler maximal leisten?
$resM = (float)($resources['multiplex'] ?? 0);
$resD = (float)($resources['dyharra']   ?? 0);
$maxBuildable = \DieEwigen\Core\CollectorCost::affordable($effectiveCount, max(0, min(999, $hardCap - $effectiveCount)), $resM, $resD, $serverCfg)['count'];

$error   = $_SESSION['game_error']   ?? null;
$success = $_SESSION['game_success'] ?? null;
unset($_SESSION['game_error'], $_SESSION['game_success']);
?>

<div class="game-page-title">Ressourcen & Energie</div>
<?php if ($colSabotage): ?><div class="alert alert-error">🕵 Die Kollektoren wurden sabotiert: noch <strong><?= (int)$colSabotage ?> WT</strong> nur <?= \DieEwigen\Core\Intel::num($energyPerWt) ?> Energie je Kollektor.</div><?php endif; ?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>


<?php if (!empty($collectorGroups)): ?>
<!-- ═══ BAUWARTESCHLANGE ════════════════════════════════════════════════════ -->
<div class="card" style="margin-bottom:1rem; padding:0.75rem 1rem;">
    <div style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.08em; margin-bottom:0.4rem;">Kollektor-Warteschlange</div>
    <div style="display:flex; flex-direction:column; gap:0.5rem;">
        <?php foreach ($collectorGroups as $grp):
            $remaining = (int)$grp['ticks_remaining'];
            $total     = (int)$grp['ticks_total'];
            $pct       = $total > 0 ? min(100, round(($total-$remaining)/$total*100)) : 0;
        ?>
        <div style="display:flex; align-items:center; gap:0.5rem; font-size:0.78rem; padding:0.2rem 0; border-bottom:1px solid rgba(30,45,80,0.2);">
            <span class="queue-type-badge" style="min-width:72px; text-align:center;">Kollektor</span>
            <span style="flex:1; color:var(--text-dim);">×<?= number_format($grp['qty']) ?></span>
            <div class="progress-bar-wrap" style="width:70px; margin:0; flex-shrink:0;"><div class="progress-bar-fill" style="width:<?= $pct ?>%;"></div></div>
            <span style="color:var(--gold); font-weight:600; flex-shrink:0; min-width:42px; text-align:right;"><?= $remaining ?> WT</span>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>


<div class="resources-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:1.25rem; container-type:inline-size;">
<style>
@media (max-width: 700px) {
    .resources-grid { grid-template-columns: 1fr !important; }
    .energy-modern-only { display: none !important; }
}
</style>

<!-- ═══ KOLLEKTOREN ══════════════════════════════════════════════════════════ -->
<div class="card">
    <div class="card-title">Kollektoren</div>

    <?php if ($collectorCount > 0 || $warArtifacts > 0): ?>
    <div style="display:flex; flex-wrap:wrap; gap:1.5rem; margin-bottom:0.75rem; font-size:0.82rem; padding:0.4rem 0; border-bottom:1px solid var(--border);">
        <div>
            <span style="color:var(--text-muted); font-size:0.7rem; display:block;">Aktiv</span>
            <span style="font-weight:700; color:var(--accent);"><?= number_format($collectorCount) ?></span>
        </div>
        <div>
            <span style="color:var(--text-muted); font-size:0.7rem; display:block;">Energie/WT</span>
            <span style="font-weight:700; color:var(--gold);"><?= number_format($totalEnergy) ?></span>
            <?php if ($artifactBoostPct > 0): ?>
            <span style="font-size:0.65rem; color:var(--gold);" title="Sektorartefakt erhöht Kollektor-Output">
                ✦ +<?= rtrim(rtrim(number_format($artifactBoostPct, 1), '0'), ',.') ?>%
            </span>
            <?php endif; ?>
        </div>
        <?php if ($warArtifacts > 0 || $warEnergyPer > 0): ?>
        <div title="Kriegsartefakte erhältst du bei Kämpfen mit großen Verlusten. Jedes liefert dauerhaft <?= number_format($warEnergyPer, 0, ',', '.') ?> Energie pro WT.">
            <span style="color:var(--text-muted); font-size:0.7rem; display:block;">Kriegsartefakte</span>
            <span style="font-weight:700; color:var(--accent);"><?= number_format($warArtifacts, 0, ',', '.') ?></span>
            <span style="font-size:0.72rem; color:var(--gold);">+<?= number_format($warEnergy, 0, ',', '.') ?> E</span>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (!$hasKollektorfabrik): ?>
    <div class="alert alert-info" style="font-size:0.82rem;">
        <?php
        $tt4res = new \DieEwigen\Models\Techtree($player['race']);
        $kollName = $tt4res->name('buildings', 'kollektorfabrik') ?: 'Kollektorfabrik';
        ?>
        Baue zuerst die <strong><?= htmlspecialchars($kollName) ?></strong> um Kollektoren bauen zu können.
    </div>
    <?php else: ?>
    <form method="POST" action="<?= url('/game/'.$slug.'/resources/build-collector') ?>" id="collector-form">

        <!-- Anzahl-Eingabe -->
        <div style="display:flex; align-items:center; gap:0.75rem; margin-bottom:0.875rem;">
            <label style="font-size:0.8rem; color:var(--text-dim); white-space:nowrap;">Anzahl bauen:</label>
            <input type="number" name="quantity" id="col-qty"
                   min="1" max="999" value="1"
                   style="width:70px; text-align:center;"
                   oninput="calcCosts(this.value)" onfocus="this.select()">
            <span style="font-size:0.72rem; color:var(--text-muted);">
                max. leistbar: <span style="color:var(--neon-green); font-weight:700;"><?= $maxBuildable ?></span>
            </span>
        </div>

        <div id="cost-preview" style="margin-bottom:0.875rem;"></div>
        <div id="energy-gain" style="font-size:0.75rem; color:var(--text-muted); margin-bottom:0.875rem;"></div>

        <?php if ($inQueue > 0): ?>
        <div class="alert alert-info" style="font-size:0.78rem; padding:0.5rem 0.75rem; margin-bottom:0.75rem;">
            <?= $inQueue ?> Kollektor(en) im Bau
        </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary" id="build-btn">
            Kollektoren bauen
        </button>
    </form>
    <?php endif; ?>
</div>

<!-- ═══ WANDLER ══════════════════════════════════════════════════════════════ -->
<div class="card">
    <div class="card-title">Energieverteilung</div>

    <?php if (!$hasAnyWandler): ?>
    <div class="alert alert-info">
        Kein Wandler vorhanden. Baue zuerst einen Materieumwandler um Energie umzuwandeln.
    </div>
    <?php else: ?>

    <p class="text-sm text-dim" style="margin-bottom:0.875rem;">
        Energie/WT: <strong style="color:var(--gold)"><?= number_format($totalEnergy) ?></strong>
        · <?= $convLocked
            ? 'Solange nur ein Wandler gebaut ist, erhält er 100% der Energie. Weitere Wandler schalten die Verteilung frei.'
            : 'Die Summe der aktiven Wandler muss 100% ergeben.' ?>
    </p>

    <?php $energyUi = $player['option_energy_ui'] ?? 'modern'; ?>
    <form method="POST" action="<?= url('/game/'.$slug.'/resources/save-converters') ?>">
    <?php if ($energyUi === 'classic'): ?>
    <!-- ═══ CLASSIC: nur Inputs ════════════════════════════════════════════════ -->
    <div style="display:flex; flex-direction:column; gap:0.5rem;" id="conv-container">
        <?php foreach ($ratios as $resKey => $ratio):
            $status = $wandlerStatus[$resKey] ?? 'none';
            $conv   = $convMap[$resKey] ?? null;
            $pct    = ($status !== 'none' && $conv) ? round((float)$conv['energy_share'] * 100) : 0;
        ?>
        <input type="hidden" name="type_<?= $resKey ?>" value="<?= $status ?>">
        <div class="conv-row-classic" data-res="<?= $resKey ?>" style="display:flex; align-items:center; gap:0.75rem; padding:0.4rem 0; border-bottom:1px solid var(--border);">
            <div style="min-width:120px;">
                <div class="conv-res-name" style="color:<?= $ratio['color'] ?>; font-weight:600; font-size:0.85rem;"><?= $ratio['label'] ?></div>
                <?php if ($status==='none'): ?>
                <div style="font-size:0.65rem; color:var(--red);">Kein Wandler</div>
                <?php elseif ($status==='advanced'): ?>
                <div style="font-size:0.65rem; color:var(--neon-green);">Erweitert</div>
                <?php else: ?>
                <div style="font-size:0.65rem; color:var(--accent);">Standard</div>
                <?php endif; ?>
            </div>
            <?php if ($status !== 'none'): ?>
            <div style="display:flex; align-items:center; gap:0.3rem;">
                <?php if ($convLocked): ?>
                <input type="hidden" name="pct_<?= $resKey ?>" value="100">
                <input type="number" id="num_<?= $resKey ?>" value="100" disabled
                       title="Einziger Wandler – erhält immer 100%"
                       style="width:64px; text-align:center; padding:0.3rem 0.4rem; font-size:0.85rem;">
                <?php else: ?>
                <input type="number" name="pct_<?= $resKey ?>" id="num_<?= $resKey ?>"
                       min="0" max="100" step="1" value="<?= $pct ?>"
                       style="width:64px; text-align:center; padding:0.3rem 0.4rem; font-size:0.85rem;"
                       oninput="onNumClassic()" onfocus="this.select()" onclick="this.select()">
                <?php endif; ?>
                <span style="font-size:0.78rem; color:var(--text-muted);">%</span>
            </div>
            <div class="conv-prod" id="prod_<?= $resKey ?>" style="margin-left:auto; font-size:0.78rem;"></div>
            <?php else: ?>
            <input type="hidden" name="pct_<?= $resKey ?>" value="0">
            <div style="font-size:0.72rem; color:var(--text-muted); flex:1;">Wandler nicht gebaut</div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="conv-total" style="margin-top:0.75rem;">
        <span>Gesamt:</span>
        <span id="total-pct" style="font-weight:700; color:var(--neon-green);">0%</span>
        <span id="total-hint" style="font-size:0.72rem; margin-left:0.3rem; color:var(--text-muted);"></span>
    </div>
    <div style="display:flex; gap:0.75rem; margin-top:0.875rem; align-items:center; flex-wrap:wrap;">
        <button type="submit" class="btn btn-primary" style="margin-left:auto;" id="save-btn">Speichern</button>
    </div>
    <?php else: ?>
    <!-- ═══ MODERN: Schieberegler ══════════════════════════════════════════════ -->
    <div style="display:flex; flex-direction:column; gap:0.75rem;" id="conv-container">

        <?php foreach ($ratios as $resKey => $ratio):
            $status    = $wandlerStatus[$resKey] ?? 'none';
            $conv      = $convMap[$resKey] ?? null;
            $pct       = ($status !== 'none' && $conv) ? round((float)$conv['energy_share'] * 100) : 0;
            $ratio_v   = $status === 'advanced' ? $ratio['adv'] : $ratio['std'];
            $prodPerWt = ($status !== 'none' && $totalEnergy > 0 && $ratio_v > 0)
                ? round($totalEnergy * ($pct/100) / $ratio_v, 1) : 0;
        ?>
        <input type="hidden" name="type_<?= $resKey ?>" value="<?= $status ?>">
        <div class="conv-row<?= $status==='none' ? ' conv-row-locked' : '' ?>" data-res="<?= $resKey ?>">
            <div>
                <div class="conv-res-name" style="color:<?= $ratio['color'] ?>"><?= $ratio['label'] ?></div>
                <?php if ($status==='none'): ?>
                <div style="font-size:0.65rem; color:var(--red);">Kein Wandler</div>
                <?php elseif ($status==='advanced'): ?>
                <div style="font-size:0.65rem; color:var(--neon-green);">Erweitert</div>
                <?php else: ?>
                <div style="font-size:0.65rem; color:var(--accent);">Standard</div>
                <?php endif; ?>
            </div>
            <?php if ($status !== 'none'): ?>
            <div class="conv-slider-wrap">
                <?php if ($convLocked): ?>
                <input type="hidden" name="pct_<?= $resKey ?>" value="100">
                <input type="range" id="sl_<?= $resKey ?>" min="0" max="100" value="100" disabled
                       class="conv-slider energy-modern-only" title="Einziger Wandler – erhält immer 100%">
                <div class="conv-pct-wrap">
                    <input type="number" id="num_<?= $resKey ?>" value="100" disabled
                           style="width:52px; text-align:center; padding:0.25rem 0.3rem; font-size:0.82rem;">
                <?php else: ?>
                <input type="range" name="pct_<?= $resKey ?>" id="sl_<?= $resKey ?>"
                       min="0" max="100" step="1" value="<?= $pct ?>"
                       class="conv-slider energy-modern-only" oninput="onSlider('<?= $resKey ?>', this.value)" onfocus="this.select()">
                <div class="conv-pct-wrap">
                    <input type="number" id="num_<?= $resKey ?>"
                           min="0" max="100" step="1" value="<?= $pct ?>"
                           style="width:52px; text-align:center; padding:0.25rem 0.3rem; font-size:0.82rem;"
                           oninput="onNum('<?= $resKey ?>', this.value)" onfocus="this.select()" onclick="this.select()">
                <?php endif; ?>
                    <span style="font-size:0.78rem; color:var(--text-muted);">%</span>
                </div>
            </div>
            <div class="conv-prod" id="prod_<?= $resKey ?>">
                <span style="color:<?= $ratio['color'] ?>; font-weight:600;">+<?= $prodPerWt ?></span>
                <span class="text-muted" style="font-size:0.68rem;">/WT</span>
            </div>
            <?php else: ?>
            <div class="conv-slider-wrap" style="opacity:0.3; pointer-events:none; grid-column:span 2;">
                <div style="font-size:0.72rem; color:var(--text-muted);">Wandler nicht gebaut</div>
            </div>
            <div class="conv-prod" id="prod_<?= $resKey ?>"></div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>

    </div>

    <!-- Gesamt -->
    <div class="conv-total">
        <span>Gesamt:</span>
        <span id="total-pct" style="font-weight:700; color:var(--neon-green);">100%</span>
        <span id="total-hint" style="font-size:0.72rem; margin-left:0.3rem; color:var(--text-muted);"></span>
    </div>

    <div style="display:flex; gap:0.75rem; margin-top:0.875rem; align-items:center; flex-wrap:wrap;">
        <?php if (!$convLocked): ?>
        <button type="button" class="btn btn-ghost btn-sm energy-modern-only" onclick="equalBalance()">Gleichmäßig</button>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary" style="margin-left:auto;" id="save-btn">Speichern</button>
    </div>
    <?php endif; ?>
    </form>
    <?php endif; ?>
</div>

</div><!-- grid -->


<!-- ═══ ERTRAGS-ÜBERSICHT ════════════════════════════════════════════════════ -->
<?php
$resLbls  = ['multiplex'=>'Multiplex','dyharra'=>'Dyharra','iradium'=>'Iradium','eternium'=>'Eternium'];
$resClrs  = ['multiplex'=>'#4a9eff','dyharra'=>'#2ecc71','iradium'=>'#e67e22','eternium'=>'#8e44ad'];
$baseInc  = [
    'multiplex' => (float)($serverCfg['base_income_multiplex'] ?? 0),
    'dyharra'   => (float)($serverCfg['base_income_dyharra']   ?? 0),
    'iradium'   => (float)($serverCfg['base_income_iradium']   ?? 0),
    'eternium'  => (float)($serverCfg['base_income_eternium']  ?? 0),
];
$bonusBoerse = [
    'multiplex' => (float)($serverCfg['trade_bonus_boerse_multiplex'] ?? $serverCfg['trade_bonus_boerse'] ?? 0),
    'dyharra'   => (float)($serverCfg['trade_bonus_boerse_dyharra']   ?? $serverCfg['trade_bonus_boerse'] ?? 0),
    'iradium'   => (float)($serverCfg['trade_bonus_boerse_iradium']   ?? 0),
    'eternium'  => (float)($serverCfg['trade_bonus_boerse_eternium']  ?? 0),
];
$bonusGilde = [
    'multiplex' => (float)($serverCfg['trade_bonus_gilde_multiplex'] ?? $serverCfg['trade_bonus_gilde'] ?? 0),
    'dyharra'   => (float)($serverCfg['trade_bonus_gilde_dyharra']   ?? $serverCfg['trade_bonus_gilde'] ?? 0),
    'iradium'   => (float)($serverCfg['trade_bonus_gilde_iradium']   ?? 0),
    'eternium'  => (float)($serverCfg['trade_bonus_gilde_eternium']  ?? 0),
];
$hasBoerse = isset($bld['planetare_boerse']);
$hasGilde  = isset($bld['weltraumhandelsgilde']);

// Wandler-Output
$wOut = ['multiplex'=>0,'dyharra'=>0,'iradium'=>0,'eternium'=>0];
foreach ($convMap as $rk => $conv) {
    $st = $wandlerStatus[$rk] ?? 'none';
    if ($st === 'none') continue;
    $pct   = (float)$conv['energy_share'];
    $ratK  = $st === 'advanced' ? "converter_adv_ratio_{$rk}" : "converter_ratio_{$rk}";
    $ratio = (float)($serverCfg[$ratK] ?? ($ratios[$rk][$st === 'advanced' ? 'adv' : 'std'] ?? 0));
    if ($ratio > 0) $wOut[$rk] = round($totalEnergy * $pct / $ratio, 1);
}

// Sektorartefakt-Bonus (bonus_resource direkt auf jede Ressource pro WT)
$artifactRes = $artifactEffects['bonus_resource'] ?? [];
$hasArtifactBonus = false;
foreach ($resLbls as $r=>$_) { if (($artifactRes[$r] ?? 0) > 0) { $hasArtifactBonus = true; break; } }
$artifactTronic = (int)($artifactRes['tronic'] ?? 0);

// Handelsboni sind jetzt ADDITIV (Gilde ersetzt Börse NICHT mehr)
$totals = [];
foreach ($resLbls as $r=>$l) {
    $boerse  = $hasBoerse ? $bonusBoerse[$r] : 0;
    $gilde   = $hasGilde  ? $bonusGilde[$r]  : 0;
    $artBon  = (float)($artifactRes[$r] ?? 0);
    $totals[$r] = round($wOut[$r] + $baseInc[$r] + $boerse + $gilde + $artBon, 1);
}
?>

<div class="card" style="margin-top:1.25rem;">
    <div class="card-title">Ertrag pro Wirtschaftstick</div>

    <!-- Mobile: Karten-Layout -->
    <div class="yield-mobile">
        <?php foreach ($resLbls as $r => $l):
            $st   = $wandlerStatus[$r] ?? 'none';
            $conv = $convMap[$r] ?? null;
            $pct  = $conv ? round((float)$conv['energy_share']*100) : 0;
            $eIn  = round($totalEnergy * $pct / 100);
            $ratK = $st==='advanced' ? "converter_adv_ratio_{$r}" : "converter_ratio_{$r}";
            $ratio= (float)($serverCfg[$ratK] ?? ($ratios[$r][$st==='advanced'?'adv':'std'] ?? 0));
            $boerse = $hasBoerse ? $bonusBoerse[$r] : 0;
            $gilde  = $hasGilde  ? $bonusGilde[$r]  : 0;
        ?>
        <div class="yield-mobile-card" style="border-left:3px solid <?= $resClrs[$r] ?>;">
            <div style="font-weight:700; color:<?= $resClrs[$r] ?>; margin-bottom:0.4rem;"><?= $l ?></div>
            <?php if ($st !== 'none'): ?>
            <div class="yield-row-m"><span>Energie-Input</span><span><?= number_format($eIn) ?> E</span></div>
            <div class="yield-row-m"><span>Verhältnis</span><span>1:<?= $ratio ?></span></div>
            <div class="yield-row-m" style="color:<?= $resClrs[$r] ?>;"><span>Wandler-Output</span><strong><?= $wOut[$r]>0?'+'.number_format($wOut[$r],1):'—' ?></strong></div>
            <?php else: ?>
            <div class="yield-row-m" style="color:var(--red);"><span>Kein Wandler</span></div>
            <?php endif; ?>
            <?php if ($baseInc[$r] > 0): ?><div class="yield-row-m"><span>Grundertrag</span><span>+<?= number_format($baseInc[$r],1) ?></span></div><?php endif; ?>
            <?php if ($boerse > 0): ?><div class="yield-row-m"><span>Planetare Börse</span><span>+<?= number_format($boerse,1) ?></span></div><?php endif; ?>
            <?php if ($gilde > 0): ?><div class="yield-row-m"><span>Handelsgilde</span><span>+<?= number_format($gilde,1) ?></span></div><?php endif; ?>
            <?php $artBonR = (float)($artifactRes[$r] ?? 0); if ($artBonR > 0): ?>
            <div class="yield-row-m" style="color:var(--gold);"><span>Sektorartefakt ✦</span><span>+<?= number_format($artBonR,1) ?></span></div>
            <?php endif; ?>
            <div class="yield-row-m yield-total-m" style="border-top:1px solid var(--border); margin-top:0.3rem; padding-top:0.3rem;">
                <span>Gesamt/WT</span>
                <strong style="color:<?= $resClrs[$r] ?>; font-size:1rem;"><?= $totals[$r]>0?'+'.number_format($totals[$r],1):'—' ?></strong>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Desktop: Tabelle -->
    <div class="yield-desktop table-wrap">
    <table style="width:100%; font-size:0.8rem;">
        <thead>
            <tr>
                <th style="width:200px; white-space:nowrap;">Quelle</th>
                <?php foreach ($resLbls as $r=>$l): ?>
                <th style="text-align:right; color:<?= $resClrs[$r] ?>;"><?= $l ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
        <!-- Energie-Input -->
        <tr style="color:var(--text-muted); font-size:0.72rem;">
            <td style="white-space:nowrap;"><?= number_format($collectorCount) ?> Koll.<?= $warArtifacts > 0 ? ' + ' . number_format($warArtifacts) . ' Kriegsart.' : '' ?> → <?= number_format($totalEnergy) ?> E/WT</td>
            <?php foreach ($resLbls as $r=>$l):
                $st   = $wandlerStatus[$r] ?? 'none';
                $conv = $convMap[$r] ?? null;
                $pct  = $conv ? round((float)$conv['energy_share']*100) : 0;
                $eIn  = round($totalEnergy * $pct / 100);
            ?>
            <td style="text-align:right;">
                <?= $st!=='none' ? number_format($eIn).' E' : '<span style="color:var(--red)">—</span>' ?>
            </td>
            <?php endforeach; ?>
        </tr>
        <!-- Verhältnis -->
        <tr style="color:var(--text-muted); font-size:0.72rem;">
            <td>Umwandlungsverhältnis</td>
            <?php foreach ($resLbls as $r=>$l):
                $st   = $wandlerStatus[$r] ?? 'none';
                $ratK = $st==='advanced' ? "converter_adv_ratio_{$r}" : "converter_ratio_{$r}";
                $ratio= (float)($serverCfg[$ratK] ?? ($ratios[$r][$st==='advanced'?'adv':'std'] ?? 0));
            ?>
            <td style="text-align:right;">
                <?= $st!=='none' ? '1:'.$ratio : '—' ?>
            </td>
            <?php endforeach; ?>
        </tr>
        <!-- Wandler-Output -->
        <tr style="border-top:1px solid var(--border);">
            <td style="color:var(--text-dim); white-space:nowrap;">Wandler-Output</td>
            <?php foreach ($resLbls as $r=>$l): ?>
            <td style="text-align:right; font-weight:600; color:<?= $resClrs[$r] ?>;">
                <?= $wOut[$r]>0 ? '+'.number_format($wOut[$r],1) : '<span class="text-muted">—</span>' ?>
            </td>
            <?php endforeach; ?>
        </tr>
        <!-- Grundertrag -->
        <?php if (array_sum($baseInc) > 0): ?>
        <tr style="color:var(--text-dim);">
            <td>+ Grundertrag</td>
            <?php foreach ($resLbls as $r=>$l): ?>
            <td style="text-align:right;"><?= $baseInc[$r]>0 ? '+'.number_format($baseInc[$r],1) : '<span class="text-muted">—</span>' ?></td>
            <?php endforeach; ?>
        </tr>
        <?php endif; ?>
        <!-- Planetare Börse (immer wenn gebaut) -->
        <?php if ($hasBoerse): ?>
        <tr style="color:var(--text-dim);">
            <td>+ Planetare Börse</td>
            <?php foreach ($resLbls as $r=>$l): ?>
            <td style="text-align:right;"><?= $bonusBoerse[$r]>0 ? '+'.number_format($bonusBoerse[$r],1) : '<span class="text-muted">—</span>' ?></td>
            <?php endforeach; ?>
        </tr>
        <?php endif; ?>
        <!-- Weltraumhandelsgilde (additiv zur Börse) -->
        <?php if ($hasGilde): ?>
        <tr style="color:var(--text-dim);">
            <td>+ Weltraumhandelsgilde</td>
            <?php foreach ($resLbls as $r=>$l): ?>
            <td style="text-align:right;"><?= $bonusGilde[$r]>0 ? '+'.number_format($bonusGilde[$r],1) : '<span class="text-muted">—</span>' ?></td>
            <?php endforeach; ?>
        </tr>
        <?php endif; ?>
        <!-- Sektorartefakte (bonus_resource) -->
        <?php if ($hasArtifactBonus): ?>
        <tr style="color:var(--gold);">
            <td>+ Sektorartefakt ✦</td>
            <?php foreach ($resLbls as $r=>$l):
                $v = (float)($artifactRes[$r] ?? 0);
            ?>
            <td style="text-align:right;"><?= $v > 0 ? '+'.number_format($v,1) : '<span class="text-muted">—</span>' ?></td>
            <?php endforeach; ?>
        </tr>
        <?php endif; ?>
        <!-- Gesamt -->
        <tr style="border-top:2px solid var(--border-bright);">
            <td style="font-weight:700; color:var(--text-primary); padding-top:0.4rem; white-space:nowrap;">Gesamtertrag / WT</td>
            <?php foreach ($resLbls as $r=>$l): ?>
            <td style="text-align:right; font-weight:700; color:<?= $resClrs[$r] ?>; font-size:0.9rem; padding-top:0.4rem;">
                <?= $totals[$r]>0 ? '+'.number_format($totals[$r],1) : '—' ?>
            </td>
            <?php endforeach; ?>
        </tr>
        </tbody>
    </table>
    </div>

    <?php if (!empty($artifactEffects['items'])): ?>
    <div style="margin-top:0.875rem; padding:0.6rem 0.75rem; background:rgba(255,209,102,0.06); border:1px solid rgba(255,209,102,0.25); border-radius:4px; font-size:0.78rem;">
        <div style="color:var(--gold); font-weight:600; margin-bottom:0.35rem;">
            ✦ Sektorartefakt<?= count($artifactEffects['items']) > 1 ? 'e' : '' ?> in deinem Sektor
        </div>
        <ul style="margin:0 0 0.4rem 1.2rem; padding:0; color:var(--text-dim);">
            <?php foreach ($artifactEffects['items'] as $it): ?>
            <li><strong style="color:var(--text-primary);"><?= htmlspecialchars($it['name']) ?></strong></li>
            <?php endforeach; ?>
        </ul>
        <div style="color:var(--text-dim); line-height:1.6;">
            <?php if ($artifactBoostPct > 0): ?>
            • Kollektor-Output <strong style="color:var(--gold);">+<?= rtrim(rtrim(number_format($artifactBoostPct,1),'0'),',.') ?>%</strong>
            (Basis <?= number_format($baseEnergy) ?> E/WT → effektiv <?= number_format($collectorEnergy) ?> E/WT)<br>
            <?php endif; ?>
            <?php if ($artifactTronic > 0): ?>
            • Tronic-Bonus <strong style="color:#ffd166;">+<?= number_format($artifactTronic) ?></strong> pro WT<br>
            <?php endif; ?>
            <?php if (($artifactEffects['collector_spawn'] ?? 0) > 0): ?>
            • <strong><?= rtrim(rtrim(number_format($artifactEffects['collector_spawn']*100,1),'0'),',.') ?>%</strong> Chance pro WT auf einen Gratis-Kollektor
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- ═══ SEKTOR-RESSOURCENLAGER ════════════════════════════════════════════════ -->
<?php
$canDonate = !empty($sectorInfo) && isset($bld['planetare_boerse']);
if (!empty($sectorInfo)):
    $donateRes = [
        'multiplex' => ['label' => 'Multiplex', 'color' => '#4a9eff', 'int' => false],
        'dyharra'   => ['label' => 'Dyharra',   'color' => '#2ecc71', 'int' => false],
        'iradium'   => ['label' => 'Iradium',   'color' => '#e67e22', 'int' => false],
        'eternium'  => ['label' => 'Eternium',  'color' => '#8e44ad', 'int' => false],
        'tronic'    => ['label' => 'Tronic',    'color' => '#ffd166', 'int' => true ],
    ];
?>
<div class="card" style="margin-top:1.25rem;">
    <div class="card-title">Sektor-Ressourcenlager</div>
    <p class="text-sm text-dim" style="margin-bottom:0.875rem;">
        Spende Ressourcen an
        <strong><?= htmlspecialchars($sectorInfo['sector_name'] ?? ('Sektor '.$sectorInfo['number'])) ?></strong>
        (Sektor <?= (int)$sectorInfo['number'] ?>) — werden für den Bau von Sektorgebäuden benötigt.
        Spenden lassen sich nicht zurückholen.
    </p>

    <!-- Aktueller Bestand -->
    <style>
        @media (max-width: 700px) {
            .sector-stock, .sector-donate-grid { grid-template-columns: repeat(2, 1fr) !important; }
        }
    </style>
    <div class="sector-stock" style="display:grid; grid-template-columns:repeat(5, 1fr); gap:0.5rem; margin-bottom:1rem;">
        <?php foreach ($donateRes as $key => $meta):
            $val = (float)($sectorStock[$key] ?? 0);
        ?>
        <div style="background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; padding:0.5rem 0.6rem;">
            <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em;">
                <?= $meta['label'] ?>
            </div>
            <div style="font-size:0.95rem; font-weight:700; color:<?= $meta['color'] ?>;">
                <?= number_format($val, $meta['int'] ? 0 : 2, ',', '.') ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if (!$canDonate): ?>
    <div class="alert alert-info" style="font-size:0.82rem;">
        Du benötigst die <strong>Planetare Börse</strong>, um an den Sektor zu spenden.
    </div>
    <?php else: ?>
    <!-- Spenden-Formular -->
    <form method="POST" action="<?= url('/game/'.$slug.'/resources/donate-sector') ?>"
          onsubmit="return confirm('Ressourcen an den Sektor spenden? Das kann nicht rückgängig gemacht werden.');">
        <div class="sector-donate-grid" style="display:grid; grid-template-columns:repeat(5, 1fr); gap:0.5rem; margin-bottom:0.875rem;">
            <?php foreach ($donateRes as $key => $meta):
                $have = (float)($resources[$key] ?? 0);
                $step = $meta['int'] ? '1' : '0.01';
                $maxV = $meta['int'] ? floor($have) : floor($have * 100) / 100;
            ?>
            <div>
                <label style="font-size:0.72rem; color:<?= $meta['color'] ?>; font-weight:600; display:block; margin-bottom:0.2rem;">
                    <?= $meta['label'] ?>
                </label>
                <input type="number" name="<?= $key ?>" min="0" max="<?= $maxV ?>" step="<?= $step ?>" value="0"
                       style="width:100%; padding:0.4rem 0.5rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem; text-align:right;"
                       onfocus="this.select()">
                <div style="font-size:0.66rem; color:var(--text-muted); margin-top:0.15rem;">
                    Bestand:
                    <strong style="color:var(--text-primary);"><?= number_format($have, $meta['int'] ? 0 : 2, ',', '.') ?></strong>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <button type="submit" class="btn btn-primary">Spenden</button>
    </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<script>
// ─── Kollektoren-Kostenrechner ────────────────────────────────────────────────
const costP      = <?= json_encode($costParams) ?>; // Original-Formel, s. CollectorCost.php
const effCount   = <?= $effectiveCount ?>;
const resM       = <?= $resM ?>;
const resD       = <?= $resD ?>;
const energyPWt  = <?= $energyPerWt ?>;
const maxBuild   = <?= $maxBuildable ?>;
const hardCap    = <?= $hardCap - $effectiveCount ?>;

const PRICE_CAP = 999_999_999;
function fmtCost(v) { return v >= PRICE_CAP ? '∞' : v.toLocaleString('de'); }

function calcCosts(qty) {
    qty = Math.max(1, Math.min(Math.min(999, hardCap), parseInt(qty) || 1));
    let totalM = 0, totalD = 0, infinite = false;
    for (let i = 0; i < qty; i++) {
        const n2 = (effCount + i) * (effCount + i) / costP.divisor;
        totalM += Math.floor(costP.base_m + Math.floor(n2 * costP.fac_m));
        totalD += Math.floor(costP.base_d + Math.floor(n2 * costP.fac_d));
        if (totalM >= PRICE_CAP || totalD >= PRICE_CAP) { infinite = true; break; }
    }
    const overM = infinite || totalM > resM;
    const overD = infinite || totalD > resD;
    const over  = overM || overD;

    document.getElementById('cost-preview').innerHTML = `
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap; align-items:center;">
            <span style="font-size:0.72rem; color:var(--text-muted);">Kosten für ${qty}:</span>
            <span class="cost-chip ${overM ? 'cant-afford' : 'can-afford'}">
                ${fmtCost(totalM)} Multiplex
            </span>
            <span class="cost-chip ${overD ? 'cant-afford' : 'can-afford'}">
                ${fmtCost(totalD)} Dyharra
            </span>
            ${over ? `<span style="font-size:0.7rem;color:var(--gold);">→ Es werden max. ${Math.min(qty,maxBuild)} gebaut</span>` : ''}
        </div>`;

    const gain = qty * energyPWt;
    document.getElementById('energy-gain').innerHTML =
        `+${gain.toLocaleString('de')} Energie/WT bei Fertigstellung`;

    document.getElementById('build-btn').style.opacity = (maxBuild === 0 || infinite) ? '0.45' : '1';
}

calcCosts(1);

// ─── Wandler-Regler ────────────────────────────────────────────────────────
const totalEn   = <?= $totalEnergy ?>;
// Per-Ressource Wandler-Status und Verhältnisse
const wandlerStatus = <?= json_encode($wandlerStatus) ?>;
const ratioData = {
    multiplex: { standard: <?= $ratios['multiplex']['std'] ?>, advanced: <?= $ratios['multiplex']['adv'] ?> },
    dyharra:   { standard: <?= $ratios['dyharra']['std']   ?>, advanced: <?= $ratios['dyharra']['adv']   ?> },
    iradium:   { standard: <?= $ratios['iradium']['std']   ?>, advanced: <?= $ratios['iradium']['adv']   ?> },
    eternium:  { standard: <?= $ratios['eternium']['std']  ?>, advanced: <?= $ratios['eternium']['adv']  ?> },
};
const resColors = { multiplex:'#4a9eff', dyharra:'#2ecc71', iradium:'#e67e22', eternium:'#8e44ad' };
const allRes    = ['multiplex','dyharra','iradium','eternium'];
// Nur Ressourcen mit aktivem Wandler
const activeRes = allRes.filter(r => wandlerStatus[r] && wandlerStatus[r] !== 'none');

function getPct(res) {
    const el = document.getElementById('num_'+res);
    return el ? (parseInt(el.value) || 0) : 0;
}
function setPct(res, val) {
    val = Math.max(0, Math.min(100, Math.round(val)));
    const sl = document.getElementById('sl_'+res);
    const nm = document.getElementById('num_'+res);
    if (sl) sl.value = val;
    if (nm) nm.value = val;
    updateProd(res, val);
}
function updateProd(res, pct) {
    const el = document.getElementById('prod_'+res);
    if (!el) return;
    const status = wandlerStatus[res] || 'none';
    if (status === 'none') return;
    const ratio = ratioData[res][status];
    const prod  = ratio > 0 ? Math.round(totalEn * (pct/100) / ratio * 10) / 10 : 0;
    el.innerHTML = `<span style="color:${resColors[res]};font-weight:600">+${prod}</span>`
                 + `<span class="text-muted" style="font-size:0.68rem">/WT</span>`;
}
function redistributeOthers(changedRes, newVal) {
    const others = activeRes.filter(r => r !== changedRes);
    if (!others.length) return;
    const remaining = Math.max(0, 100 - newVal);
    const othersSum = others.reduce((s,r) => s + getPct(r), 0);
    if (remaining < 0) {
        others.forEach(r => setPct(r, 0));
        setPct(changedRes, 100);
        return;
    }
    if (othersSum === 0) {
        const each  = Math.floor(remaining / others.length);
        const extra = remaining - each * others.length;
        others.forEach((r, i) => setPct(r, each + (i === 0 ? extra : 0)));
    } else {
        others.forEach(r => {
            setPct(r, Math.round(getPct(r) / othersSum * remaining));
        });
        // Rundungsfehler auf ersten aktiven Regler
        const sum  = activeRes.reduce((s,r) => s + getPct(r), 0);
        const diff = 100 - sum;
        if (diff !== 0) {
            const t = others.find(r => getPct(r) + diff >= 0);
            if (t) setPct(t, getPct(t) + diff);
        }
    }
}
function isMobileLayout() {
    return window.matchMedia && window.matchMedia('(max-width: 700px)').matches;
}
function onSlider(res, val) {
    if (isMobileLayout()) { onNumClassic(); return; }
    setPct(res, parseInt(val));
    redistributeOthers(res, parseInt(val));
    updateTotal();
}
function onNum(res, val) {
    if (isMobileLayout()) { onNumClassic(); return; }
    val = Math.max(0, Math.min(100, parseInt(val) || 0));
    setPct(res, val);
    redistributeOthers(res, val);
    updateTotal();
}
function updateTotal() {
    const total = activeRes.reduce((s,r) => s + getPct(r), 0);
    const el    = document.getElementById('total-pct');
    const hint  = document.getElementById('total-hint');
    const btn   = document.getElementById('save-btn');
    if (!el) return;
    el.textContent = total + '%';
    const ok = activeRes.length === 0 || total === 100;
    el.style.color = total === 100 ? 'var(--neon-green)' : total > 100 ? 'var(--red)' : 'var(--gold)';
    if (hint) hint.textContent = total > 100 ? '⚠ Zu viel' : total < 100 ? (100-total)+'% nicht verteilt' : '';
    if (btn)  btn.disabled = !ok;
}
function equalBalance() {
    if (!activeRes.length) return;
    const each  = Math.floor(100 / activeRes.length);
    const extra = 100 - each * activeRes.length;
    activeRes.forEach((r, i) => setPct(r, each + (i === 0 ? extra : 0)));
    updateTotal();
}

// Classic-Modus: nur clampen + Prod/Total aktualisieren, keine Redistribution
// setPct hält Slider und Number synchron — wichtig, da im Modern-Markup
// der Slider den 'name'-Wert beim Submit trägt.
function onNumClassic() {
    activeRes.forEach(r => {
        const el = document.getElementById('num_'+r);
        if (!el) return;
        let v = parseInt(el.value) || 0;
        if (v < 0) v = 0;
        if (v > 100) v = 100;
        setPct(r, v);
    });
    updateTotal();
}
// Bei Resize zwischen Mobile/Desktop wechseln: Werte neu validieren
window.addEventListener('resize', () => updateTotal());

// Initial
<?php if (($player['option_energy_ui'] ?? 'modern') === 'classic'): ?>
onNumClassic();
<?php else: ?>
updateTotal();
<?php endif; ?>
</script>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
