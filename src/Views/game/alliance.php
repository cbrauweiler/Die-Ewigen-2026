<?php
$pageTitle = 'Allianz';
require ROOT . '/src/Views/game/partials/layout_start.php';

$roleLabels = [
    'founder'    => 'Leader',
    'co_leader'  => 'Co-Leader',
    'fleet_admin'=> 'Fleet Commander',
    'member'     => 'Member',
];
$roleColors = [
    'founder'    => 'var(--gold)',
    'co_leader'  => 'var(--accent)',
    'fleet_admin'=> '#a78bfa',
    'member'     => 'var(--text-dim)',
];

$canManage   = in_array($myRole ?? '', ['founder', 'co_leader']);
$canFleets   = in_array($myRole ?? '', ['founder', 'co_leader', 'fleet_admin']);
$canDissolve = ($myRole ?? '') === 'founder';
$isInAlliance = $alliance !== null;

// Mobile-Optimierungen für die Allianzseite. 2-Spalten-Layouts und Tabs werden auf
// schmalen Viewports einspaltig dargestellt; lange Tabellen scrollen horizontal.
?>
<style>
.alliance-2col { display:grid; grid-template-columns:1fr 1fr; gap:1.25rem; }
.alliance-2col-narrow { display:grid; grid-template-columns:1fr 1fr; gap:1rem; }
@media (max-width: 768px) {
    .alliance-2col,
    .alliance-2col-narrow { grid-template-columns:1fr !important; }
    .alliance-2col > .card,
    .alliance-2col-narrow > div { min-width:0; }
    .game-page-title + .tab-bar,
    .tab-bar { flex-wrap:wrap; gap:0.4rem; }
    .alliance-action-row { flex-direction:column !important; align-items:stretch !important; }
    .alliance-action-row > * { width:100%; }
}
.alliance-info-table { min-width:0; }
@media (max-width: 540px) {
    .alliance-info-table td { font-size:0.78rem; padding:0.25rem 0; }
    .alliance-2col { gap:0.85rem; }
}
</style>
<?php
function renderFlashMessages($error, $success): void {
    if ($error): ?>
    <div style="background:rgba(239,68,68,0.12); border:1px solid rgba(239,68,68,0.35);
                border-radius:6px; padding:0.75rem 1rem; margin-bottom:1rem;
                color:#f87171; font-size:0.85rem;">
        <?= htmlspecialchars($error) ?>
    </div>
    <?php endif;
    if ($success): ?>
    <div style="background:rgba(34,197,94,0.1); border:1px solid rgba(34,197,94,0.3);
                border-radius:6px; padding:0.75rem 1rem; margin-bottom:1rem;
                color:#4ade80; font-size:0.85rem;">
        <?= htmlspecialchars($success) ?>
    </div>
    <?php endif;
}
?>

<div class="game-page-title">Allianz</div>

<?php if (!$isInAlliance): ?>
<!-- ═══════════════════════════════════════════════════════════════════════════
     KEIN MITGLIED – Gründen oder Beitreten
════════════════════════════════════════════════════════════════════════════ -->

<?php renderFlashMessages($error, $success); ?>

<div class="alliance-2col" style="margin-bottom:1.5rem;">

    <!-- Allianz gründen -->
    <div class="card">
        <div style="font-size:0.7rem; font-weight:600; letter-spacing:0.08em;
                    color:var(--text-muted); text-transform:uppercase; margin-bottom:0.9rem;">
            Allianz gründen
        </div>
        <form method="post" action="<?= url('/game/'.$slug.'/alliance/create') ?>">
            <div style="display:flex; flex-direction:column; gap:0.65rem;">
                <div>
                    <label style="font-size:0.78rem; color:var(--text-dim); display:block; margin-bottom:0.25rem;">
                        Name <span style="color:var(--text-muted); font-size:0.72rem;">(3–64 Zeichen)</span>
                    </label>
                    <input type="text" name="name" maxlength="64" required
                           style="width:100%; padding:0.5rem 0.7rem; background:var(--bg-input,rgba(255,255,255,0.05));
                                  border:1px solid var(--border); border-radius:4px; color:var(--text);
                                  font-size:0.85rem; box-sizing:border-box;">
                </div>
                <div>
                    <label style="font-size:0.78rem; color:var(--text-dim); display:block; margin-bottom:0.25rem;">
                        TAG <span style="color:var(--text-muted); font-size:0.72rem;">(2–6 Großbuchstaben/Ziffern)</span>
                    </label>
                    <input type="text" name="tag" maxlength="6" required
                           style="width:100%; padding:0.5rem 0.7rem; background:var(--bg-input,rgba(255,255,255,0.05));
                                  border:1px solid var(--border); border-radius:4px; color:var(--text);
                                  font-size:0.85rem; box-sizing:border-box; text-transform:uppercase;"
                           oninput="this.value=this.value.toUpperCase().replace(/[^A-Z0-9]/g,'')">
                </div>
                <div>
                    <label style="font-size:0.78rem; color:var(--text-dim); display:block; margin-bottom:0.25rem;">
                        Beschreibung <span style="color:var(--text-muted); font-size:0.72rem;">(optional)</span>
                    </label>
                    <textarea name="description" maxlength="1000" rows="3"
                              style="width:100%; padding:0.5rem 0.7rem; background:var(--bg-input,rgba(255,255,255,0.05));
                                     border:1px solid var(--border); border-radius:4px; color:var(--text);
                                     font-size:0.85rem; box-sizing:border-box; resize:vertical;"></textarea>
                </div>
                <button type="submit"
                        style="padding:0.55rem 1rem; background:var(--accent); color:#fff;
                               border:none; border-radius:4px; font-size:0.84rem; cursor:pointer;
                               font-weight:600; transition:opacity 0.15s;"
                        onmouseover="this.style.opacity='0.85'" onmouseout="this.style.opacity='1'">
                    Allianz gründen
                </button>
            </div>
        </form>
    </div>

    <!-- Info -->
    <div class="card" style="color:var(--text-dim); font-size:0.83rem; line-height:1.6;">
        <div style="font-size:0.7rem; font-weight:600; letter-spacing:0.08em;
                    color:var(--text-muted); text-transform:uppercase; margin-bottom:0.9rem;">
            Über Allianzen
        </div>
        <p>Eine Allianz verbindet mehrere Spieler zu einem Bund. Als <strong style="color:var(--text)">Leader</strong>
        hast du alle Rechte: Member aufnehmen, kicken, Rollen vergeben, Diplomatie führen und die Allianz auflösen.</p>
        <p style="margin-top:0.5rem;"><strong style="color:var(--accent)">Co-Leader</strong> dürfen fast alles –
        außer weitere Co-Leader ernennen oder die Allianz auflösen.</p>
        <p style="margin-top:0.5rem;"><strong style="color:#a78bfa">Fleet Commander</strong> können
        die Flottenbewegungen aller Member einsehen.</p>
    </div>

