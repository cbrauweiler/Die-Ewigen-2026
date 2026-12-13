<?php
$pageTitle = 'Militär';
require ROOT . '/src/Views/game/partials/layout_start.php';

$slotNames = [0 => 'Heimatflotte', 1 => 'Flotte 1', 2 => 'Flotte 2', 3 => 'Flotte 3'];
$statusLabels = [
    'home'      => ['label' => 'Stationiert', 'color' => 'var(--neon-green)'],
    'outbound'  => ['label' => 'Unterwegs',   'color' => 'var(--gold)'],
    'returning' => ['label' => 'Rückflug',    'color' => 'var(--accent)'],
    'defending' => ['label' => 'Verteidigt',  'color' => '#8e44ad'],
    'mission'   => ['label' => 'Auf Mission', 'color' => '#4fc3f7'],
];
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<?php if (!$hasRaumwerft): ?>
<div class="card">
    <div class="alert alert-info">
        Du benötigst die <strong>Raumwerft</strong> um das Militärmenü zu nutzen.
    </div>
</div>
<?php else: ?>

<!-- ═══ FLOTTENAUFSTELLUNG ═══════════════════════════════════════════════════ -->
<form method="POST" action="<?= url('/game/'.$slug.'/military/assign') ?>">
<div class="card" style="padding:0; overflow:hidden; margin-bottom:0.75rem;">
<div class="table-wrap">
<table id="fleet-table" style="width:100%;">
    <thead>
        <tr>
            <th style="text-align:left; min-width:140px;">Einheit</th>
            <th style="text-align:center; display:none;">Gesamt</th>
            <?php for ($s = 0; $s <= 3; $s++):
                $f  = $fleets[$s];
                $st = $statusLabels[$f['status']] ?? $statusLabels['home'];
            ?>
            <th style="text-align:center; min-width:100px;">
                <?= $slotNames[$s] ?>
                <?php if ($s > 0): ?>
                <div style="font-size:0.65rem; color:<?= $st['color'] ?>; font-weight:400;"><?= $st['label'] ?></div>
                <?php if (in_array($f['status'], ['outbound','returning','mission'])): ?>
                <div style="font-size:0.63rem; color:var(--text-muted);"><?= $f['status'] === 'mission' ? 'noch' : 'ETA' ?> <?= $f['arrives_in_ticks'] ?? '?' ?> KT</div>
                <?php endif; ?>
                <?php endif; ?>
            </th>
            <?php endfor; ?>
        </tr>
    </thead>
    <tbody>
    <?php
    $rowIdx = 0;
    $hasShips = false;
    foreach ($shipDefs as $key => $def):
        $total = (int)($totalShips[$key] ?? 0);
        if ($total === 0) continue;
        $hasShips = true;
        $bg = $rowIdx++ % 2 === 0 ? '' : 'background:rgba(255,255,255,0.02);';
    ?>
    <tr style="<?= $bg ?>" data-key="<?= $key ?>" data-total="<?= $total ?>">
        <td style="padding:0.35rem 0.75rem; font-size:0.82rem; font-weight:600;">
            <?= htmlspecialchars($def['name']) ?>
        </td>
        <td style="text-align:center; font-size:0.82rem; color:var(--accent); font-variant-numeric:tabular-nums; display:none;">
            <?= number_format($total) ?>
        </td>
        <?php for ($s = 0; $s <= 3; $s++):
            $inSlot  = (int)($fleets[$s]['ships'][$key] ?? 0);
            $isMoving = in_array($fleets[$s]['status'], ['outbound','returning','mission']);
        ?>
        <td style="text-align:center; padding:0.25rem 0.4rem;">
            <?php if ($s === 0): ?>
                <!-- Heimat: readonly, auto-berechnet -->
                <input type="number" name="ships[<?= $key ?>][0]"
                       id="home-<?= $key ?>"
                       value="<?= $inSlot ?>" min="0" max="<?= $total ?>"
                       readonly
                       style="width:75px; text-align:center; padding:0.2rem 0.3rem; font-size:0.82rem; opacity:0.6; cursor:default; background:var(--bg-mid);">
            <?php elseif ($isMoving): ?>
                <span style="color:var(--gold); font-size:0.82rem;"><?= number_format($inSlot) ?></span>
                <input type="hidden" name="ships[<?= $key ?>][<?= $s ?>]" value="<?= $inSlot ?>">
            <?php else: ?>
                <input type="number" name="ships[<?= $key ?>][<?= $s ?>]"
                       id="fleet_<?= $key ?>_<?= $s ?>"
                       value="<?= $inSlot ?>" min="0" max="<?= $total ?>"
                       class="fleet-input" data-key="<?= $key ?>" data-slot="<?= $s ?>"
                       style="width:75px; text-align:center; padding:0.2rem 0.3rem; font-size:0.82rem;"
                       oninput="recalcHome('<?= $key ?>', <?= $total ?>)"
                       onblur="clampInput(this, '<?= $key ?>', <?= $total ?>)"
                       onfocus="this.select()">
            <?php endif; ?>
        </td>
        <?php endfor; ?>
    </tr>
    <?php endforeach; ?>
    <?php if (!$hasShips): ?>
    <tr><td colspan="5" style="text-align:center; padding:1.5rem; color:var(--text-muted);">
        Keine Schiffe vorhanden. Baue Schiffe in der <a href="<?= url('/game/'.$slug.'/production') ?>" style="color:var(--accent);">Produktion</a>.
    </td></tr>
    <?php endif; ?>
    <!-- Flotteninfos -->
    <?php
    // Träger/Kreuzer/Schlachtschiff Kapazitäten aus Techtree-Stats
    $carrierCap = ['kreuzer'=>0, 'schlachtschiff'=>0, 'traeger'=>0];
    // Frachtraum je Schiff (Techtree-Stat cargo inkl. Rassenwert) – wie bei den Missionen
    $cargoPerShip = \DieEwigen\Core\Missions::cargoPerShip((string)$player['race']);
    foreach ($shipDefs as $skey => $sdef) {
        if (!empty($sdef['stats']['capacity'])) $carrierCap[$skey] = (int)$sdef['stats']['capacity'];
    }
    ?>
    <tr style="background:var(--bg-mid); border-top:2px solid var(--border);">
        <td style="padding:0.4rem 0.75rem; font-size:0.72rem; color:var(--text-muted); font-weight:600;">Flotteninfo</td>
        <?php for ($s = 0; $s <= 3; $s++):
            $fShips = $fleets[$s]['ships'] ?? [];
            $totalInFleet = array_sum($fShips);

            // Trägerkapazität: aus Techtree stats.capacity
            // Trägerkapazität: aus Techtree stats.capacity und stats.capacity_needed
            $provided = 0;
            $needed   = 0;
            foreach ($fShips as $skey => $qty) {
                if (!$qty) continue;
                $def = $tt->get('ships', $skey);
                $cap       = (int)($def['stats']['capacity']        ?? 0);
                $capNeeded = (int)($def['stats']['capacity_needed'] ?? 0);
                if ($cap > 0)       $provided += $qty * $cap;
                if ($capNeeded > 0) $needed   += $qty * $capNeeded;
            }

            // Standard-Reisezeiten als Fallback wenn kein Speed in stats eingetragen
            $defaultSpeeds = [
                'jaeger'=>2,'jagdboot'=>2,'zerstoerer'=>3,'kreuzer'=>3,
                'schlachtschiff'=>4,'bomber'=>3,'transmitterschiff'=>2,'traeger'=>4
            ];
            // Reisezeit: langsamstes Schiff bestimmt, transportierte Einheiten ignorieren
            $carriedJaeger = min(($fShips['jaeger'] ?? 0), $provided); // Jäger die getragen werden
            $slowest = 0; // 0 = keine Schiffe
            foreach ($fShips as $skey => $qty) {
                if ($qty <= 0) continue;
                if ($skey === 'jaeger' && $carriedJaeger >= $qty) continue; // alle Jäger getragen
                $sDef = $tt->get('ships', $skey);
                $rawSpeed = (int)($sDef['stats']['speed'] ?? 0);
                // Fallback auf Standard nur wenn 0 (nicht gesetzt)
                $speed = $rawSpeed > 0 ? $rawSpeed : ($defaultSpeeds[$skey] ?? 3);
                // Höchste Reisezeit bestimmt die Flottengeschwindigkeit (langsamstes Schiff)
                if ($speed > $slowest) $slowest = $speed;
            }
            $tBase = $slowest > 0 ? $slowest : 2;
            $tNear = $tBase + 1;
            $tFar  = $tBase + 2;

            $fleetCargo = \DieEwigen\Core\Missions::cargoOf($fShips, $cargoPerShip);

            // Flottenpunkte
            $fleetPts = 0;
            foreach ($fShips as $skey => $qty) {
                $def = $tt->get('ships', $skey);
                if ($def) $fleetPts += ($def['score'] ?? 0) * $qty;
            }
        ?>
        <td id="fleet-info-<?= $s ?>" style="padding:0.4rem 0.5rem; font-size:0.7rem; vertical-align:top; text-align:center;">
            <?php if ($totalInFleet > 0): ?>
            <div style="line-height:1.8; display:inline-block; text-align:left;">
                <?php if ($s > 0): ?>
                <div>
                    <span style="color:var(--text-muted);">Nah:</span>
                    <strong style="color:var(--neon-green);"><?= $tBase ?> KT</strong>
                    <span style="color:var(--text-muted); margin-left:0.4rem;">Benachb.:</span>
                    <strong style="color:var(--gold);"><?= $tNear ?> KT</strong>
                    <span style="color:var(--text-muted); margin-left:0.4rem;">Entf.:</span>
                    <strong style="color:var(--red);"><?= $tFar ?> KT</strong>
                </div>
                <?php endif; ?>
                <div>
                    <span style="color:var(--text-muted);">Träger:</span>
                    <strong style="color:<?= $needed > $provided && $needed > 0 ? 'var(--red)' : ($needed > 0 ? 'var(--neon-green)' : 'var(--text-dim)') ?>">
                        <?= $provided ?>/<?= $needed ?>
                    </strong>
                </div>
                <div title="Frachtkapazität der Flotte (für Missionen mit Ladung)">
                    <span style="color:var(--text-muted);">Fracht:</span>
                    <strong style="color:<?= $fleetCargo > 0 ? 'var(--accent)' : 'var(--text-dim)' ?>;"><?= number_format($fleetCargo, 0, ',', '.') ?></strong>
                </div>
                <div>
                    <span style="color:var(--text-muted);">Punkte:</span>
                    <strong style="color:var(--gold);"><?= number_format($fleetPts) ?></strong>
                </div>
            </div>
            <?php else: ?>
            <span style="color:var(--text-muted); font-size:0.68rem;">—</span>
            <?php endif; ?>
        </td>
        <?php endfor; ?>
    </tr>
    <!-- Kommandanten (Original: Angriffs-/Verteidigungsformation) -->
    <?php
    $fmtPct = fn(float $v): string => number_format($v, 1, ',', '.') . ' %';
    $cmdLine = function (string $icon, string $label, array $c) use ($fmtPct): string {
        $tip = $label . 'sformation ' . $c['rank'] . ': ' . number_format($c['xp'], 0, ',', '.') . ' Erfahrung'
             . ' · Angriffs- und Lähmkraft +' . $fmtPct($c['bonus_pct'])
             . ($c['next'] !== null ? ' · nächste Formation ab ' . number_format($c['next'], 0, ',', '.') : ' · höchste Formation');
        return '<div class="cmd-line" title="' . htmlspecialchars($tip) . '">' . $icon . ' <strong>' . htmlspecialchars($c['rank']) . '</strong>'
             . ' <span class="cmd-bonus' . ($c['bonus_pct'] > 0 ? ' on' : '') . '">+' . $fmtPct($c['bonus_pct']) . '</span></div>';
    };
    ?>
    <tr class="cmd-row">
        <td style="padding:0.4rem 0.75rem; font-size:0.72rem; color:var(--text-muted); font-weight:600;"
            title="Erfahrung des Flottenkommandanten: Formation und Bonus auf Angriffs- und Lähmkraft">Kommandant</td>
        <?php for ($s = 0; $s <= 3; $s++): ?>
        <td style="padding:0.35rem 0.5rem; font-size:0.7rem; text-align:center;">
            <div style="display:inline-block; text-align:left; line-height:1.7;">
                <?php if ($s > 0): ?><?= $cmdLine('⚔', 'Angriff', $commanders[$s]['att']) ?><?php endif; ?>
                <?= $cmdLine('🛡', 'Verteidigung', $commanders[$s]['def']) ?>
            </div>
        </td>
        <?php endfor; ?>
    </tr>
    <!-- Schnellaktionen -->
    <tr style="background:rgba(0,0,0,0.15); border-top:1px solid var(--border);">
        <td style="padding:0.4rem 0.75rem; font-size:0.72rem; color:var(--text-muted); font-weight:600;">Schnellaktion</td>
        <!-- Heimatflotte: Alles von allen Flotten zurückziehen -->
        <td style="text-align:center; padding:0.3rem 0.4rem;">
            <button type="button" onclick="recallAllToHome()"
                    class="btn btn-ghost btn-sm"
                    style="padding:0.2rem 0.5rem; font-size:0.72rem; white-space:nowrap;">
                ← Alle zu HF
            </button>
        </td>
        <!-- Flotte 1-3: Dropdown -->
        <?php for ($s = 1; $s <= 3; $s++):
            $isMoving = in_array($fleets[$s]['status'], ['outbound','returning','mission']);
        ?>
        <td style="text-align:center; padding:0.3rem 0.4rem;">
            <?php if (!$isMoving): ?>
            <select onchange="fleetAction(<?= $s ?>, this.value); this.selectedIndex=0;"
                    title="Schnellwahl für <?= htmlspecialchars($slotNames[$s]) ?>"
                    style="font-size:0.72rem; padding:0.2rem 0.3rem; width:100%; max-width:140px;">
                <option value="">— Aktion —</option>
                <option value="only">Alle Schiffe</option>
                <option value="home">+ <?= htmlspecialchars($slotNames[0]) ?></option>
                <?php foreach ([1, 2, 3] as $g):
                    if ($g === $s || in_array($fleets[$g]['status'], ['outbound','returning','mission'])) continue; ?>
                <option value="merge:<?= $g ?>">+ <?= htmlspecialchars($slotNames[$g]) ?></option>
                <?php endforeach; ?>
                <option value="clear">Zur <?= htmlspecialchars($slotNames[0]) ?></option>
                <option value="" disabled>──────────</option>
                <?php foreach ([10,20,30,40,50,60,70,80,90] as $pct): ?>
                <option value="pct:<?= $pct ?>">+ <?= $pct ?> % <?= htmlspecialchars($slotNames[0]) ?></option>
                <?php endforeach; ?>
            </select>
            <?php else: ?>
            <span style="font-size:0.68rem; color:var(--text-muted);">Unterwegs</span>
            <?php endif; ?>
        </td>
        <?php endfor; ?>
    </tr>
    </tbody>
