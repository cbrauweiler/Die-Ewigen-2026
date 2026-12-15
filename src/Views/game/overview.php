<?php
$pageTitle = 'Übersicht';
require ROOT . '/src/Views/game/partials/layout_start.php';

$db        = \DieEwigen\Core\Database::server($slug);
$buildings = $playerModel->buildings($player['id']);
$research  = $playerModel->research($player['id']);
$ships     = $playerModel->ships($player['id']);
$defenses  = $playerModel->defenses($player['id']);
$fleets    = $playerModel->fleets($player['id']);
$alliance  = $playerModel->alliance($player['id']);
$queue     = $playerModel->buildQueue($player['id']);

$portalDb = \DieEwigen\Core\Database::portal();
$account  = $portalDb->fetchOne("SELECT username FROM accounts WHERE id = ?", [$player['account_id']]);
$username = $player['player_name'] ?: '—';
$coord    = ($player['sector_number'] ?? '?') . ':' . ($player['system_number'] ?? '?');

$allRaces  = require ROOT . '/config/races.php';
$raceShips = $allRaces[$player['race']]['ships'] ?? [];

$tt = new \DieEwigen\Models\Techtree($player['race']);
$allBuildDefs    = $tt->all('buildings');
$allResearchDefs = $tt->all('research');

// Nur gebaute (level ≥ 1) Einträge zählen, die es im Techtree auch gibt
$builtBuildings = count(array_intersect_key(array_filter($buildings, fn($l) => $l >= 1), $allBuildDefs));
$totalBuildings = count($allBuildDefs); // alle aktiven im Techtree
$buildPct = $totalBuildings > 0 ? min(100, round($builtBuildings / $totalBuildings * 100)) : 0;

$builtResearch  = count(array_intersect_key(array_filter($research, fn($l) => $l >= 1), $allResearchDefs));
$totalResearch  = count($allResearchDefs);
$resPct = $totalResearch > 0 ? min(100, round($builtResearch / $totalResearch * 100)) : 0;

$slotNames   = [0 => 'Heimat', 1 => 'Flotte 1', 2 => 'Flotte 2', 3 => 'Flotte 3'];
$statusLabel = fn($s) => match($s) {
    'outbound'  => ['Unterwegs', 'var(--red)'],
    'defending' => ['Verteidigt', 'var(--green)'],
    'returning' => ['Rückkehr',  'var(--gold)'],
    default     => ['Stationiert','var(--text-muted)'],
};
?>

<?php
// Ankündigungen aus Portal-DB laden (letzten 5 + Pagination)
$announcePage  = max(1, (int)($_GET['apage'] ?? 1));
$announceLimit = 5;
$announceOff   = ($announcePage - 1) * $announceLimit;
$serverId      = $server['id'] ?? null;
try {
    $announcements = $portalDb->fetchAll(
        "SELECT a.id, a.subject, a.body, a.created_at, a.is_pinned, a.server_id, ac.username AS author
         FROM announcements a
         LEFT JOIN accounts ac ON ac.id = a.account_id
         WHERE a.server_id IS NULL OR a.server_id = ?
         ORDER BY a.is_pinned DESC, a.created_at DESC
         LIMIT ? OFFSET ?",
        [$serverId, $announceLimit, $announceOff]
    );
    $announceTotal = (int)($portalDb->fetchValue(
        "SELECT COUNT(*) FROM announcements WHERE server_id IS NULL OR server_id = ?",
        [$serverId]
    ) ?? 0);
} catch (\Throwable $e) {
    $announcements = [];
    $announceTotal = 0;
}
$announcePages = (int)ceil($announceTotal / $announceLimit);
?>

