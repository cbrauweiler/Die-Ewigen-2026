<?php
$pageTitle = 'Verteidigung';
require ROOT . '/src/Views/game/partials/layout_start.php';
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<?php if (!$hasVerteidigungszentrum): ?>
<div class="card">
    <div class="alert alert-info">
        Du benötigst das <strong>Verteidigungszentrum</strong> um Verteidigungsanlagen zu bauen.
    </div>
</div>
<?php else: ?>

<!-- Bauwarteschlange -->
<?php if (!empty($buildQueue)): ?>
<div class="card" style="margin-bottom:1rem; padding:0.75rem 1rem;">
    <div style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.08em; margin-bottom:0.4rem;">Im Bau</div>
    <?php foreach (\DieEwigen\Core\BuildQueue::grouped($buildQueue) as $q):
        $name = $tt->name('defenses', $q['item_type']) ?: $q['item_type'];
        $pct  = $q['ticks_total'] > 0 ? round((1 - $q['ticks_remaining']/$q['ticks_total'])*100) : 0;
    ?>
    <?php $qDef2 = $tt->get('defenses', $q['item_type']); $qScore2 = ($qDef2['score'] ?? 0) * (int)$q['quantity']; ?>
    <div style="display:flex; align-items:center; gap:0.5rem; font-size:0.78rem; padding:0.3rem 0; border-bottom:1px solid rgba(30,45,80,0.3);">
        <span class="queue-type-badge" style="min-width:72px; text-align:center;">Verteidigung</span>
        <span style="flex:1; color:var(--text-dim);"><?= htmlspecialchars($name) ?> ×<?= number_format($q['quantity']) ?></span>
        <?php if ($qScore2 > 0): ?><span style="font-size:0.68rem; color:var(--gold); white-space:nowrap;">+<?= number_format($qScore2) ?> Pkt</span><?php endif; ?>
        <div class="progress-bar-wrap" style="width:70px; margin:0; flex-shrink:0;"><div class="progress-bar-fill" style="width:<?= $pct ?>%;"></div></div>
        <span style="color:var(--gold); font-weight:600; min-width:42px; text-align:right;"><?= $q['ticks_remaining'] ?> WT</span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Verteidigungstabelle -->
<form method="POST" action="<?= url('/game/'.$slug.'/defense/build') ?>">
<div class="card" style="padding:0; overflow:hidden; margin-bottom:1rem;">
<div class="table-wrap">
<table style="width:100%;">
    <thead>
        <tr>
            <th style="text-align:left; min-width:160px;">Anlage</th>
            <th style="text-align:right; color:#4a9eff;" title="Multiplex">M</th>
            <th style="text-align:right; color:#2ecc71;" title="Dyharra">D</th>
            <th style="text-align:right; color:#e67e22;" title="Iradium">I</th>
            <th style="text-align:right; color:#8e44ad;" title="Eternium">E</th>
            <th style="text-align:right; color:var(--gold);" title="Tronic">T</th>
            <th style="text-align:center;" title="Bauzeit">WT</th>
            <th style="text-align:center; color:var(--gold);">Pkt/St.</th>
            <th style="text-align:center; min-width:60px;">Bestand</th>
            <th style="text-align:center; min-width:80px;">Anzahl</th>
        </tr>
    </thead>
    <tbody>
    <?php
    $resKeys   = ['multiplex','dyharra','iradium','eternium','tronic'];
    $resColors = ['multiplex'=>'#4a9eff','dyharra'=>'#2ecc71','iradium'=>'#e67e22','eternium'=>'#8e44ad','tronic'=>'var(--gold)'];
    $rowIdx = 0;
    foreach ($defenseDefs as $key => $def):
        $metReqs = $tt->requirementsMet('defenses', $key, $buildings, $research);
        $missing = $metReqs ? [] : $tt->missingRequirements('defenses', $key, $buildings, $research);
        $cost    = $def['cost'];
        $ticks   = $tt->buildTicks('defenses', $key, $serverCfg, $buildings, $research);
        $count   = (int)($defenseCounts[$key] ?? 0);
        $bg      = $rowIdx++ % 2 === 0 ? '' : 'background:rgba(255,255,255,0.02);';
    ?>
    <tr style="<?= $bg ?><?= !$metReqs ? 'opacity:0.5;' : '' ?>"
        data-key="<?= $key ?>"
        data-cost="<?= htmlspecialchars(json_encode($cost)) ?>"
        data-ticks="<?= $ticks ?>">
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
        <td style="text-align:center; font-size:0.78rem; color:var(--gold);">
            <?= $def['score'] > 0 ? number_format($def['score']) : '—' ?>
        </td>
        <td class="stock-cell <?= $count > 0 ? '' : 'is-zero' ?>"><?= number_format($count) ?></td>
        <td style="text-align:center; padding:0.3rem 0.5rem;">
            <?php if ($metReqs): ?>
            <input type="number" name="qty[<?= $key ?>]" value="0" min="0" max="999999"
                   class="qty-input"
                   style="width:70px; text-align:center; padding:0.2rem 0.3rem; font-size:0.82rem;"
                   data-score="<?= $def['score'] ?>"
                   oninput="updateTotals()" onfocus="this.select()">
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

<!-- Gesamtkosten -->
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

function updateTotals() {
    const totals = { multiplex:0, dyharra:0, iradium:0, eternium:0, tronic:0 };
    let maxWt = 0, hasAny = false, totalScore = 0;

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
    });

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
