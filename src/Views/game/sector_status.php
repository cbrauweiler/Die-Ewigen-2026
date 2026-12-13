<?php
/**
 * Sektorstatus im Aufbau des Originals (de_2.0 secstatus.php), Daten aus Core\SectorStatus.
 * Abweichung: Herkunft/Ziel zeigen zusätzlich den Spielernamen.
 */
$pageTitle = 'Sektorstatus';
require ROOT . '/src/Views/game/partials/layout_start.php';

$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$ssChatOn = (int)($serverCfg['chat_enabled'] ?? 1) === 1;
$nf = static fn($n) => number_format((int)$n, 0, ',', '.');
// Flottenpunkte kurz (wie formatMasseinheit im Original), voller Wert im Tooltip
$fpShort = static function ($n) use ($nf): string {
    $n = (int)$n;
    if ($n >= 1_000_000) return number_format($n / 1_000_000, 2, ',', '.') . ' Mio';
    if ($n >= 10_000)    return number_format($n / 1_000, 1, ',', '.') . ' k';
    return $nf($n);
};
$fpCell = static fn($n) => '<span title="' . $nf($n) . ' Punkte">' . $fpShort($n) . '</span>';

// Meine Allianz + Diplomatie für TAG-Farben
$db_ss = \DieEwigen\Core\Database::server($slug);
$myAllianceId_ss = null;
$diplomacyMap_ss = [];
$ssAmRow = $db_ss->fetchOne("SELECT alliance_id FROM alliance_members WHERE player_id = ?", [$player['id']]);
if ($ssAmRow) {
    $myAllianceId_ss = (int)$ssAmRow['alliance_id'];
    foreach ($db_ss->fetchAll(
        "SELECT alliance_id, target_alliance_id, type FROM alliance_diplomacy
         WHERE (alliance_id = ? OR target_alliance_id = ?) AND accepted = 1",
        [$myAllianceId_ss, $myAllianceId_ss]
    ) as $d) {
        $other = ((int)$d['alliance_id'] === $myAllianceId_ss) ? (int)$d['target_alliance_id'] : (int)$d['alliance_id'];
        $diplomacyMap_ss[$other] = $d['type'] === 'treaty' ? 'allied' : 'enemy';
    }
}
$allyTag = static function (?string $tag, $allianceId) use ($myAllianceId_ss, $diplomacyMap_ss, $e): string {
    if (!$tag) return '<span class="text-muted">–</span>';
    $id = $allianceId !== null ? (int)$allianceId : null;
    $cls = match (true) {
        $id && $id === $myAllianceId_ss       => 'sst-tag-self',
        ($diplomacyMap_ss[$id] ?? '') === 'allied' => 'sst-tag-ally',
        ($diplomacyMap_ss[$id] ?? '') === 'enemy'  => 'sst-tag-enemy',
        default                               => '',
    };
    return '<span class="sst-tag ' . $cls . '">[' . $e($tag) . ']</span>';
};

// Rassen-Sichtbarkeit (Herkunft eingehender Flotten, Ziele der Sektorflotten)
$raceAbbr = ['eternal' => 'E', 'ishtar' => 'I', 'ktharr' => 'K', 'ztahara' => 'Z'];
$raceVis = new \DieEwigen\Core\RaceVisibility($db_ss, (int)$player['id']);
$ids = [];
foreach ($ssSystems as $s) foreach ($s['fleets'] as $f) $ids[] = (int)$f['player_id'];
$raceVis->preload($ids);
$raceCell = static function (int $pid, ?string $race) use ($raceVis, $raceAbbr, $allRaces, $e): string {
    $r = $raceVis->race($pid, $race);
    if (!$r) return '<span class="text-muted" title="Rasse unbekannt">?</span>';
    return '<span class="sst-race" style="color:var(--race-' . $e($r) . ');" title="' . $e($allRaces[$r]['name'] ?? $r) . '">' . ($raceAbbr[$r] ?? '?') . '</span>';
};

