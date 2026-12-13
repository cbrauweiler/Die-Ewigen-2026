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
<?php require ROOT . '/src/Views/partials/pwa_head.php'; ?>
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
            // Admin-Menü: Einträge und Gruppen (Untermenü) je nach Rolle. Gruppen ohne
            // erlaubten Eintrag entfallen; aktiv = aktueller Pfad beginnt mit dem Link.
            // In einer Funktion berechnet: Views teilen sich den Gültigkeitsbereich mit
            // diesem Partial – Hilfsvariablen wie $items würden sonst Daten der Seite überschreiben.
            $uri = $_SERVER['REQUEST_URI'];
            $__navItems = (function () use ($auth, $uri): array {
            $path = (string)(parse_url($uri, PHP_URL_PATH) ?? '');
            $on   = fn(string $href) => str_starts_with($path, url($href));
            $isSectorAdmin = $on('/admin/sectors')
                          || preg_match('#/admin/server/\d+/sectors?(/|$)#', $path);
            $isAdmin = $auth->isAdminLevel();
            $isSuper = $auth->isSuperAdmin();

            $groups = [
                // Einträge [href, label]; ['-', 'Titel'] = Zwischenüberschrift
                'Einstellungen' => $isSuper ? [
                    ['-', 'Spiel'],
                    ['/admin/units', 'Schiffe & Verteidigung'],
                    ['/admin/techtree', 'Technologien'],
                    ['/admin/missions', 'Missionen'],
                    ['/admin/progress', 'Errungenschaften'],
                    ['-', 'Portal'],
                    ['/admin/admins', 'Admins verwalten'],
                    ['/admin/announcements', 'Kristallpalast'],
                    ['/admin/mail', 'E-Mail & Newsletter'],
                    ['/admin/legal', 'Rechtliches'],
                    ['/admin/ops', 'Backups & Überwachung'],
                    ['/admin/system', 'System & Updates', null,
                        \DieEwigen\Core\Updater::cachedAvailableVersion()],
                ] : [],
                'Tools' => array_filter([
                    $isAdmin ? ['/admin/feedback', 'Feedback'] : null,
                    $isAdmin ? ['/admin/polls', 'Umfragen'] : null,
                    $isAdmin ? ['/admin/players', 'Spieler'] : null,
                    $isAdmin ? ['/admin/sectors', 'Sektoren', (bool)$isSectorAdmin] : null,
                    $isAdmin ? ['/admin/balance', 'Balance'] : null,
                    $isSuper ? ['/admin/combat-simulator', 'Kampfsimulator'] : null,
                ]),
            ];
            // „Server“ = alles unter /admin, was zu keinem anderen Menüpunkt gehört
            $claimed = $on('/admin/support') || $isSectorAdmin;
            foreach ($groups as $items) foreach ($items as $it) $claimed = $claimed || ($it[0] !== '-' && $on($it[0]));

            $navItems = [];   // ['link', href, label, active] | ['group', label, items, active]
            if ($isAdmin) $navItems[] = ['link', '/admin', 'Server', $on('/admin') && !$claimed];
            foreach ($groups as $label => $items) {
                if (!$items) continue;
                $items = array_map(fn($it) => [$it[0], $it[1], $it[0] !== '-' && ($it[2] ?? $on($it[0])), $it[3] ?? null], array_values($items));
                $navItems[] = ['group', $label, $items, in_array(true, array_column($items, 2), true)];
            }
            if ($isAdmin || $auth->isAnySupporter()) $navItems[] = ['link', '/admin/support', 'Support', $on('/admin/support')];
            return $navItems;
            })();
        ?>
        <?php if ($__navItems): ?>
        <div class="nav-pill">
            <?php foreach ($__navItems as $__ni): ?>
                <?php if ($__ni[0] === 'link'): ?>
                <a href="<?= url($__ni[1]) ?>" class="nav-link <?= $__ni[3] ? 'active' : '' ?>"<?= $__ni[3] ? ' aria-current="page"' : '' ?>><?= $__ni[2] ?></a>
                <?php else: ?>
                <details class="nav-group">
                    <summary class="nav-link <?= $__ni[3] ? 'active' : '' ?>"><?= $__ni[1] ?><span class="nav-caret" aria-hidden="true">▾</span></summary>
                    <div class="nav-dropdown nav-dropdown-left">
                        <?php foreach ($__ni[2] as [$__href, $__label, $__active, $__badge]): ?>
                            <?php if ($__href === '-'): ?>
                            <span class="nav-dropdown-head"><?= htmlspecialchars($__label) ?></span>
                            <?php else: ?>
                            <a href="<?= url($__href) ?>" class="<?= $__active ? 'active' : '' ?>"<?= $__active ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($__label) ?><?php if ($__badge): ?> <span class="badge badge-maint"><?= htmlspecialchars((string)$__badge) ?></span><?php endif; ?></a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </details>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <details class="nav-user-menu">
            <summary class="nav-user">Willkommen, <strong><?= htmlspecialchars($auth->username()) ?></strong><span class="nav-caret" aria-hidden="true">▾</span></summary>
            <div class="nav-dropdown">
                <a href="<?= url('/portal/account') ?>" class="<?= str_contains($uri, '/portal/account') ? 'active' : '' ?>">Mein Konto</a>
                <a href="<?= url('/ruhmeshalle') ?>" class="<?= str_starts_with(parse_url($uri, PHP_URL_PATH) ?? '', url('/ruhmeshalle')) ? 'active' : '' ?>">Ruhmeshalle</a>
                <a href="<?= url('/feedback') ?>" class="<?= str_starts_with(parse_url($uri, PHP_URL_PATH) ?? '', url('/feedback')) ? 'active' : '' ?>">Feedback</a>
                <a href="<?= url('/auth/logout') ?>">Abmelden</a>
            </div>
        </details>
    </div>
</nav>
<script>
// Menü-Dropdowns (Benutzer + Admin-Gruppen): Außenklick/Esc schließt, immer nur eins offen
(function () {
    var sel = 'details.nav-user-menu, details.nav-group';
    function closeAll(except) {
        document.querySelectorAll(sel).forEach(function (d) { if (d !== except) d.removeAttribute('open'); });
    }
    document.addEventListener('click', function (e) {
        var mine = e.target.closest(sel);
        closeAll(mine);
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(null); });
})();
</script>
<?php endif; ?>
