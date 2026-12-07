<?php
$pageTitle = 'Hyperfunk';
require ROOT . '/src/Views/game/partials/layout_start.php';

$folders = [
    'inbox'    => ['label' => 'Eingang',   'icon' => '↓'],
    'outbox'   => ['label' => 'Ausgang',   'icon' => '↑'],
    'sector'   => ['label' => 'Sektor',    'icon' => '⬡'],
    'alliance' => ['label' => 'Allianz',   'icon' => '◈'],
];

$folderLabels = [
    'inbox'    => 'Eingang',
    'outbox'   => 'Ausgang',
    'sector'   => 'Sektor',
    'alliance' => 'Allianz',
];

// Ungelesene pro Ordner
$db = \DieEwigen\Core\Database::server($slug);
$myPlayer = $db->fetchOne("SELECT sector_id FROM players WHERE id=?", [$player['id']]);
$mySectorId = $myPlayer['sector_id'] ?? 0;
$unreadCounts = [
    'inbox'   => (int)$db->fetchValue("SELECT COUNT(*) FROM hyperfunk WHERE receiver_id=? AND (folder IS NULL OR folder='inbox') AND is_read=0 AND deleted_at IS NULL", [$player['id']]),
    'outbox'  => 0,
    'sector'  => (int)$db->fetchValue("SELECT COUNT(*) FROM hyperfunk WHERE receiver_id=? AND folder='sector' AND is_read=0 AND deleted_at IS NULL", [$player['id']]),
    'alliance'=> (int)$db->fetchValue("SELECT COUNT(*) FROM hyperfunk WHERE receiver_id=? AND folder='alliance' AND is_read=0 AND deleted_at IS NULL", [$player['id']]),
];
?>

<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:1.25rem; flex-wrap:wrap; gap:0.75rem;">
    <div class="game-page-title" style="margin-bottom:0;">Hyperfunk</div>
    <a href="<?= url('/game/'.$slug.'/hyperfunk/compose') ?>" class="btn btn-primary btn-sm">
        ✎ Neue Nachricht
    </a>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>
<?php if (!empty($success)): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
<?php endif; ?>

<!-- Ordner-Tabs -->
<div class="hf-tabs">
    <?php foreach ($folders as $key => $f): ?>
    <a href="<?= url('/game/'.$slug.'/hyperfunk/'.$key) ?>"
       class="hf-tab <?= $folder === $key ? 'active' : '' ?>">
        <span class="hf-tab-icon"><?= $f['icon'] ?></span>
        <?= $f['label'] ?>
        <?php if (!empty($unreadCounts[$key])): ?>
        <span class="hf-unread"><?= $unreadCounts[$key] ?></span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>

<!-- Nachrichten-Liste -->
<div class="card" style="padding:0; overflow:hidden;">
    <?php if (empty($msgs)): ?>
    <div style="padding:2.5rem; text-align:center; color:var(--text-muted); font-size:0.85rem;">
        Keine Nachrichten in diesem Ordner.
    </div>
    <?php else: ?>
    <div class="hf-list">
        <?php foreach ($msgs as $msg):
            $isUnread = !$msg['is_read'] && $folder !== 'outbox';
            if ($folder === 'outbox') {
                $label  = 'An';
                $sender = ($msg['receiver_name'] ?? '—').' ('.(($msg['receiver_sector'] ?? '?')).':'.(($msg['receiver_sys'] ?? $msg['receiver_system'] ?? '?')).')';
            } else {
                $label  = 'Von';
                $sender = ($msg['sender_name'] ?? '—').' ('.(($msg['sender_sector'] ?? '?')).':'.(($msg['sender_sys'] ?? '?')).')';
            }
        ?>
        <div class="hf-item <?= $isUnread ? 'unread' : '' ?>">
            <div class="hf-item-left">
                <?php if ($isUnread): ?>
                <span class="hf-dot"></span>
                <?php else: ?>
                <span class="hf-dot-empty"></span>
                <?php endif; ?>
            </div>
            <a href="<?= url('/game/'.$slug.'/hyperfunk/read/'.$msg['id']) ?>" class="hf-item-main">
                <div class="hf-item-header">
                    <span class="hf-item-from">
                        <span class="text-muted" style="font-size:0.68rem;"><?= $label ?>:</span>
                        <?= htmlspecialchars($sender) ?>
                    </span>
                    <span class="hf-item-time"><?= date('d.m. H:i', strtotime($msg['sent_at'])) ?></span>
                </div>
                <div class="hf-item-subject <?= $isUnread ? 'font-bold' : '' ?>">
                    <?= $msg['subject'] !== '' ? htmlspecialchars($msg['subject']) : '<span class="text-muted">(kein Betreff)</span>' ?>
                </div>
                <div class="hf-item-preview">
                    <?= htmlspecialchars(mb_substr(strip_tags($msg['body']), 0, 80)) ?>…
                </div>
            </a>
            <div class="hf-item-actions">
                <?php if ($folder !== 'outbox'): ?>
                <a href="<?= url('/game/'.$slug.'/hyperfunk/compose?reply='.$msg['id']) ?>"
                   class="btn btn-ghost btn-sm" title="Antworten">↩</a>
                <?php endif; ?>
                <form method="POST" action="<?= url('/game/'.$slug.'/hyperfunk/delete/'.$msg['id']) ?>"
                      onsubmit="return confirm('Nachricht löschen?')">
                    <input type="hidden" name="folder" value="<?= $folder ?>">
                    <button type="submit" class="btn btn-ghost btn-sm" title="Löschen"
                            style="color:var(--text-muted);">✕</button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
