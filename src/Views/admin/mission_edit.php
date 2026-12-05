<?php
$isNew     = empty($mission['id']);
$pageTitle = $isNew ? 'Neue Mission' : 'Mission bearbeiten';
require ROOT . '/src/Views/partials/header.php';

use DieEwigen\Core\Csrf;
use DieEwigen\Core\Missions;

$shipLabels = ['jaeger'=>'Jäger','jagdboot'=>'Jagdboot','zerstoerer'=>'Zerstörer','kreuzer'=>'Kreuzer',
               'schlachtschiff'=>'Schlachtschiff','bomber'=>'Bomber','transmitterschiff'=>'Transmitter','traeger'=>'Träger'];
$resLabels  = ['multiplex'=>'Multiplex','dyharra'=>'Dyharra','iradium'=>'Iradium','eternium'=>'Eternium'];
$h = fn($v) => htmlspecialchars((string)$v);

/** Eine Zeile Einsatz/Belohnung. $types = Typ → Label, Schlüssel nur bei ship/resource. */
$row = function (string $prefix, array $types, array $e) use ($shipLabels, $resLabels, $h): string {
    $type = $e['type'] ?? array_key_first($types);
    $opts = '';
    foreach ($types as $t => $l) $opts .= '<option value="' . $t . '"' . ($t === $type ? ' selected' : '') . '>' . $h($l) . '</option>';
    $keys = $type === 'ship' ? $shipLabels : ($type === 'resource' ? $resLabels : ['' => '—']);
    $kopt = '';
    foreach ($keys as $k => $l) $kopt .= '<option value="' . $k . '"' . ((string)$k === (string)($e['key'] ?? '') ? ' selected' : '') . '>' . $h($l) . '</option>';
    return '<div class="mrow" style="display:flex; gap:0.5rem; margin-bottom:0.4rem; align-items:center;">'
        . '<select name="' . $prefix . '_type[]" class="mrow-type" style="width:150px;">' . $opts . '</select>'
        . '<select name="' . $prefix . '_key[]" class="mrow-key" style="width:170px;">' . $kopt . '</select>'
        . '<input type="number" name="' . $prefix . '_base[]" value="' . $h($e['base'] ?? 0) . '" min="0" step="any" style="width:130px;" placeholder="Basis">'
        . '<button type="button" class="btn btn-ghost btn-sm" onclick="this.parentElement.remove()" title="Entfernen" style="color:var(--red);">✕</button>'
        . '</div>';
};
?>

