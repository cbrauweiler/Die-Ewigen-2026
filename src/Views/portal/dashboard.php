<?php
$pageTitle = 'Portal';
$battleBg = true;   // animierter Kampf-Hintergrund (partials/battle_bg.php)
require ROOT . '/src/Views/partials/header.php';

$prodServers = array_filter($servers, fn($s) => $s['type'] === 'production');
$devServers  = array_filter($servers, fn($s) => $s['type'] === 'dev');

$portalSuccess = $_SESSION['portal_success'] ?? null;
$portalError   = $_SESSION['portal_error']   ?? null;
unset($_SESSION['portal_success'], $_SESSION['portal_error']);
?>

<?php if ($portalSuccess): ?>
<div class="container"><div class="alert alert-success" style="margin-top:1rem;"><?= htmlspecialchars($portalSuccess) ?></div></div>
<?php endif; ?>
<?php if ($portalError): ?>
<div class="container"><div class="alert alert-error" style="margin-top:1rem;"><?= htmlspecialchars($portalError) ?></div></div>
<?php endif; ?>

<div class="container">

    <div style="margin-bottom:2rem;">
        <h1 class="page-title">Galaxie-Portal</h1>
        <p class="page-subtitle" style="margin-bottom:0;">
            Wähle einen Server und starte dein Imperium im Universum der Ewigen.
        </p>
    </div>

    <?php
    // Umfragen (global + Server, auf denen der Account spielt), Core\Polls
    $polls = \DieEwigen\Core\Polls::forAccount(\DieEwigen\Core\Database::portal(), (int)$auth->accountId());
    $pollReturn = '/portal';
    require ROOT . '/src/Views/partials/polls_card.php';
    ?>

    <!-- Produktiv-Server -->
    <?php if (!empty($prodServers)): ?>
    <div class="section-title">Aktive Galaxien</div>
    <div class="server-grid" style="margin-bottom:2.5rem;">
        <?php foreach ($prodServers as $srv) require __DIR__ . '/partials/server_card.php'; ?>
    </div>
    <?php endif; ?>

    <!-- DEV-Server -->
    <?php if (!empty($devServers)): ?>
    <div class="section-title" style="margin-top:1rem;">
        Entwicklungsserver
        <span class="badge badge-dev" style="margin-left:0.5rem;">Beta</span>
    </div>
    <p class="text-sm text-dim" style="margin-bottom:1rem;">
        Diese Server laufen mit experimentellen Features. Spielstände können jederzeit zurückgesetzt werden.
    </p>
    <div class="server-grid">
        <?php foreach ($devServers as $srv) require __DIR__ . '/partials/server_card.php'; ?>
    </div>
    <?php endif; ?>

    <?php if (empty($servers)): ?>
    <div style="text-align:center; padding:4rem 0;">
        <div style="font-size:2rem; margin-bottom:1rem; opacity:0.3;">🌌</div>
        <p class="text-dim">Noch keine Server verfügbar.</p>
        <?php if ($isAdmin): ?>
        <a href="<?= url('/admin/server/create') ?>" class="btn btn-primary" style="margin-top:1rem;">
            Ersten Server anlegen
        </a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
