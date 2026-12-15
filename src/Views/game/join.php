<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require ROOT . '/src/Views/partials/pwa_head.php'; ?>
    <title>Beitreten – <?= htmlspecialchars($server['name']) ?></title>
    <link rel="stylesheet" href="<?= url('/assets/css/main.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/game.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/theme.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
</head>
<body>
<div class="join-wrapper">
    <div class="join-box">
        <div class="auth-logo" style="margin-bottom:1.5rem;">
            <span class="auth-logo-text"><?= htmlspecialchars($server['name']) ?></span>
            <span class="auth-logo-sub"><?= htmlspecialchars($server['galaxy_name']) ?></span>
        </div>

        <h1 class="page-title" style="font-size:1rem; margin-bottom:1.5rem;">System gründen</h1>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if (!empty($lateBonus)): ?>
            <div class="alert alert-info">🎁 Die Runde läuft bereits seit <?= number_format($lateWt, 0, ',', '.') ?> Wirtschaftsticks.
                Als Späteinsteigerbonus erhältst du beim Beitritt <?= htmlspecialchars(\DieEwigen\Core\LateJoin::text($lateBonus)) ?>.</div>
        <?php endif; ?>

        <form method="POST" action="<?= url('/game/' . $server['slug'] . '/join') ?>">

            <div class="form-group" style="margin-bottom:1.25rem;">
                <label>Systemname</label>
                <input type="text" name="system_name" required minlength="2" maxlength="48"
                       placeholder="Name deines Systems" autofocus>
                <span class="form-hint">2–48 Zeichen. Sichtbar für alle Spieler im Sektor.</span>
            </div>

            <label style="margin-bottom:0.75rem; display:block;">Rasse wählen</label>
            <div class="race-grid">
                <?php foreach ($allRaces as $key => $race): ?>
                <label class="race-card" data-race="<?= $key ?>">
                    <input type="radio" name="race" value="<?= $key ?>" required>
                    <div class="race-name" style="color:var(--race-<?= $key ?>)">
                        <?= htmlspecialchars($race['name']) ?>
                    </div>
                    <div class="race-desc"><?= htmlspecialchars($race['description']) ?></div>
                </label>
                <?php endforeach; ?>
            </div>

            <div style="display:flex; gap:0.75rem; justify-content:flex-end; margin-top:1.5rem;">
                <a href="<?= url('/portal') ?>" class="btn btn-ghost">Zurück</a>
                <button type="submit" class="btn btn-primary btn-lg">System gründen →</button>
            </div>
        </form>
    </div>
</div>
<script>
document.querySelectorAll('.race-card').forEach(card => {
    card.addEventListener('click', () => {
        document.querySelectorAll('.race-card').forEach(c => c.classList.remove('selected'));
        card.classList.add('selected');
        card.querySelector('input[type="radio"]').checked = true;
    });
});
</script>
</body>
</html>