<div class="card" style="margin-bottom:1rem;">
    <div class="card-title" style="display:flex; align-items:center; gap:0.5rem;">
        <span>Informationen aus dem Kristallpalast</span>
    </div>

    <?php if (empty($announcements)): ?>
        <p style="color:var(--text-muted); font-size:0.82rem; margin:0;">Keine Ankündigungen vorhanden.</p>
    <?php else: ?>

    <?php
    // Servernamen für Ankündigungen voraufladen
    $serverNames = [];
    try {
        $srvRows = $portalDb->fetchAll("SELECT id, name FROM servers");
        foreach ($srvRows as $sr) $serverNames[$sr['id']] = $sr['name'];
    } catch (\Throwable $e) {}
    ?>
    <div style="display:flex; flex-direction:column; gap:0;">
    <?php foreach ($announcements as $i => $ann):
        $detailId = 'ann-' . $ann['id'];
        $srvLabel = $ann['server_id'] ? ($serverNames[$ann['server_id']] ?? 'Server '.$ann['server_id']) : 'ALL';
    ?>
        <div style="border-top:<?= $i > 0 ? '1px solid var(--border)' : 'none' ?>; padding:0.5rem 0;">
            <!-- Klickbare Kopfzeile -->
            <div onclick="toggleAnn('<?= $detailId ?>')"
                 style="display:flex; align-items:center; gap:0.5rem; cursor:pointer; user-select:none;">
                <?php if ($ann['is_pinned']): ?>
                <span style="color:var(--gold); font-size:0.8rem;" title="Angeheftet">📌</span>
                <?php endif; ?>
                <span style="font-size:0.82rem; white-space:nowrap; color:var(--text-muted);">
                    <?= date('d.m.Y H:i', strtotime($ann['created_at'])) ?>
                </span>
                <span style="font-size:0.7rem; font-weight:600; padding:0.1rem 0.35rem; border-radius:3px; white-space:nowrap;
                             background:<?= $ann['server_id'] ? 'rgba(74,158,255,0.12)' : 'rgba(240,180,41,0.12)' ?>;
                             color:<?= $ann['server_id'] ? 'var(--accent)' : 'var(--gold)' ?>;">
                    <?= htmlspecialchars($srvLabel) ?>
                </span>
                <span style="color:var(--text-muted); font-size:0.82rem;">|</span>
                <span style="font-weight:600; font-size:0.85rem; flex:1; color:var(--text);"><?= htmlspecialchars($ann['subject']) ?></span>
                <span id="<?= $detailId ?>-icon" style="color:var(--text-muted); font-size:0.75rem; margin-left:0.3rem; transition:transform 0.2s;">▼</span>
            </div>
            <!-- Ausklappbarer Body -->
            <div id="<?= $detailId ?>"
                 style="display:none; margin-top:0.5rem;
                        font-size:0.82rem; color:var(--text-dim); line-height:1.6;
                        padding:0.5rem 0.75rem;
                        background:var(--bg-mid); border-radius:4px;
                        border-left:2px solid var(--accent);"><?= nl2br(htmlspecialchars(trim($ann['body']))) ?></div>
        </div>
    <?php endforeach; ?>
    </div>

    <?php if ($announcePages > 1): ?>
    <div style="display:flex; gap:0.4rem; justify-content:center; margin-top:0.75rem; padding-top:0.5rem; border-top:1px solid var(--border);">
        <?php for ($pg = 1; $pg <= $announcePages; $pg++): ?>
        <a href="?apage=<?= $pg ?>"
           style="padding:0.25rem 0.6rem; border-radius:3px; font-size:0.78rem; text-decoration:none;
                  background:<?= $pg===$announcePage?'var(--accent)':'var(--bg-mid)' ?>;
                  color:<?= $pg===$announcePage?'#000':'var(--text-dim)' ?>;
                  border:1px solid <?= $pg===$announcePage?'var(--accent)':'var(--border)' ?>;">
            <?= $pg ?>
        </a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

    <?php endif; ?>
</div>

<?php
// Umfragen (global + dieser Server), Core\Polls
$polls = \DieEwigen\Core\Polls::forAccount($portalDb, (int)($player['account_id'] ?? 0), (int)($server['id'] ?? 0));
$pollReturn = '/game/' . $slug . '/overview';
require ROOT . '/src/Views/partials/polls_card.php';
?>

<script>
function toggleAnn(id) {
    const el   = document.getElementById(id);
    const icon = document.getElementById(id + '-icon');
    const open = el.style.display !== 'none';
    el.style.display   = open ? 'none' : 'block';
    icon.textContent   = open ? '▼' : '▲';
}
</script>

