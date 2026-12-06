<?php
/** Einfache Hinweisseite. Erwartet $pageTitle, $title, $text, optional $kind (success|error|info), $link [url, label]. */
require __DIR__ . '/partials/head.php';
?>

        <h1 class="auth-title"><?= htmlspecialchars($title) ?></h1>
        <div class="alert alert-<?= htmlspecialchars($kind ?? 'success') ?>"><?= nl2br(htmlspecialchars($text)) ?></div>
        <div class="auth-footer">
            <?php [$href, $label] = $link ?? [url('/auth/login'), 'Zur Anmeldung']; ?>
            <a href="<?= htmlspecialchars($href) ?>"><?= htmlspecialchars($label) ?></a>
        </div>

<?php require __DIR__ . '/partials/foot.php'; ?>
