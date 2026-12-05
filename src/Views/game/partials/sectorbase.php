<?php
/**
 * Partial: Sektorraumbasis als modulare, animierte SVG-Grafik.
 *
 * Erwartet: $sbBuilt (array building_key => mixed) – gebaute Sektorgebäude.
 * Jedes Sektorgebäude fügt der Station ein eigenes Modul hinzu:
 *   sektor_raumbasis           – Kern: Hauptachse mit Kommandomodul, rotierender Habitat-Torus,
 *                                Gitterträger mit Solarflügeln, Reaktor mit Radiatoren
 *   sektor_handelszentrum      – Dock-Terminal links mit angedockten Frachtern, anfliegendem
 *                                Shuttle und Anflugbefeuerung
 *   sektor_raumwerft           – Trockendock rechts: Schiff im Bau, Roboterarme, Flutlicht
 *   sektor_scannerphalanx      – Sensormast mit Phased-Array-Paneelen, rotierender Schüssel
 *   sektor_sprungfeldbegrenzer – Emitter-Spulen am Torus und Verzerrungsblase
 * Farben der Lichter folgen dem Rassen-Theme (--accent); Animationen nur per CSS
 * (negative Delays, kein Standbild) und bei prefers-reduced-motion abgeschaltet.
 */
$sbHas = fn(string $k): bool => isset($sbBuilt[$k]);
$hasSfb     = $sbHas('sektor_sprungfeldbegrenzer');
$hasWerft   = $sbHas('sektor_raumwerft');
$hasHandel  = $sbHas('sektor_handelszentrum');
$hasScanner = $sbHas('sektor_scannerphalanx');

$sbModules = ['Sektorraumbasis'];
if ($hasHandel)  $sbModules[] = 'Handelszentrum';
if ($hasWerft)   $sbModules[] = 'Raumwerft';
if ($hasScanner) $sbModules[] = 'Scannerphalanx';
if ($hasSfb)     $sbModules[] = 'Sprungfeldbegrenzer';

$u = 'sb' . substr(md5(uniqid('', true)), 0, 6); // eindeutige IDs, falls mehrfach eingebunden
$r1 = fn(float $v): string => (string)round($v, 1);

/** Senkrechter Zylinder (Achsensegment) mit beleuchtetem Deckel und Paneelfugen. */
$cylV = function (float $cx, float $y1, float $y2, float $r, float $seg = 16) use ($u, $r1): string {
    $ry = $r * 0.3;
    $h  = '<rect x="' . $r1($cx - $r) . '" y="' . $r1($y1) . '" width="' . $r1(2 * $r) . '" height="' . $r1($y2 - $y1) . '" fill="url(#' . $u . 'cylV)"/>'
        . '<ellipse cx="' . $r1($cx) . '" cy="' . $r1($y2) . '" rx="' . $r1($r) . '" ry="' . $r1($ry) . '" fill="url(#' . $u . 'cylV)"/>';
    for ($y = $y1 + $seg; $y < $y2 - 2; $y += $seg) {
        $h .= '<path d="M' . $r1($cx - $r) . ',' . $r1($y) . ' A' . $r1($r) . ',' . $r1($ry) . ' 0 0 0 ' . $r1($cx + $r) . ',' . $r1($y) . '" class="sb-seam"/>';
    }
    return $h . '<ellipse cx="' . $r1($cx) . '" cy="' . $r1($y1) . '" rx="' . $r1($r) . '" ry="' . $r1($ry) . '" fill="url(#' . $u . 'cap)"/>';
};

/** Waagerechter Zylinder (Druckmodul) mit sichtbarem Endstück links oder rechts. */
$cylH = function (float $x1, float $x2, float $cy, float $r, string $capSide = 'left', float $seg = 18) use ($u, $r1): string {
    $rx = $r * 0.32;
    $h  = '<rect x="' . $r1($x1) . '" y="' . $r1($cy - $r) . '" width="' . $r1($x2 - $x1) . '" height="' . $r1(2 * $r) . '" fill="url(#' . $u . 'cylH)"/>';
    for ($x = $x1 + $seg; $x < $x2 - 2; $x += $seg) {
        $h .= '<path d="M' . $r1($x) . ',' . $r1($cy - $r) . ' A' . $r1($rx) . ',' . $r1($r) . ' 0 0 1 ' . $r1($x) . ',' . $r1($cy + $r) . '" class="sb-seam"/>';
    }
    $ex = $capSide === 'left' ? $x1 : $x2;
    return $h . '<ellipse cx="' . $r1($ex) . '" cy="' . $r1($cy) . '" rx="' . $r1($rx) . '" ry="' . $r1($r) . '" fill="url(#' . $u . 'capH)"/>';
};