</div>

<!-- Allianzen beitreten -->
<?php if (!empty($allAlliances)): ?>
<div class="card" style="padding:0; overflow:hidden;">
    <div style="padding:0.9rem 1.1rem; font-size:0.7rem; font-weight:600;
                letter-spacing:0.08em; color:var(--text-muted); text-transform:uppercase;
                border-bottom:1px solid var(--border);">
        Bestehende Allianzen
    </div>
    <div class="table-wrap">
    <table style="width:100%;">
        <thead>
            <tr>
                <th style="width:70px;">TAG</th>
                <th>Name</th>
                <th style="text-align:center; width:100px;">Mitglieder</th>
                <th style="width:220px;">Beitreten</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($allAlliances as $al): ?>
        <tr>
            <td>
                <span style="font-family:monospace; font-size:0.82rem; font-weight:700;
                             color:var(--accent); background:rgba(74,158,255,0.1);
                             padding:0.15rem 0.45rem; border-radius:3px;">
                    [<?= htmlspecialchars($al['tag']) ?>]
                </span>
            </td>
            <td>
                <span style="font-weight:600;"><?= htmlspecialchars($al['name']) ?></span>
                <?php if (!empty($al['description'])): ?>
                <div style="font-size:0.75rem; color:var(--text-muted); margin-top:0.15rem;">
                    <?= htmlspecialchars(mb_substr($al['description'], 0, 80)) ?>…
                </div>
                <?php endif; ?>
            </td>
            <td style="text-align:center; font-size:0.82rem;"><?= $al['member_count'] ?></td>
            <td>
                <?php if (isset($myPendingIds[$al['id']])): ?>
                <span style="font-size:0.78rem; color:var(--text-muted); font-style:italic;">Anfrage ausstehend</span>
                <?php else: ?>
                <form method="post" action="<?= url('/game/'.$slug.'/alliance/apply/'.$al['id']) ?>"
                      style="display:flex; gap:0.4rem; align-items:center;">
                    <input type="text" name="message" maxlength="255"
                           placeholder="Kurze Nachricht (optional)"
                           style="flex:1; padding:0.35rem 0.6rem; background:var(--bg-input,rgba(255,255,255,0.05));
                                  border:1px solid var(--border); border-radius:4px; color:var(--text);
                                  font-size:0.78rem; min-width:0;">
                    <button type="submit"
                            style="padding:0.35rem 0.75rem; background:rgba(74,158,255,0.2);
                                   color:var(--accent); border:1px solid rgba(74,158,255,0.4);
                                   border-radius:4px; font-size:0.78rem; cursor:pointer; white-space:nowrap;">
                        Anfrage
                    </button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php else: ?>
<div class="card" style="text-align:center; padding:2rem; color:var(--text-muted);">
    Noch keine Allianzen vorhanden. Sei der Erste!
</div>
<?php endif; ?>

<?php else: ?>
<!-- ═══════════════════════════════════════════════════════════════════════════
     MITGLIED – Tabbed Interface
════════════════════════════════════════════════════════════════════════════ -->

<!-- Alliance Header -->
<div class="card" style="padding:0.9rem 1.1rem 0.8rem; margin-bottom:0;">
    <div style="display:flex; align-items:center; gap:1rem; flex-wrap:wrap;">
        <span style="font-family:monospace; font-size:1.2rem; font-weight:800;
                     color:var(--accent); background:rgba(74,158,255,0.1);
                     padding:0.2rem 0.7rem; border-radius:4px; letter-spacing:0.04em;">
            [<?= htmlspecialchars($alliance['tag']) ?>]
        </span>
        <span style="font-size:1.1rem; font-weight:700;"><?= htmlspecialchars($alliance['name']) ?></span>
        <span style="font-size:0.8rem; color:var(--text-muted);"><?= $memberCount ?> Mitglieder</span>
        <span style="margin-left:auto; font-size:0.78rem; padding:0.2rem 0.65rem;
                     border-radius:3px; font-weight:600;
                     color:<?= $roleColors[$myRole] ?? 'var(--text-dim)' ?>;
                     border:1px solid <?= $roleColors[$myRole] ?? 'var(--border)' ?>;
                     background:<?= $roleColors[$myRole] ?? 'transparent' ?>22;">
            <?= $roleLabels[$myRole] ?? $myRole ?>
        </span>
    </div>
</div>

