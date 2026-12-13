<?php
/**
 * Ruhmeshalle – Übersicht (HallOfFameController::index).
 * Erwartet: $rounds, $mine, $servers, $serverId, $missing, $error
 */
$pageTitle = 'Ruhmeshalle';
require ROOT . '/src/Views/partials/header.php';

$h     = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$races = require ROOT . '/config/races.php';
$race  = fn($r) => $races[$r]['name'] ?? $r;
$rcol  = fn($r) => $races[$r]['color'] ?? 'var(--accent)';
$num   = fn($n) => number_format((float)$n, 0, ',', '.');
$days  = fn($a, $b) => max(1, (int)round((strtotime($b) - strtotime($a)) / 86400));
?>

<div class="container hof">
    <div style="margin:1.5rem 0 1.25rem;">
        <h1 class="page-title">🏆 Ruhmeshalle</h1>
        <p class="page-subtitle" style="margin-bottom:0;">Sieger, Rekorde und Ranglisten aller beendeten Runden.</p>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($missing): ?>
        <div class="alert alert-info">Die Ruhmeshalle wird nach dem nächsten Update eingerichtet.</div>
    <?php endif; ?>

    <?php if ($mine): ?>
    <div class="card hof-mine">
        <div class="card-title">Deine Runden</div>
        <div class="table-wrap"><table class="hof-table">
            <thead><tr><th>Server</th><th>Runde</th><th>Ende</th><th>Spieler</th><th class="num">Platz</th><th class="num">Punkte</th></tr></thead>
            <tbody>
            <?php foreach ($mine as $m): ?>
                <tr>
                    <td><a href="<?= url('/ruhmeshalle/' . (int)$m['round_id']) ?>"><?= $h($m['server_name']) ?></a></td>
                    <td>#<?= (int)$m['round_no'] ?></td>
                    <td><?= date('d.m.Y', strtotime($m['ended_at'])) ?></td>
                    <td><span class="hof-dot" style="--rc:<?= $h($rcol($m['race'])) ?>"></span><?= $h($m['player_name']) ?></td>
                    <td class="num"><?= $m['is_winner'] ? '👑 ' : '' ?><?= (int)$m['rank_no'] ?>. <span class="text-muted">/ <?= (int)$m['player_count'] ?></span></td>
                    <td class="num"><?= $num($m['points']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>
    <?php endif; ?>

    <?php if (count($servers) > 1): ?>
    <div class="hof-filter">
        <a href="<?= url('/ruhmeshalle') ?>" class="<?= !$serverId ? 'active' : '' ?>">Alle</a>
        <?php foreach ($servers as $s): ?>
            <a href="<?= url('/ruhmeshalle?server=' . (int)$s['id']) ?>" class="<?= $serverId === (int)$s['id'] ? 'active' : '' ?>"><?= $h($s['name']) ?> <span class="text-muted">(<?= (int)$s['n'] ?>)</span></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (!$rounds && !$missing): ?>
        <div class="card"><p class="text-muted" style="margin:0;">Noch keine Runde beendet. Wer wird der erste Erhabene?</p></div>
    <?php endif; ?>

    <div class="hof-grid">
    <?php foreach ($rounds as $r):
        $d   = json_decode((string)$r['data'], true) ?: [];
        $top = array_slice($d['top'] ?? [], 0, 3);
        $t   = $d['totals'] ?? [];
    ?>
        <a class="card hof-round" href="<?= url('/ruhmeshalle/' . (int)$r['id']) ?>">
            <div class="hof-round-head">
                <span><?= $h($r['server_name']) ?> · Runde <?= (int)$r['round_no'] ?></span>
                <span class="text-muted"><?= date('d.m.Y', strtotime($r['started_at'])) ?> – <?= date('d.m.Y', strtotime($r['ended_at'])) ?></span>
            </div>
            <?php if ($r['winner_name']): ?>
                <div class="hof-winner" style="--rc:<?= $h($rcol($r['winner_race'])) ?>">
                    <span class="hof-crown">👑</span>
                    <div>
                        <div class="hof-winner-name"><?= $h($r['winner_name']) ?></div>
                        <div class="text-muted text-xs">Der Erhabene · <?= $h($race($r['winner_race'])) ?></div>
                    </div>
                </div>
            <?php else: ?>
                <div class="hof-winner hof-nowinner"><span class="hof-crown">⏹</span><div>
                    <div class="hof-winner-name">Ohne Erhabenen beendet</div>
                    <div class="text-muted text-xs">Stand beim Rundenreset</div></div></div>
            <?php endif; ?>
            <ol class="hof-top3">
                <?php foreach ($top as $p): ?>
                    <li><span class="hof-dot" style="--rc:<?= $h($rcol($p['race'])) ?>"></span><?= $h($p['name']) ?><?= !empty($p['npc']) ? ' <span class="text-muted">🤖</span>' : '' ?>
                        <?php if ($p['ally']): ?><span class="text-muted">[<?= $h($p['ally']) ?>]</span><?php endif; ?>
                        <span class="hof-pts"><?= $num($p['points']) ?></span></li>
                <?php endforeach; ?>
            </ol>
            <div class="hof-meta text-muted text-xs">
                <?= $days($r['started_at'], $r['ended_at']) ?> Tage · <?= $num($r['wt_count']) ?> WT · <?= (int)$r['player_count'] ?> Spieler · <?= $num($t['battles'] ?? 0) ?> Kämpfe
            </div>
        </a>
    <?php endforeach; ?>
    </div>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
