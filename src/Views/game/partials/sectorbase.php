<?php
/**
 * Partial: Sektorraumbasis als modulare, animierte SVG-Grafik.
 *
 * Erwartet: $sbBuilt (array building_key => mixed) – gebaute Sektorgebäude.
 * Jedes Sektorgebäude fügt der Station ein eigenes Modul hinzu:
 *   sektor_raumbasis           – Kern: Habitatring, Nabe, Kommandodeck, Reaktor
 *   sektor_handelszentrum      – Containerterminal links mit anfliegendem Frachter
 *   sektor_raumwerft           – Baudock rechts mit Schiff im Bau und Schweißfunken
 *   sektor_scannerphalanx      – Sensorschüssel auf dem Turm mit Ortungsimpulsen
 *   sektor_sprungfeldbegrenzer – Feldemitter am Ring und Sprungfeld-Sphäre
 * Farben folgen dem Rassen-Theme (--accent, --gold); Animationen nur per CSS
 * und bei prefers-reduced-motion abgeschaltet.
 */
$sbHas = fn(string $k): bool => isset($sbBuilt[$k]);
$hasSfb     = $sbHas('sektor_sprungfeldbegrenzer');
$hasWerft   = $sbHas('sektor_raumwerft');
$hasHandel  = $sbHas('sektor_handelszentrum');
$hasScanner = $sbHas('sektor_scannerphalanx');

$sbModules = ['Sektorraumbasis'];
$u = 'sb' . substr(md5(uniqid('', true)), 0, 6); // eindeutige IDs, falls mehrfach eingebunden
if ($hasHandel)  $sbModules[] = 'Handelszentrum';
if ($hasWerft)   $sbModules[] = 'Raumwerft';
if ($hasScanner) $sbModules[] = 'Scannerphalanx';
if ($hasSfb)     $sbModules[] = 'Sprungfeldbegrenzer';

/** Isometrischer Quader (Container/Module): Front-, Seiten- und Deckfläche. */
$sbBox = function (float $x, float $y, float $w, float $h, float $d, string $cls = ''): string {
    $dx = $d * 0.75; $dy = -$d * 0.4;
    $f = fn(array $p) => implode(' ', array_map(fn($q) => round($q[0], 1) . ',' . round($q[1], 1), $p));
    return '<g class="' . $cls . '">'
        . '<polygon class="sb-face-top" points="' . $f([[$x, $y], [$x + $w, $y], [$x + $w + $dx, $y + $dy], [$x + $dx, $y + $dy]]) . '"/>'
        . '<polygon class="sb-face-side" points="' . $f([[$x + $w, $y], [$x + $w + $dx, $y + $dy], [$x + $w + $dx, $y + $h + $dy], [$x + $w, $y + $h]]) . '"/>'
        . '<polygon class="sb-face-front" points="' . $f([[$x, $y], [$x + $w, $y], [$x + $w, $y + $h], [$x, $y + $h]]) . '"/>'
        . '</g>';
};