<!-- Tabs -->
<?php
$tabs = ['overview' => '◈ Übersicht', 'members' => '♟ Mitglieder', 'diplomacy' => '⚖ Diplomatie'];
if ($canManage) $tabs['requests'] = '✉ Anfragen';
$tabs['fleets'] = '⚔ Flotten';
if (!empty($apOn)) { $tabs['projects'] = '🛰 Projekte'; $tabs['treasury'] = '💰 Kasse'; $tabs['history'] = '📜 Chronik'; }
?>
<div style="display:flex; gap:0; border-bottom:1px solid var(--border); margin-bottom:1.25rem; overflow-x:auto;">
    <?php foreach ($tabs as $key => $label): ?>
    <a href="<?= url('/game/'.$slug.'/alliance/'.$key) ?>"
       style="padding:0.65rem 1.1rem; font-size:0.82rem; text-decoration:none; white-space:nowrap;
              border-bottom:2px solid <?= $tab===$key?'var(--accent)':'transparent' ?>;
              color:<?= $tab===$key?'var(--accent)':'var(--text-dim)' ?>; transition:all 0.15s;">
        <?= $label ?>
    </a>
    <?php endforeach; ?>
</div>

<?php renderFlashMessages($error, $success); ?>

<?php if ($tab === 'overview'): ?>
<!-- ──────────────────────────────────────────────────────── TAB: ÜBERSICHT ── -->

<div class="alliance-2col">

    <!-- Beschreibung -->
    <div class="card">
        <div style="font-size:0.7rem; font-weight:600; letter-spacing:0.08em;
                    color:var(--text-muted); text-transform:uppercase; margin-bottom:0.75rem;">
            Beschreibung
        </div>
        <?php if (!empty($alliance['description'])): ?>
        <p style="color:var(--text-dim); font-size:0.85rem; line-height:1.6; white-space:pre-wrap;"><?= htmlspecialchars($alliance['description']) ?></p>
        <?php else: ?>
        <p style="color:var(--text-muted); font-style:italic; font-size:0.83rem;">Keine Beschreibung vorhanden.</p>
        <?php endif; ?>

        <?php if ($canManage): ?>
        <form method="post" action="<?= url('/game/'.$slug.'/alliance/edit') ?>" style="margin-top:1rem;">
            <textarea name="description" maxlength="1000" rows="4"
                      style="width:100%; padding:0.5rem 0.7rem; background:var(--bg-input,rgba(255,255,255,0.05));
                             border:1px solid var(--border); border-radius:4px; color:var(--text);
                             font-size:0.82rem; box-sizing:border-box; resize:vertical;"
                      placeholder="Beschreibung eingeben..."><?= htmlspecialchars($alliance['description'] ?? '') ?></textarea>
            <button type="submit"
                    style="margin-top:0.5rem; padding:0.45rem 0.9rem; background:rgba(74,158,255,0.2);
                           color:var(--accent); border:1px solid rgba(74,158,255,0.4);
                           border-radius:4px; font-size:0.82rem; cursor:pointer;">
                Speichern
            </button>
        </form>
        <?php endif; ?>
    </div>

    <!-- Info -->
    <div class="card">
        <div style="font-size:0.7rem; font-weight:600; letter-spacing:0.08em;
                    color:var(--text-muted); text-transform:uppercase; margin-bottom:0.75rem;">
            Info
        </div>
        <table class="alliance-info-table" style="width:100%; font-size:0.83rem; border-collapse:collapse;">
            <tr>
                <td style="padding:0.3rem 0; color:var(--text-muted); width:40%;">TAG</td>
                <td style="color:var(--accent); font-weight:700; font-family:monospace;">
                    [<?= htmlspecialchars($alliance['tag']) ?>]
                </td>
            </tr>
            <tr>
                <td style="padding:0.3rem 0; color:var(--text-muted);">Name</td>
                <td style="font-weight:600;"><?= htmlspecialchars($alliance['name']) ?></td>
            </tr>
            <tr>
                <td style="padding:0.3rem 0; color:var(--text-muted);">Mitglieder</td>
                <td><?= $memberCount ?></td>
            </tr>
            <tr>
                <td style="padding:0.3rem 0; color:var(--text-muted);">Gegründet</td>
                <td style="color:var(--text-dim);">
                    <?= date('d.m.Y', strtotime($alliance['created_at'])) ?>
                </td>
            </tr>
        </table>

        <!-- Aktionen -->
        <div style="margin-top:1.25rem; padding-top:1rem; border-top:1px solid var(--border);
                    display:flex; flex-direction:column; gap:0.5rem;">
            <?php if ($myRole !== 'founder'): ?>
            <form method="post" action="<?= url('/game/'.$slug.'/alliance/leave') ?>"
                  onsubmit="return confirm('Allianz wirklich verlassen?')">
                <button type="submit"
                        style="padding:0.45rem 0.9rem; background:rgba(239,68,68,0.1);
                               color:#f87171; border:1px solid rgba(239,68,68,0.3);
                               border-radius:4px; font-size:0.82rem; cursor:pointer;">
                    Allianz verlassen
                </button>
            </form>
            <?php endif; ?>

            <?php if ($canDissolve): ?>
            <div>
                <button onclick="document.getElementById('dissolve-modal').style.display='flex'"
                        style="padding:0.45rem 0.9rem; background:rgba(239,68,68,0.1);
                               color:#f87171; border:1px solid rgba(239,68,68,0.3);
                               border-radius:4px; font-size:0.82rem; cursor:pointer;">
                    Allianz auflösen
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php if ($canDissolve): ?>
<!-- Auflösen-Modal -->
<div id="dissolve-modal"
     style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.7);
            z-index:1000; align-items:center; justify-content:center;">
    <div style="background:var(--bg-card,#1a1a2e); border:1px solid rgba(239,68,68,0.4);
                border-radius:8px; padding:1.5rem; max-width:420px; width:90%;">
        <div style="font-size:1rem; font-weight:700; color:#f87171; margin-bottom:0.75rem;">
            Allianz auflösen
        </div>
        <p style="font-size:0.83rem; color:var(--text-dim); margin-bottom:1rem;">
            Diese Aktion ist unwiderruflich. Alle Mitgliedschaften und diplomatischen Beziehungen
            werden gelöscht. Gib den genauen Allianznamen zur Bestätigung ein:
        </p>
        <form method="post" action="<?= url('/game/'.$slug.'/alliance/dissolve') ?>">
            <input type="text" name="confirm" required
                   placeholder="<?= htmlspecialchars($alliance['name']) ?>"
                   style="width:100%; padding:0.5rem 0.7rem; background:var(--bg-input,rgba(255,255,255,0.05));
                          border:1px solid rgba(239,68,68,0.4); border-radius:4px; color:var(--text);
                          font-size:0.85rem; box-sizing:border-box; margin-bottom:0.75rem;">
            <div style="display:flex; gap:0.6rem;">
                <button type="submit"
                        style="padding:0.5rem 1rem; background:rgba(239,68,68,0.2);
                               color:#f87171; border:1px solid rgba(239,68,68,0.4);
                               border-radius:4px; font-size:0.84rem; cursor:pointer;">
                    Endgültig auflösen
                </button>
                <button type="button"
                        onclick="document.getElementById('dissolve-modal').style.display='none'"
                        style="padding:0.5rem 1rem; background:transparent;
                               color:var(--text-dim); border:1px solid var(--border);
                               border-radius:4px; font-size:0.84rem; cursor:pointer;">
                    Abbrechen
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($apOn)) { $apPart = 'overview'; require ROOT . '/src/Views/game/partials/alliance_ap.php'; } ?>

