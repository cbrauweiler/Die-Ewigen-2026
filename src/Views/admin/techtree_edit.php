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
        <div class="card-title">Tronic-Kosten (alle Rassen)</div>
        <p style="font-size:0.78rem; color:var(--text-muted); margin-bottom:0.75rem;">
            Tronic gilt für alle Rassen gleich. Hier eingetragen wird der Wert
            in <code>base_cost.tronic</code> gespeichert und automatisch zu den rassenspezifischen
            Kosten hinzugefügt. Leer (0) = keine Tronic-Kosten.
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
            Tronic separat oben (gilt für alle Rassen). Punkte werden automatisch aus den Baukosten berechnet:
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
            <div style="display:grid; grid-template-columns:1.5fr repeat(4,1fr) 90px 90px; gap:0.4rem; align-items:end;">
                <div class="form-group" style="margin:0;">
                    <label>Name</label>
                    <input type="text" name="race_name_<?= $raceKey ?>"
                           value="<?= htmlspecialchars($raceNames[$raceKey] ?? '') ?>"
                           placeholder="<?= htmlspecialchars($item['general_name'] ?? '') ?>">
                </div>
                <?php foreach (['multiplex','dyharra','iradium','eternium'] as $res): ?>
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
    <?php $raceStats = $jd('race_stats'); ?>
    <div class="card" style="margin-bottom:1.25rem;" id="stats-card">
        <div class="card-title">Schiffs-Statistiken</div>

        <!-- Basis-Werte (dienen als Fallback wenn race_stats nicht gesetzt) -->
        <?php /* Hidden: aus Ewiger-Werten ableiten (Controller-Kompat) */ ?>
        <input type="hidden" name="stat_hp"              value="<?= (int)($stats['hp']              ?? $raceStats['eternal']['hp']              ?? 0) ?>">
        <input type="hidden" name="stat_attack"          value="<?= (int)($stats['attack']          ?? $raceStats['eternal']['attack']          ?? 0) ?>">
        <input type="hidden" name="stat_defense"         value="<?= (int)($stats['defense']         ?? $raceStats['eternal']['defense']         ?? 0) ?>">
        <input type="hidden" name="stat_speed"           value="<?= (int)($stats['speed']           ?? $raceStats['eternal']['speed']           ?? 0) ?>">
        <input type="hidden" name="stat_capacity"        value="<?= (int)($stats['capacity']        ?? $raceStats['eternal']['capacity']        ?? 0) ?>">
        <input type="hidden" name="stat_capacity_needed" value="<?= (int)($stats['capacity_needed'] ?? $raceStats['eternal']['capacity_needed'] ?? 0) ?>">
        <input type="hidden" name="stat_support_carries" value="<?= (int)($stats['support_carries'] ?? $raceStats['eternal']['support_carries'] ?? 0) ?>">
        <input type="hidden" name="stat_support_needs"   value="<?= (int)($stats['support_needs']   ?? $raceStats['eternal']['support_needs']   ?? 0) ?>">

        <div style="font-size:0.72rem; color:var(--text-muted); margin:0 0 0.5rem; text-transform:uppercase; letter-spacing:0.04em; padding-top:0.25rem;">
            Werte pro Rasse
            <span style="font-size:0.68rem; font-weight:400; text-transform:none;">
                Kampf: HP · Angriff · Block · Geschwindigkeit
                &nbsp;·&nbsp; Logistik: Hangar (bietet/benötigt)
                &nbsp;·&nbsp; Kampf-Support: Support (trägt/braucht)
            </span>
        </div>
        <div style="display:grid; grid-template-columns:repeat(<?= count($races) ?>, 1fr); gap:1rem;">
        <?php foreach ($races as $raceKey => $raceLabel):
            $rs = $raceStats[$raceKey] ?? [];
        ?>
            <div style="background:var(--bg-mid); border:1px solid var(--border); border-radius:5px; padding:0.75rem;">
                <div style="font-weight:600; color:var(--accent); font-size:0.8rem; margin-bottom:0.6rem;"><?= $raceLabel ?></div>

                <!-- Kampfwerte -->
                <div class="form-group" style="margin-bottom:0.4rem;">
                    <label style="font-size:0.72rem;">HP</label>
                    <input type="number" name="race_stat_<?= $raceKey ?>_hp"
                           value="<?= (int)($rs['hp'] ?? $stats['hp'] ?? 0) ?>" min="0" class="compact-input">
                </div>
                <div class="form-group" style="margin-bottom:0.4rem;">
                    <label style="font-size:0.72rem;">Angriff</label>
                    <input type="number" name="race_stat_<?= $raceKey ?>_attack"
                           value="<?= (int)($rs['attack'] ?? $stats['attack'] ?? 0) ?>" min="0" class="compact-input">
                </div>
                <div class="form-group" style="margin-bottom:0.4rem;">
                    <label style="font-size:0.72rem;">Block</label>
                    <input type="number" name="race_stat_<?= $raceKey ?>_defense"
                           value="<?= (int)($rs['defense'] ?? $stats['defense'] ?? 0) ?>" min="0" class="compact-input">
                </div>
                <div class="form-group" style="margin-bottom:0.6rem;">
                    <label style="font-size:0.72rem;">Geschwindigkeit</label>
                    <input type="number" name="race_stat_<?= $raceKey ?>_speed"
                           value="<?= (int)($rs['speed'] ?? $stats['speed'] ?? 0) ?>" min="0" class="compact-input">
                </div>

                <!-- Hangar (Logistik / Speed) -->
                <div style="border-top:1px solid var(--border); padding-top:0.4rem; margin-bottom:0.4rem; font-size:0.66rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.04em;">Hangar</div>
                <div class="form-group" style="margin-bottom:0.4rem;">
                    <label style="font-size:0.72rem;" title="Wieviele Einheiten kann dieses Schiff transportieren (0 = kein Träger)">bietet</label>
                    <input type="number" name="race_stat_<?= $raceKey ?>_capacity"
                           value="<?= (int)($rs['capacity'] ?? $stats['capacity'] ?? 0) ?>" min="0" class="compact-input">
                </div>
                <div class="form-group" style="margin-bottom:0.6rem;">
                    <label style="font-size:0.72rem;" title="Wieviele Hangar-Slots dieses Schiff selbst beansprucht">benötigt</label>
                    <input type="number" name="race_stat_<?= $raceKey ?>_capacity_needed"
                           value="<?= (int)($rs['capacity_needed'] ?? $stats['capacity_needed'] ?? 0) ?>" min="0" class="compact-input">
                </div>

                <!-- Kampf-Support (Wirkungsgrad) -->
                <div style="border-top:1px solid var(--border); padding-top:0.4rem; margin-bottom:0.4rem; font-size:0.66rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.04em;">Kampf-Support</div>
                <div class="form-group" style="margin-bottom:0.4rem;">
                    <label style="font-size:0.72rem;" title="Kleinschiffe die dieses Großschiff im Kampf supportet (z.B. Kreuzer 10)">trägt X</label>
                    <input type="number" name="race_stat_<?= $raceKey ?>_support_carries"
                           value="<?= (int)($rs['support_carries'] ?? $stats['support_carries'] ?? 0) ?>" min="0" class="compact-input">
                </div>
                <div class="form-group">
                    <label style="font-size:0.72rem;" title="Jäger die dieses Großschiff selbst zum vollen Kampfen braucht (z.B. Kreuzer 8)">braucht X</label>
                    <input type="number" name="race_stat_<?= $raceKey ?>_support_needs"
                           value="<?= (int)($rs['support_needs'] ?? $stats['support_needs'] ?? 0) ?>" min="0" class="compact-input">
                </div>
            </div>
        <?php endforeach; ?>
        </div>

        <!-- Angriffs-Prioritäten -->
        <div class="card-title" style="margin-top:1rem; font-size:0.8rem;">Angriffspriorität &amp; Effektivität</div>
        <div style="font-size:0.75rem; color:var(--text-muted); margin-bottom:0.5rem;">
            Reihenfolge in der dieses Schiff andere Klassen angreift. Erste Klasse wird zuerst angegriffen, nächste nur wenn alle vernichtet.
        </div>
        <div id="targets-list">
            <?php
            $targets = $stats['targets'] ?? [];
            foreach ($targets as $i => $t): ?>
            <div class="target-row" style="display:flex; gap:0.5rem; align-items:center; margin-bottom:0.4rem;">
                <input type="text" name="target_key[]" value="<?= htmlspecialchars($t['key'] ?? '') ?>"
                       placeholder="ship-key (z.B. jaeger)" style="flex:2;">
                <input type="number" name="target_eff[]" value="<?= $t['eff'] ?? 1.0 ?>"
                       step="0.05" min="0" max="3" placeholder="Effektivität (1.0=100%)" style="flex:1;">
                <button type="button" onclick="this.closest('.target-row').remove()" class="btn btn-ghost btn-sm">✕</button>
            </div>
            <?php endforeach; ?>
        </div>
        <button type="button" onclick="addTarget()" class="btn btn-outline btn-sm" style="margin-top:0.3rem;">+ Ziel hinzufügen</button>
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

function addTarget() {
    const div = document.createElement('div');
    div.className = 'target-row';
    div.style = 'display:flex; gap:0.5rem; align-items:center; margin-bottom:0.4rem;';
    div.innerHTML = `
        <input type="text" name="target_key[]" placeholder="ship-key (z.B. jaeger)" style="flex:2;">
        <input type="number" name="target_eff[]" step="0.05" min="0" max="3" value="1.0" placeholder="Effektivität" style="flex:1;">
        <button type="button" onclick="this.closest('.target-row').remove()" class="btn btn-ghost btn-sm">✕</button>
    `;
    document.getElementById('targets-list').appendChild(div);
}
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
