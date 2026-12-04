<?php
$pageTitle = 'Aufklärungsbericht';
require ROOT . '/src/Views/game/partials/layout_start.php';

$allRaces = require ROOT . '/config/races.php';
$coord    = ($targetInfo['sector_number'] ?? '?') . ':' . ($targetInfo['system_number'] ?? '?');
$typeLabels = [
    'probe'        => 'Sonden-Bericht',
    'technology'   => 'Agenten: Technologie',
    'fleet'        => 'Agenten: Flottenaufstellung',
    'alliance'     => 'Agenten: Allianz',
    'messages'     => 'Agenten: Nachrichten',
    'systemstatus' => 'Agenten: Systemstatus',
];
// Wenn die Aktion mit ?target=X:Y aufgerufen wurde, diese auch beim Zurück
// mitnehmen, damit das Formular auf der Übersicht vorausgefüllt bleibt.
$backUrl = url('/game/'.$slug.'/intel' . (!empty($targetCoord) ? '?target='.urlencode($targetCoord) : ''));
?>

<?php if (!empty($error)):   ?><div class="alert alert-error"><?=   htmlspecialchars($error)   ?></div><?php endif; ?>
<?php if (!empty($success)): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<div style="display:flex; align-items:center; gap:0.75rem; margin-bottom:1.25rem;">
    <a href="<?= $backUrl ?>" class="btn btn-ghost btn-sm">← Zurück</a>
    <div class="game-page-title" style="margin-bottom:0;">
        <?= $typeLabels[$type] ?? 'Bericht' ?> –
        <span class="coord-badge"><?= $coord ?></span>
    </div>
    <span style="font-size:0.72rem; color:var(--text-muted); margin-left:auto;">
        Erfasst: <?= date('d.m.Y H:i', strtotime($report['gathered_at'])) ?>
    </span>
</div>

<div class="card">
<?php if ($type === 'probe'): ?>
    <div class="card-title">Sonden-Daten</div>
    <table style="width:100%; min-width:0; font-size:0.82rem;">
        <?php if (array_key_exists('online_recent', $data)): ?>
        <tr><td class="text-dim" style="padding:0.3rem 0; width:40%;">Online (letzte 12 h)</td>
            <td style="font-weight:600; color:<?= $data['online_recent'] ? 'var(--neon-green)' : 'var(--red)' ?>;">
                <?= $data['online_recent'] ? 'Ja' : 'Nein' ?>
            </td></tr>
        <?php endif; ?>
        <tr><td class="text-dim" style="padding:0.3rem 0; width:40%;">Spieler</td>
            <td style="font-weight:600;"><?= htmlspecialchars($data['username']) ?></td></tr>
        <tr><td class="text-dim" style="padding:0.3rem 0;">Rasse</td>
            <td style="color:var(--race-<?= $data['race'] ?>);"><?= $allRaces[$data['race']]['name'] ?? $data['race'] ?></td></tr>
        <tr><td class="text-dim" style="padding:0.3rem 0;">Punkte</td>
            <td style="color:var(--gold); font-weight:600;"><?= number_format($data['points']) ?></td></tr>
        <tr><td class="text-dim" style="padding:0.3rem 0;">Kollektoren</td>
            <td class="text-accent"><?= number_format($data['collectors']) ?></td></tr>
        <tr><td class="text-dim" style="padding:0.3rem 0;">Gebäude</td>
            <td><?= number_format($data['buildings'] ?? 0) ?></td></tr>
        <tr><td class="text-dim" style="padding:0.3rem 0;">Forschung</td>
            <td><?= number_format($data['research'] ?? 0) ?></td></tr>
        <tr><td class="text-dim" style="padding:0.3rem 0;">Schiffe gesamt</td>
            <td><?= number_format($data['ships_total']) ?></td></tr>
        <tr><td class="text-dim" style="padding:0.3rem 0;">Im Bau (Schiffe/Def.)</td>
            <td><?= number_format($data['in_build']) ?></td></tr>
        <tr><td class="text-dim" style="padding:0.3rem 0; vertical-align:top;">Ressourcen</td>
            <td>
                <?php foreach ($data['resources'] as $r => $v): ?>
                <div style="font-size:0.78rem; padding:0.1rem 0;">
                    <span class="text-muted"><?= ucfirst($r) ?>:</span> <?= number_format($v) ?>
                </div>
                <?php endforeach; ?>
            </td></tr>
        <?php if (!empty($data['defenses'])): ?>
        <tr><td class="text-dim" style="padding:0.3rem 0; vertical-align:top;">Verteidigung</td>
            <td><?php foreach ($data['defenses'] as $d): ?>
                <span style="margin-right:0.5rem; font-size:0.78rem;"><?= htmlspecialchars($d['type']) ?>: <?= $d['qty'] ?></span>
            <?php endforeach; ?></td></tr>
        <?php endif; ?>
    </table>