<?php elseif ($tab === 'members'): ?>
<!-- ────────────────────────────────────────────────────── TAB: MITGLIEDER ── -->

<?php if (empty($members)): ?>
<div class="card" style="text-align:center; color:var(--text-muted); padding:2rem;">Keine Mitglieder.</div>
<?php else: ?>
<div class="card" style="padding:0; overflow:hidden;">
<div class="table-wrap">
<table style="width:100%;">
    <thead>
        <tr>
            <th>Spieler</th>
            <th style="text-align:center; width:70px;">Koord.</th>
            <th style="text-align:center;">Rolle</th>
            <th style="text-align:right;">Punkte</th>
            <th style="text-align:right; width:120px;">Beigetreten</th>
            <?php if ($canManage): ?><th style="width:200px;">Aktion</th><?php endif; ?>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($members as $i => $m):
        $isMe = $m['player_id'] === $player['id'];
        $bgRow = $isMe ? 'background:rgba(74,158,255,0.07);' : ($i%2===1?'background:rgba(255,255,255,0.015);':'');
        $rColor = $roleColors[$m['role']] ?? 'var(--text-dim)';
    ?>
    <?php
    $mIsOnline   = !empty($m['last_active']) && strtotime($m['last_active']) > time() - 300;
    $mOnVacation = !empty($m['vacation_started_at'])
        || (!empty($m['vacation_until']) && strtotime($m['vacation_until']) > time());
    $mOnDeletion = !empty($m['deletion_at']);
    $mName       = htmlspecialchars($m['player_name'] ?? '—');
    if ($mOnDeletion)     $mName = '{' . $mName . '}';
    elseif ($mOnVacation) $mName = '(' . $mName . ')';
    ?>
    <tr style="<?= $bgRow ?>">
        <td style="font-weight:<?= $isMe?'700':'400' ?>;">
            <span style="color:var(--race-<?= $m['race'] ?>);">◆</span>
            <?= $mName ?><?php if ($mIsOnline): ?><span style="color:var(--neon-green); font-weight:700; margin-left:0.15rem;" title="Online">*</span><?php endif; ?>
            <?php if ($isMe): ?><span style="font-size:0.68rem; color:var(--accent); margin-left:0.3rem;">◀ Du</span><?php endif; ?>
        </td>
        <td style="text-align:center;">
            <span class="coord-badge" style="font-size:0.72rem;">
                <?= ($m['sector_num'] ?? '?') . ':' . ($m['system_number'] ?? '?') ?>
            </span>
        </td>
        <td style="text-align:center;">
            <span style="font-size:0.75rem; font-weight:600; color:<?= $rColor ?>;
                         border:1px solid <?= $rColor ?>44; padding:0.1rem 0.45rem; border-radius:3px;">
                <?= $roleLabels[$m['role']] ?? $m['role'] ?>
            </span>
        </td>
        <td style="text-align:right; color:var(--gold); font-weight:600;"><?= number_format($m['points']) ?></td>
        <td style="text-align:right; font-size:0.78rem; color:var(--text-muted);">
            <?= date('d.m.Y', strtotime($m['joined_at'])) ?>
        </td>
        <?php if ($canManage): ?>
        <td>
            <?php
            $canKickTarget = $m['role'] !== 'founder' && !$isMe
                && !($myRole === 'co_leader' && in_array($m['role'], ['founder','co_leader']));
            $canRoleTarget = $m['role'] !== 'founder' && !$isMe
                && !($myRole === 'co_leader' && $m['role'] === 'co_leader');
            ?>
            <?php if ($canKickTarget || $canRoleTarget): ?>
            <div style="display:flex; gap:0.35rem; align-items:center; flex-wrap:wrap;">
                <?php if ($canRoleTarget): ?>
                <form method="post" action="<?= url('/game/'.$slug.'/alliance/role/'.$m['player_id']) ?>">
                    <select name="role" onchange="this.form.submit()"
                            style="padding:0.3rem 0.5rem; background:var(--bg-input,rgba(255,255,255,0.05));
                                   border:1px solid var(--border); border-radius:3px; color:var(--text);
                                   font-size:0.76rem; cursor:pointer;">
                        <?php
                        $roleOpts = ['member' => 'Member', 'fleet_admin' => 'Fleet Commander'];
                        if ($myRole === 'founder') $roleOpts['co_leader'] = 'Co-Leader';
                        foreach ($roleOpts as $rv => $rl): ?>
                        <option value="<?= $rv ?>" <?= $m['role']===$rv?'selected':'' ?>><?= $rl ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <?php endif; ?>
                <?php if ($canKickTarget): ?>
                <form method="post" action="<?= url('/game/'.$slug.'/alliance/kick/'.$m['player_id']) ?>"
                      onsubmit="return confirm('<?= htmlspecialchars($m['player_name']) ?> wirklich kicken?')">
                    <button type="submit"
                            style="padding:0.3rem 0.55rem; background:rgba(239,68,68,0.1);
                                   color:#f87171; border:1px solid rgba(239,68,68,0.3);
                                   border-radius:3px; font-size:0.76rem; cursor:pointer;">
                        Kicken
                    </button>
                </form>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <span style="font-size:0.76rem; color:var(--text-muted);">—</span>
            <?php endif; ?>
        </td>
        <?php endif; ?>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
