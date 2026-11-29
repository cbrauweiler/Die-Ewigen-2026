<?php
/**
 * Admin: Update abschließen
 * Wird direkt nach dem Einspielen der Dateien gerendert. Die Migrationen
 * laufen per Auto-Submit in einem NEUEN Request, damit der neue Code greift.
 * Variablen: $finalize (from, to, written, skipped, backup), $auth
 */
use DieEwigen\Core\Csrf;

require ROOT . '/src/Views/partials/header.php';
$e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?>

<div class="container" style="max-width:720px;">
    <h1 class="page-title">Update wird abgeschlossen …</h1>

    <div class="card">
        <div class="alert alert-success">
            Dateien von <strong><?= $e($finalize['from']) ?></strong> auf <strong><?= $e($finalize['to']) ?></strong> aktualisiert
            (<?= (int) $finalize['written'] ?> Dateien geschrieben, <?= (int) $finalize['skipped'] ?> geschützte übersprungen).
        </div>
        <p class="text-dim">Backup: <code><?= $e($finalize['backup']) ?></code></p>
        <p class="text-dim">Im nächsten Schritt werden die Datenbank-Migrationen ausgeführt und der Wartungsmodus beendet.</p>

        <form id="finalize-form" method="POST" action="<?= url('/admin/system/finalize') ?>">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-primary">Migrationen ausführen &amp; abschließen</button>
        </form>
    </div>
</div>

<script>
    // Automatisch weiter – der Button bleibt als Fallback ohne JavaScript
    setTimeout(function () { document.getElementById('finalize-form').submit(); }, 1500);
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