<?php elseif ($type === 'technology'): ?>
    <div class="card-title">Technologie-Stand</div>
    <?php
    $tt = new \DieEwigen\Models\Techtree($player['race']);
    $builtB = count($data['buildings'] ?? []);
    $builtR = count($data['research']  ?? []);
    $totalB = count($tt->all('buildings'));
    $totalR = count($tt->all('research'));
    ?>
    <div style="display:flex; gap:1.5rem; margin-bottom:1rem; font-size:0.82rem;">
        <span>Gebäude: <strong class="text-accent"><?= $builtB ?></strong> / <?= $totalB ?></span>
        <span>Forschung: <strong class="text-accent"><?= $builtR ?></strong> / <?= $totalR ?></span>
    </div>
    <?php if (!empty($data['buildings'])): ?>
    <div style="margin-bottom:0.75rem;">
        <div style="font-size:0.7rem; color:var(--text-muted); margin-bottom:0.3rem;">Gebäude</div>
        <div style="display:flex; flex-wrap:wrap; gap:0.25rem;">
            <?php foreach ($data['buildings'] as $k): ?>
            <span class="ov-ship-chip"><?= htmlspecialchars($tt->name('buildings', $k) ?: $k) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php if (!empty($data['research'])): ?>
    <div>
        <div style="font-size:0.7rem; color:var(--text-muted); margin-bottom:0.3rem;">Forschungen</div>
        <div style="display:flex; flex-wrap:wrap; gap:0.25rem;">
            <?php foreach ($data['research'] as $k): ?>
            <span class="ov-ship-chip"><?= htmlspecialchars($tt->name('research', $k) ?: $k) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

<?php elseif ($type === 'fleet'): ?>
    <div class="card-title">Flottenaufstellung</div>
    <?php
    $slotNames   = [0=>'Heimatflotte',1=>'Flotte 1',2=>'Flotte 2',3=>'Flotte 3'];
    $statusNames = ['home'=>'daheim','outbound'=>'unterwegs','defending'=>'verteidigt','returning'=>'Rückflug'];
    // Reihenfolge = Schiffsklassen wie im Techtree (Jäger zuerst). Neutrale Klassennamen,
    // damit der Bericht die Rasse nicht verrät (RaceVisibility).
    $classNames  = ['jaeger'=>'Jäger','jagdboot'=>'Jagdboot','zerstoerer'=>'Zerstörer','kreuzer'=>'Kreuzer',
                    'schlachtschiff'=>'Schlachtschiff','bomber'=>'Bomber','transmitterschiff'=>'Transmitter','traeger'=>'Träger'];
    $order = array_keys((new \DieEwigen\Models\Techtree('eternal'))->all('ships'));
    foreach (array_keys($classNames) as $k) if (!in_array($k, $order, true)) $order[] = $k;
    $sortShips = function (array $ships) use ($order): array {
        $out = [];
        foreach ($order as $k) if ((int)($ships[$k] ?? 0) > 0) $out[$k] = (int)$ships[$k];
        foreach ($ships as $k => $q) if ((int)$q > 0 && !isset($out[$k])) $out[$k] = (int)$q;
        return $out;
    };
    $fleetTotals = [];
    ?>
    <?php foreach ($data['fleets'] ?? [] as $fleet): ?>
    <div style="margin-bottom:0.75rem; padding:0.6rem; background:var(--bg-mid); border-radius:var(--radius);">
        <div style="font-size:0.78rem; color:var(--text-dim); margin-bottom:0.3rem;">
            <?= $slotNames[$fleet['slot_number']] ?? 'Flotte' ?>
            <span style="color:var(--text-muted); margin-left:0.5rem;"><?= htmlspecialchars($statusNames[$fleet['status']] ?? $fleet['status']) ?></span>
        </div>
        <?php $ships = $sortShips(json_decode($fleet['ships_json'] ?? '{}', true) ?: []); ?>
        <?php if ($ships): ?>
        <div style="display:flex; flex-wrap:wrap; gap:0.25rem;">
            <?php foreach ($ships as $shipKey => $qty): $fleetTotals[$shipKey] = ($fleetTotals[$shipKey] ?? 0) + $qty; ?>
            <span class="ov-ship-chip"><?= htmlspecialchars($classNames[$shipKey] ?? $shipKey) ?>: <?= number_format($qty) ?></span>
            <?php endforeach; ?>
        </div>
        <?php else: ?><span class="text-muted text-sm">Leer</span><?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php $fleetTotals = $sortShips($fleetTotals); if ($fleetTotals): ?>
    <div style="padding:0.6rem; border:1px solid rgba(var(--accent-rgb),0.35); border-radius:var(--radius);">
        <div style="font-size:0.78rem; color:var(--accent); font-weight:600; margin-bottom:0.3rem;">
            Summe aller Flotten <span style="color:var(--text-muted); font-weight:400; margin-left:0.5rem;"><?= number_format(array_sum($fleetTotals)) ?> Schiffe</span>
        </div>
        <div style="display:flex; flex-wrap:wrap; gap:0.25rem;">
            <?php foreach ($fleetTotals as $shipKey => $qty): ?>
            <span class="ov-ship-chip" style="font-weight:600;"><?= htmlspecialchars($classNames[$shipKey] ?? $shipKey) ?>: <?= number_format($qty) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