<div class="ov-grid">

<!-- ═══ SPALTE 1: Status + Einstellungen ════════════════════════════════════ -->
<div class="card ov-card">
    <div class="card-title">Server</div>
    <?php
    $brActive  = !empty($server['battleround_active']);
    $ticksOn   = (int)($server['ticks_enabled'] ?? 1) === 1;
    $brStartAt = $server['battleround_start_at']  ?? null;
    $nrStartAt = $server['next_round_start_at']   ?? null;
    $brEndAt   = $server['battleround_end_at']    ?? null;
    $fmtDt     = fn(?string $dt) => $dt ? date('d.m.Y H:i', strtotime($dt)) : null;

    if ($ticksOn) {
        $tickStateLabel = 'Ticks aktiv';
        $tickStateColor = 'var(--neon-green)';
        $tickHint       = null;
    } else {
        $tickStateLabel = 'Ticks gestoppt';
        $tickStateColor = 'var(--red)';
        if ($nrStartAt) {
            $tickHint = 'Neue Runde startet ' . $fmtDt($nrStartAt);
        } elseif ($brStartAt) {
            $tickHint = 'Battleround startet ' . $fmtDt($brStartAt);
        } else {
            $tickHint = 'Kein Auto-Start geplant';
        }
    }
    ?>
    <div class="ov-info" style="margin-bottom:1rem;">
        <div class="ov-row">
            <span class="ov-lbl">Runde</span>
            <span style="font-weight:600; color:<?= $brActive ? 'var(--gold)' : 'var(--accent)' ?>;">
                <?= $brActive ? '⚔ Battleround' : 'Normal' ?>
            </span>
        </div>
        <div class="ov-row">
            <span class="ov-lbl">Ticks</span>
            <span style="font-weight:600; color:<?= $tickStateColor ?>;"><?= $tickStateLabel ?></span>
        </div>
        <?php if ($tickHint): ?>
        <div class="ov-row">
            <span class="ov-lbl">&nbsp;</span>
            <span style="font-size:0.75rem; color:var(--text-muted);"><?= htmlspecialchars($tickHint) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($brActive && $brEndAt): ?>
        <div class="ov-row">
            <span class="ov-lbl">Ende</span>
            <span style="font-size:0.78rem; color:var(--text-dim);"><?= $fmtDt($brEndAt) ?></span>
        </div>
        <?php endif; ?>
    </div>

    <div class="ov-section-title" style="margin-top:0.75rem; margin-bottom:0.4rem;">Einstellungen</div>
    <?php $wt = (int)($serverCfg['wt_interval']??60); $kt = (int)($serverCfg['kt_interval']??15); ?>
    <div class="ov-info" style="margin-bottom:1rem;">
        <div class="ov-row"><span class="ov-lbl">Galaxie</span><span><?= htmlspecialchars($server['galaxy_name']) ?></span></div>
        <div class="ov-row"><span class="ov-lbl">WT</span><span>alle <?= $wt ?> Min.</span></div>
        <div class="ov-row"><span class="ov-lbl">KT</span><span>alle <?= $kt ?> Min.</span></div>
        <div class="ov-row"><span class="ov-lbl">Spieler</span><span><?= $total - $npcCount ?></span></div>
        <div class="ov-row"><span class="ov-lbl">Gespielte WT</span><span><?= number_format($playedWt) ?></span></div>
        <div class="ov-row"><span class="ov-lbl">Gespielte KT</span><span><?= number_format($playedKt) ?></span></div>
    </div>

    <!-- NPCs + Kampfsystem (Texte: Core\ServerInfo) -->
    <div class="ov-section-title" style="margin-top:0.75rem; margin-bottom:0.4rem;">NPCs</div>
    <div class="ov-info" style="margin-bottom:1rem;">
        <?php if ($npcInfo['active']): ?>
        <div class="ov-row"><span class="ov-lbl">Anzahl</span><span><?= $npcInfo['count'] ?></span></div>
        <div class="ov-row"><span class="ov-lbl">Schwierigkeit</span><span><?= htmlspecialchars($npcInfo['difficulty']) ?></span></div>
        <div class="ov-row"><span class="ov-lbl">Angriffe</span><span><?= $npcInfo['attacks'] ?></span></div>
        <?php else: ?>
        <div class="ov-row"><span class="ov-lbl">Anzahl</span><span>Keine</span></div>
        <?php endif; ?>
    </div>
    <div class="ov-section-title" style="margin-top:0.75rem; margin-bottom:0.4rem;">Kampfsystem</div>
    <div class="ov-info" style="margin-bottom:1rem;">
        <div class="ov-row"><span class="ov-lbl">Feuerverteilung</span><span title="<?= htmlspecialchars($combatInfo['hint']) ?>"><?= $combatInfo['mode'] ?></span></div>
        <div class="ov-row"><span class="ov-lbl">Einheitenwerte</span><span title="<?= htmlspecialchars($combatInfo['values_hint']) ?>"><?= htmlspecialchars($combatInfo['values']) ?></span></div>
        <div style="font-size:0.75rem; color:var(--text-dim); line-height:1.4; margin-top:0.3rem;"><?= htmlspecialchars($combatInfo['hint']) ?></div>
    </div>

    <!-- Siegbedingungen -->
    <?php
    $vicMode = $serverCfg['victory_mode'] ?? 'points';
    $vicVal  = (int)($serverCfg['victory_value'] ?? 0);
    $vicPts  = (int)($serverCfg['victory_erhabener_pts'] ?? 0);
    $vicWts  = (int)($serverCfg['victory_erhabener_kts'] ?? 0);
    ?>
    <div class="ov-section-title" style="margin-top:0.75rem; margin-bottom:0.4rem;">Siegbedingung</div>
    <div class="ov-info">
        <div class="ov-row">
            <span class="ov-lbl">Modus</span>
            <span style="font-weight:600;"><?= $vicMode === 'ticks' ? 'Spielzeit (WT)' : 'Punkte' ?></span>
        </div>
        <?php if ($vicVal > 0): ?>
        <div class="ov-row">
            <span class="ov-lbl"><?= $vicMode === 'ticks' ? 'Max. WT' : 'Ziel-Punkte' ?></span>
            <span style="color:var(--gold); font-weight:600;"><?= number_format($vicVal) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($vicPts > 0): ?>
        <div class="ov-row">
            <span class="ov-lbl">Punktegrenze</span>
            <span style="color:var(--gold); font-weight:600;"><?= number_format($vicPts) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($vicWts > 0): ?>
        <div class="ov-row">
            <span class="ov-lbl">Haltezeit</span>
            <span style="color:var(--gold); font-weight:600;"><?= number_format($vicWts, 0, ",", ".") ?> WT</span>
        </div>
        <?php endif; ?>
        <?php if ($erhabenerId): ?>
        <div class="ov-row">
            <span class="ov-lbl">Erhabener</span>
            <span style="color:var(--gold); font-weight:700;">
                <?php
                $erh = $db->fetchOne("SELECT p.player_name FROM players p JOIN erhabener e ON e.player_id=p.id WHERE e.active=1 LIMIT 1");
                echo htmlspecialchars($erh['player_name'] ?? '—');
                ?>
                <?php if ($erhabenerRemaining !== null): ?>
                <span style="font-size:0.7rem; color:var(--text-muted);">(noch <?= $erhabenerRemaining ?> WT)</span>
                <?php endif; ?>
            </span>
        </div>
        <?php endif; ?>
        <?php if (!$erhabenerId && $vicPts > 0): ?>
        <div class="ov-row">
            <span class="ov-lbl">Erhabener</span>
            <span class="text-muted" style="font-size:0.78rem;">Noch keiner</span>
        </div>
        <?php endif; ?>
    </div>
