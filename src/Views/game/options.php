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

<!-- Mobile Navigation (App-Leiste) -->
<?php
$abCatalog = \DieEwigen\Core\AppBar::catalog($navItems ?? [], (int)($serverCfg['chat_enabled'] ?? 1) === 1);
$abItems   = \DieEwigen\Core\AppBar::resolve(\DieEwigen\Core\AppBar::stored((int)($_SESSION['account_id'] ?? 0)), $abCatalog);
$abDefault = \DieEwigen\Core\AppBar::resolve(\DieEwigen\Core\AppBar::DEFAULT, $abCatalog);
$abItem = fn(string $k) => '<div class="ab-item" data-key="' . htmlspecialchars($k) . '"><span class="ab-ico">'
    . htmlspecialchars($abCatalog[$k]['icon']) . '</span><span class="ab-lbl">' . htmlspecialchars($abCatalog[$k]['label']) . '</span></div>';
?>
<div class="card ab-editor" style="grid-column:1/-1;">
    <div class="card-title">📱 Mobile Navigation</div>
    <p class="ab-hint">Die Leiste am unteren Rand der Handy-Ansicht. Das Menü bleibt immer in der Mitte, die vier Plätze daneben
        legst du selbst fest: Punkt aus der Liste auf einen Platz ziehen – oder antippen und dann den Platz antippen.
        Zwei belegte Plätze tauschen, wenn du einen auf den anderen ziehst. Gilt für deinen Account auf allen Servern.</p>
    <form method="POST" action="<?= url('/game/'.$slug.'/options/save') ?>" id="ab-form">
        <input type="hidden" name="action" value="save_appbar">
        <?= \DieEwigen\Core\Csrf::field() ?>
        <div class="ab-bar" id="ab-bar">
            <?php foreach ([0, 1, 'menu', 2, 3] as $pos): ?>
            <?php if ($pos === 'menu'): ?>
            <div class="ab-center" aria-hidden="true"><span class="app-menu-ring">☰</span></div>
            <?php else: ?>
            <div class="ab-slot" data-slot="<?= $pos ?>"><?= isset($abItems[$pos]) ? $abItem($abItems[$pos]) : '' ?></div>
            <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?php foreach ($abItems as $k): ?><input type="hidden" name="appbar[]" value="<?= htmlspecialchars($k) ?>"><?php endforeach; ?>
        <div class="ab-pool-title">Verfügbare Punkte</div>
        <div class="ab-pool" id="ab-pool">
            <?php foreach (array_keys($abCatalog) as $k) echo $abItem($k); ?>
        </div>
        <div style="display:flex; gap:0.6rem; margin-top:1rem; flex-wrap:wrap;">
            <button type="submit" class="btn btn-primary">Speichern</button>
            <button type="button" class="btn btn-outline" id="ab-reset">Standard wiederherstellen</button>
        </div>
    </form>
</div>
<script>
(function () {
    const form = document.getElementById('ab-form'), bar = document.getElementById('ab-bar'), pool = document.getElementById('ab-pool');
    const slots = [...bar.querySelectorAll('.ab-slot')];
    const DEFAULT = <?= json_encode($abDefault) ?>;
    const proto = {};
    pool.querySelectorAll('.ab-item').forEach(el => proto[el.dataset.key] = el);
    const keys = () => slots.map(s => s.firstElementChild ? s.firstElementChild.dataset.key : null);
    function sync() {
        form.querySelectorAll('input[name="appbar[]"]').forEach(i => i.remove());
        keys().forEach(k => { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'appbar[]'; i.value = k || ''; form.appendChild(i); });
        const used = new Set(keys());
        pool.querySelectorAll('.ab-item').forEach(el => el.classList.toggle('in-use', used.has(el.dataset.key)));
    }
    function put(slot, key) { slot.replaceChildren(proto[key].cloneNode(true)); }
    // Punkt `key` auf Platz `slot` legen; liegt er schon auf einem anderen Platz, tauschen beide
    function drop(key, slot) {
        const cur = keys(), from = cur.indexOf(key), to = slots.indexOf(slot);
        if (from === to) return;
        if (from >= 0 && cur[to]) put(slots[from], cur[to]);
        else if (from >= 0) slots[from].replaceChildren();
        put(slot, key);
        sync();
    }
    // Ziehen per Pointer (Maus + Touch) bzw. Antippen-dann-Platz-antippen
    let drag = null, picked = null;
    function pick(el) {
        if (picked) picked.classList.remove('is-picked');
        picked = (picked === el) ? null : el;
        if (picked) picked.classList.add('is-picked');
    }
    form.addEventListener('pointerdown', e => {
        const el = e.target.closest('.ab-item');
        if (!el || e.button > 0) return;
        drag = { el, key: el.dataset.key, x: e.clientX, y: e.clientY, ghost: null, id: e.pointerId };
        el.setPointerCapture(e.pointerId);
    });
    form.addEventListener('pointermove', e => {
        if (!drag || e.pointerId !== drag.id) return;
        if (!drag.ghost) {
            if (Math.hypot(e.clientX - drag.x, e.clientY - drag.y) < 6) return;
            drag.ghost = drag.el.cloneNode(true);
            drag.ghost.classList.add('is-ghost'); drag.ghost.style.width = drag.el.offsetWidth + 'px';
            document.body.appendChild(drag.ghost); drag.el.classList.add('is-dragging');
        }
        drag.ghost.style.left = e.clientX + 'px'; drag.ghost.style.top = e.clientY + 'px';
        const over = document.elementFromPoint(e.clientX, e.clientY);
        slots.forEach(s => s.classList.toggle('is-over', !!over && s.contains(over)));
        e.preventDefault();
    });
    function end(e) {
        if (!drag || e.pointerId !== drag.id) return;
        const d = drag; drag = null;
        slots.forEach(s => s.classList.remove('is-over'));
        if (d.ghost) {
            d.ghost.remove(); d.el.classList.remove('is-dragging');
            const over = e.type === 'pointerup' && document.elementFromPoint(e.clientX, e.clientY);
            const slot = over && over.closest('.ab-slot');
            if (slot) drop(d.key, slot);
            return;
        }
        // Antippen: Punkt wählen; Platz antippen legt den gewählten Punkt ab
        const slot = d.el.closest('.ab-slot');
        if (picked && slot && picked !== d.el) { drop(picked.dataset.key, slot); pick(picked); }
        else pick(d.el);
    }
    form.addEventListener('pointerup', end);
    form.addEventListener('pointercancel', end);
    slots.forEach(s => s.addEventListener('click', e => {
        if (picked && !s.firstElementChild) { drop(picked.dataset.key, s); pick(picked); }
    }));
    document.getElementById('ab-reset').addEventListener('click', () => { DEFAULT.forEach((k, i) => slots[i] && put(slots[i], k)); sync(); });
    sync();
})();
</script>