// Auftrag als Chip (Original ss_auftrag)
$orderChip = static function (string $kind, int $stays = 0): string {
    return match ($kind) {
        'attack'    => '<span class="sst-chip sst-chip-att">Angriff</span>',
        'defend'    => '<span class="sst-chip sst-chip-def">Verteidigung</span> <small class="sst-stays" title="verteidigt ab Ankunft + ' . $stays . ' KT">(+' . $stays . ' KT)</small>',
        'defending' => '<span class="sst-chip sst-chip-def">verteidigt</span>',
        'mission'   => '<span class="sst-chip sst-chip-mis">Mission</span>',
        default     => '<span class="sst-chip sst-chip-ret">Rückflug</span>',
    };
};

// Koordinate + Spielername (Name = Link zu den Geheimdienstinformationen, nicht beim eigenen)
$myPid = (int)$player['id'];
$who = static function (string $coord, ?string $name, ?int $pid = null) use ($slug, $e, $myPid): string {
    $html = '<span class="coord-badge">' . $e($coord) . '</span>';
    if ($name !== null && $name !== '') {
        $html .= $pid && $pid !== $myPid
            ? ' <a href="' . url('/game/' . $slug . '/intel?dossier=' . $pid) . '" class="hf-name-link" title="Geheimdienstinformationen über ' . $e($name) . '">' . $e($name) . '</a>'
              . \DieEwigen\Core\PlayerNotes::badge(\DieEwigen\Core\Database::server($slug), $myPid, $pid)
            : ' <span>' . $e($name) . '</span>';
    }
    return $html;
};

// Aktionen für ein System wie im Original: Sonde, Agenten, Militär, Hyperfunk
$links = static function (string $coord) use ($slug, $e): string {
    [$sSec, $sSys] = array_map('intval', explode(':', $coord . ':'));
    return '<span class="sst-links">'
        . '<form method="POST" action="' . url('/game/' . $slug . '/intel/probe') . '" class="action-form">'
        . '<input type="hidden" name="target_sector" value="' . $sSec . '"><input type="hidden" name="target_system" value="' . $sSys . '">'
        . '<button type="submit" class="action-btn action-s" title="Sonde zu ' . $e($coord) . '">S</button></form>'
        . '<a href="' . url('/game/' . $slug . '/intel?action=agent&target=' . rawurlencode($coord)) . '" class="action-btn action-a" title="Agenteneinsatz gegen ' . $e($coord) . '">A</a>'
        . '<a href="' . url('/game/' . $slug . '/military?target=' . rawurlencode($coord)) . '" class="action-btn action-m" title="Militär: Flotte nach ' . $e($coord) . '">M</a>'
        . '<a href="' . url('/game/' . $slug . '/hyperfunk/compose?target=' . rawurlencode($coord)) . '" class="action-btn action-h" title="Hyperfunk an ' . $e($coord) . '">H</a>'
        . '</span>';
};
?>

<div class="game-page-title">Sektorstatus</div>

<div class="sst-bar">
    <span>Sektorstatus <b>Sektor <?= (int)($mySys['sector_num'] ?? 0) ?></b></span>
    <a href="<?= url('/game/' . $slug . '/sectorstatus') ?>" class="btn btn-ghost btn-sm">↻ Aktualisieren</a>
</div>

