<?php
$isNew     = empty($goal['id']);
$pageTitle = $isNew ? 'Neues Ziel' : 'Ziel bearbeiten';
require ROOT . '/src/Views/partials/header.php';

use DieEwigen\Core\Csrf;
use DieEwigen\Core\ProgressRewards;

$resLabels = ['multiplex' => 'Multiplex', 'dyharra' => 'Dyharra', 'iradium' => 'Iradium', 'eternium' => 'Eternium'];
$h = fn($v) => htmlspecialchars((string)$v);

/** Eine Stufenzeile: Zielwert, frei ab WT, Belohnungstyp, Ressource, Menge. */
$row = function (array $s) use ($resLabels, $h): string {
    $type = $s['type'] ?? 'resource';
    $opts = '';
    foreach (ProgressRewards::REWARD_TYPES as $t => $l) $opts .= '<option value="' . $t . '"' . ($t === $type ? ' selected' : '') . '>' . $h($l) . '</option>';
    $keys = $type === 'resource' ? $resLabels : ['' => '—'];
    $kopt = '';
    foreach ($keys as $k => $l) $kopt .= '<option value="' . $k . '"' . ((string)$k === (string)($s['key'] ?? '') ? ' selected' : '') . '>' . $h($l) . '</option>';
    return '<tr class="st-row">'
        . '<td class="st-no text-muted"></td>'
        . '<td><input type="number" name="st_target[]" value="' . (int)($s['target'] ?? 0) . '" min="1" style="width:120px;"></td>'
        . '<td><input type="number" name="st_unlock[]" value="' . (int)($s['unlock_wt'] ?? 0) . '" min="0" style="width:100px;"></td>'
        . '<td><select name="st_type[]" class="mrow-type" style="width:130px;">' . $opts . '</select></td>'
        . '<td><select name="st_key[]" class="mrow-key" style="width:130px;">' . $kopt . '</select></td>'
        . '<td><input type="number" name="st_amount[]" value="' . (int)($s['amount'] ?? 0) . '" min="1" style="width:130px;"></td>'
        . '<td><button type="button" class="btn btn-ghost btn-sm" onclick="this.closest(\'tr\').remove(); renumber();" title="Entfernen" style="color:var(--red);">✕</button></td>'
        . '</tr>';
};
?>

