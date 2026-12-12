<?php
$pageTitle = 'Vorlage: ' . $tpl['name'];
require ROOT . '/src/Views/partials/header.php';

use DieEwigen\Core\Csrf;
use DieEwigen\Core\UnitTemplates;
use DieEwigen\Models\Techtree;

$__ro    = (bool)$tpl['builtin'];
$__races = UnitTemplates::RACES;
// Vergleich mit „Standard“: abweichende Werte hervorheben
$__std   = UnitTemplates::get(\DieEwigen\Core\Database::portal(),
            (int)\DieEwigen\Core\Database::portal()->fetchValue("SELECT id FROM unit_templates WHERE builtin = 'standard'"));
$__isStd = $tpl['builtin'] === 'standard';
$__fmt   = fn($v) => rtrim(rtrim(number_format((float)$v, 2, ',', '.'), '0'), ',');
$__val   = function (array $vals, string $race, string $f) {
    return $vals['race_stats'][$race][$f] ?? $vals['stats'][$f] ?? 0;
};
$__pts   = function (array $vals, string $race): int {
    $c = array_merge($vals['base_cost'] ?? [], $vals['race_costs'][$race] ?? []);
    return Techtree::calcScore($c);
};
$__cell  = function (array $vals, ?array $std, string $race) use ($__val, $__pts, $__fmt, $__isStd): string {
    $out = [];
    foreach (['hp' => 'HP', 'attack' => 'A', 'emp' => 'EMP'] as $f => $l) {
        $v = (float)$__val($vals, $race, $f);
        if ($f === 'emp' && $v <= 0) continue;
        $s = $std ? (float)$__val($std, $race, $f) : $v;
        $diff = !$__isStd && $std && abs($v - $s) > 1e-9;
        $out[] = '<span' . ($diff ? ' style="color:var(--gold); font-weight:700;" title="Standard: ' . $__fmt($s) . '"' : '') . '>'
               . $l . ' ' . $__fmt($v) . '</span>';
    }
    $p  = $__pts($vals, $race);
    $ps = $std ? $__pts($std, $race) : $p;
    $out[] = '<span class="text-muted"' . (!$__isStd && $std && $p !== $ps ? ' style="color:var(--gold);" title="Standard: ' . $ps . '"' : '') . '>' . number_format($p, 0, ',', '.') . ' P</span>';
    return implode(' · ', $out);
};
?>

<div class="container">
    <div style="margin-bottom:1.25rem;">
        <a href="<?= url('/admin/units') ?>" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">← Schiffe &amp; Verteidigung</a>
        <div class="admin-header" style="margin-bottom:0;">
            <div>
                <h1 class="page-title"><?= htmlspecialchars($tpl['name']) ?>
                    <?= $__ro ? '<span class="badge badge-closed" style="vertical-align:middle;">🔒 Vordefiniert</span>' : '<span class="badge badge-active" style="vertical-align:middle;">Eigene</span>' ?></h1>
                <p class="page-subtitle" style="margin-bottom:0;">Genutzt von: <?= $usedBy ? htmlspecialchars(implode(', ', $usedBy)) : 'keinem Server' ?></p>
            </div>
            <form method="POST" action="<?= url('/admin/units/template/copy') ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="source" value="<?= (int)$tpl['id'] ?>">
                <button type="submit" class="btn btn-outline btn-sm">Als eigene Vorlage kopieren</button>
            </form>
        </div>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if ($__ro): ?>
    <div class="alert alert-info">Vordefinierte Vorlagen sind schreibgeschützt. Für Änderungen „Als eigene Vorlage kopieren“ und die Kopie bearbeiten.</div>
    <?php endif; ?>

    <form method="POST" action="<?= url('/admin/units/template/' . (int)$tpl['id'] . '/meta') ?>" class="card" style="margin-bottom:1.25rem;">
        <?= Csrf::field() ?>
        <div class="card-title">Vorlage</div>
        <fieldset <?= $__ro ? 'disabled' : '' ?> style="border:0; padding:0; margin:0;">
        <div class="form-grid">
            <div class="form-group">
                <label>Name</label>
                <input type="text" name="name" value="<?= htmlspecialchars($tpl['name']) ?>" maxlength="100" required>
            </div>
            <div class="form-group" style="grid-column:span 2;">
                <label>Beschreibung</label>
                <textarea name="description" rows="2" style="resize:vertical;"><?= htmlspecialchars((string)$tpl['description']) ?></textarea>
            </div>
        </div>
        <div class="card-title" style="margin-top:0.75rem; font-size:0.85rem;">Rasseneigenschaften</div>
        <?php foreach (UnitTemplates::RACE_TRAITS as $tk => [$tl, $th, $tmax]): ?>
        <div style="display:grid; grid-template-columns:repeat(<?= count($__races) ?>, 1fr); gap:0.75rem;">
            <?php foreach ($__races as $rk => $rl): ?>
            <div class="form-group" style="margin:0;">
                <label style="font-size:0.75rem;"><?= $rl ?> – <?= htmlspecialchars($tl) ?></label>
                <input type="number" name="trait[<?= $rk ?>][<?= $tk ?>]" min="0" max="<?= (int)$tmax ?>" step="any"
                       value="<?= htmlspecialchars((string)($tpl['data']['races'][$rk][$tk] ?? 0)) ?>">
            </div>
            <?php endforeach; ?>
        </div>
        <span class="form-hint"><?= htmlspecialchars($th) ?></span>
        <?php endforeach; ?>
        <?php if (!$__ro): ?><div style="text-align:right; margin-top:0.75rem;"><button type="submit" class="btn btn-primary">Speichern</button></div><?php endif; ?>
        </fieldset>
    </form>

    <div class="card" style="padding:0; overflow:hidden;">
        <div class="card-title" style="padding:1rem 1.25rem 0;">Einheiten</div>
        <?php if (!$__isStd): ?><p class="text-muted" style="font-size:0.75rem; padding:0 1.25rem;">Gold = weicht von „Standard“ ab (Mauszeiger zeigt den Standardwert).</p><?php endif; ?>
        <div class="table-wrap">
        <table style="font-size:0.78rem;">
            <thead><tr><th>Einheit</th><?php foreach ($__races as $rl): ?><th><?= $rl ?></th><?php endforeach; ?><th></th></tr></thead>
            <tbody>
            <?php foreach ($units as $u):
                $vals = UnitTemplates::unitValues(\DieEwigen\Core\Database::portal(), $tpl, $u);
                $std  = $__std ? UnitTemplates::unitValues(\DieEwigen\Core\Database::portal(), $__std, $u) : null; ?>
            <tr style="<?= !$u['active'] ? 'opacity:0.5;' : '' ?>">
                <td style="font-weight:600; white-space:nowrap;"><?= htmlspecialchars($u['general_name']) ?>
                    <?= $u['category'] === 'defenses' ? '<span class="text-muted" style="font-weight:400;">· Turm</span>' : '' ?>
                    <?= !$u['active'] ? '<span class="text-muted" style="font-weight:400;">· inaktiv</span>' : '' ?></td>
                <?php foreach ($__races as $rk => $rl): ?><td style="white-space:nowrap;"><?= $__cell($vals, $std, $rk) ?></td><?php endforeach; ?>
                <td style="text-align:right;"><a href="<?= url('/admin/units/template/' . (int)$tpl['id'] . '/unit/' . rawurlencode($u['key'])) ?>" class="btn btn-outline btn-sm"><?= $__ro ? 'Ansehen' : 'Bearbeiten' ?></a></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
