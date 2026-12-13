<?php
/**
 * Ruhmeshalle – Rückblick einer Runde (HallOfFameController::show).
 * Erwartet: $round, $data (RoundRecap::capture), $me (round_results des Lesers oder null), $isSuper
 */
use DieEwigen\Core\Csrf;

$pageTitle = 'Ruhmeshalle · ' . $round['server_name'] . ' Runde ' . (int)$round['round_no'];
require ROOT . '/src/Views/partials/header.php';

$h     = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$races = require ROOT . '/config/races.php';
$race  = fn($r) => $races[$r]['name'] ?? $r;
$rcol  = fn($r) => $races[$r]['color'] ?? 'var(--accent)';
$num   = fn($n) => number_format((float)$n, 0, ',', '.');
$name  = fn(array $p) => $h($p['name']) . (!empty($p['npc']) ? ' <span class="text-muted" title="NPC">🤖</span>' : '')
                       . (!empty($p['ally']) ? ' <span class="text-muted">[' . $h($p['ally']) . ']</span>' : '');
$top   = $data['top'] ?? [];
$t     = $data['totals'] ?? [];
$w     = $data['winner'] ?? null;
$days  = max(1, (int)round((strtotime($round['ended_at']) - strtotime($round['started_at'])) / 86400));
$myName = $me['player_name'] ?? null;
?>

