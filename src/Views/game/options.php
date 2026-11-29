<?php
$pageTitle = 'Optionen';
require ROOT . '/src/Views/game/partials/layout_start.php';

$error   = $_SESSION['game_error']   ?? null;
$success = $_SESSION['game_success'] ?? null;
unset($_SESSION['game_error'], $_SESSION['game_success']);
?>

<div class="game-page-title">Optionen</div>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<?php
// Nächste-Runde-Einstellungen aus Portal-DB laden
$portalDb2  = \DieEwigen\Core\Database::portal();
$serverId   = $server['id'] ?? null;
$accountId  = $player['account_id'] ?? null;
$nextRound  = [];
if ($serverId && $accountId) {
    try {
        $nextRound = $portalDb2->fetchOne(
            "SELECT next_player_name, next_race FROM server_members WHERE server_id=? AND account_id=?",
            [$serverId, $accountId]
        ) ?: [];
    } catch (\Throwable $e) { $nextRound = []; }
}
$allRaces2 = require ROOT . '/config/races.php';

// Urlaubs- und Löschstatus für die UI
$vacationStartedAt = $player['vacation_started_at'] ?? null;
$vacationEndable   = $vacationStartedAt ? strtotime($vacationStartedAt) + 86400 : null;
$vacationCanEnd    = $vacationStartedAt && time() >= $vacationEndable;
$deletionAt        = $player['deletion_at'] ?? null;
$deletionRelocAt   = $deletionAt ? strtotime($deletionAt) + 86400 : null;       // Sektor-1-Move nach 1d
$deletionFinalAt   = $deletionAt ? strtotime($deletionAt) + 7 * 86400 : null;   // Komplettlöschung nach 7d
?>

<style>
@media (max-width: 768px) {
    .options-grid { grid-template-columns: 1fr !important; }
}
</style>

<div class="options-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:1.25rem;">

<!-- Anzeige-Einstellungen -->
<div class="card">
    <div class="card-title">Anzeige</div>
    <form method="POST" action="<?= url('/game/'.$slug.'/options/save') ?>">
        <input type="hidden" name="action" value="save_options">
        <div class="form-group">
            <label class="form-check" style="display:flex; align-items:flex-start; gap:0.75rem; cursor:pointer;">
                <input type="checkbox" name="option_hide_blocked" value="1"
                       <?= $player['option_hide_blocked'] ? 'checked' : '' ?>
                       style="margin-top:0.2rem; flex-shrink:0;">
                <div>
                    <div style="font-weight:600; font-size:0.85rem;">Nicht baubare Einträge ausblenden</div>
                    <div style="font-size:0.75rem; color:var(--text-muted); margin-top:0.2rem;">
                        Gebäude und Forschungen bei denen Voraussetzungen fehlen werden in der Liste nicht angezeigt.
                        Betrifft nur Techtree-Sperren, nicht fehlende Ressourcen.
                    </div>
                </div>
            </label>
        </div>
        <div class="form-group" style="margin-top:0.75rem;">
            <label class="form-check" style="display:flex; align-items:flex-start; gap:0.75rem; cursor:pointer;">
                <input type="checkbox" name="option_hide_built" value="1"
                       <?= !empty($player['option_hide_built']) ? 'checked' : '' ?>
                       style="margin-top:0.2rem; flex-shrink:0;">
                <div>
                    <div style="font-weight:600; font-size:0.85rem;">Bereits gebaute Einträge ausblenden</div>
                    <div style="font-size:0.75rem; color:var(--text-muted); margin-top:0.2rem;">
                        Fertiggestellte Gebäude und abgeschlossene Forschungen werden in der Liste ausgeblendet — nur noch das, was zu tun ist, bleibt sichtbar.
                    </div>
                </div>
            </label>
        </div>
        <div class="form-group" style="margin-top:1rem;">
            <label style="font-weight:600; font-size:0.85rem; display:block; margin-bottom:0.4rem;">Energieverteilung</label>
            <?php $energyUi = $player['option_energy_ui'] ?? 'modern'; ?>
            <label class="form-check" style="display:flex; align-items:flex-start; gap:0.75rem; cursor:pointer; margin-bottom:0.4rem;">
                <input type="radio" name="option_energy_ui" value="modern" <?= $energyUi === 'modern' ? 'checked' : '' ?> style="margin-top:0.2rem; flex-shrink:0;">
                <div>
                    <div style="font-weight:600; font-size:0.82rem;">Modern</div>
                    <div style="font-size:0.72rem; color:var(--text-muted); margin-top:0.15rem;">
                        Schieberegler mit automatischer Verteilung der restlichen Prozentpunkte.
                    </div>
                </div>
            </label>
            <label class="form-check" style="display:flex; align-items:flex-start; gap:0.75rem; cursor:pointer;">
                <input type="radio" name="option_energy_ui" value="classic" <?= $energyUi === 'classic' ? 'checked' : '' ?> style="margin-top:0.2rem; flex-shrink:0;">
                <div>
                    <div style="font-weight:600; font-size:0.82rem;">Classic</div>
                    <div style="font-size:0.72rem; color:var(--text-muted); margin-top:0.15rem;">
                        Reine Eingabefelder ohne Schieberegler. Die Summe muss manuell auf 100% gebracht werden.
                    </div>
                </div>
            </label>
        </div>
        <div class="form-group" style="margin-top:1rem;">
            <button type="submit" class="btn btn-primary">Speichern</button>
        </div>
    </form>
