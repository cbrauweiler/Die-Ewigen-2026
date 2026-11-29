<?php
$pageTitle = 'Geheimdienst';
require ROOT . '/src/Views/game/partials/layout_start.php';

$allRaces = require ROOT . '/config/races.php';
$cfg      = $serverCfg;
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<?php if (!$hasGeheimdienst): ?>
<div class="card">
    <div class="alert alert-info">
        Du benötigst das Gebäude <strong>Geheimdienst</strong> um Spionage-Missionen durchzuführen.
    </div>
</div>
<?php else: ?>

<!-- Bauwarteschlange Geheimdienst -->
<?php if (!empty($buildQueue)): ?>
<div class="card" style="margin-bottom:1rem; padding:0.75rem 1rem;">
    <div style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.08em; margin-bottom:0.4rem;">Im Bau</div>
    <?php foreach ($buildQueue as $q):
        $label = $q['type'] === 'probe' ? 'Sonde' : 'Agent';
        $pct   = $q['ticks_total'] > 0 ? round((1 - $q['ticks_remaining']/$q['ticks_total'])*100) : 0;
    ?>
    <div style="display:flex; align-items:center; gap:0.5rem; font-size:0.78rem; padding:0.3rem 0; border-bottom:1px solid rgba(30,45,80,0.3);">
        <span class="queue-type-badge" style="min-width:72px; text-align:center;"><?= $label ?></span>
        <span style="flex:1; color:var(--text-dim);">×<?= number_format($q['quantity']) ?></span>
        <div class="progress-bar-wrap" style="width:70px; margin:0; flex-shrink:0;"><div class="progress-bar-fill" style="width:<?= $pct ?>%;"></div></div>
        <span style="color:var(--gold); font-weight:600; min-width:42px; text-align:right;"><?= $q['ticks_remaining'] ?> WT</span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ═══ 1. SONDE ════════════════════════════════════════════════════════════ -->
<div class="card" style="margin-bottom:1.25rem;">
    <div style="display:flex; align-items:center; justify-content:space-between; gap:0.75rem; margin-bottom:0.75rem;">
        <div class="card-title" style="margin:0;">Sonde</div>
        <div style="display:flex; align-items:baseline; gap:0.4rem;">
            <span style="font-size:1.9rem; font-weight:700; color:var(--accent); line-height:1;"><?= number_format($probes) ?></span>
            <span style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.08em;">im Bestand</span>
        </div>
    </div>
    <p class="text-sm text-dim" style="margin-bottom:0.875rem;">
        Sendet eine Sonde zu einem Ziel und liefert rudimentäre Daten.
        Sonden kehren nicht zurück.
        <br />Entdeckung abhängig von den Scannern des Ziels (Weltraum 15&nbsp;%, Tachyon 30&nbsp;%, Neutron 45&nbsp;%).
    </p>

    <?php if (!$hasTransmitterfeld): ?>
    <div class="alert alert-info" style="font-size:0.82rem;">
        Benötigt: <strong>Transmitter-Technologie</strong> (Forschung)
    </div>
    <?php elseif ($probes < 1): ?>
    <div class="alert alert-info" style="font-size:0.82rem;">
        Keine Sonden im Bestand. Baue zuerst Sonden im Abschnitt "Bauen".
    </div>
    <?php else: ?>
    <form method="POST" action="<?= url('/game/'.$slug.'/intel/probe') ?>">
        <div style="display:flex; gap:0.5rem; align-items:flex-end; flex-wrap:wrap;">
            <div class="form-group" style="margin:0; width:90px;">
                <label>Sektor</label>
                <input type="number" name="target_sector" value="<?= (int)explode(':', $targetCoord)[0] ?: '' ?>"
                       min="1" placeholder="1" style="text-align:center;" required>
            </div>
            <div style="padding-bottom:0.6rem; color:var(--text-muted); font-size:1.1rem;">:</div>
            <div class="form-group" style="margin:0; width:90px;">
                <label>System</label>
                <input type="number" name="target_system" value="<?= (int)(explode(':', $targetCoord)[1] ?? '') ?: '' ?>"
                       min="1" placeholder="1" style="text-align:center;" required>
            </div>
            <button type="submit" class="btn btn-primary" style="flex-shrink:0; margin-bottom:0.05rem;">
                🔭 Sonde abschicken
            </button>
        </div>
    </form>
    <?php endif; ?>
</div>