</div>
<!-- ═══ SPALTE 2: Mein System ══════════════════════════════════════════════ -->
<div class="card ov-card">
    <div class="card-title">Mein System</div>

    <!-- Kompakte Info-Zeilen -->
    <div class="ov-info">
        <div class="ov-row">
            <span class="ov-lbl">Koordinaten</span>
            <span><span class="coord-badge coord-badge-lg"><?= $coord ?></span></span>
        </div>
        <div class="ov-row">
            <span class="ov-lbl">Spieler</span>
            <span style="font-weight:600;"><?= htmlspecialchars($username) ?></span>
        </div>
        <div class="ov-row">
            <span class="ov-lbl">Rasse</span>
            <span style="color:var(--race-<?= $player['race'] ?>); font-weight:600;"><?= htmlspecialchars($raceConfig['name']) ?></span>
        </div>
        <div class="ov-row">
            <span class="ov-lbl">Allianz</span>
            <?php if ($alliance): ?>
                <span><span style="color:var(--accent);">[<?= htmlspecialchars($alliance['tag']) ?>]</span> <?= htmlspecialchars($alliance['name']) ?></span>
            <?php else: ?><span class="text-muted">Keine</span><?php endif; ?>
        </div>
        <div class="ov-row">
            <span class="ov-lbl">Punkte</span>
            <span style="font-weight:700; color:var(--gold);"><?= number_format($player['points']) ?></span>
        </div>
        <div class="ov-row">
            <span class="ov-lbl">Kollektoren</span>
            <span style="font-weight:600; color:var(--accent);"><?= number_format($collectors) ?></span>
        </div>
        <div class="ov-row">
            <span class="ov-lbl">Rang</span>
            <span><span class="rank-badge-neon" <?= ($erhabenerId && $player['id']===$erhabenerId) ? 'style="border-color:var(--gold);color:var(--gold);"' : '' ?>><?= htmlspecialchars(($erhabenerId && $player['id']===$erhabenerId) ? 'Der Erhabene' : $myRank) ?></span></span>
        </div>
    </div>

    <!-- Fortschritt -->
    <div class="ov-section-title" style="margin-top:0.875rem; margin-bottom:0.4rem;">Fortschritt</div>
    <div class="ov-progress">
        <div class="ov-prog-row">
            <span class="ov-prog-lbl">Gebäude</span>
            <div class="progress-bar-wrap"><div class="progress-bar-fill" style="width:<?= $buildPct ?>%"></div></div>
            <span class="ov-prog-pct"><?= $builtBuildings ?>/<?= $totalBuildings ?></span>
        </div>
        <div class="ov-prog-row">
            <span class="ov-prog-lbl">Forschung</span>
            <div class="progress-bar-wrap"><div class="progress-bar-fill" style="width:<?= $resPct ?>%"></div></div>
            <span class="ov-prog-pct"><?= $builtResearch ?>/<?= $totalResearch ?></span>
        </div>
    </div>

