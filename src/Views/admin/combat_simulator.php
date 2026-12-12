<?php
$pageTitle = 'Kampfsimulator';
require ROOT . '/src/Views/partials/header.php';

$portalDb = \DieEwigen\Core\Database::portal();
$servers  = $portalDb->fetchAll("SELECT slug, name FROM servers ORDER BY name");
$slug     = $_POST['slug'] ?? $_GET['slug'] ?? ($servers[0]['slug'] ?? '');
// Werte: Vorlage des Servers (0) oder eine bestimmte Vorlage (Admin → Schiffe & Verteidigung)
$tplList  = \DieEwigen\Core\UnitTemplates::all($portalDb);
$tplSel   = (int)($_POST['tpl'] ?? $_GET['tpl'] ?? 0);
$simSrvId = (int)$portalDb->fetchValue("SELECT id FROM servers WHERE slug = ?", [$slug]);
$simTpl   = $tplSel ? \DieEwigen\Core\UnitTemplates::get($portalDb, $tplSel)
                    : \DieEwigen\Core\UnitTemplates::get($portalDb, $simSrvId ? \DieEwigen\Core\UnitTemplates::idForServer($portalDb, $simSrvId) : 0);

$RACES = [
    'eternal' => ['label' => 'Ewiger',    'color' => '#4a9eff'],
    'ishtar'  => ['label' => 'Ishtar',    'color' => '#8899aa'],
    'ktharr'  => ['label' => "K'Tharr",  'color' => '#e05252'],
    'ztahara' => ['label' => "Z'tah-ara", 'color' => '#4caf50'],
];
$RACE_ORDER = ['eternal','ishtar','ktharr','ztahara'];

$shipDefs = []; $towerDefs = []; $techtree = [];

if ($slug) {
    $items = $portalDb->fetchAll(
        "SELECT * FROM techtree_items WHERE category IN ('ships','defenses') AND active=1 ORDER BY sort_order ASC"
    );
    if ($simTpl) $items = \DieEwigen\Core\UnitTemplates::apply($items, $simTpl);
    foreach ($items as $it) {
        $stats     = json_decode($it['stats']      ?? '{}', true) ?: [];
        $raceStats = json_decode($it['race_stats'] ?? '{}', true) ?: [];
        $raceNames = json_decode($it['race_names'] ?? '{}', true) ?: [];
        $baseCost  = json_decode($it['base_cost']  ?? '{}', true) ?: [];
        $raceCosts = json_decode($it['race_costs'] ?? '{}', true) ?: [];
        // Score wird pro Rasse aus den Baukosten berechnet — siehe race_stats[race]['score'].
        // Der "Default"-Score (z.B. wenn keine Rasse fest steht) ist der höchste Rassen-Score.
        $perRaceScore = [];
        foreach (['eternal','ishtar','ktharr','ztahara'] as $race) {
            $cost = !empty($raceCosts[$race]) && is_array($raceCosts[$race])
                    ? array_merge($baseCost, $raceCosts[$race])
                    : $baseCost;
            $perRaceScore[$race] = \DieEwigen\Models\Techtree::calcScore($cost);
            $raceStats[$race]['score'] = $perRaceScore[$race];
        }
        $def = ['key'=>$it['key'],'name'=>$it['general_name'],'category'=>$it['category'],
                'score'=>max($perRaceScore ?: [0]),'stats'=>$stats,'race_stats'=>$raceStats,
                'race_names'=>$raceNames];
        $techtree[$it['key']] = $def;
        if ($it['category']==='ships')    $shipDefs[$it['key']]  = $def;
        if ($it['category']==='defenses') $towerDefs[$it['key']] = $def;
    }
}

function raceName(array $def, string $race): string {
    return $def['race_names'][$race] ?? $def['name'];
}

$result = null; $postData = [];