/** Modul-Kapsel auf dem Habitatring bei Winkel $deg (0° = rechts, 90° = vorne). */
$sbPod = function (float $deg) use (&$u): string {
    $t = deg2rad($deg);
    $x = 320 + 150 * cos($t); $y = 190 + 46 * sin($t);
    return '<g><rect x="' . round($x - 9, 1) . '" y="' . round($y - 13, 1) . '" width="18" height="16" rx="2" fill="url(#' . $u . 'HullH)"/>'
        . '<ellipse cx="' . round($x, 1) . '" cy="' . round($y - 13, 1) . '" rx="9" ry="2.6" fill="#c9d2de"/>'
        . '<rect class="sb-light" x="' . round($x - 6, 1) . '" y="' . round($y - 7, 1) . '" width="12" height="1.6" opacity=".8"/></g>';
};
?>
<svg class="sb-svg" viewBox="0 0 640 400" role="img" xmlns="http://www.w3.org/2000/svg"
     aria-label="<?= htmlspecialchars(implode(', ', $sbModules)) ?>">
    <title><?= htmlspecialchars(implode(' · ', $sbModules)) ?></title>
    <style>
        .sb-svg { display:block; width:100%; height:auto; overflow:hidden; }
        .sb-hull-v   { fill:url(#<?= $u ?>HullV); }
        .sb-hull-h   { fill:url(#<?= $u ?>HullH); }
        .sb-ring     { fill:none; stroke:url(#<?= $u ?>Ring); stroke-width:17; }
        .sb-ring-in  { fill:none; stroke:#0d121c; stroke-width:3; opacity:.7; }
        .sb-strut    { stroke:#7d899c; stroke-width:4; stroke-linecap:round; }
        .sb-strut-d  { stroke:#3d4757; stroke-width:3; stroke-linecap:round; }
        .sb-truss    { stroke:#8a96a8; stroke-width:1.6; fill:none; }
        .sb-light    { fill:var(--accent); }
        .sb-lstroke  { stroke:var(--accent); fill:none; }
        .sb-gold     { fill:var(--gold, #f0b840); }
        .sb-red      { fill:#ff5a4a; }
        .sb-face-top   { fill:#aeb9c8; }
        .sb-face-side  { fill:#4a5568; }
        .sb-face-front { fill:#727f93; }
        .sb-c2 .sb-face-front { fill:#6b6455; } .sb-c2 .sb-face-top { fill:#b5ab95; } .sb-c2 .sb-face-side { fill:#4c473c; }
        .sb-c3 .sb-face-front { fill:#5b6f7c; } .sb-c3 .sb-face-top { fill:#9fb6c4; } .sb-c3 .sb-face-side { fill:#3a4a55; }

        .sb-blink   { animation: sbBlink 1.8s steps(1) infinite; }
        .sb-blink.d1 { animation-delay: -.6s; } .sb-blink.d2 { animation-delay: -1.2s; }
        .sb-flow    { animation: sbFlow 9s linear infinite; }
        .sb-flow-r  { animation: sbFlow 14s linear infinite reverse; }
        .sb-pulse   { animation: sbPulse 4s ease-in-out infinite; }
        .sb-ping    { opacity: 0; transform-box: fill-box; transform-origin: center; animation: sbPing 3.2s ease-out infinite; }
        .sb-ping.d1 { animation-delay: -1.6s; }
        .sb-spark   { animation: sbSpark 1.1s steps(1) infinite; }
        .sb-spark.d1 { animation-delay: -.35s; } .sb-spark.d2 { animation-delay: -.7s; }
        .sb-fly     { animation: sbFly 16s linear infinite; }
        .sb-dish    { transform-box: fill-box; transform-origin: 50% 100%; animation: sbSweep 8s ease-in-out infinite alternate; }
        @keyframes sbBlink { 0%, 55% { opacity: 1; } 56%, 100% { opacity: .12; } }
        @keyframes sbFlow  { to { stroke-dashoffset: -180; } }
        @keyframes sbPulse { 0%, 100% { opacity: .55; } 50% { opacity: 1; } }
        @keyframes sbPing  { 0% { transform: scale(.12); opacity: .85; } 100% { transform: scale(1); opacity: 0; } }
        @keyframes sbSpark { 0%, 20% { opacity: 1; } 21%, 100% { opacity: 0; } }
        @keyframes sbFly   { 0% { transform: translate(-70px, -22px); opacity: 0; } 8% { opacity: 1; }
                             55% { transform: translate(0, 0); opacity: 1; } 62%, 100% { transform: translate(0, 0); opacity: 0; } }
        @keyframes sbSweep { from { transform: rotate(-14deg); } to { transform: rotate(14deg); } }
        @media (prefers-reduced-motion: reduce) { .sb-svg * { animation: none !important; } }
    </style>
    <defs>
        <linearGradient id="<?= $u ?>HullV" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#dde4ee"/><stop offset=".35" stop-color="#8c98ab"/>
            <stop offset=".75" stop-color="#3b4558"/><stop offset="1" stop-color="#1b2131"/>
        </linearGradient>
        <linearGradient id="<?= $u ?>HullH" x1="0" y1="0" x2="1" y2="0">
            <stop offset="0" stop-color="#262d3c"/><stop offset=".38" stop-color="#8f9bad"/>
            <stop offset=".52" stop-color="#e6ecf4"/><stop offset=".78" stop-color="#5a6578"/>
            <stop offset="1" stop-color="#1a202d"/>
        </linearGradient>
        <linearGradient id="<?= $u ?>Ring" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#c5cfdc"/><stop offset=".5" stop-color="#6e7a8e"/>
            <stop offset="1" stop-color="#262d3b"/>
        </linearGradient>
        <radialGradient id="<?= $u ?>Glow">
            <stop offset="0" style="stop-color:var(--accent)" stop-opacity=".75"/>
            <stop offset="1" style="stop-color:var(--accent)" stop-opacity="0"/>
        </radialGradient>
        <radialGradient id="<?= $u ?>Field" cx=".5" cy=".45" r=".55">
            <stop offset=".55" style="stop-color:var(--accent)" stop-opacity="0"/>
            <stop offset="1" style="stop-color:var(--accent)" stop-opacity=".22"/>
        </radialGradient>
        <pattern id="<?= $u ?>Hex" width="18" height="31.2" patternUnits="userSpaceOnUse">
            <path d="M9 0 L18 5.2 L18 15.6 L9 20.8 L0 15.6 L0 5.2 Z M9 20.8 L9 31.2" fill="none"
                  style="stroke:var(--accent)" stroke-width=".6" stroke-opacity=".35"/>
        </pattern>
        <clipPath id="<?= $u ?>FieldClip"><ellipse cx="320" cy="196" rx="300" ry="176"/></clipPath>
    </defs>

    <?php if ($hasSfb): ?>
    <!-- Sprungfeld (hinten): Sphäre mit Wabenmuster -->
    <g class="sb-pulse">
        <title>Sprungfeldbegrenzer</title>
        <ellipse cx="320" cy="196" rx="300" ry="176" fill="url(#<?= $u ?>Field)"/>
        <rect x="0" y="0" width="640" height="400" fill="url(#<?= $u ?>Hex)" clip-path="url(#<?= $u ?>FieldClip)" opacity=".55"/>
    </g>
    <?php endif; ?>

    <!-- Reaktorschein unter der Station -->
    <ellipse class="sb-pulse" cx="320" cy="300" rx="70" ry="22" fill="url(#<?= $u ?>Glow)"/>

    <!-- Habitatring, hintere Hälfte -->
    <path class="sb-ring" d="M170,190 A150,46 0 0 1 470,190"/>
    <path class="sb-ring-in" d="M178,186 A142,40 0 0 1 462,186"/>
    <path class="sb-lstroke sb-flow-r" d="M170,186 A150,46 0 0 1 470,186" stroke-width="2.2" stroke-dasharray="2 9" opacity=".45"/>
    <line class="sb-strut-d" x1="320" y1="150" x2="320" y2="172"/>
    <?php foreach ([215, 250, 290, 325] as $deg) echo $sbPod($deg); ?>

    <?php if ($hasHandel): ?>
    <!-- Handelszentrum: Containerterminal links -->
    <g>
        <title>Handelszentrum</title>
        <line class="sb-strut" x1="176" y1="196" x2="128" y2="212"/>
        <line class="sb-strut-d" x1="176" y1="204" x2="128" y2="226"/>
        <?= $sbBox(54, 196, 76, 46, 30) ?>
        <?= $sbBox(30, 214, 34, 26, 22, 'sb-c2') ?>
        <?= $sbBox(64, 168, 40, 26, 22, 'sb-c3') ?>
        <?= $sbBox(104, 176, 26, 20, 18, 'sb-c2') ?>
        <rect class="sb-gold" x="60" y="210" width="64" height="2.5" opacity=".9"/>
        <rect class="sb-gold" x="60" y="222" width="64" height="2.5" opacity=".55"/>
        <circle class="sb-gold sb-blink" cx="56" cy="198" r="2.4"/>
        <circle class="sb-gold sb-blink d1" cx="128" cy="198" r="2.4"/>
        <circle class="sb-gold sb-blink d2" cx="32" cy="216" r="2"/>
        <!-- anfliegender Frachter -->
        <g class="sb-fly">
            <path d="M18,152 l26,-4 l10,6 l-10,6 l-26,-4 z" fill="#9aa5b6"/>
            <path d="M18,152 l26,-4 l10,6 z" fill="#c8d1dd"/>
            <rect x="8" y="151" width="10" height="4" fill="#5d687a"/>
            <circle class="sb-gold" cx="6" cy="153" r="2.2"/>
            <circle class="sb-red sb-blink" cx="54" cy="154" r="1.6"/>
        </g>
    </g>
    <?php endif; ?>

    <?php if ($hasWerft): ?>
    <!-- Raumwerft: offenes Baudock rechts -->
    <g>
        <title>Raumwerft</title>
        <line class="sb-strut" x1="464" y1="196" x2="500" y2="206"/>
        <line class="sb-strut-d" x1="464" y1="204" x2="500" y2="222"/>
        <!-- hintere Schiene -->
        <path class="sb-truss" d="M500,182 L628,182 M500,190 L628,190"/>
        <path class="sb-truss" d="M500,182 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8"/>
        <!-- Schiff im Bau: vorne fertig, hinten Gerippe -->
        <path d="M528,206 L600,198 L626,208 L600,218 L528,214 Z" fill="url(#<?= $u ?>HullV)"/>
        <path d="M528,206 L600,198 L626,208 Z" fill="#d4dce7" opacity=".7"/>
        <path class="sb-lstroke" d="M528,206 L506,206 L506,214 L528,214 M512,206 L512,214 M518,206 L518,214 M523,206 L523,214"
              stroke-width="1" stroke-dasharray="2 2" opacity=".8"/>
        <rect class="sb-light" x="560" y="206.5" width="34" height="1.6" opacity=".8"/>
        <!-- vordere Schiene + Kran -->
        <path class="sb-truss" d="M500,226 L628,226 M500,234 L628,234"/>
        <path class="sb-truss" d="M500,226 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8 l8,8 l8,-8"/>
        <path class="sb-truss" d="M500,182 L500,234 M628,182 L628,234 M564,182 L564,226"/>
        <path class="sb-truss" d="M532,182 L532,196 L542,196" stroke-width="2"/>
        <circle class="sb-spark" cx="527" cy="206" r="2.2" fill="#fff4c2"/>
        <circle class="sb-spark d1" cx="527" cy="213" r="1.8" fill="#fff4c2"/>
        <circle class="sb-spark d2" cx="542" cy="198" r="2" fill="#fff4c2"/>
        <circle class="sb-red sb-blink" cx="628" cy="182" r="2.2"/>
        <circle class="sb-red sb-blink d1" cx="628" cy="234" r="2.2"/>
    </g>
    <?php endif; ?>

    <!-- Speichen links/rechts -->
    <line class="sb-strut" x1="176" y1="190" x2="288" y2="190"/>
    <line class="sb-strut" x1="352" y1="190" x2="464" y2="190"/>

    <!-- Unterer Schaft + Reaktor -->
    <path class="sb-hull-h" d="M298,212 L342,212 L332,282 L308,282 Z"/>
    <rect class="sb-light" x="312" y="236" width="16" height="2" opacity=".6"/>
    <rect class="sb-light" x="314" y="254" width="12" height="2" opacity=".6"/>
    <ellipse class="sb-light sb-pulse" cx="320" cy="284" rx="13" ry="4"/>

    <!-- Nabe -->
    <rect class="sb-hull-h" x="286" y="168" width="68" height="46"/>
    <ellipse class="sb-hull-h" cx="320" cy="214" rx="34" ry="10"/>
    <ellipse cx="320" cy="168" rx="34" ry="10" fill="#c9d2de"/>
    <rect class="sb-light" x="288" y="188" width="64" height="2.4" opacity=".85"/>
    <rect class="sb-light" x="290" y="198" width="60" height="1.6" opacity=".5"/>

    <!-- Turm + Kommandodeck -->
    <path class="sb-hull-h" d="M300,168 L340,168 L332,118 L308,118 Z"/>
    <rect class="sb-light" x="314" y="138" width="12" height="2" opacity=".6"/>
    <ellipse cx="320" cy="116" rx="48" ry="13" fill="#3a4456"/>
    <ellipse cx="320" cy="111" rx="48" ry="13" fill="url(#<?= $u ?>HullV)"/>
    <path class="sb-lstroke" d="M274,113 A46,12 0 0 0 366,113" stroke-width="2" stroke-dasharray="3 5" opacity=".9"/>
    <ellipse cx="320" cy="106" rx="20" ry="5.5" fill="#dfe6ef"/>

    <?php if ($hasScanner): ?>
    <!-- Scannerphalanx: Sensorschüssel mit Ortungsimpulsen -->
    <g>
        <title>Scannerphalanx</title>
        <ellipse class="sb-lstroke sb-ping" cx="320" cy="74" rx="190" ry="52" stroke-width="1.6"/>
        <ellipse class="sb-lstroke sb-ping d1" cx="320" cy="74" rx="190" ry="52" stroke-width="1.6"/>
        <line class="sb-strut" x1="320" y1="104" x2="320" y2="82"/>
        <g class="sb-dish">
            <path d="M296,70 Q320,92 344,70 Z" fill="url(#<?= $u ?>HullV)"/>
            <ellipse cx="320" cy="70" rx="24" ry="6" fill="#cfd8e3"/>
            <line x1="320" y1="70" x2="320" y2="56" stroke="#9aa6b8" stroke-width="1.6"/>
            <circle class="sb-light sb-blink" cx="320" cy="55" r="2.6"/>
        </g>
    </g>
    <?php else: ?>
    <line x1="320" y1="104" x2="320" y2="70" stroke="#8a96a8" stroke-width="2"/>
    <line x1="312" y1="84" x2="328" y2="84" stroke="#8a96a8" stroke-width="1.4"/>
    <circle class="sb-red sb-blink" cx="320" cy="68" r="2.8"/>
    <?php endif; ?>

    <!-- vordere Speiche + Habitatring vorne -->
    <line class="sb-strut" x1="320" y1="222" x2="320" y2="232"/>
    <path class="sb-ring" d="M170,190 A150,46 0 0 0 470,190"/>
    <path class="sb-ring-in" d="M178,194 A142,40 0 0 0 462,194"/>
    <path class="sb-lstroke sb-flow" d="M170,192 A150,46 0 0 0 470,192" stroke-width="2.6" stroke-dasharray="2 7"/>
    <?php foreach ([35, 145] as $deg) echo $sbPod($deg); ?>
    <circle class="sb-red sb-blink" cx="171" cy="190" r="2.6"/>
    <circle class="sb-red sb-blink d1" cx="469" cy="190" r="2.6"/>
    <circle class="sb-light sb-blink d2" cx="320" cy="237" r="2.4"/>

    <?php if ($hasSfb): ?>
    <!-- Sprungfeldbegrenzer: Emitter am Ring + Feldlinien (vorne) -->
    <g>
        <title>Sprungfeldbegrenzer</title>
        <?php foreach ([[190, 216], [450, 216], [250, 231], [390, 231]] as [$ex, $ey]): ?>
        <line x1="<?= $ex ?>" y1="<?= $ey ?>" x2="<?= $ex ?>" y2="<?= $ey + 26 ?>" stroke="#8a96a8" stroke-width="3"/>
        <ellipse class="sb-light sb-pulse" cx="<?= $ex ?>" cy="<?= $ey + 28 ?>" rx="5" ry="3"/>
        <ellipse cx="<?= $ex ?>" cy="<?= $ey + 28 ?>" rx="14" ry="8" fill="url(#<?= $u ?>Glow)" class="sb-pulse"/>
        <?php endforeach; ?>
        <ellipse class="sb-lstroke" cx="320" cy="196" rx="300" ry="176" stroke-width="1.6" opacity=".55"/>
        <ellipse class="sb-lstroke sb-flow" cx="320" cy="196" rx="300" ry="62" stroke-width="1" stroke-dasharray="6 10" opacity=".45"/>
        <ellipse class="sb-lstroke sb-flow-r" cx="320" cy="196" rx="130" ry="176" stroke-width="1" stroke-dasharray="6 10" opacity=".35"/>
    </g>
    <?php endif; ?>
</svg>
