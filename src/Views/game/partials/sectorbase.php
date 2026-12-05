<?php
/**
 * Partial: Sektorraumbasis aus übereinanderliegenden Bildebenen.
 *
 * Erwartet: $sbBuilt (array building_key => mixed) – gebaute Sektorgebäude.
 *
 * Alle Ebenen unter assets/img/sectorbase/ haben dieselbe Leinwand (1536×1024,
 * transparent) und liegen deckungsgleich übereinander:
 *   base.webp     – Kern (immer)
 *   handel.webp   – Dock-Terminal links      (sektor_handelszentrum)
 *   shuttle.webp  – anfliegendes Shuttle      (sektor_handelszentrum, animiert)
 *   werft.webp    – Konstruktionsdock rechts  (sektor_raumwerft)
 *   scanner.webp  – Sensorturm oben           (sektor_scannerphalanx)
 *   sfb.webp      – Emitter unter dem Ring    (sektor_sprungfeldbegrenzer)
 * Sprungfeld, Energiebögen, Leuchten und Positionslichter kommen als SVG/CSS
 * in der Rassenfarbe (--accent) dazu; Animationen aus bei prefers-reduced-motion.
 * Quelle der Ebenen: KI-Bilder (Basis + Vollausbau), freigestellt und zerlegt.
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

$sbVer = \DieEwigen\Core\Updater::currentVersion();
$sbImg = fn(string $n): string => url('/assets/img/sectorbase/' . $n . '.webp') . '?v=' . $sbVer;
$sbU   = 'sb' . substr(md5(uniqid('', true)), 0, 6);
?>
<style>
    .sb-scene { position: relative; width: 100%; aspect-ratio: 1536 / 1024; }
    .sb-scene > * { position: absolute; inset: 0; width: 100%; height: 100%; }
    .sb-scene img { display: block; object-fit: contain; pointer-events: none; user-select: none; }
    .sb-glow { background: radial-gradient(ellipse 34% 30% at 50% 50%, rgba(var(--accent-rgb), .22), transparent 70%);
               animation: sbPulse 6s ease-in-out infinite; }
    .sb-stack { filter: drop-shadow(0 0 10px rgba(var(--accent-rgb), .28)); }
    .sb-stack img { position: absolute; inset: 0; width: 100%; height: 100%; }
    .sb-shuttle { animation: sbDock 16s ease-in-out infinite; }
    .sb-svg .sb-l  { fill: var(--accent); }
    .sb-svg .sb-ls { stroke: var(--accent); fill: none; }
    .sb-blink { animation: sbBlink 2.2s steps(1) infinite; }
    .sb-blink.d1 { animation-delay: -.8s; } .sb-blink.d2 { animation-delay: -1.5s; }
    .sb-field { animation: sbPulse 7s ease-in-out infinite; }
    .sb-arc   { animation: sbArc 1.8s linear infinite; }
    .sb-flow  { animation: sbFlow 30s linear infinite; }
    @keyframes sbPulse { 0%, 100% { opacity: .55; } 50% { opacity: 1; } }
    @keyframes sbBlink { 0%, 45% { opacity: 1; } 46%, 100% { opacity: .08; } }
    @keyframes sbArc   { to { stroke-dashoffset: -48; } }
    @keyframes sbFlow  { to { stroke-dashoffset: -600; } }
    @keyframes sbDock  { 0% { transform: translate(-9%, 5%); opacity: 0; } 10% { opacity: 1; }
                         55%, 80% { transform: translate(0, 0); opacity: 1; }
                         94%, 100% { transform: translate(-9%, 5%); opacity: 0; } }
    @media (prefers-reduced-motion: reduce) { .sb-scene, .sb-scene * { animation: none !important; } }
</style>
<div class="sb-scene" role="img" aria-label="<?= htmlspecialchars(implode(', ', $sbModules)) ?>"
     title="<?= htmlspecialchars(implode(' · ', $sbModules)) ?>">
    <div class="sb-glow"></div>

    <?php if ($hasSfb): ?>
    <!-- Sprungfeld hinter der Station -->
    <svg class="sb-svg sb-field" viewBox="0 0 1536 1024" aria-hidden="true">
        <defs>
            <radialGradient id="<?= $sbU ?>f" cx=".5" cy=".5" r=".5">
                <stop offset=".62" style="stop-color:var(--accent)" stop-opacity="0"/>
                <stop offset=".95" style="stop-color:var(--accent)" stop-opacity=".22"/>
                <stop offset="1" style="stop-color:var(--accent)" stop-opacity=".04"/>
            </radialGradient>
            <pattern id="<?= $sbU ?>h" width="26" height="45" patternUnits="userSpaceOnUse">
                <path d="M13 0 L26 7.5 L26 22.5 L13 30 L0 22.5 L0 7.5 Z M13 30 L13 45" fill="none"
                      style="stroke:var(--accent)" stroke-width=".8" stroke-opacity=".3"/>
            </pattern>
            <radialGradient id="<?= $sbU ?>m">
                <stop offset=".55" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#fff"/>
            </radialGradient>
            <mask id="<?= $sbU ?>k"><ellipse cx="768" cy="520" rx="756" ry="500" fill="url(#<?= $sbU ?>m)"/></mask>
        </defs>
        <ellipse cx="768" cy="520" rx="756" ry="500" fill="url(#<?= $sbU ?>f)"/>
        <rect width="1536" height="1024" fill="url(#<?= $sbU ?>h)" mask="url(#<?= $sbU ?>k)"/>
        <ellipse class="sb-ls" cx="768" cy="520" rx="756" ry="500" stroke-width="2" opacity=".55"/>
        <ellipse class="sb-ls sb-flow" cx="768" cy="520" rx="756" ry="170" stroke-width="1.4" stroke-dasharray="14 22" opacity=".35"/>
    </svg>
    <?php endif; ?>

    <div class="sb-stack">
        <img src="<?= $sbImg('base') ?>" alt="">
        <?php if ($hasScanner): ?><img src="<?= $sbImg('scanner') ?>" alt=""><?php endif; ?>
        <?php if ($hasWerft): ?><img src="<?= $sbImg('werft') ?>" alt=""><?php endif; ?>
        <?php if ($hasHandel): ?><img src="<?= $sbImg('handel') ?>" alt=""><?php endif; ?>
        <?php if ($hasSfb): ?><img src="<?= $sbImg('sfb') ?>" alt=""><?php endif; ?>
        <?php if ($hasHandel): ?><img class="sb-shuttle" src="<?= $sbImg('shuttle') ?>" alt=""><?php endif; ?>
    </div>

    <!-- Positionslichter und Energiebögen vor der Station -->
    <svg class="sb-svg" viewBox="0 0 1536 1024" aria-hidden="true">
        <defs>
            <radialGradient id="<?= $sbU ?>g">
                <stop offset="0" style="stop-color:var(--accent)" stop-opacity=".7"/>
                <stop offset="1" style="stop-color:var(--accent)" stop-opacity="0"/>
            </radialGradient>
        </defs>
        <ellipse cx="768" cy="976" rx="26" ry="18" fill="url(#<?= $sbU ?>g)" class="sb-field"/>
        <?php if ($hasHandel): ?>
        <circle cx="50" cy="485" r="4" fill="#ff4d3d" class="sb-blink"/>
        <?php endif; ?>
        <?php if ($hasWerft): ?>
        <circle cx="1445" cy="390" r="4" fill="#ff4d3d" class="sb-blink d1"/>
        <circle cx="1275" cy="585" r="4" fill="#ff4d3d" class="sb-blink"/>
        <?php endif; ?>
        <?php if ($hasScanner): ?>
        <circle cx="768" cy="18" r="4" fill="#ffffff" class="sb-blink d1"/>
        <?php endif; ?>
        <?php if ($hasSfb): ?>
        <path class="sb-ls sb-arc" d="M591,698 Q630,742 680,716 Q768,760 856,718 Q905,742 949,702"
              stroke-width="2.6" stroke-dasharray="8 10" opacity=".85"/>
        <?php foreach ([[591, 692], [680, 712], [856, 714], [949, 697]] as [$ex, $ey]): ?>
        <ellipse cx="<?= $ex ?>" cy="<?= $ey + 4 ?>" rx="46" ry="22" fill="url(#<?= $sbU ?>g)" class="sb-field"/>
        <?php endforeach; ?>
        <?php endif; ?>
    </svg>
</div>
