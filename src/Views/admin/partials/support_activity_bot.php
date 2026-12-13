<?php
/**
 * Support → Spieler: Onlinezeiten (wie die Statistikseite des Spielers) und Botschutz-Analyse.
 * Erwartet: $activity (PlayerStats::activity), $botCfg (BotGuard::cfg), $botMetrics (BotGuard::metrics),
 *           $botChecks (BotGuard::checks), $longDays (BotGuard::longDays), $server, $auth.
 */
use DieEwigen\Core\BotGuard;
use DieEwigen\Core\PlayerStats;

$h       = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$weekday = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
$dayLabel = fn(int $i, string $d) => $i === 0 ? 'heute' : $weekday[(int)date('w', strtotime($d))] . ' ' . date('d.m.', strtotime($d));

// ── Onlinezeiten ────────────────────────────────────────────────────────────
$activeHours = 0;
foreach ($activity as $day) foreach ($day['hours'] as $lvl) if ((int)$lvl >= 2) $activeHours++;

// ── Botschutz: Kennwerte ────────────────────────────────────────────────────
$rateLimit = (int)$botCfg['rate'];
$cvLimit   = BotGuard::RHYTHM_CV;
// Auffällig = nahe an einer Auslöseschwelle (Spitze ≥ 50 % der Grenze, Takt-Streuung < 2× Grenze)
$warnPm = $rateLimit > 0 ? max(1, (int)ceil($rateLimit * 0.5)) : PHP_INT_MAX;
$warnCv = $cvLimit * 2;

$sumReq = 0; $peak = null; $evenest = null; $maxReq = 1; $flagged = [];
foreach ($botMetrics as $i => $day) {
    foreach ($day['hours'] as $hh => $m) {
        $sumReq += $m['n'];
        $maxReq  = max($maxReq, $m['n']);
        if ($peak === null || $m['pm'] > $peak['pm']) $peak = $m + ['day' => $day['day'], 'h' => $hh];
        if ($m['cv'] !== null && ($evenest === null || $m['cv'] < $evenest['cv'])) $evenest = $m + ['day' => $day['day'], 'h' => $hh];
        $why = [];
        if ($m['pm'] >= $warnPm) $why[] = $m['pm'] . ' Aufrufe/min';
        if ($m['cv'] !== null && $m['cv'] < $warnCv) $why[] = sprintf('Takt %.1f s ± %.1f %%', $m['iv'], $m['cv'] * 100);
        if ($why) $flagged[] = ['day' => $day['day'], 'h' => $hh, 'm' => $m, 'why' => $why];
    }
}
$openCheck = null; $failSum = 0; $recentChecks = 0;
foreach ($botChecks as $bc) {
    if ($bc['solved_at'] === null && $openCheck === null) $openCheck = $bc;
    $failSum += (int)$bc['failures'];
    if (strtotime($bc['created_at']) >= time() - 30 * 86400) $recentChecks++;
}
$suspect = $openCheck || $flagged || count($longDays) >= (int)$botCfg['days'];
$cellTitle = function (string $d, int $hh, ?array $m) use ($h): string {
    $t = date('d.m.', strtotime($d)) . ' ' . sprintf('%02d', $hh) . ' Uhr: ';
    if (!$m) return $h($t . 'keine Aufrufe');
    $t .= $m['n'] . ' Aufrufe, Spitze ' . $m['pm'] . '/min';
    if ($m['cv'] !== null) $t .= sprintf(', gleichmäßigster Takt %.1f s ± %.1f %%', $m['iv'], $m['cv'] * 100);
    return $h($t);
};
?>

<!-- Onlinezeiten -->
<details class="card sp-sec">
    <summary><span class="card-title">Onlinezeiten</span><span class="sp-count" title="Aktive Stunden in den letzten <?= PlayerStats::ACTIVITY_DAYS ?> Tagen"><?= $activeHours ?> h aktiv</span></summary>
    <div class="sp-body">
        <p class="text-dim text-sm" style="margin:0 0 .75rem;">Letzte <?= PlayerStats::ACTIVITY_DAYS ?> Tage je Stunde, wie die Statistikseite des Spielers.</p>
        <div class="table-wrap">
        <div class="st-activity" role="table" aria-label="Onlinezeiten je Tag und Stunde">
            <span></span>
            <?php for ($hh = 0; $hh < 24; $hh++): ?><span class="st-hour"><?= $hh % 3 === 0 ? sprintf('%02d', $hh) : '' ?></span><?php endfor; ?>
            <?php foreach ($activity as $i => $day): $ts = strtotime($day['day']); ?>
                <span class="st-day"><?= $h($dayLabel($i, $day['day'])) ?></span>
                <?php foreach ($day['hours'] as $hh => $lvl): ?>
                    <?php if ($lvl === null): ?>
                        <span class="st-cell st-future" title="<?= $h(date('d.m.', $ts) . ' ' . sprintf('%02d', $hh) . ' Uhr: noch nicht vergangen') ?>"></span>
                    <?php else: ?>
                        <span class="st-cell st-lvl<?= (int)$lvl ?>" title="<?= $h(date('d.m.', $ts) . ' ' . sprintf('%02d', $hh) . ' Uhr: ' . PlayerStats::LEVELS[(int)$lvl]) ?>"></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
        </div>
        <div class="st-legend">
            <?php foreach (PlayerStats::LEVELS as $lvl => $label): ?>
                <span><i class="st-cell st-lvl<?= $lvl ?>"></i><?= $h($label) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
