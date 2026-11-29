<?php
// Schlanker Editor für Sektorartefakte. Wird von techtree_edit.php geladen,
// wenn category === 'sector_artifacts'. Erbt $item, $effects, $races, $v,
// $allResources, $saveUrl, $backCategory aus dem aufrufenden Scope.

// race_names mit dem allgemeinen Namen vorbelegen, falls leer
$artifactRaceNames = $raceNames;
$artifactGeneralName = $v('general_name');
foreach ($races as $rk => $_rl) {
    if (empty($artifactRaceNames[$rk])) $artifactRaceNames[$rk] = $item['general_name'] ?? '';
}

// Bild-Pfad aus dem Namen ableiten
$slug = function(string $name): string {
    $s = mb_strtolower($name);
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', "'" => '', '`' => '', '´' => '']);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-');
};
$imgSlug  = $item ? $slug($item['general_name']) : '';
$imgPath  = $imgSlug ? "assets/img/artefacts/{$imgSlug}.png" : '';
$imgExists = $imgSlug && file_exists(ROOT . '/' . $imgPath);
?>
<div class="container">
    <div style="margin-bottom:2rem;">
        <a href="<?= url('/admin/techtree?category=sector_artifacts') ?>" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">← Zurück</a>
        <h1 class="page-title"><?= $item ? 'Artefakt bearbeiten: '.htmlspecialchars($item['general_name']) : 'Neues Sektorartefakt' ?></h1>
        <p class="page-subtitle">Artefakte wandern automatisch zwischen Sektoren und gewähren passive Boni an alle Spieler im Sektor, in dem sie sich gerade befinden.</p>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <form method="POST" action="<?= $saveUrl ?>">
        <input type="hidden" name="category"      value="sector_artifacts">
        <input type="hidden" name="sub_category"  value="general">
        <input type="hidden" name="back_category" value="sector_artifacts">
        <input type="hidden" name="build_ticks"   value="0">
        <input type="hidden" name="cost_tronic"   value="0">

        <!-- Basis -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Basis-Informationen</div>
            <div style="display:grid; grid-template-columns:1fr 220px; gap:1.5rem; align-items:start;">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Key <span class="text-muted">(intern, unveränderlich)</span></label>
                        <input type="text" name="key" value="<?= $v('key') ?>"
                               pattern="[a-z0-9_]+" placeholder="z.B. schale_von_sambrulia"
                               <?= $item ? 'readonly style="opacity:0.6"' : 'required' ?>>
                    </div>
                    <div class="form-group">
                        <label>Allgemeiner Name <span class="text-muted">(bestimmt Bild-Pfad)</span></label>
                        <input type="text" id="art-name-input" name="general_name" value="<?= $v('general_name') ?>" required>
                        <span class="form-hint">
                            Bild wird gesucht unter: <code>assets/img/artefacts/<span id="art-slug-label"><?= htmlspecialchars($imgSlug ?: '...') ?></span>.png</code>
                            <span id="art-slug-status" style="margin-left:0.5rem;"></span>
                        </span>
                    </div>
                    <div class="form-group">
                        <label>Sortierung</label>
                        <input type="number" name="sort_order" value="<?= $v('sort_order', 0) ?>" min="0">
                    </div>
                    <div class="form-group">
                        <label class="form-check">
                            <input type="checkbox" name="active" value="1" <?= ($item['active']??1)?'checked':'' ?>>
                            Aktiv (spawnt im Spiel)
                        </label>
                    </div>
                    <div class="form-group" style="grid-column:span 2;">
                        <label>Beschreibung</label>
                        <textarea name="description" rows="2" style="resize:vertical;"><?= $v('description') ?></textarea>
                    </div>
                </div>

                <!-- Live-Bildvorschau -->
                <div>
                    <div style="font-size:0.72rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.05em; margin-bottom:0.5rem; text-align:center;">
                        Vorschau
                    </div>
                    <div id="art-preview-box"
                         style="width:220px; height:220px; background:var(--bg-mid); border:1px solid var(--gold); border-radius:var(--radius); display:flex; align-items:center; justify-content:center; overflow:hidden; position:relative;">
                        <img id="art-preview-img"
                             src="<?= $imgSlug ? url('/'.$imgPath) : '' ?>"
                             alt="Vorschau"
                             style="max-width:100%; max-height:100%; display:<?= $imgExists ? 'block' : 'none' ?>;">
                        <div id="art-preview-placeholder"
                             style="display:<?= $imgExists ? 'none' : 'flex' ?>; flex-direction:column; align-items:center; justify-content:center; padding:0.75rem; text-align:center; color:var(--text-muted); font-size:0.75rem;">
                            <div style="font-size:2rem; margin-bottom:0.4rem; opacity:0.4;">⬚</div>
                            <div>kein Bild</div>
                            <code style="font-size:0.7rem; margin-top:0.4rem; word-break:break-all;"><span id="art-preview-filename"><?= htmlspecialchars($imgSlug ?: '') ?>.png</span></code>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Rassen-Namen (optional) -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Rassenspezifische Namen <span class="text-muted" style="font-weight:400; font-size:0.78rem;">(optional)</span></div>
            <div class="form-grid">
                <?php foreach ($races as $rk => $rl): ?>
                <div class="form-group">
                    <label><?= $rl ?></label>
                    <input type="text" name="race_name_<?= $rk ?>"
                           value="<?= htmlspecialchars($artifactRaceNames[$rk] ?? '') ?>"
                           placeholder="<?= htmlspecialchars($artifactGeneralName) ?>">
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Effekte -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Effekte
                <span style="font-weight:400; color:var(--text-muted); font-size:0.78rem;">— wirken pro WT auf alle Spieler im Sektor, in dem das Artefakt steht.</span>
            </div>
            <div id="art-fx-list">
                <?php foreach (($effects ?: []) as $i => $eff):
                    $type = $eff['type'] ?? 'bonus_resource';
                ?>
                <div class="art-fx-row" style="display:grid; grid-template-columns:200px 1fr 1fr auto; gap:0.5rem; align-items:center; margin-bottom:0.5rem;">
                    <select name="fx_type[]" onchange="updateFxRow(this)">
                        <option value="bonus_resource"       <?= $type==='bonus_resource'?'selected':'' ?>>Bonus-Ressource pro WT</option>
                        <option value="collector_output_pct" <?= $type==='collector_output_pct'?'selected':'' ?>>Kollektor-Output +%</option>
                        <option value="collector_spawn"      <?= $type==='collector_spawn'?'selected':'' ?>>Kollektor-Spawn-Chance</option>
                    </select>
                    <select name="fx_resource[]" <?= $type==='bonus_resource'?'':'disabled style="opacity:0.4"' ?>>
                        <?php foreach ($allResources as $r): ?>
                        <option value="<?= $r ?>" <?= ($eff['resource'] ?? '')===$r?'selected':'' ?>><?= ucfirst($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="fx_value[]"
                           value="<?= htmlspecialchars((string)($eff['amount'] ?? $eff['pct'] ?? $eff['chance'] ?? 0)) ?>"
                           step="0.01" min="0"
                           placeholder="<?= $type==='bonus_resource'?'Menge':($type==='collector_output_pct'?'%':'Chance 0-1') ?>">
                    <button type="button" onclick="this.closest('.art-fx-row').remove()" class="btn btn-ghost btn-sm" style="color:var(--red);">✕</button>
                </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-outline btn-sm" onclick="addFxRow()" style="margin-top:0.5rem;">+ Effekt hinzufügen</button>
            <p class="form-hint" style="margin-top:0.5rem;">
                <strong>Bonus-Ressource:</strong> Festwert (z.B. 500) pro Spieler im Sektor pro WT.<br>
                <strong>Kollektor-Output +%:</strong> Prozentsatz (z.B. 15) auf die Kollektor-Energie aller Spieler im Sektor.<br>
                <strong>Kollektor-Spawn-Chance:</strong> Chance 0-1 (z.B. 0.08) pro Spieler im Sektor pro WT, einen Gratis-Kollektor zu erhalten.
            </p>
        </div>

        <div style="display:flex; gap:1rem; justify-content:flex-end;">
            <a href="<?= url('/admin/techtree?category=sector_artifacts') ?>" class="btn btn-ghost">Abbrechen</a>
            <button type="submit" class="btn btn-primary btn-lg">Speichern</button>
        </div>
    </form>

    <?php if ($item): ?>
    <form method="POST" action="<?= url('/admin/techtree/'.$item['id'].'/delete') ?>"
          onsubmit="return confirm('Artefakt wirklich löschen?');" style="display:flex; justify-content:flex-end; margin-top:1rem;">
        <button type="submit" class="btn btn-ghost" style="color:var(--red);">Artefakt löschen</button>
    </form>
    <?php endif; ?>
</div>

<script>
// Slug-Berechnung (1:1 zur PHP-Variante in techtree_artifact_edit.php / sector.php)
function artifactSlug(name) {
    let s = (name || '').toLowerCase()
        .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
        .replace(/['`´]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
    return s;
}

// Bild-URL-Basis (server-relativ ohne Slug)
const ART_IMG_BASE = '<?= url('/assets/img/artefacts/') ?>';

function updateArtifactPreview() {
    const name = document.getElementById('art-name-input').value.trim();
    const slug = artifactSlug(name);
    const labelEl    = document.getElementById('art-slug-label');
    const statusEl   = document.getElementById('art-slug-status');
    const imgEl      = document.getElementById('art-preview-img');
    const phEl       = document.getElementById('art-preview-placeholder');
    const filenameEl = document.getElementById('art-preview-filename');

    labelEl.textContent    = slug || '...';
    filenameEl.textContent = (slug || '') + '.png';

    if (!slug) {
        imgEl.style.display = 'none';
        phEl.style.display  = 'flex';
        statusEl.innerHTML  = '';
        return;
    }

    // Bild laden — onload/onerror entscheidet zwischen Bild und Placeholder.
    // Cache-Bust nur beim ersten Probieren pro Slug (sonst flackert es bei jedem Tastendruck).
    const url = ART_IMG_BASE + slug + '.png';
    imgEl.onload = () => {
        imgEl.style.display = 'block';
        phEl.style.display  = 'none';
        statusEl.innerHTML  = '<span style="color:var(--green);">✓ Bild gefunden</span>';
    };
    imgEl.onerror = () => {
        imgEl.style.display = 'none';
        phEl.style.display  = 'flex';
        statusEl.innerHTML  = '<span style="color:var(--text-muted);">(Bild noch nicht vorhanden)</span>';
    };
    imgEl.src = url;
}

// Debounce, damit beim Tippen nicht jede Tastenmesser ein Bild lädt
let _artDebounce = null;
document.getElementById('art-name-input').addEventListener('input', () => {
    clearTimeout(_artDebounce);
    _artDebounce = setTimeout(updateArtifactPreview, 250);
});
// Initial einmal triggern (server-seitiger Status kann bereits gesetzt sein)
updateArtifactPreview();

function addFxRow() {
    const list = document.getElementById('art-fx-list');
    const row  = document.createElement('div');
    row.className = 'art-fx-row';
    row.style.cssText = 'display:grid; grid-template-columns:200px 1fr 1fr auto; gap:0.5rem; align-items:center; margin-bottom:0.5rem;';
    row.innerHTML = `
        <select name="fx_type[]" onchange="updateFxRow(this)">
            <option value="bonus_resource">Bonus-Ressource pro WT</option>
            <option value="collector_output_pct">Kollektor-Output +%</option>
            <option value="collector_spawn">Kollektor-Spawn-Chance</option>
        </select>
        <select name="fx_resource[]">
            <?php foreach ($allResources as $r): ?>
            <option value="<?= $r ?>"><?= ucfirst($r) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="number" name="fx_value[]" value="0" step="0.01" min="0" placeholder="Menge">
        <button type="button" onclick="this.closest('.art-fx-row').remove()" class="btn btn-ghost btn-sm" style="color:var(--red);">✕</button>
    `;
    list.appendChild(row);
}
function updateFxRow(typeSelect) {
    const row = typeSelect.closest('.art-fx-row');
    const resSelect = row.querySelector('select[name="fx_resource[]"]');
    const valInput  = row.querySelector('input[name="fx_value[]"]');
    if (typeSelect.value === 'bonus_resource') {
        resSelect.disabled = false; resSelect.style.opacity = '';
        valInput.placeholder = 'Menge';
    } else {
        resSelect.disabled = true;  resSelect.style.opacity = '0.4';
        valInput.placeholder = typeSelect.value === 'collector_output_pct' ? '%' : 'Chance 0-1';
    }
}
</script>
