<?php
/** Umschalter „Meine Statistik | Server“ über beiden Statistikseiten. Erwartet $slug, $statView. */
?>
<nav class="st-switch" aria-label="Statistik-Ansicht">
    <a href="<?= url('/game/' . $slug . '/statistics') ?>" class="st-switch-btn<?= $statView === 'mine' ? ' active' : '' ?>"<?= $statView === 'mine' ? ' aria-current="page"' : '' ?>>Meine Statistik</a>
    <a href="<?= url('/game/' . $slug . '/statistics/server') ?>" class="st-switch-btn<?= $statView === 'server' ? ' active' : '' ?>"<?= $statView === 'server' ? ' aria-current="page"' : '' ?>>Server</a>
</nav>
