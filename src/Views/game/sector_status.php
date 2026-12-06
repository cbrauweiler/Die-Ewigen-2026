<?php
$pageTitle = 'Sektorstatus';
require ROOT . '/src/Views/game/partials/layout_start.php';

$missionLabel = fn($m, $d) => match($m) {
    'attack'   => ['Angriff',           'var(--red)',       'danger'],
    'defend'   => ['Verteidigung ('.($d??1).' KT)','var(--neon-green)', 'safe'],
    'return'   => ['Rückkehr',           'var(--gold)',      'neutral'],
    default    => [ucfirst($m??'–'),     'var(--text-dim)', 'neutral'],
};

// Sektorstatus-Meldung in den Allianzchat des Ziels (ChatController::sectorAlert)
$ssChatOn = (int)($serverCfg['chat_enabled'] ?? 1) === 1;

// Schiffe aus JSON summieren
$shipSum = fn($json) => array_sum(json_decode($json ?? '{}', true) ?: []);

// Meine Allianz + Diplomatie für TAG-Farben
$db_ss       = \DieEwigen\Core\Database::server($slug);
$myAllianceId_ss = null;
$diplomacyMap_ss = [];
$ssAmRow = $db_ss->fetchOne(
    "SELECT a.id FROM alliances a JOIN alliance_members am ON am.alliance_id = a.id WHERE am.player_id = ?",
    [$player['id']]
);
if ($ssAmRow) {
    $myAllianceId_ss = (int)$ssAmRow['id'];
    $dipRows_ss = $db_ss->fetchAll(
        "SELECT alliance_id, target_alliance_id, type FROM alliance_diplomacy
         WHERE (alliance_id = ? OR target_alliance_id = ?) AND accepted = 1",
        [$myAllianceId_ss, $myAllianceId_ss]
    );
    foreach ($dipRows_ss as $d) {
        $other = ((int)$d['alliance_id'] === $myAllianceId_ss) ? (int)$d['target_alliance_id'] : (int)$d['alliance_id'];
        $diplomacyMap_ss[$other] = $d['type'] === 'treaty' ? 'allied' : 'enemy';
    }
}
$raceAbbr_ss = ['eternal' => 'E', 'ishtar' => 'I', 'ktharr' => 'K', 'ztahara' => 'Z'];

// Rassen-Sichtbarkeit: Herkunft eingehender und Ziele ausgehender Flotten
$raceVis_ss = new \DieEwigen\Core\RaceVisibility($db_ss, (int)$player['id']);
$raceVis_ss->preload(array_merge(
    array_column($incoming ?? [], 'player_id'),
    array_column($outgoing ?? [], 'target_player_id')
));

function ssAllyCell(string $tag, ?int $allianceId, ?string $race, ?int $myAlliId, array $diploMap, array $raceAbbr): string {
    if (!$tag) return '—';
    $diplo = null;
    if ($allianceId && $myAlliId) {
        if ($allianceId === $myAlliId) $diplo = 'self';
        elseif (isset($diploMap[$allianceId])) $diplo = $diploMap[$allianceId];
    }
    $color = match($diplo) { 'self'=>'var(--accent)', 'allied'=>'#4ade80', 'enemy'=>'#f87171', default=>'var(--text-muted)' };
    return '<span style="font-family:monospace;font-size:0.75rem;font-weight:700;color:'.$color.';background:'.$color.'18;border:1px solid '.$color.'44;padding:0.1rem 0.35rem;border-radius:3px;">['
        . htmlspecialchars($tag) . ']</span>';
}
?>

<div class="game-page-title">Sektorstatus</div>