</table>
</div>
</div>



<div style="display:flex; justify-content:flex-end; margin-bottom:1.25rem; gap:0.5rem; align-items:center;">
    <span id="fleet-warning" style="color:var(--red); font-size:0.78rem;"></span>
    <button type="submit" class="btn btn-primary">Aufstellung speichern</button>
</div>
</form>

<!-- ═══ KOMMANDANTEN ═════════════════════════════════════════════════════════ -->
<details class="card cmd-info" style="padding:0.6rem 0.9rem; margin-bottom:1.25rem;">
    <summary style="cursor:pointer; font-size:0.85rem;">
        <strong>🎖 Kommandanten &amp; Formationen</strong>
        <span class="text-muted" style="font-size:0.75rem; margin-left:0.4rem;">Verteidigungsanlagen: <?= htmlspecialchars($towerCmd['rank']) ?>
            (+<?= number_format($towerCmd['bonus_pct'], 1, ',', '.') ?> %)</span>
    </summary>
    <div style="font-size:0.78rem; margin-top:0.6rem; line-height:1.55;">
        <p style="margin:0 0 0.5rem;">Jede Flotte hat einen Kommandanten. Er sammelt im Kampf Erfahrung: <strong>eigene zerstörte Einheiten × Punktewert ÷ 100</strong> –
            im Angriff Angriffserfahrung, bei der Verteidigung (daheim oder bei Verbündeten) Verteidigungserfahrung. Die Erfahrung gehört zur Flotte (Slot),
            nicht zu den Schiffen: Sie bleibt beim Umstellen und auch, wenn die Flotte vernichtet wird. Die Verteidigungsanlagen haben eine eigene Erfahrung.
            Höhere Formationen erhöhen Angriffs- und Lähmkraft um 0,4 % je Stufe. Neue Runde = neue Kommandanten.</p>
        <p style="margin:0 0 0.5rem;">Verteidigungsanlagen: <strong><?= htmlspecialchars($towerCmd['rank']) ?></strong>,
            <?= number_format($towerCmd['xp'], 0, ',', '.') ?> Erfahrung<?= $towerCmd['next'] !== null ? ', nächste Formation ab ' . number_format($towerCmd['next'], 0, ',', '.') : '' ?>.</p>
        <div class="table-wrap"><table class="cmd-table" style="font-size:0.74rem; max-width:420px;">
            <thead><tr><th style="text-align:left;">Formation</th><th style="text-align:right;">ab Erfahrung</th><th style="text-align:right;">Bonus</th></tr></thead>
            <tbody>
            <?php foreach (\DieEwigen\Core\Commander::table() as $row): ?>
            <tr><td><?= htmlspecialchars($row['rank']) ?></td>
                <td style="text-align:right; font-variant-numeric:tabular-nums;"><?= number_format($row['xp'], 0, ',', '.') ?></td>
                <td style="text-align:right;">+<?= number_format($row['bonus_pct'], 1, ',', '.') ?> %</td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>
