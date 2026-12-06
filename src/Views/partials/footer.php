
<footer style="text-align:center; padding: 3rem 1rem 2rem; color: var(--text-muted); font-size: 0.75rem; letter-spacing: 0.08em; position: relative; z-index: 1;">
    DIE EWIGEN &copy; <?= date('Y') ?> &nbsp;·&nbsp; Alle Rechte vorbehalten
    &nbsp;·&nbsp; v<?= htmlspecialchars(\DieEwigen\Core\Updater::currentVersion()) ?>
    <?php if ($repoLink = \DieEwigen\Core\Updater::repoLink()): ?>
    &nbsp;·&nbsp; <a href="<?= htmlspecialchars($repoLink['url']) ?>" target="_blank" rel="noopener"
                     style="color: inherit; text-decoration: underline; text-underline-offset: 2px;"><?= htmlspecialchars($repoLink['label']) ?></a>
    <?php endif; ?>
    <?php require __DIR__ . '/legal_links.php'; ?>
</footer>

</body>
</html>
