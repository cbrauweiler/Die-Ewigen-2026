<?php
$pageTitle = 'Rangliste';
require ROOT . '/src/Views/game/partials/layout_start.php';

$allRaces = require ROOT . '/config/races.php';
$tabLabels = ['players' => 'Spieler', 'sectors' => 'Sektor', 'alliances' => 'Allianz'];

// Positionsänderung seit dem letzten Messpunkt (0/6/12/18 Uhr), Core\Ranking
$rkOn   = ($rankPrev['at'] ?? null) !== null;
$rkCols = $rkOn ? 8 : 7;
$rkHead = $rkOn
    ? '<th class="rk-col" title="Veränderung seit ' . htmlspecialchars(date('d.m. H:i', strtotime($rankPrev['at']))) . ' Uhr">±</th>'
    : '';
$rkCell = function (int $id, int $pos) use ($rkOn, $rankPrev): string {
    if (!$rkOn) return '';
    $d = \DieEwigen\Core\Ranking::delta($rankPrev, $id, $pos);
    return '<td class="rk-col"><span class="rk-delta rk-' . $d['cls'] . '" title="' . htmlspecialchars($d['title']) . '">'
         . htmlspecialchars($d['text']) . '</span></td>';
};
?>

<div class="game-page-title">Rangliste</div>

<!-- Tabs -->
<div style="display:flex; gap:0; border-bottom:1px solid var(--border); margin-bottom:1.25rem;">
    <?php foreach ($tabLabels as $key => $label): ?>
    <a href="<?= url('/game/'.$slug.'/ranking/'.$key) ?>"
       style="padding:0.6rem 1.2rem; font-size:0.82rem; text-decoration:none;
              border-bottom:2px solid <?= $tab===$key?'var(--accent)':'transparent' ?>;
              color:<?= $tab===$key?'var(--accent)':'var(--text-dim)' ?>; transition:all 0.15s;">
        <?= $label ?>
    </a>
    <?php endforeach; ?>
</div>
<?php if ($rkOn): ?>
<p class="rk-note">± = Plätze gewonnen/verloren seit <?= htmlspecialchars(date('d.m. H:i', strtotime($rankPrev['at']))) ?> Uhr (Vergleich alle 6 Stunden um 0, 6, 12 und 18 Uhr).</p>
<?php endif; ?>

<?php if ($tab === 'players'): ?>
<!-- ═══ SPIELER ══════════════════════════════════════════════════════════════ -->
<div class="card" style="padding:0; overflow:hidden;">
<div class="table-wrap">
<table style="width:100%;">
    <thead>
        <tr>
            <th style="width:40px; text-align:center;">#</th>
            <?= $rkHead ?>
            <th style="width:120px;">Rang</th>
            <th>Spieler</th>
            <th style="text-align:center; width:70px;">Koord.</th>
            <th style="text-align:right;">Kollektoren</th>
            <th style="text-align:right;">Punkte</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($playerRanking as $i => $p):
        $pos    = $i + 1;
        $isErh  = $erhabenerId && $p['id'] === $erhabenerId;
        $isMe   = $p['id'] === $player['id'];
        $rank   = $isErh ? 'Der Erhabene' : ($p['rank_label'] ?? 'Omega');
        $rankWt = ($isErh && $erhabenerRemaining > 0)
            ? " <span style='font-size:0.7rem;color:var(--gold);font-weight:400;'>(noch {$erhabenerRemaining} WT)</span>"
            : '';
    ?>
    <tr style="<?= $isMe ? 'background:rgba(74,158,255,0.07);' : ($i%2===1?'background:rgba(255,255,255,0.015);':'') ?>">
        <td style="text-align:center; font-size:0.78rem; color:var(--text-muted);">
            <?php if ($pos === 1): ?>🥇
            <?php elseif ($pos === 2): ?>🥈
            <?php elseif ($pos === 3): ?>🥉
            <?php else: ?><?= $pos ?><?php endif; ?>
        </td>
        <?= $rkCell((int)$p['id'], $pos) ?>
        <td>
            <span class="rank-badge-neon"
                  <?= $isErh ? 'style="border-color:var(--gold);color:var(--gold);"' : '' ?>>
                <?= htmlspecialchars($rank) ?><?= $rankWt ?>
            </span>
        </td>
        <td style="font-weight:<?= $isMe?'700':'400' ?>;">
            <?= htmlspecialchars($p['player_name'] ?: '—') ?>
            <?php if ($isMe): ?><span style="font-size:0.68rem; color:var(--accent); margin-left:0.4rem;">◀ Du</span><?php endif; ?>
        </td>
        <td style="text-align:center;">
            <?php if (!empty($p['sector_num'])): ?>
            <a href="<?= url('/game/'.$slug.'/sector/'.(int)$p['sector_num']) ?>" class="coord-badge"
               style="font-size:0.72rem; text-decoration:none;"
               title="Sektor <?= (int)$p['sector_num'] ?> in der Sektoransicht öffnen">
                <?= ($p['sector_num'] ?? '?') . ':' . ($p['system_num'] ?? '?') ?>
            </a>
            <?php else: ?>
            <span class="coord-badge" style="font-size:0.72rem;">?:?</span>
            <?php endif; ?>
        </td>
        <td style="text-align:right; font-size:0.82rem; color:var(--text-dim);"><?= number_format($p['collectors']) ?></td>
        <td style="text-align:right; font-weight:600; color:var(--gold);"><?= number_format($p['points']) ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
