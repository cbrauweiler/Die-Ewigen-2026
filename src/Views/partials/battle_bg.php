<?php
/**
 * Animierter Portal-Hintergrund: Raumschlacht um einen Planeten mit Sektorraumbasis
 * und Kollektorring. Angreifer K'Tharr (rot) + Z'Tahara (grün), Verteidiger Ewige
 * (blau) + Ishtar (silber).
 *
 * Ebenen (assets/img/battle/, 1536×1024, deckungsgleich): bg.webp (Planet, Station,
 * Kollektoren) + je Rasse eine transparente Flottenebene. Quelle: zwei KI-Bilder
 * (Gesamtbild + dasselbe Bild ohne Schiffe), Schiffe per Differenz freigestellt.
 * Laserfeuer, Treffer und Kollektor-Leuchten sind SVG/CSS (Stil .bbg-* in theme.css),
 * Koordinaten in Bildpixeln. Bei prefers-reduced-motion steht alles still.
 */
$__bbgV = \DieEwigen\Core\Updater::currentVersion();
$__bbgImg = fn(string $n) => url('/assets/img/battle/' . $n . '.webp') . '?v=' . $__bbgV;

$__bbgColor = ['ktharr' => '#ff6a5a', 'ztahara' => '#5ee08a', 'ewige' => '#6fb6ff', 'ishtar' => '#dfe8f4'];

// Schüsse: [Rasse, von x/y, nach x/y, Dauer s, Verzögerung s]
$__bbgShots = [
    ['ktharr',  405, 118, 748, 680, 6.2, 0.0],
    ['ktharr',  632, 150, 1025, 750, 7.4, 1.6],
    ['ktharr',  560, 205, 782, 732, 5.8, 3.1],
    ['ztahara', 388, 295, 670, 735, 6.8, 0.8],
    ['ztahara', 560, 360, 965, 862, 7.9, 2.4],
    ['ztahara', 330, 410, 320, 640, 6.4, 4.2],
    ['ewige',   670, 735, 388, 295, 7.1, 1.2],
    ['ewige',   748, 680, 560, 205, 6.6, 3.6],
    ['ewige',   895, 800, 560, 360, 8.3, 5.0],
    ['ishtar',  965, 862, 632, 150, 7.7, 0.4],
    ['ishtar',  782, 732, 405, 118, 6.9, 2.9],
    ['ishtar', 1025, 750, 750, 152, 8.8, 4.6],
];

// Kollektoren im Orbit (leuchten unregelmäßig)
$__bbgCollectors = [
    [1041, 441], [1090, 426], [1142, 413], [1195, 401], [1253, 392], [1315, 383], [1392, 377], [1458, 376], [1516, 380],
    [782, 569], [808, 592], [855, 608], [922, 626], [1004, 643], [1116, 654], [1235, 658], [1372, 652], [1504, 632],
];
// Transmitterschiffe der Angreifer (Ringe pulsieren)
$__bbgTransmitters = [[750, 152], [820, 304], [375, 366], [455, 348]];
?>
<div class="bbg" aria-hidden="true">
    <div class="bbg-stage">
        <img class="bbg-layer" src="<?= $__bbgImg('bg') ?>" alt="" decoding="async">
        <img class="bbg-layer bbg-fleet bbg-ktharr"  src="<?= $__bbgImg('ktharr') ?>"  alt="" decoding="async">
        <img class="bbg-layer bbg-fleet bbg-ztahara" src="<?= $__bbgImg('ztahara') ?>" alt="" decoding="async">
        <img class="bbg-layer bbg-fleet bbg-ewige"   src="<?= $__bbgImg('ewige') ?>"   alt="" decoding="async">
        <img class="bbg-layer bbg-fleet bbg-ishtar"  src="<?= $__bbgImg('ishtar') ?>"  alt="" decoding="async">
        <svg class="bbg-fx" viewBox="0 0 1536 1024" preserveAspectRatio="none">
            <defs>
                <radialGradient id="bbg-boom">
                    <stop offset="0" stop-color="#fff" stop-opacity="1"/>
                    <stop offset=".35" stop-color="#ffd38a" stop-opacity=".85"/>
                    <stop offset="1" stop-color="#ff7a3a" stop-opacity="0"/>
                </radialGradient>
                <radialGradient id="bbg-glow">
                    <stop offset="0" stop-color="#bff6ff" stop-opacity=".95"/>
                    <stop offset="1" stop-color="#5ad7ff" stop-opacity="0"/>
                </radialGradient>
            </defs>
            <?php foreach ($__bbgCollectors as $i => [$x, $y]): ?>
            <circle class="bbg-col" cx="<?= $x ?>" cy="<?= $y ?>" r="9" fill="url(#bbg-glow)"
                    style="animation-duration:<?= 2.6 + ($i * 7 % 11) / 5 ?>s;animation-delay:-<?= ($i * 13 % 17) / 4 ?>s"/>
            <?php endforeach; ?>
            <?php foreach ($__bbgTransmitters as $i => [$x, $y]): ?>
            <circle class="bbg-trans" cx="<?= $x ?>" cy="<?= $y ?>" r="14" style="animation-delay:-<?= $i * 0.9 ?>s"/>
            <?php endforeach; ?>
            <?php foreach ($__bbgShots as [$race, $x1, $y1, $x2, $y2, $dur, $delay]):
                $st = 'animation-duration:' . $dur . 's;animation-delay:' . $delay . 's'; ?>
            <line class="bbg-shot" x1="<?= $x1 ?>" y1="<?= $y1 ?>" x2="<?= $x2 ?>" y2="<?= $y2 ?>" pathLength="1000"
                  stroke="<?= $__bbgColor[$race] ?>" style="<?= $st ?>"/>
            <circle class="bbg-hit" cx="<?= $x2 ?>" cy="<?= $y2 ?>" r="22" fill="url(#bbg-boom)" style="<?= $st ?>"/>
            <?php endforeach; ?>
        </svg>
    </div>
</div>
