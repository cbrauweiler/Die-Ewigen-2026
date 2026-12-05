<?php
$pageTitle = 'Missionen';
require ROOT . '/src/Views/game/partials/layout_start.php';

use DieEwigen\Core\Missions;

$fmt      = fn($n) => number_format((int)$n, 0, ',', '.');
$duration = function (int $kts) use ($ktMinutes): string {
    $min = $kts * $ktMinutes;
    if ($min < 90) return "≈ {$min} min";
    $h = $min / 60;
    return $h < 48 ? '≈ ' . str_replace('.', ',', (string)round($h, 1)) . ' h' : '≈ ' . str_replace('.', ',', (string)round($h / 24, 1)) . ' Tage';
};
$resColor = ['multiplex' => '#4a9eff', 'dyharra' => '#2ecc71', 'iradium' => '#e67e22', 'eternium' => '#8e44ad'];
$rewardColor = fn(array $r) => match ($r['type']) {
    'resource'  => $resColor[$r['key']] ?? 'var(--text)',
    'tronic'    => '#f1c40f',
    'collector' => '#4fc3f7',
    'agent'     => '#c77dff',
    default     => 'var(--text)',
};
$slotState = function (array $s): string {
    return match ($s['status']) {
        'home'      => $s['size'] ? 'zu Hause' : 'leer',
        'mission'   => 'auf Mission' . ($s['ticks'] !== null ? ', noch ' . $s['ticks'] . ' KT' : ''),
        'outbound'  => 'unterwegs',
        'defending' => 'verteidigt',
        'returning' => 'Rückflug',
        default     => $s['status'],
    };
};
$activeKeys = array_column($activeList, 'mission_key');
?>

<?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if (!empty($success)): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<?php if (!$enabled): ?>
<div class="card"><div class="alert alert-info">Missionen sind auf diesem Server deaktiviert.</div></div>
<?php elseif (!$hasCenter): ?>
<div class="card">
    <div class="alert alert-info">
        Du benötigst die <strong>Missionszentrale</strong>, um Missionen zu koordinieren.
        <a href="<?= url('/game/'.$slug.'/buildings') ?>">Zu den Gebäuden →</a>
    </div>
    <p class="text-muted text-sm" style="margin-top:0.75rem;">
        Auf Missionen schickst du eine ganze Flotte mit Frachtraum oder Agenten für einige KT fort.
        Kehren sie zurück, bringen sie Ressourcen, Tronic, Kollektoren oder neue Agenten mit.
    </p>
</div>
<?php else: ?>

<?php if (!empty($missionSabotage)): ?>
<div class="alert alert-error">🕵 Das Missionssystem wurde sabotiert: Neu gestartete Missionen dauern noch <strong><?= (int)$missionSabotage ?> WT</strong> lang +<?= \DieEwigen\Core\Intel::num((float)$missionSabotagePct) ?> %.</div>
<?php endif; ?>
<!-- Kopf: Rundenalter, Skalierung, Kapazität, Flotten -->
<div class="card mission-head">
    <div><span class="mh-lbl">Rundenalter</span><span class="mh-val">WT <?= $fmt($wt) ?></span></div>
    <div title="Mit dem Rundenalter steigen Frachtraum, Agenten und Belohnungen"><span class="mh-lbl">Missionsstufe</span><span class="mh-val">× <?= str_replace('.', ',', (string)$factor) ?></span></div>
    <div><span class="mh-lbl">Laufende Missionen</span><span class="mh-val"><?= count($activeList) ?> / <?= $maxActive ?></span></div>
    <div><span class="mh-lbl">Agenten</span><span class="mh-val"><?= $fmt($available['agent']) ?></span></div>
    <div class="mission-slots">
        <?php foreach ($slots as $n => $s): ?>
        <span class="mission-slot <?= $s['free'] ? 'free' : '' ?>" title="<?= $fmt($s['size']) ?> Schiffe">
            <b><?= Missions::slotName($n) ?></b> · <?= $fmt($s['cargo']) ?> Frachtraum · <span class="text-muted"><?= htmlspecialchars($slotState($s)) ?></span>
        </span>
        <?php endforeach; ?>
    </div>
    <div class="mh-hint">
        Flottenmissionen belegen eine <strong>ganze Flotte (I–III)</strong>, die zu Hause sein muss – sie kann solange weder angreifen noch verteidigen
        und zählt weiter zu deinen Punkten. Die Belohnung richtet sich nach dem <strong>Frachtraum</strong> der Flotte (Frachtschiffe);
        reicht er nicht, gibt es anteilig weniger. Agentenmissionen brauchen nur Agenten. Flotten stellst du unter
        <a href="<?= url('/game/'.$slug.'/military') ?>">Militär</a> zusammen.
    </div>
</div>

