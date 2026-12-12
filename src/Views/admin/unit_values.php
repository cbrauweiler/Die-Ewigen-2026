<?php
$pageTitle = $item['general_name'] . ' – ' . $tpl['name'];
require ROOT . '/src/Views/partials/header.php';

use DieEwigen\Core\Csrf;
use DieEwigen\Core\UnitTemplates;

$races     = UnitTemplates::RACES;
$raceNames = json_decode((string)($item['race_names'] ?? ''), true) ?: [];
$baseCost  = $values['base_cost']  ?? [];
$raceCosts = $values['race_costs'] ?? [];
$raceTicks = $values['race_ticks'] ?? [];
$stats     = $values['stats']      ?? [];
$raceStats = $values['race_stats'] ?? [];
$isShip    = $item['category'] === 'ships';
$tplUrl    = url('/admin/units/template/' . (int)$tpl['id']);

$num = fn($x) => rtrim(rtrim(number_format((float)$x, 4, '.', ''), '0'), '.');
$unitOpts = array_values($allUnits);
$unitSelect = function (string $name, string $selected) use ($unitOpts): string {
    $h = '<select name="' . $name . '[]" style="flex:2;"><option value="">– Einheit –</option>';
    $known = false;
    foreach ($unitOpts as $o) {
        $sel = $o['key'] === $selected ? ' selected' : '';
        if ($sel) $known = true;
        $h .= '<option value="' . htmlspecialchars($o['key']) . '"' . $sel . '>'
            . htmlspecialchars($o['general_name'] . ' (' . $o['key'] . ')') . '</option>';
    }
    if ($selected !== '' && !$known) $h .= '<option value="' . htmlspecialchars($selected) . '" selected>' . htmlspecialchars($selected) . ' (unbekannt)</option>';
    return $h . '</select>';
};
// Alt: block_targets [{target, efficiency%}] → emp_targets [{key, eff}]
$empTargets = $stats['emp_targets'] ?? array_map(
    fn($t) => ['key' => $t['target'] ?? $t['key'] ?? '', 'eff' => isset($t['eff']) ? $t['eff'] : ((float)($t['efficiency'] ?? 100) / 100)],
    $stats['block_targets'] ?? []
);
$statField = function (string $race, string $f, string $label, string $title = '', string $step = 'any') use ($raceStats, $stats, $num): string {
    $rs  = $raceStats[$race] ?? [];
    $val = $rs[$f] ?? ($f === 'emp' ? ($rs['defense'] ?? null) : null) ?? $stats[$f] ?? ($f === 'emp' ? ($stats['defense'] ?? null) : null) ?? 0;
    return '<div class="form-group" style="margin-bottom:0.4rem;">'
         . '<label style="font-size:0.72rem;"' . ($title ? ' title="' . htmlspecialchars($title) . '"' : '') . '>' . $label . '</label>'
         . '<input type="number" name="race_stat_' . $race . '_' . $f . '" value="' . $num($val) . '" min="0" step="' . $step . '" class="compact-input">'
         . '</div>';
};
$sectionHead = fn(string $t) => '<div style="border-top:1px solid var(--border); padding-top:0.4rem; margin:0.2rem 0 0.4rem; font-size:0.66rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.04em;">' . $t . '</div>';
?>

