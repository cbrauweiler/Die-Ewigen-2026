<?php
/**
 * App-Hülle für alle Spielseiten (aus layout_end.php):
 *   * Live-Chat (Sektor, Allianz, Server, serverübergreifend) – Logik in assets/js/chat.js
 *   * Mobil: App-Leiste im Glaseffekt am unteren Rand – 4 wählbare Plätze (Core\AppBar,
 *     Optionen) um den runden Menü-Knopf in der Mitte
 *   * Desktop: Chat-Knopf unten rechts
 * Erwartet: $slug, $player, $serverCfg
 */
if (!isset($slug, $player)) return;
$chatOn  = (int)($serverCfg['chat_enabled'] ?? 1) === 1;
$ver     = \DieEwigen\Core\Updater::currentVersion();
$chatUrl = fn(string $a) => url('/game/' . $slug . '/chat/' . $a);
// Seitenübergreifende Kurzmeldung (z. B. nach gelöster Botschutz-Prüfung): erscheint auf
// der nächsten Spielseite, egal ob diese eigene Meldungen ausliest, und blendet sich aus.
$toast = $_SESSION['game_toast'] ?? null;
unset($_SESSION['game_toast']);
?>
<?php if ($toast): ?>
<div class="game-toast" role="status"><?= htmlspecialchars((string)$toast) ?></div>
<?php endif; ?>
<?php if ($chatOn): ?>
<aside id="chat" class="chat-panel" aria-label="Chat" hidden
       data-slug="<?= htmlspecialchars($slug) ?>"
       data-poll="<?= htmlspecialchars($chatUrl('poll')) ?>"
       data-send="<?= htmlspecialchars($chatUrl('send')) ?>"
       data-delete="<?= htmlspecialchars($chatUrl('delete')) ?>"
       data-ignore="<?= htmlspecialchars($chatUrl('ignore')) ?>"
       data-share="<?= htmlspecialchars($chatUrl('share')) ?>"
       data-names="<?= htmlspecialchars($chatUrl('names')) ?>"
       data-csrf="<?= htmlspecialchars(\DieEwigen\Core\Csrf::token()) ?>">
    <header class="chat-head">
        <strong class="chat-title">Chat</strong>
        <div class="chat-filters" role="group" aria-label="Kanäle anzeigen">
            <?php foreach (\DieEwigen\Core\Chat::CHANNELS as $k => $l): ?>
            <button type="button" class="chat-chip ch-<?= $k ?>" data-filter="<?= $k ?>" aria-pressed="true" title="<?= $l ?> ein-/ausblenden"><?= $l ?></button>
            <?php endforeach; ?>
        </div>
        <button type="button" class="chat-icon-btn" data-act="settings" title="Ignorierte Spieler" aria-label="Einstellungen">⚙</button>
        <button type="button" class="chat-icon-btn" data-act="close" title="Schließen" aria-label="Chat schließen">✕</button>
    </header>
    <div class="chat-settings" hidden>
        <div class="chat-settings-title">Ignorierte Spieler</div>
        <div class="chat-ignored"></div>
        <p class="chat-settings-hint">Ignorierte siehst du im Sektor-, Server- und globalen Chat nicht mehr, im Allianzchat schon.
            Zum Ignorieren auf den Namen in einer Nachricht tippen.</p>
    </div>
    <div class="chat-log" role="log" aria-live="polite"></div>
    <div class="chat-hint" hidden></div>
    <form class="chat-form" autocomplete="off">
        <div class="chat-to" role="radiogroup" aria-label="Schreibe an">
            <span class="chat-to-lbl">An</span>
            <?php foreach (\DieEwigen\Core\Chat::CHANNELS as $k => $l): ?>
            <button type="button" class="chat-chip ch-<?= $k ?>" data-to="<?= $k ?>" role="radio" aria-checked="false"><?= $l ?></button>
            <?php endforeach; ?>
        </div>
        <ul class="chat-suggest" role="listbox" id="chat-suggest" hidden></ul>
        <div class="chat-input-row">
            <input type="text" name="message" maxlength="<?= \DieEwigen\Core\Chat::MAX_LENGTH ?>" placeholder="Nachricht …" enterkeyhint="send"
                   role="combobox" aria-autocomplete="list" aria-controls="chat-suggest" aria-expanded="false">
            <button type="submit" class="chat-send" aria-label="Senden">➤</button>
        </div>
    </form>
    <div class="chat-menu" hidden></div>
</aside>

<button type="button" class="chat-fab" data-act="toggle-chat" aria-label="Chat öffnen">
    💬<span class="app-badge" hidden></span>
</button>
<?php endif; ?>

<?php
// Mobile App-Leiste: 2 + Menü (Mitte, rund) + 2 – Auswahl pro Account (Optionen)
$page ??= '';
$appCatalog = \DieEwigen\Core\AppBar::catalog($navItems ?? [], $chatOn);
$appItems   = \DieEwigen\Core\AppBar::resolve(\DieEwigen\Core\AppBar::stored((int)($_SESSION['account_id'] ?? 0)), $appCatalog);
$appBtn = function (string $k) use ($appCatalog, $slug, $page): string {
    $it  = $appCatalog[$k];
    $ico = htmlspecialchars($it['icon']);
    $lbl = htmlspecialchars($it['label']);
    if ($k === 'chat') {
        return '<button type="button" class="app-btn" data-act="toggle-chat" aria-label="Chat">'
             . '<span class="app-ico">' . $ico . '<span class="app-badge" hidden></span></span><span class="app-lbl">' . $lbl . '</span></button>';
    }
    if ($k === 'reload') {
        return '<button type="button" class="app-btn" onclick="location.reload()" aria-label="' . $lbl . '">'
             . '<span class="app-ico app-reload">' . $ico . '</span><span class="app-lbl">' . $lbl . '</span></button>';
    }
    $badge = !empty($it['badge']) ? '<span class="app-badge">' . ((int)$it['badge'] >= 10 ? '10+' : (int)$it['badge']) . '</span>' : '';
    $cur   = $page === $k ? ' is-current" aria-current="page' : '';
    return '<a class="app-btn' . $cur . '" href="' . htmlspecialchars(url('/game/' . $slug . '/' . $k)) . '">'
         . '<span class="app-ico">' . $ico . $badge . '</span><span class="app-lbl">' . $lbl . '</span></a>';
};
?>
<nav class="app-bar" aria-label="Schnellzugriff">
    <?php foreach (array_slice($appItems, 0, 2) as $k) echo $appBtn($k); ?>
    <button type="button" class="app-btn app-menu" data-nav onclick="toggleNav()" aria-label="Menü">
        <span class="app-menu-ring"><span class="app-ico">☰</span></span>
    </button>
    <?php foreach (array_slice($appItems, 2, 2) as $k) echo $appBtn($k); ?>
</nav>

<?php if ($chatOn): ?>
<script src="<?= url('/assets/js/chat.js') ?>?v=<?= htmlspecialchars($ver) ?>" defer></script>
<?php endif; ?>
