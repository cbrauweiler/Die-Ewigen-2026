<?php
$pageTitle = $item ? 'Eintrag bearbeiten' : 'Neuer Eintrag';
require ROOT . '/src/Views/partials/header.php';

// Felder aus DB oder leer
$v  = fn(string $f, mixed $def = '') => htmlspecialchars((string)($item[$f] ?? $def));
$jd = fn(string $f) => $item && !empty($item[$f]) ? (json_decode($item[$f], true) ?? []) : [];

$raceNames  = $jd('race_names');
$baseCost   = $jd('base_cost');
$effects    = $jd('effects');
$requires   = $jd('requires');
$stats      = $jd('stats');
$raceCosts  = $jd('race_costs');
$raceTicks  = $jd('race_ticks');

// Kategorien aus DB – für dynamisches Dropdown
$dbPortal   = \DieEwigen\Core\Database::portal();
$allCats    = $dbPortal->fetchAll('SELECT * FROM techtree_categories WHERE active=1 ORDER BY type, sort_order');
$catsByType = [];
foreach ($allCats as $c) {
    $catsByType[$c['type']][$c['key']] = $c['label'];
}

// Alle Keys für Voraussetzungen-Dropdown
$allKeys = $dbPortal->fetchAll("SELECT id, category, `key`, general_name FROM techtree_items ORDER BY category, sort_order");

$races    = ['eternal' => 'Ewiger', 'ishtar' => 'Ishtar', 'ktharr' => "K'Tharr", 'ztahara' => "Z'tah-ara"];
$allResources = ['multiplex', 'dyharra', 'iradium', 'eternium', 'tronic'];
$allEffects = [
    'attack_bonus'    => 'Angriffs-Bonus (%)',
    'defense_bonus'   => 'Verteidigungs-Bonus (%)',
    'armor_bonus'     => 'Panzerungs-Bonus / HP (%)',
    'drive_bonus'     => 'Flottengeschwindigkeit (%)',
    'espionage_bonus' => 'Geheimdienstbonus (%)',
    'hangar_bonus'    => 'Hangar-Bonus (Jäger)',
    'energy_ratio'    => 'Energieeffizienz (%)',
    'build_bonus'     => 'Bauzeit-Reduktion (%)',
    'research_speed'  => 'Forschungszeit-Reduktion (%)',
    'energy_bonus'    => 'Energieerzeugung (%)',
    'storage_bonus'   => 'Lagerkapazität (%)',
    'intel_bonus'     => 'Geheimdienst-Effektivität (%)',
    'energy_per_wt'   => 'Energie pro Kollektor/WT',
];
$categories = ['buildings', 'research', 'ships', 'defenses', 'intel', 'sector_buildings', 'sector_artifacts'];
$categoryLabels = [
    'buildings'        => 'Gebäude',
    'research'         => 'Forschung',
    'ships'            => 'Schiffe',
    'defenses'         => 'Verteidigung',
    'intel'            => 'Geheimdienst',
    'sector_buildings' => 'Sektorgebäude',
    'sector_artifacts' => 'Sektorartefakte',
];
$saveUrl    = $item ? url('/admin/techtree/'.$item['id'].'/save') : url('/admin/techtree/save');

// Artefakte haben einen separaten, schlanken Editor (keine Kosten/Bauzeit/Stats)
$currentCategory = $item['category'] ?? ($_GET['category'] ?? 'buildings');
if ($currentCategory === 'sector_artifacts') {
    require ROOT . '/src/Views/admin/techtree_artifact_edit.php';
    require ROOT . '/src/Views/partials/footer.php';
    return;
}
?>