</div><!-- .ov-card (Mein System) -->
<!-- ═══ SPALTE 3: Militär ══════════════════════════════════════════════════ -->
<div class="card ov-card">
    <div class="card-title">Militär</div>
    <div class="ov-section-title" style="margin-top:0.75rem;">Schiffsübersicht</div>
    <?php
    // Alle Schiffe aller Flotten zusammenrechnen
    $allShipTotals = [];
    foreach ($fleets as $fleet) {
        $sd = json_decode($fleet['ships_json'] ?? '{}', true) ?: [];
        foreach ($sd as $t => $q) {
            $allShipTotals[$t] = ($allShipTotals[$t] ?? 0) + (int)$q;
        }
    }
    // Nach Techtree-Reihenfolge sortieren
    $ttShips = new \DieEwigen\Models\Techtree($player['race']);
    $shipDefs = $ttShips->all('ships');
    ?>
    <?php if (empty($allShipTotals) || array_sum($allShipTotals) === 0): ?>
        <span class="text-muted text-sm">Keine Schiffe vorhanden</span>
    <?php else: ?>
    <div style="font-size:0.78rem;">
        <?php foreach ($shipDefs as $key => $def):
            $qty = (int)($allShipTotals[$key] ?? 0);
            if ($qty <= 0) continue;
        ?>
        <div style="display:flex; align-items:baseline; gap:0.5rem; padding:0.2rem 0; border-bottom:1px solid rgba(30,45,80,0.3);">
            <span style="flex:1; min-width:0; color:var(--text-dim); word-break:break-word; overflow-wrap:anywhere;"><?= htmlspecialchars($def['name']) ?></span>
            <span style="flex-shrink:0; font-weight:600; color:var(--accent); white-space:nowrap;"><?= number_format($qty) ?></span>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="ov-section-title" style="margin-top:0.75rem;">Verteidigung</div>
    <?php $activeDefenses = array_filter($defenses, fn($q) => $q > 0); ?>
    <?php if (empty($activeDefenses)): ?>
        <span class="text-muted text-sm">Keine Anlagen</span>
    <?php else: ?>
    <?php $ttDef = new \DieEwigen\Models\Techtree($player['race']); ?>
    <div style="font-size:0.78rem; margin-top:0.3rem;">
        <?php foreach ($activeDefenses as $type => $qty): ?>
        <div style="display:flex; align-items:baseline; gap:0.5rem; padding:0.2rem 0; border-bottom:1px solid rgba(30,45,80,0.3);">
            <span style="flex:1; min-width:0; color:var(--text-dim); word-break:break-word; overflow-wrap:anywhere;"><?= htmlspecialchars($ttDef->name('defenses', $type) ?: $type) ?></span>
            <span style="flex-shrink:0; font-weight:600; color:var(--accent); white-space:nowrap;"><?= number_format($qty) ?></span>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>


