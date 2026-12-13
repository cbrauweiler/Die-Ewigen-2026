<?php
/**
 * Game Navigation
 * Erwartet: $slug, $player, $raceConfig, $playerModel
 * Optional: $page (für Highlighting des aktiven Menüpunkts; fehlt z.B. bei Sub-Views
 *           wie hyperfunk_compose, intel_report, battle_report).
 */
$page = $page ?? '';
// Hyperfunk = Spieler-zu-Spieler (folder='inbox', sender_id NOT NULL)
$db_nav = \DieEwigen\Core\Database::server($slug);
$unreadHyperfunkNav = (int)$db_nav->fetchValue(
    "SELECT COUNT(*) FROM hyperfunk WHERE receiver_id = ? AND is_read=0 AND deleted_at IS NULL",
    [$player['id']]
);
// Nachrichten = nur Systemmeldungen (folder='system')
$unreadMessagesNav = (int)$db_nav->fetchValue(
    "SELECT COUNT(*) FROM messages WHERE player_id = ? AND is_read=0 AND deleted_at IS NULL",
    [$player['id']]
);
$onVacation = $playerModel->isOnVacation($player['id']);

// Politik ist im Startsektor (Sektor 1) deaktiviert
$mySectorNumberNav = (int)($db_nav->fetchValue(
    "SELECT number FROM sectors WHERE id = ?",
    [$player['sector_id'] ?? 0]
) ?? 0);
$politicsDisabled = ($mySectorNumberNav === 1);

$tradeEnabled = (int)($serverCfg['trade_enabled'] ?? 1) === 1;

$navItems = [
    'overview'     => ['icon' => '◈', 'label' => 'Übersicht'],
    'hyperfunk'    => ['icon' => '⊹', 'label' => 'Hyperfunk', 'badge' => $unreadHyperfunkNav ?: null],
    'messages'     => ['icon' => '✉', 'label' => 'Nachrichten', 'badge' => $unreadMessagesNav ?: null],
    'buildings'    => ['icon' => '⬡', 'label' => 'Gebäude'],
    'research'     => ['icon' => '⊛', 'label' => 'Forschung'],
    'resources'    => ['icon' => '◎', 'label' => 'Ressourcen'],
];
if ($tradeEnabled) {
    $navItems['trade'] = ['icon' => '⇄', 'label' => 'Handel'];
}
$navItems += [
    'production'   => ['icon' => '⚙', 'label' => 'Produktion'],
    'defense'      => ['icon' => '⬖', 'label' => 'Verteidigung'],
    'military'     => ['icon' => '⚔', 'label' => 'Militär'],
    'intel'        => ['icon' => '◉', 'label' => 'Geheimdienst'],
    'sector'       => ['icon' => '⬡', 'label' => 'Sektor'],
    'sectorstatus' => ['icon' => '⇡', 'label' => 'Sektorstatus'],
];
if ((int)($serverCfg['missions_enabled'] ?? 1) === 1) {
    $navItems['missions'] = ['icon' => '✪', 'label' => 'Missionen'];
}
if (!$politicsDisabled) {
    $navItems['politics'] = ['icon' => '⚖', 'label' => 'Politik'];
}
$navItems += [
    'alliance'     => ['icon' => '◈', 'label' => 'Allianz'],
    'ranking'      => ['icon' => '◆', 'label' => 'Rangliste'],
    'statistics'   => ['icon' => '◔', 'label' => 'Statistik'],
    'options'      => ['icon' => '⚙', 'label' => 'Optionen'],
];
?>

<aside class="game-nav" id="game-nav">
    <div class="game-nav-header">
        <a href="<?= url('/portal') ?>" class="game-nav-logo">DIE EWIGEN</a>

    </div>

    <div class="game-nav-player">
        <div class="gnp-race">
            <img src="<?= url('/assets/img/races/' . $player['race'] . '.png') ?>"
                 alt="<?= htmlspecialchars($raceConfig['name']) ?>"
                 class="gnp-race-logo">
        </div>
        <?php if ($onVacation): ?>
        <div class="gnp-vacation">🌴 Urlaubsmodus</div>
        <?php endif; ?>
    </div>

    <nav class="game-nav-links">
        <?php foreach ($navItems as $key => $item): ?>
        <a href="<?= url('/game/' . $slug . '/' . $key) ?>"
           class="gnl <?= $page === $key ? 'active' : '' ?>"
           onclick="closeNav()">
            <span class="gnl-icon"><?= $item['icon'] ?></span>
            <span class="gnl-label"><?= $item['label'] ?></span>
            <?php if (!empty($item['badge'])): ?>
            <span class="gnl-badge"><?= $item['badge'] ?></span>
            <?php endif; ?>
        </a>
        <?php endforeach; ?>
        <a href="<?= url('/auth/logout') ?>" class="gnl gnl-logout">
            <span class="gnl-icon">⏻</span>
            <span class="gnl-label">Logout</span>
        </a>
        <a href="<?= url('/ruhmeshalle') ?>" class="gnl gnl-feedback">
            <span class="gnl-icon">🏆</span>
            <span class="gnl-label">Ruhmeshalle</span>
        </a>
        <a href="<?= url('/feedback?' . http_build_query(['server' => $slug, 'page' => '/game/' . $slug . '/' . ($page ?? '')])) ?>" class="gnl gnl-feedback">
            <span class="gnl-icon">✉</span>
            <span class="gnl-label">Feedback</span>
        </a>
        <div class="gnl-version" title="Spielversion">v<?= htmlspecialchars(\DieEwigen\Core\Updater::currentVersion()) ?><?php
            if (\DieEwigen\Core\Legal::hasImpressum()): ?> · <a href="<?= url('/impressum') ?>" target="_blank">Impressum</a><?php endif;
            if (\DieEwigen\Core\Legal::hasPrivacy()): ?> · <a href="<?= url('/datenschutz') ?>" target="_blank">Datenschutz</a><?php endif; ?></div>
    </nav>
</aside>

<script>
function toggleNav() {
    const nav     = document.getElementById('game-nav');
    const overlay = document.getElementById('nav-overlay');
    const fab     = document.getElementById('nav-toggle');
    const isOpen  = nav.classList.toggle('open');
    if (overlay) overlay.classList.toggle('active', isOpen);
    if (fab)     fab.classList.toggle('open', isOpen);
    document.body.style.overflow = isOpen ? 'hidden' : '';
}
function closeNav() {
    const nav     = document.getElementById('game-nav');
    const overlay = document.getElementById('nav-overlay');
    if (window.innerWidth <= 768) {
        nav.classList.remove('open');
        if (overlay) overlay.classList.remove('active');
        document.body.style.overflow = '';
    }
}
</script>