<div class="container hof">
    <p style="margin:1.25rem 0 .25rem;"><a href="<?= url('/ruhmeshalle') ?>" class="text-muted">← Ruhmeshalle</a></p>
    <div style="margin:0 0 1.25rem;">
        <h1 class="page-title"><?= $h($round['server_name']) ?> · Runde <?= (int)$round['round_no'] ?></h1>
        <p class="page-subtitle" style="margin-bottom:0;">
            <?= date('d.m.Y', strtotime($round['started_at'])) ?> – <?= date('d.m.Y H:i', strtotime($round['ended_at'])) ?>
            · <?= $days ?> Tage · <?= $num($round['wt_count']) ?> WT
            <?= $round['end_reason'] === 'reset' ? ' · ohne Erhabenen beendet (Stand beim Reset)' : '' ?>
        </p>
    </div>

    <div class="hof-hero">
        <?php if ($w): ?>
        <div class="card hof-champion" style="--rc:<?= $h($rcol($w['race'])) ?>">
            <div class="hof-crown-lg">👑</div>
            <div class="text-muted text-xs" style="letter-spacing:.12em;text-transform:uppercase;">Der Erhabene</div>
            <div class="hof-champion-name"><?= $name($w) ?></div>
            <div class="text-muted"><?= $h($race($w['race'])) ?><?= $w['coord'] ? ' · ' . $h($w['coord']) : '' ?></div>
            <div class="hof-champion-stats">
                <div><strong><?= $num($w['points']) ?></strong><span>Punkte</span></div>
                <div><strong><?= $num($w['collectors']) ?></strong><span>Kollektoren</span></div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($me): ?>
        <div class="card hof-you">
            <div class="card-title">Dein Ergebnis</div>
            <div class="hof-you-rank"><?= $me['is_winner'] ? '👑 ' : '' ?><?= (int)$me['rank_no'] ?>.<span> von <?= (int)$round['player_count'] ?></span></div>
            <div class="text-muted"><?= $h($me['player_name']) ?> · <?= $h($race($me['race'])) ?><?= $me['alliance_tag'] ? ' · [' . $h($me['alliance_tag']) . ']' : '' ?></div>
            <div class="hof-champion-stats">
                <div><strong><?= $num($me['points']) ?></strong><span>Punkte</span></div>
                <div><strong><?= $num($me['collectors']) ?></strong><span>Kollektoren</span></div>
            </div>
        </div>
        <?php endif; ?>

        <div class="card hof-totals">
            <div class="card-title">Die Runde in Zahlen</div>
            <div class="hof-kpis">
                <div><strong><?= $num($t['players'] ?? 0) ?></strong><span>Spieler<?= !empty($t['npcs']) ? ' + ' . $num($t['npcs']) . ' NPCs' : '' ?></span></div>
                <div><strong><?= $num($t['battles'] ?? 0) ?></strong><span>Kämpfe</span></div>
                <div><strong><?= $num($t['destroyed'] ?? 0) ?></strong><span>Punkte zerstört</span></div>
                <div><strong><?= $num($t['stolen'] ?? 0) ?></strong><span>Kollektoren erbeutet</span></div>
                <div><strong><?= $num($t['collectors'] ?? 0) ?></strong><span>Kollektoren am Ende</span></div>
                <div><strong><?= $num($t['points'] ?? 0) ?></strong><span>Punkte gesamt</span></div>
            </div>
            <?php $rc = $t['races'] ?? []; $rs = array_sum($rc); if ($rs > 0): ?>
            <div class="hof-racebar" title="Rassenverteilung der Spieler">
                <?php foreach ($rc as $r => $n): ?>
                    <span style="flex:<?= (int)$n ?>; background:<?= $h($rcol($r)) ?>;" title="<?= $h($race($r)) ?>: <?= (int)$n ?>"></span>
                <?php endforeach; ?>
            </div>
            <div class="hof-racelegend text-xs text-muted">
                <?php foreach ($rc as $r => $n): ?><span><span class="hof-dot" style="--rc:<?= $h($rcol($r)) ?>"></span><?= $h($race($r)) ?> <?= round($n / $rs * 100) ?> %</span><?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($data['records']) || !empty($data['biggest_battle'])): ?>
    <h2 class="account-section-title">Rekorde</h2>
    <div class="hof-records">
        <?php foreach ($data['records'] ?? [] as $rec): ?>
            <div class="card hof-record" style="--rc:<?= $h($rcol($rec['race'])) ?>">
                <div class="hof-record-icon"><?= $h($rec['icon']) ?></div>
                <div class="hof-record-title"><?= $h($rec['title']) ?></div>
                <div class="hof-record-name"><?= $name($rec) ?></div>
                <div class="text-muted text-xs"><?= $num($rec['value']) ?> <?= $h($rec['unit']) ?></div>
            </div>
        <?php endforeach; ?>
        <?php if ($b = $data['biggest_battle'] ?? null): ?>
            <div class="card hof-record hof-battle">
                <div class="hof-record-icon">💥</div>
                <div class="hof-record-title">Größte Schlacht</div>
                <div class="hof-record-name"><?= $h(implode(', ', $b['attackers'])) ?> <span class="text-muted">⚔</span> <?= $h($b['defender']) ?></div>
                <div class="text-muted text-xs"><?= $num($b['points']) ?> Punkte zerstört · <?= date('d.m.Y', strtotime($b['at'])) ?> ·
                    <?= $b['winner'] === 'attacker' ? 'Angreifer siegten' : ($b['winner'] === 'defender' ? 'Verteidigung hielt' : 'Unentschieden') ?></div>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="hof-cols">
        <div class="card">
            <div class="card-title">Rangliste</div>
            <div class="table-wrap"><table class="hof-table">
                <thead><tr><th class="num">#</th><th>Spieler</th><th>Rasse</th><th class="num">Punkte</th><th class="num">Koll.</th></tr></thead>
                <tbody>
                <?php foreach ($top as $p): ?>
                    <tr class="<?= $p['rank'] <= 3 ? 'hof-podium hof-p' . (int)$p['rank'] : '' ?><?= $myName !== null && $p['name'] === $myName ? ' hof-me' : '' ?>">
                        <td class="num"><?= ['', '🥇', '🥈', '🥉'][$p['rank']] ?? (int)$p['rank'] . '.' ?></td>
                        <td><?= $name($p) ?></td>
                        <td><span class="hof-dot" style="--rc:<?= $h($rcol($p['race'])) ?>"></span><?= $h($race($p['race'])) ?></td>
                        <td class="num"><?= $num($p['points']) ?></td>
                        <td class="num"><?= $num($p['collectors']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>

        <div class="hof-side">
            <?php if (!empty($data['alliances'])): ?>
            <div class="card">
                <div class="card-title">Allianzen</div>
                <table class="hof-table">
                    <thead><tr><th class="num">#</th><th>Allianz</th><th class="num">Mitgl.</th><th class="num">Punkte</th></tr></thead>
                    <tbody>
                    <?php foreach ($data['alliances'] as $i => $a): ?>
                        <tr><td class="num"><?= $i + 1 ?>.</td><td><strong>[<?= $h($a['tag']) ?>]</strong> <?= $h($a['name']) ?></td>
                            <td class="num"><?= (int)$a['members'] ?></td><td class="num"><?= $num($a['points']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
            <?php if (!empty($data['sectors'])): ?>
            <div class="card">
                <div class="card-title">Sektoren</div>
                <table class="hof-table">
                    <thead><tr><th class="num">#</th><th>Sektor</th><th class="num">Spieler</th><th class="num">Punkte</th></tr></thead>
                    <tbody>
                    <?php foreach ($data['sectors'] as $i => $s): ?>
                        <tr><td class="num"><?= $i + 1 ?>.</td><td><?= (int)$s['number'] ?><?= $s['name'] ? ' · ' . $h($s['name']) : '' ?></td>
                            <td class="num"><?= (int)$s['members'] ?></td><td class="num"><?= $num($s['points']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($isSuper): ?>
    <form method="POST" action="<?= url('/ruhmeshalle/' . (int)$round['id'] . '/delete') ?>" style="margin:1.5rem 0;"
          onsubmit="return confirm('Diese Runde aus der Ruhmeshalle löschen (z. B. Testrunde)?');">
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn-sm btn-danger">Runde aus der Ruhmeshalle löschen</button>
    </form>
    <?php endif; ?>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
