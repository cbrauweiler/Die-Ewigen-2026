<?php
$pageTitle = 'Nachrichten';

$db = \DieEwigen\Core\Database::server($slug);

// Kategorie-Filter (?cat=…). 'all' = ungefiltert, sonst Liste von type-Werten.
$catGroups = [
    'all'   => ['label' => 'Alle',         'icon' => '✉', 'types' => null],
    'build' => ['label' => 'Bau',          'icon' => '⬡', 'types' => ['building','research','ship','defense','collector','probe','agent']],
    'combat'=> ['label' => 'Kampf',        'icon' => '⚔', 'types' => ['combat']],
    'intel' => ['label' => 'Geheimdienst', 'icon' => '◉', 'types' => ['intel']],
    'system'=> ['label' => 'System',       'icon' => '⚙', 'types' => ['sector','artifact','tronic','erhabener','system']],
];
$cat = $_GET['cat'] ?? 'all';
if (!isset($catGroups[$cat])) $cat = 'all';

// Defensiv: messages.type-Spalte könnte auf älteren Server-DBs fehlen
// (siehe install/migrations/2026-05-09_messages_type_column.sql).
// In dem Fall werden Filter und Per-Kategorie-Badges deaktiviert,
// damit die Seite trotzdem läuft.
$hasTypeColumn = (int)$db->fetchValue(
    "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'messages'
       AND COLUMN_NAME  = 'type'"
) > 0;
if (!$hasTypeColumn) {
    $cat = 'all'; // ohne type-Spalte gibts nur "Alle"
}

require ROOT . '/src/Views/game/partials/layout_start.php';
require_once ROOT . '/src/Core/BattleReportRenderer.php';

// SQL-Filter aus aktiver Kategorie bauen (nur wenn type-Spalte existiert).
// Ohne Alias, damit der gleiche WHERE-Teil sowohl im SELECT als auch im UPDATE
// (das keinen Alias führt) verwendbar ist.
$catTypes  = $hasTypeColumn ? $catGroups[$cat]['types'] : null;
$typeWhere = '';
$typeArgs  = [];
if ($catTypes !== null) {
    $placeholders = implode(',', array_fill(0, count($catTypes), '?'));
    $typeWhere = " AND `type` IN ($placeholders)";
    $typeArgs  = $catTypes;
}

// Ungelesene pro Kategorie zählen (für Badges)
$unreadCounts = ['all' => 0, 'build' => 0, 'combat' => 0, 'intel' => 0, 'system' => 0];
if ($hasTypeColumn) {
    $unreadByType = $db->fetchAll(
        "SELECT type, COUNT(*) AS cnt FROM messages
         WHERE player_id = ? AND deleted_at IS NULL AND is_read = 0
         GROUP BY type",
        [$player['id']]
    );
    foreach ($unreadByType as $row) {
        $unreadCounts['all'] += (int)$row['cnt'];
        foreach ($catGroups as $cKey => $c) {
            if ($cKey === 'all' || $c['types'] === null) continue;
            if (in_array($row['type'], $c['types'], true)) {
                $unreadCounts[$cKey] += (int)$row['cnt'];
            }
        }
    }
} else {
    $unreadCounts['all'] = (int)$db->fetchValue(
        "SELECT COUNT(*) FROM messages
         WHERE player_id = ? AND deleted_at IS NULL AND is_read = 0",
        [$player['id']]
    );
}

// Gibt es in der aktuellen Kategorie Ungelesenes, zeigt der erste Aufruf nur
// die neuen Nachrichten; ?all=1 (Link über der Liste) zeigt wieder alles.
$unreadHere = (int)($unreadCounts[$cat] ?? 0);
$onlyNew    = $unreadHere > 0 && !isset($_GET['all']);

