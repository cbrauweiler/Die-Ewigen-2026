<?php
/**
 * Verlaufsdiagramme der Statistikseiten (game/statistics.php, game/server_stats.php).
 * Erwartet $h und $num; liefert $short, $step und $chart(title, key, series).
 * Fadenkreuz/Tooltip: partials/st_chart_js.php am Seitenende einbinden.
 */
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

