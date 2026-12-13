<?php
$pageTitle = 'Sektor';
$allRaces  = require ROOT . '/config/races.php';
require ROOT . '/src/Views/game/partials/layout_start.php';

$total       = count($allPlayers);
$attackLimit = (float)($serverCfg['attack_point_limit'] ?? 0.4);
$myPoints    = (int)$player['points'];
$minPoints   = (int)floor($myPoints * $attackLimit);
$maxPoints   = PHP_INT_MAX; // Kein Höchstlimit – nur Mindestpunkte

// Rang kommt direkt aus players.rank_label (wird per WT gesetzt)

// Sektor-Nummer für Navigation. sector_count beschreibt nur die Anzahl der
// Spielsektoren – Sektor 1 (Startsektor) ist zusätzlich.
$currentNum  = $viewSector ? (int)$viewSector['number'] : 1;
$sectorCount = (int)($serverCfg['sector_count'] ?? count($sectors) ?: 1);
// Blätterliste: Spielsektoren 1 … sector_count + 1 plus bewohnte Sphärensektoren (Unendlichkeitssphäre)
$navNums = range(1, $sectorCount + 1);
foreach ($sectors as $__s) if ((int)$__s['player_count'] > 0 || (int)$__s['number'] === $currentNum) $navNums[] = (int)$__s['number'];
$navNums = array_values(array_unique($navNums)); sort($navNums);
$__i = (int)array_search($currentNum, $navNums, true);
$navAt = fn(int $d) => $navNums[max(0, min(count($navNums) - 1, $__i + $d))];
$maxSectorNum = max($navNums);

// Sektornamen und Kommandant
$sectorDisplayName = $viewSector
    ? ($viewSector['sector_name'] ? htmlspecialchars($viewSector['sector_name']) : '')
    : '';
$sectorTotalPoints = 0;
foreach ($sectorPlayers as $sp) {
    $sectorTotalPoints += (int)$sp['points'];
}
?>

<!-- Sektor-Navigation -->
<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:0.75rem; flex-wrap:wrap; gap:0.75rem;">
    <div class="game-page-title" style="margin-bottom:0;">
        Sektor <?= $currentNum ?>
        <?php if ($viewSector && $player['sector_id'] === $viewSector['id']): ?>
            <span style="font-size:0.7rem; color:var(--accent); font-family:var(--font-body); font-weight:400; letter-spacing:0;">◀ Mein Sektor</span>
        <?php endif; ?>
    </div>
    <div style="display:flex; align-items:center; gap:0.4rem;">
        <a href="<?= url('/game/'.$slug.'/sector/'.$navAt(-2)) ?>" class="btn btn-outline btn-sm" style="padding:0.35rem 0.55rem;">«</a>
        <a href="<?= url('/game/'.$slug.'/sector/'.$navAt(-1)) ?>" class="btn btn-outline btn-sm" style="padding:0.35rem 0.55rem;">‹</a>
        <div style="display:flex; align-items:center; gap:0.3rem;">
            <input type="number" id="sector-input" value="<?= $currentNum ?>" min="1" max="<?= $maxSectorNum ?>"
                   style="width:3.5rem; text-align:center; padding:0.35rem 0.4rem; font-size:0.82rem;"
                   onchange="goToSector(this.value)"
                   onfocus="this.select()">
        </div>
        <a href="<?= url('/game/'.$slug.'/sector/'.$navAt(1)) ?>" class="btn btn-outline btn-sm" style="padding:0.35rem 0.55rem;">›</a>
        <a href="<?= url('/game/'.$slug.'/sector/'.$navAt(2)) ?>" class="btn btn-outline btn-sm" style="padding:0.35rem 0.55rem;">»</a>
    </div>
</div>

<?php if (!$viewSector): ?>
    <div class="card"><p class="text-dim">Sektor nicht gefunden.</p></div>
<?php else: ?>

<?php if (empty($sectorPlayers)): ?>
    <div class="card"><p class="text-dim text-sm">Dieser Sektor ist noch leer.</p></div>
<?php else: ?>

