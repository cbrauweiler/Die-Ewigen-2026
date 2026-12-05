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

<?php if ($auth->isLoggedIn()): ?>
<nav class="nav">
    <div class="nav-inner">
        <a href="<?= url('/portal') ?>" class="nav-logo">DIE EWIGEN</a>
        <div class="nav-links">
            <a href="<?= url('/portal') ?>" class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/portal') ? 'active' : '' ?>">
                Portal
            </a>
            <?php if ($auth->isAdminLevel()): ?>
            <?php
                $uri = $_SERVER['REQUEST_URI'];
                $isSectorAdmin = str_contains($uri, '/admin/sectors')
                              || preg_match('#/admin/server/\d+/sectors#', $uri)
                              || preg_match('#/admin/server/\d+/sector/\d+#', $uri);
                $adminActive = str_contains($uri, '/admin')
                            && !str_contains($uri, '/admin/techtree')
                            && !str_contains($uri, '/admin/players')
                            && !str_contains($uri, '/admin/support')
                            && !str_contains($uri, '/admin/combat-simulator')
                            && !str_contains($uri, '/admin/missions')
                            && !$isSectorAdmin;
            ?>
            <a href="<?= url('/admin') ?>" class="nav-link <?= $adminActive ? 'active' : '' ?>">
                Server-Admin
            </a>
            <?php endif; ?>
            <?php if ($auth->isSuperAdmin()): ?>
            <a href="<?= url('/admin/techtree') ?>" class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/admin/techtree') ? 'active' : '' ?>">
                Technologien
            </a>
            <a href="<?= url('/admin/missions') ?>" class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/admin/missions') ? 'active' : '' ?>">
                Missionen
            </a>
            <a href="<?= url('/admin/combat-simulator') ?>" class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/admin/combat-simulator') ? 'active' : '' ?>">
                Kampfsimulator
            </a>
            <?php endif; ?>
            <?php if ($auth->isAdminLevel()): ?>
            <a href="<?= url('/admin/players') ?>" class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/admin/players') ? 'active' : '' ?>">
                Spieler
            </a>
            <a href="<?= url('/admin/sectors') ?>" class="nav-link <?= $isSectorAdmin ? 'active' : '' ?>">
                Sektoren
            </a>
            <?php endif; ?>
            <?php if ($auth->isAdminLevel() || $auth->isAnySupporter()): ?>
            <a href="<?= url('/admin/support') ?>" class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/admin/support') ? 'active' : '' ?>">
                Support
            </a>
            <?php endif; ?>
        </div>
        <div class="nav-right">
            <span class="nav-user">Willkommen, <strong><?= htmlspecialchars($auth->username()) ?></strong></span>
            <a href="<?= url('/portal/account') ?>" class="btn btn-ghost btn-sm <?= str_contains($_SERVER['REQUEST_URI'], '/portal/account') ? 'active' : '' ?>">Mein Konto</a>
            <a href="<?= url('/auth/logout') ?>" class="btn btn-ghost btn-sm">Abmelden</a>
        </div>
    </div>
</nav>
<?php endif; ?>