</details>
<style>
.cmd-line { white-space: nowrap; }
.cmd-table th, .cmd-table td { padding: 0.18rem 0.6rem !important; }
.cmd-bonus { color: var(--text-dim); font-variant-numeric: tabular-nums; }
.cmd-bonus.on { color: var(--neon-green); }
</style>

<!-- ═══ FLOTTENAUFTRÄGE ═══════════════════════════════════════════════════════ -->
<style>
@media (max-width:600px) {
    .fleet-order-row  { flex-direction:column !important; align-items:flex-start !important; gap:0.4rem !important; padding:0.65rem 0 !important; }
    .fleet-order-meta { min-width:0 !important; width:100%; }
    .fleet-send-form  { flex-direction:column !important; align-items:stretch !important; width:100%; gap:0.35rem !important; }
    .fleet-send-form select[name="mission"] { min-width:0 !important; width:100%; }
    .fleet-coord-inputs { width:100%; }
    .fleet-coord-inputs input[type="number"] { flex:1; width:0 !important; min-width:0; }
    .fleet-send-btn   { margin-left:0 !important; width:100%; }
    .fleet-recall-wrap { width:100%; justify-content:flex-start !important; }
    .fleet-recall-btn  { width:100%; text-align:center; }
}
</style>
<div class="card" style="padding:0.5rem 0.75rem; margin-bottom:1.25rem;">
<?php for ($s = 1; $s <= 3; $s++):
    $f   = $fleets[$s];
    $st  = $statusLabels[$f['status']] ?? $statusLabels['home'];
    $ships = $f['ships'];
    $totalInFleet = array_sum($ships);
    $isLast = $s === 3;
