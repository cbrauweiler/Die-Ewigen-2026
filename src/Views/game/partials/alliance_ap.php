<?php
/**
 * Allianzprojekte, Kasse, Aufgabe, Geschenk, Chronik (Regeln: Core\AllianceProjects).
 * Eingebunden aus game/alliance.php mit $apPart = overview|projects|treasury|history.
 */
use DieEwigen\Core\AllianceProjects as AP;

$apFmt  = fn($n) => number_format((int)$n, 0, ',', '.');
$apBase = url('/game/' . $slug . '/alliance');
$apStat = function () use ($alliance, $apFmt): void { ?>
<div class="ap-stats">
    <div><span class="mh-lbl">Allianzartefakte</span><b><?= $apFmt($alliance['artifacts'] ?? 0) ?></b></div>
    <div><span class="mh-lbl">Tronic in der Kasse</span><b><?= $apFmt($alliance['tronic_depot'] ?? 0) ?></b></div>
    <div><span class="mh-lbl">Relevanz</span><b><?= $apFmt($alliance['relevance'] ?? 0) ?></b></div>
</div>
<?php };
?>

<?php if ($apPart === 'overview'): ?>
<div class="alliance-2col" style="margin-top:1.25rem;">
    <div class="card">
        <div class="card-title">Allianzaufgabe</div>
        <?php if ($apJob): $pct = $apJob['goal'] > 0 ? min(100, $apJob['progress'] / $apJob['goal'] * 100) : 0; ?>
        <div class="ap-job-head"><span class="ap-ico"><?= $apJob['icon'] ?></span><b><?= htmlspecialchars($apJob['name']) ?></b>
            <span class="text-muted text-sm">noch <?= $apFmt($apJob['left']) ?> WT</span></div>
        <p class="text-sm" style="color:var(--text-dim); margin:.4rem 0;"><?= sprintf(htmlspecialchars($apJob['text']), '<b>' . $apFmt($apJob['goal']) . '</b>') ?></p>
        <div class="progress-bar-wrap"><div class="progress-bar-fill gold" style="width:<?= round($pct, 1) ?>%"></div></div>
        <div class="text-sm" style="margin-top:.3rem;"><?= $apFmt($apJob['progress']) ?> / <?= $apFmt($apJob['goal']) ?> (<?= round($pct) ?> %)</div>
        <p class="text-muted text-sm" style="margin-top:.6rem;">Erfüllt: +100 Relevanz (+ 1 je 10 übrige WT) und 1 Allianzartefakt. Danach folgt die nächste Aufgabe.</p>
        <?php else: ?>
        <p class="text-muted text-sm">Die erste Aufgabe wird mit dem nächsten Wirtschaftstick vergeben.</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-title">Tägliches Allianzgeschenk</div>
        <?php $g = $apGift['content']; ?>
        <p class="text-sm" style="color:var(--text-dim);">Stufe <b><?= $apGift['tier'] + 1 ?></b> von <?= count(AP::GIFT_TIERS) ?> (nach Relevanz der Allianz).</p>
        <ul class="ap-gift">
            <li><?= $g['tronic'] ?> Tronic</li>
            <li><?= $g['war_artifacts'] ?> Kriegsartefakt</li>
            <li><?= $apFmt($g['defense_xp']) ?> Turmerfahrung</li>
            <li><?= $g['artifacts'] ?> Allianzartefakt<?= $g['artifacts'] > 1 ? 'e' : '' ?> für die Allianz</li>
        </ul>
        <?php if ($apGift['available']): ?>
        <form method="post" action="<?= $apBase ?>/gift"><?= \DieEwigen\Core\Csrf::field() ?>
            <button class="btn btn-primary btn-sm" type="submit">🎁 Geschenk abholen</button>
        </form>
        <?php else: ?>
        <p class="text-sm" style="color:var(--green);">✓ Heute schon abgeholt – morgen gibt es das nächste.</p>
        <?php endif; ?>
        <?php $next = AP::GIFT_TIERS[$apGift['tier'] + 1] ?? null; if ($next !== null): ?>
        <p class="text-muted text-sm" style="margin-top:.5rem;">Nächste Stufe ab <?= $apFmt($next) ?> Relevanz.</p>
        <?php endif; ?>
    </div>
</div>