<!-- ═══ EINGEHENDE FLOTTEN ═══════════════════════════════════════════════════ -->
<div class="card" style="margin-bottom:1.25rem; background:var(--bg-deep); border-color:var(--border);">
    <div class="card-title">Eingehende Flotten</div>
    <?php if (empty($incoming)): ?>
        <p class="text-dim text-sm">Keine eingehenden Flotten.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Ziel</th>
                <th>Herkunft</th>
                <th style="width:60px;">Allianz</th>
                <th style="width:70px;">Rasse</th>
                <th style="width:90px;">Auftrag</th>
                <th style="text-align:right; width:80px;">Schiffe</th>
                <th style="text-align:right; width:60px;">ETA</th>
                <th style="text-align:center; width:100px;">Aktionen</th>
            </tr>
        </thead>
        <tbody>
        <?php
        // Gruppiert nach Zielsystem
        $grouped = [];
        foreach ($incoming as $f) {
            $key = ($f['target_sector'] ?? '?').':'.($f['target_system'] ?? '?');
            $grouped[$key][] = $f;
        }
        foreach ($grouped as $targetCoord => $fleets):
        $first = true;
        foreach ($fleets as $f):
            [$mLabel, $mColor, $mType] = $missionLabel($f['mission'], $f['defend_ticks'] ?? null);
            $ships = $shipSum($f['ships_json']);
            $knownRace = $raceVis_ss->race((int)$f['player_id'], $f['origin_race'] ?? null);
            $raceName  = $knownRace ? ($allRaces[$knownRace]['name'] ?? $knownRace) : '?';
            $originCoord = ($f['origin_sector'] ?? '?').':'.($f['origin_system'] ?? '?');
            $eta = (int)($f['arrives_in_ticks'] ?? 0);
        ?>
        <tr style="background:<?= $mType==='danger' ? 'rgba(200,50,40,0.06)' : ($mType==='safe' ? 'rgba(50,200,80,0.04)' : '') ?>;">
            <td>
                <?php if ($first): ?><span class="coord-badge"><?= $targetCoord ?></span>
                <?php if (!empty($f['target_alliance_tag']) && $ssChatOn): ?>
                <button type="button" class="action-btn ss-alert-btn" data-target="<?= (int)$f['target_player_id'] ?>"
                        title="Sektorstatus von <?= htmlspecialchars($f['target_name'] ?? '') ?> in den Allianzchat von [<?= htmlspecialchars($f['target_alliance_tag']) ?>] posten">📣 [<?= htmlspecialchars($f['target_alliance_tag']) ?>]</button>
                <?php endif; endif; ?>
            </td>
            <td><span class="coord-badge"><?= $originCoord ?></span> <a href="<?= url('/game/'.$slug.'/hyperfunk/compose?target='.$originCoord) ?>" class="hf-name-link" title="Hyperfunk an <?= $originCoord ?>"><?= htmlspecialchars($f['origin_name'] ?? '?') ?></a></td>
            <td><?= ssAllyCell($f['alliance_tag'] ?? '', isset($f['alliance_id']) ? (int)$f['alliance_id'] : null, $knownRace, $myAllianceId_ss, $diplomacyMap_ss, $raceAbbr_ss) ?></td>
            <td style="font-size:0.78rem; font-weight:700; color:<?= $knownRace ? 'var(--race-'.$knownRace.')' : 'var(--text-muted)' ?>;">
                <?= $knownRace ? ($raceAbbr_ss[$knownRace] ?? '?') : '?' ?>
            </td>
            <td style="font-size:0.78rem; font-weight:600; color:<?= $mColor ?>;"><?= $mLabel ?></td>
            <td style="text-align:right; font-size:0.82rem;"><?= $ships > 0 ? number_format($ships) : '—' ?></td>
            <td style="text-align:right; font-weight:600; color:var(--gold);"><?= $eta ?></td>
            <td style="text-align:center;">
                <div style="display:flex; gap:0.2rem; justify-content:center;">
                    <form method="POST" action="<?= url('/game/'.$slug.'/intel/probe') ?>" class="action-form"><?php [$sSec, $sSys] = array_map('intval', explode(':', $originCoord . ':')); ?><input type="hidden" name="target_sector" value="<?= $sSec ?>"><input type="hidden" name="target_system" value="<?= $sSys ?>"><button type="submit" class="action-btn action-s" title="Sonde sofort losschicken (<?= htmlspecialchars($originCoord) ?>)">S</button></form>
                    <a href="<?= url('/game/'.$slug.'/intel?action=agent&target='.$originCoord) ?>" class="action-btn action-a" title="Agent">A</a>
                    <a href="<?= url('/game/'.$slug.'/military?target='.$originCoord) ?>" class="action-btn action-m" title="Militär">M</a>
                </div>
            </td>
        </tr>
        <?php $first = false; endforeach; endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- ═══ AUSGEHENDE FLOTTEN ═══════════════════════════════════════════════════ -->
