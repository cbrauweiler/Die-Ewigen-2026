<?php
$pageTitle = 'Geheimdienst';
require ROOT . '/src/Views/game/partials/layout_start.php';

use DieEwigen\Core\Intel;
use DieEwigen\Models\Techtree;

/*
 * Aufbau wie im Original (secret.php), von oben nach unten:
 *   Berichte (Ergebnis des letzten Einsatzes bzw. Geheimdienstinformationen über ein Ziel)
 *   Sonden-Geheimdienstaktion · Agenten-Geheimdienstaktion · Letzte Einsätze
 *   Sonden und Agenten (Ausbildung/Bau) · Sabotageauswirkungen
 */
$fmt      = fn($n) => number_format((int)$n, 0, ',', '.');
$allRaces = require ROOT . '/config/races.php';
[$preSec, $preSys] = array_pad(array_map('intval', explode(':', $targetCoord)), 2, 0);
$canProbe = $hasGeheimdienst && empty($probeMissing);
$canAgent = $hasGeheimdienst && empty($agentMissing);
$resLabel = ['multiplex' => 'Multiplex', 'dyharra' => 'Dyharra', 'iradium' => 'Iradium', 'eternium' => 'Eternium', 'tronic' => 'Tronic'];
$myMods   = Intel::RACE_MOD[$player['race']] ?? [];
$base     = '/game/' . $slug . '/intel';

// ─── Bausteine für die Berichtskarten ──────────────────────────────────────
$zielText = $shownTarget ? htmlspecialchars($shownTarget['player_name']) . ' (' . $shownTarget['sector_number'] . ':' . $shownTarget['system_number'] . ')' : '';
$tt       = !empty($knownRace) ? new Techtree($knownRace) : null;
$ownTt    = new Techtree($player['race']);
$shipName = fn(string $k) => ($tt && $tt->name('ships', $k) !== $k) ? $tt->name('ships', $k) : (Intel::SHIP_CLASSES[$k] ?? $k);
// Schiffstypen: die aktiven des Techtrees, dazu alles, was im Bericht tatsächlich vorkommt
$shipKeys = function (array $slots) use ($tt, $ownTt): array {
    $keys = array_keys(($tt ?? $ownTt)->all('ships'));
    foreach ($slots as $s) foreach ((array)$s as $k => $n) if ((int)$n > 0 && !in_array($k, $keys, true)) $keys[] = $k;
    return $keys;
};
$stand    = fn(?array $r) => $r ? date('d.m.Y - H:i', strtotime($r['at'])) : '';
$werte    = function (array $rows): string {
    // Hat eine Zeile eine Differenzspalte, bekommen alle eine (sonst stehen die Werte versetzt)
    $hasDiff = (bool)array_filter($rows, fn($r) => array_key_exists(2, $r));
    $h = '<div class="geh-werte">';
    foreach ($rows as $r) {
        $h .= '<div class="geh-wert"><span>' . $r[0] . '</span><b>' . $r[1] . '</b>' . ($hasDiff ? '<small>' . ($r[2] ?? '') . '</small>' : '') . '</div>';
    }
    return $h . '</div>';
};
$abschnitt = fn(string $t, string $zeit = '') => '<div class="geh-abschnitt"><span>' . $t . '</span>' . ($zeit !== '' ? '<small>' . $zeit . '</small>' : '') . '</div>';
$links = function (bool $status = true) use ($shownTarget, $slug): string {
    if (!$shownTarget) return '';
    $c = $shownTarget['sector_number'] . ':' . $shownTarget['system_number'];
    $h = '<div class="geh-links">'
       . '<a href="' . url('/game/' . $slug . '/military?target=' . urlencode($c)) . '" class="btn btn-ghost btn-sm">zu den Flotten</a>'
       . '<a href="' . url('/game/' . $slug . '/sector/' . (int)$shownTarget['sector_number']) . '" class="btn btn-ghost btn-sm">zur Sektoransicht</a>';
    if ($status) $h .= '<a href="' . url('/game/' . $slug . '/sectorstatus') . '" class="btn btn-ghost btn-sm">zum Sektorstatus</a>';
    return $h . '</div>';
};
$diff = function ($now, $before) use ($fmt): string {
    if ($before === null) return '';
    $d = (int)$now - (int)$before;
    return '<span class="intel-diff ' . ($d > 0 ? 'plus' : ($d < 0 ? 'minus' : 'same')) . '">' . ($d > 0 ? '+' : '') . $fmt($d) . '</span>';
};
// Schiffe aus dem Flottenbericht (Slot => Schiffe), altes Format umwandeln
$fleetSlots = function (array $data): array {
    $fl = $data['fleets'] ?? [];
    if ($fl && isset(reset($fl)['ships_json'])) {
        $tmp = [];
        foreach ($fl as $f) $tmp[(int)$f['slot_number']] = json_decode($f['ships_json'], true) ?: [];
        $fl = $tmp;
    }
    return $fl;
};
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<?php if (!$hasGeheimdienst): ?>
<div class="card">
    <div class="alert alert-info">Du benötigst das Gebäude <strong>Geheimdienst</strong>, um Sonden zu bauen und Agenten auszubilden.</div>