</div>

<!-- Einstellungen für nächste Runde -->
<div class="card">
    <div class="card-title">Einstellungen für nächste Runde</div>
    <form method="POST" action="<?= url('/game/'.$slug.'/options/save') ?>">
        <input type="hidden" name="action" value="save_next_round">

        <div class="form-group">
            <label>Spielername</label>
            <input type="text" name="next_player_name"
                   value="<?= htmlspecialchars($nextRound['next_player_name'] ?? $player['player_name'] ?? '') ?>"
                   maxlength="32" placeholder="Spielername…">
            <span class="form-hint">Dein Name in der nächsten Runde – wird beim Rundenreset übernommen.</span>
        </div>

        <div class="form-group">
            <label>Rasse</label>
            <select name="next_race">
                <?php foreach ($allRaces2 as $raceKey => $raceDef): ?>
                <option value="<?= $raceKey ?>"
                    <?= ($nextRound['next_race'] ?? $player['race']) === $raceKey ? 'selected' : '' ?>
                    style="color:var(--race-<?= $raceKey ?>);">
                    <?= htmlspecialchars($raceDef['name'] ?? $raceKey) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <span class="form-hint">Aktuell: <strong style="color:var(--race-<?= $player['race'] ?>);"><?= htmlspecialchars($allRaces2[$player['race']]['name'] ?? $player['race']) ?></strong></span>
        </div>

        <button type="submit" class="btn btn-outline">Speichern</button>
    </form>
</div>

</div>

<!-- ─── Urlaubsmodus ─────────────────────────────────────────────────────── -->
<div class="card" style="margin-top:1.25rem; border-color:<?= $vacationStartedAt ? '#2c5282' : 'var(--border)' ?>;">
    <div class="card-title">🌴 Urlaubsmodus</div>
    <?php if ($deletionAt): ?>
        <p style="color:var(--text-muted); font-size:0.83rem; line-height:1.5;">
            Der Urlaubsmodus ist nicht verfügbar, solange der Account-Löschmodus aktiv ist.
        </p>
    <?php elseif ($vacationStartedAt): ?>
        <p style="color:var(--text-dim); font-size:0.83rem; line-height:1.5;">
            <strong style="color:var(--accent);">Aktiv seit <?= date('d.m.Y H:i', strtotime($vacationStartedAt)) ?></strong>.<br>
            Während des Urlaubsmodus werden keine Ressourcen produziert, kein Bauauftrag
            fortgeführt und du kannst nicht angegriffen werden. Mitspieler sehen deinen
            Namen in deinem Sektor in <code>(Klammern)</code>.
        </p>
        <?php if ($vacationCanEnd): ?>
            <form method="POST" action="<?= url('/game/'.$slug.'/options/save') ?>" style="margin-top:0.75rem;">
                <input type="hidden" name="action" value="vacation_off">
                <button type="submit" class="btn btn-primary">Urlaubsmodus beenden</button>
            </form>
        <?php else: ?>
            <p style="font-size:0.78rem; color:var(--text-muted); margin-top:0.5rem;">
                Frühestens deaktivierbar am <strong><?= date('d.m.Y H:i', $vacationEndable) ?></strong>
                (Mindestlaufzeit 24 Stunden).
            </p>
        <?php endif; ?>
    <?php else: ?>
        <p style="color:var(--text-dim); font-size:0.83rem; line-height:1.5;">
            Pausiert deinen Account: Keine Ressourcenproduktion, kein Baufortschritt,
            du kannst nicht angegriffen werden. Mindestlaufzeit <strong>1 Tag</strong>,
            danach jederzeit deaktivierbar.
        </p>
        <form method="POST" action="<?= url('/game/'.$slug.'/options/save') ?>" style="margin-top:0.75rem;"
              onsubmit="return confirm('Urlaubsmodus jetzt aktivieren? Frühestens nach 24h deaktivierbar.');">
            <input type="hidden" name="action" value="vacation">
            <button type="submit" class="btn btn-outline">Urlaubsmodus aktivieren</button>
        </form>
    <?php endif; ?>
