<?php
$pageTitle = 'Statistik';
require ROOT . '/src/Views/game/partials/layout_start.php';

use DieEwigen\Core\PlayerStats;

$h   = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$num = fn($v) => number_format((float)$v, 0, ',', '.');

/** Kurze Achsenbeschriftung: 12,5 Mio. / 850 Tsd. */
$short = function (float $v) use ($num): string {
    if ($v >= 1_000_000) return str_replace(',0', '', number_format($v / 1_000_000, 1, ',', '.')) . ' Mio.';
    if ($v >= 10_000)    return str_replace(',0', '', number_format($v / 1_000, 1, ',', '.')) . ' Tsd.';
    return $num($v);
};

/** „Runder“ Achsenschritt: Achse geht bis 2 × Schritt (≥ Maximum). */
$step = function (float $max): float {
    $half = $max / 2;
    if ($half <= 1) return 1;
    $p = 10 ** floor(log10($half));
    foreach ([1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $f) if ($f * $p >= $half && $f * $p == floor($f * $p)) return $f * $p;
    return 10 * $p;
};

/**
 * Liniendiagramm (eine Reihe) als SVG, x nach Zeit. Daten für Fadenkreuz/Tooltip in data-*.
 * Werte stehen zusätzlich als Tabelle darunter (lesbar ohne Überfahren).
 */
$chart = function (string $title, string $key, array $series) use ($h, $num, $short, $step): string {
    $vals = array_map(fn($p) => (float)$p[$key], $series);
    $now  = end($vals);
    $first = $vals[0];
    $diff  = $now - $first;

    $W = 520; $H = 190; $L = 56; $R = 14; $T = 12; $B = 26;
    $pw = $W - $L - $R; $ph = $H - $T - $B;
    $ts = array_map(fn($p) => strtotime($p['t']), $series);
    $t0 = $ts[0]; $t1 = end($ts); $span = max(1, $t1 - $t0);
    $s  = $step(max(1, max($vals)));
    $top = 2 * $s;
    $x = fn($t) => round(count($ts) === 1 ? $L + $pw : $L + ($t - $t0) / $span * $pw, 1);
    $y = fn($v) => round($T + $ph - $v / $top * $ph, 1);

    $pts = [];
    $d = '';
    foreach ($vals as $i => $v) {
        $pts[] = [$x($ts[$i]), $y($v)];
        $d .= ($i ? 'L' : 'M') . $pts[$i][0] . ' ' . $pts[$i][1];
    }
    $base = $T + $ph;
    $last = end($pts);
    $area = $d . 'L' . $last[0] . ' ' . $base . 'L' . $pts[0][0] . ' ' . $base . 'Z';

    $svg = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . $h($title) . '">';
    foreach ([0, $s, $top] as $g) {
        $gy = $y($g);
        $svg .= '<line class="st-grid' . ($g == 0 ? ' st-base' : '') . '" x1="' . $L . '" x2="' . ($L + $pw) . '" y1="' . $gy . '" y2="' . $gy . '"/>'
              . '<text class="st-axis" x="' . ($L - 8) . '" y="' . ($gy + 4) . '" text-anchor="end">' . $h($short($g)) . '</text>';
    }
    // Zeitachse: Beginn, Mitte, jetzt
    $svg .= '<text class="st-axis" x="' . $L . '" y="' . ($H - 8) . '">' . date('d.m. H:i', $t0) . '</text>';
    if (count($ts) > 2) {
        $svg .= '<text class="st-axis" x="' . ($L + $pw / 2) . '" y="' . ($H - 8) . '" text-anchor="middle">' . date('d.m.', (int)(($t0 + $t1) / 2)) . '</text>';
    }
    $svg .= '<text class="st-axis" x="' . ($L + $pw) . '" y="' . ($H - 8) . '" text-anchor="end">jetzt</text>';
    if (count($pts) > 1) $svg .= '<path class="st-area" d="' . $area . '"/>';
    $svg .= '<path class="st-line" d="' . $d . '"/>';
    $svg .= '<circle class="st-dot" cx="' . $last[0] . '" cy="' . $last[1] . '" r="4"/>';
    $svg .= '<line class="st-cross" x1="0" x2="0" y1="' . $T . '" y2="' . $base . '" visibility="hidden"/>';
    $svg .= '<circle class="st-dot st-hover" cx="0" cy="0" r="4" visibility="hidden"/>';
    $svg .= '</svg>';

    $tipData = array_map(fn($p, $pt) => [
        'x' => $pt[0], 'y' => $pt[1],
        'l' => !empty($p['now']) ? 'jetzt' : date('d.m.Y H:i', strtotime($p['t'])) . ' Uhr',
        'v' => $num($p[$key]),
    ], $series, $pts);

    $rows = '';
    foreach (array_reverse($series) as $p) {
        $rows .= '<tr><td>' . (!empty($p['now']) ? 'jetzt' : date('d.m.Y H:i', strtotime($p['t'])) . ' Uhr') . '</td><td class="num">' . $num($p[$key]) . '</td></tr>';
    }
    $chip = $diff > 0 ? 'st-chip st-up' : ($diff < 0 ? 'st-chip st-down' : 'st-chip');
    $chipText = $diff == 0 ? 'unverändert' : ($diff > 0 ? '+' : '−') . $num(abs($diff));
    $note = count($series) < 2
        ? '<p class="st-note">Der Verlauf wird alle 6 Stunden (0, 6, 12, 18 Uhr) festgehalten – der erste Messpunkt folgt in Kürze.</p>'
        : '';

    return '<div class="card st-card">
        <div class="st-head">
            <span class="st-title">' . $h($title) . '</span>
            <span class="st-value">' . $num($now) . '</span>
            <span class="' . $chip . '">' . $chipText . ' in ' . \DieEwigen\Core\PlayerStats::SERIES_DAYS . ' Tagen</span>
        </div>' . $note . '
        <div class="st-chart" tabindex="0" data-points="' . $h(json_encode($tipData)) . '" data-w="' . $W . '" aria-label="' . $h($title) . ' – mit Pfeiltasten durch die Messpunkte">
            ' . $svg . '
            <div class="st-tip" hidden><b></b><small></small></div>
        </div>
        <details class="st-table"><summary>Alle ' . count($series) . ' Messwerte</summary>
            <div class="table-wrap"><table><thead><tr><th>Zeitpunkt</th><th class="num">' . $h($title) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>
        </details>
    </div>';
};

$weekday = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
$stolenSum = array_sum(array_column($thefts['stolen'], 'quantity'));
$lostSum   = array_sum(array_column($thefts['lost'], 'quantity'));
?>

<div class="game-page-title">Statistik</div>

<!-- ═══ Onlinezeiten ══════════════════════════════════════════════════════ -->
<div class="card st-card">
    <div class="st-head"><span class="st-title">Onlinezeiten</span><span class="text-muted st-sub">letzte <?= PlayerStats::ACTIVITY_DAYS ?> Tage, je Stunde</span></div>
    <div class="table-wrap">
    <div class="st-activity" role="table" aria-label="Onlinezeiten je Tag und Stunde">
        <span></span>
        <?php for ($hh = 0; $hh < 24; $hh++): ?><span class="st-hour"><?= $hh % 3 === 0 ? sprintf('%02d', $hh) : '' ?></span><?php endfor; ?>
        <?php foreach ($activity as $i => $day): $ts = strtotime($day['day']); $label = $i === 0 ? 'heute' : $weekday[(int)date('w', $ts)] . ' ' . date('d.m.', $ts); ?>
            <span class="st-day"><?= $h($label) ?></span>
            <?php foreach ($day['hours'] as $hh => $lvl): ?>
                <?php if ($lvl === null): ?>
                    <span class="st-cell st-future" title="<?= $h(date('d.m.', $ts) . ' ' . sprintf('%02d', $hh) . ' Uhr: noch nicht vergangen') ?>"></span>
                <?php else: ?>
                    <span class="st-cell st-lvl<?= (int)$lvl ?>" title="<?= $h(date('d.m.', $ts) . ' ' . sprintf('%02d', $hh) . ' Uhr: ' . PlayerStats::LEVELS[(int)$lvl]) ?>"></span>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>
    </div>
    <div class="st-legend">
        <?php foreach (PlayerStats::LEVELS as $lvl => $label): ?>
            <span><i class="st-cell st-lvl<?= $lvl ?>"></i><?= $h($label) ?></span>
        <?php endforeach; ?>
    </div>
</div>

<!-- ═══ Verlauf ═══════════════════════════════════════════════════════════ -->
<div class="st-charts">
    <?= $chart('Punkteverlauf', 'points', $series) ?>
    <?= $chart('Kollektorenverlauf', 'collectors', $series) ?>
</div>

<!-- ═══ Kollektorenraub ═══════════════════════════════════════════════════ -->
<div class="card st-card" style="padding:0; overflow:hidden;">
    <div class="st-tabs" role="tablist">
        <a href="?tab=stolen" class="st-tab<?= $tab === 'stolen' ? ' active' : '' ?>" role="tab" data-tab="stolen" aria-selected="<?= $tab === 'stolen' ? 'true' : 'false' ?>">
            Erbeutete Kollektoren <span class="st-count"><?= $num($stolenSum) ?></span>
        </a>
        <a href="?tab=lost" class="st-tab<?= $tab === 'lost' ? ' active' : '' ?>" role="tab" data-tab="lost" aria-selected="<?= $tab === 'lost' ? 'true' : 'false' ?>">
            Verlorene Kollektoren <span class="st-count"><?= $num($lostSum) ?></span>
        </a>
    </div>
    <?php foreach (['stolen' => 'Ziel', 'lost' => 'Angreifer'] as $key => $who): $list = $thefts[$key]; ?>
    <div class="st-pane" data-pane="<?= $key ?>" <?= $tab === $key ? '' : 'hidden' ?>>
        <?php if (!$list): ?>
            <p class="text-muted" style="padding:1rem; margin:0; font-size:0.85rem;">
                <?= $key === 'stolen' ? 'Bei deinen Angriffen wurden in dieser Runde noch keine Kollektoren erbeutet.' : 'Dir wurden in dieser Runde noch keine Kollektoren geraubt.' ?>
            </p>
        <?php else: ?>
        <div class="table-wrap">
        <table class="st-list">
            <thead><tr><th>Zeitpunkt</th><th><?= $who ?></th><th>Koordinaten</th><th class="num">Kollektoren</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($list as $r): $sec = (int)explode(':', $r['coord'])[0]; ?>
                <tr>
                    <td style="white-space:nowrap;"><?= $h(date('d.m.Y H:i', strtotime($r['time']))) ?></td>
                    <td><?= $r['name'] !== '' ? $h($r['name']) : '<span class="text-muted">gelöschter Spieler</span>' ?></td>
                    <td><?php if ($sec > 0): ?><a href="<?= url('/game/' . $slug . '/sector/' . $sec) ?>"><?= $h($r['coord']) ?></a><?php else: ?><?= $h($r['coord'] ?: '–') ?><?php endif; ?></td>
                    <td class="num"><b><?= $num($r['quantity']) ?></b></td>
                    <td style="text-align:right;"><a href="<?= url('/game/' . $slug . '/battle-report/' . (int)$r['report_id']) ?>" class="btn btn-ghost btn-sm">Bericht</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <p class="st-note" style="padding:0 1rem 0.8rem;">Koordinaten zum Zeitpunkt des Kampfes.</p>
</div>

<script>
(function () {
    // Tabs ohne Neuladen umschalten (Links funktionieren auch ohne JS)
    document.querySelectorAll('.st-tab').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            var t = a.dataset.tab;
            document.querySelectorAll('.st-tab').forEach(function (b) {
                b.classList.toggle('active', b === a);
                b.setAttribute('aria-selected', b === a ? 'true' : 'false');
            });
            document.querySelectorAll('.st-pane').forEach(function (p) { p.hidden = p.dataset.pane !== t; });
            history.replaceState(null, '', '?tab=' + t);
        });
    });

    // Fadenkreuz + Tooltip (Maus, Touch, Pfeiltasten)
    document.querySelectorAll('.st-chart').forEach(function (box) {
        var pts = JSON.parse(box.dataset.points || '[]');
        if (!pts.length) return;
        var svg = box.querySelector('svg'), cross = box.querySelector('.st-cross'),
            dot = box.querySelector('.st-hover'), tip = box.querySelector('.st-tip'),
            W = +box.dataset.w, cur = -1;
        function show(i) {
            cur = Math.max(0, Math.min(pts.length - 1, i));
            var p = pts[cur];
            cross.setAttribute('x1', p.x); cross.setAttribute('x2', p.x); cross.setAttribute('visibility', 'visible');
            dot.setAttribute('cx', p.x); dot.setAttribute('cy', p.y); dot.setAttribute('visibility', 'visible');
            tip.querySelector('b').textContent = p.v;
            tip.querySelector('small').textContent = p.l;
            tip.hidden = false;
            var r = svg.getBoundingClientRect(), px = p.x / W * r.width;
            tip.style.left = Math.min(Math.max(px, 60), r.width - 60) + 'px';
        }
        function hide() { cross.setAttribute('visibility', 'hidden'); dot.setAttribute('visibility', 'hidden'); tip.hidden = true; cur = -1; }
        function nearest(clientX) {
            var r = svg.getBoundingClientRect(), x = (clientX - r.left) / r.width * W, best = 0;
            pts.forEach(function (p, i) { if (Math.abs(p.x - x) < Math.abs(pts[best].x - x)) best = i; });
            return best;
        }
        box.addEventListener('pointermove', function (e) { show(nearest(e.clientX)); });
        box.addEventListener('pointerleave', hide);
        box.addEventListener('blur', hide);
        box.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
                e.preventDefault();
                show(cur < 0 ? pts.length - 1 : cur + (e.key === 'ArrowRight' ? 1 : -1));
            } else if (e.key === 'Escape') hide();
        });
    });
})();
</script>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
