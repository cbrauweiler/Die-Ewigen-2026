<?php
$pageTitle = 'Produktion';
require ROOT . '/src/Views/game/partials/layout_start.php';
$allRaces = require ROOT . '/config/races.php';
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if (!empty($shipyardSabotage)): ?><div class="alert alert-error">🕵 Die Raumwerft wurde sabotiert und ist noch <strong><?= (int)$shipyardSabotage ?> WT</strong> produktionsunfähig – neue Schiffe können erst danach in Auftrag gegeben werden.</div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<?php if (!$hasRaumwerft): ?>
<div class="card">
    <div class="alert alert-info">
        Du benötigst die <strong>Raumwerft</strong> um Schiffe zu bauen.
    </div>
</div>
<?php else: ?>

<!-- Bauwarteschlange -->
<?php if (!empty($buildQueue)): ?>
<div class="card" style="margin-bottom:1rem; padding:0.75rem 1rem;">
    <div style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.08em; margin-bottom:0.4rem;">Im Bau</div>
    <?php foreach (\DieEwigen\Core\BuildQueue::grouped($buildQueue) as $q):
        $name = $tt->name('ships', $q['item_type']) ?: $q['item_type'];
        $pct  = $q['ticks_total'] > 0 ? round((1 - $q['ticks_remaining']/$q['ticks_total'])*100) : 0;
    ?>
    <?php $qDef2 = $tt->get('ships', $q['item_type']); $qScore2 = ($qDef2['score'] ?? 0) * (int)$q['quantity']; ?>
    <div style="display:flex; align-items:center; gap:0.5rem; font-size:0.78rem; padding:0.3rem 0; border-bottom:1px solid rgba(30,45,80,0.3);">
        <span class="queue-type-badge" style="min-width:72px; text-align:center;">Schiff</span>
        <span style="flex:1; color:var(--text-dim);"><?= htmlspecialchars($name) ?> ×<?= number_format($q['quantity']) ?></span>
        <?php if ($qScore2 > 0): ?><span style="font-size:0.68rem; color:var(--gold); white-space:nowrap;">+<?= number_format($qScore2) ?> Pkt</span><?php endif; ?>
        <div class="progress-bar-wrap" style="width:70px; margin:0; flex-shrink:0;"><div class="progress-bar-fill" style="width:<?= $pct ?>%;"></div></div>
        <span style="color:var(--gold); font-weight:600; min-width:42px; text-align:right;"><?= $q['ticks_remaining'] ?> WT</span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Produktionstabelle -->