<?php elseif ($apPart === 'projects'): ?>
<?php $apStat(); ?>
<p class="text-muted text-sm" style="margin:.75rem 0 1rem;">
    Allianzartefakte gibt es für alle Allianzen regelmäßig (alle <?= (int)($serverCfg['alliance_artifact_interval_wt'] ?? 96) ?> WT),
    für erfüllte Allianzaufgaben und über das tägliche Allianzgeschenk. Tronic kommt aus der Allianzkasse.
    Bauen dürfen Leader und Co-Leader; jeder Ausbau bringt +10 Relevanz.
</p>
<div class="ap-grid">
<?php foreach (AP::PROJECTS as $key => $p):
    $lv = $apLevels[$key] ?? 0; $cost = AP::nextCost($key, $lv);
    $locked = $key !== 'base' && ($apLevels['base'] ?? 0) < 1;
    $afford = $cost && (int)$alliance['artifacts'] >= $cost['art'] && (int)$alliance['tronic_depot'] >= $cost['tronic']; ?>
    <div class="card ap-proj<?= $lv > 0 ? ' ap-built' : '' ?>">
        <div class="ap-proj-head"><span class="ap-ico"><?= $p['icon'] ?></span><b><?= htmlspecialchars($p['name']) ?></b>
            <span class="ap-lv">Stufe <?= $lv ?>/<?= $p['max'] ?></span></div>
        <p class="text-sm" style="color:var(--text-dim);"><?= htmlspecialchars($p['desc']) ?></p>
        <?php if ($key === 'feuroka' || $key === 'bloroka'): ?>
        <p class="text-sm">Wirkung: <b>+<?= $lv ?> %</b></p>
        <?php elseif ($key === 'diplomacy'): ?>
        <p class="text-sm">Wirkung: <b><?= min(100, 2 * $lv) ?> %</b> der Leitzentralen jedes Bündnispartners</p>
        <?php elseif ($key === 'converter'): ?>
        <p class="text-sm">Verlust: <b><?= $lv > 0 ? AP::converterLoss($lv) . ' %' : '–' ?></b></p>
        <?php endif; ?>
        <?php if ($cost): ?>
        <div class="ap-cost">Nächste Stufe: <b><?= $apFmt($cost['art']) ?></b> Artefakte · <b><?= $apFmt($cost['tronic']) ?></b> Tronic</div>
        <?php if ($canManage): ?>
        <form method="post" action="<?= $apBase ?>/build/<?= $key ?>"><?= \DieEwigen\Core\Csrf::field() ?>
            <button class="btn btn-sm <?= ($afford && !$locked) ? 'btn-primary' : 'btn-outline' ?>" type="submit" <?= ($afford && !$locked) ? '' : 'disabled' ?>>
                <?= $locked ? 'Erst Sektorraumbasis bauen' : ($lv ? 'Ausbauen' : 'Bauen') ?></button>
        </form>
        <?php endif; ?>
        <?php else: ?>
        <div class="ap-cost" style="color:var(--green);">✓ Höchststufe</div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>

<?php if (($apLevels['converter'] ?? 0) > 0): $loss = AP::converterLoss($apLevels['converter']); ?>
<div class="card" style="margin-top:1.25rem;" id="konverter">
    <div class="card-title">♻ Notfallrohstoffkonverter</div>
    <p class="text-sm" style="color:var(--text-dim);">Wertverhältnis Multiplex 1 : Dyharra 2 : Iradium 3 : Eternium 4, Verlust <b><?= $loss ?> %</b>.</p>
    <form method="post" action="<?= $apBase ?>/convert" class="ap-conv" data-loss="<?= $loss ?>"><?= \DieEwigen\Core\Csrf::field() ?>
        <span class="text-sm">Bezahle</span> <input type="number" name="pay" min="1" required inputmode="numeric" placeholder="Menge">
        <select name="src"><?php foreach (AP::RES_NAMES as $k => $n): ?><option value="<?= $k ?>"><?= $n ?> (<?= $apFmt($apRes[$k] ?? 0) ?>)</option><?php endforeach; ?></select>
        <span>→</span>
        <select name="tgt"><?php foreach (AP::RES_NAMES as $k => $n): ?><option value="<?= $k ?>" <?= $k === 'dyharra' ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select>
        <span class="ap-conv-out text-sm text-muted"></span>
        <button class="btn btn-primary btn-sm" type="submit">Umwandeln</button>
    </form>
