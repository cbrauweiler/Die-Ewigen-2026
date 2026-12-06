<?php
/** Links auf Impressum/Datenschutz (nur wenn hinterlegt). */
$__imp = \DieEwigen\Core\Legal::hasImpressum();
$__dsg = \DieEwigen\Core\Legal::hasPrivacy();
if ($__imp || $__dsg): ?>
<nav class="legal-links">
    <?php if ($__imp): ?><a href="<?= url('/impressum') ?>">Impressum</a><?php endif; ?>
    <?php if ($__dsg): ?><a href="<?= url('/datenschutz') ?>">Datenschutz</a><?php endif; ?>
</nav>
<?php endif; ?>
