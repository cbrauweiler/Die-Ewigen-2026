<?php
$pageTitle = 'Forschung';
require ROOT . '/src/Views/game/partials/layout_start.php';

$techtree    = new \DieEwigen\Models\Techtree($player['race']);
$allDefs     = $techtree->all('research');
$hideBlocked = (bool)($player['option_hide_blocked'] ?? false);
$hideBuilt   = (bool)($player['option_hide_built']   ?? false);
$activeQueue = array_filter($queue, fn($q) => $q['type'] === 'research');

// Kategorien aus DB laden (sortierbar im Admin)
$categories = $techtree->categories('research');
// Fallback auf Rohschlüssel falls keine DB-Kategorien vorhanden
if (empty($categories)) {
    $categories = [];
    foreach ($techtree->all('research') as $d) {
        $k = $d['category'];
        if (!isset($categories[$k])) $categories[$k] = ['label' => ucfirst($k), 'color' => 'var(--text-dim)'];
    }
}
?>

<?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if (!empty($success)): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<?php if (!isset($buildings['forschungszentrum'])): ?>
<div class="card"><div class="alert alert-info">Du benötigst zuerst das <strong><?= htmlspecialchars($techtree->name('buildings', 'forschungszentrum')) ?></strong> um Forschungen zu betreiben.</div></div>
<?php else: ?>

<?php if (!empty($activeQueue)): ?>
<div class="card" style="margin-bottom:1rem; padding:0.75rem 1rem;">
    <div style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.08em; margin-bottom:0.4rem;">In Forschung</div>
    <div style="display:flex; flex-direction:column; gap:0.25rem;">
        <?php foreach (\DieEwigen\Core\BuildQueue::grouped($activeQueue) as $q):
            $qDef3 = $techtree->get('research', $q['item_type']);
            $qScore3 = $qDef3['score'] ?? 0;
            $qPct3 = $q['ticks_total'] > 0 ? round((1-$q['ticks_remaining']/$q['ticks_total'])*100) : 0;
        ?>
        <div style="display:flex; align-items:center; gap:0.5rem; font-size:0.78rem; padding:0.25rem 0; border-bottom:1px solid rgba(30,45,80,0.2);">
            <span class="queue-type-badge" style="min-width:72px; text-align:center;">Forschung</span>
            <span style="flex:1; color:var(--text-dim);"><?= htmlspecialchars($techtree->name('research', $q['item_type'])) ?></span>
            <?php if ($qScore3 > 0): ?><span style="font-size:0.68rem; color:var(--gold); white-space:nowrap;">+<?= number_format($qScore3) ?> Pkt</span><?php endif; ?>
            <div class="progress-bar-wrap" style="width:70px; margin:0; flex-shrink:0;"><div class="progress-bar-fill" style="width:<?= $qPct3 ?>%;"></div></div>
            <span style="color:var(--gold); font-weight:600; flex-shrink:0; min-width:42px; text-align:right;"><?= $q['ticks_remaining'] ?> WT</span>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php foreach ($categories as $catKey => $cat): ?>
<?php $catDefs = array_filter($allDefs, fn($d) => $d['category'] === $catKey); ?>
<?php if (empty($catDefs)) continue; ?>

<div style="margin-bottom:1.5rem;">
    <div class="section-title" style="color:<?= htmlspecialchars($cat['color']) ?>; margin-bottom:0.75rem;"><?= htmlspecialchars($cat['label']) ?></div>
    <div class="item-grid">
        <?php foreach ($catDefs as $key => $def):
            $isBuilt  = $techtree->isBuilt('research', $key, $buildings, $research);
            $metReqs  = $techtree->requirementsMet('research', $key, $buildings, $research);
            $missing  = $metReqs ? [] : $techtree->missingRequirements('research', $key, $buildings, $research);
            $cost     = $techtree->cost('research', $key, 0, $serverCfg);
            $ticks    = $techtree->buildTicks('research', $key, $serverCfg, $buildings, $research);
            $inQueue  = false;
            foreach ($activeQueue as $q) { if ($q['item_type'] === $key) { $inQueue = true; break; } }

            if ($hideBlocked && !$metReqs && !$isBuilt) continue;
            if ($hideBuilt   && $isBuilt) continue;

            $canAfford = true;
            foreach ($cost as $res => $amount) {
                if (($resources[$res] ?? 0) < $amount) { $canAfford = false; break; }
            }
        ?>
        <div class="item-card <?= (!$metReqs && !$isBuilt) ? 'locked' : '' ?> <?= $isBuilt ? 'built' : '' ?>">
            <div class="item-card-header">
                <div class="item-name"><?= htmlspecialchars($def['name']) ?></div>
                <?php if ($isBuilt): ?>
                    <span class="item-built-badge">✓</span>
                <?php elseif (!$metReqs): ?>
                    <span style="font-size:0.75rem; color:var(--red);">🔒</span>
                <?php endif; ?>
            </div>

            <div class="item-desc"><?= htmlspecialchars($def['description']) ?></div>
            <?php if ($def['score'] > 0): ?>
            <div style="font-size:0.68rem; color:var(--gold); margin-top:0.2rem;">
                ◆ <?= number_format($def['score']) ?> Punkte bei Fertigstellung
            </div>
            <?php endif; ?>

            <?php if (!empty($missing)): ?>
            <div class="item-req unmet">
                <div style="font-size:0.68rem; color:var(--text-muted); margin-bottom:0.2rem;">Benötigt:</div>
                <?php foreach ($missing as $m): ?>
                <div style="font-size:0.7rem;">• <?= htmlspecialchars($m['name']) ?></div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if (!$isBuilt && $metReqs): ?>
            <div class="item-costs">
                <?php foreach ($cost as $res => $amount): ?>
                <span class="cost-chip <?= ($resources[$res] ?? 0) >= $amount ? 'can-afford' : 'cant-afford' ?>">
                    <?= number_format($amount) ?> <?= ucfirst($res) ?>
                </span>
                <?php endforeach; ?>
                <span class="cost-chip" style="color:var(--neon-green); border-color:#1a5a1a;"><?= $ticks ?> WT</span>
            </div>
            <?php if ($inQueue): ?>
                <div style="font-size:0.72rem; color:var(--neon-green); margin-top:0.4rem;">⏳ In Forschung…</div>
            <?php elseif ($canAfford && isset($buildings['forschungszentrum'])): ?>
                <form method="POST" action="<?= url('/game/'.$slug.'/research/start') ?>">
                    <input type="hidden" name="key" value="<?= $key ?>">
                    <button type="submit" class="btn btn-primary btn-sm" style="margin-top:0.5rem;">Forschen →</button>
                </form>
            <?php else: ?>
                <button class="btn btn-outline btn-sm btn-disabled" style="margin-top:0.5rem;" disabled><?= !isset($buildings['forschungszentrum']) ? 'Forschungszentrum fehlt' : 'Zu wenig Ressourcen' ?></button>
            <?php endif; ?>
            <?php elseif ($isBuilt): ?>
                <div style="font-size:0.72rem; color:var(--neon-green); margin-top:0.4rem;">✓ Erforscht</div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>

<?php endif; // forschungszentrum ?>
<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
