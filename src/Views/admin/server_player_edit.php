<?php
$pageTitle = htmlspecialchars($player['player_name']) . ' – Admin';
require ROOT . '/src/Views/partials/header.php';

$tab      = $_GET['tab'] ?? 'overview';
$validTabs = ['overview','resources','ships','defenses','buildings','research','fleets'];
if (!in_array($tab, $validTabs)) $tab = 'overview';

$saveUrl  = url('/admin/server/'.$server['id'].'/player/'.$player['id'].'/save');
$races    = ['eternal' => 'Ewiger', 'ishtar' => 'Ishtar', 'ktharr' => "K'Tharr", 'ztahara' => "Z'tah-ara"];
$tabLabels = [
    'overview'  => '◈ Übersicht',
    'resources' => '◆ Ressourcen',
    'ships'     => '▲ Schiffe',
    'defenses'  => '⬡ Verteidigung',
    'buildings' => '⬢ Gebäude',
    'research'  => '⬡ Forschungen',
    'fleets'    => '→ Flotten',
];

$inp = 'style="width:100%; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem;"';
?>

<div class="container">

    <div class="admin-header">
        <div>
            <h1 class="page-title"><?= htmlspecialchars($player['player_name']) ?></h1>
            <p class="page-subtitle" style="margin-bottom:0;">
                <span style="color:var(--race-<?= $player['race'] ?>); font-weight:600;"><?= htmlspecialchars($races[$player['race']] ?? $player['race']) ?></span>
                &nbsp;·&nbsp; <?= number_format((int)$player['points']) ?> Punkte
                &nbsp;·&nbsp; <?= $player['sector_num'] !== null ? $player['sector_num'].':'.$player['system_number'] : '–' ?>
                &nbsp;·&nbsp; ID <?= $player['id'] ?>
            </p>
        </div>
        <a href="<?= url('/admin/server/'.$server['id'].'/players') ?>" class="btn btn-outline btn-sm">← Spielerliste</a>
    </div>

    <?php if ($error):   ?><div class="alert alert-error"><?=   htmlspecialchars($error)   ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <!-- Tabs -->
    <div style="display:flex; gap:0; border-bottom:1px solid var(--border); margin-bottom:1.25rem; flex-wrap:wrap;">
        <?php foreach ($tabLabels as $t => $label): ?>
        <a href="?tab=<?= $t ?>"
           style="padding:0.6rem 1rem; font-size:0.8rem; text-decoration:none; white-space:nowrap;
                  border-bottom:2px solid <?= $tab===$t?'var(--accent)':'transparent' ?>;
                  color:<?= $tab===$t?'var(--accent)':'var(--text-dim)' ?>;">
            <?= $label ?>
        </a>
        <?php endforeach; ?>
    </div>

    <?php /* ── ÜBERSICHT ─────────────────────────────────────────────────────── */ ?>
    <?php if ($tab === 'overview'): ?>
    <form method="post" action="<?= $saveUrl ?>">
        <input type="hidden" name="section" value="overview">
        <div class="card">
            <div class="card-title">Spielerdaten</div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Spielername</label>
                    <input type="text" name="player_name" maxlength="32" required <?= $inp ?>
                           value="<?= htmlspecialchars($player['player_name']) ?>">
                </div>
                <div class="form-group">
                    <label>Rasse</label>
                    <select name="race" <?= $inp ?>>
                        <?php foreach ($races as $key => $label): ?>
                        <option value="<?= $key ?>" <?= $player['race']===$key?'selected':'' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Rang-Label</label>
                    <input type="text" name="rank_label" maxlength="64" <?= $inp ?>
                           value="<?= htmlspecialchars($player['rank_label'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Punkte</label>
                    <input type="number" name="points" min="0" <?= $inp ?>
                           value="<?= (int)$player['points'] ?>">
                </div>
            </div>
            <div style="margin-top:1rem;">
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </div>
    </form>

    <?php /* ── RESSOURCEN ───────────────────────────────────────────────────── */ ?>
    <?php elseif ($tab === 'resources'): ?>
    <form method="post" action="<?= $saveUrl ?>">
        <input type="hidden" name="section" value="resources">
        <div class="card" style="margin-bottom:1rem;">
            <div class="card-title">Ressourcen</div>
            <div class="form-grid">
                <?php foreach (['multiplex'=>'Multiplex','dyharra'=>'Dyharra','iradium'=>'Iradium','eternium'=>'Eternium','tronic'=>'Tronic'] as $key => $label): ?>
                <div class="form-group">
                    <label><?= $label ?></label>
                    <input type="number" name="<?= $key ?>" min="0" step="<?= $key==='tronic'?'1':'0.01' ?>" <?= $inp ?>
                           value="<?= $key==='tronic' ? (int)($resources[$key]??0) : round((float)($resources[$key]??0),2) ?>">
                </div>
                <?php endforeach; ?>
                <div class="form-group">
                    <label>Kollektoren</label>
                    <input type="number" name="collectors" min="0" step="1" <?= $inp ?>
                           value="<?= $collectors ?>">
                </div>
                <div class="form-group">
                    <label>Agenten</label>
                    <input type="number" name="agents" min="0" step="1" <?= $inp ?>
                           value="<?= (int)($agents ?? 0) ?>">
                    <span class="form-hint">Bestand zu Hause – Agenten auf Mission zählen nicht mit.</span>
                </div>
                <div class="form-group">
                    <label>Spionagesonden</label>
                    <input type="number" name="probes" min="0" step="1" <?= $inp ?>
                           value="<?= (int)($probes ?? 0) ?>">
                </div>
                <div class="form-group">
                    <label>Kriegsartefakte</label>
                    <input type="number" name="war_artifacts" min="0" step="1" <?= $inp ?>
                           value="<?= (int)($player['war_artifacts'] ?? 0) ?>">
                    <span class="form-hint">Liefern dauerhaft Energie wie Kollektoren.</span>
                </div>
            </div>
            <div style="margin-top:1rem;">
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </div>
    </form>

    <?php /* ── SCHIFFE ──────────────────────────────────────────────────────── */ ?>
    <?php elseif ($tab === 'ships'): ?>
    <form method="post" action="<?= $saveUrl ?>">
        <input type="hidden" name="section" value="ships">
        <div class="card">
            <div class="card-title">Schiffe</div>
            <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:0.6rem 1.25rem;">
                <?php foreach ($ttShips as $item): ?>
                <div style="display:flex; align-items:center; gap:0.5rem;">
                    <label style="flex:1; font-size:0.82rem; color:var(--text-dim);"><?= htmlspecialchars($item['general_name']) ?></label>
                    <input type="number" name="ships[<?= htmlspecialchars($item['key']) ?>]" min="0" step="1"
                           style="width:90px; padding:0.3rem 0.5rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem; text-align:right;"
                           value="<?= (int)($ships[$item['key']] ?? 0) ?>">
                </div>
                <?php endforeach; ?>
            </div>
            <div style="margin-top:1rem;">
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </div>
    </form>

    <?php /* ── VERTEIDIGUNG ──────────────────────────────────────────────────── */ ?>
    <?php elseif ($tab === 'defenses'): ?>
    <form method="post" action="<?= $saveUrl ?>">
        <input type="hidden" name="section" value="defenses">
        <div class="card">
            <div class="card-title">Verteidigung</div>
            <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:0.6rem 1.25rem;">
                <?php foreach ($ttDefenses as $item): ?>
                <div style="display:flex; align-items:center; gap:0.5rem;">
                    <label style="flex:1; font-size:0.82rem; color:var(--text-dim);"><?= htmlspecialchars($item['general_name']) ?></label>
                    <input type="number" name="defenses[<?= htmlspecialchars($item['key']) ?>]" min="0" step="1"
                           style="width:90px; padding:0.3rem 0.5rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem; text-align:right;"
                           value="<?= (int)($defenses[$item['key']] ?? 0) ?>">
                </div>
                <?php endforeach; ?>
            </div>
            <div style="margin-top:1rem;">
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </div>
    </form>

    <?php /* ── GEBÄUDE ──────────────────────────────────────────────────────── */ ?>
    <?php elseif ($tab === 'buildings'): ?>
    <form method="post" action="<?= $saveUrl ?>">
        <input type="hidden" name="section" value="buildings">
        <div class="card">
            <div style="display:flex; align-items:center; justify-content:space-between; gap:1rem; margin-bottom:0.75rem;">
                <div class="card-title" style="margin:0;">Gebäude</div>
                <label style="display:flex; align-items:center; gap:0.5rem; cursor:pointer; user-select:none; font-size:0.82rem; color:var(--text-dim);">
                    <input type="checkbox" id="toggle-all-buildings"
                           style="width:16px; height:16px; accent-color:var(--accent);"
                           onclick="document.querySelectorAll('input.cb-building').forEach(cb=>cb.checked=this.checked)">
                    Alle an/aus
                </label>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); gap:0.5rem 1.25rem;">
                <?php foreach ($ttBuildings as $item): $key = htmlspecialchars($item['key']); $built = !empty($buildings[$item['key']]); ?>
                <label style="display:flex; align-items:center; gap:0.6rem; cursor:pointer; padding:0.3rem 0; user-select:none;">
                    <input type="hidden" name="buildings[<?= $key ?>]" value="0">
                    <input type="checkbox" class="cb-building" name="buildings[<?= $key ?>]" value="1" <?= $built ? 'checked' : '' ?>
                           style="width:16px; height:16px; accent-color:var(--accent); flex-shrink:0;">
                    <span style="font-size:0.82rem; color:<?= $built ? 'var(--text)' : 'var(--text-dim)' ?>;"><?= htmlspecialchars($item['general_name']) ?></span>
                </label>
                <?php endforeach; ?>
            </div>
            <div style="margin-top:1rem;">
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </div>
    </form>

    <?php /* ── FORSCHUNGEN ───────────────────────────────────────────────────── */ ?>
    <?php elseif ($tab === 'research'): ?>
    <form method="post" action="<?= $saveUrl ?>">
        <input type="hidden" name="section" value="research">
        <div class="card">
            <div style="display:flex; align-items:center; justify-content:space-between; gap:1rem; margin-bottom:0.75rem;">
                <div class="card-title" style="margin:0;">Forschungen</div>
                <label style="display:flex; align-items:center; gap:0.5rem; cursor:pointer; user-select:none; font-size:0.82rem; color:var(--text-dim);">
                    <input type="checkbox" id="toggle-all-research"
                           style="width:16px; height:16px; accent-color:var(--accent);"
                           onclick="document.querySelectorAll('input.cb-research').forEach(cb=>cb.checked=this.checked)">
                    Alle an/aus
                </label>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); gap:0.5rem 1.25rem;">
                <?php foreach ($ttResearch as $item): $key = htmlspecialchars($item['key']); $built = !empty($research[$item['key']]); ?>
                <label style="display:flex; align-items:center; gap:0.6rem; cursor:pointer; padding:0.3rem 0; user-select:none;">
                    <input type="hidden" name="research[<?= $key ?>]" value="0">
                    <input type="checkbox" class="cb-research" name="research[<?= $key ?>]" value="1" <?= $built ? 'checked' : '' ?>
                           style="width:16px; height:16px; accent-color:var(--accent); flex-shrink:0;">
                    <span style="font-size:0.82rem; color:<?= $built ? 'var(--text)' : 'var(--text-dim)' ?>;"><?= htmlspecialchars($item['general_name']) ?></span>
                </label>
                <?php endforeach; ?>
            </div>
            <div style="margin-top:1rem;">
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </div>
    </form>

    <?php /* ── FLOTTEN ──────────────────────────────────────────────────────── */ ?>
    <?php elseif ($tab === 'fleets'): ?>
    <?php
    $statusLabels = ['home'=>'Heimat','outbound'=>'Unterwegs','defending'=>'Verteidigt','returning'=>'Rückkehr','mission'=>'Mission'];
    $missionLabels = ['attack'=>'Angriff','defend'=>'Verteidigung','return'=>'Rückkehr'];
    $shipSum = fn($json) => array_sum(json_decode($json ?? '{}', true) ?: []);
    $shipNames = array_column($ttShips, 'general_name', 'key');
    ?>
    <?php if (empty($fleets)): ?>
        <div class="card" style="text-align:center; color:var(--text-muted); padding:2rem;">Keine Flotten-Slots vorhanden.</div>
    <?php else: ?>
    <?php foreach ($fleets as $f): ?>
    <div class="card" style="margin-bottom:1rem;">
        <div style="display:flex; align-items:center; gap:0.75rem; margin-bottom:0.75rem;">
            <span style="font-weight:700; font-size:0.9rem;">Slot <?= $f['slot_number'] ?></span>
            <span class="badge <?= $f['status']==='home'?'badge-active':($f['status']==='outbound'?'badge-maint':'badge-closed') ?>">
                <?= $statusLabels[$f['status']] ?? $f['status'] ?>
            </span>
            <?php if ($f['mission']): ?>
            <span style="font-size:0.78rem; color:var(--text-dim);"><?= $missionLabels[$f['mission']] ?? $f['mission'] ?></span>
            <?php endif; ?>
            <?php if ($f['status'] !== 'home'): ?>
            <span style="font-size:0.78rem; color:var(--gold); margin-left:auto;">
                <?= (int)$f['arrives_in_ticks'] ?> KT verbleibend
                <?php if ($f['target_name']): ?>
                    → <?= htmlspecialchars($f['target_name']) ?>
                    (<?= $f['target_sector'] ?>:<?= $f['target_system'] ?>)
                <?php endif; ?>
            </span>
            <?php endif; ?>
        </div>
        <?php $shipData = json_decode($f['ships_json'] ?? '{}', true) ?: []; ?>
        <?php if (empty($shipData) || $shipSum($f['ships_json']) === 0): ?>
            <p style="font-size:0.8rem; color:var(--text-muted); margin:0;">Keine Schiffe.</p>
        <?php else: ?>
        <div style="display:flex; flex-wrap:wrap; gap:0.4rem;">
            <?php foreach ($shipData as $type => $qty): if ($qty <= 0) continue; ?>
            <span style="font-size:0.75rem; padding:0.15rem 0.5rem; background:var(--bg-mid);
                         border:1px solid var(--border); border-radius:3px; color:var(--text-dim);">
                <?= htmlspecialchars($shipNames[$type] ?? $type) ?>: <?= number_format($qty) ?>
            </span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

    <?php endif; ?>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