?>
<div class="fleet-order-row" style="display:flex; align-items:center; gap:0.6rem; padding:0.5rem 0; <?= !$isLast ? 'border-bottom:1px solid var(--border);' : '' ?>">
    <div class="fleet-order-meta" style="min-width:140px; display:flex; flex-direction:column;">
        <strong style="font-size:0.85rem;"><?= $slotNames[$s] ?></strong>
        <span style="font-size:0.7rem; color:<?= $st['color'] ?>;"><?= $st['label'] ?>
            <?php if (in_array($f['status'], ['outbound','returning','mission'], true)): ?>
            · <?= $f['arrives_in_ticks'] ?> KT
            <?php endif; ?>
        </span>
    </div>

    <?php if ($f['status'] === 'home' && $totalInFleet > 0): ?>
    <form method="POST" action="<?= url('/game/'.$slug.'/military/send') ?>"
          class="fleet-send-form" style="display:flex; align-items:center; gap:0.4rem; flex:1;">
        <input type="hidden" name="slot" value="<?= $s ?>">
        <select name="mission" style="font-size:0.8rem; min-width:180px;">
            <option value="attack">⚔ Angriff</option>
            <option value="defend1">🛡 Verteidigung (1 KT)</option>
            <option value="defend2">🛡 Verteidigung (2 KT)</option>
            <option value="defend3">🛡 Verteidigung (3 KT)</option>
        </select>
        <div class="fleet-coord-inputs" style="display:flex; align-items:center; gap:0.25rem;">
            <input type="number" name="target_sector" value="<?= htmlspecialchars($targetSector) ?>"
                   min="1" placeholder="Sektor" style="width:70px; text-align:center;" required>
            <span style="color:var(--text-muted);">:</span>
            <input type="number" name="target_system" value="<?= htmlspecialchars($targetSystem) ?>"
                   min="1" placeholder="System" style="width:70px; text-align:center;" required>
        </div>
        <button type="submit" class="btn btn-primary btn-sm fleet-send-btn" style="margin-left:auto;">Flotte entsenden →</button>
    </form>
    <?php elseif ($f['status'] === 'outbound' || $f['status'] === 'defending' || $f['status'] === 'returning'): ?>
    <?php
        $missionLabel = match($f['mission'] ?? '') {
            'attack'  => ['⚔ Angriff', 'var(--red)'],
            'defend'  => ['🛡 Verteidigung'.(!empty($f['defend_ticks']) ? ' ('.(int)$f['defend_ticks'].' KT)' : ''), 'var(--neon-green)'],
            'return'  => ['↩ Rückflug', 'var(--accent)'],
            default   => ['—', 'var(--text-muted)'],
        };
    ?>
    <div style="flex:1; display:flex; align-items:center; gap:0.5rem; flex-wrap:wrap; font-size:0.78rem;">
        <span style="color:<?= $missionLabel[1] ?>; font-weight:600;"><?= $missionLabel[0] ?></span>
        <?php if ($f['target_sector'] !== null && $f['target_system'] !== null): ?>
        <span style="color:var(--text-muted);">→</span>
        <?php $coord = $f['target_sector'].':'.$f['target_system']; ?>
        <a href="#" class="fleet-target-link" data-coord="<?= htmlspecialchars($coord) ?>"
           title="Koordinate in freie Flottenslots übernehmen"
           style="color:var(--gold); font-variant-numeric:tabular-nums; text-decoration:none; border-bottom:1px dashed var(--gold);"><?= htmlspecialchars($coord) ?></a>
        <?php if (!empty($f['target_name'])): ?>
        <span style="color:var(--text-dim);">(<?= htmlspecialchars($f['target_name']) ?>)</span>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php if ($f['status'] === 'outbound' || $f['status'] === 'defending'): ?>
    <div class="fleet-recall-wrap" style="display:flex; justify-content:flex-end;">
        <a href="<?= url('/game/'.$slug.'/military/recall/'.$s) ?>"
           class="btn btn-outline btn-sm fleet-recall-btn"
           onclick="return confirm('Flotte <?= $s ?> zurückrufen?')">
           ← Zurückrufen
        </a>
    </div>
    <?php endif; ?>
    <?php elseif ($f['status'] === 'mission'): ?>
    <div style="flex:1; font-size:0.78rem;">
        <span style="color:#4fc3f7; font-weight:600;">🛰 Mission</span>
        <span class="text-muted">– kehrt in <?= (int)$f['arrives_in_ticks'] ?> KT zurück
            (<a href="<?= url('/game/'.$slug.'/missions') ?>">Missionen</a>)</span>
    </div>
    <?php elseif ($f['status'] === 'home' && $totalInFleet === 0): ?>
    <span style="flex:1; font-size:0.75rem; color:var(--text-muted);">Keine Schiffe zugewiesen.</span>
    <?php endif; ?>