</div>
<?php else: ?>

<div class="geh">

<?php /* ═══════════════ Berichte ═══════════════ */ ?>

<?php if ($dossier !== null && $shownTarget):
    $fl  = isset($dossier['fleet']) ? $fleetSlots($dossier['fleet']['data']) : null;
    $dfs = isset($dossier['defense']) ? ($dossier['defense']['data']['defenses'] ?? []) : null;
    $pr  = $dossier['probe']['data'] ?? null;
    $al  = $dossier['alliance']['data']['alliance'] ?? null;
    $q   = fn($v) => $v === null ? '?' : $fmt($v);

    $schiffe = [];
    foreach ($shipKeys($fl ?? []) as $k) {
        $schiffe[] = [htmlspecialchars($shipName($k)), $fl === null ? '?' : $fmt(array_sum(array_map(fn($s) => (int)($s[$k] ?? 0), $fl)))];
    }
    $tuerme  = [];
    $towerTt = $tt ?? $ownTt;
    foreach ($towerTt->all('defenses') as $k => $_) {
        $tuerme[] = [htmlspecialchars($towerTt->name('defenses', $k) ?: $k), $dfs === null ? '?' : $fmt($dfs[$k] ?? 0)];
    }
    if (!isset($dossier['alliance']))  $allianz = '?';
    elseif (!empty($al['tag']))        $allianz = '[' . htmlspecialchars($al['tag']) . ']' . (!empty($al['name']) ? ' ' . htmlspecialchars($al['name']) : '');
    else                               $allianz = 'keine Allianz';
    $weitere = array_filter(['messages', 'fleet', 'fleetorders', 'defense', 'technology', 'systemstatus'], fn($k) => isset($dossier[$k]));
?>
<div class="card geh-karte" id="dossier">
    <div class="geh-kopf"><span class="geh-art">Geheimdienstinformationen</span><b class="geh-ziel"><?= $zielText ?></b></div>
    <div class="geh-spalten">
        <div>
            <?= $werte([['Rasse', $knownRace ? htmlspecialchars($allRaces[$knownRace]['name'] ?? $knownRace) : '?']]) ?>
            <?= $abschnitt('Schiffsübersicht', $stand($dossier['fleet'] ?? null) ?: '?') ?>
            <?= $werte($schiffe) ?>
            <?= $abschnitt('Turmübersicht', $stand($dossier['defense'] ?? null) ?: '?') ?>
            <?= $werte($tuerme) ?>
        </div>
        <div>
            <?= $werte([['Allianz', $allianz]]) ?>
            <?php if (isset($dossier['alliance'])): ?><div class="geh-zeit">Stand <?= $stand($dossier['alliance']) ?></div><?php endif; ?>
            <?= $abschnitt('Sondenbericht', $stand($dossier['probe'] ?? null) ?: '?') ?>
            <?= $werte([
                ['Punkte',               $q($pr['points'] ?? null)],
                ['Schiffseinheiten',     $q($pr === null ? null : ($pr['ships'] ?? $pr['ships_total'] ?? 0))],
                ['Verteidigungsanlagen', $q($pr === null ? null : ($pr['defense'] ?? 0))],
                ['Einheiten im Bau',     $q($pr === null ? null : ($pr['in_build'] ?? 0))],
                ['Kollektoren',          $q($pr === null ? null : ($pr['collectors'] ?? 0))],
            ]) ?>
            <?= $abschnitt('Rohstoffe') ?>
            <?= $werte(array_map(fn($r, $l) => [$l, $q($pr === null ? null : ($pr['resources'][$r] ?? 0))], array_keys($resLabel), $resLabel)) ?>
        </div>
    </div>
    <form method="POST" action="<?= url($base . '/status') ?>" class="geh-status">
        <input type="hidden" name="target_id" value="<?= (int)$shownTarget['id'] ?>">
        <span class="geh-typ">Spielerstatus</span>
        <select name="status">
            <?php foreach (Intel::STATUS as $k => $l): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-ghost btn-sm">Spielerstatus ändern</button>
    </form>
    <?php $note = \DieEwigen\Core\PlayerNotes::get($db, (int)$player['id'], (int)$shownTarget['id']); ?>
    <form method="POST" action="<?= url($base . '/note') ?>" class="geh-notiz" id="notiz">
        <?= \DieEwigen\Core\Csrf::field() ?>
        <input type="hidden" name="target_id" value="<?= (int)$shownTarget['id'] ?>">
        <label class="geh-typ" for="note-text">📝 Deine Notiz <span class="text-muted">(nur für dich sichtbar)</span></label>
        <textarea id="note-text" name="note" rows="3" maxlength="<?= \DieEwigen\Core\PlayerNotes::MAX_LEN ?>"
                  placeholder="z. B. Spielt nachts, Flotte meist auf Verteidigung, Transmitter-Raider …"><?= htmlspecialchars($note['note'] ?? '') ?></textarea>
        <div class="geh-notiz-fuss">
            <button type="submit" class="btn btn-ghost btn-sm">Notiz speichern</button>
            <?php if ($note): ?><span class="geh-zeit">Stand <?= date('d.m.Y H:i', strtotime($note['updated_at'])) ?> · leeren und speichern löscht sie</span><?php endif; ?>
        </div>
    </form>
    <?php if ($weitere): ?>
    <div class="geh-weitere"><span class="geh-typ">Weitere Berichte</span>
        <?php foreach ($weitere as $k): ?>
        <a href="<?= url($base . '?bericht=' . $k . '&ziel=' . (int)$shownTarget['id']) ?>" class="intel-log-item ok" title="Stand <?= $stand($dossier[$k]) ?>"><?= htmlspecialchars(Intel::MISSIONS[$k]['label']) ?></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="geh-fuss"><?= $links() ?></div>