/** Solarflügel (Parallelogramm mit Zellraster und wandernder Spiegelung). */
$solar = function (float $x, float $y, float $w, float $h, string $id) use ($u, $r1): string {
    $dx = $h * 0.22;
    $pts = $r1($x) . ',' . $r1($y) . ' ' . $r1($x + $w) . ',' . $r1($y) . ' ' . $r1($x + $w - $dx) . ',' . $r1($y + $h) . ' ' . $r1($x - $dx) . ',' . $r1($y + $h);
    $s = '<clipPath id="' . $u . $id . '"><polygon points="' . $pts . '"/></clipPath>'
       . '<polygon points="' . $pts . '" fill="url(#' . $u . 'solar)"/>';
    $grid = '';
    for ($gx = $x + 9; $gx < $x + $w - 1; $gx += 9) $grid .= 'M' . $r1($gx) . ',' . $r1($y) . ' L' . $r1($gx - $dx) . ',' . $r1($y + $h) . ' ';
    for ($i = 1; $i < 4; $i++) { $gy = $y + $h * $i / 4; $o = $dx * $i / 4; $grid .= 'M' . $r1($x - $o) . ',' . $r1($gy) . ' L' . $r1($x + $w - $o) . ',' . $r1($gy) . ' '; }
    $s .= '<path d="' . $grid . '" stroke="#5f86c4" stroke-width=".5" stroke-opacity=".45" fill="none"/>'
        . '<g clip-path="url(#' . $u . $id . ')"><rect class="sb-glint" x="' . $r1($x - 60) . '" y="' . $r1($y) . '" width="40" height="' . $r1($h) . '" fill="url(#' . $u . 'glint)"/></g>'
        . '<polygon points="' . $pts . '" fill="none" stroke="#c9a76a" stroke-width="1.1"/>';
    return $s;
};

/** Frachter (Nase nach rechts, Länge ~112) – in eine transform-Gruppe einbetten. */
$freighter = function (bool $enginesOn = false) use ($u): string {
    $s = '<path d="M0,-8 L78,-10 Q102,-9 114,0 Q102,9 78,10 L0,8 Z" fill="url(#' . $u . 'hull)"/>'
       . '<path d="M0,-8 L78,-10 Q102,-9 114,0 L0,0 Z" fill="#fff" opacity=".12"/>';
    foreach ([8, 24, 40, 56] as $cx) {
        $s .= '<rect x="' . $cx . '" y="-14" width="14" height="28" rx="2.5" fill="url(#' . $u . 'cylV)"/>'
            . '<rect x="' . $cx . '" y="-14" width="14" height="4" rx="1.5" fill="#e6ebf2" opacity=".55"/>';
    }
    $s .= '<rect x="11" y="-1" width="58" height="1.6" class="sb-light" opacity=".7"/>'
        . '<ellipse cx="92" cy="-4" rx="9" ry="3" fill="#1b2433"/><ellipse cx="92" cy="-4.6" rx="6" ry="1.4" class="sb-light" opacity=".8"/>'
        . '<rect x="-8" y="-6" width="9" height="5" fill="#4b5465"/><rect x="-8" y="1" width="9" height="5" fill="#4b5465"/>';
    if ($enginesOn) {
        $s .= '<ellipse cx="-14" cy="-3.5" rx="9" ry="2.6" fill="url(#' . $u . 'engine)" class="sb-flicker"/>'
            . '<ellipse cx="-14" cy="3.5" rx="9" ry="2.6" fill="url(#' . $u . 'engine)" class="sb-flicker"/>';
    }
    return $s . '<circle cx="114" cy="0" r="1.6" class="sb-red sb-blink"/>';
};

