<?php
/** Impressum / Datenschutz. Erwartet $auth, $title, $html, $isSuperAdmin. */
require ROOT . '/src/Views/partials/header.php';
?>

<div class="container" style="max-width:820px;">
    <div style="margin:1.5rem 0 1rem; display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap;">
        <h1 class="page-title" style="margin:0;"><?= htmlspecialchars($title) ?></h1>
        <?php if (!$auth->isLoggedIn()): ?>
            <a href="<?= url('/auth/login') ?>" class="btn btn-outline btn-sm">← Zur Anmeldung</a>
        <?php elseif ($isSuperAdmin): ?>
            <a href="<?= url('/admin/legal') ?>" class="btn btn-outline btn-sm">✎ Bearbeiten</a>
        <?php endif; ?>
    </div>

    <div class="card legal-page">
        <?php if ($html !== ''): ?>
            <?= $html ?>
        <?php else: ?>
            <p class="text-muted">Dieser Text wurde noch nicht hinterlegt.</p>
        <?php endif; ?>
    </div>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
