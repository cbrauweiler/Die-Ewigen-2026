<?php
$pageTitle = 'Nachricht lesen';
require ROOT . '/src/Views/game/partials/layout_start.php';

$fromSystem = $msg['sender_system'] ?? 'System';
$backFolder = $msg['folder'] ?? 'inbox';
?>

<div style="display:flex; align-items:center; gap:0.75rem; margin-bottom:1.25rem; flex-wrap:wrap;">
    <a href="<?= url('/game/'.$slug.'/hyperfunk/'.$backFolder) ?>" class="btn btn-ghost btn-sm">← Zurück</a>
    <div class="game-page-title" style="margin-bottom:0; flex:1;">
        <?= $msg['subject'] !== '' ? htmlspecialchars($msg['subject']) : '(kein Betreff)' ?>
    </div>
    <?php if ($msg['sender_id'] && $msg['sender_id'] != $player['id']): ?>
    <a href="<?= url('/game/'.$slug.'/hyperfunk/compose?reply='.$msg['id']) ?>"
       class="btn btn-outline btn-sm">↩ Antworten</a>
    <?php endif; ?>
</div>

<div class="card" style="margin-bottom:1rem;">
    <!-- Meta -->
    <div style="display:flex; justify-content:space-between; align-items:flex-start;
                padding-bottom:0.875rem; margin-bottom:0.875rem;
                border-bottom:1px solid var(--border); flex-wrap:wrap; gap:0.5rem;">
        <div style="font-size:0.8rem;">
            <span class="text-muted">Von:</span>
            <strong style="margin-left:0.3rem;"><?= htmlspecialchars($fromSystem) ?></strong>
            <?php if ($msg['folder'] === 'sector'): ?>
                <span class="badge badge-member" style="margin-left:0.5rem;">Sektor</span>
            <?php elseif ($msg['folder'] === 'alliance'): ?>
                <span class="badge badge-active" style="margin-left:0.5rem;">Allianz</span>
            <?php endif; ?>
        </div>
        <div style="font-size:0.75rem; color:var(--text-muted);">
            <?= date('d.m.Y H:i', strtotime($msg['sent_at'])) ?>
        </div>
    </div>

    <!-- Nachrichtentext mit BBCode -->
    <div class="hf-body">
        <?= parseBBCode($msg['body']) ?>
    </div>
</div>

<!-- Aktionen -->
<div style="display:flex; gap:0.75rem; flex-wrap:wrap;">
    <?php if ($msg['sender_id'] && $msg['sender_id'] != $player['id']): ?>
    <a href="<?= url('/game/'.$slug.'/hyperfunk/compose?reply='.$msg['id']) ?>"
       class="btn btn-outline btn-sm">↩ Antworten</a>
    <?php endif; ?>
    <form method="POST" action="<?= url('/game/'.$slug.'/hyperfunk/delete/'.$msg['id']) ?>"
          onsubmit="return confirm('Nachricht löschen?')">
        <input type="hidden" name="folder" value="<?= $backFolder ?>">
        <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--red);">✕ Löschen</button>
    </form>
</div>

<?php
function parseBBCode(string $text): string {
    $text = htmlspecialchars($text);

    // Quotes: innerste zuerst ersetzen (tempered greedy token verhindert Match über [quote hinweg)
    // Schleife läuft bis keine Änderung mehr → alle Verschachtelungsebenen abgedeckt
    $pass = 0;
    do {
        $prev = $text;
        $text = preg_replace(
            '/\[quote=([^\]]+)\]((?:(?!\[quote).)*)\[\/quote\]/si',
            '<div class="hf-quote"><div class="hf-quote-author">$1 schrieb:</div>$2</div>',
            $text
        );
        $text = preg_replace(
            '/\[quote\]((?:(?!\[quote).)*)\[\/quote\]/si',
            '<div class="hf-quote">$1</div>',
            $text
        );
    } while ($text !== $prev && $pass++ < 20);

    $text = preg_replace('/\[b\](.*?)\[\/b\]/si',   '<strong>$1</strong>', $text);
    $text = preg_replace('/\[i\](.*?)\[\/i\]/si',   '<em>$1</em>',         $text);
    $text = preg_replace('/\[u\](.*?)\[\/u\]/si',   '<u>$1</u>',           $text);
    $text = preg_replace('/\[s\](.*?)\[\/s\]/si',   '<s>$1</s>',           $text);
    $text = preg_replace('/\[color=([a-zA-Z#0-9]+)\](.*?)\[\/color\]/si',
        '<span style="color:$1">$2</span>', $text);
    $text = preg_replace('/\[code\](.*?)\[\/code\]/si',
        '<code style="display:block;background:var(--bg-deep);padding:0.5rem;border-radius:4px;font-size:0.8rem;white-space:pre-wrap;">$1</code>',
        $text);
    $text = preg_replace('/\[url=(https?:\/\/[^\]]+)\](.*?)\[\/url\]/si',
        '<a href="$1" target="_blank" rel="noopener" style="color:var(--accent)">$2</a>', $text);
    $text = preg_replace('/\[url\](https?:\/\/[^\[]+)\[\/url\]/si',
        '<a href="$1" target="_blank" rel="noopener" style="color:var(--accent)">$1</a>', $text);

    $smilies = [
        ':)'  => '😊', ':(' => '😞', ':D' => '😄', ';)' => '😉',
        ':P'  => '😛', ':o' => '😮', '>:(' => '😠', ":'(" => '😢',
        ':*'  => '😘', 'B)' => '😎', 'o:)' => '😇', '>:)' => '😈',
    ];
    $text = str_replace(array_keys($smilies), array_values($smilies), $text);

    return nl2br($text);
}
?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