<form method="POST" action="<?= url('/game/'.$slug.'/production/build') ?>" id="prod-form">
<div class="card" style="padding:0; overflow:hidden; margin-bottom:1rem;">
<div class="table-wrap">
<table id="prod-table" style="width:100%;">
    <thead>
        <tr>
            <th style="text-align:left; min-width:160px;">Einheit</th>
            <th style="text-align:right; color:#4a9eff;" title="Multiplex">M</th>
            <th style="text-align:right; color:#2ecc71;" title="Dyharra">D</th>
            <th style="text-align:right; color:#e67e22;" title="Iradium">I</th>
            <th style="text-align:right; color:#8e44ad;" title="Eternium">E</th>
            <th style="text-align:right; color:var(--gold);" title="Tronic">T</th>
            <th style="text-align:center;" title="Bauzeit">WT</th>
            <th style="text-align:center; min-width:60px;">Bestand</th>
            <th style="text-align:center; min-width:70px; color:var(--gold);">Pkt/St.</th>
            <th style="text-align:center; min-width:80px;">Anzahl</th>
        </tr>
    </thead>
    <tbody>
    <?php
    $resKeys = ['multiplex','dyharra','iradium','eternium','tronic'];
    $resColors = ['multiplex'=>'#4a9eff','dyharra'=>'#2ecc71','iradium'=>'#e67e22','eternium'=>'#8e44ad','tronic'=>'var(--gold)'];
    $rowIdx = 0;
    // Trägerkapazität: Bestand + bereits in Bau (rassenspezifische Werte aus dem Techtree)
    $queuedShips = [];
    foreach ($buildQueue as $q) $queuedShips[$q['item_type']] = ($queuedShips[$q['item_type']] ?? 0) + (int)$q['quantity'];
    $capHave = 0; $capNeed = 0;
    foreach ($shipDefs as $k => $d) {
        $n = (int)($shipCounts[$k] ?? 0) + (int)($queuedShips[$k] ?? 0);
        $capHave += $n * (int)($d['stats']['capacity'] ?? 0);
        $capNeed += $n * (int)($d['stats']['capacity_needed'] ?? 0);
    }
    foreach ($shipDefs as $key => $def):
        $metReqs = $tt->requirementsMet('ships', $key, $buildings, $research);
        $missing = $metReqs ? [] : $tt->missingRequirements('ships', $key, $buildings, $research);
        $cost    = $def['cost'];
        $ticks   = $tt->buildTicks('ships', $key, $serverCfg, $buildings, $research);
        $inFleet = (int)($shipCounts[$key] ?? 0);
        $bg      = $rowIdx++ % 2 === 0 ? '' : 'background:rgba(255,255,255,0.02);';
    ?>
    <tr style="<?= $bg ?><?= !$metReqs ? 'opacity:0.5;' : '' ?>" data-key="<?= $key ?>"
        data-cost="<?= htmlspecialchars(json_encode($cost)) ?>"
        data-ticks="<?= $ticks ?>"
        data-cap="<?= (int)($def['stats']['capacity'] ?? 0) ?>"
        data-cap-need="<?= (int)($def['stats']['capacity_needed'] ?? 0) ?>">
        <td style="padding:0.4rem 0.75rem;">
            <div style="font-weight:600; font-size:0.82rem;"><?= htmlspecialchars($def['name']) ?></div>
            <?php if (!empty($missing)): ?>
            <div style="font-size:0.65rem; color:var(--red);">
                🔒 <?= implode(', ', array_map(fn($m) => $m['name'], $missing)) ?>
            </div>
            <?php elseif ($def['description']): ?>
            <div style="font-size:0.65rem; color:var(--text-muted);" title="<?= htmlspecialchars($def['description']) ?>"><?= htmlspecialchars(mb_strimwidth($def['description'], 0, 64, '…')) ?></div>
            <?php endif; ?>
        </td>
        <?php foreach ($resKeys as $res): ?>
        <td style="text-align:right; padding:0.4rem 0.5rem; font-size:0.8rem;
                   color:<?= isset($cost[$res]) ? $resColors[$res] : 'var(--text-muted)' ?>;">
            <?= isset($cost[$res]) ? number_format($cost[$res]) : '—' ?>
        </td>
        <?php endforeach; ?>
        <td style="text-align:center; font-size:0.78rem; color:var(--gold);"><?= $ticks ?></td>
        <td class="stock-cell <?= $inFleet > 0 ? '' : 'is-zero' ?>"><?= number_format($inFleet) ?></td>
        <td style="text-align:center; font-size:0.78rem; color:var(--gold);">
            <?= $def['score'] > 0 ? number_format($def['score']) : '—' ?>
        </td>
        <td style="text-align:center; padding:0.3rem 0.5rem;">
            <?php if ($metReqs): ?>
            <input type="number" name="qty[<?= $key ?>]" value="0" min="0" max="999999"
                   class="qty-input"
                   style="width:70px; text-align:center; padding:0.2rem 0.3rem; font-size:0.82rem;"
                   oninput="updateTotals()"
                   onfocus="this.select()"
                   data-score="<?= $def['score'] ?>">
            <?php else: ?>
            <span style="color:var(--text-muted); font-size:0.75rem;">—</span>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
</div>

