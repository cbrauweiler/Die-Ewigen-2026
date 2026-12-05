<?php
/**
 * App-Hülle für alle Spielseiten (aus layout_end.php):
 *   * Live-Chat (Sektor, Allianz, Server, serverübergreifend) – Logik in assets/js/chat.js
 *   * Mobil: App-Leiste im Glaseffekt am unteren Rand (Menü, Chat, Neu laden)
 *   * Desktop: Chat-Knopf unten rechts
 * Erwartet: $slug, $player, $serverCfg
 */
if (!isset($slug, $player)) return;
$chatOn  = (int)($serverCfg['chat_enabled'] ?? 1) === 1;
$ver     = \DieEwigen\Core\Updater::currentVersion();
$chatUrl = fn(string $a) => url('/game/' . $slug . '/chat/' . $a);
?>
<?php if ($chatOn): ?>
<aside id="chat" class="chat-panel" aria-label="Chat" hidden
       data-slug="<?= htmlspecialchars($slug) ?>"
       data-poll="<?= htmlspecialchars($chatUrl('poll')) ?>"
       data-send="<?= htmlspecialchars($chatUrl('send')) ?>"
       data-delete="<?= htmlspecialchars($chatUrl('delete')) ?>"
       data-ignore="<?= htmlspecialchars($chatUrl('ignore')) ?>"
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
        <div class="chat-input-row">
            <input type="text" name="message" maxlength="<?= \DieEwigen\Core\Chat::MAX_LENGTH ?>" placeholder="Nachricht …" enterkeyhint="send">
            <button type="submit" class="chat-send" aria-label="Senden">➤</button>
        </div>
    </form>
    <div class="chat-menu" hidden></div>
</aside>

<button type="button" class="chat-fab" data-act="toggle-chat" aria-label="Chat öffnen">
    💬<span class="app-badge" hidden></span>
</button>
<?php endif; ?>

<nav class="app-bar" aria-label="Schnellzugriff">
    <button type="button" class="app-btn" data-nav onclick="toggleNav()" aria-label="Menü">
        <span class="app-ico">☰</span><span class="app-lbl">Menü</span>
    </button>
    <?php if ($chatOn): ?>
    <button type="button" class="app-btn" data-act="toggle-chat" aria-label="Chat">
        <span class="app-ico">💬<span class="app-badge" hidden></span></span><span class="app-lbl">Chat</span>
    </button>
    <?php endif; ?>
    <button type="button" class="app-btn" onclick="location.reload()" aria-label="Neu laden">
        <span class="app-ico app-reload">↻</span><span class="app-lbl">Neu laden</span>
    </button>
</nav>

<?php if ($chatOn): ?>
<script src="<?= url('/assets/js/chat.js') ?>?v=<?= htmlspecialchars($ver) ?>" defer></script>
<?php endif; ?>
