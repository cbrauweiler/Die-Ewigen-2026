<?php
$pageTitle = 'Geheimdienst';
require ROOT . '/src/Views/game/partials/layout_start.php';

use DieEwigen\Core\Intel;

$fmt      = fn($n) => number_format((int)$n, 0, ',', '.');
$allRaces = require ROOT . '/config/races.php';
[$preSec, $preSys] = array_pad(array_map('intval', explode(':', $targetCoord)), 2, 0);
$canProbe = $hasGeheimdienst && empty($probeMissing);
$canAgent = $hasGeheimdienst && empty($agentMissing);
$resLabel = ['multiplex' => 'Multiplex', 'dyharra' => 'Dyharra', 'iradium' => 'Iradium', 'eternium' => 'Eternium', 'tronic' => 'Tronic'];
$logLabel = fn(string $k) => $k === 'probe' ? 'Sonde' : (Intel::MISSIONS[$k]['label'] ?? ucfirst($k));
$myMods   = Intel::RACE_MOD[$player['race']] ?? [];
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<?php if (!$hasGeheimdienst): ?>
<div class="card">
    <div class="alert alert-info">Du benötigst das Gebäude <strong>Geheimdienst</strong>, um Sonden zu bauen und Agenten auszubilden.</div>
</div>
<?php else: ?>

<!-- Kopf: Bestände -->
<div class="card mission-head">
    <div><span class="mh-lbl">Sonden</span><span class="mh-val"><?= $fmt($probes) ?></span></div>
    <div title="Agenten auf Missionen stehen erst nach ihrer Rückkehr wieder bereit"><span class="mh-lbl">Agenten verfügbar</span><span class="mh-val" style="color:#c77dff;"><?= $fmt($agents) ?></span></div>
    <?php if ($agentsOnMission > 0): ?>
    <div><span class="mh-lbl">Auf Missionen</span><span class="mh-val" style="color:var(--text-dim);"><?= $fmt($agentsOnMission) ?></span></div>
    <?php endif; ?>
    <div><span class="mh-lbl">Rundenalter</span><span class="mh-val">WT <?= $fmt($wt) ?></span></div>
    <div class="mh-hint">Sonden gehen beim Einsatz verloren. Agenten kehren zurück – nur wenn ein Einsatz entdeckt wird oder bei Sabotage werden einige enttarnt. Deine Agenten verteidigen zugleich gegen fremde Einsätze.</div>
</div>