if ($_SERVER['REQUEST_METHOD']==='POST' && $slug) {
    $defaults = require ROOT . '/config/server_defaults.php';
    $cfgRows  = $portalDb->fetchAll(
        "SELECT config_key,config_value FROM server_config WHERE server_id=(SELECT id FROM servers WHERE slug=?)",[$slug]
    );
    $cfg = $defaults;
    foreach ($cfgRows as $r) $cfg[$r['config_key']] = $r['config_value'];
    if (isset(\DieEwigen\Core\CombatEngine::FIRE_MODES[$_POST['fire_mode'] ?? ''])) $cfg['combat_fire_mode'] = $_POST['fire_mode'];
    $cfg = \DieEwigen\Core\UnitTemplates::combatConfig($cfg, null, $simTpl ?? ['data' => []]);
    $targetCollectors = max(0, (int)($_POST['target_collectors'] ?? 0));
    $simBuildings = [];
    if (!empty($_POST['ps']))    $simBuildings[] = ['building_type' => 'planetarer_schild', 'level' => 1];
    if (!empty($_POST['psext'])) $simBuildings[] = ['building_type' => 'planetare_schilderweiterung', 'level' => 1];

    $attackerGroups = json_decode($_POST['attackers_json'] ?? '[]', true) ?: [];
    $defenderGroups = json_decode($_POST['defenders_json'] ?? '[]', true) ?: [];
    $defTowers      = array_filter(array_map('intval', json_decode($_POST['towers_json']??'{}',true)?: []), fn($v)=>$v>0);

    // Engine-Angreifer aufbauen
    $attackers = [];
    foreach ($attackerGroups as $grp) {
        $fleet = array_filter(array_map('intval', $grp['fleet']??[]), fn($v)=>$v>0);
        if (empty($fleet)) continue;
        $race = $grp['race'] ?? 'eternal';
        $attackers[] = [
            'fleet'         => $fleet,
            'player'        => ['id'=>0,'race'=>$race],
            'commander_att' => (int)($grp['cmd']??0),
            'commander_def' => 0,
            '_race'         => $race,
            '_label'        => $grp['label'] ?: ($RACES[$race]['label']??$race),
        ];
    }

    // Verteidiger aggregieren
    $defFleet = []; $defRaceBreakdown = [];
    foreach ($defenderGroups as $grp) {
        $fleet = array_filter(array_map('intval', $grp['fleet']??[]), fn($v)=>$v>0);
        if (empty($fleet)) continue;
        $race = $grp['race'] ?? 'eternal';
        foreach ($fleet as $ship => $qty) $defFleet[$ship] = ($defFleet[$ship]??0) + $qty;
        $defRaceBreakdown[] = ['race'=>$race,'fleet'=>$fleet,'cmd'=>(int)($grp['cmd']??0),
                               'label'=>$grp['label']?:($RACES[$race]['label']??$race)];
    }
    $defCmdMax = !empty($defenderGroups) ? max(array_map(fn($g)=>(int)($g['cmd']??0), $defenderGroups)) : 0;

    // Techtree direkt weitergeben – Engine macht buildRaceTT() pro Gruppe intern

    if (empty($attackers)) {
        $result = ['error'=>'Keine Angreifer definiert.'];
    } else {
        $defArr = [
            'fleet'         => $defFleet,
            'towers'        => $defTowers,
            'player'        => ['id'=>0, 'race' => ($defRaceBreakdown[0]['race'] ?? 'eternal')],
            'commander_def' => $defCmdMax,
            'buildings'     => $simBuildings,
            'groups'        => $defRaceBreakdown, // für rassenspezifische Verlustberechnung
        ];
        $raw = \DieEwigen\Core\CombatEngine::resolve($attackers, $defArr, $cfg, $techtree);

        $fpSum = fn(array $fleet) => array_sum(array_map(
            fn($k,$v) => ($techtree[$k]['score']??0)*$v,
            array_keys($fleet), $fleet
        ));

        $attRes = [];
        foreach ($raw['per_attacker'] as $i => $pa) {
            $grp = $attackers[$i] ?? [];
            $fpT = $fpSum($grp['fleet']??[]);
            $fpL = $fpSum($pa['losses']??[]);
            $attRes[] = ['race'=>$grp['_race']??'eternal','label'=>$grp['_label']??'Angreifer',
                         'fleet'=>$grp['fleet']??[],'losses'=>$pa['losses']??[],
                         'survived'=>$pa['survivors']??[],
                         'fp_total'=>$fpT,'fp_lost'=>$fpL,
                         'fp_pct'=>$fpT>0?round($fpL/$fpT*100,1):0];
        }

        $defRes = [];
        foreach ($defRaceBreakdown as $gi => $grp) {
            $losses   = $raw['per_defender'][$gi]['losses']    ?? [];
            $survived = $raw['per_defender'][$gi]['survivors'] ?? [];
            $fpT=$fpSum($grp['fleet']); $fpL=$fpSum($losses);
            $defRes[] = ['race'=>$grp['race'],'label'=>$grp['label'],'fleet'=>$grp['fleet'],
                         'losses'=>$losses,'survived'=>$survived,
                         'fp_total'=>$fpT,'fp_lost'=>$fpL,
                         'fp_pct'=>$fpT>0?round($fpL/$fpT*100,1):0];
        }

        $tLoss = $raw['defender']['tower_losses']    ?? [];
        $tSurv = $raw['defender']['tower_survivors'] ?? [];

        // Transmitter-Kollektor-Steal berechnen
        $transmitterSteal = null;
        if ($raw['outcome'] === 'attacker_wins' && $targetCollectors > 0) {
            $txSurvived = 0;
            foreach ($raw['per_attacker'] as $pa) {
                $txSurvived += (int)($pa['survivors']['transmitterschiff'] ?? 0);
            }
            if ($txSurvived > 0) {
                $stealPct  = (float)($cfg['collector_steal_pct'] ?? 15);
                $maxSteal  = (int)floor($targetCollectors * $stealPct / 100);
                $stolen    = min($maxSteal, $txSurvived);
                $transmitterSteal = [
                    'tx_survived'   => $txSurvived,
                    'target_cols'   => $targetCollectors,
                    'steal_pct'     => $stealPct,
                    'max_steal'     => $maxSteal,
                    'stolen'        => $stolen,
                    'tx_consumed'   => $stolen,
                    'remaining'     => $targetCollectors - $stolen,
                ];
            }
        }

        $result = ['outcome'=>$raw['outcome'],'raw'=>$raw,
                   'attacker_results'=>$attRes,'defender_results'=>$defRes,
                   'tower_fleet'=>$defTowers,'tower_losses'=>$tLoss,'tower_survived'=>$tSurv,
                   'transmitter_steal'=>$transmitterSteal];
    }
    $postData = ['attackers'=>$attackerGroups,'defenders'=>$defenderGroups,'towers'=>(object)$defTowers,'slug'=>$slug,'target_collectors'=>$targetCollectors];
}
?>
<style>
.sim-race-badge{display:inline-block;padding:.1rem .4rem;border-radius:3px;font-size:.68rem;font-weight:700;letter-spacing:.04em}
.fleet-group{background:var(--bg-mid);border:1px solid var(--border);border-left:3px solid #4a9eff;border-radius:6px;padding:.75rem;margin-bottom:.6rem;position:relative}
.fleet-group-header{display:flex;align-items:center;gap:.5rem;margin-bottom:.6rem;padding-bottom:.5rem;border-bottom:1px solid var(--border)}
.fleet-ship-row{display:grid;grid-template-columns:1fr 80px 42px 42px 42px;gap:.25rem .4rem;align-items:center;font-size:.78rem;padding:.15rem 0;border-bottom:1px solid rgba(255,255,255,.04)}
.fleet-ship-row:last-child{border-bottom:none}
.sim-in{background:var(--bg-deep);border:1px solid var(--border);color:var(--text);padding:.2rem .4rem;border-radius:3px;font-size:.78rem;text-align:right;font-family:inherit;width:100%}
.sim-in:focus{outline:none;border-color:var(--accent)}
.btn-rm{position:absolute;top:.4rem;right:.4rem;background:none;border:none;color:var(--text-muted);cursor:pointer;font-size:1rem;padding:.1rem .3rem}
.btn-rm:hover{color:var(--red)}
.rg{border:1px solid var(--border);border-radius:5px;margin-bottom:.5rem;overflow:hidden}
.rg-h{display:flex;align-items:center;gap:.5rem;padding:.4rem .75rem;font-size:.78rem;font-weight:600;background:var(--bg-mid)}
.rt{width:100%;font-size:.78rem;border-collapse:collapse}
.rt th{padding:.25rem .5rem;background:var(--bg-deep);color:var(--text-muted);font-size:.7rem;text-align:right;border-bottom:1px solid var(--border)}
.rt th:first-child{text-align:left}
.rt td{padding:.25rem .5rem;text-align:right;border-bottom:1px solid rgba(255,255,255,.04)}
.rt td:first-child{text-align:left;color:var(--text)}
.rt tfoot td{background:var(--bg-mid);font-weight:700;border-top:1px solid var(--border)}
.cl{color:var(--red)}.cs{color:var(--neon-green)}.cm{color:var(--text-muted)}
</style>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.25rem;">
    <h2 style="margin:0;">⚔ Kampfsimulator</h2>
    <form method="GET">
        <select name="slug" onchange="this.form.submit()" style="min-width:180px;">
            <?php foreach ($servers as $s): ?>
            <option value="<?=$s['slug']?>" <?=$s['slug']===$slug?'selected':''?>><?=htmlspecialchars($s['name'])?></option>
            <?php endforeach; ?>
        </select>
        <select name="tpl" onchange="this.form.submit()" style="min-width:180px;" title="Schiffs- und Verteidigungswerte">
            <option value="0">Werte: Vorlage des Servers<?= $simTpl && !$tplSel ? ' (' . htmlspecialchars($simTpl['name']) . ')' : '' ?></option>
            <?php foreach ($tplList as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= $tplSel === (int)$t['id'] ? 'selected' : '' ?>>Werte: <?= htmlspecialchars($t['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<?php if (!$slug): ?>
<div class="alert alert-info">Bitte zuerst einen Server auswählen.</div>
<?php else: ?>

<form method="POST" action="<?=url('/admin/combat-simulator')?>" id="sf" onsubmit="prepSub()">
<input type="hidden" name="slug" value="<?=htmlspecialchars($slug)?>">
<input type="hidden" name="tpl" value="<?= $tplSel ?>">
<input type="hidden" name="attackers_json" id="aj">
<input type="hidden" name="defenders_json" id="dj">
<input type="hidden" name="towers_json"    id="tj">
<input type="hidden" name="target_collectors" id="tcj">

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;margin-bottom:1rem;">

<div>
    <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:.6rem;">
        <div style="font-weight:700;color:var(--red);font-size:.9rem;">⚔ Angreifer</div>
        <button type="button" class="btn btn-sm btn-outline" onclick="addG('att')">+ Gruppe</button>
    </div>
    <div id="att-groups"></div>
</div>

<div>
    <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:.6rem;">
        <div style="font-weight:700;color:var(--neon-green);font-size:.9rem;">🛡 Verteidiger</div>
        <button type="button" class="btn btn-sm btn-outline" onclick="addG('def')">+ Gruppe</button>
    </div>
    <div id="def-groups"></div>

    <div style="margin-top:.75rem;">
        <div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;margin-bottom:.4rem;">Kollektoren (für Transmitter-Simulation)</div>
        <div class="fleet-ship-row">
            <span>Kollektoren des Ziels</span>
            <input class="sim-in" type="number" min="0" id="target-collectors"
                   value="<?= htmlspecialchars((string)($postData['target_collectors'] ?? 0)) ?>">
            <span></span><span></span>
        </div>
    </div>

    <div style="margin-top:.75rem;">
        <div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;margin-bottom:.4rem;">Verteidigungsanlagen</div>
        <?php foreach ($towerDefs as $key => $def): ?>
        <div class="fleet-ship-row">
            <span><?=htmlspecialchars($def['name'])?></span>
            <input class="sim-in tower-input" data-key="<?=$key?>" type="number" min="0" value="0">
            <span style="color:var(--red);text-align:right;"><?=$def['stats']['attack']??0?></span>
            <span style="color:var(--text-dim);text-align:right;"><?=$def['stats']['hp']??0?></span>
        </div>
        <?php endforeach; ?>
        <div style="font-size:.7rem;color:var(--text-muted);margin-top:.3rem;">Turmwerte gelten für die Rasse der ersten Verteidiger-Gruppe (Ziel); angezeigt sind die Basiswerte.</div>
        <label style="display:flex;gap:.4rem;align-items:center;font-size:.78rem;margin-top:.5rem;">
            <input type="checkbox" name="ps" value="1" <?= !empty($_POST['ps']) ? 'checked' : '' ?>> Planetarer Schild (−<?= (int)(($cfg ?? [])['planetary_shield_pct'] ?? 10) ?> % Turmverluste)
        </label>
        <label style="display:flex;gap:.4rem;align-items:center;font-size:.78rem;">
            <input type="checkbox" name="psext" value="1" <?= !empty($_POST['psext']) ? 'checked' : '' ?>> Planetare Schilderweiterung (−<?= (int)(($cfg ?? [])['planetary_shield_ext_pct'] ?? 5) ?> % gegnerische EMP-Wirkung)
        </label>
        <label style="display:flex;gap:.4rem;align-items:center;font-size:.78rem;margin-top:.4rem;">
            Feuerverteilung
            <select name="fire_mode" class="sim-in" style="width:auto;">
                <?php $fmCur = $_POST['fire_mode'] ?? (($cfg ?? [])['combat_fire_mode'] ?? 'chain');
                foreach (\DieEwigen\Core\CombatEngine::FIRE_MODES as $fmK => $fmL): ?>
                <option value="<?= $fmK ?>" <?= $fmCur === $fmK ? 'selected' : '' ?>><?= htmlspecialchars($fmL) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
</div>
</div>

<div style="text-align:center;margin-bottom:1.5rem;">
    <button type="submit" class="btn btn-primary btn-lg">⚔ Kampf simulieren</button>
    <button type="button" class="btn btn-ghost btn-lg" onclick="resetAll()" style="margin-left:.5rem;">↺ Reset</button>
</div>
</form>

<?php if ($result): ?>
<?php if (isset($result['error'])): ?>
<div class="alert alert-error"><?=htmlspecialchars($result['error'])?></div>
<?php else:
    $raw=$result['raw']; $oc=$result['outcome'];
    $ol=match($oc){'attacker_wins'=>['⚔ Angreifer siegt','var(--red)','rgba(220,50,40,.12)'],
                   'mutual_destruction'=>['💀 Gegenseitige Vernichtung','var(--gold)','rgba(240,180,41,.1)'],
                   default=>['🛡 Verteidiger hält stand','var(--neon-green)','rgba(46,204,113,.1)']};
?>
<div style="padding:1rem 1.5rem;border-radius:6px;margin-bottom:1rem;background:<?=$ol[2]?>;border:1px solid <?=$ol[1]?>;text-align:center;font-size:1.2rem;font-weight:700;color:<?=$ol[1]?>;"><?=$ol[0]?></div>

<div style="display:grid;grid-template-columns:1fr 4px 1fr;gap:.5rem;margin-bottom:1rem;font-size:.78rem;align-items:start;">
<!-- Angreifer: 4 Boxen links -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;">
<?php foreach([
    ['Angriffsstärke',number_format($raw['attacker']['aw']),'var(--red)'],
    ['EMP (Lähmkraft)',number_format($raw['attacker']['bw']),'var(--accent)'],
    ['Lebenspunkte',number_format($raw['attacker']['total_hp']),'var(--text)'],
    ['Verlustrate',$raw['attacker']['loss_rate'].'%','var(--red)'],
] as [$l,$v,$c]): ?>
<div style="background:var(--bg-mid);border:1px solid var(--border);border-left:2px solid var(--red);border-radius:4px;padding:.4rem .6rem;">
    <div style="color:var(--text-muted);font-size:.65rem;margin-bottom:.2rem;">⚔ <?=$l?></div>
    <div style="color:<?=$c?>;font-weight:700;"><?=$v?></div>
</div>
<?php endforeach; ?>
</div>
<!-- Trennlinie -->
<div style="background:var(--border);width:1px;min-height:80px;margin:0 .25rem;"></div>
<!-- Verteidiger: 4 Boxen rechts -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;">
<?php foreach([
    ['Angriffsstärke',number_format($raw['defender']['aw']+$raw['defender']['tower_aw']),'var(--neon-green)'],
    ['EMP (Lähmkraft)',number_format($raw['defender']['bw']),'var(--accent)'],
    ['Lebenspunkte',number_format($raw['defender']['total_hp']),'var(--text)'],
    ['Verlustrate',$raw['defender']['loss_rate'].'%'.($raw['defender']['tower_loss_rate']>0?' / T:'.$raw['defender']['tower_loss_rate'].'%':''),'var(--red)'],
] as [$l,$v,$c]): ?>
<div style="background:var(--bg-mid);border:1px solid var(--border);border-left:2px solid var(--neon-green);border-radius:4px;padding:.4rem .6rem;">
    <div style="color:var(--text-muted);font-size:.65rem;margin-bottom:.2rem;">🛡 <?=$l?></div>
    <div style="color:<?=$c?>;font-weight:700;"><?=$v?></div>
</div>
<?php endforeach; ?>
</div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem;">
<div>
<div style="font-weight:700;color:var(--red);font-size:.85rem;margin-bottom:.5rem;">⚔ Angreifer</div>
<?php foreach($result['attacker_results'] as $ar):
    $rc=$RACES[$ar['race']]??['label'=>$ar['race'],'color'=>'#888'];?>
<div class="rg">
    <div class="rg-h">
        <span class="sim-race-badge" style="background:<?=$rc['color']?>22;color:<?=$rc['color']?>;border:1px solid <?=$rc['color']?>44;"><?=htmlspecialchars($rc['label'])?></span>
        <span style="margin-left:auto;color:var(--text-muted);font-size:.72rem;">FP <?=number_format($ar['fp_total'])?> &rarr; <span class="cl">-<?=number_format($ar['fp_lost'])?></span> (<?=$ar['fp_pct']?>%)</span>
    </div>
    <table class="rt"><thead><tr><th>Schiff</th><th>Eingesetzt</th><th class="cl">Gelähmt</th><th class="cl">Zerstört</th><th class="cs">Überlebt</th></tr></thead>
    <tbody>
    <?php $tI=0;$tL=0;$tS=0;$tB=0;$blk=$raw['attacker']['blocked']??[];
    foreach($shipDefs as $key=>$def):
        $in=$ar['fleet'][$key]??0;$lost=$ar['losses'][$key]??0;$surv=$ar['survived'][$key]??0;$b=$blk[$key]??0;
        $tI+=$in;$tL+=$lost;$tS+=$surv;$tB+=$b;?>
    <tr<?=$in<=0?' style="opacity:0.35;"':''?>>
        <td><?=htmlspecialchars(raceName($def,$ar['race']))?></td>
        <td class="<?=$in>0?'':'cm'?>"><?=$in>0?number_format($in):'–'?></td>
        <td class="<?=$b?'cl':'cm'?>"><?=$b?number_format($b):'–'?></td>
        <td class="<?=$lost?'cl':'cm'?>"><?=$lost>0?number_format($lost):'–'?></td>
        <td class="<?=$surv>0?'cs':($in>0?'cm':'cm')?>"><?=$surv>0?number_format($surv):($in>0?'0':'–')?></td></tr>
    <?php endforeach;?>
    </tbody>
    <tfoot><tr><td>Gesamt</td><td><?=number_format($tI)?></td>
        <td class="cl"><?=$tB?number_format($tB):'–'?></td>
        <td class="cl"><?=number_format($tL)?></td>
        <td class="cs"><?=number_format($tS)?></td></tr></tfoot>
    </table>
</div>
<?php endforeach;?>
</div>

<div>
<div style="font-weight:700;color:var(--neon-green);font-size:.85rem;margin-bottom:.5rem;">🛡 Verteidiger</div>
<?php foreach($result['defender_results'] as $dr):
    $rc=$RACES[$dr['race']]??['label'=>$dr['race'],'color'=>'#888'];?>
<div class="rg">
    <div class="rg-h">
        <span class="sim-race-badge" style="background:<?=$rc['color']?>22;color:<?=$rc['color']?>;border:1px solid <?=$rc['color']?>44;"><?=htmlspecialchars($rc['label'])?></span>
        <span style="margin-left:auto;color:var(--text-muted);font-size:.72rem;">FP <?=number_format($dr['fp_total'])?> &rarr; <span class="cl">-<?=number_format($dr['fp_lost'])?></span> (<?=$dr['fp_pct']?>%)</span>
    </div>
    <table class="rt"><thead><tr><th>Schiff</th><th>Eingesetzt</th><th class="cl">Gelähmt</th><th class="cl">Zerstört</th><th class="cs">Überlebt</th></tr></thead>
    <tbody>
    <?php $tI=0;$tL=0;$tS=0;$tB=0;$blk=$raw['defender']['blocked']??[];
    foreach($shipDefs as $key=>$def):
        $in=$dr['fleet'][$key]??0;$lost=$dr['losses'][$key]??0;$surv=$dr['survived'][$key]??0;$b=$blk[$key]??0;
        $tI+=$in;$tL+=$lost;$tS+=$surv;$tB+=$b;?>
    <tr<?=$in<=0?' style="opacity:0.35;"':''?>>
        <td><?=htmlspecialchars(raceName($def,$dr['race']))?></td>
        <td class="<?=$in>0?'':'cm'?>"><?=$in>0?number_format($in):'–'?></td>
        <td class="<?=$b?'cl':'cm'?>"><?=$b?number_format($b):'–'?></td>
        <td class="<?=$lost?'cl':'cm'?>"><?=$lost>0?number_format($lost):'–'?></td>
        <td class="<?=$surv>0?'cs':($in>0?'cm':'cm')?>"><?=$surv>0?number_format($surv):($in>0?'0':'–')?></td></tr>
    <?php endforeach;?>
    </tbody>
    <tfoot><tr><td>Gesamt</td><td><?=number_format($tI)?></td>
        <td class="cl"><?=$tB?number_format($tB):'–'?></td>
        <td class="cl"><?=number_format($tL)?></td>
        <td class="cs"><?=number_format($tS)?></td></tr></tfoot>
    </table>
</div>
<?php endforeach;?>

<?php if(!empty($result['tower_fleet'])):?>
<div class="rg" style="margin-top:.5rem;">
    <div class="rg-h"><span style="color:var(--text-muted);">🏰 Verteidigungsanlagen</span>
        <span style="margin-left:auto;font-size:.72rem;color:var(--text-muted);">Verlustrate: <?=$raw['defender']['tower_loss_rate']?>%<?=$raw['defender']['shield_bonus']>0?' · Planetarer Schild: −'.$raw['defender']['shield_bonus'].' % Turmverluste':''?></span>
    </div>
    <table class="rt"><thead><tr><th>Turm</th><th>Eingesetzt</th><th class="cl">Zerstört</th><th class="cs">Überlebt</th></tr></thead>
    <tbody>
    <?php $tI=0;$tL=0;$tS=0;
    foreach($towerDefs as $key=>$def):
        $in=$result['tower_fleet'][$key]??0;$lost=$result['tower_losses'][$key]??0;$surv=$result['tower_survived'][$key]??0;
        $tI+=$in;$tL+=$lost;$tS+=$surv;?>
    <tr><td><?=htmlspecialchars($def['name'])?></td>
        <td><?=number_format($in)?></td>
        <td class="<?=$lost?'cl':'cm'?>"><?=number_format($lost)?></td>
        <td class="<?=$surv?'cs':'cm'?>"><?=number_format($surv)?></td></tr>
    <?php endforeach;?>
    </tbody>
    <tfoot><tr><td>Gesamt</td><td><?=number_format($tI)?></td><td class="cl"><?=number_format($tL)?></td><td class="cs"><?=number_format($tS)?></td></tr></tfoot>
    </table>
</div>
<?php endif;?>
</div>
</div>

<!-- Wirkungsgrade -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem;">
<?php foreach([['Angreifer',$raw['attacker']['efficiency'],$raw['attacker']['fleet_before']],['Verteidiger',$raw['defender']['efficiency'],$raw['defender']['fleet_before']]] as [$side,$eff,$fleet]):?>
<div>
    <div style="font-size:.7rem;color:var(--text-muted);text-transform:uppercase;margin-bottom:.4rem;"><?=$side?> – Wirkungsgrade</div>
    <?php foreach($eff as $ship=>$e):
        if(($fleet[$ship]??0)<=0)continue;
        $pct=round($e*100);$c=$pct>=95?'var(--neon-green)':($pct>=70?'var(--gold)':'var(--red)');?>
    <div style="display:flex;align-items:center;gap:.4rem;margin-bottom:.2rem;font-size:.75rem;">
        <span style="width:110px;color:var(--text-dim);overflow:hidden;white-space:nowrap;"><?=htmlspecialchars($shipDefs[$ship]['name']??$ship)?></span>
        <div style="flex:1;height:5px;background:var(--border);border-radius:3px;overflow:hidden;">
            <div style="width:<?=$pct?>%;height:100%;background:<?=$c?>;border-radius:3px;"></div>
        </div>
        <span style="width:36px;text-align:right;color:<?=$c?>;font-weight:600;"><?=$pct?>%</span>
    </div>
    <?php endforeach;?>
</div>
<?php endforeach;?>
</div>

<?php $rec=$raw['defender']['recycled']; if(array_sum($rec)>0):?>
<div style="background:var(--bg-mid);border:1px solid var(--border);border-radius:5px;padding:.75rem;margin-bottom:1rem;">
    <div style="font-size:.7rem;color:var(--text-muted);text-transform:uppercase;margin-bottom:.4rem;">♻ Recyclotron-Ertrag</div>
    <div style="display:flex;gap:.75rem;flex-wrap:wrap;">
    <?php foreach(['m'=>'Multiplex','d'=>'Dyharra','i'=>'Iradium','e'=>'Eternium','t'=>'Tronic'] as $k=>$rn):if(($rec[$k]??0)<=0)continue;?>
    <div style="background:var(--bg-deep);border:1px solid var(--border);border-radius:3px;padding:.2rem .5rem;font-size:.78rem;color:var(--gold);">
        <span style="color:var(--text-muted);font-size:.68rem;"><?=$rn?></span><br><?=number_format($rec[$k])?>
    </div>
    <?php endforeach;?>
    </div>
</div>
<?php endif;?>

<?php if(!empty($result['transmitter_steal'])):$ts=$result['transmitter_steal'];?>
<div style="background:rgba(74,158,255,0.07);border:1px solid var(--accent);border-radius:5px;padding:.75rem;margin-bottom:1rem;">
    <div style="font-size:.7rem;color:var(--accent);text-transform:uppercase;margin-bottom:.6rem;">📡 Transmitterschiff-Raid</div>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:.5rem;font-size:.8rem;">
        <div style="background:var(--bg-deep);border:1px solid var(--border);border-radius:3px;padding:.35rem .6rem;">
            <div style="color:var(--text-muted);font-size:.65rem;">Transmitter überlebt</div>
            <div style="color:var(--text);font-weight:700;"><?=number_format($ts['tx_survived'])?></div>
        </div>
        <div style="background:var(--bg-deep);border:1px solid var(--border);border-radius:3px;padding:.35rem .6rem;">
            <div style="color:var(--text-muted);font-size:.65rem;">Kollektoren Ziel</div>
            <div style="color:var(--text);font-weight:700;"><?=number_format($ts['target_cols'])?></div>
        </div>
        <div style="background:var(--bg-deep);border:1px solid var(--border);border-radius:3px;padding:.35rem .6rem;">
            <div style="color:var(--text-muted);font-size:.65rem;">Max. stehlbar (<?=$ts['steal_pct']?>%)</div>
            <div style="color:var(--gold);font-weight:700;"><?=number_format($ts['max_steal'])?></div>
        </div>
        <div style="background:var(--bg-deep);border:1px solid var(--border);border-radius:3px;padding:.35rem .6rem;">
            <div style="color:var(--text-muted);font-size:.65rem;">Tatsächlich gestohlen</div>
            <div style="color:var(--neon-green);font-weight:700;"><?=number_format($ts['stolen'])?></div>
        </div>
        <div style="background:var(--bg-deep);border:1px solid var(--border);border-radius:3px;padding:.35rem .6rem;">
            <div style="color:var(--text-muted);font-size:.65rem;">Transmitter verbraucht</div>
            <div style="color:var(--red);font-weight:700;"><?=number_format($ts['tx_consumed'])?></div>
        </div>
        <div style="background:var(--bg-deep);border:1px solid var(--border);border-radius:3px;padding:.35rem .6rem;">
            <div style="color:var(--text-muted);font-size:.65rem;">Kollektoren verbleibend</div>
            <div style="color:var(--text-dim);font-weight:700;"><?=number_format($ts['remaining'])?></div>
        </div>
    </div>
</div>
<?php endif;?>

<?php endif;?>
<?php endif;?>
<?php endif;?>

<script>
const RACES=<?=json_encode($RACES,JSON_UNESCAPED_UNICODE)?>;
const RACE_ORDER=<?=json_encode($RACE_ORDER)?>;
const SHIPS=<?=json_encode(array_values(array_filter($shipDefs,fn($d)=>$d['category']==='ships')),JSON_UNESCAPED_UNICODE)?>;
const getRaceName = (ship, race) => ship.race_names?.[race] || ship.name;
const RESTORE=<?=json_encode($postData?:['attackers'=>[],'defenders'=>[],'towers'=>new stdClass,'slug'=>$slug],JSON_UNESCAPED_UNICODE)?>;

function gs(ship,race,field){return ship.race_stats?.[race]?.[field]??ship.stats?.[field]??0;}

function makeGroup(side,race='eternal',fleet={},cmd=0,label=''){
    const rc=RACES[race]||{label:race,color:'#888'};
    const lbl=label||rc.label;
    const id='g'+(Date.now()+Math.random()).toString(36);
    const opts=RACE_ORDER.map(r=>`<option value="${r}"${r===race?' selected':''}>${RACES[r].label}</option>`).join('');
    const rows=SHIPS.map(s=>{
        const ap=gs(s,race,'attack'),hp=gs(s,race,'hp'),bk=gs(s,race,'emp')||gs(s,race,'defense'),q=fleet[s.key]??0;
        const nm=getRaceName(s,race);
        return `<div class="fleet-ship-row">
            <span data-name="${s.key}">${nm}</span>
            <input class="sim-in" type="number" min="0" data-ship="${s.key}" value="${q}">
            <span style="color:var(--red);text-align:right;" data-stat="ap">${ap}</span>
            <span style="color:var(--text-dim);text-align:right;" data-stat="hp">${hp}</span>
            <span style="color:var(--accent);text-align:right;" data-stat="bk">${bk}</span>
        </div>`;
    }).join('');
    const el=document.createElement('div');
    el.className='fleet-group'; el.dataset.id=id; el.dataset.side=side;
    el.style.borderLeftColor=rc.color;
    el.innerHTML=`<button type="button" class="btn-rm" onclick="rmG('${id}')">✕</button>
    <div class="fleet-group-header" style="border-left:3px solid ${rc.color};padding-left:.5rem;">
        <select class="sim-in" style="width:auto;text-align:left;" data-field="race" onchange="chRace('${id}',this.value)">
            ${opts}
        </select>

        <span style="margin-left:auto;font-size:.72rem;color:var(--text-muted);">Kdt-XP:
            <input type="number" class="sim-in" style="width:60px;" min="0" data-field="cmd" value="${cmd}">
        </span>
    </div>
    <div class="fleet-ship-row" style="color:var(--text-muted);font-size:.7rem;">
        <span>Schiff</span><span style="text-align:right;">Anz.</span>
        <span style="text-align:right;">AP</span><span style="text-align:right;">HP</span><span style="color:var(--accent);text-align:right;">BK</span>
    </div>
    ${rows}`;
    document.getElementById(side==='att'?'att-groups':'def-groups').appendChild(el);
}

function chRace(id,race){
    const el=document.querySelector(`[data-id="${id}"]`);
    if(!el)return;
    const rc=RACES[race]||{color:'#888'};
    el.style.borderLeftColor=rc.color;
    el.querySelector('.fleet-group-header').style.borderLeft=`3px solid ${rc.color}`;
    el.querySelectorAll('[data-ship]').forEach(inp=>{
        const s=SHIPS.find(x=>x.key===inp.dataset.ship); if(!s)return;
        const row=inp.closest('.fleet-ship-row');
        const nameEl=row.querySelector(`[data-name="${s.key}"]`); if(nameEl) nameEl.textContent=getRaceName(s,race);
        row.querySelector('[data-stat="ap"]').textContent=gs(s,race,'attack');
        row.querySelector('[data-stat="hp"]').textContent=gs(s,race,'hp');
        const bkEl=row.querySelector('[data-stat="bk"]'); if(bkEl) bkEl.textContent=gs(s,race,'emp')||gs(s,race,'defense');
    });
}

function rmG(id){document.querySelector(`[data-id="${id}"]`)?.remove();}

function addG(side,race='eternal',fleet={},cmd=0,label=''){
    const cnt=document.getElementById(side==='att'?'att-groups':'def-groups');
    if(cnt.children.length>=10){alert('Maximal 10 Gruppen pro Seite.');return;}
    makeGroup(side,race,fleet,cmd,label);
}

function collectG(side){
    return [...document.getElementById(side==='att'?'att-groups':'def-groups').querySelectorAll('.fleet-group')].map(el=>{
        const race=el.querySelector('[data-field="race"]')?.value||'eternal';
        const label=el.querySelector('[data-field="label"]')?.value||'';
        const cmd=parseInt(el.querySelector('[data-field="cmd"]')?.value||0);
        const fleet={};
        el.querySelectorAll('[data-ship]').forEach(i=>{const v=parseInt(i.value||0);if(v>0)fleet[i.dataset.ship]=v;});
        return{race,label,cmd,fleet};
    });
}

function collectT(){
    const t={};
    document.querySelectorAll('.tower-input').forEach(i=>{const v=parseInt(i.value||0);if(v>0)t[i.dataset.key]=v;});
    return t;
}

function prepSub(){
    document.getElementById('aj').value=JSON.stringify(collectG('att'));
    document.getElementById('dj').value=JSON.stringify(collectG('def'));
    document.getElementById('tj').value=JSON.stringify(collectT());
    document.getElementById('tcj').value=parseInt(document.getElementById('target-collectors')?.value||0)||0;
}

function resetAll(){
    document.getElementById('att-groups').innerHTML='';
    document.getElementById('def-groups').innerHTML='';
    document.querySelectorAll('.tower-input').forEach(i=>i.value=0);
    makeGroup('att');makeGroup('def');
}

// Init
(function(){
    if(RESTORE.attackers?.length)RESTORE.attackers.forEach(g=>makeGroup('att',g.race,g.fleet||{},g.cmd||0,g.label||''));
    else makeGroup('att','eternal');
    if(RESTORE.defenders?.length)RESTORE.defenders.forEach(g=>makeGroup('def',g.race,g.fleet||{},g.cmd||0,g.label||''));
    else makeGroup('def','eternal');
    if(RESTORE.towers)Object.entries(RESTORE.towers).forEach(([k,v])=>{
        const i=document.querySelector(`.tower-input[data-key="${k}"]`);if(i)i.value=v;
    });
    const tc=document.getElementById('target-collectors');
    if(tc && RESTORE.target_collectors>0) tc.value=RESTORE.target_collectors;
})();
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