// Systembenachrichtigungen – nur nicht gelöschte, gefiltert nach Kategorie
$msgs = $db->fetchAll(
    "SELECT *
     FROM messages
     WHERE player_id = ? AND deleted_at IS NULL{$typeWhere}" . ($onlyNew ? " AND is_read = 0" : "") . "
     ORDER BY sent_at DESC, id DESC",
    array_merge([$player['id']], $typeArgs)
);

// Sichtbare Nachrichten als gelesen markieren (nur die der aktuellen Kategorie)
$db->execute(
    "UPDATE messages SET is_read = 1
     WHERE player_id = ? AND deleted_at IS NULL{$typeWhere}",
    array_merge([$player['id']], $typeArgs)
);

// Kategorie-Icons
$icons = [
    'Kollektor fertig'    => '⚡',
    'Sektoraufstieg'      => '⬆',
    'Flotte'              => '⚔',
    'Geheimdienst'        => '◉',
    'Kampfbericht'        => '⚔',
    'Recyclotron'         => '♻',
    'Sonde'               => '◎',
    'Agent'               => '◉',
    '[System]'            => '⚙',
];
$getIcon = function(string $subject, ?string $sender = '') use ($icons): string {
    foreach ($icons as $key => $icon) {
        if (str_contains($subject, $key) || str_contains($sender, $key)) return $icon;
    }
    return '✉';
};
?>

<?php
// Gesamtzahl nicht-gelöschter Nachrichten (kategorieunabhängig) für den Lösch-Button.
$totalMsgs = (int)$db->fetchValue(
    "SELECT COUNT(*) FROM messages
     WHERE player_id = ? AND deleted_at IS NULL",
    [$player['id']]
);
?>
<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:1.25rem; flex-wrap:wrap; gap:0.75rem;">
    <div class="game-page-title" style="margin-bottom:0;">Nachrichten</div>
    <?php if ($totalMsgs > 0): ?>
    <form method="POST" action="<?= url('/game/'.$slug.'/messages/delete-all') ?>"
          onsubmit="return confirm('Alle Nachrichten löschen?')">
        <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--text-muted);">
            Alle löschen
        </button>
    </form>
    <?php endif; ?>
</div>

<?php if ($hasTypeColumn): ?>
<!-- Kategorie-Tabs (nur wenn type-Spalte vorhanden) -->
<div class="hf-tabs">
    <?php foreach ($catGroups as $cKey => $c): ?>
    <a href="<?= url('/game/'.$slug.'/messages'.($cKey === 'all' ? '' : '?cat='.$cKey)) ?>"
       class="hf-tab <?= $cat === $cKey ? 'active' : '' ?>">
        <span class="hf-tab-icon"><?= $c['icon'] ?></span>
        <?= $c['label'] ?>
        <?php if (!empty($unreadCounts[$cKey])): ?>
        <span class="hf-unread"><?= $unreadCounts[$cKey] ?></span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($onlyNew): ?>
<div class="alert alert-info" style="display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap;">
    <span><?= $unreadHere === 1 ? 'Du siehst deine neue Nachricht.' : "Du siehst deine {$unreadHere} neuen Nachrichten." ?></span>
    <a href="<?= url('/game/'.$slug.'/messages?'.($cat === 'all' ? '' : 'cat='.$cat.'&').'all=1') ?>"
       class="btn btn-outline btn-sm">Alle Nachrichten anzeigen</a>
</div>
<?php endif; ?>

<?php if (empty($msgs)): ?>
<div class="card" style="text-align:center; padding:3rem;">
    <div style="font-size:2rem; margin-bottom:0.75rem; opacity:0.3;">✉</div>
    <p class="text-muted">
        <?= $cat === 'all'
            ? 'Keine Systembenachrichtigungen.'
            : 'Keine Nachrichten in dieser Kategorie.' ?>
    </p>