</div>
<?php endif; ?>


<?php elseif ($tab === 'requests' && $canManage): ?>
<!-- ──────────────────────────────────────────────────── TAB: ANFRAGEN ── -->

<?php if (empty($requests)): ?>
<div class="card" style="text-align:center; color:var(--text-muted); padding:2rem; font-size:0.85rem;">
    Keine offenen Beitrittsanfragen.
</div>
<?php else: ?>
<div class="card" style="padding:0; overflow:hidden;">
<div class="table-wrap">
<table style="width:100%;">
    <thead>
        <tr>
            <th>Spieler</th>
            <th style="text-align:right;">Punkte</th>
            <th>Nachricht</th>
            <th style="text-align:right; width:110px;">Datum</th>
            <th style="width:160px;">Aktion</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($requests as $i => $r): ?>
    <tr style="<?= $i%2===1?'background:rgba(255,255,255,0.015);':'' ?>">
        <td style="font-weight:600;">
            <span style="color:var(--race-<?= $r['race'] ?>);">◆</span>
            <?= htmlspecialchars($r['player_name']) ?>
        </td>
        <td style="text-align:right; color:var(--gold);"><?= number_format($r['points']) ?></td>
        <td style="font-size:0.8rem; color:var(--text-dim);">
            <?= $r['message'] ? htmlspecialchars($r['message']) : '<em style="color:var(--text-muted)">—</em>' ?>
        </td>
        <td style="text-align:right; font-size:0.78rem; color:var(--text-muted);">
            <?= date('d.m.Y', strtotime($r['created_at'])) ?>
        </td>
        <td>
            <div style="display:flex; gap:0.35rem;">
                <form method="post" action="<?= url('/game/'.$slug.'/alliance/apply-action') ?>">
                    <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
                    <input type="hidden" name="action" value="accept">
                    <button type="submit"
                            style="padding:0.3rem 0.65rem; background:rgba(34,197,94,0.15);
                                   color:#4ade80; border:1px solid rgba(34,197,94,0.3);
                                   border-radius:3px; font-size:0.78rem; cursor:pointer;">
                        Annehmen
                    </button>
                </form>
                <form method="post" action="<?= url('/game/'.$slug.'/alliance/apply-action') ?>">
                    <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
                    <input type="hidden" name="action" value="reject">
                    <button type="submit"
                            style="padding:0.3rem 0.65rem; background:rgba(239,68,68,0.1);
                                   color:#f87171; border:1px solid rgba(239,68,68,0.3);
                                   border-radius:3px; font-size:0.78rem; cursor:pointer;">
                        Ablehnen
                    </button>
                </form>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
</div>
<?php endif; ?>


<?php elseif ($tab === 'diplomacy'): ?>
<!-- ────────────────────────────────────────────────────── TAB: DIPLOMATIE ── -->

<!-- Aktive Bündnisse -->
<?php $activeTreaties = array_filter($outgoing, fn($r) => $r['type']==='treaty' && $r['accepted']==1);
      $activeTreaties = array_merge($activeTreaties,
          array_filter($incoming, fn($r) => $r['type']==='treaty' && $r['accepted']==1));
?>
<?php if (!empty($activeTreaties)): ?>
<div class="card" style="padding:0; overflow:hidden; margin-bottom:1rem;">
    <div style="padding:0.75rem 1rem; font-size:0.7rem; font-weight:600;
                letter-spacing:0.08em; color:#4ade80; text-transform:uppercase;
                border-bottom:1px solid var(--border); background:rgba(34,197,94,0.05);">
        ◆ Aktive Bündnisse
    </div>
    <div class="table-wrap">
    <table style="width:100%;">
        <thead><tr>
            <th>Allianz</th><th>Geschlossen von</th><th style="text-align:right;">Datum</th>
            <?php if ($canManage): ?><th style="width:120px;"></th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($activeTreaties as $i => $d): ?>
        <tr style="<?= $i%2===1?'background:rgba(255,255,255,0.015);':'' ?>">
            <td>
                <span style="font-family:monospace; font-size:0.8rem; color:#4ade80;
                             background:rgba(34,197,94,0.1); padding:0.1rem 0.4rem; border-radius:3px;">
                    [<?= htmlspecialchars($d['target_tag']) ?>]
                </span>
                <?= htmlspecialchars($d['target_name']) ?>
            </td>
            <td style="font-size:0.8rem; color:var(--text-dim);"><?= htmlspecialchars($d['initiator_name']) ?></td>
            <td style="text-align:right; font-size:0.78rem; color:var(--text-muted);">
                <?= date('d.m.Y', strtotime($d['created_at'])) ?>
            </td>
            <?php if ($canManage): ?>
            <td>
                <form method="post" action="<?= url('/game/'.$slug.'/alliance/diplomacy-end/'.$d['id']) ?>"
                      onsubmit="return confirm('Bündnis wirklich beenden?')">
                    <button type="submit"
                            style="padding:0.3rem 0.6rem; background:rgba(239,68,68,0.1);
                                   color:#f87171; border:1px solid rgba(239,68,68,0.3);
                                   border-radius:3px; font-size:0.76rem; cursor:pointer;">
                        Beenden
                    </button>
                </form>
            </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<!-- Ausstehende Bündnisanfragen (ausgehend) -->