<!-- ═══ 2. AGENTEN ══════════════════════════════════════════════════════════ -->
<div class="card" style="margin-bottom:1.25rem;">
    <div style="display:flex; align-items:center; justify-content:space-between; gap:0.75rem; margin-bottom:0.75rem;">
        <div class="card-title" style="margin:0;">Agenten</div>
        <div style="display:flex; align-items:baseline; gap:0.4rem;">
            <span style="font-size:1.9rem; font-weight:700; color:#8e44ad; line-height:1;"><?= number_format($agents) ?></span>
            <span style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.08em;">im Bestand</span>
        </div>
    </div>
    <p class="text-sm text-dim" style="margin-bottom:0.875rem;">
        Erfolgsrate überlegen: <?= round((float)($cfg['agent_success_max']??0.90)*100) ?>%
        <br />Erfolgsrate unterlegen: <?= round((1.0-(float)($cfg['agent_success_max']??0.90))*100) ?>%
    </p>

    <?php if (!$hasTransmitterfeld): ?>
    <div class="alert alert-info" style="font-size:0.82rem;">
        Benötigt: <strong>Transmitter-Technologie</strong> (Forschung)
    </div>
    <?php elseif ($agents < 1): ?>
    <div class="alert alert-info" style="font-size:0.82rem;">
        Keine Agenten im Bestand. Baue zuerst Agenten im Abschnitt "Bauen".
    </div>
    <?php else: ?>
    <form method="POST" action="<?= url('/game/'.$slug.'/intel/agents') ?>">
        <div style="display:flex; gap:0.5rem; align-items:flex-end; flex-wrap:wrap; margin-bottom:0.875rem;">
            <div class="form-group" style="margin:0;">
                <label>Sektor</label>
                <input type="number" name="target_sector" value="<?= (int)explode(':', $targetCoord)[0] ?: '' ?>"
                       min="1" placeholder="1" style="width:70px; text-align:center;" required>
            </div>
            <div style="padding-bottom:0.55rem; color:var(--text-muted); font-size:1.1rem; line-height:2.2rem;">:</div>
            <div class="form-group" style="margin:0;">
                <label>System</label>
                <input type="number" name="target_system" value="<?= (int)(explode(':', $targetCoord)[1] ?? '') ?: '' ?>"
                       min="1" placeholder="1" style="width:70px; text-align:center;" required>
            </div>
            <div class="form-group" style="margin:0; flex:1; min-width:140px;">
                <label>Mission</label>
                <select name="mission">
                    <option value="messages">Nachrichten</option>
                    <option value="technology">Technologie</option>
                    <option value="fleet">Flottenaufstellung</option>
                    <option value="systemstatus">Systemstatus</option>
                    <option value="alliance">Allianz-Zugehörigkeit</option>
                </select>
            </div>
            <div class="form-group" style="margin:0; width:90px;">
                <label>Agenten</label>
                <input type="number" name="agent_count" value="<?= $agents ?>" min="1" max="<?= $agents ?>">
            </div>
            <div style="padding-bottom:0.05rem;">
                <button type="submit" class="btn btn-primary">🕵 Entsenden</button>
            </div>
        </div>

        <!-- Missions-Beschreibungen -->
        <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.875rem; padding:0.5rem 0.75rem; background:var(--bg-mid); border-radius:var(--radius);">
            <strong>Nachrichten:</strong> Systemmeldungen der letzten 24 h (ohne fremde Angriffe) ·
            <strong>Technologie:</strong> Gebaute Gebäude &amp; erforschte Technologien ·
            <strong>Flotte:</strong> Heimatflotte und Flotten 1–3 ·
            <strong>Systemstatus:</strong> Aufträge der Flotten 1–3 mit ETA ·
            <strong>Allianz:</strong> Allianz-TAG
        </div>

    </form>
    <?php endif; ?>
</div>

<!-- ═══ 3. BAUEN ════════════════════════════════════════════════════════════ -->
<div class="card" style="margin-bottom:1.25rem;">
    <div class="card-title">Bauen / Ausbilden</div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:1.25rem;">

        <?php
        $renderBuild = function (array $def, array $missing, string $type, string $label, string $color, int $maxQty) use ($slug) {
            $cost  = $def['cost']        ?? [];
            $ticks = (int)($def['build_ticks'] ?? 1);
            $name  = $def['name']        ?? $label;
            $costParts = [];
            foreach (['multiplex','dyharra','iradium','eternium','tronic'] as $r) {
                $v = (int)($cost[$r] ?? 0);
                if ($v > 0) $costParts[] = number_format($v).' '.ucfirst($r);
            }
            ?>
            <div style="background:var(--bg-mid); border:1px solid var(--border); border-radius:var(--radius); padding:0.875rem;">
                <div style="font-weight:600; color:<?= $color ?>; margin-bottom:0.5rem;"><?= htmlspecialchars($name) ?></div>
                <div style="font-size:0.75rem; color:var(--text-muted); margin-bottom:0.6rem;">
                    <?= implode(' + ', $costParts) ?: '—' ?> · <?= $ticks ?> WT
                </div>
                <?php if (!empty($missing)): ?>
                <div class="alert alert-info" style="font-size:0.75rem; padding:0.4rem 0.6rem; margin-bottom:0.5rem;">
                    Benötigt:
                    <?php foreach ($missing as $i => $m): ?>
                        <?= $i ? ' · ' : '' ?><strong><?= htmlspecialchars($m['name']) ?></strong>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <form method="POST" action="<?= url('/game/'.$slug.'/intel/build') ?>">
                    <input type="hidden" name="type" value="<?= $type ?>">
                    <div style="display:flex; gap:0.5rem; align-items:center;">
                        <input type="number" name="quantity" value="1" min="1" max="<?= $maxQty ?>"
                               style="width:80px; text-align:center;">
                        <button type="submit" class="btn btn-outline btn-sm">
                            <?= $type === 'agent' ? 'Ausbilden' : 'Bauen' ?>
                        </button>
                    </div>
                </form>
                <?php endif; ?>
            </div>
            <?php
        };
        $renderBuild($probeDef, $probeMissing, 'probe', 'Sonde', 'var(--accent)', 9999);
        $renderBuild($agentDef, $agentMissing, 'agent', 'Agent', '#8e44ad',       999999);
        ?>
    </div>

