<?php
$pageTitle = 'Geheimdienstinformationen';
require ROOT . '/src/Views/game/partials/layout_start.php';

use DieEwigen\Core\Intel;
use DieEwigen\Models\Techtree;

$fmt      = fn($n) => number_format((int)$n, 0, ',', '.');
$allRaces = require ROOT . '/config/races.php';
$coord    = $targetInfo['sector_number'] . ':' . $targetInfo['system_number'];
$tt       = $knownRace ? new Techtree($knownRace) : null;
$shipName = fn(string $k) => $tt ? ($tt->name('ships', $k) ?: (Intel::SHIP_CLASSES[$k] ?? $k)) : (Intel::SHIP_CLASSES[$k] ?? $k);
$stand    = fn(string $type) => isset($reports[$type]) ? date('d.m.Y H:i', strtotime($reports[$type]['at'])) : null;
$resLabel = ['multiplex' => 'Multiplex', 'dyharra' => 'Dyharra', 'iradium' => 'Iradium', 'eternium' => 'Eternium', 'tronic' => 'Tronic'];
$intelUrl = url('/game/'.$slug.'/intel?target='.urlencode($coord));

// Differenz zum vorigen Sondenbericht
$cur  = isset($probeHistory[0]) ? (json_decode($probeHistory[0]['data'], true) ?: []) : null;
$prev = isset($probeHistory[1]) ? (json_decode($probeHistory[1]['data'], true) ?: []) : null;
$diff = function ($now, $before) use ($fmt): string {
    if ($before === null) return '';
    $d = (int)$now - (int)$before;
    $cls = $d > 0 ? 'plus' : ($d < 0 ? 'minus' : 'same');
    return '<span class="intel-diff ' . $cls . '">' . ($d > 0 ? '+' : '') . $fmt($d) . '</span>';
};
$card = function (string $type, string $title) use ($stand): string {
    $s = $stand($type);
    return '<div class="intel-dossier-head"><span>' . $title . '</span>' . ($s ? '<span class="text-muted">Stand ' . $s . '</span>' : '') . '</div>';
};
?>

<?php if (!empty($error)):   ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if (!empty($success)): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<div class="intel-dossier-top">
    <a href="<?= url('/game/'.$slug.'/intel') ?>" class="btn btn-ghost btn-sm">← Geheimdienst</a>
    <div class="game-page-title" style="margin:0;">
        <?= htmlspecialchars($targetInfo['player_name']) ?> <span class="coord-badge"><?= $coord ?></span>
    </div>
</div>

<div class="card mission-head">
    <div><span class="mh-lbl">Rasse</span>
        <span class="mh-val" style="color:var(--race-<?= htmlspecialchars((string)$knownRace) ?>, var(--accent));"><?= $knownRace ? htmlspecialchars($allRaces[$knownRace]['name'] ?? $knownRace) : '?' ?></span></div>
    <div><span class="mh-lbl">Allianz</span><span class="mh-val"><?php
        if (!isset($reports['alliance'])) echo '?';
        elseif (!empty($reports['alliance']['data']['alliance']['tag'])) echo '[' . htmlspecialchars($reports['alliance']['data']['alliance']['tag']) . ']';
        else echo '–';
    ?></span></div>
    <form method="POST" action="<?= url('/game/'.$slug.'/intel/status') ?>" class="intel-status-form">
        <span class="mh-lbl">Spielerstatus</span>
        <input type="hidden" name="target_id" value="<?= (int)$targetInfo['id'] ?>">
        <select name="status" onchange="this.form.submit()">
            <?php foreach (Intel::STATUS as $k => $l): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
        </select>
    </form>
    <div class="intel-target-actions" style="margin-left:auto;">
        <a href="<?= $intelUrl ?>&action=probe" class="btn btn-ghost btn-sm">🔭 Sondenziel</a>
        <a href="<?= $intelUrl ?>&action=agent" class="btn btn-ghost btn-sm">🕵 Infiltration vorbereiten</a>
    </div>
</div>

<div class="intel-dossier">

<?php if (isset($reports['probe'])): $p = $reports['probe']['data'];
    $ships = $p['ships'] ?? $p['ships_total'] ?? 0;
    $def   = $p['defense'] ?? array_sum(array_column($p['defenses'] ?? [], 'qty'));
    $pv    = $prev ?? null;