</div>

<?php elseif ($tab === 'sectors'): ?>
<!-- ═══ SEKTOR ═══════════════════════════════════════════════════════════════ -->
<div class="card" style="padding:0; overflow:hidden;">
<div class="table-wrap">
<table style="width:100%;">
    <thead>
        <tr>
            <th style="width:40px; text-align:center;">#</th>
            <?= $rkHead ?>
            <th style="width:60px;">Sektor</th>
            <th>Name</th>
            <th style="text-align:right;">Koll. (Σ)</th>
            <th style="text-align:right;">Koll. (Ø)</th>
            <th style="text-align:right;">Punkte (Σ)</th>
            <th style="text-align:right;">Punkte (Ø)</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($sectorRanking as $i => $s):
        $isMySector = $player['sector_id'] === $s['id'];
    ?>
    <?php $sectorUrl = url('/game/'.$slug.'/sector/'.(int)$s['number']); ?>
    <tr style="<?= $isMySector?'background:rgba(74,158,255,0.07);':($i%2===1?'background:rgba(255,255,255,0.015);':'') ?>">
        <td style="text-align:center; font-size:0.78rem; color:var(--text-muted);"><?= $i+1 ?></td>
        <?= $rkCell((int)$s['id'], $i + 1) ?>
        <td style="font-weight:700;">
            <a href="<?= $sectorUrl ?>" style="color:var(--accent); text-decoration:none;"
               title="Sektor <?= (int)$s['number'] ?> öffnen"><?= $s['number'] ?></a>
        </td>
        <td style="font-size:0.82rem;">
            <a href="<?= $sectorUrl ?>" style="color:var(--text-dim); text-decoration:none;"
               title="Sektor <?= (int)$s['number'] ?> öffnen"><?= htmlspecialchars($s['sector_name'] ?? '') ?></a>
        </td>
        <td style="text-align:right; font-size:0.82rem; color:var(--text-dim);"><?= number_format($s['total_collectors']) ?></td>
        <td style="text-align:right; font-size:0.82rem; color:var(--text-dim);"><?= number_format($s['avg_collectors'] ?? 0) ?></td>
        <td style="text-align:right; font-weight:600; color:var(--gold);"><?= number_format($s['total_points']) ?></td>
        <td style="text-align:right; font-size:0.82rem; color:var(--gold);"><?= number_format($s['avg_points'] ?? 0) ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (empty($sectorRanking)): ?>
    <tr><td colspan="<?= $rkCols ?>" style="text-align:center; padding:2rem; color:var(--text-muted);">Keine Daten.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
</div>

<?php elseif ($tab === 'alliances'): ?>
<!-- ═══ ALLIANZ ══════════════════════════════════════════════════════════════ -->
<div class="card" style="padding:0; overflow:hidden;">
<div class="table-wrap">
<table style="width:100%;">
    <thead>
        <tr>
            <th style="width:40px; text-align:center;">#</th>
            <?= $rkHead ?>
            <th style="width:80px;">TAG</th>
            <th style="text-align:center;">Mitglieder</th>
            <th style="text-align:right;">Koll. (Σ)</th>
            <th style="text-align:right;">Koll. (Ø)</th>
            <th style="text-align:right;">Punkte (Σ)</th>
            <th style="text-align:right;">Punkte (Ø)</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($allianceRanking as $i => $a): ?>
    <tr style="<?= $i%2===1?'background:rgba(255,255,255,0.015);':'' ?>">
        <td style="text-align:center; font-size:0.78rem; color:var(--text-muted);"><?= $i+1 ?></td>
        <?= $rkCell((int)$a['id'], $i + 1) ?>
        <td style="font-weight:700; color:var(--accent);">[<?= htmlspecialchars($a['tag']) ?>]</td>
        <td style="text-align:center; font-size:0.82rem;"><?= $a['member_count'] ?></td>
        <td style="text-align:right; font-size:0.82rem; color:var(--text-dim);"><?= number_format($a['total_collectors']) ?></td>
        <td style="text-align:right; font-size:0.82rem; color:var(--text-dim);"><?= number_format($a['avg_collectors']) ?></td>
        <td style="text-align:right; font-weight:600; color:var(--gold);"><?= number_format($a['total_points']) ?></td>
        <td style="text-align:right; font-size:0.82rem; color:var(--gold);"><?= number_format($a['avg_points']) ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (empty($allianceRanking)): ?>
    <tr><td colspan="<?= $rkCols ?>" style="text-align:center; padding:2rem; color:var(--text-muted);">Keine Allianzen vorhanden.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
</div>

<?php endif; ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
