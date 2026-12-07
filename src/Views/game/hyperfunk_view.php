<?php
function parseBBCode(string $text): string {
    $text = htmlspecialchars($text);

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

    $smilies = [
        ':)'  => '😊', ':(' => '😞', ':D' => '😄', ';)' => '😉',
        ':P'  => '😛', ':o' => '😮', '>:(' => '😠', ":'(" => '😢',
        ':*'  => '😘', 'B)' => '😎', 'o:)' => '😇', '>:)' => '😈',
    ];
    $text = str_replace(array_keys($smilies), array_values($smilies), $text);

    return nl2br($text);
}
?>
<?php
$pageTitle = 'Hyperfunk – ' . ($msg['subject'] !== '' ? htmlspecialchars($msg['subject']) : '(kein Betreff)');
require ROOT . '/src/Views/game/partials/layout_start.php';
?>

<div style="display:flex; align-items:center; gap:1rem; margin-bottom:1.25rem;">
    <a href="<?= url('/game/'.$slug.'/hyperfunk') ?>" class="btn btn-ghost btn-sm">← Zurück</a>
    <div class="game-page-title" style="margin:0;"><?= $msg['subject'] !== '' ? htmlspecialchars($msg['subject']) : '(kein Betreff)' ?></div>
</div>

<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:1rem; padding-bottom:0.75rem; border-bottom:1px solid var(--border);">
        <div>
            <div style="font-weight:600; color:var(--accent);">
                Von: <?= htmlspecialchars($msg['sender_name']) ?>
                <span style="font-size:0.72rem; color:var(--text-muted);">
                    (<?= $msg['sender_sector'] ?>:<?= $msg['sender_sys'] ?>)
                </span>
            </div>
            <div style="font-size:0.72rem; color:var(--text-muted); margin-top:0.2rem;">
                <?= date('d.m.Y H:i', strtotime($msg['sent_at'])) ?>
            </div>
        </div>
        <a href="<?= url('/game/'.$slug.'/hyperfunk/compose?reply='.$msg['id']) ?>"
           class="btn btn-outline btn-sm">↩ Antworten</a>
    </div>

    <div style="font-size:0.9rem; line-height:1.7; color:var(--text-primary);"><?= parseBBCode($msg['body']) ?></div>
</div>

<?php if (!empty($thread)): ?>
<div class="card" style="margin-top:1rem;">
    <div style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.08em; margin-bottom:0.75rem;">Thread</div>
    <?php foreach ($thread as $t): if ($t['id'] === $msg['id']) continue; ?>
    <div style="padding:0.6rem 0; border-bottom:1px solid var(--border);">
        <div style="font-size:0.72rem; color:var(--accent); margin-bottom:0.3rem;">
            <?= htmlspecialchars($t['sender_name']) ?> · <?= date('d.m. H:i', strtotime($t['sent_at'])) ?>
        </div>
        <div style="font-size:0.82rem;"><?= parseBBCode($t['body']) ?></div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