?>
<div class="card intel-dossier-card" id="probe">
    <?= $card('probe', '🔭 Sondenbericht') ?>
    <table class="intel-values">
        <?php if (array_key_exists('online_recent', $p)): ?>
        <tr><td>Online (letzte 12 h)</td><td style="color:<?= $p['online_recent'] ? 'var(--neon-green)' : 'var(--red)' ?>;"><?= $p['online_recent'] ? 'ja' : 'nein' ?></td><td></td></tr>
        <?php endif; ?>
        <tr><td>Punkte</td><td><?= $fmt($p['points'] ?? 0) ?></td><td><?= $diff($p['points'] ?? 0, $pv['points'] ?? null) ?></td></tr>
        <tr><td>Schiffseinheiten</td><td><?= $fmt($ships) ?></td><td><?= $diff($ships, $pv ? ($pv['ships'] ?? $pv['ships_total'] ?? null) : null) ?></td></tr>
        <tr><td>Verteidigungsanlagen</td><td><?= $fmt($def) ?></td><td><?= $diff($def, $pv['defense'] ?? null) ?></td></tr>
        <tr><td>Einheiten im Bau</td><td><?= $fmt($p['in_build'] ?? 0) ?></td><td><?= $diff($p['in_build'] ?? 0, $pv['in_build'] ?? null) ?></td></tr>
        <tr><td>Kollektoren</td><td><?= $fmt($p['collectors'] ?? 0) ?></td><td><?= $diff($p['collectors'] ?? 0, $pv['collectors'] ?? null) ?></td></tr>
    </table>
    <div class="intel-sub">Rohstoffe</div>
    <table class="intel-values">
        <?php foreach ($resLabel as $r => $l): ?>
        <tr><td><?= $l ?></td><td><?= $fmt($p['resources'][$r] ?? 0) ?></td><td><?= $diff($p['resources'][$r] ?? 0, $pv['resources'][$r] ?? null) ?></td></tr>
        <?php endforeach; ?>
    </table>
    <?php if ($pv): $wts = max(0, (int)$probeHistory[0]['wt'] - (int)$probeHistory[1]['wt']);
        $gain = 0; foreach (['multiplex' => 1, 'dyharra' => 2, 'iradium' => 3, 'eternium' => 4] as $r => $w) $gain += ((int)($p['resources'][$r] ?? 0) - (int)($pv['resources'][$r] ?? 0)) * $w; ?>
    <div class="intel-sub">Seit dem letzten Bericht (<?= date('d.m. H:i', strtotime($probeHistory[1]['gathered_at'])) ?>)</div>
    <table class="intel-values">
        <tr><td>Wirtschaftsticks seither</td><td><?= $fmt($wts) ?></td><td></td></tr>
        <tr><td>Rohstoffzuwachs je WT <small class="text-muted">(M + 2D + 3I + 4E)</small></td>
            <td><?= $wts > 0 && $gain > 0 ? $fmt($gain / $wts) : 'kein Zuwachs' ?></td><td></td></tr>
    </table>
    <?php else: ?>
    <div class="intel-note">Erster Sondenbericht über dieses Ziel. Ab dem nächsten steht die Veränderung daneben.</div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (isset($reports['fleet'])): $fl = $reports['fleet']['data']['fleets'] ?? [];
    // Altes Format (Liste mit ships_json) → Slot => Schiffe
    if ($fl && isset(reset($fl)['ships_json'])) { $tmp = []; foreach ($fl as $f) $tmp[(int)$f['slot_number']] = json_decode($f['ships_json'], true) ?: []; $fl = $tmp; }
    $classes = array_keys(Intel::SHIP_CLASSES);
    $used = array_values(array_filter($classes, fn($k) => array_sum(array_map(fn($s) => (int)($s[$k] ?? 0), $fl)) > 0));
?>
<div class="card intel-dossier-card intel-wide" id="fleet">
    <?= $card('fleet', '🚀 Flottenaufstellung') ?>
    <?php if (!$used): ?><div class="intel-note">Keine Schiffe.</div><?php else: ?>
    <div class="table-wrap"><table class="intel-table">
        <thead><tr><th>Schiffstyp</th><th>Heimat</th><th>Flotte I</th><th>Flotte II</th><th>Flotte III</th></tr></thead>
        <tbody>
        <?php foreach ($used as $k): ?>
            <tr><td><?= htmlspecialchars($shipName($k)) ?></td><?php for ($s = 0; $s <= 3; $s++): ?><td><?= $fmt($fl[$s][$k] ?? 0) ?></td><?php endfor; ?></tr>
        <?php endforeach; ?>
        </tbody>
        <?php if ($tt): ?>
        <tfoot><tr><td>Punktewert</td><?php for ($s = 0; $s <= 3; $s++): ?><td><?= $fmt(Intel::unitPoints($tt, 'ships', $fl[$s] ?? [])) ?></td><?php endfor; ?></tr></tfoot>
        <?php endif; ?>
    </table></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (isset($reports['fleetorders'])): $or = $reports['fleetorders']['data']['orders'] ?? []; ?>