</div>
<?php endfor; ?>
</div>

<script>
// Schiffsdefinitionen für Live-Flotteninfo
const SHIP_DEFS = <?php
    $jsDefs = [];
    foreach ($shipDefs as $k => $d) {
        $jsDefs[$k] = [
            'speed'           => (int)($d['stats']['speed']           ?? 0),
            'capacity'        => (int)($d['stats']['capacity']        ?? 0),
            'capacity_needed' => (int)($d['stats']['capacity_needed'] ?? 0),
            'score'           => (int)($d['score'] ?? 0),
            'cargo'           => (int)($cargoPerShip[$k] ?? 0),
        ];
    }
    echo json_encode($jsDefs);
?>;
const DEFAULT_SPEEDS = {jaeger:2,jagdboot:2,zerstoerer:3,kreuzer:3,schlachtschiff:4,bomber:3,transmitterschiff:2,traeger:4};

function getSlotShips(s) {
    const ships = {};
    let total = 0;
    for (const key in SHIP_DEFS) {
        let qty = 0;
        if (s === 0) {
            const home = document.getElementById('home-' + key);
            if (home) qty = parseInt(home.value) || 0;
        } else {
            const inp = document.getElementById('fleet_' + key + '_' + s);
            if (inp) {
                qty = parseInt(inp.value) || 0;
            } else {
                const hidden = document.querySelector(`input[type=hidden][name="ships[${key}][${s}]"]`);
                if (hidden) qty = parseInt(hidden.value) || 0;
            }
        }
        ships[key] = qty;
        total += qty;
    }
    return {ships, total};
}