<div class="card" style="background:var(--bg-deep); border-color:var(--border);">
    <div class="card-title">Ausgehende Flotten</div>
    <?php if (empty($outgoing)): ?>
        <p class="text-dim text-sm">Keine ausgehenden Flotten.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Ziel</th>
                <th>Herkunft</th>
                <th style="width:60px;">Allianz</th>
                <th style="width:70px;">Rasse</th>
                <th style="width:90px;">Auftrag</th>
                <th style="text-align:right; width:80px;">Schiffe</th>
                <th style="text-align:right; width:60px;">ETA</th>
                <th style="text-align:center; width:100px;">Aktionen</th>
            </tr>
        </thead>
        <tbody>
        <?php
        $groupedOut = [];
        foreach ($outgoing as $f) {
            $key = ($f['target_sector'] ?? '?').':'.($f['target_system'] ?? '?');
            $groupedOut[$key][] = $f;
        }
        foreach ($groupedOut as $targetCoord => $fleets):
        $first = true;
        foreach ($fleets as $f):
            [$mLabel, $mColor, $mType] = $missionLabel($f['mission'], $f['defend_ticks'] ?? null);
            $ships = $shipSum($f['ships_json']);
            $eta   = (int)($f['arrives_in_ticks'] ?? 0);
            $targetCoordStr = ($f['target_sector'] ?? '?').':'.($f['target_system'] ?? '?');
        ?>
        <tr style="background:<?= $mType==='danger' ? 'rgba(200,50,40,0.06)' : ($mType==='safe' ? 'rgba(50,200,80,0.04)' : '') ?>;">
            <td>
                <span class="coord-badge"><?= $targetCoordStr ?></span>
                <?php if ($f['target_player_id']): ?><a href="<?= url('/game/'.$slug.'/hyperfunk/compose?target='.$targetCoordStr) ?>" class="hf-name-link" title="Hyperfunk an <?= $targetCoordStr ?>"><?= htmlspecialchars($f['target_name'] ?? '') ?></a><?php else: ?><?= htmlspecialchars($f['target_name'] ?? '') ?><?php endif; ?>
            </td>
            <td>
                <?php $originCoord = ($f['origin_sector'] ?? '?').':'.($f['origin_system'] ?? '?'); ?>
                <span class="coord-badge"><?= $originCoord ?></span>
            </td>
            <?php $tRace = $f['target_player_id'] ? $raceVis_ss->race((int)$f['target_player_id'], $f['target_race'] ?? null) : null; ?>
            <td><?= ssAllyCell($f['target_alliance_tag'] ?? '', isset($f['target_alliance_id']) ? (int)$f['target_alliance_id'] : null, $tRace, $myAllianceId_ss, $diplomacyMap_ss, $raceAbbr_ss) ?></td>
            <td style="font-size:0.78rem; font-weight:700; color:<?= $tRace ? 'var(--race-'.$tRace.')' : 'var(--text-muted)' ?>;">
                <?= $tRace ? ($raceAbbr_ss[$tRace] ?? '?') : '?' ?>
            </td>
            <td style="font-size:0.78rem; font-weight:600; color:<?= $mColor ?>;"><?= $mLabel ?></td>
            <td style="text-align:right; font-size:0.82rem;"><?= $ships > 0 ? number_format($ships) : '—' ?></td>
            <td style="text-align:right; font-weight:600; color:var(--gold);"><?= $eta ?></td>
            <td style="text-align:center;">
                <?php if ($f['target_player_id']): ?>
                <div style="display:flex; gap:0.2rem; justify-content:center;">
                    <form method="POST" action="<?= url('/game/'.$slug.'/intel/probe') ?>" class="action-form"><?php [$sSec, $sSys] = array_map('intval', explode(':', $targetCoordStr . ':')); ?><input type="hidden" name="target_sector" value="<?= $sSec ?>"><input type="hidden" name="target_system" value="<?= $sSys ?>"><button type="submit" class="action-btn action-s" title="Sonde sofort losschicken (<?= htmlspecialchars($targetCoordStr) ?>)">S</button></form>
                    <a href="<?= url('/game/'.$slug.'/intel?action=agent&target='.$targetCoordStr) ?>" class="action-btn action-a" title="Agent">A</a>
                    <a href="<?= url('/game/'.$slug.'/military?target='.$targetCoordStr) ?>" class="action-btn action-m" title="Militär">M</a>
                </div>
                <?php else: ?><span class="text-muted">—</span><?php endif; ?>
            </td>
        </tr>
        <?php $first = false; endforeach; endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- ═══ SEKTORFLOTTEN ═══════════════════════════════════════════════════════ -->
