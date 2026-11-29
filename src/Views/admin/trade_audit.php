<?php
$pageTitle = 'Handel-Audit – ' . htmlspecialchars($server['name']);
require ROOT . '/src/Views/partials/header.php';

$eventLabels = [
    'created'      => ['Erstellt',     'var(--accent)'],
    'accepted'     => ['Angenommen',   'var(--neon-green)'],
    'cancelled'    => ['Storniert',    'var(--gold)'],
    'expired'      => ['Abgelaufen',   'var(--text-muted)'],
    'tax_paid'     => ['Steuer',       '#4a9eff'],
    'penalty_paid' => ['Strafgebühr',  'var(--red)'],
];

function fmtItems(?string $type, ?string $json): string {
    if (!$type || !$json) return '—';
    $data = json_decode($json, true) ?: [];
    $parts = [];
    foreach ($data as $k => $v) {
        if ((float)$v <= 0) continue;
        $parts[] = number_format((int)$v, 0, ',', '.') . ' ' . $k;
    }
    return implode(', ', $parts) ?: '—';
}
function fmtJsonData(?string $json): string {
    if (!$json) return '';
    $data = json_decode($json, true);
    if (!$data) return htmlspecialchars((string)$json);
    return '<code style="font-size:0.7rem; color:var(--text-muted);">'
         . htmlspecialchars(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
         . '</code>';
}
?>

<div class="container">

    <div class="admin-header">
        <div>
            <h1 class="page-title">Handel-Audit – <?= htmlspecialchars($server['name']) ?></h1>
            <p class="page-subtitle" style="margin-bottom:0;"><?= count($logs) ?> Einträge (max. 500)</p>
        </div>
        <div style="display:flex; gap:0.75rem;">
            <a href="<?= url('/admin/server/'.$server['id'].'/players') ?>" class="btn btn-outline btn-sm">← Spieler</a>
            <a href="<?= url('/admin/server/'.$server['id'].'/edit') ?>" class="btn btn-ghost btn-sm">Server-Einstellungen</a>
        </div>
    </div>

    <?php if ($error):   ?><div class="alert alert-error"><?=   htmlspecialchars($error)   ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <form method="get" style="margin-bottom:1rem; display:flex; gap:0.5rem; flex-wrap:wrap;">
        <select name="pid" style="padding:0.45rem 0.7rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem; min-width:200px;">
            <option value="0">— alle Spieler —</option>
            <?php foreach ($playerOpts as $po): ?>
            <option value="<?= (int)$po['id'] ?>" <?= $filterPid === (int)$po['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($po['player_name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <select name="event" style="padding:0.45rem 0.7rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem;">
            <option value="">— alle Events —</option>
            <?php foreach ($eventLabels as $k => [$l, $_]): ?>
            <option value="<?= $k ?>" <?= $filterEvt === $k ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-outline btn-sm">Filtern</button>
        <?php if ($filterPid > 0 || $filterEvt): ?>
        <a href="?" class="btn btn-ghost btn-sm">✕</a>
        <?php endif; ?>
    </form>

    <div class="card" style="padding:0; overflow:hidden;">
        <div class="table-wrap">
        <table style="font-size:0.82rem;">
            <thead>
                <tr>
                    <th style="white-space:nowrap;">Zeit</th>
                    <th>Event</th>
                    <th>Anbieter</th>
                    <th>Käufer</th>
                    <th>Anbot</th>
                    <th>Forderung</th>
                    <th style="text-align:right;">Wert</th>
                    <th>Daten</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($logs)): ?>
            <tr><td colspan="8" style="text-align:center; padding:2rem; color:var(--text-muted);">Keine Einträge.</td></tr>
            <?php else: foreach ($logs as $l):
                $evt = $eventLabels[$l['event']] ?? [$l['event'], 'var(--text)'];
            ?>
            <tr>
                <td style="white-space:nowrap; font-size:0.72rem; color:var(--text-muted);"><?= htmlspecialchars($l['created_at']) ?></td>
                <td><span style="color:<?= $evt[1] ?>; font-weight:600;"><?= $evt[0] ?></span></td>
                <td><?= htmlspecialchars($l['seller_name'] ?? '—') ?>
                    <?php if (!empty($l['restricted_race'])): ?>
                    <span style="color:var(--text-muted); font-size:0.7rem;">(<?= htmlspecialchars($l['restricted_race']) ?>)</span>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($l['buyer_name'] ?? '—') ?></td>
                <td><span style="font-size:0.78rem;">
                    <?= htmlspecialchars($l['offer_type'] ?? '?') ?>:
                    <?= fmtItems($l['offer_type'], $l['offer_data']) ?>
                </span></td>
                <td><span style="font-size:0.78rem;">
                    <?= htmlspecialchars($l['want_type'] ?? '?') ?>:
                    <?= fmtItems($l['want_type'], $l['want_data']) ?>
                </span></td>
                <td style="text-align:right; color:var(--gold);"><?= number_format((int)($l['offer_value'] ?? 0), 0, ',', '.') ?></td>
                <td style="max-width:280px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                    <?= fmtJsonData($l['data_json']) ?>
                </td>
            </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
        </div>
    </div>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