<?php if ($activeList): ?>
<div class="card" style="margin-bottom:1rem; padding:0.75rem 1rem;">
    <div class="section-title" style="margin-bottom:0.5rem;">Unterwegs</div>
    <?php foreach ($activeList as $am):
        $units = json_decode($am['units_json'], true) ?: [];
        $rew   = json_decode($am['rewards_json'], true) ?: [];
        $pct   = $am['ticks_total'] > 0 ? round((1 - $am['ticks_remaining'] / $am['ticks_total']) * 100) : 0;
        $who   = [];
        if ($am['fleet_slot'] !== null) $who[] = Missions::slotName((int)$am['fleet_slot']) . ((int)$am['cargo_pct'] < 100 ? " ({$am['cargo_pct']} % Ladung)" : '');
        if (array_filter($units, fn($u) => (int)($u['qty'] ?? 0) > 0)) $who[] = Missions::listText($units, $shipName);
    ?>
    <div class="mission-run">
        <div class="mr-name"><?= htmlspecialchars($catalog[$am['mission_key']]['icon'] ?? '✪') ?> <?= htmlspecialchars($am['mission_name']) ?></div>
        <div class="mr-detail">
            <span><?= htmlspecialchars(implode(' + ', $who)) ?></span>
            <span class="text-muted">→ bei Erfolg (<?= (int)$am['success_pct'] ?> %): <?= htmlspecialchars(Missions::listText($rew, $shipName)) ?></span>
        </div>
        <div class="progress-bar-wrap" style="width:90px; margin:0; flex-shrink:0;"><div class="progress-bar-fill" style="width:<?= $pct ?>%;"></div></div>
        <span class="mr-eta"><?= (int)$am['ticks_remaining'] ?> KT</span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="section-title" style="margin-bottom:0.75rem;">Verfügbare Missionen</div>
<?php if (!$catalog): ?>
<div class="card"><span class="text-muted">Zurzeit sind keine Missionen ausgeschrieben.</span></div>
<?php endif; ?>
<div class="item-grid">
<?php foreach ($catalog as $key => $m):
    $s        = $scaled[$key];
    $isFleet  = Missions::isFleetMission($m);
    $locked   = $wt < (int)$m['min_round_wt'];
    $running  = in_array($key, $activeKeys, true);
    $cdUntil  = $cooldowns[$key] ?? null;
    $enough   = true;
    foreach ($s['units'] as $u) if (Missions::haveOf($available, $u) < $u['qty']) $enough = false;
    $freeSlots = $isFleet ? array_filter($slots, fn($sl) => $sl['free'] && $sl['cargo'] > 0) : [];
    $noFleet  = $isFleet && !$freeSlots;
    $full     = count($activeList) >= $maxActive;
    $canStart = !$locked && !$running && !$cdUntil && $enough && !$full && !$noFleet;