<?php $pendingOut = array_filter($outgoing, fn($r) => $r['type']==='treaty' && $r['accepted']==0); ?>
<?php if (!empty($pendingOut)): ?>
<div class="card" style="padding:0; overflow:hidden; margin-bottom:1rem;">
    <div style="padding:0.75rem 1rem; font-size:0.7rem; font-weight:600;
                letter-spacing:0.08em; color:var(--text-muted); text-transform:uppercase;
                border-bottom:1px solid var(--border);">
        ⏳ Ausstehende Bündnisanfragen (ausgehend)
    </div>
    <div class="table-wrap">
    <table style="width:100%;">
        <thead><tr>
            <th>An</th><th>Von</th><th style="text-align:right;">Datum</th>
            <?php if ($canManage): ?><th style="width:120px;"></th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($pendingOut as $d): ?>
        <tr>
            <td>
                <span style="font-family:monospace; font-size:0.8rem; color:var(--text-muted);
                             padding:0.1rem 0.4rem; border-radius:3px; border:1px solid var(--border);">
                    [<?= htmlspecialchars($d['target_tag']) ?>]
                </span>
                <?= htmlspecialchars($d['target_name']) ?>
            </td>
            <td style="font-size:0.8rem; color:var(--text-dim);"><?= htmlspecialchars($d['initiator_name']) ?></td>
            <td style="text-align:right; font-size:0.78rem; color:var(--text-muted);">
                <?= date('d.m.Y', strtotime($d['created_at'])) ?>
            </td>
            <?php if ($canManage): ?>
            <td>
                <form method="post" action="<?= url('/game/'.$slug.'/alliance/diplomacy-end/'.$d['id']) ?>">
                    <button type="submit"
                            style="padding:0.3rem 0.6rem; background:rgba(239,68,68,0.1);
                                   color:#f87171; border:1px solid rgba(239,68,68,0.3);
                                   border-radius:3px; font-size:0.76rem; cursor:pointer;">
                        Zurückziehen
                    </button>
                </form>
            </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<!-- Eingehende Bündnisanfragen -->
<?php $pendingIn = array_filter($incoming, fn($r) => $r['type']==='treaty' && $r['accepted']==0); ?>
<?php if (!empty($pendingIn)): ?>
<div class="card" style="padding:0; overflow:hidden; margin-bottom:1rem;">
    <div style="padding:0.75rem 1rem; font-size:0.7rem; font-weight:600;
                letter-spacing:0.08em; color:var(--accent); text-transform:uppercase;
                border-bottom:1px solid var(--border); background:rgba(74,158,255,0.04);">
        ✉ Eingehende Bündnisanfragen
    </div>
    <div class="table-wrap">
    <table style="width:100%;">
        <thead><tr>
            <th>Von</th><th>Initiator</th><th style="text-align:right;">Datum</th>
            <?php if ($canManage): ?><th style="width:160px;"></th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($pendingIn as $d): ?>
        <tr>
            <td>
                <span style="font-family:monospace; font-size:0.8rem; color:var(--accent);
                             background:rgba(74,158,255,0.1); padding:0.1rem 0.4rem; border-radius:3px;">
                    [<?= htmlspecialchars($d['target_tag']) ?>]
                </span>
                <?= htmlspecialchars($d['target_name']) ?>
            </td>
            <td style="font-size:0.8rem; color:var(--text-dim);"><?= htmlspecialchars($d['initiator_name']) ?></td>
            <td style="text-align:right; font-size:0.78rem; color:var(--text-muted);">
                <?= date('d.m.Y', strtotime($d['created_at'])) ?>
            </td>
            <?php if ($canManage): ?>
            <td>
                <div style="display:flex; gap:0.35rem;">
                    <form method="post" action="<?= url('/game/'.$slug.'/alliance/treaty-accept/'.$d['id']) ?>">
                        <button type="submit"
                                style="padding:0.3rem 0.6rem; background:rgba(34,197,94,0.15);
                                       color:#4ade80; border:1px solid rgba(34,197,94,0.3);
                                       border-radius:3px; font-size:0.76rem; cursor:pointer;">
                            Annehmen
                        </button>
                    </form>
                    <form method="post" action="<?= url('/game/'.$slug.'/alliance/diplomacy-end/'.$d['id']) ?>">
                        <button type="submit"
                                style="padding:0.3rem 0.6rem; background:rgba(239,68,68,0.1);
                                       color:#f87171; border:1px solid rgba(239,68,68,0.3);
                                       border-radius:3px; font-size:0.76rem; cursor:pointer;">
                            Ablehnen
                        </button>
                    </form>
                </div>
            </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<!-- Kriege -->