</div>

<?php if (!empty($sphere['show'])):
    $sp = $sphere['cfg']; $spSec = $sphere['sector'];
    $spInSphere = !empty($spSec['sphere_code']); ?>
<!-- ─── Unendlichkeitssphäre (Regeln in Core\Sphere) ───────────────────────── -->
<div class="card sph-card" style="margin-top:1.25rem;">
    <div class="card-title">∞ Unendlichkeitssphäre</div>
    <p class="sph-text">
        Die Sphäre teleportiert dein System mit allem, was du gebaut hast, in einen eigenen Sektor.
        Gründe einen neuen Sektor oder tritt mit dem Code aus der Sektorpolitik einem Sphärensektor
        deiner Mitspieler bei (höchstens <?= (int)$sp['per'] ?> Systeme je Sektor).
        <?php if ($sp['once']): ?><strong>Die Sphäre lässt sich nur einmal pro Runde nutzen.</strong>
        <?php elseif ($sp['cooldown'] > 0): ?>Danach lädt sich die Sphäre <?= (int)$sp['cooldown'] ?> Stunden auf.<?php endif; ?>
    </p>
    <p class="sph-text">
        Dein Sektor: <strong><?= (int)($spSec['number'] ?? 0) ?></strong>
        <?php if ($spInSphere): ?>· Sphärensektor, Code <code class="sph-code"><?= htmlspecialchars(\DieEwigen\Core\Sphere::formatCode($spSec['sphere_code'])) ?></code><?php endif; ?>
        · noch <?= (int)$sphere['free'] ?> von <?= (int)$sp['max'] ?> Sphärensektoren frei
    </p>
    <?php if ($sphere['blockers']): ?>
        <ul class="sph-block">
            <?php foreach ($sphere['blockers'] as $b): ?><li><?= htmlspecialchars($b) ?></li><?php endforeach; ?>
        </ul>
    <?php else: ?>
    <form method="POST" action="<?= url('/game/'.$slug.'/options/sphere') ?>" class="sph-form"
          onsubmit="return confirm('Dein System jetzt per Unendlichkeitssphäre teleportieren?');">
        <?= \DieEwigen\Core\Csrf::field() ?>
        <label class="sph-opt"><input type="radio" name="mode" value="found" <?= $sphere['free'] > 0 ? 'checked' : 'disabled' ?>>
            Neuen Sektor gründen<?= $sphere['free'] > 0 ? '' : ' (alle vergeben)' ?></label>
        <label class="sph-opt"><input type="radio" name="mode" value="join" <?= $sphere['free'] > 0 ? '' : 'checked' ?>>
            Sphärensektor beitreten</label>
        <div class="sph-code-row">
            <input type="text" name="code" maxlength="12" placeholder="ABCD-EFGH" autocomplete="off"
                   style="max-width:10rem; text-transform:uppercase; letter-spacing:.12em;">
            <span class="form-hint">Code aus der Sektorpolitik des Zielsektors</span>
        </div>
        <button type="submit" class="btn btn-primary" style="margin-top:.6rem;">Sphäre aktivieren</button>
    </form>
    <script>
    (function () {
        const f = document.querySelector('.sph-form'); if (!f) return;
        const row = f.querySelector('.sph-code-row'), inp = row.querySelector('input');
        const sync = () => { const j = f.mode.value === 'join'; row.hidden = !j; inp.required = j; };
        f.querySelectorAll('input[name=mode]').forEach(r => r.addEventListener('change', sync)); sync();
    })();
    </script>
    <?php endif; ?>
</div>
<?php endif; ?>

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