<div class="container">
    <div style="margin-bottom:1.5rem;">
        <a href="<?= $tplUrl ?>" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">← <?= htmlspecialchars($tpl['name']) ?></a>
        <h1 class="page-title"><?= htmlspecialchars($item['general_name']) ?>
            <span class="text-muted" style="font-size:0.9rem; font-weight:400;">· Werte in „<?= htmlspecialchars($tpl['name']) ?>“</span></h1>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if ($readonly): ?>
    <div class="alert alert-info" style="display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap;">
        <span>🔒 Vordefinierte Vorlage – nur Ansicht.</span>
        <form method="POST" action="<?= url('/admin/units/template/copy') ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="source" value="<?= (int)$tpl['id'] ?>">
            <button type="submit" class="btn btn-outline btn-sm">Als eigene Vorlage kopieren</button>
        </form>
    </div>
    <?php endif; ?>

    <form method="POST" action="<?= url('/admin/units/template/' . (int)$tpl['id'] . '/unit/' . rawurlencode($item['key'])) ?>">
    <?= Csrf::field() ?>
    <fieldset <?= $readonly ? 'disabled' : '' ?> style="border:0; padding:0; margin:0; min-width:0;">

    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-title">Allgemein</div>
        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr)); gap:0.75rem;">
            <div class="form-group" style="margin:0;">
                <label>Standard-Bauzeit (WT)</label>
                <input type="number" name="build_ticks" value="<?= (int)($values['build_ticks'] ?? 1) ?>" min="1">
                <span class="form-hint">Gilt für Rassen ohne eigene Bauzeit</span>
            </div>
            <div class="form-group" style="margin:0;">
                <label>Tronic-Standard</label>
                <input type="number" name="cost_tronic" value="<?= (int)($baseCost['tronic'] ?? 0) ?>" min="0">
                <span class="form-hint">Für Rassen ohne eigenen Tronic-Wert</span>
            </div>
        </div>
    </div>

    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-title">Kosten &amp; Bauzeit je Rasse</div>
        <p style="font-size:0.78rem; color:var(--text-muted); margin-bottom:1rem;">
            0 = Standard. Punkte = <code>(M·1 + D·2 + I·3 + E·4) / 10</code>, Tronic zählt nicht.
        </p>
        <?php foreach ($races as $raceKey => $raceLabel):
            $rc = $raceCosts[$raceKey] ?? [];
            $initPts = \DieEwigen\Models\Techtree::calcScore($rc); ?>
        <div style="background:var(--bg-mid); border:1px solid var(--border); border-radius:var(--radius); padding:0.875rem; margin-bottom:0.75rem;">
            <div style="font-weight:600; color:var(--accent); font-size:0.82rem; margin-bottom:0.6rem;"><?= $raceLabel ?> <span class="text-muted" style="font-weight:400;">· <?= htmlspecialchars($raceNames[$raceKey] ?? $item['general_name']) ?></span></div>
            <div style="display:grid; grid-template-columns:repeat(5,1fr) 90px 90px; gap:0.4rem; align-items:end;">
                <?php foreach (['multiplex','dyharra','iradium','eternium','tronic'] as $res): ?>
                <div class="form-group" style="margin:0;">
                    <label><?= ucfirst($res) ?></label>
                    <input type="number" name="race_cost_<?= $raceKey ?>_<?= $res ?>" value="<?= (int)($rc[$res] ?? 0) ?>" min="0"
                           data-race="<?= $raceKey ?>" class="js-cost-input">
                </div>
                <?php endforeach; ?>
                <div class="form-group" style="margin:0;">
                    <label>Punkte</label>
                    <input type="number" id="punkte-<?= $raceKey ?>" value="<?= $initPts ?>" readonly tabindex="-1" style="opacity:0.75;">
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Bauzeit</label>
                    <input type="number" name="race_ticks_<?= $raceKey ?>" value="<?= (int)($raceTicks[$raceKey] ?? 0) ?>" min="0">
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-title">Kampfwerte</div>
        <div style="font-size:0.75rem; color:var(--text-muted); margin:0 0 0.75rem;">
            Werte pro Rasse (Kommazahlen erlaubt, z.B. 2.5). <b>EMP</b> = Lähmkraft: lähmt gegnerischen Angriffswert, bevor geschossen wird.
            <b>Jagdboot-Support</b>: so viele Jagdboote (über der Freigrenze) hält ein Kreuzer/Schlachtschiff/Träger voll kampffähig.
            <b>Jäger-Bedarf</b>: so viele Jäger braucht ein Kreuzer/Schlachtschiff für vollen Wirkungsgrad.
        </div>
        <div style="display:grid; grid-template-columns:repeat(<?= count($races) ?>, 1fr); gap:1rem;">
        <?php foreach ($races as $raceKey => $raceLabel): ?>
            <div style="background:var(--bg-mid); border:1px solid var(--border); border-radius:5px; padding:0.75rem;">
                <div style="font-weight:600; color:var(--accent); font-size:0.8rem; margin-bottom:0.6rem;"><?= $raceLabel ?></div>
                <?= $statField($raceKey, 'hp', 'HP (Panzerung)') ?>
                <?= $statField($raceKey, 'attack', 'Angriff') ?>
                <?= $statField($raceKey, 'emp', 'EMP (Lähmkraft)', 'Lähmt gegnerischen Angriffswert entlang der EMP-Ziele') ?>
                <?= $statField($raceKey, 'speed', 'Geschwindigkeit', '', '1') ?>
                <?= $sectionHead('Hangar') ?>
                <?= $statField($raceKey, 'capacity', 'bietet', 'Wie viele Einheiten dieses Schiff transportieren kann (0 = kein Träger)', '1') ?>
                <?= $statField($raceKey, 'capacity_needed', 'benötigt', 'Wie viele Hangar-Plätze dieses Schiff selbst beansprucht', '1') ?>
                <?= $sectionHead('Fracht') ?>
                <?= $statField($raceKey, 'cargo', 'Frachtraum', 'Frachtkapazität je Schiff für Flottenmissionen (Original: Frachtschiff 500, Ishtar 550)', '1') ?>
                <?php if ($isShip): $cloakOn = !empty(($raceStats[$raceKey] ?? [])['cloak']); ?>
                <?= $sectionHead('Tarnung') ?>
                <label style="display:flex; align-items:center; gap:0.4rem; font-size:0.75rem; margin-bottom:0.4rem; cursor:pointer;"
                       title="Getarnte Schiffe eines Angreifers sind im Sektorstatus, in der Entdeckungsmeldung und in der Allianzmeldung unsichtbar (Original: Z-Zerstörer).">
                    <input type="checkbox" name="race_stat_<?= $raceKey ?>_cloak" value="1" <?= $cloakOn ? 'checked' : '' ?>> Tarnvorrichtung
                </label>
                <?php endif; ?>
                <?= $sectionHead('Wirkungsgrad') ?>
                <?= $statField($raceKey, 'support_carries', 'Jagdboot-Support', 'Jagdboote über der Freigrenze, die dieses Großkampfschiff voll kampffähig hält') ?>
                <?= $statField($raceKey, 'support_needs', 'Jäger-Bedarf', 'Jäger, die dieses Schiff für vollen Wirkungsgrad braucht') ?>
            </div>
        <?php endforeach; ?>
        </div>

        <?php foreach ([
            ['targets',     'target',     'Feuer-Ziele (Reihenfolge &amp; Effektivität)',
             'Der Reihe nach beschossen. Effektivität = Anteil der Rest-Feuerkraft, der beim Ziel ankommt (1 = 100 %, 0.6 = 60 %). Gilt für alle Rassen.',
             $stats['targets'] ?? []],
            ['emp_targets', 'emp_target', 'EMP-Ziele (Reihenfolge &amp; Effektivität)',
             'Nur für Einheiten mit EMP. Der Reihe nach gelähmt (Angriffswert des Ziels). Werte über 1 sind möglich.',
             $empTargets],
        ] as [$listId, $field, $title, $hint, $rows]): ?>
        <div class="card-title" style="margin-top:1rem; font-size:0.8rem;"><?= $title ?></div>
        <div style="font-size:0.75rem; color:var(--text-muted); margin-bottom:0.5rem;"><?= $hint ?></div>
        <div id="<?= $listId ?>-list">
            <?php foreach ($rows as $t): ?>
            <div class="target-row" style="display:flex; gap:0.5rem; align-items:center; margin-bottom:0.4rem;">
                <?= $unitSelect($field . '_key', (string)($t['key'] ?? '')) ?>
                <input type="number" name="<?= $field ?>_eff[]" value="<?= $num($t['eff'] ?? 1) ?>" step="any" min="0" max="5" style="flex:1;">
                <?php if (!$readonly): ?><button type="button" onclick="this.closest('.target-row').remove()" class="btn btn-ghost btn-sm">✕</button><?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php if (!$readonly): ?>
        <button type="button" onclick="addTarget('<?= $listId ?>', '<?= $field ?>')" class="btn btn-outline btn-sm" style="margin-top:0.3rem;">+ Ziel hinzufügen</button>
        <?php endif; ?>
        <?php endforeach; ?>
        <template id="unit-select-tpl"><?= $unitSelect('__NAME__', '') ?></template>
    </div>

    <?php if (!$readonly): ?>
    <div style="display:flex; gap:1rem; justify-content:flex-end;">
        <a href="<?= $tplUrl ?>" class="btn btn-ghost">Abbrechen</a>
        <button type="submit" class="btn btn-primary btn-lg">Speichern</button>
    </div>
    <?php endif; ?>
    </fieldset>
    </form>
</div>

<script>
document.querySelectorAll('.js-cost-input').forEach(inp => inp.addEventListener('input', () => {
    const race = inp.dataset.race, w = {multiplex:1, dyharra:2, iradium:3, eternium:4};
    let sum = 0;
    for (const [res, f] of Object.entries(w)) {
        const el = document.querySelector('input[name="race_cost_' + race + '_' + res + '"]');
        if (el) sum += (parseInt(el.value, 10) || 0) * f;
    }
    document.getElementById('punkte-' + race).value = Math.floor(sum / 10);
}));
function addTarget(listId, field) {
    const div = document.createElement('div');
    div.className = 'target-row';
    div.style = 'display:flex; gap:0.5rem; align-items:center; margin-bottom:0.4rem;';
    div.innerHTML = document.getElementById('unit-select-tpl').innerHTML.replace('__NAME__', field + '_key')
        + `<input type="number" name="${field}_eff[]" step="any" min="0" max="5" value="1" style="flex:1;">`
        + `<button type="button" onclick="this.closest('.target-row').remove()" class="btn btn-ghost btn-sm">✕</button>`;
    document.getElementById(listId + '-list').appendChild(div);
}
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
