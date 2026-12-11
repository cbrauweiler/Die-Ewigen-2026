<?php
/**
 * Partial: Header / Navigation
 * Verwendung: require ROOT . '/src/Views/partials/header.php';
 * Erwartet: $pageTitle (string), $auth (Auth-Objekt)
 */
$pageTitle ??= 'Die Ewigen';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#050810">
    <title><?= htmlspecialchars($pageTitle) ?> – Die Ewigen</title>
    <link rel="stylesheet" href="<?= url('/assets/css/main.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/theme.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
</head>
<body>
<?php if (!empty($battleBg)) require ROOT . '/src/Views/partials/battle_bg.php'; ?>

<?php if ($auth->isLoggedIn()): ?>
<nav class="nav">
    <div class="nav-inner">
        <a href="<?= url('/portal') ?>" class="nav-logo">DIE EWIGEN</a>
        <?php
            $uri = $_SERVER['REQUEST_URI'];
            $navItems = [];
            if ($auth->isAdminLevel()) {
                $isSectorAdmin = str_contains($uri, '/admin/sectors')
                              || preg_match('#/admin/server/\d+/sectors#', $uri)
                              || preg_match('#/admin/server/\d+/sector/\d+#', $uri);
                $adminActive = str_contains($uri, '/admin')
                            && !str_contains($uri, '/admin/techtree')
                            && !str_contains($uri, '/admin/players')
                            && !str_contains($uri, '/admin/support')
                            && !str_contains($uri, '/admin/combat-simulator')
                            && !str_contains($uri, '/admin/missions')
                            && !str_contains($uri, '/admin/progress')
                            && !str_contains($uri, '/admin/feedback')
                            && !str_contains($uri, '/admin/polls')
                            && !$isSectorAdmin;
                $navItems[] = ['/admin', 'Server-Admin', $adminActive];
            }
            if ($auth->isSuperAdmin()) {
                $navItems[] = ['/admin/techtree', 'Technologien', str_contains($uri, '/admin/techtree')];
                $navItems[] = ['/admin/missions', 'Missionen', str_contains($uri, '/admin/missions')];
                $navItems[] = ['/admin/progress', 'Fortschritt', str_contains($uri, '/admin/progress')];
                $navItems[] = ['/admin/combat-simulator', 'Kampfsimulator', str_contains($uri, '/admin/combat-simulator')];
            }
            if ($auth->isAdminLevel()) {
                $navItems[] = ['/admin/players', 'Spieler', str_contains($uri, '/admin/players')];
                $navItems[] = ['/admin/sectors', 'Sektoren', (bool)$isSectorAdmin];
            }
            if ($auth->isAdminLevel() || $auth->isAnySupporter()) {
                $navItems[] = ['/admin/support', 'Support', str_contains($uri, '/admin/support')];
            }
            if ($auth->isAdminLevel()) {
                $navItems[] = ['/admin/feedback', 'Feedback', str_contains($uri, '/admin/feedback') || str_contains($uri, '/admin/polls')];
            }
        ?>
        <?php if ($navItems): ?>
        <div class="nav-pill">
            <?php foreach ($navItems as [$href, $label, $active]): ?>
            <a href="<?= url($href) ?>" class="nav-link <?= $active ? 'active' : '' ?>"><?= $label ?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <details class="nav-user-menu">
            <summary class="nav-user">Willkommen, <strong><?= htmlspecialchars($auth->username()) ?></strong><span class="nav-caret" aria-hidden="true">▾</span></summary>
            <div class="nav-dropdown">
                <a href="<?= url('/portal/account') ?>" class="<?= str_contains($uri, '/portal/account') ? 'active' : '' ?>">Mein Konto</a>
                <a href="<?= url('/feedback') ?>" class="<?= str_starts_with(parse_url($uri, PHP_URL_PATH) ?? '', url('/feedback')) ? 'active' : '' ?>">Feedback</a>
                <a href="<?= url('/auth/logout') ?>">Abmelden</a>
            </div>
        </details>
    </div>
</nav>
<script>
document.addEventListener('click', function (e) {
    document.querySelectorAll('details.nav-user-menu[open]').forEach(function (d) {
        if (!d.contains(e.target)) d.removeAttribute('open');
    });
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') document.querySelectorAll('details.nav-user-menu[open]').forEach(function (d) { d.removeAttribute('open'); });
});
</script>
<?php endif; ?>