</div><!-- .ov-grid -->

<!-- ═══ FORTSCHRITTSBELOHNUNGEN (Original: Errungenschaften) ══════════════════ -->
<?php if (!empty($progressGoals)):
    $pgNf = fn($n) => number_format((int)$n, 0, ',', '.');
?>
<div class="card pg-card">
    <div class="card-title">Fortschrittsbelohnungen</div>
    <div class="pg-grid">
    <?php foreach ($progressGoals as $g):
        $state = $g['unlocked'] === 0 ? 'locked' : ($g['stage'] >= $g['unlocked'] ? 'done' : 'open'); ?>
        <details class="pg-goal pg-<?= $state ?>">
            <summary title="<?= htmlspecialchars($g['description']) ?>">
                <span class="pg-stage" title="Stufe erledigt / freigeschaltet (von <?= (int)$g['total'] ?>)"><?= (int)$g['stage'] ?>/<?= (int)$g['unlocked'] ?></span>
                <span class="pg-body">
                    <span class="pg-head">
                        <span class="pg-name"><?= htmlspecialchars($g['name']) ?></span>
                        <span class="pg-val"><?= $g['unlocked'] > 0 ? $pgNf($g['value']) . ' / ' . $pgNf($g['cap']) : 'noch nicht freigeschaltet' ?></span>
                    </span>
                    <span class="progress-bar-wrap pg-bar"><span class="progress-bar-fill" style="width:<?= $g['pct'] ?>%"></span></span>
                    <?php if ($g['next'] && $g['stage'] < $g['unlocked']): ?>
                        <span class="pg-next">Nächste Stufe bei <?= $pgNf($g['next']['target']) ?>: +<?= $pgNf($g['next']['amount']) ?> <?= htmlspecialchars(\DieEwigen\Core\ProgressRewards::rewardLabel($g['next'])) ?></span>
                    <?php elseif ($g['next']): ?>
                        <span class="pg-next">Nächste Stufe frei ab WT <?= $pgNf($g['next']['unlock_wt']) ?></span>
                    <?php else: ?>
                        <span class="pg-next">Alle Stufen erreicht</span>
                    <?php endif; ?>
                </span>
            </summary>
            <div class="pg-detail">
                <?php if ($g['description'] !== ''): ?><p><?= htmlspecialchars($g['description']) ?></p><?php endif; ?>
                <table class="pg-stages">
                    <thead><tr><th>Stufe</th><th class="num">Zielwert</th><th class="num">Belohnung</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($g['stages'] as $i => $st): ?>
                        <tr class="pg-st-<?= $st['state'] ?>">
                            <td><?= $i + 1 ?></td>
                            <td class="num"><?= $pgNf($st['target']) ?></td>
                            <td class="num"><?= $pgNf($st['amount']) ?> <?= htmlspecialchars(\DieEwigen\Core\ProgressRewards::rewardLabel($st)) ?></td>
                            <td><?= match ($st['state']) { 'done' => '✓ erledigt', 'open' => 'freigeschaltet', default => 'frei ab WT ' . $pgNf($st['unlock_wt']) } ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    <?php endforeach; ?>
    </div>
    <div class="pg-legend">Stufe: erledigt / freigeschaltet. Weitere Stufen werden im Lauf der Runde freigeschaltet, Belohnungen automatisch gutgeschrieben. Antippen zeigt alle Stufen.</div>