function updateFleetInfo(s) {
    const td = document.getElementById('fleet-info-' + s);
    if (!td) return;
    const {ships, total} = getSlotShips(s);
    if (total === 0) {
        td.innerHTML = '<span style="color:var(--text-muted); font-size:0.68rem;">—</span>';
        return;
    }
    let provided = 0, needed = 0;
    for (const key in ships) {
        const qty = ships[key];
        if (!qty) continue;
        const def = SHIP_DEFS[key]; if (!def) continue;
        if (def.capacity > 0)        provided += qty * def.capacity;
        if (def.capacity_needed > 0) needed   += qty * def.capacity_needed;
    }
    const carriedJaeger = Math.min((ships['jaeger'] || 0), provided);
    let slowest = 0;
    for (const key in ships) {
        const qty = ships[key];
        if (qty <= 0) continue;
        if (key === 'jaeger' && carriedJaeger >= qty) continue;
        const def = SHIP_DEFS[key];
        const raw = def ? def.speed : 0;
        const speed = raw > 0 ? raw : (DEFAULT_SPEEDS[key] || 3);
        if (speed > slowest) slowest = speed;
    }
    const tBase = slowest > 0 ? slowest : 2;
    let pts = 0;
    for (const key in ships) {
        const def = SHIP_DEFS[key];
        if (def) pts += (def.score || 0) * ships[key];
    }
    const capColor = (needed > provided && needed > 0) ? 'var(--red)' : (needed > 0 ? 'var(--neon-green)' : 'var(--text-dim)');
    let html = '<div style="line-height:1.8; display:inline-block; text-align:left;">';
    if (s > 0) {
        html += `<div>
            <span style="color:var(--text-muted);">Nah:</span>
            <strong style="color:var(--neon-green);">${tBase} KT</strong>
            <span style="color:var(--text-muted); margin-left:0.4rem;">Benachb.:</span>
            <strong style="color:var(--gold);">${tBase+1} KT</strong>
            <span style="color:var(--text-muted); margin-left:0.4rem;">Entf.:</span>
            <strong style="color:var(--red);">${tBase+2} KT</strong>
        </div>`;
    }
    html += `<div><span style="color:var(--text-muted);">Träger:</span> <strong style="color:${capColor}">${provided}/${needed}</strong></div>`;
    let cargo = 0;
    for (const key in ships) { const def = SHIP_DEFS[key]; if (def) cargo += (def.cargo || 0) * ships[key]; }
    html += `<div title="Frachtkapazität der Flotte (für Missionen mit Ladung)"><span style="color:var(--text-muted);">Fracht:</span> <strong style="color:${cargo > 0 ? 'var(--accent)' : 'var(--text-dim)'};">${cargo.toLocaleString('de-DE')}</strong></div>`;
    html += `<div><span style="color:var(--text-muted);">Punkte:</span> <strong style="color:var(--gold);">${pts.toLocaleString('de-DE')}</strong></div>`;
    html += '</div>';
    td.innerHTML = html;
}