<div class="container">
    <div style="margin-bottom:2rem;">
        <a href="<?= url('/admin/techtree?category='.($backCategory ?? $_GET['category'] ?? 'buildings')) ?>" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">← Zurück</a>
        <h1 class="page-title"><?= $item ? 'Bearbeiten: '.htmlspecialchars($item['general_name']) : 'Neuer Techtree-Eintrag' ?></h1>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <form method="POST" action="<?= $saveUrl ?>">
    <input type="hidden" name="back_category" value="<?= htmlspecialchars($backCategory ?? $_GET['category'] ?? 'buildings') ?>">

    <!-- Basis -->
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-title">Basis-Informationen</div>
        <div class="form-grid">
            <div class="form-group">
                <label>Kategorie</label>
                <select name="category" id="cat-select">
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat ?>" <?= ($item['category']??'buildings')===$cat?'selected':'' ?>>
                        <?= $categoryLabels[$cat] ?? $cat ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Unterkategorie</label>
                <select name="sub_category" id="sub_category_select">
                    <!-- wird per JS befüllt -->
                </select>
                <span class="form-hint">Bestimmt die Gruppe auf der Gebäude-/Forschungsseite</span>
            </div>
            <div class="form-group">
                <label>Key <span class="text-muted">(intern, unveränderlich nach Anlage)</span></label>
                <input type="text" name="key" value="<?= $v('key') ?>"
                       pattern="[a-z0-9_]+" placeholder="z.B. power_plant"
                       <?= $item ? 'readonly style="opacity:0.6"' : 'required' ?>>
                <span class="form-hint">Nur Kleinbuchstaben, Zahlen, Unterstriche</span>
            </div>
            <div class="form-group">
                <label>Allgemeiner Name</label>
                <input type="text" name="general_name" value="<?= $v('general_name') ?>" required>
            </div>

            <div class="form-group">
                <label>Sortierung</label>
                <input type="number" name="sort_order" value="<?= $v('sort_order', 0) ?>" min="0">
            </div>
            <div class="form-group" style="grid-column:span 2;">
                <label>Beschreibung</label>
                <textarea name="description" rows="2" style="resize:vertical;"><?= $v('description') ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-check">
                    <input type="checkbox" name="active" value="1" <?= ($item['active']??1)?'checked':'' ?>>
                    Aktiv (im Spiel sichtbar)
                </label>
            </div>
        </div>
    </div>

    <!-- Allgemeine Tronic-Kosten (rassenunabhängig) -->
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-title">Tronic-Standard (alle Rassen)</div>
        <p style="font-size:0.78rem; color:var(--text-muted); margin-bottom:0.75rem;">
            Gilt für alle Rassen, die unten keinen eigenen Tronic-Wert haben
            (gespeichert in <code>base_cost.tronic</code>). Leer (0) = keine Tronic-Kosten.
            Schiffe haben im Original rassenspezifische Tronic-Kosten – dafür die Spalte „Tronic“ bei den Rassen nutzen.
        </p>
        <div style="display:grid; grid-template-columns:200px 1fr; gap:0.5rem; align-items:center;">
            <label for="cost_tronic" style="font-size:0.82rem;">Tronic</label>
            <input type="number" name="cost_tronic" id="cost_tronic"
                   value="<?= (int)($baseCost['tronic'] ?? 0) ?>" min="0"
                   style="max-width:200px;">
        </div>
    </div>

    <!-- Rassen -->
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-title">Rassen-spezifische Daten</div>
        <p style="font-size:0.78rem; color:var(--text-muted); margin-bottom:1rem;">
            Kosten und Bauzeit leer (0) lassen = Basiskosten und Standard-Bauzeit wird verwendet.
            Tronic pro Rasse überschreibt den Tronic-Standard oben (0 = Standard).
            Tronic fließt nicht in die Punkte ein. Punkte werden automatisch aus den Baukosten berechnet:
            <code>(M·1 + D·2 + I·3 + E·4) / 10</code>.
        </p>
        <?php foreach ($races as $raceKey => $raceLabel):
            $rc       = $raceCosts[$raceKey] ?? [];
            $initPts  = (int)floor(
                ((int)($rc['multiplex'] ?? 0) * 1
               + (int)($rc['dyharra']   ?? 0) * 2
               + (int)($rc['iradium']   ?? 0) * 3
               + (int)($rc['eternium']  ?? 0) * 4) / 10
            );
        ?>
        <div style="background:var(--bg-mid); border:1px solid var(--border); border-radius:var(--radius); padding:0.875rem; margin-bottom:0.75rem;">
            <div style="font-weight:600; color:var(--accent); font-size:0.82rem; margin-bottom:0.6rem;"><?= $raceLabel ?></div>
            <div style="display:grid; grid-template-columns:1.5fr repeat(5,1fr) 90px 90px; gap:0.4rem; align-items:end;">
                <div class="form-group" style="margin:0;">
                    <label>Name</label>
                    <input type="text" name="race_name_<?= $raceKey ?>"
                           value="<?= htmlspecialchars($raceNames[$raceKey] ?? '') ?>"
                           placeholder="<?= htmlspecialchars($item['general_name'] ?? '') ?>">
                </div>
                <?php foreach (['multiplex','dyharra','iradium','eternium','tronic'] as $res): ?>
                <div class="form-group" style="margin:0;">
                    <label><?= ucfirst($res) ?></label>
                    <input type="number" name="race_cost_<?= $raceKey ?>_<?= $res ?>"
                           value="<?= (int)($raceCosts[$raceKey][$res] ?? 0) ?>" min="0"
                           data-race="<?= $raceKey ?>" data-res="<?= $res ?>" class="js-cost-input">
                </div>
                <?php endforeach; ?>
                <div class="form-group" style="margin:0;">
                    <label>Punkte</label>
                    <input type="number" id="punkte-<?= $raceKey ?>" value="<?= $initPts ?>"
                           readonly tabindex="-1"
                           style="background:var(--bg-deep); opacity:0.75; cursor:not-allowed;">
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Bauzeit</label>
                    <input type="number" name="race_ticks_<?= $raceKey ?>"
                           value="<?= (int)($raceTicks[$raceKey] ?? 0) ?>" min="0">
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Schiffs-Stats -->
    <?php
    $raceStats = $jd('race_stats');
    // Zahlen ohne überflüssige Nachkommastellen (2.5 bleibt 2.5, 4.0 wird 4)
    $num = fn($x) => rtrim(rtrim(number_format((float)$x, 4, '.', ''), '0'), '.');
    // Kampfeinheiten für die Ziellisten (Schiffe, dann Verteidigung)
    $unitOpts = array_values(array_filter($allKeys, fn($r) => in_array($r['category'], ['ships', 'defenses'], true)));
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
    <div class="card" style="margin-bottom:1.25rem;" id="stats-card">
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
                <?php if ($currentCategory === 'ships'): $cloakOn = !empty(($raceStats[$raceKey] ?? [])['cloak']); ?>
                <?= $sectionHead('Tarnung') ?>
                <label style="display:flex; align-items:center; gap:0.4rem; font-size:0.75rem; margin-bottom:0.4rem; cursor:pointer;"
                       title="Getarnte Schiffe eines Angreifers sind im Sektorstatus, in der Entdeckungsmeldung und in der Allianzmeldung unsichtbar – sie zählen weder bei den Schiffen noch bei den Flottenpunkten (Original: Z-Zerstörer).">
                    <input type="checkbox" name="race_stat_<?= $raceKey ?>_cloak" value="1" <?= $cloakOn ? 'checked' : '' ?>> Tarnvorrichtung
                </label>
                <?php endif; ?>
                <?= $sectionHead('Wirkungsgrad') ?>
                <?= $statField($raceKey, 'support_carries', 'Jagdboot-Support', 'Jagdboote über der Freigrenze, die dieses Großkampfschiff voll kampffähig hält (Original: Kreuzer 10 / Schlachtschiff 22 / Träger 34 bei den Ewigen)') ?>
                <?= $statField($raceKey, 'support_needs', 'Jäger-Bedarf', 'Jäger, die dieses Schiff für vollen Wirkungsgrad braucht (Original: Kreuzer 8 / Schlachtschiff 18 bei den Ewigen)') ?>
            </div>
        <?php endforeach; ?>
        </div>

        <?php foreach ([
            ['targets',     'target',     'Feuer-Ziele (Reihenfolge &amp; Effektivität)',
             'Der Reihe nach beschossen. Effektivität = Anteil der Rest-Feuerkraft, der beim Ziel ankommt (1 = 100 %, 0.6 = 60 %). Ist ein Ziel vernichtet, fließt die übrige Feuerkraft zum nächsten.',
             $stats['targets'] ?? []],
            ['emp_targets', 'emp_target', 'EMP-Ziele (Reihenfolge &amp; Effektivität)',
             'Nur für Einheiten mit EMP. Der Reihe nach gelähmt (Angriffswert des Ziels). Effektivität wie bei den Feuer-Zielen, Werte über 1 sind möglich.',
             $empTargets],
        ] as [$listId, $field, $title, $hint, $rows]): ?>
        <div class="card-title" style="margin-top:1rem; font-size:0.8rem;"><?= $title ?></div>
        <div style="font-size:0.75rem; color:var(--text-muted); margin-bottom:0.5rem;"><?= $hint ?></div>
        <div id="<?= $listId ?>-list">
            <?php foreach ($rows as $t): ?>
            <div class="target-row" style="display:flex; gap:0.5rem; align-items:center; margin-bottom:0.4rem;">
                <?= $unitSelect($field . '_key', (string)($t['key'] ?? '')) ?>
                <input type="number" name="<?= $field ?>_eff[]" value="<?= $num($t['eff'] ?? 1) ?>"
                       step="any" min="0" max="5" placeholder="Effektivität (1 = 100 %)" style="flex:1;">
                <button type="button" onclick="this.closest('.target-row').remove()" class="btn btn-ghost btn-sm">✕</button>
            </div>
            <?php endforeach; ?>
        </div>
        <button type="button" onclick="addTarget('<?= $listId ?>', '<?= $field ?>')" class="btn btn-outline btn-sm" style="margin-top:0.3rem;">+ Ziel hinzufügen</button>
        <?php endforeach; ?>
        <template id="unit-select-tpl"><?= $unitSelect('__NAME__', '') ?></template>
    </div>

    <!-- Voraussetzungen -->
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-title">Voraussetzungen</div>
        <div id="req-list">
            <?php
        // Keys nach Typ gruppieren für JS-Filterung
        $keysByType = ['building' => [], 'research' => []];
        foreach ($allKeys as $k) {
            $t = $k['category'] === 'buildings' ? 'building' : ($k['category'] === 'research' ? 'research' : null);
            if ($t) $keysByType[$t][] = $k;
        }
        ?>
        <?php foreach ($requires as $req): ?>
            <div class="req-row" style="display:flex; gap:0.75rem; align-items:center; margin-bottom:0.5rem;">
                <select name="req_type[]" style="width:100px;" onchange="filterReqKeys(this)">
                    <option value="building" <?= $req['type']==='building'?'selected':'' ?>>Gebäude</option>
                    <option value="research" <?= $req['type']==='research'?'selected':'' ?>>Forschung</option>
                </select>
                <select name="req_key[]" style="flex:1;">
                    <option value="">– wählen –</option>
                    <?php
                    $reqType = $req['type'] === 'building' ? 'building' : 'research';
                    foreach ($keysByType[$reqType] as $k):
                    ?>
                    <option value="<?= $k['key'] ?>" <?= $k['key']===$req['key']?'selected':'' ?>>
                        <?= htmlspecialchars($k['general_name']) ?> (<?= $k['key'] ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
                <button type="button" onclick="this.closest('.req-row').remove()"
                        class="btn btn-ghost btn-sm" style="color:var(--red);">✕</button>
            </div>
        <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-outline btn-sm" style="margin-top:0.5rem;" onclick="addReq()">
            + Voraussetzung
        </button>
        <template id="req-tpl">
            <div class="req-row" style="display:flex; gap:0.75rem; align-items:center; margin-bottom:0.5rem;">
                <select name="req_type[]" style="width:100px;">
                    <option value="building">Gebäude</option>
                    <option value="research">Forschung</option>
                </select>
                <select name="req_key[]" style="flex:1;">
                    <option value="">– wählen –</option>
                    <?php foreach ($allKeys as $k): ?>
                    <option value="<?= $k['key'] ?>">[<?= $k['category'] ?>] <?= htmlspecialchars($k['general_name']) ?> (<?= $k['key'] ?>)</option>
                    <?php endforeach; ?>
                </select>
                <button type="button" onclick="this.closest('.req-row').remove()"
                        class="btn btn-ghost btn-sm" style="color:var(--red);">✕</button>
            </div>
        </template>
    </div>

    <div style="display:flex; gap:1rem; justify-content:flex-end;">
        <a href="<?= url('/admin/techtree') ?>" class="btn btn-ghost">Abbrechen</a>
        <button type="submit" class="btn btn-primary btn-lg">Speichern</button>
    </div>

    </form>
</div>

<script>
// Kategorien aus PHP nach JS übergeben
const catsByType  = <?= json_encode($catsByType, JSON_UNESCAPED_UNICODE) ?>;
const currentSubCat = '<?= htmlspecialchars($item['sub_category'] ?? 'general') ?>';

function populateSubCat() {
    const cat  = document.getElementById('cat-select').value;
    const sel  = document.getElementById('sub_category_select');
    const cats = catsByType[cat] || {};
    sel.innerHTML = '';
    if (Object.keys(cats).length === 0) {
        sel.innerHTML = '<option value="general">Allgemein</option>';
        return;
    }
    Object.entries(cats).forEach(([k, l]) => {
        const opt = document.createElement('option');
        opt.value = k;
        opt.textContent = l;
        if (k === currentSubCat) opt.selected = true;
        sel.appendChild(opt);
    });
}

function toggleStats() {
    const cat  = document.getElementById('cat-select').value;
    const card = document.getElementById('stats-card');
    card.style.display = (cat === 'ships' || cat === 'defenses') ? 'block' : 'none';
}

document.getElementById('cat-select').addEventListener('change', function() {
    populateSubCat();
    toggleStats();
});


// Keys nach Typ für Voraussetzungen-Dropdown
const reqKeysByType = {
    building: <?= json_encode(array_map(fn($k) => ['key'=>$k['key'],'name'=>$k['general_name']], $keysByType['building']), JSON_UNESCAPED_UNICODE) ?>,
    research: <?= json_encode(array_map(fn($k) => ['key'=>$k['key'],'name'=>$k['general_name']], $keysByType['research']), JSON_UNESCAPED_UNICODE) ?>,
};

function filterReqKeys(typeSelect, preselect) {
    const row    = typeSelect.closest('.req-row');
    const keysel = row.querySelector('select[name="req_key[]"]');
    const type   = typeSelect.value;
    const keys   = reqKeysByType[type] || [];
    keysel.innerHTML = '<option value="">– wählen –</option>';
    keys.forEach(k => {
        const opt = document.createElement('option');
        opt.value = k.key;
        opt.textContent = k.name + ' (' + k.key + ')';
        if (preselect && preselect === k.key) opt.selected = true;
        keysel.appendChild(opt);
    });
}

// Event delegation: fängt Änderungen auch in dynamisch hinzugefügten Rows
document.getElementById('req-list').addEventListener('change', function(e) {
    if (e.target && e.target.name === 'req_type[]') {
        filterReqKeys(e.target);
    }
});

function addReq() {
    const tpl  = document.getElementById('req-tpl').content.cloneNode(true);
    const list = document.getElementById('req-list');
    list.appendChild(tpl);
    // Nach dem Einfügen: letzten Type-Select holen und Keys befüllen
    const rows = list.querySelectorAll('.req-row');
    const last = rows[rows.length - 1];
    filterReqKeys(last.querySelector('select[name="req_type[]"]'));
}

populateSubCat();
toggleStats();

// Punkte-Berechnung pro Rasse: (M·1 + D·2 + I·3 + E·4) / 10
function calcRacePunkte(race) {
    const weights = {multiplex:1, dyharra:2, iradium:3, eternium:4};
    let sum = 0;
    Object.entries(weights).forEach(([res, w]) => {
        const inp = document.querySelector('input[name="race_cost_' + race + '_' + res + '"]');
        if (inp) sum += (parseInt(inp.value, 10) || 0) * w;
    });
    const out = document.getElementById('punkte-' + race);
    if (out) out.value = Math.floor(sum / 10);
}
document.querySelectorAll('.js-cost-input').forEach(inp => {
    inp.addEventListener('input', () => calcRacePunkte(inp.dataset.race));
});

function addTarget(listId, field) {
    const div = document.createElement('div');
    div.className = 'target-row';
    div.style = 'display:flex; gap:0.5rem; align-items:center; margin-bottom:0.4rem;';
    const sel = document.getElementById('unit-select-tpl').innerHTML.replace('__NAME__', field + '_key');
    div.innerHTML = sel + `
        <input type="number" name="${field}_eff[]" step="any" min="0" max="5" value="1" placeholder="Effektivität" style="flex:1;">
        <button type="button" onclick="this.closest('.target-row').remove()" class="btn btn-ghost btn-sm">✕</button>
    `;
    document.getElementById(listId + '-list').appendChild(div);
}
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