<?php if ($againstMe): ?>
<div class="card intel-alert">
    <div class="section-title" style="margin-bottom:0.4rem;">🕵 Sabotage gegen dich</div>
    <?php foreach ($againstMe as $kind => $left): ?>
    <div class="intel-sab-row"><span><?= htmlspecialchars(Intel::effectText($kind, $serverCfg)) ?></span><span class="cost-chip cant-afford">noch <?= $fmt($left) ?> WT</span></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="intel-grid">
    <!-- ═══ Sonde ═══ -->
    <div class="card intel-card" id="sonde">
        <div class="intel-card-head"><span class="intel-ico">🔭</span><div class="card-title" style="margin:0;">Sondeneinsatz</div></div>
        <p class="intel-text">Eine Sonde liefert einen Überblick über ein System: Punkte, Schiffe, Türme, Einheiten im Bau, Kollektoren, Rasse und Rohstoffe – mit der Veränderung seit deinem letzten Bericht.</p>
        <?php if (!$canProbe): ?>
            <div class="alert alert-info" style="font-size:0.8rem;">Benötigt: <?= htmlspecialchars(implode(', ', array_column($probeMissing, 'name'))) ?></div>
        <?php elseif ($probes < 1): ?>
            <div class="alert alert-info" style="font-size:0.8rem;">Keine Sonden vorhanden – unten unter „Ausbildung &amp; Bau“ bauen.</div>
        <?php else: ?>
        <form method="POST" action="<?= url('/game/'.$slug.'/intel/probe') ?>" class="intel-form">
            <div class="form-group intel-coord">
                <label>Zielkoordinaten</label>
                <div class="intel-coord-in">
                    <input type="number" name="target_sector" value="<?= $preSec ?: '' ?>" min="1" placeholder="Sektor" required>
                    <span>:</span>
                    <input type="number" name="target_system" value="<?= $preSys ?: '' ?>" min="1" placeholder="System" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Sonde starten</button>
        </form>
        <?php endif; ?>
        <div class="intel-foot">Entdeckung durch die Scanner des Ziels: Weltraumscanner 15 %, Tachyonscanner 30 %, Neutronenscanner 45 %. Das Ziel erfährt nur den Sektor.</div>
    </div>

    <!-- ═══ Agenten ═══ -->
    <div class="card intel-card" id="agent">
        <div class="intel-card-head"><span class="intel-ico">🕵</span><div class="card-title" style="margin:0;">Agenteneinsatz</div></div>
        <?php if (!$canAgent): ?>
            <div class="alert alert-info" style="font-size:0.8rem;">Benötigt: <?= htmlspecialchars(implode(', ', array_column($agentMissing, 'name'))) ?></div>
        <?php elseif ($agents < 1): ?>
            <div class="alert alert-info" style="font-size:0.8rem;">Keine Agenten verfügbar – unten unter „Ausbildung &amp; Bau“ ausbilden<?= $agentsOnMission ? ' oder die Rückkehr von der Mission abwarten' : '' ?>.</div>
        <?php else: ?>
        <form method="POST" action="<?= url('/game/'.$slug.'/intel/agents') ?>" class="intel-form">
            <div class="form-group intel-coord">
                <label>Zielkoordinaten</label>
                <div class="intel-coord-in">
                    <input type="number" name="target_sector" value="<?= $preSec ?: '' ?>" min="1" placeholder="Sektor" required>
                    <span>:</span>
                    <input type="number" name="target_system" value="<?= $preSys ?: '' ?>" min="1" placeholder="System" required>
                </div>
            </div>
            <div class="form-group" style="width:110px;">
                <label>Agenten</label>
                <input type="number" name="agent_count" value="<?= max(1, min($agents, $lastCount ?: $agents)) ?>" min="1" max="<?= $agents ?>">
            </div>
            <div class="form-group" style="flex:1 1 200px;">
                <label>Einsatzziel</label>
                <select name="mission" id="intel-mission" onchange="intelMissionInfo(this.value)">
                    <optgroup label="Spionage">
                    <?php foreach (Intel::MISSIONS as $k => $m): if (!empty($m['sabotage'])) continue; ?>
                        <option value="<?= $k ?>" <?= $lastMission === $k ? 'selected' : '' ?>><?= $m['icon'] ?> <?= htmlspecialchars($m['label']) ?></option>
                    <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="Sabotage">
                    <?php foreach (Intel::MISSIONS as $k => $m): if (empty($m['sabotage'])) continue; ?>
                        <option value="<?= $k ?>" <?= $lastMission === $k ? 'selected' : '' ?>><?= $m['icon'] ?> <?= htmlspecialchars($m['label']) ?></option>
                    <?php endforeach; ?>
                    </optgroup>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Einsatz starten</button>
        </form>
        <div class="intel-info" id="intel-mission-info"></div>
        <?php endif; ?>
        <div class="intel-foot">
            Erfolgschance = deine Agenten ÷ Agenten des Ziels × (100 + Rassenmodifikator) %, höchstens <?= (int)($serverCfg['intel_success_cap'] ?? 98) ?> %.
            Benötigt auf beiden Seiten: gleicher Sektor → Planetare Börse, sonst Weltraumhandelsgilde.
            <?php if ($myMods): ?><br>Dein Rassenmodifikator:
                <?php foreach ($myMods as $r => $mod): ?><span class="intel-mod <?= $mod > 0 ? 'pos' : ($mod < 0 ? 'neg' : '') ?>"><?= htmlspecialchars($allRaces[$r]['name'] ?? $r) ?> <?= $mod > 0 ? '+' : '' ?><?= $mod ?></span><?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ═══ Ausbildung & Bau ═══ -->
<div class="section-title" style="margin:1.25rem 0 0.75rem;">Ausbildung &amp; Bau</div>
<div class="item-grid">
<?php foreach ([['probe', $probeDef, $probeMissing, $probes, 'Bauen'], ['agent', $agentDef, $agentMissing, $agents, 'Ausbilden']] as [$type, $def, $missing, $have, $verb]):
    $cost = array_filter(array_map('intval', $def['cost'] ?? [])); ?>
    <div class="item-card">
        <div class="item-card-header">
            <div class="item-name"><?= $type === 'probe' ? '🔭' : '🕵' ?> <?= htmlspecialchars($def['name'] ?? ($type === 'probe' ? 'Sonde' : 'Agent')) ?></div>
            <span class="text-muted text-sm">Vorhanden: <strong style="color:var(--text);"><?= $fmt($have) ?></strong></span>
        </div>
        <div class="item-desc"><?= htmlspecialchars($def['description'] ?? '') ?></div>
        <div class="item-costs">
            <?php foreach ($cost as $r => $v): ?>
            <span class="cost-chip <?= (float)($resources[$r] ?? 0) >= $v ? 'can-afford' : 'cant-afford' ?>"><?= $fmt($v) ?> <?= $resLabel[$r] ?? $r ?></span>
            <?php endforeach; ?>
            <span class="cost-chip"><?= (int)($def['build_ticks'] ?? 1) ?> WT</span>
        </div>
        <?php if ($missing): ?>
            <div class="text-muted text-sm" style="margin-top:0.6rem;">Benötigt: <?= htmlspecialchars(implode(', ', array_column($missing, 'name'))) ?></div>
        <?php else: ?>
        <form method="POST" action="<?= url('/game/'.$slug.'/intel/build') ?>" class="intel-build">
            <input type="hidden" name="type" value="<?= $type ?>">
            <input type="number" name="quantity" value="1" min="1" max="999999">
            <button type="submit" class="btn btn-outline btn-sm"><?= $verb ?></button>
        </form>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>