<?php if (!empty($sectorFleetsIncoming) || !empty($sectorFleetsOutgoing)): ?>
<div class="card" style="margin-top:1.25rem; background:var(--bg-deep); border-color:var(--border);">
    <div class="card-title">Sektorflotten</div>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th style="width:80px;">Richtung</th>
                <th>Herkunft</th>
                <th>Ziel</th>
                <th style="text-align:right; width:90px;">Schiffe</th>
                <th style="text-align:right; width:70px;">ETA</th>
                <th style="width:90px;">Status</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($sectorFleetsIncoming as $sf):
            $eta = (int)($sf['ticks_remaining'] ?? 0);
        ?>
        <tr style="background:rgba(200,50,40,0.06);">
            <td><span style="color:var(--red); font-weight:600; font-size:0.78rem;">⇨ ein</span></td>
            <td>
                <span class="coord-badge"><?= (int)$sf['origin_number'] ?></span>
                <?= htmlspecialchars($sf['origin_name'] ?? '') ?>
            </td>
            <td>
                <span class="coord-badge"><?= (int)$sf['target_number'] ?></span>
                <?= htmlspecialchars($sf['target_name'] ?? '') ?>
            </td>
            <td style="text-align:right; font-size:0.82rem;"><?= number_format((int)$sf['quantity']) ?></td>
            <td style="text-align:right; font-weight:600; color:var(--gold);"><?= $eta ?></td>
            <td style="font-size:0.78rem; color:var(--red); font-weight:600;">Unterwegs</td>
        </tr>
        <?php endforeach; ?>
        <?php foreach ($sectorFleetsOutgoing as $sf):
            $eta       = (int)($sf['ticks_remaining'] ?? 0);
            $isReturn  = ($sf['status'] ?? '') === 'returning';
            $statusLbl = $isReturn ? 'Rückflug' : 'Unterwegs';
            $statusCol = $isReturn ? 'var(--accent)' : 'var(--gold)';
        ?>
        <tr>
            <td><span style="color:var(--gold); font-weight:600; font-size:0.78rem;">⇦ aus</span></td>
            <td>
                <span class="coord-badge"><?= (int)$sf['origin_number'] ?></span>
                <?= htmlspecialchars($sf['origin_name'] ?? '') ?>
            </td>
            <td>
                <span class="coord-badge"><?= (int)$sf['target_number'] ?></span>
                <?= htmlspecialchars($sf['target_name'] ?? '') ?>
            </td>
            <td style="text-align:right; font-size:0.82rem;"><?= number_format((int)$sf['quantity']) ?></td>
            <td style="text-align:right; font-weight:600; color:var(--gold);"><?= $eta ?></td>
            <td style="font-size:0.78rem; color:<?= $statusCol ?>; font-weight:600;"><?= $statusLbl ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<?php if ($ssChatOn): ?>
<script>
document.addEventListener('click', function (e) {
    const b = e.target.closest('.ss-alert-btn');
    if (!b || b.disabled) return;
    b.disabled = true;
    const label = b.textContent;
    const body = new URLSearchParams({ target_id: b.dataset.target, _csrf: <?= json_encode(\DieEwigen\Core\Csrf::token()) ?> });
    fetch(<?= json_encode(url('/game/' . $slug . '/chat/sector-alert')) ?>, { method: 'POST', body, credentials: 'same-origin' })
        .then(r => r.json())
        .then(r => {
            b.textContent = r.ok ? '✓ gepostet' : '✕';
            b.title = r.ok ? 'Im Allianzchat gepostet' : (r.error || 'Fehler');
            if (!r.ok) alert(r.error || 'Senden fehlgeschlagen.');
            setTimeout(() => { b.textContent = label; b.disabled = false; }, r.ok ? 4000 : 1500);
        })
        .catch(() => { b.textContent = label; b.disabled = false; alert('Senden fehlgeschlagen.'); });
});
</script>
<?php endif; ?>
<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