<div class="card intel-dossier-card" id="fleetorders">
    <?= $card('fleetorders', '🧭 Aufträge der Flotten') ?>
    <table class="intel-values">
        <?php foreach ([1 => 'Flotte I', 2 => 'Flotte II', 3 => 'Flotte III'] as $s => $l): ?>
        <tr><td><?= $l ?></td><td colspan="2"><?= htmlspecialchars($or[$s] ?? 'Systemverteidigung') ?></td></tr>
        <?php endforeach; ?>
    </table>
</div>
<?php endif; ?>

<?php if (isset($reports['defense'])): $dfs = $reports['defense']['data']['defenses'] ?? []; ?>
<div class="card intel-dossier-card" id="defense">
    <?= $card('defense', '🛡 Verteidigungsanlagen') ?>
    <table class="intel-values">
        <?php $towers = $tt ? $tt->all('defenses') : array_fill_keys(array_keys($dfs), []);
        foreach ($towers as $k => $d): ?>
        <tr><td><?= htmlspecialchars($tt ? $tt->name('defenses', $k) : $k) ?></td><td colspan="2"><?= $fmt($dfs[$k] ?? 0) ?></td></tr>
        <?php endforeach; ?>
        <?php if ($tt): ?><tr class="intel-sum"><td>Punktewert</td><td colspan="2"><?= $fmt(Intel::unitPoints($tt, 'defenses', $dfs)) ?></td></tr><?php endif; ?>
    </table>
</div>
<?php endif; ?>

<?php if (isset($reports['systemstatus']) && isset($reports['systemstatus']['data']['incoming'])): $in = $reports['systemstatus']['data']['incoming']; ?>
<div class="card intel-dossier-card" id="systemstatus">
    <?= $card('systemstatus', '📡 Systemstatus') ?>
    <table class="intel-values">
        <tr><td>Angreifende Schiffe, Ankunft in 1 KT</td><td colspan="2" style="color:<?= ($in[1] ?? 0) > 0 ? 'var(--red)' : 'inherit' ?>;"><?= $fmt($in[1] ?? 0) ?></td></tr>
        <tr><td>Angreifende Schiffe, Ankunft in 2 KT</td><td colspan="2" style="color:<?= ($in[2] ?? 0) > 0 ? 'var(--red)' : 'inherit' ?>;"><?= $fmt($in[2] ?? 0) ?></td></tr>
    </table>
    <div class="intel-note">Nur Flotten, die die Scanner des Ziels bereits entdeckt haben.</div>
</div>
<?php endif; ?>

<?php if (isset($reports['technology'])): $te = $reports['technology']['data']; $vt = $tt ?? new Techtree($player['race']); ?>
<div class="card intel-dossier-card intel-wide" id="technology">
    <?= $card('technology', '🔬 Entwicklungen') ?>
    <?php foreach (['buildings' => 'Gebäude', 'research' => 'Forschungen'] as $cat => $l): ?>
    <div class="intel-sub"><?= $l ?> (<?= count($te[$cat] ?? []) ?>)</div>
    <div class="intel-chips">
        <?php foreach ($te[$cat] ?? [] as $k): ?><span class="ov-ship-chip"><?= htmlspecialchars($vt->name($cat, $k) ?: $k) ?></span><?php endforeach; ?>
        <?php if (empty($te[$cat])): ?><span class="text-muted text-sm">keine</span><?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (isset($reports['messages'])): $ms = $reports['messages']['data']['messages'] ?? []; ?>
<div class="card intel-dossier-card intel-wide" id="messages">
    <?= $card('messages', '✉ Nachrichten') ?>
    <?php if (!$ms): ?><div class="intel-note">Keine Nachrichten.</div><?php endif; ?>
    <?php foreach ($ms as $m): $atk = ($m['type'] ?? '') === 'combat'; ?>
    <div class="intel-msg <?= $atk ? 'combat' : '' ?>">
        <span class="intel-msg-time"><?= date('d.m. H:i', strtotime($m['sent_at'])) ?></span>
        <div><div class="intel-msg-subj"><?= htmlspecialchars($m['subject']) ?></div>
        <?php if (!empty($m['body'])): ?><div class="intel-msg-body"><?= htmlspecialchars($m['body']) ?></div><?php endif; ?></div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

</div>

<?php
$missing = array_diff(array_keys(Intel::MISSIONS), array_keys($reports));
$missing = array_filter($missing, fn($k) => empty(Intel::MISSIONS[$k]['sabotage']));
if (!isset($reports['probe'])) array_unshift($missing, 'probe');
if ($missing): ?>
<div class="intel-note" style="margin-top:0.75rem;">Noch keine Daten:
    <?= htmlspecialchars(implode(', ', array_map(fn($k) => $k === 'probe' ? 'Sondenbericht' : Intel::MISSIONS[$k]['label'], $missing))) ?>.</div>
<?php endif; ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