</div>

<?php elseif ($shownReport !== null && $shownTarget):
    $d = $shownReport['data'];
    $art = [
        'probe' => 'Sondenbericht über', 'fleet' => 'Flottenaufstellung von', 'fleetorders' => 'Aufträge der Flotten von',
        'defense' => 'Übersicht der Verteidigungsanlagen von', 'messages' => 'Nachrichten von', 'technology' => 'Entwicklungen von',
        'alliance' => 'Allianz von', 'systemstatus' => 'Systemstatus von',
    ][$shownType] ?? 'Bericht über';
?>
<div class="card geh-karte" id="bericht">
    <div class="geh-kopf">
        <span class="geh-art"><?= $art ?></span><b class="geh-ziel"><?= $zielText ?></b>
        <small class="geh-zeit">Stand <?= $stand($shownReport) ?> · <a href="<?= url($base . '?dossier=' . (int)$shownTarget['id']) ?>">Geheimdienstinformationen</a></small>
    </div>

    <?php if ($shownType === 'probe'):
        $pv    = isset($probeHistory[1]) ? (json_decode($probeHistory[1]['data'], true) ?: []) : null;
        $ships = $d['ships'] ?? $d['ships_total'] ?? 0;
        $rows  = [];
        if (array_key_exists('online_recent', $d)) $rows[] = ['Online (letzte 12 h)', $d['online_recent'] ? '<span style="color:var(--neon-green);">ja</span>' : '<span style="color:var(--red);">nein</span>'];
        $rows[] = ['Rasse', !empty($d['race']) ? htmlspecialchars($allRaces[$d['race']]['name'] ?? $d['race']) : '?'];
        $rows[] = ['Punkte', $fmt($d['points'] ?? 0), $diff($d['points'] ?? 0, $pv['points'] ?? null)];
        $rows[] = ['Schiffseinheiten', $fmt($ships), $diff($ships, $pv ? ($pv['ships'] ?? $pv['ships_total'] ?? null) : null)];
        $rows[] = ['Verteidigungsanlagen', $fmt($d['defense'] ?? 0), $diff($d['defense'] ?? 0, $pv['defense'] ?? null)];
        $rows[] = ['Einheiten im Bau', $fmt($d['in_build'] ?? 0), $diff($d['in_build'] ?? 0, $pv['in_build'] ?? null)];
        $rows[] = ['Kollektoren', $fmt($d['collectors'] ?? 0), $diff($d['collectors'] ?? 0, $pv['collectors'] ?? null)];
    ?>
        <?= $werte($rows) ?>
        <?= $abschnitt('Rohstoffe') ?>
        <?= $werte(array_map(fn($r, $l) => [$l, $fmt($d['resources'][$r] ?? 0), $diff($d['resources'][$r] ?? 0, $pv['resources'][$r] ?? null)], array_keys($resLabel), $resLabel)) ?>
        <?php if ($pv): $wts = max(0, (int)$probeHistory[0]['wt'] - (int)$probeHistory[1]['wt']);
            $gain = 0; foreach (['multiplex' => 1, 'dyharra' => 2, 'iradium' => 3, 'eternium' => 4] as $r => $w) $gain += ((int)($d['resources'][$r] ?? 0) - (int)($pv['resources'][$r] ?? 0)) * $w; ?>
            <?= $abschnitt('Seit dem letzten Bericht', date('d.m.Y - H:i', strtotime($probeHistory[1]['gathered_at']))) ?>
            <?= $werte([
                ['Wirtschaftsticks seither', $fmt($wts)],
                ['Rohstoffzuwachs je WT <small class="text-muted">(M + 2D + 3I + 4E)</small>', $wts > 0 && $gain > 0 ? $fmt($gain / $wts) : ($wts > 0 ? 'kein Zuwachs' : '–')],
            ]) ?>
        <?php else: ?>
            <div class="intel-note">Erster Sondenbericht über dieses Ziel. Ab dem nächsten steht die Differenz zum vorigen daneben.</div>
        <?php endif; ?>

    <?php elseif ($shownType === 'fleet'): $fl = $fleetSlots($d); ?>
        <div class="table-wrap"><table class="intel-table">
            <thead><tr><th>Schiffstypen</th><th>Heimatflotte</th><th>Flotte I</th><th>Flotte II</th><th>Flotte III</th></tr></thead>
            <tbody>
            <?php foreach ($shipKeys($fl) as $k): ?>
                <tr><td><?= htmlspecialchars($shipName($k)) ?></td><?php for ($s = 0; $s <= 3; $s++): ?><td><?= $fmt($fl[$s][$k] ?? 0) ?></td><?php endfor; ?></tr>
            <?php endforeach; ?>
            </tbody>
            <?php if ($tt): ?>
            <tfoot><tr><td>Flottenpunktewert</td><?php for ($s = 0; $s <= 3; $s++): ?><td><?= $fmt(Intel::unitPoints($tt, 'ships', $fl[$s] ?? [])) ?></td><?php endfor; ?></tr></tfoot>
            <?php endif; ?>
        </table></div>

    <?php elseif ($shownType === 'fleetorders'): $or = $d['orders'] ?? []; ?>
        <ul class="geh-liste">
            <?php foreach ([1 => 'Flotte I', 2 => 'Flotte II', 3 => 'Flotte III'] as $s => $l): ?>
            <li><span class="text-muted"><?= $l ?>:</span> <?= htmlspecialchars($or[$s] ?? 'Systemverteidigung') ?></li>
            <?php endforeach; ?>
        </ul>

    <?php elseif ($shownType === 'defense'): $dfs = $d['defenses'] ?? []; $vt = $tt ?? $ownTt; ?>
        <table class="intel-table">
            <tbody>
            <?php foreach ($vt->all('defenses') as $k => $_): ?>
                <tr><td><?= htmlspecialchars($vt->name('defenses', $k) ?: $k) ?></td><td><?= $fmt($dfs[$k] ?? 0) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
            <?php if ($tt): ?><tfoot><tr><td>Punktewert</td><td><?= $fmt(Intel::unitPoints($tt, 'defenses', $dfs)) ?></td></tr></tfoot><?php endif; ?>
        </table>

    <?php elseif ($shownType === 'messages'): $ms = $d['messages'] ?? []; ?>
        <?php if (!$ms): ?><div class="intel-note">Keine Nachrichten.</div><?php endif; ?>
        <?php foreach ($ms as $m): ?>
        <div class="intel-msg <?= ($m['type'] ?? '') === 'combat' ? 'combat' : '' ?>">
            <span class="intel-msg-time"><?= date('d.m.Y - H:i', strtotime($m['sent_at'])) ?></span>
            <div><div class="intel-msg-subj"><?= htmlspecialchars($m['subject']) ?></div>
            <?php if (preg_match('/^battle_report:(\d+)$/', trim((string)($m['body'] ?? '')), $brm)):
                // Kampfbericht aus der abgefangenen Nachricht (Berichte bleiben die ganze Runde erhalten)
                $brRow = null;
                try {
                    $brRow = \DieEwigen\Core\Database::server($slug)->fetchOne("SELECT result_json FROM battle_reports WHERE id = ?", [(int)$brm[1]]);
                } catch (\Throwable $e) {}
                $brData = $brRow ? json_decode((string)$brRow['result_json'], true) : null; ?>
            <?php if (is_array($brData)): ?>
            <details class="intel-br">
                <summary>Kampfbericht anzeigen</summary>
                <?= \DieEwigen\Core\BattleReportRenderer::render($brData, true, \DieEwigen\Core\Database::server($slug), isset($shownTarget['id']) ? (int)$shownTarget['id'] : null, true) ?>
            </details>
            <?php else: ?><div class="intel-msg-body">Kampfbericht nicht mehr verfügbar.</div><?php endif; ?>
            <?php elseif (!empty($m['body'])): ?><div class="intel-msg-body"><?= htmlspecialchars($m['body']) ?></div><?php endif; ?></div>
        </div>
        <?php endforeach; ?>

    <?php elseif ($shownType === 'technology'):
        $vt = $tt ?? $ownTt; $techs = [];
        foreach (['buildings', 'research'] as $cat) foreach ($d[$cat] ?? [] as $k) $techs[] = $vt->name($cat, $k) ?: $k; ?>
        <?php if (!$techs): ?><div class="intel-note">Keine Angaben.</div><?php else: ?>
        <ul class="geh-liste geh-liste-spalten"><?php foreach ($techs as $t): ?><li><?= htmlspecialchars($t) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>

    <?php elseif ($shownType === 'alliance'): $al = $d['alliance'] ?? null; ?>
        <?= $werte([['Allianz', !empty($al['tag']) ? '[' . htmlspecialchars($al['tag']) . ']' . (!empty($al['name']) ? ' ' . htmlspecialchars($al['name']) : '') : 'keine Allianz']]) ?>

    <?php elseif ($shownType === 'systemstatus'): $in = $d['incoming'] ?? []; ?>
        <?= $werte([
            ['Incoming ETA 1', '<span style="color:' . (($in[1] ?? 0) > 0 ? 'var(--red)' : 'inherit') . ';">' . $fmt($in[1] ?? 0) . '</span>'],
            ['Incoming ETA 2', '<span style="color:' . (($in[2] ?? 0) > 0 ? 'var(--red)' : 'inherit') . ';">' . $fmt($in[2] ?? 0) . '</span>'],
        ]) ?>
        <div class="intel-note">Nur Flotten, die die Scanner des Ziels bereits entdeckt haben.</div>
    <?php endif; ?>

    <div class="geh-fuss"><?= $links($shownType === 'probe') ?></div>