<!-- Angriffsgrenze-Legende -->
<div style="display:flex; gap:1rem; margin-bottom:0.5rem; font-size:0.7rem; color:var(--text-muted);">
    <span><span style="color:var(--neon-green);">■</span> Angreifbar</span>
    <span><span style="color:var(--red);">■</span> Geschützt</span>
    <span>Mindestpunkte Ziel: <?= round($attackLimit*100) ?>% (<?= number_format($minPoints) ?> Pkt)</span>
</div>

<div class="card" style="padding:0; overflow:hidden;">
<div class="table-wrap">
<table>
    <thead>
		<tr>
            <th colspan="6"><span style="font-size:0.9rem; font-weight:600; color:var(--text-primary);">
                <?php if ($sectorDisplayName): ?>
                    <?= $sectorDisplayName ?>
                <?php endif; ?>
            </span></th>
			<th colspan="2"><span style="font-weight:700; color:var(--gold);"><?= number_format($sectorTotalPoints) ?></span></th>
		</tr>
        <tr>
            <th style="width:60px;">System</th>
            <th style="width:80px;">Rang</th>
            <th>Spielername</th>
            <th style="width:90px;">Rasse</th>
            <th style="width:75px;">Allianz</th>
            <th style="text-align:right; width:90px;">Kollektoren</th>
            <th style="text-align:right; width:100px;">Punkte</th>
            <th style="text-align:center; width:80px;">Aktionen</th>
        </tr>
    </thead>
    <tbody>
    <?php
    // Wir brauchen den Account-Usernamen – aus portal DB holen
    $portalDb   = \DieEwigen\Core\Database::portal();
    $accountIds = array_column($sectorPlayers, 'account_id');
    $usernames  = [];
    if ($accountIds) {
        $placeholders = implode(',', array_fill(0, count($accountIds), '?'));
        $accounts = $portalDb->fetchAll(
            "SELECT id, username FROM accounts WHERE id IN ($placeholders)",
            $accountIds
        );
        foreach ($accounts as $a) $usernames[$a['id']] = $a['username'];
    }
    $isOwnSector = $viewSector && $player['sector_id'] === $viewSector['id'];
    // Rassen-Sichtbarkeit (Allianz, eigener Sektor außer Sektor 1, Sonde)
    $raceVis = new \DieEwigen\Core\RaceVisibility($db, (int)$player['id']);
    $raceVis->preload(array_column($sectorPlayers, 'id'));

    // ── Allianz-Spalte ──────────────────────────────────────────────────────
    // Meine Allianz + Diplomatie
    $myAllianceId = null;
    $diplomacyMap = []; // other_alliance_id => 'allied'|'enemy'
    $myAmRow = $db->fetchOne(
        "SELECT a.id FROM alliances a JOIN alliance_members am ON am.alliance_id = a.id WHERE am.player_id = ?",
        [$player['id']]
    );
    if ($myAmRow) {
        $myAllianceId = (int)$myAmRow['id'];
        $dipRows = $db->fetchAll(
            "SELECT alliance_id, target_alliance_id, type FROM alliance_diplomacy
             WHERE (alliance_id = ? OR target_alliance_id = ?) AND accepted = 1",
            [$myAllianceId, $myAllianceId]
        );
        foreach ($dipRows as $d) {
            $other = ((int)$d['alliance_id'] === $myAllianceId)
                ? (int)$d['target_alliance_id']
                : (int)$d['alliance_id'];
            $diplomacyMap[$other] = $d['type'] === 'treaty' ? 'allied' : 'enemy';
        }
    }

    // Allianz-TAGs aller Sektor-Spieler (Live-Daten)
    $sectorAllianceMap = []; // player_id => ['id' => ..., 'tag' => ...]
    if (!empty($sectorPlayers)) {
        $targetIds2    = array_column($sectorPlayers, 'id');
        $placeholders2 = implode(',', array_fill(0, count($targetIds2), '?'));
        $allyRows = $db->fetchAll(
            "SELECT am.player_id, a.id AS alliance_id, a.tag
             FROM alliance_members am JOIN alliances a ON a.id = am.alliance_id
             WHERE am.player_id IN ($placeholders2)",
            $targetIds2
        );
        foreach ($allyRows as $r) {
            $sectorAllianceMap[(int)$r['player_id']] = ['id' => (int)$r['alliance_id'], 'tag' => $r['tag']];
        }
        // Agent-Intel (type='alliance')
        $agentAllianceReports = [];
        $agentRows = $db->fetchAll(
            "SELECT target_id, data FROM intel_reports
             WHERE owner_id = ? AND target_id IN ($placeholders2) AND type = 'alliance'",
            array_merge([$player['id']], $targetIds2)
        );
        foreach ($agentRows as $r) {
            $d = json_decode($r['data'], true);
            if (!empty($d['alliance']['tag'])) {
                $agentAllianceReports[(int)$r['target_id']] = $d['alliance']['tag'];
            }
        }
    } else {
        $agentAllianceReports = [];
    }
    // ────────────────────────────────────────────────────────────────────────

    foreach ($sectorPlayers as $sp):
        $rank      = ($erhabenerId && $sp['id'] === $erhabenerId) ? 'Der Erhabene' : ($sp['rank_label'] ?? 'Omega');
        $isMe      = $sp['id'] === $player['id'];
        $pts       = (int)$sp['points'];
        $username  = $sp['player_name'] ?? '—';
        $sysNum    = $sp['system_number'];
        $coord     = $currentNum.':'.$sysNum;

        // Rasse sichtbar: selbst, eigene Allianz, eigener Sektor (nicht Sektor 1) oder per Sonde
        $knownRace = $raceVis->race((int)$sp['id'], $sp['race']);
        $raceName = $knownRace ? ($allRaces[$knownRace]['name'] ?? $knownRace) : '?';
        $raceAbbr = ['eternal' => 'E', 'ishtar' => 'I', 'ktharr' => 'K', 'ztahara' => 'Z'];

        // Allianz-Spalte bestimmen
        $spId          = (int)$sp['id'];
        $liveAlly      = $sectorAllianceMap[$spId] ?? null; // ['id'=>..,'tag'=>..]
        $agentAllyTag  = $agentAllianceReports[$spId] ?? null;
        $showAllyTag   = null;  // TAG-String oder null
        $allyDiplo     = null;  // 'self'|'allied'|'enemy'|null

        if ($isMe || $isOwnSector) {
            // Immer sichtbar: eigener Spieler und Sektorkollegen
            if ($liveAlly) {
                $showAllyTag = $liveAlly['tag'];
                if ($liveAlly['id'] === $myAllianceId) $allyDiplo = 'self';
                elseif (isset($diplomacyMap[$liveAlly['id']])) $allyDiplo = $diplomacyMap[$liveAlly['id']];
            }
        } elseif ($liveAlly) {
            // Andere Sektoren: sichtbar wenn selbe Allianz oder diplomatische Beziehung
            if ($liveAlly['id'] === $myAllianceId) {
                $showAllyTag = $liveAlly['tag'];
                $allyDiplo   = 'self';
            } elseif (isset($diplomacyMap[$liveAlly['id']])) {
                $showAllyTag = $liveAlly['tag'];
                $allyDiplo   = $diplomacyMap[$liveAlly['id']];
            } elseif ($agentAllyTag !== null) {
                $showAllyTag = $agentAllyTag; // Intel-Bericht, aber live-Daten vorhanden → immer TAG anzeigen
                $allyDiplo   = null;
            }
        } elseif ($agentAllyTag !== null) {
            // Nur Intel-Bericht vorhanden (kein Live-Match)
            $showAllyTag = $agentAllyTag;
            $allyDiplo   = null;
        }

        $allyColor = match($allyDiplo) {
            'self'   => 'var(--accent)',
            'allied' => '#4ade80',
            'enemy'  => '#f87171',
            default  => 'var(--text-muted)',
        };

        if ($isMe) $ptColor = 'var(--gold)';
        elseif ($myPoints === 0) $ptColor = 'var(--text-dim)';
        elseif ($pts >= $minPoints) $ptColor = 'var(--neon-green)';
        else $ptColor = 'var(--red)';
    ?>
    <?php
        // SK leuchtend grün, BK leuchtend rot — bei Personalunion gewinnt SK.
        $skId = (int)($viewSector['commander_id'] ?? 0);
        $bkId = (int)($viewSector['base_commander_id'] ?? 0);
        $coordRoleStyle = '';
        $coordRoleTitle = '';
        if ($skId === (int)$sp['id']) {
            $coordRoleStyle = ' style="color:var(--neon-green); border-color:var(--neon-green); background:rgba(57,255,110,0.12); text-shadow:0 0 6px rgba(57,255,110,0.6);"';
            $coordRoleTitle = ' title="Sektorkommandant"';
        } elseif ($bkId === (int)$sp['id']) {
            $coordRoleStyle = ' style="color:var(--red); border-color:var(--red); background:rgba(231,76,60,0.12); text-shadow:0 0 6px rgba(231,76,60,0.6);"';
            $coordRoleTitle = ' title="Basiskommandant"';
        }
    ?>
    <tr style="<?= $isMe ? 'background:rgba(74,158,255,0.04);' : '' ?>">
        <td>
            <span class="coord-badge"<?= $coordRoleStyle ?><?= $coordRoleTitle ?>><?= $sysNum ?></span>
        </td>
        <td><span class="rank-badge-neon" <?= ($erhabenerId && $sp['id']===$erhabenerId) ? 'style="background:rgba(255,215,0,0.15); border-color:var(--gold); color:var(--gold);"' : '' ?>><?= htmlspecialchars($rank) ?></span></td>
        <td>
            <?php
            // Online-Indikator nur bei Sektorkollegen (eigener Sektor) sichtbar.
            $isOnline = $isOwnSector
                && !empty($sp['last_active'])
                && strtotime($sp['last_active']) > time() - 300;
            // Urlaubsmodus: vacation_started_at (manuell, unbefristet)
            // ODER vacation_until in der Zukunft (Sanktion).
            $onVacation = !empty($sp['vacation_started_at'])
                || (!empty($sp['vacation_until']) && strtotime($sp['vacation_until']) > time());
            $onDeletion  = !empty($sp['deletion_at']);
            $displayName = htmlspecialchars($username);
            if ($onDeletion)      $displayName = '{' . $displayName . '}';
            elseif ($onVacation)  $displayName = '(' . $displayName . ')';
            ?>
            <div style="font-weight:<?= $isMe?'600':'400' ?>; color:<?= $isMe?'var(--accent)':'var(--text-primary)' ?>;">
                <?php if ($isMe): ?><?= $displayName ?><?php else: ?><a href="<?= url('/game/'.$slug.'/intel?dossier='.(int)$sp['id']) ?>" class="hf-name-link" title="Geheimdienstinformationen über <?= htmlspecialchars($username) ?>"><?= $displayName ?></a><?= \DieEwigen\Core\PlayerNotes::badge(\DieEwigen\Core\Database::server($slug), (int)$player['id'], (int)$sp['id']) ?><?php endif; ?><?php if ($isOnline): ?><span style="color:var(--neon-green); font-weight:700; margin-left:0.15rem;" title="Online (aktiv in den letzten 5 Min)">*</span><?php endif; ?>
                <?php if ($isMe): ?>
                    <span style="font-size:0.65rem; color:var(--accent); margin-left:0.3rem;">◀</span>
                <?php endif; ?>
            </div>
        </td>
        <td style="text-align:center;"><span style="color:<?= $knownRace ? 'var(--race-'.$knownRace.')' : 'var(--text-muted)' ?>; font-weight:700; font-size:0.9rem;"><?= $knownRace ? ($raceAbbr[$knownRace] ?? '?') : '?' ?></span></td>
        <td style="text-align:center;">
            <?php if ($showAllyTag !== null): ?>
            <?php
            $dipTitle = match($allyDiplo) { 'self'=>'Eigene Allianz','allied'=>'Verbündet','enemy'=>'Feind',default=>'Erspäht' };
            ?>
            <span style="font-family:monospace; font-size:0.75rem; font-weight:700;
                         color:<?= $allyColor ?>;
                         background:<?= $allyColor ?>18;
                         border:1px solid <?= $allyColor ?>44;
                         padding:0.1rem 0.35rem; border-radius:3px;
                         <?= $agentAllyTag !== null && $liveAlly === null ? 'opacity:0.75;' : '' ?>"
                  title="<?= $dipTitle ?>">
                [<?= htmlspecialchars($showAllyTag) ?>]
            </span>
            <?php else: ?>
            <span style="color:var(--text-muted); font-size:0.8rem;">—</span>
            <?php endif; ?>
        </td>
        <?php
            // 3-Wellen-Diebstahl: jede Welle nimmt collector_steal_pct % der
            // dann verbleibenden Kollektoren (gleiche Formel wie kt.php).
            $cnt        = (int)$sp['collector_count'];
            $stealPctSc = (float)($serverCfg['collector_steal_pct'] ?? 15);
            $remaining  = $cnt;
            $waveStolen = [];
            for ($w = 0; $w < 3; $w++) {
                $s = (int)floor($remaining * $stealPctSc / 100);
                $waveStolen[] = $s;
                $remaining   -= $s;
            }
            $totalStolen = array_sum($waveStolen);
            $tooltip = sprintf(
                "Diebstahl bei 3 Wellen (%d %% pro Welle):\n"
                . "Welle 1: %s · Welle 2: %s · Welle 3: %s\n"
                . "Gesamt: %s · Verbleibend: %s\n"
                . "Pro Welle wird 1 Transmitterschiff je geklautem Kollektor benötigt.",
                (int)$stealPctSc,
                number_format($waveStolen[0]),
                number_format($waveStolen[1]),
                number_format($waveStolen[2]),
                number_format($totalStolen),
                number_format($remaining)
            );
        ?>
        <td style="text-align:right;">
            <span class="text-accent" style="cursor:help; border-bottom:1px dotted var(--text-muted);"
                  title="<?= htmlspecialchars($tooltip) ?>"><?= number_format($cnt) ?></span>
        </td>
        <td style="text-align:right; font-weight:600; font-variant-numeric:tabular-nums; color:<?= $ptColor ?>;">
            <?= number_format($pts) ?>
        </td>
        <td style="text-align:center;">
            <?php if (!$isMe): ?>
            <div style="display:flex; gap:0.25rem; justify-content:center;">
                <form method="POST" action="<?= url('/game/'.$slug.'/intel/probe') ?>" class="action-form"><?php [$sSec, $sSys] = array_map('intval', explode(':', $coord . ':')); ?><input type="hidden" name="target_sector" value="<?= $sSec ?>"><input type="hidden" name="target_system" value="<?= $sSys ?>"><button type="submit" class="action-btn action-s" title="Sonde sofort losschicken (<?= htmlspecialchars($coord) ?>)">S</button></form>
                <a href="<?= url('/game/'.$slug.'/intel?action=agent&target='.$coord) ?>" class="action-btn action-a" title="Agent (<?= $coord ?>)">A</a>
                <a href="<?= url('/game/'.$slug.'/military?target='.$coord) ?>" class="action-btn action-m" title="Militär (<?= $coord ?>)">M</a>
                <a href="<?= url('/game/'.$slug.'/hyperfunk/compose?target='.$coord) ?>" class="action-btn action-h" title="Hyperfunk (<?= $coord ?>)">H</a>
            </div>
            <?php else: ?><span class="text-muted">—</span><?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