<!-- Gesamtkosten-Zeile -->
<div class="card" style="margin-bottom:1rem;">
    <div style="display:flex; align-items:center; gap:1.25rem; flex-wrap:wrap;">
        <div style="font-size:0.75rem; color:var(--text-muted); font-weight:600; min-width:60px;">Gesamt:</div>
        <?php foreach ($resKeys as $res): ?>
        <div style="font-size:0.82rem;">
            <span style="color:var(--text-muted); font-size:0.7rem;"><?= ucfirst($res) ?>:</span>
            <span id="total-<?= $res ?>" style="font-weight:700; color:<?= $resColors[$res] ?>; margin-left:0.3rem;">0</span>
            <span id="afford-<?= $res ?>" style="font-size:0.65rem; margin-left:0.2rem;"></span>
        </div>
        <?php endforeach; ?>
        <div style="font-size:0.82rem;">
            <span style="color:var(--text-muted); font-size:0.7rem;">WT:</span>
            <span id="total-wt" style="font-weight:700; color:var(--gold); margin-left:0.3rem;">0</span>
        </div>
        <div style="font-size:0.82rem;">
            <span style="color:var(--text-muted); font-size:0.7rem;">Punkte:</span>
            <span id="total-score" style="font-weight:700; color:var(--gold); margin-left:0.3rem;">0</span>
        </div>
        <div style="font-size:0.82rem;" title="Hangarplätze: benötigt / verfügbar (Bestand + in Bau + diese Bestellung). Ungetragene Jäger fliegen mit Speed 9.">
            <span style="color:var(--text-muted); font-size:0.7rem;">Träger:</span>
            <span id="total-cap" style="font-weight:700; margin-left:0.3rem;"></span>
            <span id="cap-hint" style="font-size:0.65rem; margin-left:0.2rem;"></span>
        </div>
        <div style="margin-left:auto;">
            <button type="submit" id="build-btn" class="btn btn-primary" disabled>Alle bauen →</button>
        </div>
    </div>
</div>
</form>


<?php endif; ?>

<script>
const playerRes = <?= json_encode([
    'multiplex' => (float)($resources['multiplex'] ?? 0),
    'dyharra'   => (float)($resources['dyharra']   ?? 0),
    'iradium'   => (float)($resources['iradium']   ?? 0),
    'eternium'  => (float)($resources['eternium']  ?? 0),
    'tronic'    => (float)($resources['tronic']    ?? 0),
]) ?>;
const resKeys = ['multiplex','dyharra','iradium','eternium','tronic'];
const capBase = { have: <?= (int)($capHave ?? 0) ?>, need: <?= (int)($capNeed ?? 0) ?> };

function updateTotals() {
    const totals = { multiplex:0, dyharra:0, iradium:0, eternium:0, tronic:0 };
    let maxWt = 0, hasAny = false;

    let totalScore = 0;
    let capHave = capBase.have, capNeed = capBase.need;
    document.querySelectorAll('.qty-input').forEach(inp => {
        const qty = parseInt(inp.value) || 0;
        if (qty <= 0) return;
        hasAny = true;
        const row   = inp.closest('tr');
        const cost  = JSON.parse(row.dataset.cost || '{}');
        const ticks = parseInt(row.dataset.ticks) || 0;
        const score = parseInt(inp.dataset.score) || 0;
        Object.entries(cost).forEach(([r, v]) => { totals[r] = (totals[r]||0) + v * qty; });
        maxWt = Math.max(maxWt, ticks);
        totalScore += score * qty;
        capHave += (parseInt(row.dataset.cap) || 0) * qty;
        capNeed += (parseInt(row.dataset.capNeed) || 0) * qty;
    });

    const capEl = document.getElementById('total-cap');
    if (capEl) {
        capEl.textContent = capNeed.toLocaleString('de') + ' / ' + capHave.toLocaleString('de');
        const over = capNeed > capHave;
        capEl.style.color = over ? 'var(--red)' : 'var(--green)';
        document.getElementById('cap-hint').textContent = over
            ? '(' + (capNeed - capHave).toLocaleString('de') + ' Plätze fehlen)'
            : '(' + (capHave - capNeed).toLocaleString('de') + ' frei)';
    }

    let canAfford = true;
    resKeys.forEach(r => {
        const el = document.getElementById('total-' + r);
        const af = document.getElementById('afford-' + r);
        if (!el) return;
        el.textContent = totals[r] > 0 ? totals[r].toLocaleString('de') : '0';
        if (totals[r] > 0) {
            const ok = playerRes[r] >= totals[r];
            el.style.color = ok ? '' : 'var(--red)';
            af.textContent = ok ? '' : '✗';
            if (!ok) canAfford = false;
        } else {
            el.style.color = '';
            af.textContent = '';
        }
    });
    document.getElementById('total-wt').textContent = maxWt || '0';
    document.getElementById('total-score').textContent = totalScore > 0 ? totalScore.toLocaleString('de') : '0';
    document.getElementById('build-btn').disabled = !hasAny || !canAfford;
}
updateTotals();
</script>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