</div>
<?php else: ?>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="hf-list">
        <?php foreach ($msgs as $msg):
            $icon    = $getIcon($msg['subject'], $msg['type'] ?? '');
            $isUnread = !$msg['is_read'];
            $senderLabel = ucfirst($msg['type'] ?? 'system');

            // Kategorie-Farbe (auch Emoji-Präfixe auswerten)
            $color = 'var(--text-muted)';
            $subj  = $msg['subject'];
            if (str_contains($subj, 'Kollektor'))          $color = 'var(--accent)';
            if (str_contains($subj, 'Aufstieg'))           $color = 'var(--neon-green)';
            if (str_contains($subj, 'Angriff') ||
                str_contains($subj, 'Kampf')   ||
                str_contains($subj, 'Feindlich') ||
                str_contains($subj, 'Angriffsalarm') ||
                str_starts_with($subj, '⚔'))              $color = 'var(--red)';
            if (str_contains($subj, 'Verbündete')  ||
                str_contains($subj, 'Verstärkung') ||
                str_contains($subj, 'Verteidigung') ||
                str_starts_with($subj, '🛡'))             $color = 'var(--neon-green)';
            if (str_contains($subj, 'Sonde') ||
                str_contains($subj, 'Agent'))              $color = 'var(--purple)';
            if (str_contains($subj, 'Recyclotron'))        $color = 'var(--green)';
            if (str_contains($subj, 'Erhabene') ||
                str_starts_with($subj, '👑'))             $color = 'var(--gold)';
        ?>
        <div class="hf-item <?= $isUnread ? 'unread' : '' ?>" style="position:relative;">

            <!-- Icon -->
            <div class="hf-item-left" style="font-size:1rem; min-width:38px; justify-content:center; color:<?= $color ?>;">
                <?= $icon ?>
            </div>

            <!-- Inhalt -->
            <div class="hf-item-main">
                <div class="hf-item-header">
                    <span class="hf-item-from" style="color:<?= $color ?>; font-size:0.72rem;">
                        <?= htmlspecialchars($senderLabel) ?>
                    </span>
                    <span class="hf-item-time"><?= date('d.m. H:i', strtotime($msg['sent_at'])) ?></span>
                </div>
                <div class="hf-item-subject <?= $isUnread ? 'font-bold' : '' ?>">
                    <?= htmlspecialchars($msg['subject']) ?>
                </div>
                <!-- Preview (eingeklappt) -->

                <!-- Vollständiger Inhalt (ausgeklappt) -->
                <div style="margin-top:0.5rem;">
                    <?php
                    $body = $msg['body'];
                    $type = $msg['type'] ?? '';
                    if (preg_match('/^battle_report:(\d+)$/', trim($body), $brm2)) {
                        try {
                            $brRow2 = $db->fetchOne("SELECT result_json FROM battle_reports WHERE id=?", [(int)$brm2[1]]);
                            if ($brRow2) {
                                $brData2 = json_decode($brRow2['result_json'], true);
                                echo \DieEwigen\Core\BattleReportRenderer::render($brData2, true, $db, (int)$player['id']);
                            } else {
                                echo '<div style="color:var(--text-muted);">Kampfbericht nicht gefunden (#' . (int)$brm2[1] . ').</div>';
                            }
                        } catch (\Throwable $e) {
                            echo '<div style="color:var(--red);">Fehler beim Laden des Kampfberichts.</div>';
                        }
                    } elseif ($type === 'combat' && str_starts_with(trim($body), '<')) {
                        echo $body; // Legacy HTML-Berichte
                    } else {
                    ?>
                    <div style="font-size:0.8rem; color:var(--text-dim); line-height:1.7;
                         background:var(--bg-mid); border-radius:4px; padding:0.75rem;
                         border-left:2px solid <?= $color ?>; white-space:pre-wrap;
                         font-family:inherit; word-break:break-word;"><?= htmlspecialchars(trim($body)) ?></div>
                    <?php } ?>
                </div>
            </div>

        </div>
        <?php endforeach; ?>
    </div>
</div>



<?php endif; ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
