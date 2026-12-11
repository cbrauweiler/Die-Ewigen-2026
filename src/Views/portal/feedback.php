<?php
/**
 * Feedback-Formular + eigene Meldungen (CommunityController::feedback, Regeln in Core\Feedback).
 * Erwartet: $servers, $preServer, $prePage, $old, $error, $success, $mine
 */
$pageTitle = 'Feedback';
require ROOT . '/src/Views/partials/header.php';
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Feedback;

$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$type = (string)($old['type'] ?? 'bug');
$srv  = (int)($old['server_id'] ?? $preServer);
$page = (string)($old['page'] ?? $prePage);
?>

<div class="container" style="max-width:820px;">

    <div style="margin:1.5rem 0 1.5rem;">
        <h1 class="page-title">Feedback</h1>
        <p class="page-subtitle" style="margin-bottom:0;">Fehler gefunden oder eine Idee? Schreib uns – jede Meldung landet direkt bei den Admins.</p>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?= $h($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>

    <form method="POST" action="<?= url('/feedback') ?>" class="card fb-form">
        <?= Csrf::field() ?>
        <input type="hidden" name="page" value="<?= $h($page) ?>">
        <div class="fb-types" role="radiogroup" aria-label="Art der Meldung">
            <?php foreach (Feedback::TYPES as $k => [$icon, $label]): ?>
            <label class="fb-type">
                <input type="radio" name="type" value="<?= $k ?>" <?= $type === $k ? 'checked' : '' ?>>
                <span><span class="fb-type-icon" aria-hidden="true"><?= $icon ?></span><?= $h($label) ?></span>
            </label>
            <?php endforeach; ?>
        </div>

        <div class="fb-row">
            <div class="form-group" style="flex:2 1 16rem;">
                <label for="fb-subject">Betreff</label>
                <input type="text" id="fb-subject" name="subject" maxlength="<?= Feedback::MAX_SUBJECT ?>" required
                       value="<?= $h($old['subject'] ?? '') ?>" placeholder="z. B. Flotte kommt nicht zurück">
            </div>
            <div class="form-group" style="flex:1 1 12rem;">
                <label for="fb-server">Server</label>
                <select id="fb-server" name="server_id">
                    <option value="0">– allgemein / Portal –</option>
                    <?php foreach ($servers as $s): ?>
                    <option value="<?= (int)$s['id'] ?>" <?= $srv === (int)$s['id'] ? 'selected' : '' ?>><?= $h($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="fb-message">Beschreibung</label>
            <textarea id="fb-message" name="message" rows="8" maxlength="<?= Feedback::MAX_TEXT ?>" required
                      placeholder="Was ist passiert, was hättest du erwartet? Bei Fehlern hilft: Wann, auf welcher Seite, Schritte zum Nachstellen."><?= $h($old['message'] ?? '') ?></textarea>
            <span class="form-hint">Max. <?= number_format(Feedback::MAX_TEXT, 0, ',', '.') ?> Zeichen.<?php if ($page): ?> Seite: <code><?= $h($page) ?></code> wird mitgeschickt.<?php endif; ?> Dein Browser (User-Agent) wird zur Fehlersuche gespeichert.</span>
        </div>
        <button type="submit" class="btn btn-primary">Absenden</button>
    </form>

    <div class="card" style="margin-top:1.25rem;">
        <div class="card-title">Meine Meldungen</div>
        <?php if (!$mine): ?>
            <p class="text-muted" style="margin:0;">Noch keine Meldungen.</p>
        <?php endif; ?>
        <?php foreach ($mine as $f): [$icon, $label] = Feedback::TYPES[$f['type']] ?? ['💬', 'Sonstiges']; ?>
        <details class="fb-item" <?= !empty($f['reply']) && $f['status'] !== 'done' ? 'open' : '' ?>>
            <summary>
                <span class="fb-type-icon" title="<?= $h($label) ?>"><?= $icon ?></span>
                <strong><?= $h($f['subject']) ?></strong>
                <span class="fb-status fb-st-<?= $h($f['status']) ?>"><?= $h(Feedback::STATUS[$f['status']] ?? $f['status']) ?></span>
                <?php if (!empty($f['reply'])): ?><span class="fb-replied">💬 Antwort</span><?php endif; ?>
                <small class="text-muted"><?= date('d.m.Y H:i', strtotime($f['created_at'])) ?><?= $f['server_name'] ? ' · ' . $h($f['server_name']) : '' ?></small>
            </summary>
            <div class="fb-body"><?= nl2br($h($f['message'])) ?></div>
            <?php if (!empty($f['reply'])): ?>
            <div class="fb-reply">
                <div class="fb-reply-head">Antwort der Admins · <?= date('d.m.Y H:i', strtotime((string)$f['replied_at'])) ?></div>
                <?= nl2br($h($f['reply'])) ?>
            </div>
            <?php endif; ?>
        </details>
        <?php endforeach; ?>
    </div>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