<?php if ($buildQueue): ?>
<div class="card" style="margin-top:0.75rem; padding:0.6rem 1rem;">
    <div class="mission-sub" style="font-size:0.64rem; text-transform:uppercase; letter-spacing:0.08em; color:var(--text-muted);">Aktive Produktion</div>
    <?php foreach ($buildQueue as $q): $pct = $q['ticks_total'] > 0 ? round((1 - $q['ticks_remaining'] / $q['ticks_total']) * 100) : 0; ?>
    <div class="mission-run">
        <div class="mr-name"><?= $q['type'] === 'probe' ? '🔭 Sonden' : '🕵 Agenten' ?></div>
        <div class="mr-detail"><span><?= $fmt($q['quantity']) ?> Stück</span></div>
        <div class="progress-bar-wrap" style="width:90px; margin:0; flex-shrink:0;"><div class="progress-bar-fill" style="width:<?= $pct ?>%;"></div></div>
        <span class="mr-eta"><?= (int)$q['ticks_remaining'] ?> WT</span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ═══ Letzte Einsätze ═══ -->
<div class="section-title" style="margin:1.25rem 0 0.75rem;">Letzte Einsätze</div>
<div class="card" style="padding:0.5rem 1rem;">
<?php if (!$recentTargets): ?>
    <div class="text-muted text-sm" style="padding:0.5rem 0;">Noch keine Einsätze.</div>
<?php endif; ?>
<?php foreach ($recentTargets as $t): $c = $t['sector'] . ':' . $t['system']; $st = (int)($targetStatus[$t['id']] ?? 0); ?>
    <div class="intel-target">
        <div class="intel-target-head">
            <span class="coord-badge"><?= $c ?></span>
            <a href="<?= url('/game/'.$slug.'/intel/target/'.$t['id']) ?>" class="intel-target-name"><?= htmlspecialchars($t['name'] ?: '—') ?></a>
            <span class="intel-status s<?= $st ?>"><?= Intel::STATUS[$st] ?></span>
            <span class="intel-target-actions">
                <a href="#sonde" class="btn btn-ghost btn-sm" onclick="intelSetTarget(<?= $t['sector'] ?>, <?= $t['system'] ?>, 'sonde', event)">Sondenziel</a>
                <a href="#agent" class="btn btn-ghost btn-sm" onclick="intelSetTarget(<?= $t['sector'] ?>, <?= $t['system'] ?>, 'agent', event)">Infiltration vorbereiten</a>
                <a href="<?= url('/game/'.$slug.'/intel/target/'.$t['id']) ?>" class="btn btn-outline btn-sm">Dossier</a>
            </span>
        </div>
        <div class="intel-log">
            <?php foreach ($t['entries'] as $e): ?>
            <span class="intel-log-item <?= $e['success'] ? 'ok' : 'fail' ?>" title="<?= date('d.m.Y H:i', strtotime($e['executed_at'])) ?>">
                <?= htmlspecialchars($logLabel($e['mission'])) ?><?php if ((int)$e['agents_sent'] > 0): ?> · <?= $fmt($e['agents_sent']) ?> Ag.<?php endif; ?>
                <?= $e['success'] ? '✓' : '✗' ?><?php if ((int)$e['agents_lost'] > 0): ?> −<?= $fmt($e['agents_lost']) ?><?php endif; ?>
            </span>
            <?php endforeach; ?>
        </div>
    </div>
<?php endforeach; ?>
</div>

<script>
const INTEL_INFO = <?= json_encode($missionInfo, JSON_UNESCAPED_UNICODE) ?>;
function intelMissionInfo(key) {
    const el = document.getElementById('intel-mission-info');
    const i = INTEL_INFO[key];
    if (!el || !i) return;
    let h = '<div>' + i.desc + '</div><div class="intel-info-facts">'
          + '<span>Verluste bei Misserfolg <b>' + i.fail + '</b></span>'
          + '<span>bei Erfolg <b>' + i.win + '</b></span>';
    if (i.effect) {
        h += '<span>Wirkung <b>' + i.effect + '</b></span><span>Dauer <b>' + i.duration + ' WT</b></span>'
           + '<span>gegen dasselbe Ziel alle <b>' + i.cooldown + ' WT</b></span>';
    }
    el.innerHTML = h + '</div>';
}
function intelSetTarget(sec, sys, anchor, ev) {
    if (ev) ev.preventDefault();
    const box = document.getElementById(anchor);
    if (!box) return;
    box.querySelectorAll('input[name="target_sector"]').forEach(i => i.value = sec);
    box.querySelectorAll('input[name="target_system"]').forEach(i => i.value = sys);
    box.scrollIntoView({behavior: 'smooth', block: 'center'});
}
const sel = document.getElementById('intel-mission');
if (sel) intelMissionInfo(sel.value);
<?php if ($action === 'agent' || $action === 'probe'): ?>
document.getElementById('<?= $action === 'agent' ? 'agent' : 'sonde' ?>')?.scrollIntoView({block: 'center'});
<?php endif; ?>
</script>

<?php endif; // hasGeheimdienst ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