</div>

<div style="margin-top:0.5rem; display:flex; justify-content:space-between; font-size:0.7rem; color:var(--text-muted);">
    <?php if ($currentNum === 1): ?>
    <span><?= count($sectorPlayers) ?> Systeme (Startsektor – kein Limit)</span>
    <?php else: ?>
    <span><?= count($sectorPlayers) ?> / <?= \DieEwigen\Core\Sphere::isSphereNumber($serverCfg, $currentNum)
        ? \DieEwigen\Core\Sphere::cfg($serverCfg)['per'] : (int)($serverCfg['systems_per_sector']??100) ?> Systeme<?=
        \DieEwigen\Core\Sphere::isSphereNumber($serverCfg, $currentNum) ? ' · ∞ Sphärensektor' : '' ?></span>
    <?php endif; ?>
</div>

<?php
// Sektorraumbasis-Visualisierung (nur Sektoren mit Politik, also nicht Sektor 1)
if ($currentNum !== 1):
    $sbBuilt = [];
    try {
        $sbBuilt = array_flip(array_column(
            $db->fetchAll("SELECT building_key FROM sector_buildings WHERE sector_id = ?", [$viewSector['id']]),
            'building_key'
        ));
    } catch (\Throwable $e) {}

    if (isset($sbBuilt['sektor_raumbasis'])):
        $hour   = (int)date('H');
        $isNight = ($hour < 6 || $hour >= 20);
        $nightFilter = $isNight
            ? 'filter:brightness(0.75) saturate(0.85) hue-rotate(-15deg);'
            : '';
