<?php
/**
 * Admin → Feedback (CommunityController::adminFeedback). Super-Admin: alle Meldungen,
 * Server-Admin: Meldungen seiner Server. Erwartet: $items, $counts, $status, $type, $error, $success
 */
$pageTitle = 'Feedback';
require ROOT . '/src/Views/partials/header.php';
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Feedback;

$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$qs = fn(array $over) => '?' . http_build_query(array_filter(array_merge(['status' => $status, 'type' => $type], $over), fn($v) => $v !== ''));
$active = ($counts['new'] ?? 0) + ($counts['open'] ?? 0);
?>

<div class="container">
    <div class="admin-header">
        <div>
            <h1 class="page-title">Feedback</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Bug-Reports und Feature-Wünsche der Spieler<?= $auth->isSuperAdmin() ? '' : ' deiner Server' ?></p>
        </div>
        <a href="<?= url('/admin/polls') ?>" class="btn btn-outline btn-sm">Umfragen</a>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $h($success) ?></div><?php endif; ?>

    <div class="fb-filter">
        <a href="<?= $h($qs(['status' => 'active'])) ?>" class="chip<?= $status === 'active' ? ' active' : '' ?>">Offen <span class="fb-count"><?= $active ?></span></a>
        <?php foreach (Feedback::STATUS as $k => $l): ?>
        <a href="<?= $h($qs(['status' => $k])) ?>" class="chip<?= $status === $k ? ' active' : '' ?>"><?= $h($l) ?> <span class="fb-count"><?= (int)($counts[$k] ?? 0) ?></span></a>
        <?php endforeach; ?>
        <a href="<?= $h($qs(['status' => 'all'])) ?>" class="chip<?= $status === 'all' ? ' active' : '' ?>">Alle</a>
        <span class="fb-filter-sep"></span>
        <a href="<?= $h($qs(['type' => ''])) ?>" class="chip<?= $type === '' ? ' active' : '' ?>">Alle Arten</a>
        <?php foreach (Feedback::TYPES as $k => [$icon, $l]): ?>
        <a href="<?= $h($qs(['type' => $k])) ?>" class="chip<?= $type === $k ? ' active' : '' ?>"><?= $icon ?> <?= $h($l) ?></a>
        <?php endforeach; ?>
    </div>

    <?php if (!$items): ?>
        <div class="card"><p class="text-muted" style="margin:0;">Keine Meldungen in dieser Auswahl.</p></div>
    <?php endif; ?>

    <?php foreach ($items as $f): [$icon, $label] = Feedback::TYPES[$f['type']] ?? ['💬', 'Sonstiges']; ?>
    <details class="card fb-item fb-admin" id="fb-<?= (int)$f['id'] ?>" <?= $f['status'] === 'new' ? 'open' : '' ?>>
        <summary>
            <span class="fb-type-icon" title="<?= $h($label) ?>"><?= $icon ?></span>
            <span class="text-muted">#<?= (int)$f['id'] ?></span>
            <strong><?= $h($f['subject']) ?></strong>
            <span class="fb-status fb-st-<?= $h($f['status']) ?>"><?= $h(Feedback::STATUS[$f['status']] ?? $f['status']) ?></span>
            <small class="text-muted"><?= $h($f['username']) ?> · <?= date('d.m.Y H:i', strtotime($f['created_at'])) ?><?= $f['server_name'] ? ' · ' . $h($f['server_name']) : '' ?></small>
        </summary>
        <div class="fb-body"><?= nl2br($h($f['message'])) ?></div>
        <div class="fb-meta">
            <?php if ($f['page']): ?><span>Seite: <code><?= $h($f['page']) ?></code></span><?php endif; ?>
            <?php if ($f['user_agent']): ?><span title="<?= $h($f['user_agent']) ?>">Browser: <?= $h(mb_strimwidth($f['user_agent'], 0, 80, '…')) ?></span><?php endif; ?>
        </div>
        <form method="POST" action="<?= url('/admin/feedback/' . (int)$f['id']) ?>" class="fb-answer">
            <?= Csrf::field() ?>
            <input type="hidden" name="back" value="<?= $h($qs([])) ?>">
            <div class="form-group">
                <label>Antwort an den Spieler <?php if ($f['replied_at']): ?><small class="text-muted">(zuletzt <?= date('d.m.Y H:i', strtotime($f['replied_at'])) ?><?= $f['replied_name'] ? ' von ' . $h($f['replied_name']) : '' ?>)</small><?php endif; ?></label>
                <textarea name="reply" rows="3" maxlength="<?= Feedback::MAX_TEXT ?>" placeholder="Optional – sieht der Spieler unter Feedback → Meine Meldungen"><?= $h($f['reply'] ?? '') ?></textarea>
            </div>
            <div class="fb-answer-row">
                <select name="status">
                    <?php foreach (Feedback::STATUS as $k => $l): ?>
                    <option value="<?= $k ?>" <?= ($f['status'] === 'new' ? 'open' : $f['status']) === $k ? 'selected' : '' ?>><?= $h($l) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-sm">Speichern</button>
            </div>
        </form>
    </details>
    <?php endforeach; ?>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
