<?php
/**
 * Admin: Rechtliches (Impressum, Datenschutz). Variablen aus AdminPortalController::legal()
 */
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Legal;

$pageTitle = 'Rechtliches';
require ROOT . '/src/Views/partials/header.php';
$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>

<div class="container" style="max-width:980px;">

    <div class="admin-header">
        <div>
            <a href="<?= url('/admin') ?>" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">← Server-Admin</a>
            <h1 class="page-title">Impressum &amp; Datenschutz</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Öffentliche Seiten <code>/impressum</code> und <code>/datenschutz</code>, verlinkt im Footer, auf der Anmeldung und im Spielmenü</p>
        </div>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= $e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $e($success) ?></div><?php endif; ?>

    <div class="alert alert-info" style="font-size:.85rem;">
        Format: <code>## Überschrift</code>, <code>### Unterüberschrift</code>, <code>- Listenpunkt</code>, <code>**fett**</code>,
        Leerzeile = neuer Absatz. Links und E-Mail-Adressen werden automatisch verlinkt. Kein HTML.
        Die Vorlagen beschreiben, was diese Software tatsächlich verarbeitet – Angaben in <code>[eckigen Klammern]</code> musst du ergänzen.
        Sie sind keine Rechtsberatung; bitte selbst prüfen. Leerer Text = Seite und Links ausgeblendet.
    </div>

    <form method="POST" action="<?= url('/admin/legal') ?>" class="legal-editor">
        <?= Csrf::field() ?>
        <?php foreach (Legal::PAGES as $page => $def): ?>
        <div class="card" style="margin-bottom:1.5rem;">
            <div class="card-title" style="display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap;">
                <span><?= $e($def['title']) ?></span>
                <span class="btn-row">
                    <?php if ($texts[$page] !== ''): ?><a href="<?= url('/' . $page) ?>" target="_blank" class="btn btn-ghost btn-sm">Ansehen ↗</a><?php endif; ?>
                    <button type="button" class="btn btn-outline btn-sm" data-template="<?= $page ?>">Vorlage einsetzen</button>
                </span>
            </div>
            <textarea name="<?= $page ?>" id="txt-<?= $page ?>" spellcheck="true"><?= $e($texts[$page]) ?></textarea>
            <template id="tpl-<?= $page ?>"><?= $e($templates[$page]) ?></template>
        </div>
        <?php endforeach; ?>

        <div class="card" style="margin-bottom:1.5rem;">
            <div class="card-title">Datensparsamkeit</div>
            <div class="form-group" style="max-width:360px;">
                <label for="log_retention_days">IP-Adressen &amp; Browserkennungen im Protokoll löschen nach (Tagen)</label>
                <input type="number" id="log_retention_days" name="log_retention_days" min="0" max="3650" value="<?= (int)$retention ?>">
                <div class="form-hint">Gilt für das Account-Protokoll (Portal) und die Aktionsprotokolle aller Server. Die Einträge selbst bleiben, nur IP und Browserkennung werden entfernt. 0 = nie.</div>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Speichern</button>
    </form>
</div>

<script>
document.querySelectorAll('[data-template]').forEach(function (b) {
    b.addEventListener('click', function () {
        var p = b.dataset.template, ta = document.getElementById('txt-' + p);
        if (ta.value.trim() && !confirm('Vorhandenen Text durch die Vorlage ersetzen?')) return;
        var tpl = document.getElementById('tpl-' + p).innerHTML;
        var tmp = document.createElement('textarea'); tmp.innerHTML = tpl;
        ta.value = tmp.value;
    });
});
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