</div>

<?php elseif ($shownTarget): ?>
<div class="card geh-karte geh-allein"><?= $links(false) ?></div>
<?php endif; ?>

<?php /* ═══════════════ Sonden-Geheimdienstaktion ═══════════════ */ ?>
<?php if (!$canProbe): ?>
<div class="card geh-karte" id="sonde"><div class="geh-titel">🔭 Sonden-Geheimdienstaktion</div>
    <div class="intel-note">Benötigt: <?= htmlspecialchars(implode(', ', array_column($probeMissing, 'name'))) ?></div></div>
<?php elseif ($probes > 0): ?>
<form method="POST" action="<?= url($base . '/probe') ?>" class="card geh-karte" id="sonde">
    <div class="geh-titel">🔭 Sonden-Geheimdienstaktion</div>
    <div class="geh-zeile">
        <div class="geh-feld geh-bestand"><span class="geh-typ">Vorhanden</span><span class="geh-wertbox"><b><?= $fmt($probes) ?></b></span></div>
        <div class="geh-feld"><span class="geh-typ">Zielkoordinaten</span>
            <span class="intel-coord-in">
                <input type="number" name="target_sector" value="<?= $preSec ?: '' ?>" min="1" placeholder="Sek." required>
                <span>:</span>
                <input type="number" name="target_system" value="<?= $preSys ?: '' ?>" min="1" placeholder="Sys." required>
            </span>
        </div>
        <div class="geh-feld geh-los"><button type="submit" class="btn btn-primary">Sonde starten</button></div>
    </div>
