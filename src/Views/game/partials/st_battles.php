<?php
/**
 * Kampfarchiv auf der Statistikseite (Core\BattleHistory). Filter laufen über GET-Parameter
 * (kampf, ergebnis, raub, seite) und funktionieren ohne JavaScript.
 * Erwartet: $battles ['sum', 'rows', 'total', 'page', 'pages', 'role', 'result', 'cols'], $h, $num, $slug
 */
use DieEwigen\Core\BattleHistory;

$bs    = $battles['sum'];
$bAll  = $bs['attack']['n'] + $bs['defense']['n'] + $bs['assist']['n'];
$bDraw = $bs['attack']['draw'] + $bs['defense']['draw'] + $bs['assist']['draw'];
$bLink = function (array $q) use ($battles, $slug): string {
    $p = array_merge(['kampf' => $battles['role'], 'ergebnis' => $battles['result'], 'raub' => $battles['cols'] ? 1 : 0, 'seite' => 1], $q);
    if ($p['kampf'] === 'all')    unset($p['kampf']);
    if ($p['ergebnis'] === 'all') unset($p['ergebnis']);
    if (!$p['raub'])              unset($p['raub']);
    if ($p['seite'] <= 1)         unset($p['seite']);
    return htmlspecialchars(url('/game/' . $slug . '/statistics') . ($p ? '?' . http_build_query($p) : '') . '#kaempfe');
};
$bCoord = function (string $c) use ($slug, $h): string {
    $sec = (int)explode(':', $c)[0];
    return $sec > 0 ? '<a href="' . url('/game/' . $slug . '/sector/' . $sec) . '">' . $h($c) . '</a>' : '–';
};
$bName = fn(array $p): string => $p['name'] !== '' ? $h($p['name']) : '<span class="text-muted">unbekannt</span>';
?>
<div class="card st-card" id="kaempfe" style="padding:0; overflow:hidden;">
    <nav class="st-tabs sb-tabs" aria-label="Art des Kampfes">
        <?php foreach (['all' => ['Alle Kämpfe', $bAll], 'attack' => ['Angriffe', $bs['attack']['n']],
                        'defense' => ['Verteidigungen', $bs['defense']['n']], 'assist' => ['Beistand', $bs['assist']['n']]] as $k => [$l, $n]): ?>
        <a href="<?= $bLink(['kampf' => $k]) ?>" class="st-tab<?= $battles['role'] === $k ? ' active" aria-current="true' : '' ?>"<?= $k === 'assist' ? ' title="Kämpfe, in denen du andere mitverteidigt hast"' : '' ?>><?= $l ?> <span class="st-count"><?= $num($n) ?></span></a>
        <?php endforeach; ?>
    </nav>

    <div class="sb-bar">
        <div class="sb-filter">
            <?php foreach (['all' => 'Alle'] + BattleHistory::RESULTS as $k => $l):
                if ($k === 'draw' && !$bDraw && $battles['result'] !== 'draw') continue; ?>
            <a href="<?= $bLink(['ergebnis' => $k]) ?>" class="sb-chip<?= $battles['result'] === $k ? ' active" aria-current="true' : '' ?>"><?= $l ?></a>
            <?php endforeach; ?>
            <a href="<?= $bLink(['raub' => $battles['cols'] ? 0 : 1]) ?>" class="sb-chip<?= $battles['cols'] ? ' active" aria-current="true' : '' ?>" title="Nur Kämpfe, in denen Kollektoren geraubt wurden">Nur mit Kollektorraub</a>
        </div>
        <div class="sb-sum">Kollektoren: <b class="sb-plus"><?= $num($bs['stolen']) ?></b> erbeutet, <b class="sb-minus"><?= $num($bs['taken']) ?></b> verloren</div>
    </div>

    <?php if (!$battles['rows']): ?>
        <p class="text-muted sb-empty"><?= $bAll ? 'Keine Kämpfe mit diesem Filter.' : 'Du warst in dieser Runde noch an keinem Kampf beteiligt.' ?></p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="st-list">
        <thead><tr><th>Zeitpunkt</th><th>Art</th><th>Ergebnis</th><th>Gegner</th><th>Koordinaten</th>
            <th class="num" title="Punktewert der eigenen zerstörten Schiffe und Türme">Eigene Verluste</th><th class="num">Kollektoren</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($battles['rows'] as $b): $f = $b['foes'][0] ?? ['name' => '', 'coord' => '']; $more = count($b['foes']) - 1; ?>
            <tr>
                <td style="white-space:nowrap;"><?= $h(date('d.m.Y H:i', strtotime($b['time']))) ?></td>
                <td><?= BattleHistory::ROLES[$b['role']] ?><?php if ($b['helped']): ?><small class="sb-sub">für <?= $bName($b['helped']) ?></small><?php endif; ?></td>
                <td><span class="sb-res sb-<?= $b['result'] ?>"><?= BattleHistory::RESULTS[$b['result']] ?></span></td>
                <td><?= $bName($f) ?><?php if ($more > 0): ?> <span class="text-muted" title="<?= $h(implode(', ', array_column(array_slice($b['foes'], 1), 'name'))) ?>">+<?= $more ?></span><?php endif; ?></td>
                <td><?= $bCoord($f['coord']) ?></td>
                <td class="num"><?= $b['lost'] === null ? '–' : $num($b['lost']) ?></td>
                <td class="num"><?php if ($b['collectors'] > 0): ?><b class="sb-plus">+<?= $num($b['collectors']) ?></b><?php elseif ($b['collectors'] < 0): ?><b class="sb-minus">−<?= $num(-$b['collectors']) ?></b><?php else: ?><span class="text-muted">–</span><?php endif; ?></td>
                <td style="text-align:right;"><a href="<?= url('/game/' . $slug . '/battle-report/' . $b['id']) ?>" class="btn btn-ghost btn-sm">Bericht</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php if ($battles['pages'] > 1): ?>
    <div class="sb-pager">
        <?php if ($battles['page'] > 1): ?><a class="btn btn-ghost btn-sm" href="<?= $bLink(['seite' => $battles['page'] - 1]) ?>">← Neuere</a><?php endif; ?>
        <span class="text-muted">Seite <?= $battles['page'] ?> von <?= $battles['pages'] ?> · <?= $num($battles['total']) ?> Kämpfe</span>
        <?php if ($battles['page'] < $battles['pages']): ?><a class="btn btn-ghost btn-sm" href="<?= $bLink(['seite' => $battles['page'] + 1]) ?>">Ältere →</a><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
    <p class="st-note" style="padding:0.6rem 1rem 0.8rem; margin:0;">Alle Kämpfe dieser Runde, auch wenn du die Nachricht dazu gelöscht hast. Koordinaten zum Zeitpunkt des Kampfes.</p>
</div>