<div class="container" style="max-width:980px;">
    <div class="admin-header">
        <div>
            <h1 class="page-title"><?= $h($mission['icon']) ?> <?= $isNew ? 'Neue Mission' : $h($mission['name']) ?></h1>
            <?php if (!$isNew): ?><p class="page-subtitle" style="margin-bottom:0;"><code><?= $h($mission['key']) ?></code></p><?php endif; ?>
        </div>
        <a href="<?= url('/admin/missions') ?>" class="btn btn-ghost btn-sm">← Missionen</a>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $h($success) ?></div><?php endif; ?>

    <form method="POST" action="<?= url('/admin/missions/save') ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="id" value="<?= (int)$mission['id'] ?>">

        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Allgemein</div>
            <div class="config-grid">
                <?php if ($isNew): ?>
                <div class="form-group">
                    <label>Schlüssel</label>
                    <input type="text" name="key" value="<?= $h($mission['key']) ?>" pattern="[a-z0-9_]+" required placeholder="z.B. nebel_patrouille">
                    <span class="form-hint">Nur a–z, 0–9, _ · nicht mehr änderbar (Abklingzeiten hängen daran)</span>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label>Name</label>
                    <input type="text" name="name" value="<?= $h($mission['name']) ?>" maxlength="96" required>
                </div>
                <div class="form-group">
                    <label>Symbol</label>
                    <input type="text" name="icon" value="<?= $h($mission['icon']) ?>" maxlength="8" style="width:80px;">
                </div>
                <div class="form-group">
                    <label>Sortierung</label>
                    <input type="number" name="sort_order" value="<?= (int)$mission['sort_order'] ?>">
                </div>
                <div class="form-group" style="grid-column:1 / -1;">
                    <label>Beschreibung</label>
                    <textarea name="description" rows="2"><?= $h($mission['description']) ?></textarea>
                </div>
                <div class="form-group">
                    <label>Dauer (KT)</label>
                    <input type="number" name="duration_kt" value="<?= (int)$mission['duration_kt'] ?>" min="1">
                    <span class="form-hint">So lange sind Flotte/Agenten unterwegs</span>
                </div>
                <div class="form-group">
                    <label>Abklingzeit (KT)</label>
                    <input type="number" name="cooldown_kt" value="<?= (int)$mission['cooldown_kt'] ?>" min="0">
                    <span class="form-hint">Nach Rückkehr erst danach wieder startbar</span>
                </div>
                <div class="form-group">
                    <label>Erfolgschance (%)</label>
                    <input type="number" name="success_pct" value="<?= (int)$mission['success_pct'] ?>" min="0" max="100">
                </div>
                <div class="form-group">
                    <label>Verluste bei Erfolg (%)</label>
                    <input type="number" name="loss_pct" value="<?= (int)$mission['loss_pct'] ?>" min="0" max="100">
                    <span class="form-hint">Durchschnitt, gewürfelt ±50 %</span>
                </div>
                <div class="form-group">
                    <label>Verluste bei Misserfolg (%)</label>
                    <input type="number" name="fail_loss_pct" value="<?= (int)$mission['fail_loss_pct'] ?>" min="0" max="100">
                    <span class="form-hint">Misserfolg = keine Belohnung</span>
                </div>
                <div class="form-group">
                    <label>Verfügbar ab WT</label>
                    <input type="number" name="min_round_wt" value="<?= (int)$mission['min_round_wt'] ?>" min="0">
                    <span class="form-hint">Rundenalter, ab dem die Mission erscheint</span>
                </div>
                <div class="form-group">
                    <label>Aktiv</label>
                    <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer; margin-top:0.4rem;">
                        <input type="checkbox" name="active" value="1" <?= $mission['active'] ? 'checked' : '' ?>> Mission wird angeboten
                    </label>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Einsatz (Basiswerte bei WT 0)</div>
            <div class="form-group" style="max-width:320px;">
                <label>Benötigter Frachtraum</label>
                <input type="number" name="cargo" value="<?= (int)$mission['cargo'] ?>" min="0" step="100">
                <span class="form-hint">&gt; 0 = Flottenmission: der Spieler schickt eine ganze Flotte I–III, Belohnung anteilig nach Frachtraum
                    (Techtree-Stat „Frachtraum“, Frachtschiff 500). 0 = reine Agentenmission.</span>
            </div>
            <p class="form-hint" style="margin-bottom:0.6rem;">Agenten werden abgezogen und kehren zurück. Frachtraum und Agenten wachsen mit dem vollen Rundenalter-Faktor.</p>
            <div id="units">
                <?php foreach ($mission['units'] as $u) echo $row('unit', Missions::UNIT_TYPES, $u); ?>
            </div>
            <button type="button" class="btn btn-outline btn-sm" onclick="addRow('units')">+ Einsatz</button>
        </div>

        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Belohnung (Basiswerte bei WT 0)</div>
            <p class="form-hint" style="margin-bottom:0.6rem;">Ressourcen wachsen mit dem vollen Faktor, Tronic/Kollektoren/Agenten mit dem halben Zuwachs.</p>
            <div id="rewards">
                <?php foreach ($mission['rewards'] as $r) echo $row('reward', Missions::REWARD_TYPES, $r); ?>
            </div>
            <button type="button" class="btn btn-outline btn-sm" onclick="addRow('rewards')">+ Belohnung</button>
        </div>

        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
</div>

<template id="tpl-units"><?= $row('unit', Missions::UNIT_TYPES, ['type' => 'agent', 'key' => '', 'base' => 5]) ?></template>
<template id="tpl-rewards"><?= $row('reward', Missions::REWARD_TYPES, ['type' => 'resource', 'key' => 'multiplex', 'base' => 10000]) ?></template>

<script>
const missionKeys = {
    ship: <?= json_encode($shipLabels, JSON_UNESCAPED_UNICODE) ?>,
    resource: <?= json_encode($resLabels, JSON_UNESCAPED_UNICODE) ?>
};
function addRow(id) {
    document.getElementById(id).appendChild(document.getElementById('tpl-' + id).content.cloneNode(true));
}
// Schlüssel-Auswahl passend zum Typ füllen
document.addEventListener('change', e => {
    if (!e.target.classList.contains('mrow-type')) return;
    const sel = e.target.parentElement.querySelector('.mrow-key');
    const keys = missionKeys[e.target.value] || { '': '—' };
    sel.innerHTML = '';
    Object.entries(keys).forEach(([k, l]) => sel.add(new Option(l, k)));
});
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