</div>

<!-- ═══ 4. LETZTE MISSIONEN (gruppiert nach Ziel, top 5) ═══════════════════ -->
<?php if (!empty($missionsByTarget)): ?>
<div class="card">
    <div class="card-title">Letzte Missionen</div>
    <p class="text-sm text-dim" style="margin-bottom:0.875rem;">
        Letzte 5 Ziele. Klick auf die Koordinate füllt Sonden- und Agenten-Formular oben.
        Klick auf den Header öffnet die Mission-Liste.
    </p>

    <?php foreach (array_slice($missionsByTarget, 0, 5, true) as $grp):
        $coord    = $grp['target_sector'].':'.$grp['target_sys_num'];
        $count    = count($grp['missions']);
        $detailId = 'mt-'.(int)$grp['target_id'];
    ?>
    <div style="border:1px solid var(--border); border-radius:var(--radius); margin-bottom:0.75rem; overflow:hidden;">
        <div style="display:flex; align-items:center; gap:0.5rem; padding:0.55rem 0.75rem; background:var(--bg-mid); flex-wrap:wrap;">
            <a href="#sonde" class="coord-badge"
               title="Sonden- und Agenten-Formular mit dieser Koordinate vorausfüllen"
               style="text-decoration:none;"
               data-sector="<?= (int)$grp['target_sector'] ?>"
               data-system="<?= (int)$grp['target_sys_num'] ?>"
               onclick="setIntelCoord(this, event)"><?= htmlspecialchars($coord) ?></a>
            <span style="font-weight:600; font-size:0.85rem; flex:1; cursor:pointer; user-select:none;"
                  onclick="toggleMt('<?= $detailId ?>')">
                <?= htmlspecialchars($grp['target_name'] ?: '—') ?>
            </span>
            <span style="font-size:0.7rem; color:var(--text-muted); cursor:pointer; user-select:none;"
                  onclick="toggleMt('<?= $detailId ?>')">
                <?= $count ?> Mission<?= $count===1?'':'en' ?>
            </span>
            <span id="<?= $detailId ?>-icon" style="color:var(--text-muted); font-size:0.75rem; cursor:pointer; margin-left:0.25rem;"
                  onclick="toggleMt('<?= $detailId ?>')">▼</span>
        </div>
        <div id="<?= $detailId ?>" style="display:none;" class="table-wrap">
        <table style="margin:0;">
            <thead>
                <tr>
                    <th>Mission</th>
                    <th style="text-align:center; width:70px;">Agenten</th>
                    <th style="text-align:center; width:120px;">Ergebnis</th>
                    <th style="width:90px;">Zeit</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($grp['missions'] as $m): ?>
            <tr>
                <td style="font-size:0.78rem;"><?= ucfirst($m['mission']) ?></td>
                <td style="text-align:center; font-size:0.78rem;"><?= $m['agents_sent'] ?: '—' ?></td>
                <td style="text-align:center;">
                    <?php if ($m['success']): ?>
                    <span style="color:var(--neon-green);">✓ Erfolg</span>
                    <?php else: ?>
                    <span style="color:var(--red);">✗ Fehlgeschlagen</span>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.72rem; color:var(--text-muted);"><?= date('d.m. H:i', strtotime($m['executed_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<script>
function toggleMt(id) {
    const el   = document.getElementById(id);
    const icon = document.getElementById(id + '-icon');
    if (!el) return;
    const open = el.style.display !== 'none';
    el.style.display = open ? 'none' : 'block';
    if (icon) icon.textContent = open ? '▼' : '▲';
}
// Füllt alle Sonden- und Agenten-Formulare mit der angeklickten Koordinate,
// ohne die Seite neu zu laden.
function setIntelCoord(el, ev) {
    if (ev) ev.preventDefault();
    const sector = el.dataset.sector;
    const system = el.dataset.system;
    document.querySelectorAll('input[name="target_sector"]').forEach(i => i.value = sector);
    document.querySelectorAll('input[name="target_system"]').forEach(i => i.value = system);
    // Sanftes Scrollen zur Sonden-Sektion, falls weiter unten geklickt wurde.
    const anchor = document.getElementById('sonde') || document.querySelector('input[name="target_sector"]');
    if (anchor) anchor.scrollIntoView({behavior: 'smooth', block: 'start'});
}
</script>
<?php endif; ?>

<?php endif; // hasGeheimdienst ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