</details>

<!-- Botschutz-Analyse -->
<details class="card sp-sec">
    <summary>
        <span class="card-title">Botschutz-Analyse</span>
        <?php if ($openCheck): ?><span class="badge badge-closed">Prüfung offen</span>
        <?php elseif ($suspect): ?><span class="badge badge-maint">auffällig</span>
        <?php else: ?><span class="sp-count">unauffällig</span><?php endif; ?>
    </summary>
    <div class="sp-body">
        <?php if (!$botCfg['enabled']): ?>
            <div class="alert alert-error" style="margin-bottom:.75rem;">Der Botschutz ist auf diesem Server ausgeschaltet – es werden keine Messwerte erfasst und keine Prüfungen ausgelöst.</div>
        <?php endif; ?>

        <div class="sp-kpis">
            <div class="sp-kpi<?= $openCheck ? ' sp-bad' : '' ?>">
                <span class="sp-kpi-lbl">Status</span>
                <span class="sp-kpi-val"><?php
                    if ($openCheck && !empty($openCheck['locked_until']) && strtotime($openCheck['locked_until']) > time()) echo 'gesperrt bis ' . date('d.m. H:i', strtotime($openCheck['locked_until']));
                    elseif ($openCheck) echo 'Captcha offen';
                    else echo 'frei';
                ?></span>
                <span class="sp-kpi-sub"><?= $recentChecks ?> Prüfungen in 30 Tagen · <?= $failSum ?> Fehlversuche</span>
            </div>
            <div class="sp-kpi<?= $peak && $rateLimit > 0 && $peak['pm'] >= $warnPm ? ' sp-warn' : '' ?>">
                <span class="sp-kpi-lbl">Spitze Aufrufe/min</span>
                <span class="sp-kpi-val"><?= $peak ? (int)$peak['pm'] : '–' ?></span>
                <span class="sp-kpi-sub">Prüfung ab <?= $rateLimit > 0 ? '> ' . $rateLimit : '(aus)' ?><?= $peak ? ' · ' . date('d.m.', strtotime($peak['day'])) . ' ' . sprintf('%02d', $peak['h']) . ' Uhr' : '' ?></span>
            </div>
            <div class="sp-kpi<?= $evenest && $evenest['cv'] < $warnCv ? ' sp-warn' : '' ?>">
                <span class="sp-kpi-lbl">Gleichmäßigster Takt</span>
                <span class="sp-kpi-val"><?= $evenest ? sprintf('± %.1f %%', $evenest['cv'] * 100) : '–' ?></span>
                <span class="sp-kpi-sub"><?= $evenest ? sprintf('Abstand ≈ %.1f s · ', $evenest['iv']) : '' ?>Prüfung unter ± <?= $cvLimit * 100 ?> %<?= $botCfg['rhythm'] ? '' : ' (aus)' ?></span>
            </div>
            <div class="sp-kpi<?= count($longDays) >= (int)$botCfg['days'] ? ' sp-warn' : '' ?>">
                <span class="sp-kpi-lbl">Lange Tage (7 Tage)</span>
                <span class="sp-kpi-val"><?= count($longDays) ?></span>
                <span class="sp-kpi-sub">Tage mit ≥ <?= (int)$botCfg['hours'] ?> aktiven Stunden · Prüfung ab <?= (int)$botCfg['days'] ?><?= $longDays ? ' · max. ' . max($longDays) . ' h' : '' ?></span>
            </div>
            <div class="sp-kpi">
                <span class="sp-kpi-lbl">Seitenaufrufe (7 Tage)</span>
                <span class="sp-kpi-val"><?= number_format($sumReq, 0, ',', '.') ?></span>
                <span class="sp-kpi-sub">ohne Chat-Abfragen</span>
            </div>
        </div>

        <div class="sp-subtitle">Seitenaufrufe je Stunde</div>
        <div class="table-wrap">
        <div class="st-activity" role="table" aria-label="Seitenaufrufe je Tag und Stunde">
            <span></span>
            <?php for ($hh = 0; $hh < 24; $hh++): ?><span class="st-hour"><?= $hh % 3 === 0 ? sprintf('%02d', $hh) : '' ?></span><?php endfor; ?>
            <?php foreach ($botMetrics as $i => $day): ?>
                <span class="st-day"><?= $h($dayLabel($i, $day['day'])) ?></span>
                <?php for ($hh = 0; $hh < 24; $hh++):
                    $m = $day['hours'][$hh] ?? null;
                    $a = $m ? 0.15 + 0.85 * min(1, $m['n'] / $maxReq) : 0;
                    $hot = $m && ($m['pm'] >= $warnPm || ($m['cv'] !== null && $m['cv'] < $warnCv)); ?>
                    <span class="st-cell sp-req<?= $hot ? ' sp-hot' : '' ?>" style="<?= $m ? 'background:rgba(var(--accent-rgb),' . round($a, 2) . ');' : '' ?>" title="<?= $cellTitle($day['day'], $hh, $m) ?>"></span>
                <?php endfor; ?>
            <?php endforeach; ?>
        </div>
        </div>
        <div class="st-legend">
            <span><i class="st-cell" style="background:rgba(var(--accent-rgb),.15);"></i>wenige</span>
            <span><i class="st-cell" style="background:var(--accent);"></i>viele (max. <?= number_format($maxReq, 0, ',', '.') ?>/h)</span>
            <span><i class="st-cell sp-hot" style="background:rgba(var(--accent-rgb),.4);"></i>nahe an einer Prüfschwelle</span>
        </div>
        <?php if (!$sumReq): ?>
            <p class="text-dim text-sm" style="margin:.5rem 0 0;">Noch keine Messwerte – sie werden seit Version 2026.12.21 je Stunde erfasst.</p>
        <?php endif; ?>

        <?php if ($flagged): ?>
        <div class="sp-subtitle">Auffällige Stunden</div>
        <div class="table-wrap">
        <table>
            <thead><tr><th>Stunde</th><th class="num">Aufrufe</th><th class="num">Spitze/min</th><th>Auffällig, weil</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($flagged, 0, 30) as $f): ?>
                <tr>
                    <td style="white-space:nowrap;"><?= date('d.m.Y', strtotime($f['day'])) ?> <?= sprintf('%02d', $f['h']) ?> Uhr</td>
                    <td class="num"><?= (int)$f['m']['n'] ?></td>
                    <td class="num"><?= (int)$f['m']['pm'] ?></td>
                    <td style="font-size:.8rem;"><?= $h(implode(' · ', $f['why'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>

        <div class="sp-subtitle">Prüfungen (Captcha)</div>
        <?php if (!$botChecks): ?>
            <p class="text-dim text-sm" style="margin:0;">Bisher keine Prüfung ausgelöst.</p>
        <?php else: ?>
        <div class="table-wrap">
        <table>
            <thead><tr><th>Ausgelöst</th><th>Grund</th><th>Detail</th><th class="num">Fehlversuche</th><th>Ergebnis</th></tr></thead>
            <tbody>
            <?php foreach ($botChecks as $bc): ?>
                <tr>
                    <td style="white-space:nowrap; font-size:.8rem;"><?= date('d.m.Y H:i', strtotime($bc['created_at'])) ?></td>
                    <td style="font-size:.8rem;"><?= $h(BotGuard::REASONS[$bc['reason']] ?? $bc['reason']) ?></td>
                    <td style="font-size:.78rem; color:var(--text-dim);"><?= $h($bc['detail'] ?? '') ?></td>
                    <td class="num"><?= (int)$bc['failures'] ?></td>
                    <td style="font-size:.8rem; white-space:nowrap;">
                        <?php if ($bc['solved_at']): ?>
                            <span class="text-green">gelöst <?= date('d.m. H:i', strtotime($bc['solved_at'])) ?></span>
                            <?php $dur = strtotime($bc['solved_at']) - strtotime($bc['created_at']); ?>
                            <span class="text-dim">(nach <?= $dur < 120 ? $dur . ' s' : round($dur / 60) . ' min' ?>)</span>
                        <?php elseif (!empty($bc['locked_until']) && strtotime($bc['locked_until']) > time()): ?>
                            <span class="text-red">gesperrt bis <?= date('d.m. H:i', strtotime($bc['locked_until'])) ?></span>
                        <?php else: ?>
                            <span class="text-gold">offen</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>

        <p class="text-dim text-sm" style="margin:.9rem 0 0;">
            So prüft der Botschutz: mehr als <?= $rateLimit ?: '–' ?> Aufrufe in 60 s · 25 Aufrufe in fast gleichem Abstand (Streuung &lt; <?= $cvLimit * 100 ?> %, 2–300 s) ·
            an ≥ <?= (int)$botCfg['days'] ?> der letzten 7 Tage ≥ <?= (int)$botCfg['hours'] ?> aktive Stunden<?= $botCfg['interval'] ? ' · zusätzlich alle ' . (int)$botCfg['interval'] . ' min' : '' ?>.
            Ein Mensch klickt unregelmäßig – sehr gleichmäßige Abstände über viele Aufrufe sind das stärkste Zeichen für ein Skript.
            <?php if ($auth->isServerAdmin((int)$server['id'])): ?>
                <a class="sp-link" href="<?= url('/admin/server/' . (int)$server['id'] . '/bots') ?>">Alle auffälligen Spieler · Prüfung auslösen →</a>
            <?php endif; ?>
        </p>
    </div>
</details>
