<?php
/**
 * Tools → Balance (AdminBalanceController::index, Daten aus Core\BalanceStats).
 * Erwartet: $servers, $server, $days, $who, $stats, $error, $names, $races
 */
$pageTitle = 'Balance – ' . $server['name'];
require ROOT . '/src/Views/partials/header.php';
use DieEwigen\Core\BalanceStats;

$h    = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$num  = fn($n) => number_format((float)$n, 0, ',', '.');
$pct  = fn($v) => $v === null ? '–' : str_replace('.', ',', (string)$v) . ' %';
$rn   = fn($r) => $races[$r]['name'] ?? $r;
$rc   = fn($r) => $races[$r]['color'] ?? 'var(--accent)';
$MIN  = 20;   // darunter: zu wenig Kämpfe für eine Aussage (grau)
// Siegquote einfärben: grün/rot, je weiter sie von 50 % abweicht
$tone = function (?float $v, int $n) use ($MIN): string {
    if ($v === null || $n < $MIN) return 'bal-few';
    return $v >= 65 ? 'bal-hi' : ($v <= 35 ? 'bal-lo' : '');
};
$link = fn(array $q) => url('/admin/balance?' . http_build_query(array_merge(['server' => $server['id'], 'days' => $days, 'who' => $who], $q)));
$R    = BalanceStats::RACES;
$shipKeys = \DieEwigen\Core\ServerStats::shipNames();   // Schiffsklassen (einmal laden)
?>