</div>
<?php endif; ?>

<!-- ═══ BAUWARTESCHLANGE ══════════════════════════════════════════════════════ -->
<?php if (!empty($queue)):
    $tt2 = new \DieEwigen\Models\Techtree($player['race']);
?>
<div class="card" style="margin-top:1rem;">
    <div class="ov-section-title" style="margin-bottom:0.5rem;">Bauwarteschlange</div>
    <div style="display:flex; flex-direction:column; gap:0.25rem;">
        <?php foreach (\DieEwigen\Core\BuildQueue::grouped($queue) as $q):
            $qCat  = $q['type'] === 'building' ? 'buildings' : ($q['type'] === 'research' ? 'research' : $q['type']);
            $qName = match($q['type']) {
                'collector' => 'Kollektor',
                'probe'     => 'Sonde',
                'agent'     => 'Agent',
                'ship'      => ($tt2->name('ships', $q['item_type']) ?: $q['item_type']),
                'defense'   => ($tt2->name('defenses', $q['item_type']) ?: $q['item_type']),
                default     => ($tt2->name($qCat, $q['item_type']) ?: $q['item_type']),
            };
            $qBadge = match($q['type']) {
                'probe', 'agent' => 'Intel',
                default          => ucfirst($q['type']),
            };
            $qScore = 0;
            if ($q['type'] === 'collector') {
                $qScore = (int)($serverCfg['points_per_collector'] ?? 150) * (int)$q['quantity'];
            } elseif (in_array($q['type'], ['building','research'])) {
                $def2 = $tt2->get($qCat, $q['item_type']);
                $qScore = ($def2['score'] ?? 0);
            } elseif (in_array($q['type'], ['ship','defense'])) {
                $def2 = $tt2->get($q['type'].'s', $q['item_type']);
                $qScore = ($def2['score'] ?? 0) * (int)$q['quantity'];
            }
        ?>
        <?php
        $qPct = $q['ticks_total'] > 0 ? round((1 - $q['ticks_remaining']/$q['ticks_total'])*100) : 0;
        $qBadgeDe = match($q['type']) {
            'building'  => 'Gebäude',
            'research'  => 'Forschung',
            'ship'      => 'Schiff',
            'defense'   => 'Verteidigung',
            'collector' => 'Kollektor',
            'probe'     => 'Sonde',
            'agent'     => 'Agent',
            default     => ucfirst($q['type']),
        };
        ?>
        <div style="display:flex; align-items:center; gap:0.5rem; padding:0.3rem 0; border-bottom:1px solid rgba(30,45,80,0.2); font-size:0.78rem;">
            <span class="queue-type-badge" style="flex-shrink:0; min-width:72px; text-align:center;"><?= $qBadgeDe ?></span>
            <span style="flex:1; color:var(--text-dim); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                <?= htmlspecialchars($qName) ?><?= $q['quantity'] > 1 ? ' ×'.number_format($q['quantity']) : '' ?>
            </span>
            <?php if ($qScore > 0): ?>
            <span style="font-size:0.68rem; color:var(--gold); white-space:nowrap;">+<?= number_format($qScore) ?> Pkt</span>
            <?php endif; ?>
            <div class="progress-bar-wrap" style="width:70px; margin:0; flex-shrink:0;">
                <div class="progress-bar-fill" style="width:<?= $qPct ?>%;"></div>
            </div>
            <span style="color:var(--gold); font-weight:600; flex-shrink:0; min-width:42px; text-align:right;"><?= $q['ticks_remaining'] ?> WT</span>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