?>
<div style="margin-top:1.25rem; display:flex; justify-content:center;">
    <div style="width:100%; max-width:450px; <?= $nightFilter ?>">
        <?php require ROOT . '/src/Views/game/partials/sectorbase.php'; ?>
    </div>
</div>
<?php
    endif;

    // ─── Sektorartefakte unterhalb der Sektorraumbasis ────────────────────
    $artifacts = [];
    try {
        $artifacts = $db->fetchAll(
            "SELECT artifact_key, ticks_in_sector FROM sector_artifacts WHERE sector_id = ?",
            [$viewSector['id']]
        );
    } catch (\Throwable $e) {}

    if (!empty($artifacts)) {
        $portalDb = \DieEwigen\Core\Database::portal();
        // Namen + Beschreibung + Effekte pro Artefakt-Key
        $keys = array_column($artifacts, 'artifact_key');
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $defs = $portalDb->fetchAll(
            "SELECT `key`, general_name, description, effects
             FROM techtree_items
             WHERE category='sector_artifacts' AND `key` IN ({$placeholders})",
            $keys
        );
        $defByKey = array_column($defs, null, 'key');

        // Slug-Funktion: gleiche Regel wie im Admin-Editor
        $artifactSlug = function(string $name): string {
            $s = mb_strtolower($name);
            $s = strtr($s, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss',"'"=>'','`'=>'','´'=>'']);
            $s = preg_replace('/[^a-z0-9]+/', '-', $s);
            return trim($s, '-');
        };

        $effectLabel = function(array $eff): string {
            switch ($eff['type'] ?? '') {
                case 'bonus_resource':
                    $res = ucfirst($eff['resource'] ?? '');
                    return "+".(int)($eff['amount'] ?? 0)." {$res}/WT";
                case 'collector_output_pct':
                    return "Kollektor-Output +".(float)($eff['pct'] ?? 0)."%";
                case 'collector_spawn':
                    $pct = round(((float)($eff['chance'] ?? 0)) * 100, 1);
                    return "Kollektor-Spawn {$pct}%/WT";
            }
            return '';
        };
?>
<div style="margin-top:1.5rem;">
    <div style="font-size:0.85rem; color:var(--gold); text-transform:uppercase; letter-spacing:0.05em; margin-bottom:0.75rem; text-align:center;">
        ✨ Sektorartefakte
    </div>
    <div style="display:flex; gap:1rem; flex-wrap:wrap; justify-content:center;">
        <?php foreach ($artifacts as $a):
            $def     = $defByKey[$a['artifact_key']] ?? null;
            if (!$def) continue;
            $name    = $def['general_name'];
            $artSlug = $artifactSlug($name);
            $imgPath = ROOT . '/assets/img/artefacts/' . $artSlug . '.png';
            $imgUrl  = url('/assets/img/artefacts/' . $artSlug . '.png');
            $imgOk   = file_exists($imgPath);
            $effects = json_decode($def['effects'] ?? '[]', true) ?: [];
        ?>
        <div style="background:var(--bg-mid); border:1px solid var(--gold); border-radius:var(--radius); padding:0.85rem; min-width:200px; max-width:280px; text-align:center;">
            <?php if ($imgOk): ?>
            <img src="<?= $imgUrl ?>" alt="<?= htmlspecialchars($name) ?>"
                 style="max-width:100%; max-height:140px; display:block; margin:0 auto 0.5rem;">
            <?php else: ?>
            <div style="height:140px; display:flex; align-items:center; justify-content:center; color:var(--text-muted); font-size:0.75rem; border:1px dashed var(--border); border-radius:5px; margin-bottom:0.5rem;">
                kein Bild<br><code><?= htmlspecialchars($artSlug) ?>.png</code>
            </div>
            <?php endif; ?>
            <div style="font-weight:600; color:var(--gold); font-size:0.9rem;"><?= htmlspecialchars($name) ?></div>
            <?php foreach ($effects as $eff):
                $lbl = $effectLabel($eff);
                if (!$lbl) continue;
            ?>
            <div style="font-size:0.75rem; color:var(--accent); margin-top:0.25rem;"><?= $lbl ?></div>
            <?php endforeach; ?>
            <?php if (!empty($def['description'])): ?>
            <div style="font-size:0.72rem; color:var(--text-dim); margin-top:0.4rem; line-height:1.3;">
                <?= htmlspecialchars($def['description']) ?>
            </div>
            <?php endif; ?>
            <div style="font-size:0.68rem; color:var(--text-muted); margin-top:0.4rem;">
                im Sektor seit <?= (int)$a['ticks_in_sector'] ?> WT
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php
    }
endif;
?>

<?php endif; ?>
<?php endif; ?>

<script>
function goToSector(val) {
    const n = Math.max(1, Math.min(<?= $maxSectorNum ?>, parseInt(val)||1));
    window.location.href = '<?= url('/game/'.$slug.'/sector/') ?>'+n;
}
// Blättern: Pfeiltasten ← / → (nicht beim Tippen in Feldern)
(function () {
    const cur = <?= (int)$currentNum ?>, nav = <?= json_encode($navNums) ?>, at = nav.indexOf(cur);
    const go = d => { const n = nav[at + d]; if (at >= 0 && n !== undefined) goToSector(n); };
    const inp = document.getElementById('sector-input');

    if (inp) {
        inp.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); goToSector(this.value); return; }
            // Sektorfeld ist beim Aufruf markiert: solange nichts getippt wurde, blättern ← / → weiter
            if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
            if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && parseInt(this.value, 10) === cur) {
                e.preventDefault(); go(e.key === 'ArrowLeft' ? -1 : +1);
            }
        });
        // Beim Aufruf markieren, damit man direkt eine Sektornummer tippen kann
        // (nur mit Maus/Trackpad – auf dem Handy würde sonst die Tastatur aufklappen)
        if (window.matchMedia('(pointer: fine)').matches) { inp.focus({ preventScroll: true }); inp.select(); }
    }

    document.addEventListener('keydown', e => {
        if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
        const t = e.target;
        if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) return;
        if (e.key === 'ArrowLeft')  { e.preventDefault(); go(-1); }
        if (e.key === 'ArrowRight') { e.preventDefault(); go(+1); }
    });

    // Wischen auf dem Smartphone – außer in horizontal scrollbaren Tabellen
    let sx = null, sy = 0, st = 0;
    const scrollsX = el => {
        for (; el && el !== document.body; el = el.parentElement) {
            if (el.scrollWidth > el.clientWidth + 2 && /(auto|scroll)/.test(getComputedStyle(el).overflowX)) return true;
        }
        return false;
    };
    document.addEventListener('touchstart', e => {
        if (e.touches.length !== 1 || scrollsX(e.target)) { sx = null; return; }
        sx = e.touches[0].clientX; sy = e.touches[0].clientY; st = Date.now();
    }, { passive: true });
    document.addEventListener('touchend', e => {
        if (sx === null) return;
        const dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy;
        sx = null;
        if (Date.now() - st > 800 || Math.abs(dx) < 70 || Math.abs(dx) < Math.abs(dy) * 2) return;
        go(dx < 0 ? +1 : -1);   // nach links wischen = nächster Sektor
    }, { passive: true });
})();
</script>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