/** Fachwerkträger zwischen zwei Punkten (zwei Gurte mit Diagonalen). */
$truss = function (float $x1, float $y1, float $x2, float $y2, float $h = 8, float $bay = 12, string $cls = 'sb-truss') use ($r1): string {
    $len = hypot($x2 - $x1, $y2 - $y1); $ux = ($x2 - $x1) / $len; $uy = ($y2 - $y1) / $len;
    $nx = -$uy * $h / 2; $ny = $ux * $h / 2;
    $d = 'M' . $r1($x1 + $nx) . ',' . $r1($y1 + $ny) . ' L' . $r1($x2 + $nx) . ',' . $r1($y2 + $ny)
       . ' M' . $r1($x1 - $nx) . ',' . $r1($y1 - $ny) . ' L' . $r1($x2 - $nx) . ',' . $r1($y2 - $ny);
    $n = max(1, (int)floor($len / $bay));
    for ($i = 0; $i < $n; $i++) {
        $a = $i * $len / $n; $b = ($i + 1) * $len / $n; $sg = $i % 2 ? 1 : -1;
        $d .= ' M' . $r1($x1 + $ux * $a + $sg * $nx) . ',' . $r1($y1 + $uy * $a + $sg * $ny)
            . ' L' . $r1($x1 + $ux * $b - $sg * $nx) . ',' . $r1($y1 + $uy * $b - $sg * $ny);
    }
    return '<path d="' . $d . '" class="' . $cls . '"/>';
};