</form>
<?php endif; ?>

<?php /* ═══════════════ Agenten-Geheimdienstaktion ═══════════════ */ ?>
<?php if (!$canAgent): ?>
<div class="card geh-karte" id="agent"><div class="geh-titel">🕵 Agenten-Geheimdienstaktion</div>
    <div class="intel-note">Benötigt: <?= htmlspecialchars(implode(', ', array_column($agentMissing, 'name'))) ?></div></div>
<?php else: ?>
<form method="POST" action="<?= url($base . '/agents') ?>" class="card geh-karte" id="agent">
    <div class="geh-titel">🕵 Agenten-Geheimdienstaktion</div>
    <div class="geh-zeile">
        <div class="geh-feld geh-bestand" title="Agenten auf Missionen stehen erst nach ihrer Rückkehr wieder bereit">
            <span class="geh-typ">Vorhanden</span>
            <span class="geh-wertbox"><b><?= $fmt($agents) ?></b><?php if ($agentsOnMission > 0): ?><small class="text-muted">+ <?= $fmt($agentsOnMission) ?> unterwegs</small><?php endif; ?></span>
        </div>
        <div class="geh-feld"><span class="geh-typ">Einsetzen</span>
            <input type="number" name="agent_count" class="geh-anzahl" value="<?= max(0, min($agents, $lastCount ?: $agents)) ?>" min="1" max="<?= max(1, $agents) ?>"></div>
        <div class="geh-feld geh-breit"><span class="geh-typ">Einsatzziel</span>
            <select name="mission" id="intel-mission" onchange="intelMissionInfo(this.value)">
                <?php foreach (Intel::MISSIONS as $k => $m): ?>
                <option value="<?= $k ?>" <?= $lastMission === $k ? 'selected' : '' ?>><?= htmlspecialchars(!empty($m['sabotage']) ? 'S: ' . preg_replace('/^Sabotage:\s*/u', '', $m['label']) : $m['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="geh-feld"><span class="geh-typ">Zielkoordinaten</span>
            <span class="intel-coord-in">
                <input type="number" name="target_sector" value="<?= $preSec ?: '' ?>" min="1" placeholder="Sek." required>
                <span>:</span>
                <input type="number" name="target_system" value="<?= $preSys ?: '' ?>" min="1" placeholder="Sys." required>
            </span>
        </div>
        <div class="geh-feld geh-los"><button type="submit" class="btn btn-primary" <?= $agents < 1 ? 'disabled' : '' ?>>Einsatz starten</button></div>
    </div>
    <div class="geh-mods"><span class="geh-typ">Rassenmodifikator</span>
        <?php foreach ($myMods as $r => $mod): ?><span class="intel-mod <?= $mod > 0 ? 'pos' : ($mod < 0 ? 'neg' : '') ?>"><?= htmlspecialchars($allRaces[$r]['name'] ?? $r) ?> <?= $mod > 0 ? '+' : '' ?><?= $mod ?></span><?php endforeach; ?>
    </div>
    <div class="intel-info" id="intel-mission-info"></div>
</form>
<?php endif; ?>

<?php /* ═══════════════ Letzte Einsätze ═══════════════ */ ?>
<div class="card geh-karte">
    <div class="geh-titel">Letzte Einsätze</div>
    <?php if (!$recentTargets): ?>
        <div class="intel-note">Noch keine Einsätze.</div>
    <?php endif; ?>
    <?php foreach ($recentTargets as $t): ?>
    <div class="geh-verlauf">
        <span class="geh-verlauf-ziel"><b><?= $t['sector'] ?>:<?= $t['system'] ?></b> <?= htmlspecialchars($t['name'] ?: '—') ?></span>
        <a href="#sonde" class="btn btn-ghost btn-sm" onclick="intelSetTarget(<?= $t['sector'] ?>, <?= $t['system'] ?>, 'sonde', event)">Sondenziel programmieren</a>
        <a href="#agent" class="btn btn-ghost btn-sm" onclick="intelSetTarget(<?= $t['sector'] ?>, <?= $t['system'] ?>, 'agent', event)">Infiltration vorbereiten</a>
        <a href="<?= url($base . '?dossier=' . $t['id']) ?>" class="btn btn-ghost btn-sm">Informationen</a>
    </div>
    <?php endforeach; ?>
</div>

<?php /* ═══════════════ Sonden und Agenten (Optik wie Produktion) ═══════════════ */
$resKeys   = ['multiplex', 'dyharra', 'iradium', 'eternium', 'tronic'];
$resColors = ['multiplex' => '#4a9eff', 'dyharra' => '#2ecc71', 'iradium' => '#e67e22', 'eternium' => '#8e44ad', 'tronic' => 'var(--gold)'];
$units     = [['probe', $probeDef, $probeMissing, $probes, 'Sonde'], ['agent', $agentDef, $agentMissing, $agents, 'Agent']];
?>
<div class="geh-titel" id="bau" style="margin-top:0.4rem;">Sonden und Agenten</div>

<?php if ($buildQueue): ?>
<div class="card geh-karte" style="padding:0.75rem 1rem; gap:0;">
    <div style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.08em; margin-bottom:0.4rem;">Aktive Ausbildung/Produktion</div>
    <?php foreach (\DieEwigen\Core\BuildQueue::grouped($buildQueue) as $bq):
        $bqDef = $bq['type'] === 'probe' ? $probeDef : $agentDef;
        $pct   = $bq['ticks_total'] > 0 ? round((1 - $bq['ticks_remaining'] / $bq['ticks_total']) * 100) : 0; ?>
    <div style="display:flex; align-items:center; gap:0.5rem; font-size:0.78rem; padding:0.3rem 0; border-bottom:1px solid rgba(30,45,80,0.3);">
        <span class="queue-type-badge" style="min-width:72px; text-align:center;"><?= $bq['type'] === 'probe' ? 'Sonde' : 'Agent' ?></span>
        <span style="flex:1; color:var(--text-dim);"><?= htmlspecialchars($bqDef['name'] ?? ($bq['type'] === 'probe' ? 'Sonden' : 'Agenten')) ?> ×<?= $fmt($bq['quantity']) ?></span>
        <div class="progress-bar-wrap" style="width:70px; margin:0; flex-shrink:0;"><div class="progress-bar-fill" style="width:<?= $pct ?>%;"></div></div>
        <span style="color:var(--gold); font-weight:600; min-width:42px; text-align:right;"><?= (int)$bq['ticks_remaining'] ?> WT</span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<form method="POST" action="<?= url($base . '/build') ?>" class="geh" style="gap:0.9rem;">
<div class="card" style="padding:0; overflow:hidden; margin:0;">
<div class="table-wrap">
<table style="width:100%;">
    <thead>
        <tr>
            <th style="text-align:left; min-width:160px;">Einheit</th>
            <th style="text-align:right; color:#4a9eff;" title="Multiplex">M</th>
            <th style="text-align:right; color:#2ecc71;" title="Dyharra">D</th>
            <th style="text-align:right; color:#e67e22;" title="Iradium">I</th>
            <th style="text-align:right; color:#8e44ad;" title="Eternium">E</th>
            <th style="text-align:right; color:var(--gold);" title="Tronic">T</th>
            <th style="text-align:center;" title="Bauzeit">WT</th>
            <th style="text-align:center; min-width:60px;">Bestand</th>
            <th style="text-align:center; min-width:80px;">Anzahl</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($units as $i => [$type, $def, $missing, $have, $fallback]):
        $cost = array_filter(array_map('intval', $def['cost'] ?? [])); ?>
    <tr style="<?= $i % 2 ? 'background:rgba(255,255,255,0.02);' : '' ?><?= $missing ? 'opacity:0.5;' : '' ?>"
        data-cost="<?= htmlspecialchars(json_encode($cost)) ?>" data-ticks="<?= (int)($def['build_ticks'] ?? 1) ?>">
        <td style="padding:0.4rem 0.75rem;">
            <div style="font-weight:600; font-size:0.82rem;"><?= htmlspecialchars($def['name'] ?? $fallback) ?></div>
            <?php if ($missing): ?>
            <div style="font-size:0.65rem; color:var(--red);">🔒 <?= htmlspecialchars(implode(', ', array_column($missing, 'name'))) ?></div>
            <?php elseif (!empty($def['description'])): ?>
            <div style="font-size:0.65rem; color:var(--text-muted);" title="<?= htmlspecialchars($def['description']) ?>"><?= htmlspecialchars(mb_strimwidth($def['description'], 0, 70, '…')) ?></div>
            <?php endif; ?>
        </td>
        <?php foreach ($resKeys as $r): ?>
        <td style="text-align:right; padding:0.4rem 0.5rem; font-size:0.8rem; color:<?= isset($cost[$r]) ? $resColors[$r] : 'var(--text-muted)' ?>;">
            <?= isset($cost[$r]) ? $fmt($cost[$r]) : '—' ?>
        </td>
        <?php endforeach; ?>
        <td style="text-align:center; font-size:0.78rem; color:var(--gold);"><?= (int)($def['build_ticks'] ?? 1) ?></td>
        <td class="stock-cell <?= $have > 0 ? '' : 'is-zero' ?>"><?= $fmt($have) ?></td>
        <td style="text-align:center; padding:0.3rem 0.5rem;">
            <?php if (!$missing): ?>
            <input type="number" name="qty_<?= $type ?>" value="0" min="0" max="999999" class="geh-bau"
                   style="width:70px; text-align:center; padding:0.2rem 0.3rem; font-size:0.82rem;"
                   oninput="intelBuildSum()" onfocus="this.select()">
            <?php else: ?>
            <span style="color:var(--text-muted); font-size:0.75rem;">—</span>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
</div>

<div class="card" style="margin:0;">
    <div style="display:flex; align-items:center; gap:1.25rem; flex-wrap:wrap;">
        <div style="font-size:0.75rem; color:var(--text-muted); font-weight:600; min-width:60px;">Gesamt:</div>
        <?php foreach ($resKeys as $r): ?>
        <div style="font-size:0.82rem;">
            <span style="color:var(--text-muted); font-size:0.7rem;"><?= ucfirst($r) ?>:</span>
            <span id="geh-total-<?= $r ?>" style="font-weight:700; color:<?= $resColors[$r] ?>; margin-left:0.3rem;">0</span>
            <span id="geh-afford-<?= $r ?>" style="font-size:0.65rem; margin-left:0.2rem;"></span>
        </div>
        <?php endforeach; ?>
        <div style="font-size:0.82rem;">
            <span style="color:var(--text-muted); font-size:0.7rem;">WT:</span>
            <span id="geh-total-wt" style="font-weight:700; color:var(--gold); margin-left:0.3rem;">0</span>
        </div>
        <div style="margin-left:auto;">
            <button type="submit" id="geh-build-btn" class="btn btn-primary" disabled
                    title="Reichen die Rohstoffe nicht, wird so viel gebaut, wie möglich ist">Ausbilden/Bauen →</button>
        </div>
    </div>
</div>
</form>

<?php /* ═══════════════ Sabotageauswirkungen ═══════════════ */ ?>
<?php if ($againstMe): ?>
<div class="card geh-karte intel-alert">
    <div class="geh-titel">Sabotageauswirkungen</div>
    <?php foreach ($againstMe as $kind => $left): ?>
    <div class="intel-sab-row"><span><?= htmlspecialchars(Intel::effectText($kind, $serverCfg)) ?></span><span class="cost-chip cant-afford">Wirkungsdauer: noch <?= $fmt($left) ?> WT</span></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

</div>

<script>
const INTEL_INFO = <?= json_encode($missionInfo, JSON_UNESCAPED_UNICODE) ?>;
function intelMissionInfo(key) {
    const el = document.getElementById('intel-mission-info');
    const i = INTEL_INFO[key];
    if (!el || !i) return;
    let h = i.desc + '<br>Verluste bei Misserfolg: ' + i.fail;
    if (i.effect) {
        h += '<br>Verluste bei Erfolg: ' + i.win + '<br>Auswirkung: ' + i.effect
           + '<br>Wirkungsdauer: ' + i.duration + ' WT<br>Anwendungshäufigkeit: gegen dasselbe Ziel alle ' + i.cooldown + ' WT';
    }
    el.innerHTML = h;
}
function intelSetTarget(sec, sys, anchor, ev) {
    if (ev) ev.preventDefault();
    const box = document.getElementById(anchor);
    if (!box) return;
    box.querySelectorAll('input[name="target_sector"]').forEach(i => i.value = sec);
    box.querySelectorAll('input[name="target_system"]').forEach(i => i.value = sys);
    box.scrollIntoView({behavior: 'smooth', block: 'center'});
}
const INTEL_RES = <?= json_encode(array_map(fn($r) => (float)($resources[$r] ?? 0), array_combine($resKeys, $resKeys))) ?>;
function intelBuildSum() {
    const totals = {multiplex: 0, dyharra: 0, iradium: 0, eternium: 0, tronic: 0};
    let maxWt = 0, any = false;
    document.querySelectorAll('.geh-bau').forEach(inp => {
        const n = Math.max(0, parseInt(inp.value, 10) || 0);
        if (!n) return;
        any = true;
        const row = inp.closest('tr');
        const c = JSON.parse(row.dataset.cost || '{}');
        for (const r in c) totals[r] = (totals[r] || 0) + c[r] * n;
        maxWt = Math.max(maxWt, parseInt(row.dataset.ticks, 10) || 0);
    });
    for (const r in totals) {
        const el = document.getElementById('geh-total-' + r), af = document.getElementById('geh-afford-' + r);
        if (!el) continue;
        el.textContent = totals[r].toLocaleString('de-DE');
        const ok = !totals[r] || INTEL_RES[r] >= totals[r];
        el.style.color = ok ? '' : 'var(--red)';
        af.textContent = ok ? '' : '✗';
    }
    document.getElementById('geh-total-wt').textContent = maxWt;
    document.getElementById('geh-build-btn').disabled = !any;
}
const sel = document.getElementById('intel-mission');
if (sel) intelMissionInfo(sel.value);
<?php if ($action === 'agent' || $action === 'probe'): ?>
document.getElementById('<?= $action === 'agent' ? 'agent' : 'sonde' ?>')?.scrollIntoView({block: 'center'});
<?php endif; ?>
</script>

<?php endif; // hasGeheimdienst ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
