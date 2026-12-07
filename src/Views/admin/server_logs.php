<?php
$pageTitle = 'Log – ' . $server['name'];
require ROOT . '/src/Views/partials/header.php';

use DieEwigen\Core\TickLog;

$h   = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$sid = (int)$server['id'];
$qs  = fn(array $over) => '?' . http_build_query(array_filter(array_merge($f, $over), fn($v) => $v !== '' && $v !== null));
$statusCls = ['ok' => 'tl-ok', 'warning' => 'tl-warn', 'error' => 'tl-err', 'skipped' => 'tl-skip'];
?>

<div class="container">
    <div class="admin-header">
        <div>
            <h1 class="page-title">Log – <?= $h($server['name']) ?></h1>
            <p class="page-subtitle" style="margin-bottom:0;">Cron-Läufe (WT, KT, NPC, Umzug) der letzten 30 Tage · WT alle <?= (int)($config['wt_interval'] ?? 60) ?> Min., KT alle <?= (int)($config['kt_interval'] ?? 3) ?> Min.</p>
        </div>
        <div style="display:flex; gap:0.5rem;">
            <a href="<?= url('/admin/server/' . $sid . '/logs' . $qs([])) ?>" class="btn btn-ghost btn-sm">↻ Aktualisieren</a>
            <a href="<?= url('/admin/server/' . $sid . '/edit') ?>" class="btn btn-outline btn-sm">Bearbeiten</a>
            <a href="<?= url('/admin') ?>" class="btn btn-ghost btn-sm">← Server</a>
        </div>
    </div>

    <!-- Letzte 24 h -->
    <div class="tl-stats">
        <?php foreach (['wt', 'kt', 'npc', 'cron'] as $t): $st = $stats[$t] ?? []; ?>
        <div class="card tl-stat">
            <div class="tl-stat-head"><?= $h(TickLog::TYPES[$t]) ?> <span class="text-muted">· 24 h</span></div>
            <div class="tl-stat-nums">
                <a href="<?= url('/admin/server/' . $sid . '/logs?type=' . $t . '&status=ok') ?>" class="tl-ok"><?= (int)($st['ok'] ?? 0) ?> ok</a>
                <a href="<?= url('/admin/server/' . $sid . '/logs?type=' . $t . '&status=warning') ?>" class="tl-warn"><?= (int)($st['warning'] ?? 0) ?> Warn.</a>
                <a href="<?= url('/admin/server/' . $sid . '/logs?type=' . $t . '&status=error') ?>" class="tl-err"><?= (int)($st['error'] ?? 0) ?> Fehler</a>
                <?php if (!empty($st['skipped'])): ?><a href="<?= url('/admin/server/' . $sid . '/logs?type=' . $t . '&status=skipped') ?>" class="tl-skip"><?= (int)$st['skipped'] ?> überspr.</a><?php endif; ?>
            </div>
            <div class="text-muted" style="font-size:0.72rem;">Zuletzt: <?= !empty($st['last']) ? $h(date('d.m. H:i:s', strtotime($st['last']))) : '–' ?></div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Lücken -->
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-title">Lücken in der Tick-Folge (24 h)</div>
        <?php if (!$gaps): ?>
            <p class="text-dim" style="font-size:0.82rem; margin:0;">Keine Lücken – alle WT und KT kamen im erwarteten Abstand.</p>
        <?php else: ?>
            <p class="form-hint" style="margin-bottom:0.5rem;">Abstand zwischen zwei Ticks größer als das 1,5-fache Intervall (aus <code>tick_log</code> des Servers).</p>
            <div class="table-wrap"><table class="tl-table">
                <thead><tr><th>Art</th><th>Letzter Tick davor</th><th>Nächster Tick</th><th class="num">Abstand</th><th class="num">fehlend ca.</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($gaps as $g): ?>
                    <tr>
                        <td><span class="tl-type"><?= $h(TickLog::TYPES[$g['type']]) ?></span></td>
                        <td><?= $h(date('d.m. H:i:s', strtotime($g['from']))) ?></td>
                        <td><?= $h(date('d.m. H:i:s', strtotime($g['to']))) ?> <span class="text-muted">(#<?= $g['tick'] ?>)</span></td>
                        <td class="num"><?= $g['minutes'] ?> Min.</td>
                        <td class="num tl-err"><?= $g['missed'] ?></td>
                        <td><a href="<?= url('/admin/server/' . $sid . '/logs?' . http_build_query(['from' => substr($g['from'], 0, 10), 'to' => substr($g['to'], 0, 10)])) ?>" class="btn btn-ghost btn-sm">Läufe ansehen</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </div>

    <!-- Filter -->
    <form method="GET" action="<?= url('/admin/server/' . $sid . '/logs') ?>" class="card tl-filter">
        <div class="form-group">
            <label>Art</label>
            <select name="type">
                <option value="">alle</option>
                <?php foreach (TickLog::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $f['type'] === $k ? 'selected' : '' ?>><?= $h($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Status</label>
            <select name="status">
                <option value="">alle</option>
                <option value="problems" <?= $f['status'] === 'problems' ? 'selected' : '' ?>>nur Probleme</option>
                <?php foreach (TickLog::STATUS as $k => $l): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= $h($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group"><label>Von</label><input type="date" name="from" value="<?= $h($f['from']) ?>"></div>
        <div class="form-group"><label>Bis</label><input type="date" name="to" value="<?= $h($f['to']) ?>"></div>
        <div class="form-group" style="flex:2; min-width:180px;"><label>Suche (Meldung/Ausgabe)</label><input type="text" name="q" value="<?= $h($f['q']) ?>" placeholder="z. B. FEHLER, Spieler #12"></div>
        <div class="form-group" style="align-self:flex-end; display:flex; gap:0.4rem;">
            <button type="submit" class="btn btn-primary btn-sm">Filtern</button>
            <a href="<?= url('/admin/server/' . $sid . '/logs') ?>" class="btn btn-ghost btn-sm">Zurücksetzen</a>
        </div>
    </form>

    <!-- Läufe -->
    <div class="card" style="padding:0; overflow:hidden;">
        <div class="tl-count"><?= number_format($total, 0, ',', '.') ?> Einträge<?= $pages > 1 ? ' · Seite ' . $page . ' / ' . $pages : '' ?></div>
        <div class="table-wrap">
        <table class="tl-table">
            <thead><tr><th>Zeit</th><th>Art</th><th>Status</th><th class="num">Tick</th><th class="num">Dauer</th><th>Meldung</th></tr></thead>
            <tbody>
            <?php foreach ($runs as $r): ?>
                <tr class="tl-row-<?= $h($r['status']) ?>">
                    <td style="white-space:nowrap;"><?= $h(date('d.m.Y H:i:s', strtotime($r['started_at']))) ?></td>
                    <td><span class="tl-type"><?= $h(TickLog::TYPES[$r['type']] ?? $r['type']) ?></span><?= (int)$r['server_id'] === 0 ? ' <span class="text-muted" title="gilt für alle Server">∗</span>' : '' ?></td>
                    <td><span class="tl-chip <?= $statusCls[$r['status']] ?? '' ?>"><?= $h(TickLog::STATUS[$r['status']] ?? $r['status']) ?></span></td>
                    <td class="num"><?= $r['tick_number'] !== null ? '#' . (int)$r['tick_number'] : '–' ?></td>
                    <td class="num"><?= $r['duration_ms'] !== null ? number_format((int)$r['duration_ms'], 0, ',', '.') . ' ms' : '–' ?></td>
                    <td class="tl-msg">
                        <?php if ($r['output'] !== null && $r['output'] !== ''): ?>
                            <details>
                                <summary><?= $h($r['message'] ?? 'Ausgabe') ?></summary>
                                <pre class="tl-out"><?= $h($r['output']) ?></pre>
                            </details>
                        <?php else: ?>
                            <?= $h($r['message'] ?? '') ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$runs): ?>
                <tr><td colspan="6" class="text-muted" style="text-align:center; padding:1rem;">Keine Einträge<?= array_filter($f) ? ' für diesen Filter' : ' – das Protokoll füllt sich mit den nächsten Cron-Läufen' ?>.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
        <?php if ($pages > 1): ?>
        <div class="tl-pager">
            <?php if ($page > 1): ?><a href="<?= url('/admin/server/' . $sid . '/logs' . $qs(['page' => $page - 1])) ?>" class="btn btn-ghost btn-sm">← Neuer</a><?php endif; ?>
            <span class="text-muted">Seite <?= $page ?> / <?= $pages ?></span>
            <?php if ($page < $pages): ?><a href="<?= url('/admin/server/' . $sid . '/logs' . $qs(['page' => $page + 1])) ?>" class="btn btn-ghost btn-sm">Älter →</a><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