?>
    <div class="item-card mission-card <?= $locked ? 'locked' : '' ?> <?= $running ? 'built' : '' ?>">
        <div class="item-card-header">
            <div class="item-name"><span class="mission-icon"><?= htmlspecialchars($m['icon']) ?></span> <?= htmlspecialchars($m['name']) ?></div>
        </div>
        <?php if (!empty($m['description'])): ?><div class="item-desc"><?= htmlspecialchars($m['description']) ?></div><?php endif; ?>

        <div class="mission-facts">
            <span title="Dauer"><b><?= (int)$m['duration_kt'] ?> KT</b> <span class="text-muted"><?= $duration((int)$m['duration_kt']) ?></span></span>
            <span title="Erfolgschance">Erfolg <b><?= (int)$m['success_pct'] ?> %</b></span>
            <?php if ((int)$m['loss_pct'] > 0 || (int)$m['fail_loss_pct'] > 0): ?>
            <span title="Erwartete Verluste bei Erfolg / bei Misserfolg">Verluste ≈ <?= (int)$m['loss_pct'] ?> / <?= (int)$m['fail_loss_pct'] ?> %</span>
            <?php else: ?>
            <span title="Alle Einheiten kehren zurück">Keine Verluste</span>
            <?php endif; ?>
            <span title="Danach erst wieder startbar">Abklingzeit <?= (int)$m['cooldown_kt'] ?> KT</span>
        </div>

        <div class="mission-sub">Einsatz</div>
        <div class="item-costs">
            <?php if ($isFleet): ?>
            <span class="cost-chip <?= $freeSlots ? 'can-afford' : 'cant-afford' ?>" title="Eine ganze Flotte I–III, die zu Hause ist">1 Flotte · <?= $fmt($s['cargo']) ?> Frachtraum</span>
            <?php endif; ?>
            <?php foreach ($s['units'] as $u): $have = Missions::haveOf($available, $u); ?>
            <span class="cost-chip <?= $have >= $u['qty'] ? 'can-afford' : 'cant-afford' ?>"
                  title="Verfügbar: <?= $fmt($have) ?>"><?= $fmt($u['qty']) ?> <?= htmlspecialchars(Missions::label($u, $shipName)) ?></span>
            <?php endforeach; ?>
        </div>

        <div class="mission-sub">Belohnung<?= $isFleet ? ' <span class="text-muted" style="text-transform:none;">(bei vollem Frachtraum)</span>' : '' ?></div>
        <div class="item-costs">
            <?php foreach ($s['rewards'] as $r): ?>
            <span class="cost-chip" style="color:<?= $rewardColor($r) ?>; border-color:currentColor;"><?= $fmt($r['qty']) ?> <?= htmlspecialchars(Missions::label($r)) ?></span>
            <?php endforeach; ?>
        </div>

        <?php if ($locked): ?>
            <button class="btn btn-outline btn-sm btn-disabled" disabled>Ab WT <?= $fmt($m['min_round_wt']) ?></button>
        <?php elseif ($running): ?>
            <button class="btn btn-outline btn-sm btn-disabled" disabled>Läuft</button>
        <?php elseif ($cdUntil): ?>
            <button class="btn btn-outline btn-sm btn-disabled" disabled>Abklingzeit: noch <?= $fmt($cdUntil - $kt) ?> KT</button>
        <?php elseif ($full): ?>
            <button class="btn btn-outline btn-sm btn-disabled" disabled>Missionszentrale ausgelastet</button>
        <?php elseif (!$enough): ?>
            <button class="btn btn-outline btn-sm btn-disabled" disabled>Zu wenig Agenten</button>
        <?php elseif ($noFleet): ?>
            <button class="btn btn-outline btn-sm btn-disabled" disabled title="Frachtschiffe in eine Flotte I–III stellen, die zu Hause ist">Keine Flotte mit Frachtraum zu Hause</button>
        <?php else: ?>
            <form method="POST" action="<?= url('/game/'.$slug.'/missions/start') ?>" class="mission-start"
                  onsubmit="return confirm('Mission „<?= htmlspecialchars(addslashes($m['name'])) ?>“ starten? <?= $isFleet ? 'Die Flotte ist' : 'Die Agenten sind' ?> <?= (int)$m['duration_kt'] ?> KT unterwegs.');">
                <input type="hidden" name="mission" value="<?= htmlspecialchars($key) ?>">
                <?php if ($isFleet): ?>
                <select name="slot" required>
                    <?php $best = array_key_first($freeSlots); foreach ($freeSlots as $n => $sl) if ($sl['cargo'] > $freeSlots[$best]['cargo']) $best = $n; ?>
                    <?php foreach ($slots as $n => $sl): $p = Missions::cargoPct($sl['cargo'], $s['cargo']); ?>
                    <option value="<?= $n ?>" <?= isset($freeSlots[$n]) ? '' : 'disabled' ?> <?= $n === $best ? 'selected' : '' ?>>
                        <?= Missions::slotName($n) ?> – <?= isset($freeSlots[$n]) ? $fmt($sl['cargo']) . ' Frachtraum (' . $p . ' %)' : htmlspecialchars($slotState($sl)) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary btn-sm">Mission starten →</button>
            </form>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>

<?php if ($history): ?>
<div class="card" style="margin-top:1.25rem; padding:0.75rem 1rem;">
    <div class="section-title" style="margin-bottom:0.5rem;">Letzte Missionen</div>
    <div class="table-wrap">
    <table style="width:100%; font-size:0.8rem;">
        <thead><tr><th style="text-align:left;">Mission</th><th>Ergebnis</th><th style="text-align:left;">Belohnung</th><th style="text-align:left;">Verluste</th><th>Beendet</th></tr></thead>
        <tbody>
        <?php foreach ($history as $h): $res = json_decode($h['result_json'] ?? '{}', true) ?: []; $ok = $h['status'] === 'success'; ?>
        <tr>
            <td><?= htmlspecialchars($h['mission_name']) ?><?= $h['fleet_slot'] !== null ? ' <span class="text-muted">(' . Missions::slotName((int)$h['fleet_slot']) . ')</span>' : '' ?></td>
            <td style="text-align:center; font-weight:600; color:<?= $ok ? 'var(--green)' : 'var(--red)' ?>;"><?= $ok ? 'Erfolg' : 'Gescheitert' ?></td>
            <td><?= $ok ? htmlspecialchars(Missions::listText($res['granted'] ?? [], $shipName)) : '—' ?></td>
            <td class="text-muted"><?= htmlspecialchars(Missions::listText($res['lost'] ?? [], $shipName)) ?></td>
            <td style="text-align:center;" class="text-muted"><?= $h['finished_at'] ? date('d.m. H:i', strtotime($h['finished_at'])) : '—' ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<?php endif; ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