<div class="container" style="max-width:1200px;">
    <div class="admin-header">
        <div>
            <h1 class="page-title">⚖ Balance – <?= $h($server['name']) ?></h1>
            <p class="page-subtitle" style="margin-bottom:0;">
                Auswertung der echten Kämpfe dieser Runde<?= $stats && $stats['battles'] ? ' · ' . $num($stats['battles']) . ' Kämpfe'
                    . ' (' . date('d.m. H:i', strtotime($stats['first'])) . ' – ' . date('d.m. H:i', strtotime($stats['last'])) . ')' : '' ?>
                <?php if ($stats): ?> · Stand <?= date('H:i', strtotime($stats['computed_at'])) ?><?php endif; ?>
            </p>
        </div>
        <div style="display:flex; gap:.5rem; flex-wrap:wrap; align-items:center;">
            <?php if (count($servers) > 1): ?>
            <form method="GET" action="<?= url('/admin/balance') ?>">
                <input type="hidden" name="days" value="<?= (int)$days ?>">
                <input type="hidden" name="who" value="<?= $h($who) ?>">
                <select name="server" onchange="this.form.submit()" style="width:auto;">
                    <?php foreach ($servers as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === (int)$server['id'] ? 'selected' : '' ?>><?= $h($s['name']) ?></option><?php endforeach; ?>
                </select>
            </form>
            <?php endif; ?>
            <?php foreach ([0 => 'Ganze Runde', 30 => '30 Tage', 7 => '7 Tage'] as $d => $l): ?>
                <a href="<?= $link(['days' => $d]) ?>" class="btn btn-<?= $d === $days ? 'outline' : 'ghost' ?> btn-sm"><?= $l ?></a>
            <?php endforeach; ?>
            <a href="<?= $link(['refresh' => 1]) ?>" class="btn btn-ghost btn-sm" title="Zwischenspeicher (5 min) umgehen">↻</a>
        </div>
    </div>

    <nav class="bal-who" aria-label="Beteiligte">
        <span class="text-muted">Kämpfe:</span>
        <?php foreach (BalanceStats::WHO as $k => $l): ?>
            <a href="<?= $link(['who' => $k]) ?>" class="sb-chip<?= $k === $who ? ' active" aria-current="true' : '' ?>"><?= $l ?></a>
        <?php endforeach; ?>
        <small class="text-muted">„Mit Menschen“: mindestens ein Beteiligter ist ein Spieler.</small>
    </nav>

    <?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>

    <?php if ($stats): $rs = $stats['races']; $pl = array_column($stats['players'], null, 'race'); ?>

    <?php if ($stats['battles'] === 0): ?>
        <div class="alert alert-info">Für diese Auswahl gab es noch keine Kämpfe.</div>
    <?php endif; ?>

    <div class="card">
        <div class="card-title">Rassen</div>
        <div class="table-wrap"><table class="bal-table">
            <thead><tr>
                <th>Rasse</th><th class="num">Spieler</th><th class="num">Ø Punkte</th>
                <th class="num">Angriffe</th><th class="num" title="Anteil gewonnener Angriffe">Siegquote</th>
                <th class="num">Verteidigt</th><th class="num" title="Anteil abgewehrter Angriffe">Haltequote</th>
                <th class="num" title="Vernichtete gegnerische Punkte ÷ eigene verlorene Punkte (Angriff + Verteidigung)">Effizienz</th>
                <th class="num" title="Ø HP-Verlust als Angreifer / als Verteidiger">Ø HP-Verlust A / V</th>
                <th class="num">Koll. erbeutet</th>
            </tr></thead>
            <tbody>
            <?php foreach ($R as $r): $x = $rs[$r]; $p = $pl[$r] ?? []; ?>
                <tr>
                    <td><span class="hof-dot" style="--rc:<?= $h($rc($r)) ?>"></span><?= $h($rn($r)) ?></td>
                    <td class="num"><?= (int)($p['humans'] ?? 0) ?><?= !empty($p['npcs']) ? ' <span class="text-muted">+' . (int)$p['npcs'] . ' NPC</span>' : '' ?></td>
                    <td class="num"><?= $num($p['avg_points'] ?? 0) ?></td>
                    <td class="num"><?= $num($x['att']) ?></td>
                    <td class="num <?= $tone($x['att_rate'], $x['att']) ?>"><?= $pct($x['att_rate']) ?></td>
                    <td class="num"><?= $num($x['def']) ?></td>
                    <td class="num <?= $tone($x['def_rate'], $x['def']) ?>"><?= $pct($x['def_rate']) ?></td>
                    <td class="num <?= $x['eff'] === null ? 'bal-few' : ($x['eff'] >= 1.5 ? 'bal-hi' : ($x['eff'] <= 0.67 ? 'bal-lo' : '')) ?>"><?= $x['eff'] === null ? '–' : str_replace('.', ',', (string)$x['eff']) ?></td>
                    <td class="num"><?= $pct($x['att_hp']) ?> / <?= $pct($x['def_hp']) ?></td>
                    <td class="num"><?= $num($x['stolen']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="form-hint" style="margin-top:.6rem;">Grün/rot = Siegquote ≥ 65 % bzw. ≤ 35 %, Effizienz ≥ 1,5 bzw. ≤ 0,67. Grau = weniger als <?= $MIN ?> Kämpfe, kaum aussagekräftig.
            Siegquoten hängen stark davon ab, wen man angreift – die Matrix unten trennt das nach Gegner auf.</p>
    </div>

    <div class="bal-cols">
        <div class="card">
            <div class="card-title">Angreifer × Verteidiger <span class="text-muted" style="font-weight:400;">(Siegquote des Angreifers)</span></div>
            <div class="table-wrap"><table class="bal-table bal-matrix">
                <thead><tr><th>Angreifer ↓ / Ziel →</th><?php foreach ($R as $d): ?><th class="num"><?= $h($rn($d)) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach ($R as $a): ?>
                    <tr><td><span class="hof-dot" style="--rc:<?= $h($rc($a)) ?>"></span><?= $h($rn($a)) ?></td>
                    <?php foreach ($R as $d): $m = $stats['matrix'][$a][$d] ?? null; $v = $m ? round($m[1] / $m[0] * 100) : null; ?>
                        <td class="num <?= $m ? $tone((float)$v, $m[0]) : 'bal-few' ?>"><?= $m ? $v . ' %<span class="bal-n">' . $num($m[0]) . '</span>' : '–' ?></td>
                    <?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
        <div class="card">
            <div class="card-title">Mensch / NPC</div>
            <table class="bal-table">
                <thead><tr><th>Paarung</th><th class="num">Angriffe</th><th class="num">Siegquote</th></tr></thead>
                <tbody>
                <?php foreach (['Mensch → Mensch', 'Mensch → NPC', 'NPC → Mensch', 'NPC → NPC'] as $k): $m = $stats['pairs'][$k] ?? null; $v = $m ? round($m[1] / $m[0] * 100, 1) : null; ?>
                    <tr><td><?= $h($k) ?></td><td class="num"><?= $num($m[0] ?? 0) ?></td><td class="num <?= $m ? $tone($v, $m[0]) : 'bal-few' ?>"><?= $pct($v) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="form-hint" style="margin-top:.6rem;">NPCs greifen nur an, wenn ihre Simulation einen Sieg verspricht – eine hohe Quote bei „NPC → Mensch“ ist daher normal, eine niedrige deutet auf eine schlechte Schätzung hin.</p>
        </div>
    </div>

    <div class="bal-cols">
        <?php foreach (['att' => 'Schiffe im Angriff', 'def' => 'Schiffe in der Verteidigung'] as $side => $title): $u = $stats['units'][$side]; ?>
        <div class="card">
            <div class="card-title"><?= $h($title) ?></div>
            <table class="bal-table">
                <thead><tr><th>Klasse</th><th class="num">Eingesetzt</th><th class="num">Verloren</th><th class="num">Verlustquote</th></tr></thead>
                <tbody>
                <?php foreach ($names as $k => $label): if (!isset($u[$k]) || !isset($shipKeys[$k])) continue; [$b, $l] = $u[$k]; ?>
                    <tr><td><?= $h($label) ?></td><td class="num"><?= $num($b) ?></td><td class="num"><?= $num($l) ?></td>
                        <td class="num"><span class="bal-bar" style="--w:<?= $b ? round($l / $b * 100) : 0 ?>%"></span><?= $pct($b ? round($l / $b * 100, 1) : 0) ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$u): ?><tr><td colspan="4" class="text-muted">Keine Daten.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="bal-cols">
        <div class="card">
            <div class="card-title">Türme</div>
            <table class="bal-table">
                <thead><tr><th>Turm</th><th class="num">Im Kampf</th><th class="num">Verloren</th><th class="num">Verlustquote</th></tr></thead>
                <tbody>
                <?php $u = $stats['units']['tower']; foreach ($names as $k => $label): if (!isset($u[$k])) continue; [$b, $l] = $u[$k]; ?>
                    <tr><td><?= $h($label) ?></td><td class="num"><?= $num($b) ?></td><td class="num"><?= $num($l) ?></td>
                        <td class="num"><span class="bal-bar" style="--w:<?= $b ? round($l / $b * 100) : 0 ?>%"></span><?= $pct($b ? round($l / $b * 100, 1) : 0) ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$u): ?><tr><td colspan="4" class="text-muted">Keine Daten.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="card">
            <div class="card-title">Flotten der Spieler <span class="text-muted" style="font-weight:400;">(Anteil am Flottenpunktwert, nur Menschen, aktueller Bestand)</span></div>
            <?php
            $classes = array_keys($shipKeys);
            $pal = ['#5b8def', '#46c2a8', '#e0a83a', '#d9534f', '#a66bd8', '#7fb3d5', '#e67e22', '#95a5a6', '#c0ca33', '#ec407a'];
            $col = []; foreach ($classes as $i => $k) $col[$k] = $pal[$i % count($pal)];
            ?>
            <?php foreach ($R as $r): $f = $stats['fleets'][$r] ?? []; $tot = array_sum(array_column($f, 'fp')); ?>
                <div class="bal-mix-row">
                    <span class="bal-mix-race"><span class="hof-dot" style="--rc:<?= $h($rc($r)) ?>"></span><?= $h($rn($r)) ?></span>
                    <div class="bal-mix">
                        <?php if ($tot > 0): foreach ($classes as $k): if (empty($f[$k]['fp'])) continue; $w = $f[$k]['fp'] / $tot * 100; ?>
                            <span style="flex:<?= round($w, 2) ?>; background:<?= $col[$k] ?>;" title="<?= $h($names[$k] ?? $k) ?>: <?= round($w, 1) ?> % (<?= $num($f[$k]['n']) ?> Stück)"></span>
                        <?php endforeach; else: ?><em class="text-muted text-xs">keine Schiffe</em><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <div class="hof-racelegend text-xs text-muted" style="margin-top:.6rem;">
                <?php foreach ($classes as $k): ?><span><span class="hof-dot" style="--rc:<?= $col[$k] ?>"></span><?= $h($names[$k] ?? $k) ?></span><?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
