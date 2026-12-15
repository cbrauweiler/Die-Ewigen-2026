<?php
/**
 * Server-Kachel im Portal (Produktiv- und Entwicklungsserver).
 * Erwartet: $srv, $memberships, $serverStats, $resetWarn, $playerStatus
 */
$isDev    = $srv['type'] === 'dev';
$isMember = $memberships[$srv['id']] ?? false;
$cfg      = (new \DieEwigen\Models\Server())->config($srv['id']);
$wtMin    = (int)($cfg['wt_interval'] ?? 60);
$ktMin    = (int)($cfg['kt_interval'] ?? 15);
$speed    = (float)($cfg['speed_factor'] ?? 1.0);
$maxP     = (int)($cfg['sector_count'] ?? 5) * (int)($cfg['systems_per_sector'] ?? 100);

// Rundenstatus + geplanter Start (Rundenstart bzw. Battleround-Start in der Zukunft)
$brActive   = !empty($srv['battleround_active']);
$fmtDt      = fn(?string $dt) => $dt ? date('d.m.Y H:i', strtotime($dt)) : null;
$future     = fn(?string $dt) => $dt && strtotime($dt) > time();
$planned    = [];
if ($future($srv['next_round_start_at'] ?? null))  $planned[] = ['Neue Runde startet', $srv['next_round_start_at']];
if ($future($srv['battleround_start_at'] ?? null)) $planned[] = ['Battleround startet', $srv['battleround_start_at']];
usort($planned, fn($a, $b) => strtotime($a[1]) <=> strtotime($b[1]));
?>
<div class="server-card<?= $isDev ? ' type-dev' : '' ?>">
    <div class="server-header">
        <div>
            <div class="server-name"><?= htmlspecialchars($srv['name']) ?></div>
            <div class="server-galaxy">Galaxie: <?= htmlspecialchars($srv['galaxy_name']) ?></div>
        </div>
        <div class="server-badges">
            <?php if ($isDev): ?>
            <span class="badge badge-dev">Dev</span>
        <?php else: ?>
            <span class="badge badge-prod">Prod</span>
        <?php endif; ?>
            <?php if ($srv['status'] === 'active'): ?>
                <span class="badge badge-active">Aktiv</span>
            <?php elseif ($srv['status'] === 'maintenance'): ?>
                <span class="badge badge-maint">Wartung</span>
            <?php else: ?>
                <span class="badge badge-closed">Geschlossen</span>
            <?php endif; ?>
            <?php if ($isMember): ?>
                <span class="badge badge-member">Beigetreten</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="server-stats">
        <div class="stat-item">
            <span class="stat-label">Wirtschaftstick</span>
            <span class="stat-value"><?= $wtMin ?> Min.</span>
        </div>
        <div class="stat-item">
            <span class="stat-label">Kampftick</span>
            <span class="stat-value"><?= $ktMin ?> Min.</span>
        </div>
        <div class="stat-item">
            <span class="stat-label">Geschwindigkeit</span>
            <span class="stat-value<?= $isDev ? ' text-gold' : '' ?>"><?= $speed ?>x</span>
        </div>
        <div class="stat-item">
            <span class="stat-label">Spieler</span>
            <span class="stat-value"><?= ($serverStats[$srv['id']]['playerCount'] ?? 0) ?> / <?= $maxP ?></span>
        </div>
        <div class="stat-item">
            <span class="stat-label">Registrierung</span>
            <span class="stat-value">
                <?php if ($srv['registration'] === 'open'): ?>
                    <span class="text-green">Offen</span>
                <?php elseif ($srv['registration'] === 'invite'): ?>
                    <span class="text-gold">Einladung</span>
                <?php else: ?>
                    <span class="text-red">Geschlossen</span>
                <?php endif; ?>
            </span>
        </div>
        <div class="stat-item">
            <span class="stat-label">Runde</span>
            <span class="stat-value" style="color:<?= $brActive ? 'var(--gold)' : 'var(--accent)' ?>;">
                <?= $brActive ? '⚔ Battleround' : 'Normal' ?>
            </span>
        </div>
        <?php
        $npcInfo    = \DieEwigen\Core\ServerInfo::npcs($cfg, (int)($serverStats[$srv['id']]['npcCount'] ?? 0));
        $combatInfo = \DieEwigen\Core\ServerInfo::combat($cfg, (int)$srv['id']);
        ?>
        <div class="stat-item">
            <span class="stat-label">NPCs</span>
            <?php if ($npcInfo['active']): ?>
            <span class="stat-value"><?= $npcInfo['count'] ?> · <?= htmlspecialchars($npcInfo['difficulty']) ?></span>
            <span class="stat-sub">Angriffe: <?= $npcInfo['attacks'] ?></span>
            <?php else: ?>
            <span class="stat-value">Keine</span>
            <?php endif; ?>
        </div>
        <div class="stat-item">
            <span class="stat-label">Kampfsystem</span>
            <span class="stat-value" title="<?= htmlspecialchars($combatInfo['hint']) ?>"><?= $combatInfo['mode'] ?></span>
            <span class="stat-sub" title="<?= htmlspecialchars($combatInfo['values_hint']) ?>">Werte: <?= htmlspecialchars($combatInfo['values']) ?></span>
        </div>
    </div>
    <?php if ($planned): ?>
    <div style="margin-top:0.75rem; padding:0.6rem 0.75rem; background:rgba(var(--accent-rgb),0.08);
                border:1px solid rgba(var(--accent-rgb),0.4); border-radius:4px; font-size:0.8rem;
                color:var(--accent); line-height:1.5;">
        <?php foreach ($planned as [$label, $at]): ?>
            <div><strong>⏳ <?= $label ?></strong> am <?= $fmtDt($at) ?> Uhr</div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php
    $stats = $serverStats[$srv['id']] ?? [];
    $victoryMode  = $cfg['victory_mode']  ?? 'points';
    $victoryValue = (int)($cfg['victory_value'] ?? 0);
    $playedWt     = (int)($stats['playedWt'] ?? 0);
    $topPlayers   = $stats['topPlayers'] ?? [];
    ?>
    <div style="margin-top:0.5rem; padding-top:0.5rem; border-top:1px solid var(--border);">
        <div class="server-stats">
            <div class="stat-item">
                <span class="stat-label">Siegbedingung</span>
                <span class="stat-value">
                    <?php if ($victoryValue <= 0): ?>
                        <span style="color:var(--text-muted);">—</span>
                    <?php elseif ($victoryMode === 'ticks'): ?>
                        <?= number_format($victoryValue) ?> WT
                    <?php else: ?>
                        <?= number_format($victoryValue) ?> Pkt
                    <?php endif; ?>
                </span>
            </div>
            <div class="stat-item">
                <span class="stat-label">Gespielte WT</span>
                <span class="stat-value"><?= number_format($playedWt) ?><?php if ($victoryValue > 0 && $victoryMode === 'ticks'): ?> <span style="font-size:0.7rem; color:var(--text-muted);">/ <?= number_format($victoryValue) ?></span><?php endif; ?></span>
            </div>
        </div>
        <?php if (!empty($topPlayers)): ?>
        <div style="margin-top:0.6rem;">
            <div class="stat-label" style="margin-bottom:0.25rem;">Top 3</div>
            <ol style="margin:0; padding-left:1.2rem; font-size:0.85rem; color:var(--text-primary);">
                <?php foreach ($topPlayers as $tp): ?>
                <li style="display:flex; justify-content:space-between; gap:0.5rem;">
                    <span><?= htmlspecialchars($tp['player_name']) ?></span>
                    <span style="color:var(--gold);"><?= number_format((int)$tp['points']) ?> Pkt</span>
                </li>
                <?php endforeach; ?>
            </ol>
        </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($resetWarn[$srv['id']])): ?>
    <div style="margin-top:0.75rem; padding:0.6rem 0.75rem; background:rgba(245,158,11,0.1);
                border:1px solid rgba(245,158,11,0.45); border-radius:4px; font-size:0.8rem;
                color:#fbbf24; line-height:1.5;">
        <strong>⏳ Rundenneustart am <?= date('d.m.Y H:i', strtotime($resetWarn[$srv['id']])) ?></strong><br>
        Dein Spieler war länger nicht aktiv und wird nicht in die neue Runde übernommen.
        Betritt den Server vorher einmal, damit er erhalten bleibt.
    </div>
    <?php endif; ?>

    <?php
    // Pause-Status (Urlaub/Löschmodus) als auffälligen Banner anzeigen.
    // Solange ein Modus aktiv ist, kann der Server NICHT betreten werden —
    // der "Spielen →"-Button wird unten durch die Abbruch-Aktion ersetzt.
    $ps = $playerStatus[$srv['id']] ?? null;
    $isPaused = false;
    if ($ps):
        $vacStart = $ps['vacation_started_at'] ?? null;
        $delAt    = $ps['deletion_at']         ?? null;
        $vacInactive = !empty($vacStart) && !empty($ps['vacation_inactive']) && empty($delAt);
        // Urlaub wegen Inaktivität sperrt nicht: er endet beim Betreten des Servers
        $isPaused = (!empty($vacStart) && !$vacInactive) || !empty($delAt);
        if ($vacInactive):
    ?>
    <div style="margin-top:0.75rem; padding:0.6rem 0.75rem; background:rgba(74,158,255,0.08);
                border:1px solid rgba(74,158,255,0.4); border-radius:4px; font-size:0.8rem;
                color:var(--accent); line-height:1.5;">
        <strong>🌴 Urlaubsmodus wegen Inaktivität</strong> seit <?= date('d.m.Y H:i', strtotime($vacStart)) ?>.<br>
        Dein System wurde nach Sektor 1 verschoben. Der Urlaubsmodus endet, sobald du den Server betrittst.
    </div>
    <?php elseif ($delAt):
            $relocAt    = strtotime($delAt) + 86400;
            $finalAt    = strtotime($delAt) + 7 * 86400;
            $delEndable = strtotime($delAt) + 86400; // gleiche Mindestlaufzeit wie Urlaub
            $delCanEnd  = time() >= $delEndable;
    ?>
    <div style="margin-top:0.75rem; padding:0.6rem 0.75rem; background:rgba(239,68,68,0.1);
                border:1px solid rgba(239,68,68,0.4); border-radius:4px; font-size:0.8rem;
                color:#f87171; line-height:1.5;">
        <strong>⚠ Löschmodus aktiv</strong> seit <?= date('d.m.Y H:i', strtotime($delAt)) ?>.<br>
        Sektor-1-Verschiebung am <?= date('d.m.Y H:i', $relocAt) ?>.<br>
        Endgültige Löschung am <?= date('d.m.Y H:i', $finalAt) ?>.<br>
        <?php if ($delCanEnd): ?>
            Mindestlaufzeit erreicht — kann jetzt abgebrochen werden.
        <?php else: ?>
            Frühestens abbrechbar am <strong><?= date('d.m.Y H:i', $delEndable) ?></strong>.
        <?php endif; ?>
    </div>
    <?php elseif ($vacStart):
        $endable = strtotime($vacStart) + 86400;
        $canEnd  = time() >= $endable;
    ?>
    <div style="margin-top:0.75rem; padding:0.6rem 0.75rem; background:rgba(74,158,255,0.08);
                border:1px solid rgba(74,158,255,0.4); border-radius:4px; font-size:0.8rem;
                color:var(--accent); line-height:1.5;">
        <strong>🌴 Urlaubsmodus aktiv</strong> seit <?= date('d.m.Y H:i', strtotime($vacStart)) ?>.<br>
        <?php if ($canEnd): ?>
            Mindestlaufzeit erreicht — kann jetzt deaktiviert werden.
        <?php else: ?>
            Frühestens deaktivierbar am <strong><?= date('d.m.Y H:i', $endable) ?></strong>.
        <?php endif; ?>
    </div>
    <?php endif;
    endif; ?>

    <div class="server-actions">
        <?php if ($isMember && $isPaused): ?>
            <?php if (!empty($delAt) && !empty($delCanEnd)): ?>
                <form method="POST" action="<?= url('/portal/server/'.htmlspecialchars($srv['slug']).'/deletion-off') ?>"
                      onsubmit="return confirm('Löschmodus wirklich abbrechen?');" style="display:inline;">
                    <button type="submit" class="btn btn-outline" style="border-color:#7a1f1f; color:#f87171;">
                        Löschmodus abbrechen
                    </button>
                </form>
            <?php elseif (!empty($vacStart) && $canEnd): ?>
                <form method="POST" action="<?= url('/portal/server/'.htmlspecialchars($srv['slug']).'/vacation-off') ?>" style="display:inline;">
                    <button type="submit" class="btn btn-primary">Urlaubsmodus beenden</button>
                </form>
            <?php else: ?>
                <span class="btn btn-ghost" style="cursor:not-allowed; opacity:0.6;" title="Mindestlaufzeit 24 Stunden">
                    Server gesperrt
                </span>
            <?php endif; ?>
        <?php elseif ($isMember): ?>
            <a href="<?= url('/game/' . htmlspecialchars($srv['slug'])) ?>" class="btn btn-primary">
                Spielen →
            </a>
        <?php elseif ($srv['status'] === 'relocation'): ?>
            <span class="btn btn-ghost" style="cursor:default; opacity:0.7; color:var(--gold);">
                ⟳ Sektorumzug läuft...
            </span>
        <?php elseif ($srv['status'] === 'active' && ($isDev || $srv['registration'] === 'open')): ?>
            <a href="<?= url('/game/' . htmlspecialchars($srv['slug'])) ?>" class="btn btn-outline">
                Beitreten
            </a>
        <?php else: ?>
            <span class="btn btn-ghost" style="cursor:default; opacity:0.5;">Nicht verfügbar</span>
        <?php endif; ?>
    </div>
</div>