<?php
$wars = array_merge(
    array_filter($outgoing, fn($r) => $r['type']==='war'),
    array_filter($incoming, fn($r) => $r['type']==='war')
);
$myAllianceId = $alliance['id'] ?? 0;
?>
<?php if (!empty($wars)): ?>
<div class="card" style="padding:0; overflow:hidden; margin-bottom:1rem;">
    <div style="padding:0.75rem 1rem; font-size:0.7rem; font-weight:600;
                letter-spacing:0.08em; color:#f87171; text-transform:uppercase;
                border-bottom:1px solid var(--border); background:rgba(239,68,68,0.05);">
        ⚔ Kriege
    </div>
    <div class="table-wrap">
    <table style="width:100%;">
        <thead><tr>
            <th>Gegner</th><th>Erklärt von</th><th style="text-align:right;">Datum</th>
            <?php if ($canManage): ?><th style="width:180px;"></th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($wars as $i => $d): ?>
        <?php
            $peaceBy       = $d['peace_requested_by'] ? (int)$d['peace_requested_by'] : null;
            $iRequested    = $peaceBy === $myAllianceId;
            $theyRequested = $peaceBy !== null && !$iRequested;
        ?>
        <tr style="<?= $i%2===1?'background:rgba(255,255,255,0.015);':'' ?>">
            <td>
                <span style="font-family:monospace; font-size:0.8rem; color:#f87171;
                             background:rgba(239,68,68,0.1); padding:0.1rem 0.4rem; border-radius:3px;">
                    [<?= htmlspecialchars($d['target_tag']) ?>]
                </span>
                <?= htmlspecialchars($d['target_name']) ?>
                <?php if ($theyRequested): ?>
                    <span style="font-size:0.72rem; color:#4ade80; margin-left:0.4rem;">🕊 Friedensangebot</span>
                <?php endif; ?>
            </td>
            <td style="font-size:0.8rem; color:var(--text-dim);"><?= htmlspecialchars($d['initiator_name']) ?></td>
            <td style="text-align:right; font-size:0.78rem; color:var(--text-muted);">
                <?= date('d.m.Y', strtotime($d['created_at'])) ?>
            </td>
            <?php if ($canManage): ?>
            <td>
                <?php if ($iRequested): ?>
                    <span style="font-size:0.76rem; color:var(--text-muted); padding:0.3rem 0.6rem;">
                        🕊 Angebot ausstehend…
                    </span>
                <?php elseif ($theyRequested): ?>
                    <div style="display:flex; gap:0.4rem;">
                        <form method="post" action="<?= url('/game/'.$slug.'/alliance/diplomacy-end/'.$d['id']) ?>">
                            <button type="submit"
                                    style="padding:0.3rem 0.6rem; background:rgba(74,222,128,0.12);
                                           color:#4ade80; border:1px solid rgba(74,222,128,0.35);
                                           border-radius:3px; font-size:0.76rem; cursor:pointer;">
                                ✓ Annehmen
                            </button>
                        </form>
                        <form method="post" action="<?= url('/game/'.$slug.'/alliance/peace-reject/'.$d['id']) ?>">
                            <button type="submit"
                                    style="padding:0.3rem 0.6rem; background:rgba(239,68,68,0.1);
                                           color:#f87171; border:1px solid rgba(239,68,68,0.3);
                                           border-radius:3px; font-size:0.76rem; cursor:pointer;">
                                ✗ Ablehnen
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <form method="post" action="<?= url('/game/'.$slug.'/alliance/diplomacy-end/'.$d['id']) ?>">
                        <button type="submit"
                                style="padding:0.3rem 0.6rem; background:rgba(239,68,68,0.1);
                                       color:#f87171; border:1px solid rgba(239,68,68,0.3);
                                       border-radius:3px; font-size:0.76rem; cursor:pointer;">
                            🕊 Frieden anbieten
                        </button>
                    </form>
                <?php endif; ?>
            </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<?php if (empty($activeTreaties) && empty($pendingOut) && empty($pendingIn) && empty($wars)): ?>
<div class="card" style="text-align:center; color:var(--text-muted); padding:2rem; font-size:0.85rem;">
    Keine aktiven diplomatischen Beziehungen.
</div>
<?php endif; ?>

