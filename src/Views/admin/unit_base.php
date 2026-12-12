<?php
$pageTitle = 'Grunddaten: ' . $item['general_name'];
require ROOT . '/src/Views/partials/header.php';

use DieEwigen\Core\Csrf;
use DieEwigen\Core\UnitTemplates;

$raceNames = json_decode((string)($item['race_names'] ?? ''), true) ?: [];
$requires  = json_decode((string)($item['requires'] ?? ''), true) ?: [];
$keysByType = ['building' => [], 'research' => []];
foreach ($allKeys as $k) {
    $t = $k['category'] === 'buildings' ? 'building' : ($k['category'] === 'research' ? 'research' : null);
    if ($t) $keysByType[$t][] = ['key' => $k['key'], 'name' => $k['general_name']];
}
$reqRow = function (string $type, string $sel) use ($keysByType): string {
    $h = '<div class="req-row" style="display:flex; gap:0.75rem; align-items:center; margin-bottom:0.5rem;">'
       . '<select name="req_type[]" style="width:120px;">'
       . '<option value="building"' . ($type === 'building' ? ' selected' : '') . '>Gebäude</option>'
       . '<option value="research"' . ($type === 'research' ? ' selected' : '') . '>Forschung</option></select>'
       . '<select name="req_key[]" style="flex:1;"><option value="">– wählen –</option>';
    foreach ($keysByType[$type] ?? [] as $k) {
        $h .= '<option value="' . htmlspecialchars($k['key']) . '"' . ($k['key'] === $sel ? ' selected' : '') . '>'
            . htmlspecialchars($k['name'] . ' (' . $k['key'] . ')') . '</option>';
    }
    return $h . '</select><button type="button" class="btn btn-ghost btn-sm" style="color:var(--red);" onclick="this.closest(\'.req-row\').remove()">✕</button></div>';
};
?>

<div class="container">
    <div style="margin-bottom:1.5rem;">
        <a href="<?= url('/admin/units#einheiten') ?>" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">← Schiffe &amp; Verteidigung</a>
        <h1 class="page-title">Grunddaten: <?= htmlspecialchars($item['general_name']) ?>
            <code style="font-size:0.8rem; color:var(--accent);"><?= htmlspecialchars($item['key']) ?></code></h1>
        <p class="page-subtitle" style="margin-bottom:0;">Gilt für alle Vorlagen. Kosten, Bauzeit und Kampfwerte stehen in den Vorlagen.</p>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <form method="POST" action="<?= url('/admin/units/unit/' . (int)$item['id']) ?>">
    <?= Csrf::field() ?>
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-title">Allgemein</div>
        <div class="form-grid">
            <div class="form-group">
                <label>Allgemeiner Name</label>
                <input type="text" name="general_name" value="<?= htmlspecialchars($item['general_name']) ?>" required>
            </div>
            <div class="form-group">
                <label>Sortierung</label>
                <input type="number" name="sort_order" value="<?= (int)$item['sort_order'] ?>" min="0">
            </div>
            <div class="form-group" style="grid-column:span 2;">
                <label>Beschreibung</label>
                <textarea name="description" rows="2" style="resize:vertical;"><?= htmlspecialchars((string)$item['description']) ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-check">
                    <input type="checkbox" name="active" value="1" <?= $item['active'] ? 'checked' : '' ?>> Aktiv (im Spiel sichtbar)
                </label>
            </div>
        </div>
        <div class="card-title" style="margin-top:0.75rem; font-size:0.85rem;">Namen je Rasse</div>
        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr)); gap:0.75rem;">
            <?php foreach (UnitTemplates::RACES as $rk => $rl): ?>
            <div class="form-group" style="margin:0;">
                <label><?= $rl ?></label>
                <input type="text" name="race_name_<?= $rk ?>" value="<?= htmlspecialchars($raceNames[$rk] ?? '') ?>" placeholder="<?= htmlspecialchars($item['general_name']) ?>">
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-title">Voraussetzungen</div>
        <div id="req-list">
            <?php foreach ($requires as $r) echo $reqRow((string)($r['type'] ?? 'building'), (string)($r['key'] ?? '')); ?>
        </div>
        <button type="button" class="btn btn-outline btn-sm" style="margin-top:0.5rem;" onclick="addReq()">+ Voraussetzung</button>
        <template id="req-tpl"><?= $reqRow('building', '') ?></template>
    </div>

    <div style="display:flex; gap:1rem; justify-content:flex-end;">
        <a href="<?= url('/admin/units#einheiten') ?>" class="btn btn-ghost">Abbrechen</a>
        <button type="submit" class="btn btn-primary btn-lg">Speichern</button>
    </div>
    </form>
</div>

<script>
const reqKeysByType = <?= json_encode($keysByType, JSON_UNESCAPED_UNICODE) ?>;
document.getElementById('req-list').addEventListener('change', e => {
    if (e.target.name !== 'req_type[]') return;
    const sel = e.target.closest('.req-row').querySelector('select[name="req_key[]"]');
    sel.innerHTML = '<option value="">– wählen –</option>';
    (reqKeysByType[e.target.value] || []).forEach(k => {
        const o = document.createElement('option');
        o.value = k.key; o.textContent = k.name + ' (' + k.key + ')';
        sel.appendChild(o);
    });
});
function addReq() {
    document.getElementById('req-list').appendChild(document.getElementById('req-tpl').content.cloneNode(true));
}
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