function updateAllFleetInfos() {
    for (let s = 0; s <= 3; s++) updateFleetInfo(s);
}

// Heimatflotte auto-berechnen wenn Flotte 1-3 geändert wird
function recalcHome(key, total) {
    // Unterwegs-Slots: deren fixe Werte zählen bereits zum total
    let movingQty = 0;
    [1,2,3].forEach(s => {
        const hidden = document.querySelector(`input[type=hidden][name="ships[${key}][${s}]"]`);
        if (hidden) movingQty += parseInt(hidden.value) || 0;
    });
    const available = total - movingQty; // nur diese Schiffe sind umverteilbar

    // Alle editierbaren Inputs für diesen Schiffstyp auf Maximum clampen
    let assigned = 0;
    [1,2,3].forEach(s => {
        const inp = document.getElementById('fleet_' + key + '_' + s);
        if (!inp) return;
        let v = parseInt(inp.value) || 0;
        if (v < 0) v = 0;
        // Eingabe kappen: nicht mehr als verfügbar minus bereits anderen Slots zugewiesen
        // (nach Eingabe wird auto-korrigiert via blur/change)
        inp.value = v;
        assigned += v;
    });

    // Wenn Gesamtzuweisung über verfügbar: proportional kürzen
    if (assigned > available) {
        // Letzten geänderten Input auf Maximum setzen
        let remaining = available;
        [1,2,3].forEach(s => {
            const inp = document.getElementById('fleet_' + key + '_' + s);
            if (!inp) return;
            const v = parseInt(inp.value) || 0;
            const capped = Math.min(v, remaining);
            inp.value = capped;
            remaining -= capped;
        });
        assigned = available;
    }

    const home = document.getElementById('home-' + key);
    if (home) home.value = Math.max(0, available - assigned);

    const warn = document.getElementById('fleet-warning');
    if (warn) warn.textContent = '';
    [1,2,3].forEach(s => {
        const inp = document.getElementById('fleet_' + key + '_' + s);
        if (inp) inp.style.borderColor = '';
    });

    updateAllFleetInfos();
}

// Beim Verlassen eines Felds: Wert hart auf Max kappen
function clampInput(inp, key, total) {
    let movingQty = 0;
    [1,2,3].forEach(s => {
        const hidden = document.querySelector(`input[type=hidden][name="ships[${key}][${s}]"]`);
        if (hidden) movingQty += parseInt(hidden.value) || 0;
    });
    const available = total - movingQty;

    // Summe aller anderen editierbaren Slots
    let otherSum = 0;
    [1,2,3].forEach(s => {
        const other = document.getElementById('fleet_' + key + '_' + s);
        if (other && other !== inp) otherSum += parseInt(other.value) || 0;
    });

    const maxForThis = Math.max(0, available - otherSum);
    let v = parseInt(inp.value) || 0;
    if (v > maxForThis) {
        inp.value = maxForThis;
        inp.style.borderColor = 'var(--gold)';
        setTimeout(() => inp.style.borderColor = '', 800);
    }
    recalcHome(key, total);
}


function allToHome() {
    document.querySelectorAll('tr[data-key]').forEach(row => {
        const key   = row.dataset.key;
        const total = parseInt(row.dataset.total) || 0;
        let movingQty = 0;
        // Unterwegs-Slots (nur spans, kein input[type=number]) → deren Wert ermitteln
        [1,2,3].forEach(s => {
            const inp = document.getElementById('fleet_' + key + '_' + s);
            if (inp && !inp.readOnly) {
                inp.value = 0; // editierbare Slots auf 0
            } else {
                // unterwegs: hidden input lesen
                const hidden = document.querySelector(`input[type=hidden][name="ships[${key}][${s}]"]`);
                if (hidden) movingQty += parseInt(hidden.value) || 0;
            }
        });
        // Heimatflotte = total MINUS unterwegs
        const home = document.getElementById('home-' + key);
        if (home) home.value = Math.max(0, total - movingQty);
    });
    updateAllFleetInfos();
}

function recallAllToHome() {
    document.querySelectorAll('tr[data-key]').forEach(row => {
        const key   = row.dataset.key;
        const total = parseInt(row.dataset.total) || 0;
        [1,2,3].forEach(s => {
            const inp = document.querySelector(`.fleet-input[data-key="${key}"][data-slot="${s}"]`);
            if (inp) { inp.value = 0; }
        });
        recalcHome(key, total);
    });
}

document.addEventListener('DOMContentLoaded', updateAllFleetInfos);