<!-- Neue Diplomatie -->
<?php if ($canManage && !empty($otherAlliances)): ?>
<div class="card" style="margin-top:1rem;">
    <div style="font-size:0.7rem; font-weight:600; letter-spacing:0.08em;
                color:var(--text-muted); text-transform:uppercase; margin-bottom:0.9rem;">
        Neue Aktion
    </div>
    <div class="alliance-2col-narrow">
        <!-- Bündnis vorschlagen -->
        <div>
            <div style="font-size:0.8rem; color:var(--text-dim); margin-bottom:0.5rem;">Bündnis vorschlagen</div>
            <form method="post" id="form-treaty" style="display:flex; gap:0.5rem; align-items:center;">
                <select name="_target_id" id="treaty-select"
                        style="flex:1; padding:0.45rem 0.6rem; background:var(--bg-input,rgba(255,255,255,0.05));
                               border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.82rem;">
                    <option value="">Allianz wählen…</option>
                    <?php foreach ($otherAlliances as $oa): ?>
                    <option value="<?= $oa['id'] ?>">[<?= htmlspecialchars($oa['tag']) ?>] <?= htmlspecialchars($oa['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button"
                        onclick="submitDiplomacy('treaty')"
                        style="padding:0.45rem 0.9rem; background:rgba(34,197,94,0.15);
                               color:#4ade80; border:1px solid rgba(34,197,94,0.3);
                               border-radius:4px; font-size:0.82rem; cursor:pointer;">
                    Vorschlagen
                </button>
            </form>
        </div>
        <!-- Krieg erklären -->
        <div>
            <div style="font-size:0.8rem; color:var(--text-dim); margin-bottom:0.5rem;">Krieg erklären</div>
            <form method="post" id="form-war" style="display:flex; gap:0.5rem; align-items:center;">
                <select name="_target_id" id="war-select"
                        style="flex:1; padding:0.45rem 0.6rem; background:var(--bg-input,rgba(255,255,255,0.05));
                               border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.82rem;">
                    <option value="">Allianz wählen…</option>
                    <?php foreach ($otherAlliances as $oa): ?>
                    <option value="<?= $oa['id'] ?>">[<?= htmlspecialchars($oa['tag']) ?>] <?= htmlspecialchars($oa['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button"
                        onclick="submitDiplomacy('war')"
                        style="padding:0.45rem 0.9rem; background:rgba(239,68,68,0.1);
                               color:#f87171; border:1px solid rgba(239,68,68,0.3);
                               border-radius:4px; font-size:0.82rem; cursor:pointer;">
                    Krieg erklären
                </button>
            </form>
        </div>
    </div>
</div>
<script>
function submitDiplomacy(type) {
    const select = document.getElementById(type + '-select');
    const id = select.value;
    if (!id) { alert('Bitte eine Allianz auswählen.'); return; }
    const msg = type === 'war'
        ? 'Krieg wirklich erklären?'
        : 'Bündnisanfrage senden?';
    if (!confirm(msg)) return;
    const base = '<?= url('/game/'.$slug.'/alliance/') ?>';
    const action = type === 'war' ? 'war/' : 'treaty/';
    const form = document.getElementById('form-' + type);
    form.action = base + action + id;
    form.submit();
}
</script>
<?php endif; ?>


<?php elseif ($tab === 'fleets'): ?>
<!-- ──────────────────────────────────────── TAB: ALLIANZFLOTTENSTATUS (wie ally_fleet.php) ── -->
<?php
$flFmt    = fn($n) => number_format((int)$n, 0, ',', '.');
$flStates = [
    'attack'  => ['Angriff',      'var(--red)'],
    'defend'  => ['Verteidigung', 'var(--neon-green, #2ecc71)'],
    'return'  => ['Rückflug',     'var(--gold)'],
    'mission' => ['Mission',      '#a78bfa'],
    'home'    => ['Stationiert',  'var(--text)'],
];
$raceNamesAll = array_map(fn($r) => $r['name'] ?? '', $allRaces ?? (require ROOT . '/config/races.php'));
?>
<div class="card" style="margin-bottom:1rem;">
    <div class="section-title" style="margin-bottom:0.75rem;">Allianzflottenstatus</div>
    <div class="ally-fl-summen">
        <?php foreach (['attack' => 'Angriffsflotten', 'defend' => 'Verteidigungsflotten', 'return' => 'Zurückkehrende Flotten', 'mission' => 'Auf Mission', 'home' => 'Stationierte Flotten'] as $k => $l): ?>
        <div><span class="mh-lbl"><?= $l ?></span><b style="color:<?= $flStates[$k][1] ?>;"><?= $flFmt($fleetTotals[$k]) ?></b></div>
        <?php endforeach; ?>
        <div class="ally-fl-gesamt"><span class="mh-lbl">Flotten gesamt</span><b><?= $flFmt($fleetTotals['all']) ?></b></div>
    </div>
</div>

<?php if ($fleetDetails): ?>
<div class="card" style="padding:0; overflow:hidden;">
<div class="table-wrap">
<table class="ally-fl-tabelle">
    <thead>
        <tr>
            <th style="text-align:left;">Name</th>
            <th style="text-align:center;" title="Rasse">R</th>
            <th style="text-align:center;">Koords</th>
            <th>Heimat</th>
            <th>Flotte I</th>
            <th>Flotte II</th>
            <th>Flotte III</th>
            <th>Gesamt</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($fleetRows as $i => $r): $m = $r['member']; ?>
    <tr style="<?= $i % 2 ? 'background:rgba(255,255,255,0.015);' : '' ?>">
        <td style="font-weight:600;"><?= htmlspecialchars($m['player_name']) ?></td>
        <td style="text-align:center;"><span style="color:var(--race-<?= htmlspecialchars($m['race']) ?>);" title="<?= htmlspecialchars($raceNamesAll[$m['race']] ?? $m['race']) ?>">◆</span></td>
        <td style="text-align:center;"><span class="coord-badge" style="font-size:0.72rem;"><?= ($m['sector_num'] ?? '?') . ':' . ($m['system_number'] ?? '?') ?></span></td>
        <?php foreach ($r['cells'] as $c): ?>
        <td style="color:<?= $flStates[$c['state']][1] ?>;" title="<?= $flStates[$c['state']][0] ?>">
            <?= $flFmt($c['size']) ?><?php if ($c['time'] !== null): ?><small>(<?= (int)$c['time'] ?>)</small><?php endif; ?>
        </td>
        <?php endforeach; ?>
        <td style="font-weight:700; color:var(--accent);"><?= $flFmt($r['total']) ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<div class="ally-fl-legende">
    <span class="mh-lbl">Legende</span>
    <?php foreach ($flStates as [$l, $col]): ?><span style="color:<?= $col ?>; border-color:<?= $col ?>;"><?= $l ?></span><?php endforeach; ?>
    <span>(Zeit des Auftrags in KT)</span>
</div>
</div>
<?php else: ?>
<div class="text-muted text-sm" style="margin-top:0.5rem;">Die einzelnen Flotten der Mitglieder sehen nur Leader, Co-Leader und Fleet Commander.</div>
<?php endif; ?>

<?php elseif (in_array($tab, ['projects', 'treasury', 'history'], true)): ?>
<?php $apPart = $tab; require ROOT . '/src/Views/game/partials/alliance_ap.php'; ?>

<?php endif; ?>
<!-- ────────────────────────────────────────────────────────────────────────── -->
<?php endif; // $isInAlliance ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