<!-- ═══ ANGREIFER – VERTEIDIGER ═══════════════════════════════════════════════ -->
<div class="card sst-card">
    <div class="card-title">Angreifer – Verteidiger</div>

    <?php if (!$ssSystems && !$ssSectorInc): ?>
        <p class="text-dim text-sm">Es wurden keine anfliegenden Angreifer oder Verteidiger entdeckt.</p>
    <?php endif; ?>

    <?php foreach ($ssSystems as $sys): ?>
    <section class="sst-system">
        <div class="sst-head">
            <a href="<?= url('/game/' . $slug . '/military?target=' . rawurlencode($sys['coord'])) ?>" class="sst-coord" title="Flotte nach <?= $e($sys['coord']) ?>"><?= $e($sys['coord']) ?></a>
            <span class="sst-name"><?php if ((int)$sys['target_id'] !== $myPid): ?><a href="<?= url('/game/' . $slug . '/intel?dossier=' . (int)$sys['target_id']) ?>" class="hf-name-link" title="Geheimdienstinformationen über <?= $e($sys['name']) ?>"><?= $e($sys['name']) ?></a><?= \DieEwigen\Core\PlayerNotes::badge(\DieEwigen\Core\Database::server($slug), $myPid, (int)$sys['target_id']) ?><?php else: ?><?= $e($sys['name']) ?><?php endif; ?></span>
            <?php if (!empty($sys['alliance_tag']) && $ssChatOn): ?>
                <button type="button" class="btn btn-outline btn-sm ss-alert-btn" data-target="<?= (int)$sys['target_id'] ?>"
                        title="Sektorstatus von <?= $e($sys['name']) ?> in den Allianzchat von [<?= $e($sys['alliance_tag']) ?>] posten">📣 Allianz [<?= $e($sys['alliance_tag']) ?>] informieren</button>
            <?php endif; ?>
            <?= $links($sys['coord']) ?>
        </div>

        <div class="table-wrap">
        <table class="sst-table">
            <thead><tr>
                <th>Herkunft</th><th>Rasse</th><th>Allianz</th><th>Status</th>
                <th class="num">ETA</th><th class="num">Schiffe</th>
                <th class="num" title="Flottenpunkte (Punktewert der Schiffe)">FP</th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($sys['fleets'] as $f):
                $oc = $f['origin_sector'] . ':' . $f['origin_system']; ?>
                <tr class="sst-row-<?= $f['kind'] === 'attack' ? 'att' : 'def' ?>">
                    <td><?= $who($oc, $f['origin_name'], (int)$f['player_id']) ?></td>
                    <td><?= $raceCell((int)$f['player_id'], $f['origin_race']) ?></td>
                    <td><?= $allyTag($f['alliance_tag'], $f['alliance_id']) ?></td>
                    <td><?= $orderChip($f['kind'], (int)$f['stays']) ?></td>
                    <td class="num sst-time"><?= (int)$f['time'] ?> KT</td>
                    <td class="num"><?= $nf($f['ship_count']) ?></td>
                    <td class="num"><?= $fpCell($f['fp']) ?></td>
                    <td><?= $links($oc) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

        <div class="sst-sub">Verlauf je Kampftick</div>
        <div class="table-wrap">
        <table class="sst-table sst-ticks">
            <thead><tr>
                <th class="num">ETA</th><th class="num">INC</th><th class="num">DEF</th>
                <th title="Flottenpunkte Angreifer / Verteidiger">FP Angr. / Vert.</th>
                <th>Angreifer</th><th>Verteidiger</th>
            </tr></thead>
            <tbody>
            <?php foreach ($sys['ticks'] as $t):
                $sum = $t['fp_att'] + $t['fp_def'];
                $pct = $sum > 0 ? round($t['fp_att'] * 100 / $sum, 1) : 0; ?>
                <tr>
                    <td class="num"><b><?= (int)$t['eta'] ?></b></td>
                    <td class="num sst-red"><?= $nf($t['inc']) ?></td>
                    <td class="num sst-green"><?= $nf($t['def']) ?></td>
                    <td class="sst-power">
                        <span class="sst-power-vals"><span class="sst-red"><?= $fpCell($t['fp_att']) ?></span><span class="sst-green"><?= $fpCell($t['fp_def']) ?></span></span>
                        <?php if ($sum > 0): ?><span class="sst-share" title="<?= str_replace('.', ',', (string)$pct) ?> % Angreifer"><i style="width:<?= $pct ?>%"></i></span><?php endif; ?>
                    </td>
                    <td class="sst-list sst-red"><?= $e(implode(', ', $t['attackers'])) ?></td>
                    <td class="sst-list sst-green"><?= $e(implode(', ', $t['defenders'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>
    <?php endforeach; ?>

    <?php if ($ssSectorInc): ?>
    <section class="sst-system">
        <div class="sst-head"><span class="sst-name">Sektorflotten im Anflug</span></div>
        <div class="table-wrap">
        <table class="sst-table">
            <thead><tr><th>Herkunft</th><th>Status</th><th class="num">ETA</th><th class="num">Schiffe</th></tr></thead>
            <tbody>
            <?php foreach ($ssSectorInc as $sf): ?>
                <tr class="sst-row-att">
                    <td><span class="coord-badge">Sektor <?= (int)$sf['origin_number'] ?></span> <?= $e($sf['origin_name'] ?? '') ?></td>
                    <td><?= $orderChip('attack') ?></td>
                    <td class="num sst-time"><?= (int)$sf['ticks_remaining'] ?> KT</td>
                    <td class="num"><?= $nf($sf['quantity']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>
    <?php endif; ?>
</div>

<!-- ═══ FLOTTEN DES SEKTORS ════════════════════════════════════════════════════ -->
<div class="card sst-card">
    <div class="card-title">Sektorflotten</div>
    <?php if (!$ssFleets && !$ssOwnSectorFlt): ?>
        <p class="text-dim text-sm">Zurzeit sind keine Flotten deines Sektors unterwegs.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="sst-table">
        <thead><tr>
            <th>Ziel</th><th>Herkunft</th><th>Status</th>
            <th class="num">ETA</th><th class="num">Schiffe</th><th class="num" title="Flottenpunkte">FP</th>
        </tr></thead>
        <tbody>
        <?php foreach ($ssFleets as $f):
            $oc = $f['origin_sector'] . ':' . $f['origin_system'];
            $tc = $f['target_sector'] !== null ? $f['target_sector'] . ':' . $f['target_system'] : null;
            $mine = (int)$f['player_id'] === (int)$player['id']; ?>
            <tr class="<?= $mine ? 'sst-mine ' : '' ?>sst-row-<?= $f['kind'] === 'attack' ? 'att' : ($f['kind'] === 'return' || $f['kind'] === 'mission' ? 'ret' : 'def') ?>">
                <td>
                    <?php if ($f['kind'] === 'return'): ?><span class="text-muted">Heimat</span>
                    <?php elseif ($f['kind'] === 'mission' || $tc === null): ?><span class="text-muted">–</span>
                    <?php else: ?><?= $who($tc, $f['target_name'], (int)$f['target_player_id']) ?><?= $f['target_alliance_tag'] ? ' ' . $allyTag($f['target_alliance_tag'], $f['target_alliance_id']) : '' ?><?php endif; ?>
                </td>
                <td><?= $who($oc, $f['origin_name'], (int)$f['player_id']) ?></td>
                <td><?= $orderChip($f['kind'], (int)$f['stays']) ?></td>
                <td class="num sst-time"><?= (int)$f['time'] ?> KT</td>
                <td class="num"><?= $nf($f['ship_count']) ?></td>
                <td class="num"><?= $fpCell($f['fp']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php foreach ($ssOwnSectorFlt as $sf): $ret = $sf['status'] === 'returning'; ?>
            <tr class="sst-row-<?= $ret ? 'ret' : 'att' ?>">
                <td><?php if ($ret): ?><span class="text-muted">Heimat</span><?php else: ?><span class="coord-badge">Sektor <?= (int)$sf['target_number'] ?></span> <?= $e($sf['target_name'] ?? '') ?><?php endif; ?></td>
                <td>Sektorflotte</td>
                <td><?= $orderChip($ret ? 'return' : 'attack') ?></td>
                <td class="num sst-time"><?= (int)$sf['ticks_remaining'] ?> KT</td>
                <td class="num"><?= $nf($sf['quantity']) ?></td>
                <td class="num text-muted">–</td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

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