</div>
<script>
(function () {
    var f = document.querySelector('.ap-conv'); if (!f) return;
    var v = {multiplex: 1, dyharra: 2, iradium: 3, eternium: 4}, loss = +f.dataset.loss;
    function upd() {
        var pay = +f.pay.value || 0, s = f.src.value, t = f.tgt.value, out = f.querySelector('.ap-conv-out');
        out.textContent = (s === t || !pay) ? '' : '= ' + Math.floor((pay - pay * loss / 100) * v[s] / v[t]).toLocaleString('de-DE');
    }
    f.addEventListener('input', upd); f.addEventListener('change', upd);
})();
</script>
<?php endif; ?>

<?php elseif ($apPart === 'treasury'): ?>
<?php $apStat(); $goal = (int)$alliance['tronic_goal']; ?>
<div class="alliance-2col" style="margin-top:1.25rem;">
    <div class="card">
        <div class="card-title">Einzahlen</div>
        <p class="text-sm" style="color:var(--text-dim);">Tronic in der Allianzkasse bezahlt die Allianzprojekte. Du hast <b><?= $apFmt($apRes['tronic'] ?? 0) ?></b> Tronic.</p>
        <form method="post" action="<?= $apBase ?>/deposit" class="ap-inline"><?= \DieEwigen\Core\Csrf::field() ?>
            <input type="number" name="amount" min="1" max="<?= (int)($apRes['tronic'] ?? 0) ?>" required inputmode="numeric" placeholder="Menge">
            <button class="btn btn-primary btn-sm" type="submit">Einzahlen</button>
        </form>
    </div>
    <div class="card">
        <div class="card-title">Zahlungsziel</div>
        <p class="text-sm" style="color:var(--text-dim);"><?= $goal > 0 ? 'Jedes Mitglied soll insgesamt <b>' . $apFmt($goal) . '</b> Tronic einzahlen.' : 'Kein Zahlungsziel festgelegt.' ?></p>
        <?php if ($canManage): ?>
        <form method="post" action="<?= $apBase ?>/goal" class="ap-inline"><?= \DieEwigen\Core\Csrf::field() ?>
            <input type="number" name="goal" min="0" value="<?= $goal ?>" inputmode="numeric">
            <button class="btn btn-outline btn-sm" type="submit">Speichern</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<div class="card" style="margin-top:1.25rem;">
    <div class="card-title">Einzahlungen der Mitglieder</div>
    <div class="table-wrap"><table class="ap-table">
        <thead><tr><th>Mitglied</th><th>Eingezahlt</th><?php if ($goal > 0): ?><th>Offen</th><?php endif; ?><?php if ($canManage && $goal > 0): ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($apTreasury as $m): $open = max(0, $goal - (int)$m['tronic_paid']); ?>
        <tr>
            <td><?= htmlspecialchars($m['player_name']) ?></td>
            <td><?= $apFmt($m['tronic_paid']) ?></td>
            <?php if ($goal > 0): ?><td style="color:<?= $open ? '#f87171' : 'var(--green)' ?>;"><?= $open ? $apFmt($open) : '✓' ?></td><?php endif; ?>
            <?php if ($canManage && $goal > 0): ?><td><?php if ($open && (int)$m['player_id'] !== (int)$player['id']): ?>
                <form method="post" action="<?= $apBase ?>/remind/<?= (int)$m['player_id'] ?>"><?= \DieEwigen\Core\Csrf::field() ?><button class="btn btn-ghost btn-sm" type="submit">Mahnen</button></form>
            <?php endif; ?></td><?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>

<?php elseif ($apPart === 'history'): ?>
<div class="card">
    <div class="card-title">Chronik</div>
    <?php if (!$apHistory): ?>
    <p class="text-muted text-sm">Noch keine Einträge.</p>
    <?php else: $kindIcon = ['project' => '🛰', 'job' => '🎯', 'member' => '♟', 'diplomacy' => '⚖']; ?>
    <ul class="ap-history">
        <?php foreach ($apHistory as $h): ?>
        <li><span class="ap-h-time"><?= date('d.m.Y H:i', strtotime($h['created_at'])) ?></span>
            <span><?= $kindIcon[$h['kind']] ?? '•' ?></span> <?= htmlspecialchars($h['text']) ?></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>
<?php endif; ?>