// Habitat-Torus
$tcx = 400; $tcy = 236; $trx = 205; $try = 60;
$arcBack  = "M" . ($tcx - $trx) . ",$tcy A$trx,$try 0 0 1 " . ($tcx + $trx) . ",$tcy";
$arcFront = "M" . ($tcx - $trx) . ",$tcy A$trx,$try 0 0 0 " . ($tcx + $trx) . ",$tcy";
?>
<svg class="sb-svg" viewBox="0 0 800 460" role="img" xmlns="http://www.w3.org/2000/svg"
     aria-label="<?= htmlspecialchars(implode(', ', $sbModules)) ?>">
    <title><?= htmlspecialchars(implode(' · ', $sbModules)) ?></title>
    <style>
        .sb-svg { display:block; width:100%; height:auto; overflow:hidden; }
        .sb-seam   { fill:none; stroke:#0a0e16; stroke-width:.8; stroke-opacity:.35; }
        .sb-truss  { fill:none; stroke:#97a2b3; stroke-width:1.3; stroke-linecap:round; }
        .sb-truss-b { fill:none; stroke:#5d6879; stroke-width:1.1; stroke-linecap:round; }
        .sb-light  { fill:var(--accent); }
        .sb-lstroke { stroke:var(--accent); fill:none; }
        .sb-red    { fill:#ff4d3d; }
        .sb-green  { fill:#3dff7a; }
        .sb-white  { fill:#ffffff; }
        .sb-amber  { fill:#ffb648; }

        .sb-blink   { animation: sbBlink 2s steps(1) infinite; }
        .sb-blink.d1 { animation-delay: -.7s; } .sb-blink.d2 { animation-delay: -1.3s; }
        .sb-strobe  { animation: sbStrobe 2.4s linear infinite; }
        .sb-rot     { animation: sbFlow 11s linear infinite; }
        .sb-rot-b   { animation: sbFlowB 11s linear infinite; }
        .sb-pulse   { animation: sbPulse 4s ease-in-out infinite; }
        .sb-flicker { animation: sbFlicker .18s steps(2) infinite; }
        .sb-glint   { animation: sbGlint 7s ease-in-out infinite; }
        .sb-seq     { animation: sbSeq 1.5s linear infinite; opacity: .15; }
        .sb-spark   { animation: sbSpark 1.3s steps(1) infinite; opacity: 0; }
        .sb-spark.d1 { animation-delay: -.45s; } .sb-spark.d2 { animation-delay: -.9s; }
        .sb-arm     { transform-box: view-box; animation: sbArm 5s ease-in-out infinite alternate; }
        .sb-arm2    { transform-box: view-box; animation: sbArm2 6s ease-in-out infinite alternate; }
        .sb-shuttle { animation: sbDock 14s ease-in-out infinite; }
        .sb-dish    { transform-box: fill-box; transform-origin: 50% 50%; animation: sbDish 6s linear infinite; }
        .sb-ping    { transform-box: fill-box; transform-origin: center; animation: sbPing 3.6s ease-out infinite; opacity: 0; }
        .sb-ping.d1 { animation-delay: -1.8s; }
        .sb-field   { animation: sbField 6s ease-in-out infinite; }
        .sb-arc     { animation: sbArc 1.6s linear infinite; }
        @keyframes sbBlink   { 0%, 50% { opacity: 1; } 51%, 100% { opacity: .1; } }
        @keyframes sbStrobe  { 0%, 4% { opacity: 1; } 5%, 100% { opacity: 0; } }
        @keyframes sbFlow    { to { stroke-dashoffset: -250; } }
        @keyframes sbFlowB   { to { stroke-dashoffset: 250; } }
        @keyframes sbPulse   { 0%, 100% { opacity: .6; } 50% { opacity: 1; } }
        @keyframes sbFlicker { 0% { opacity: .85; } 100% { opacity: 1; } }
        @keyframes sbGlint   { 0%, 55% { transform: translateX(0); } 100% { transform: translateX(200px); } }
        @keyframes sbSeq     { 0%, 18% { opacity: 1; } 30%, 100% { opacity: .15; } }
        @keyframes sbSpark   { 0%, 14% { opacity: 1; } 15%, 100% { opacity: 0; } }
        @keyframes sbArm     { from { transform: rotate(-4deg); } to { transform: rotate(5deg); } }
        @keyframes sbArm2    { from { transform: rotate(4deg); } to { transform: rotate(-5deg); } }
        @keyframes sbDock    { 0% { transform: translate(-150px, 110px); opacity: 0; } 8% { opacity: 1; }
                               50%, 78% { transform: translate(0, 0); opacity: 1; }
                               92%, 100% { transform: translate(-150px, 110px); opacity: 0; } }
        @keyframes sbDish    { 0% { transform: scaleX(1); } 25% { transform: scaleX(.15); } 50% { transform: scaleX(-1); }
                               75% { transform: scaleX(-.15); } 100% { transform: scaleX(1); } }
        @keyframes sbPing    { 0% { transform: scale(.08); opacity: .8; } 100% { transform: scale(1); opacity: 0; } }
        @keyframes sbField   { 0%, 100% { opacity: .55; } 50% { opacity: .9; } }
        @keyframes sbArc     { to { stroke-dashoffset: -40; } }
        @media (prefers-reduced-motion: reduce) { .sb-svg * { animation: none !important; } }
    </style>
    <defs>
        <!-- Licht von oben links -->
        <linearGradient id="<?= $u ?>cylV" x1="0" y1="0" x2="1" y2="0">
            <stop offset="0" stop-color="#2b323f"/><stop offset=".22" stop-color="#aeb8c6"/>
            <stop offset=".38" stop-color="#eef2f7"/><stop offset=".62" stop-color="#7e8899"/>
            <stop offset="1" stop-color="#1c212c"/>
        </linearGradient>
        <linearGradient id="<?= $u ?>cylH" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#c3ccd8"/><stop offset=".28" stop-color="#f1f4f8"/>
            <stop offset=".6" stop-color="#7c8697"/><stop offset="1" stop-color="#1e232e"/>
        </linearGradient>
        <radialGradient id="<?= $u ?>cap" cx=".35" cy=".3" r=".9">
            <stop offset="0" stop-color="#f6f8fb"/><stop offset="1" stop-color="#9aa4b3"/>
        </radialGradient>
        <radialGradient id="<?= $u ?>capH" cx=".3" cy=".3" r=".9">
            <stop offset="0" stop-color="#e3e8ef"/><stop offset="1" stop-color="#596374"/>
        </radialGradient>
        <linearGradient id="<?= $u ?>torus" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#e9edf3"/><stop offset=".45" stop-color="#8c96a7"/>
            <stop offset="1" stop-color="#2a303c"/>
        </linearGradient>
        <linearGradient id="<?= $u ?>hull" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#dfe5ed"/><stop offset=".5" stop-color="#8a94a5"/>
            <stop offset="1" stop-color="#2b313d"/>
        </linearGradient>
        <linearGradient id="<?= $u ?>solar" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#1f3f78"/><stop offset=".5" stop-color="#0f2448"/>
            <stop offset="1" stop-color="#08142b"/>
        </linearGradient>
        <linearGradient id="<?= $u ?>glint" x1="0" y1="0" x2="1" y2="0">
            <stop offset="0" stop-color="#bcd6ff" stop-opacity="0"/><stop offset=".5" stop-color="#bcd6ff" stop-opacity=".45"/>
            <stop offset="1" stop-color="#bcd6ff" stop-opacity="0"/>
        </linearGradient>
        <linearGradient id="<?= $u ?>rad" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#f3f5f8"/><stop offset="1" stop-color="#8d97a6"/>
        </linearGradient>
        <radialGradient id="<?= $u ?>glow">
            <stop offset="0" style="stop-color:var(--accent)" stop-opacity=".8"/>
            <stop offset="1" style="stop-color:var(--accent)" stop-opacity="0"/>
        </radialGradient>
        <radialGradient id="<?= $u ?>engine">
            <stop offset="0" stop-color="#ffffff"/><stop offset=".35" style="stop-color:var(--accent)" stop-opacity=".9"/>
            <stop offset="1" style="stop-color:var(--accent)" stop-opacity="0"/>
        </radialGradient>
        <radialGradient id="<?= $u ?>flood" cx="0" cy="0" r="1">
            <stop offset="0" stop-color="#fff8e0" stop-opacity=".5"/><stop offset="1" stop-color="#fff8e0" stop-opacity="0"/>
        </radialGradient>
        <radialGradient id="<?= $u ?>field" cx=".5" cy=".5" r=".5">
            <stop offset=".7" style="stop-color:var(--accent)" stop-opacity="0"/>
            <stop offset=".96" style="stop-color:var(--accent)" stop-opacity=".2"/>
            <stop offset="1" style="stop-color:var(--accent)" stop-opacity=".05"/>
        </radialGradient>
        <pattern id="<?= $u ?>hex" width="16" height="27.7" patternUnits="userSpaceOnUse">
            <path d="M8 0 L16 4.6 L16 13.8 L8 18.5 L0 13.8 L0 4.6 Z M8 18.5 L8 27.7" fill="none"
                  style="stroke:var(--accent)" stroke-width=".5" stroke-opacity=".3"/>
        </pattern>
        <radialGradient id="<?= $u ?>hexMask">
            <stop offset=".6" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#fff" stop-opacity="1"/>
        </radialGradient>
        <mask id="<?= $u ?>fieldMask"><ellipse cx="400" cy="232" rx="388" ry="222" fill="url(#<?= $u ?>hexMask)"/></mask>
    </defs>

    <?php if ($hasSfb): ?>
    <!-- ═══ Sprungfeldbegrenzer: Verzerrungsblase (hinten) ═══ -->
    <g class="sb-field">
        <title>Sprungfeldbegrenzer</title>
        <ellipse cx="400" cy="232" rx="388" ry="222" fill="url(#<?= $u ?>field)"/>
        <rect width="800" height="460" fill="url(#<?= $u ?>hex)" mask="url(#<?= $u ?>fieldMask)"/>
    </g>
    <?php endif; ?>

    <!-- ═══ Gitterträger mit Solarflügeln ═══ -->
    <?= $truss(150, 104, 650, 104, 9, 13) ?>
    <?= $solar(40, 62, 100, 36, 'sw1') ?>
    <?= $solar(52, 112, 100, 36, 'sw2') ?>
    <?= $solar(658, 62, 100, 36, 'sw3') ?>
    <?= $solar(670, 112, 100, 36, 'sw4') ?>
    <?= $cylV(150, 96, 112, 7, 99) ?>
    <?= $cylV(650, 96, 112, 7, 99) ?>
    <rect x="136" y="102" width="12" height="4" fill="#59647a"/><rect x="652" y="102" width="12" height="4" fill="#59647a"/>

    <!-- ═══ Torus hinten ═══ -->
    <path d="<?= $arcBack ?>" fill="none" stroke="#141923" stroke-width="26"/>
    <path d="<?= $arcBack ?>" fill="none" stroke="url(#<?= $u ?>torus)" stroke-width="20" opacity=".7"/>
    <path d="<?= $arcBack ?>" fill="none" stroke="#06090f" stroke-width="20" stroke-dasharray="1.5 23" class="sb-rot-b" opacity=".55"/>
    <path d="<?= $arcBack ?>" class="sb-lstroke sb-rot-b" stroke-width="2" stroke-dasharray="3 7" opacity=".45" transform="translate(0,4)"/>

    <!-- Speichen links/rechts -->
    <line x1="<?= $tcx - $trx + 8 ?>" y1="<?= $tcy ?>" x2="<?= $tcx - 40 ?>" y2="<?= $tcy ?>" stroke="#232a36" stroke-width="9"/>
    <line x1="<?= $tcx - $trx + 8 ?>" y1="<?= $tcy - 2 ?>" x2="<?= $tcx - 40 ?>" y2="<?= $tcy - 2 ?>" stroke="#b3bdca" stroke-width="3.5"/>
    <line x1="<?= $tcx + 40 ?>" y1="<?= $tcy ?>" x2="<?= $tcx + $trx - 8 ?>" y2="<?= $tcy ?>" stroke="#232a36" stroke-width="9"/>
    <line x1="<?= $tcx + 40 ?>" y1="<?= $tcy - 2 ?>" x2="<?= $tcx + $trx - 8 ?>" y2="<?= $tcy - 2 ?>" stroke="#b3bdca" stroke-width="3.5"/>

    <?php if ($hasHandel): ?>
    <!-- ═══ Handelszentrum: Dock-Terminal links ═══ -->
    <g>
        <title>Handelszentrum</title>
        <?= $cylH(64, 192, 300, 15, 'left', 22) ?>
        <?= $cylV(186, 246, 290, 9, 99) ?>
        <!-- Andockkragen -->
        <?php foreach ([96, 140] as $dx): ?>
        <rect x="<?= $dx - 7 ?>" y="276" width="14" height="10" fill="url(#<?= $u ?>cylV)"/>
        <rect x="<?= $dx - 7 ?>" y="314" width="14" height="10" fill="url(#<?= $u ?>cylV)"/>
        <?php endforeach; ?>
        <rect x="70" y="297" width="116" height="2" class="sb-light" opacity=".75"/>
        <!-- angedockte Frachter -->
        <g transform="translate(160,262) rotate(180)"><?= $freighter() ?></g>
        <g transform="translate(46,340)"><?= $freighter() ?></g>
        <!-- Anflugbefeuerung -->
        <?php foreach ([0, 1, 2, 3, 4] as $i): ?>
        <circle cx="<?= 60 - $i * 13 ?>" cy="<?= 300 + $i * 9 ?>" r="1.9" class="sb-amber sb-seq" style="animation-delay:<?= -1.5 + $i * 0.18 ?>s"/>
        <?php endforeach; ?>
        <circle cx="64" cy="285" r="2.2" class="sb-white sb-strobe"/>
        <!-- Shuttle im Anflug -->
        <g class="sb-shuttle">
            <g transform="translate(16,388) rotate(-34) scale(.55)"><?= $freighter(true) ?></g>
        </g>
    </g>
    <?php endif; ?>

    <?php if ($hasWerft): ?>
    <!-- ═══ Raumwerft: Trockendock rechts ═══ -->
    <g>
        <title>Raumwerft</title>
        <?= $cylH(604, 646, 236, 7, 'right', 14) ?>
        <!-- hinterer Rahmen -->
        <?= $truss(662, 168, 792, 168, 6, 13, 'sb-truss-b') ?>
        <?= $truss(662, 168, 662, 280, 6, 14, 'sb-truss-b') ?>
        <?= $truss(792, 168, 792, 280, 6, 14, 'sb-truss-b') ?>
        <!-- Flutlicht -->
        <polygon points="650,186 720,222 700,250" fill="url(#<?= $u ?>flood)" class="sb-pulse"/>
        <polygon points="780,296 724,236 752,226" fill="url(#<?= $u ?>flood)" class="sb-pulse"/>
        <!-- Schiff im Bau: Bug beplankt, Heck als Spantengerüst -->
        <path d="M704,226 L752,220 Q776,224 790,236 Q776,248 752,252 L704,246 Z" fill="url(#<?= $u ?>hull)"/>
        <path d="M704,226 L752,220 Q776,224 790,236 L704,236 Z" fill="#fff" opacity=".14"/>
        <rect x="712" y="235" width="56" height="1.6" class="sb-light" opacity=".7"/>
        <?php foreach ([668, 680, 692, 704] as $sx): ?>
        <path d="M<?= $sx ?>,<?= $r1(229 - ($sx - 668) / 12) ?> Q<?= $sx - 7 ?>,236 <?= $sx ?>,<?= $r1(243 + ($sx - 668) / 12) ?>" fill="none" stroke="#a9b3c2" stroke-width="1.4"/>
        <?php endforeach; ?>
        <path d="M666,229 L704,226 M666,243 L704,246 M664,236 L704,236" fill="none" stroke="#7d8899" stroke-width="1" stroke-dasharray="3 2"/>
        <!-- Roboterarme mit Schweißpunkten -->
        <g class="sb-arm" style="transform-origin:690px 176px">
            <path d="M690,176 L700,200 L694,224" fill="none" stroke="#c7cfda" stroke-width="3" stroke-linejoin="round"/>
            <circle cx="700" cy="200" r="2.6" fill="#59647a"/>
            <circle class="sb-spark" cx="694" cy="226" r="3" fill="#fff6c8"/>
            <circle class="sb-spark d1" cx="696" cy="228" r="1.6" fill="#ffd36e"/>
        </g>
        <g class="sb-arm2" style="transform-origin:742px 290px">
            <path d="M742,290 L730,268 L736,250" fill="none" stroke="#c7cfda" stroke-width="3" stroke-linejoin="round"/>
            <circle cx="730" cy="268" r="2.6" fill="#59647a"/>
            <circle class="sb-spark d2" cx="736" cy="248" r="3" fill="#fff6c8"/>
        </g>
        <!-- vorderer Rahmen -->
        <?= $truss(650, 180, 780, 180, 7, 13) ?>
        <?= $truss(650, 292, 780, 292, 7, 13) ?>
        <?= $truss(650, 180, 650, 292, 7, 14) ?>
        <?= $truss(780, 180, 780, 292, 7, 14) ?>
        <circle cx="650" cy="180" r="2.4" class="sb-red sb-blink"/>
        <circle cx="780" cy="180" r="2.4" class="sb-red sb-blink d1"/>
        <circle cx="650" cy="292" r="2.4" class="sb-red sb-blink d2"/>
        <circle cx="780" cy="292" r="2.4" class="sb-red sb-blink"/>
    </g>
    <?php endif; ?>

    <!-- ═══ Hauptachse ═══ -->
    <!-- Radiatoren -->
    <polygon points="388,318 322,334 322,368 388,352" fill="url(#<?= $u ?>rad)"/>
    <polygon points="412,318 478,334 478,368 412,352" fill="url(#<?= $u ?>rad)" opacity=".8"/>
    <path d="M377,321 L377,355 M366,324 L366,357 M355,326 L355,360 M344,329 L344,362 M333,331 L333,365 M423,321 L423,355 M434,324 L434,357 M445,326 L445,360 M456,329 L456,362 M467,331 L467,365"
          stroke="#6c7686" stroke-width=".7" opacity=".6"/>
    <!-- Reaktor + Triebwerk -->
    <?= $cylV(400, 292, 378, 22, 14) ?>
    <path d="M388,383 L412,383 L420,404 L380,404 Z" fill="#2a303b"/>
    <ellipse cx="400" cy="404" rx="20" ry="5" fill="#141922"/>
    <ellipse cx="400" cy="412" rx="26" ry="14" fill="url(#<?= $u ?>engine)" class="sb-pulse"/>
    <rect x="384" y="330" width="32" height="2" class="sb-light" opacity=".6"/>
    <!-- Nabe -->
    <?= $cylV(400, 206, 262, 44, 14) ?>
    <path d="M356,224 A44,13 0 0 0 444,224" class="sb-lstroke" stroke-width="2.2" stroke-dasharray="4 4"/>
    <path d="M358,240 A44,13 0 0 0 442,240" class="sb-lstroke" stroke-width="1.6" stroke-dasharray="2 5" opacity=".7"/>
    <!-- Achse oben -->
    <?= $cylV(400, 122, 206, 15, 14) ?>
    <!-- Kommandomodul -->
    <?= $cylV(400, 76, 124, 30, 12) ?>
    <path d="M370,98 A30,9 0 0 0 430,98" class="sb-lstroke" stroke-width="2.4" stroke-dasharray="3 3"/>
    <ellipse cx="400" cy="76" rx="19" ry="5.5" fill="#d7dee7"/>

    <?php if ($hasScanner): ?>
    <!-- ═══ Scannerphalanx: Sensormast ═══ -->
    <g>
        <title>Scannerphalanx</title>
        <ellipse class="sb-lstroke sb-ping" cx="400" cy="30" rx="260" ry="62" stroke-width="1.4"/>
        <ellipse class="sb-lstroke sb-ping d1" cx="400" cy="30" rx="260" ry="62" stroke-width="1.4"/>
        <rect x="397" y="30" width="6" height="46" fill="url(#<?= $u ?>cylV)"/>
        <polygon points="396,46 366,38 366,64 396,66" fill="#1b2a44" stroke="#9aa6b8" stroke-width="1"/>
        <polygon points="404,46 434,38 434,64 404,66" fill="#22355a" stroke="#9aa6b8" stroke-width="1"/>
        <path d="M368,46 L394,52 M368,54 L394,59 M406,52 L432,46 M406,59 L432,54" style="stroke:var(--accent)" stroke-width=".8" opacity=".55"/>
        <g class="sb-dish">
            <path d="M380,24 Q400,44 420,24 Z" fill="url(#<?= $u ?>cylV)"/>
            <ellipse cx="400" cy="24" rx="20" ry="5" fill="#dfe5ec"/>
            <line x1="400" y1="24" x2="400" y2="12" stroke="#aab4c2" stroke-width="1.4"/>
        </g>
        <circle class="sb-light sb-blink" cx="400" cy="11" r="2.4"/>
    </g>
    <?php else: ?>
    <line x1="400" y1="72" x2="400" y2="36" stroke="#9aa5b5" stroke-width="2"/>
    <line x1="392" y1="50" x2="408" y2="50" stroke="#9aa5b5" stroke-width="1.4"/>
    <circle class="sb-white sb-strobe" cx="400" cy="34" r="2.6"/>
    <?php endif; ?>

    <!-- ═══ Torus vorne ═══ -->
    <line x1="400" y1="262" x2="400" y2="290" stroke="#232a36" stroke-width="9"/>
    <line x1="398" y1="262" x2="398" y2="290" stroke="#b3bdca" stroke-width="3.5"/>
    <path d="<?= $arcFront ?>" fill="none" stroke="#141923" stroke-width="28"/>
    <path d="<?= $arcFront ?>" fill="none" stroke="url(#<?= $u ?>torus)" stroke-width="22" transform="translate(0,-1)"/>
    <path d="<?= $arcFront ?>" fill="none" stroke="#06090f" stroke-width="22" stroke-dasharray="1.5 23" class="sb-rot" opacity=".5" transform="translate(0,-1)"/>
    <path d="<?= $arcFront ?>" fill="none" stroke="#ffffff" stroke-width="2" opacity=".45" transform="translate(0,-8)"/>
    <path d="<?= $arcFront ?>" class="sb-lstroke sb-rot" stroke-width="2.6" stroke-dasharray="3 6" transform="translate(0,2)"/>
    <circle cx="<?= $tcx - $trx ?>" cy="<?= $tcy ?>" r="2.8" class="sb-red sb-blink"/>
    <circle cx="<?= $tcx + $trx ?>" cy="<?= $tcy ?>" r="2.8" class="sb-green sb-blink d1"/>

    <?php if ($hasSfb): ?>
    <!-- ═══ Sprungfeldbegrenzer: Emitter-Spulen + Feldlinien (vorne) ═══ -->
    <g>
        <title>Sprungfeldbegrenzer</title>
        <?php foreach ([[262, 280], [538, 280], [330, 294], [470, 294]] as [$ex, $ey]): ?>
        <line x1="<?= $ex ?>" y1="<?= $ey ?>" x2="<?= $ex ?>" y2="<?= $ey + 34 ?>" stroke="#8994a5" stroke-width="2.6"/>
        <?php for ($k = 0; $k < 3; $k++): ?>
        <ellipse cx="<?= $ex ?>" cy="<?= $ey + 18 + $k * 6 ?>" rx="7" ry="2.2" fill="none" stroke="#c9a76a" stroke-width="1.4"/>
        <?php endfor; ?>
        <circle cx="<?= $ex ?>" cy="<?= $ey + 38 ?>" r="4" class="sb-light sb-pulse"/>
        <ellipse cx="<?= $ex ?>" cy="<?= $ey + 38 ?>" rx="16" ry="10" fill="url(#<?= $u ?>glow)" class="sb-pulse"/>
        <?php endforeach; ?>
        <path d="M262,318 Q296,336 330,332 Q400,346 470,332 Q504,336 538,318" class="sb-lstroke sb-arc" stroke-width="1.2" stroke-dasharray="4 6" opacity=".8"/>
        <ellipse class="sb-lstroke" cx="400" cy="232" rx="388" ry="222" stroke-width="1.4" opacity=".5"/>
        <ellipse class="sb-lstroke sb-rot" cx="400" cy="232" rx="388" ry="78" stroke-width=".9" stroke-dasharray="8 12" opacity=".35"/>
    </g>
    <?php endif; ?>
</svg>
