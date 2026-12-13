<?php
/**
 * Game Layout Start
 * Erwartet: $pageTitle, $slug, $page, $player, $raceConfig, $playerModel, $server
 */
$pageTitle ??= 'Spiel';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require ROOT . '/src/Views/partials/pwa_head.php'; ?>
    <title><?= htmlspecialchars($pageTitle) ?> – <?= htmlspecialchars($server['name']) ?></title>
    <link rel="stylesheet" href="<?= url('/assets/css/main.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/game.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/theme.css') ?>?v=<?= \DieEwigen\Core\Updater::currentVersion() ?>">
</head>
<body class="game-body race-<?= $player['race'] ?? 'eternal' ?>">
<div id="nav-overlay" class="nav-overlay" onclick="toggleNav()"></div>

<?php require ROOT . '/src/Views/game/partials/nav.php'; ?>

<main class="game-main">
    <div class="game-content">

<?php if (isset($player, $resources, $collectors, $myRank)):
    $lastWt = $lastWt ?? null;
    $lastKt = $lastKt ?? null;
?>
<!-- ═══ GAME HEADER ══════════════════════════════════════════════════════════ -->
<?php
// Werte kommen aus gameVars() - hier nur Flotten aufteilen
$attackFleets = array_filter($incomingFleets ?? [], fn($f) => $f['mission']==='attack');
$defendFleets = array_filter($incomingFleets ?? [], fn($f) => $f['mission']==='defend');
// Summe aller Schiffe statt Flottenanzahl
$attackShipSum = 0;
// getarnte Schiffe der Angreifer (Tarnvorrichtung) bleiben unsichtbar
foreach ($attackFleets as $af) { $attackShipSum += array_sum(\DieEwigen\Models\Techtree::visibleShips((string)($af['owner_race'] ?? ''), $af['ships_json'])); }
$defendShipSum = 0;
foreach ($defendFleets as $df) { $defendShipSum += array_sum(json_decode($df['ships_json'] ?? '{}', true) ?? []); }
$hasAttack    = !empty($attackFleets);
$hasDefend    = !empty($defendFleets);
?>
<div class="gh-wrap">

    <!-- Zeile 1: Ressourcen + Ticks -->
    <div class="gh-row1">
        <!-- Ressourcen (5 Blöcke) -->
        <div class="gh-res-blocks">
            <?php
            $resConfig = [
                'multiplex' => ['label'=>'Multiplex','color'=>'#4a9eff'],
                'dyharra'   => ['label'=>'Dyharra',  'color'=>'#2ecc71'],
                'iradium'   => ['label'=>'Iradium',  'color'=>'#e67e22'],
                'eternium'  => ['label'=>'Eternium', 'color'=>'#8e44ad'],
                'tronic'    => ['label'=>'Tronic',   'color'=>'#f0b840'],
            ];
            foreach ($resConfig as $key => $cfg):
                $val = (float)($resources[$key] ?? 0);
            ?>
            <div class="gh-res-block">
                <div class="gh-res-name" style="color:<?= $cfg['color'] ?>"><?= $cfg['label'] ?></div>
                <div class="gh-res-icon gh-res-icon-<?= $key ?>"></div>
                <div class="gh-res-val"><?= number_format($val, 0, ',', '.') ?></div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Ticks (rechts bündig) -->
        <div class="gh-ticks">
            <div class="gh-tick">
                <span class="gh-tick-icon gh-tick-sz">SZ</span>
                <span class="gh-tick-time" id="server-clock"><?= date('H:i:s') ?></span>
            </div>
            <div class="gh-tick">
                <span class="gh-tick-icon gh-tick-wt">WT</span>
                <span class="gh-tick-time"><?= $lastWt ? date('H:i', strtotime($lastWt['executed_at'])) : '—:—' ?></span>
            </div>
            <div class="gh-tick">
                <span class="gh-tick-icon gh-tick-kt">KT</span>
                <span class="gh-tick-time"><?= $lastKt ? date('H:i', strtotime($lastKt['executed_at'])) : '—:—' ?></span>
            </div>
        </div>
    </div>

    <!-- Zeile 2: Flotten | Punkte | Nachrichten -->
    <div class="gh-row2">

        <!-- Links: Flottenbewegungen -->
        <div class="gh-fleet-col">
            <a href="<?= url('/game/'.$slug.'/sectorstatus') ?>"
               class="gh-fleet-row <?= $hasAttack ? 'active-red' : 'inactive' ?>">
                <span class="gh-fleet-dot-sm <?= $hasAttack ? 'red' : '' ?>"></span>
                <span class="gh-fleet-label">Feindliche Flotten</span>
                <span class="gh-fleet-count"><?= number_format($attackShipSum) ?></span>
            </a>
            <a href="<?= url('/game/'.$slug.'/sectorstatus') ?>"
               class="gh-fleet-row <?= $hasDefend ? 'active-green' : 'inactive' ?>">
                <span class="gh-fleet-dot-sm <?= $hasDefend ? 'green' : '' ?>"></span>
                <span class="gh-fleet-label">Verbündete Flotten</span>
                <span class="gh-fleet-count"><?= number_format($defendShipSum) ?></span>
            </a>
        </div>

        <!-- Mitte: Punkte -->
        <div class="gh-points-col">
            <div class="gh-points-val"><?= number_format($player['points']) ?></div>
            <div class="gh-points-label">Punkte</div>
        </div>

        <!-- Rechts: Hyperfunk & Nachrichten -->
        <div class="gh-msg-col">
            <a href="<?= url('/game/'.$slug.'/hyperfunk/inbox') ?>"
               class="gh-msg-row <?= $unreadHyperfunk > 0 ? 'active' : 'inactive' ?>">
                <span class="gh-msg-label">Hyperfunk</span>
                <span class="gh-msg-count <?= $unreadHyperfunk > 0 ? 'has-new' : '' ?>">
                    <?= $unreadHyperfunk > 0 ? $unreadHyperfunk.' neu' : '—' ?>
                </span>
            </a>
            <a href="<?= url('/game/'.$slug.'/messages') ?>"
               class="gh-msg-row <?= $unreadMessages > 0 ? 'active' : 'inactive' ?>">
                <span class="gh-msg-label">Nachrichten</span>
                <span class="gh-msg-count <?= $unreadMessages > 0 ? 'has-new' : '' ?>">
                    <?= $unreadMessages > 0 ? $unreadMessages.' neu' : '—' ?>
                </span>
            </a>
        </div>

    </div>
</div>
<script>
(function(){
    const el = document.getElementById('server-clock');
    if(!el) return;
    let base = new Date('<?= date("Y-m-d") ?>T<?= date("H:i:s") ?>');
    let offset = base.getTime() - Date.now();
    setInterval(()=>{
        const now = new Date(Date.now()+offset);
        el.textContent = String(now.getHours()).padStart(2,'0')+':'+
                         String(now.getMinutes()).padStart(2,'0')+':'+
                         String(now.getSeconds()).padStart(2,'0');
    },1000);
})();
</script>
<?php endif; ?>

