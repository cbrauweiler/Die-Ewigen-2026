<?php
$pageTitle = 'Kurze Prüfung';
require ROOT . '/src/Views/game/partials/layout_start.php';
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
?>
<div class="game-page-title">Kurze Prüfung</div>

<div class="card bot-card">
    <p class="text-dim" style="margin-top:0;">
        Zum Schutz vor automatisierten Programmen bitten wir dich kurz um eine Eingabe.
        Danach geht es genau dort weiter, wo du warst.
    </p>

    <?php if (!empty($error)): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>

    <?php if ($locked): ?>
        <div class="alert alert-error">
            Zu viele Fehlversuche. Neue Eingabe ab <?= $h(date('H:i', strtotime((string)$pending['locked_until']))) ?> Uhr.
        </div>
        <a href="<?= url('/game/' . $slug . '/verify') ?>" class="btn btn-outline btn-sm">Neu laden</a>
    <?php else: ?>
        <form method="post" action="<?= url('/game/' . $slug . '/verify') ?>" class="bot-form" autocomplete="off">
            <?= \DieEwigen\Core\Csrf::field() ?>
            <img src="<?= $h($captcha) ?>" alt="Bild mit fünf Ziffern" width="240" height="80" class="bot-img">
            <label for="bot-answer">Welche fünf Ziffern siehst du?</label>
            <div class="bot-row">
                <input type="text" id="bot-answer" name="answer" inputmode="numeric" pattern="[0-9 ]*" maxlength="9"
                       required autofocus style="max-width:9rem; letter-spacing:.2em; text-align:center;">
                <button type="submit" class="btn btn-primary">Weiter</button>
                <a href="<?= url('/game/' . $slug . '/verify') ?>" class="btn btn-ghost btn-sm" title="Anderes Bild">↻ Neues Bild</a>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