// Zielkoordinaten je Flotte überleben nur das Neuladen der Militärseite (F5) und das
// Aktionen auf der Seite (Aufstellung speichern, Losschicken …) – nicht das Verlassen. Beim Verlassen/Neuladen
// wird der Stand in sessionStorage abgelegt; beim nächsten Aufruf nur übernommen, wenn es
// ein Neuladen war oder eine Aktion der Militärseite abgeschickt wurde; danach immer gelöscht.
// Ein Ziel aus dem Link (?target=) hat Vorrang.
(function () {
    const KEY = 'de-mil-target-<?= htmlspecialchars($slug, ENT_QUOTES) ?>';
    const fromLink = <?= ($targetSector !== '' && $targetSystem !== '') ? 'true' : 'false' ?>;
    let saved = {};
    try { saved = JSON.parse(sessionStorage.getItem(KEY) || '{}') || {}; } catch (e) {}
    try { sessionStorage.removeItem(KEY); } catch (e) {}
    const nav = (performance.getEntriesByType && performance.getEntriesByType('navigation')[0]) || null;
    const isReload = nav ? nav.type === 'reload' : (performance.navigation && performance.navigation.type === 1);
    const restore = !fromLink && (isReload || saved.__assign === 1);

    const forms = [];
    document.querySelectorAll('.fleet-send-form').forEach(form => {
        const slot = form.querySelector('input[name="slot"]')?.value;
        const fs = form.querySelector('input[name="target_sector"]');
        const fy = form.querySelector('input[name="target_system"]');
        if (!slot || !fs || !fy) return;
        if (restore && saved[slot]) { fs.value = saved[slot][0] || ''; fy.value = saved[slot][1] || ''; }
        forms.push([slot, fs, fy]);
    });

    // Aktionen der Militärseite (Aufstellung, Losschicken, Rückruf …) laden sie neu → Ziele mitnehmen.
    // Eine losgeschickte Flotte hat danach kein Formular mehr, ihr Ziel entfällt von selbst;
    // scheitert der Versand, bleibt es stehen.
    let assigning = false;
    document.querySelectorAll('form[action*="/military/"]')
        .forEach(f => f.addEventListener('submit', () => { assigning = true; }));

    window.addEventListener('pagehide', () => {
        const data = assigning ? { __assign: 1 } : {};
        let any = false;
        forms.forEach(([slot, fs, fy]) => {
            if (fs.value !== '' || fy.value !== '') { data[slot] = [fs.value, fy.value]; any = true; }
        });
        if (!any) return;
        try { sessionStorage.setItem(KEY, JSON.stringify(data)); } catch (e) {}
    });
})();

// Klick auf Zielkoordinate einer unterwegs-Flotte → in alle verfügbaren Zielinputs übernehmen
document.addEventListener('click', function(e) {
    const link = e.target.closest('.fleet-target-link');
    if (!link) return;
    e.preventDefault();
    const coord = link.dataset.coord || '';
    const [sec, sys] = coord.split(':');
    if (!sec || !sys) return;
    let filled = 0;
    document.querySelectorAll('.fleet-send-form').forEach(form => {
        const fs = form.querySelector('input[name="target_sector"]');
        const fy = form.querySelector('input[name="target_system"]');
        if (fs && fy) { fs.value = sec; fy.value = sys; fy.dispatchEvent(new Event('input')); filled++; }
    });
    if (filled > 0) {
        const orig = link.style.color;
        link.style.color = 'var(--neon-green)';
        setTimeout(() => link.style.color = orig, 600);
    }
});

/**
 * Schnellwahl je Flotte (wie Original military.js DoFleetAction):
 *   only     – alle verfügbaren Schiffe in diese Flotte, andere Flotten leeren
 *   home     – alles aus der Heimatflotte dazu
 *   merge:g  – Flotte g komplett in diese Flotte übernehmen
 *   clear    – Flotte zurück in die Heimatflotte
 *   pct:p    – p % der Heimatflotte dazu (gerundet)
 * Flotten unterwegs/auf Mission haben keine Eingabefelder und bleiben unberührt.
 */
function fleetAction(slot, action) {
    if (!action) return;
    const [mode, arg] = action.split(':');
    const val = inp => inp ? parseInt(inp.value) || 0 : 0;
    document.querySelectorAll('tr[data-key]').forEach(row => {
        const key   = row.dataset.key;
        const total = parseInt(row.dataset.total) || 0;
        const fld   = s => document.querySelector(`.fleet-input[data-key="${key}"][data-slot="${s}"]`);
        const me    = fld(slot);
        if (!me) return;
        const home  = val(document.getElementById('home-' + key));
        if (mode === 'only') {
            let sum = home;
            [1,2,3].forEach(s => { const f = fld(s); if (f && s !== slot) { sum += val(f); f.value = 0; } });
            me.value = val(me) + sum;
        } else if (mode === 'home') {
            me.value = val(me) + home;
        } else if (mode === 'merge') {
            const other = fld(parseInt(arg));
            if (other) { me.value = val(me) + val(other); other.value = 0; }
        } else if (mode === 'clear') {
            me.value = 0;
        } else if (mode === 'pct') {
            me.value = val(me) + Math.round(home * parseInt(arg) / 100);
        }
        recalcHome(key, total);
    });
}
</script>

<?php endif; // hasRaumwerft ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