<div class="container" style="max-width:980px;">
    <div class="admin-header">
        <div>
            <h1 class="page-title">🏆 <?= $isNew ? 'Neues Ziel' : $h($goal['name']) ?></h1>
        </div>
        <a href="<?= url('/admin/progress') ?>" class="btn btn-ghost btn-sm">← Fortschrittsbelohnungen</a>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $h($success) ?></div><?php endif; ?>

    <form method="POST" action="<?= url('/admin/progress/save') ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="id" value="<?= (int)$goal['id'] ?>">

        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Allgemein</div>
            <div class="config-grid">
                <div class="form-group">
                    <label>Kennzahl</label>
                    <select name="metric" id="metric">
                        <?php foreach (ProgressRewards::METRICS as $k => $m): ?>
                            <option value="<?= $k ?>" data-name="<?= $h($m['name']) ?>" data-desc="<?= $h($m['description']) ?>" <?= $k === $goal['metric'] ? 'selected' : '' ?>><?= $h($m['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-hint">Was beim Spieler gemessen wird</span>
                </div>
                <div class="form-group">
                    <label>Name</label>
                    <input type="text" name="name" id="gname" value="<?= $h($goal['name']) ?>" maxlength="96" placeholder="leer = Standardname der Kennzahl">
                </div>
                <div class="form-group">
                    <label>Sortierung</label>
                    <input type="number" name="sort_order" value="<?= (int)$goal['sort_order'] ?>">
                </div>
                <div class="form-group">
                    <label>Aktiv</label>
                    <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer; margin-top:0.4rem;">
                        <input type="checkbox" name="active" value="1" <?= $goal['active'] ? 'checked' : '' ?>> Ziel wird angezeigt und belohnt
                    </label>
                </div>
                <div class="form-group" style="grid-column:1 / -1;">
                    <label>Beschreibung</label>
                    <textarea name="description" id="gdesc" rows="2"><?= $h($goal['description']) ?></textarea>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Stufen</div>
            <p class="form-hint" style="margin-bottom:0.6rem;">Stufen werden nach Zielwert sortiert. „Frei ab WT“ = Rundenalter, ab dem die Stufe erreichbar ist
                (Original: Stufen werden über die Runde verteilt freigeschaltet). Höhere Stufen sollten nicht früher frei sein als niedrigere.</p>
            <div class="table-wrap">
            <table>
                <thead><tr><th>#</th><th>Zielwert</th><th>Frei ab WT</th><th>Belohnung</th><th>Ressource</th><th>Menge</th><th></th></tr></thead>
                <tbody id="stages">
                    <?php foreach ($goal['stages'] as $s) echo $row($s); ?>
                </tbody>
            </table>
            </div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap; margin-top:0.6rem; align-items:center;">
                <button type="button" class="btn btn-outline btn-sm" onclick="addStage()">+ Stufe</button>
                <span class="form-hint" style="margin-left:0.75rem;">Reihe erzeugen:</span>
                <input type="number" id="gen-n" value="10" min="1" max="50" style="width:70px;" title="Anzahl Stufen">
                <span class="form-hint">Stufen à</span>
                <input type="number" id="gen-step" value="10" min="1" style="width:100px;" title="Zielwert-Schritt">
                <span class="form-hint">, Belohnung à</span>
                <input type="number" id="gen-reward" value="50000" min="1" style="width:110px;" title="Belohnungs-Schritt">
                <span class="form-hint">, frei alle</span>
                <input type="number" id="gen-wt" value="1000" min="0" style="width:90px;" title="WT zwischen den Freischaltungen">
                <span class="form-hint">WT</span>
                <button type="button" class="btn btn-ghost btn-sm" onclick="generate()">Erzeugen</button>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
</div>

<template id="tpl-stage"><?= $row(['target' => 10, 'unlock_wt' => 0, 'type' => 'resource', 'key' => 'multiplex', 'amount' => 50000]) ?></template>
<script>
const resKeys = <?= json_encode($resLabels, JSON_UNESCAPED_UNICODE) ?>;
function renumber() {
    document.querySelectorAll('#stages .st-row').forEach((tr, i) => tr.querySelector('.st-no').textContent = i + 1);
}
function addStage(v) {
    const frag = document.getElementById('tpl-stage').content.cloneNode(true);
    if (v) {
        frag.querySelector('[name="st_target[]"]').value = v.target;
        frag.querySelector('[name="st_unlock[]"]').value = v.unlock;
        frag.querySelector('[name="st_amount[]"]').value = v.amount;
    }
    document.getElementById('stages').appendChild(frag);
    renumber();
}
function generate() {
    if (document.querySelectorAll('#stages .st-row').length && !confirm('Bestehende Stufen ersetzen?')) return;
    document.getElementById('stages').innerHTML = '';
    const n = +document.getElementById('gen-n').value, step = +document.getElementById('gen-step').value,
          rw = +document.getElementById('gen-reward').value, wt = +document.getElementById('gen-wt').value;
    for (let i = 0; i < n; i++) addStage({ target: step * (i + 1), unlock: wt * i, amount: rw * (i + 1) });
}
document.addEventListener('change', e => {
    if (e.target.classList.contains('mrow-type')) {
        const sel = e.target.closest('tr').querySelector('.mrow-key');
        const keys = e.target.value === 'resource' ? resKeys : { '': '—' };
        sel.innerHTML = '';
        Object.entries(keys).forEach(([k, l]) => sel.add(new Option(l, k)));
    }
    if (e.target.id === 'metric') {
        const o = e.target.selectedOptions[0];
        const n = document.getElementById('gname'), d = document.getElementById('gdesc');
        if (!n.value.trim() || confirm('Name und Beschreibung durch die Standardtexte der Kennzahl ersetzen?')) {
            n.value = o.dataset.name; d.value = o.dataset.desc;
        }
    }
});
renumber();
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
