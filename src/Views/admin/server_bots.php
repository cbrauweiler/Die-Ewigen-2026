<?php
$pageTitle = 'Botschutz – ' . $server['name'];
require ROOT . '/src/Views/partials/header.php';

use DieEwigen\Core\BotGuard;

$h   = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$sid = (int)$server['id'];
$dt  = fn(?string $v) => $v ? date('d.m. H:i', strtotime($v)) : '—';
?>

<div class="container">
    <div class="admin-header">
        <div>
            <h1 class="page-title">Botschutz – <?= $h($server['name']) ?></h1>
            <p class="page-subtitle" style="margin-bottom:0;">
                Auffällige Spieler: Prüfungen der letzten <?= (int)$days ?> Tage und lange Onlinezeiten der letzten 7 Tage
                (≥ <?= (int)($botCfg['hours'] ?: 20) ?> aktive Stunden je Tag) ·
                Botschutz <strong><?= $botCfg['enabled'] ? 'an' : 'aus' ?></strong>
            </p>
        </div>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
            <?php foreach ([7, 14, 30] as $d): ?>
            <a href="<?= url('/admin/server/' . $sid . '/bots?days=' . $d) ?>" class="btn btn-<?= $d === $days ? 'outline' : 'ghost' ?> btn-sm"><?= $d ?> Tage</a>
            <?php endforeach; ?>
            <a href="<?= url('/admin/server/' . $sid . '/edit') ?>" class="btn btn-outline btn-sm">Einstellungen</a>
            <a href="<?= url('/admin') ?>" class="btn btn-ghost btn-sm">← Server</a>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-success"><?= $h($flash) ?></div><?php endif; ?>

    <div class="card">
        <?php if (!$rows): ?>
            <p class="text-dim" style="margin:0;">Keine auffälligen Spieler in diesem Zeitraum.</p>
        <?php else: ?>
        <div class="table-wrap">
        <table class="tl-table bot-table">
            <thead>
                <tr>
                    <th>Spieler</th>
                    <th>Status</th>
                    <th class="num">Prüfungen</th>
                    <th>Gründe</th>
                    <th class="num">Fehlversuche</th>
                    <th>Lange Tage (7 T.)</th>
                    <th class="num">Max. Std./Tag</th>
                    <th>Letzte</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r):
                $locked = $r['locked_until'] && strtotime((string)$r['locked_until']) > time(); ?>
                <tr>
                    <td>
                        <a href="<?= url('/admin/server/' . $sid . '/player/' . (int)$r['id']) ?>"><?= $h($r['name']) ?></a>
                        <span class="text-muted" style="font-size:.75rem;"><?= $h($r['coord']) ?></span>
                    </td>
                    <td>
                        <?php if ($locked): ?><span class="badge badge-closed">gesperrt bis <?= $h(date('H:i', strtotime((string)$r['locked_until']))) ?></span>
                        <?php elseif ($r['open']): ?><span class="badge badge-maint">offen</span>
                        <?php elseif ($r['checks']): ?><span class="badge badge-active">gelöst</span>
                        <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                    </td>
                    <td class="num"><?= (int)$r['checks'] ?><?= $r['checks'] ? ' <span class="text-muted">(' . (int)$r['solved'] . ' gelöst)</span>' : '' ?></td>
                    <td style="font-size:.78rem;">
                        <?php foreach ($r['reasons'] as $k => $n): ?>
                            <div title="<?= $h(implode(' · ', $r['details'])) ?>"><?= $h(BotGuard::REASONS[$k] ?? $k) ?><?= $n > 1 ? ' ×' . (int)$n : '' ?></div>
                        <?php endforeach; ?>
                    </td>
                    <td class="num"><?= (int)$r['failures'] ?></td>
                    <td style="font-size:.78rem;">
                        <?php if ($r['long_days']): ksort($r['long_days']);
                            foreach ($r['long_days'] as $day => $hrs): ?><span class="bot-day"><?= $h(date('d.m.', strtotime($day))) ?> <?= (int)$hrs ?> h</span> <?php endforeach;
                        else: ?><span class="text-muted">—</span><?php endif; ?>
                    </td>
                    <td class="num"><?= (int)$r['max_hours'] ?></td>
                    <td style="white-space:nowrap;"><?= $h($dt($r['last'])) ?></td>
                    <td style="white-space:nowrap;">
                        <form method="post" action="<?= url('/admin/server/' . $sid . '/bots') ?>" style="display:inline;">
                            <?= \DieEwigen\Core\Csrf::field() ?>
                            <input type="hidden" name="player_id" value="<?= (int)$r['id'] ?>">
                            <?php if ($r['open']): ?>
                                <button type="submit" name="do" value="dismiss" class="btn btn-ghost btn-sm">Aufheben</button>
                            <?php else: ?>
                                <button type="submit" name="do" value="challenge" class="btn btn-outline btn-sm" title="Captcha beim nächsten Seitenaufruf">Prüfen</button>
                            <?php endif; ?>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <p class="form-hint" style="margin-top:.75rem;">
        Hinweise, keine Beweise: lange Onlinezeiten können auch geteilte Accounts oder sehr aktive Spieler sein.
        Häufige Fehlversuche, Takt-Treffer und offene Prüfungen, die nie gelöst werden, sind stärkere Zeichen.
    </p>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