<?php elseif ($type === 'alliance'): ?>
    <div class="card-title">Allianz-Zugehörigkeit</div>
    <?php if ($data['alliance']): ?>
    <div style="font-size:1rem;">
        <span style="color:var(--accent); font-weight:700;">[<?= htmlspecialchars($data['alliance']['tag']) ?>]</span>
        <?= htmlspecialchars($data['alliance']['name']) ?>
    </div>
    <?php else: ?>
    <p class="text-muted">Kein Allianz-Mitglied.</p>
    <?php endif; ?>

<?php elseif ($type === 'messages'): ?>
    <div class="card-title">Nachrichten der letzten 24 Stunden</div>
    <?php $msgs = $data['messages'] ?? []; ?>
    <?php if (empty($msgs)): ?>
    <p class="text-muted text-sm">Keine relevanten Systemmeldungen in den letzten 24 Stunden.</p>
    <?php else: ?>
    <?php foreach ($msgs as $msg): ?>
    <div style="padding:0.4rem 0; border-bottom:1px solid rgba(30,45,80,0.3); font-size:0.78rem;">
        <span style="color:var(--text-muted); font-size:0.68rem;"><?= date('d.m. H:i', strtotime($msg['sent_at'])) ?></span>
        <span style="margin-left:0.5rem;"><?= htmlspecialchars($msg['subject']) ?></span>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

<?php elseif ($type === 'systemstatus'): ?>
    <div class="card-title">Systemstatus – Aufträge der Flotten 1–3</div>
    <?php
    $fleets = $data['fleets'] ?? [];
    $missionLabels = [
        'attack' => 'Angriff',
        'defend' => 'Verteidigung',
        'return' => 'Rückkehr',
    ];
    $statusLabels = [
        'outbound'  => 'unterwegs',
        'returning' => 'auf dem Rückweg',
        'defending' => 'in Verteidigung',
    ];
    ?>
    <?php if (empty($fleets)): ?>
    <p class="text-muted text-sm">Alle Flotten 1–3 sind im Heimatorbit.</p>
    <?php else: ?>
    <table style="width:100%; font-size:0.82rem;">
        <thead>
            <tr style="color:var(--text-muted); font-size:0.7rem; text-transform:uppercase; letter-spacing:0.06em;">
                <th style="text-align:left; padding:0.3rem 0;">Flotte</th>
                <th style="text-align:left;">Auftrag</th>
                <th style="text-align:left;">Status</th>
                <th style="text-align:right;">ETA</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($fleets as $f):
            $mission = $missionLabels[$f['mission'] ?? ''] ?? '—';
            $status  = $statusLabels[$f['status']  ?? ''] ?? $f['status'];
            $eta     = (int)($f['arrives_in_ticks'] ?? 0);
        ?>
        <tr>
            <td style="padding:0.3rem 0;">Flotte <?= (int)$f['slot_number'] ?></td>
            <td><?= htmlspecialchars($mission) ?></td>
            <td style="color:var(--text-dim);"><?= htmlspecialchars($status) ?></td>
            <td style="text-align:right; color:var(--gold); font-weight:600;">
                <?= $eta > 0 ? $eta . ' WT' : '—' ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
<?php endif; ?>
</div>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