</div>

<!-- ─── Account löschen ─────────────────────────────────────────────────── -->
<div class="card" style="margin-top:1.25rem; border-color:<?= $deletionAt ? '#7a1f1f' : 'var(--border)' ?>;">
    <div class="card-title" style="color:#f87171;">⚠ Account löschen</div>
    <?php if ($deletionAt): ?>
        <?php $delEndable = strtotime($deletionAt) + 86400; $delCanEnd = time() >= $delEndable; ?>
        <p style="color:var(--text-dim); font-size:0.83rem; line-height:1.5;">
            <strong style="color:#f87171;">Löschmodus aktiv seit <?= date('d.m.Y H:i', strtotime($deletionAt)) ?></strong>.<br>
            Der Account ist pausiert wie im Urlaubsmodus.
            Am <strong><?= date('d.m.Y H:i', $deletionRelocAt) ?></strong> wird das System
            in Sektor 1 verschoben. Endgültige Löschung am
            <strong><?= date('d.m.Y H:i', $deletionFinalAt) ?></strong>.
        </p>
        <?php if ($delCanEnd): ?>
        <form method="POST" action="<?= url('/game/'.$slug.'/options/save') ?>" style="margin-top:0.75rem;"
              onsubmit="return confirm('Löschmodus wirklich abbrechen?');">
            <input type="hidden" name="action" value="deletion_off">
            <button type="submit" class="btn btn-outline">Löschmodus abbrechen</button>
        </form>
        <?php else: ?>
        <p style="font-size:0.78rem; color:var(--text-muted); margin-top:0.5rem;">
            Frühestens abbrechbar am <strong><?= date('d.m.Y H:i', $delEndable) ?></strong>
            (Mindestlaufzeit 24 Stunden).
        </p>
        <?php endif; ?>
    <?php else: ?>
        <p style="color:var(--text-dim); font-size:0.83rem; line-height:1.5;">
            Versetzt deinen Account in den Löschmodus. Spielername wird in
            <code>{Klammern}</code> angezeigt. Nach <strong>1 Tag</strong> wird dein
            System in Sektor 1 verschoben, nach <strong>7 Tagen</strong> komplett gelöscht.
            Solange der Modus aktiv ist, gibt es keine Ressourcen, keinen Baufortschritt
            und du kannst nicht angegriffen werden.
            Mindestlaufzeit <strong>1 Tag</strong>, danach via Portal abbrechbar.
        </p>
        <form method="POST" action="<?= url('/game/'.$slug.'/options/save') ?>" style="margin-top:0.75rem;"
              onsubmit="return confirm('Account-Löschmodus aktivieren? Frühestens nach 24h abbrechbar. Nach 7 Tagen ist der Account UNWIDERRUFLICH gelöscht.');">
            <input type="hidden" name="action" value="deletion_on">
            <button type="submit" class="btn btn-outline" style="border-color:#7a1f1f; color:#f87171;">
                Löschmodus aktivieren
            </button>
        </form>
    <?php endif; ?>
</div>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
