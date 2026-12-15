<?php
$pageTitle = 'Server bearbeiten';
require ROOT . '/src/Views/partials/header.php';

$val = fn(string $key, mixed $fallback = '') =>
    htmlspecialchars((string)($config[$key] ?? $defaults[$key] ?? $fallback));

$maxPlayers = (int)($config['sector_count'] ?? $defaults['sector_count'] ?? 5)
            * (int)($config['systems_per_sector'] ?? $defaults['systems_per_sector'] ?? 100);

// ─── Battleround-Variablen (für Tab "Battleround") ───────────────────────────
$brActive   = !empty($server['battleround_active']);
$brStartAt  = $server['battleround_start_at']   ?? null;
$brEndAt    = $server['battleround_end_at']     ?? null;
$nrStartAt  = $server['next_round_start_at']    ?? null;
$autoHrs    = $server['auto_battleround_hours_after_end'] ?? null;
$ticksOn    = (int)($server['ticks_enabled'] ?? 0) === 1;
$toLocal    = fn(?string $dt) => $dt ? date('Y-m-d\TH:i', strtotime($dt)) : '';
$fmt        = fn(?string $dt) => $dt ? date('d.m.Y H:i', strtotime($dt)) : '—';
?>

<style>
.settings-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 0;
    border-bottom: 1px solid var(--border);
    margin-bottom: 1.5rem;
}
.settings-tabs button {
    background: transparent;
    border: none;
    padding: 0.7rem 1.1rem;
    color: var(--text-dim);
    font-size: 0.88rem;
    font-weight: 500;
    cursor: pointer;
    border-bottom: 2px solid transparent;
    transition: color 0.15s, border-color 0.15s;
    white-space: nowrap;
}
.settings-tabs button:hover { color: var(--text-primary); }
.settings-tabs button.active {
    color: var(--accent);
    border-bottom-color: var(--accent);
}
.settings-tabs button.tab-battleround.active {
    color: var(--gold);
    border-bottom-color: var(--gold);
}
.tab-pane { display: none; }
.tab-pane.active { display: block; }
</style>

<div class="container">

    <div style="margin-bottom:1.5rem;">
        <div style="display:flex; gap:0.75rem; margin-bottom:1rem;">
            <a href="<?= url('/admin') ?>" class="btn btn-ghost btn-sm">← Zurück</a>
            <a href="<?= url('/admin/server/'.$server['id'].'/players') ?>" class="btn btn-outline btn-sm">👥 Spieler verwalten</a>
        </div>
        <h1 class="page-title">Server bearbeiten: <?= htmlspecialchars($server['name']) ?></h1>
        <p class="page-subtitle" style="margin-bottom:0;">
            <span class="text-dim">Slug / DB:</span> <?= htmlspecialchars($server['slug']) ?>
            &nbsp;·&nbsp;
            <span class="text-dim">Datenbankname:</span> <?= htmlspecialchars($server['db_name']) ?>
            &nbsp;·&nbsp;
            <span class="text-dim">Kapazität:</span> <span class="text-accent"><?= number_format($maxPlayers) ?> Spieler</span>
        </p>
    </div>

    <!-- ═══ TAB-NAVIGATION ══════════════════════════════════════════════════ -->
    <div class="settings-tabs" id="settings-tabs">
        <button type="button" data-tab="general"     class="active">Allgemein</button>
        <button type="button" data-tab="economy">Wirtschaft</button>
        <button type="button" data-tab="combat">Kampf &amp; Geheimdienst</button>
        <button type="button" data-tab="rules">Spielregeln</button>
        <button type="button" data-tab="battleround" class="tab-battleround">⚔ Battleround</button>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="POST" action="<?= url('/admin/server/' . $server['id'] . '/edit') ?>">

    <!-- ═══════════════════════════════════════════════════════════════════════
         TAB: ALLGEMEIN
         ═══════════════════════════════════════════════════════════════════════ -->
    <div class="tab-pane active" data-tab-pane="general">

        <!-- Basis -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Server-Informationen</div>
            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Servername</label>
                    <input type="text" id="name" name="name"
                           value="<?= htmlspecialchars($server['name']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Slug / Datenbankname (unveränderlich)</label>
                    <input type="text" value="<?= htmlspecialchars($server['slug']) ?>" disabled>
                </div>
                <div class="form-group">
                    <label for="galaxy_name">Universumsname</label>
                    <input type="text" id="galaxy_name" name="galaxy_name"
                           value="<?= htmlspecialchars($server['galaxy_name']) ?>">
                </div>
                <div class="form-group">
                    <label for="type">Server-Typ</label>
                    <select id="type" name="type">
                        <option value="production" <?= $server['type'] === 'production' ? 'selected' : '' ?>>Produktiv (PROD)</option>
                        <option value="dev"        <?= $server['type'] === 'dev'        ? 'selected' : '' ?>>Entwicklung (DEV) – resetbar</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="active"      <?= $server['status'] === 'active'      ? 'selected' : '' ?>>Aktiv</option>
                        <option value="maintenance" <?= $server['status'] === 'maintenance' ? 'selected' : '' ?>>Wartung</option>
                        <option value="closed"      <?= $server['status'] === 'closed'      ? 'selected' : '' ?>>Geschlossen</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="registration">Registrierung</label>
                    <select id="registration" name="registration">
                        <option value="open"   <?= $server['registration'] === 'open'   ? 'selected' : '' ?>>Offen</option>
                        <option value="invite" <?= $server['registration'] === 'invite' ? 'selected' : '' ?>>Nur Einladung</option>
                        <option value="closed" <?= $server['registration'] === 'closed' ? 'selected' : '' ?>>Geschlossen</option>
                    </select>
                </div>
                <div class="form-group" style="align-self:end;">
                    <label class="form-check">
                        <input type="checkbox" name="visible" value="1" <?= $server['visible'] ? 'checked' : '' ?>>
                        Im Portal sichtbar
                    </label>
                </div>
                <div class="form-group" style="align-self:end;">
                    <label class="form-check">
                        <input type="checkbox" name="ticks_enabled" value="1" <?= ($server['ticks_enabled'] ?? 1) ? 'checked' : '' ?>>
                        Ticks aktiv (WT/KT laufen)
                    </label>
                </div>
            </div>
        </div>

        <!-- Tick-System -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Tick-System</div>
            <div class="alert alert-info" style="margin-bottom:1rem;">
                <strong>WT</strong> – Kollektoren, Wandler, Bau, Forschung, Tronics &nbsp;·&nbsp;
                <strong>KT</strong> – Flottenbewegungen, Kämpfe, Geheimdienstmissionen
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Wirtschaftstick-Intervall (Minuten)</label>
                    <input type="number" name="cfg_wt_interval" value="<?= $val('wt_interval') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Kampftick-Intervall (Minuten)</label>
                    <input type="number" name="cfg_kt_interval" value="<?= $val('kt_interval') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Geschwindigkeitsfaktor</label>
                    <input type="number" name="cfg_speed_factor" value="<?= $val('speed_factor') ?>" min="0.1" max="100" step="0.1">
                </div>
            </div>
        </div>

        <!-- Sektor-Struktur -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Sektor-Struktur</div>
            <div class="config-grid">
                <div class="form-group">
                    <label>Anzahl Spielsektoren</label>
                    <input type="number" name="cfg_sector_count" value="<?= $val('sector_count') ?>" min="1" max="<?= \DieEwigen\Core\ServerLimits::MAX_SECTORS ?>" oninput="updateTotal()">
                    <span class="form-hint">Max. <?= \DieEwigen\Core\ServerLimits::MAX_SECTORS ?>. Sektor 1 (Startsektor) ist zusätzlich und wird nicht mitgezählt.</span>
                </div>
                <div class="form-group">
                    <label>Systeme pro Sektor (Max.)</label>
                    <input type="number" name="cfg_systems_per_sector" value="<?= $val('systems_per_sector') ?>" min="1" max="<?= \DieEwigen\Core\ServerLimits::MAX_PLAYERS_PER_SECTOR ?>" oninput="updateTotal()">
                    <span class="form-hint">Max. <?= \DieEwigen\Core\ServerLimits::MAX_PLAYERS_PER_SECTOR ?> – zusammen höchstens <?= number_format(\DieEwigen\Core\ServerLimits::MAX_SECTORS * \DieEwigen\Core\ServerLimits::MAX_PLAYERS_PER_SECTOR, 0, ',', '.') ?> Spieler.</span>
                </div>
                <div class="form-group">
                    <label>Gesamtkapazität</label>
                    <div id="total_players" style="background:var(--bg-deep);border:1px solid var(--border-bright);border-radius:var(--radius);padding:0.6rem 0.9rem;color:var(--accent);font-weight:600;">
                        <?= number_format($maxPlayers) ?> Spieler
                    </div>
                </div>
                <div class="form-group">
                    <label>Aufstiegspunkte</label>
                    <input type="number" name="cfg_sector_promotion_points" value="<?= $val('sector_promotion_points') ?>" min="1">
                </div>
            </div>
        </div>

        <!-- Unendlichkeitssphäre (Core\Sphere) -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">∞ Unendlichkeitssphäre</div>
            <p class="form-hint" style="margin:-.25rem 0 .75rem;">
                Spieler mit dem Gebäude „Unendlichkeitssphäre“ gründen in den Optionen einen eigenen Sektor oder treten
                per Code (steht in der Sektorpolitik) einem Sphärensektor bei. Das Gebäude muss zusätzlich unter
                Technologien aktiviert sein. Sphärensektoren nimmt die automatische Verteilung (Sektoraufstieg) nie.
            </p>
            <div class="config-grid">
                <div class="form-group">
                    <label>Unendlichkeitssphäre</label>
                    <select name="cfg_sphere_enabled">
                        <option value="0" <?= $val('sphere_enabled') != '1' ? 'selected' : '' ?>>Aus</option>
                        <option value="1" <?= $val('sphere_enabled') == '1' ? 'selected' : '' ?>>An</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Erster Sphärensektor</label>
                    <input type="number" name="cfg_sphere_sector_start" value="<?= $val('sphere_sector_start') ?>" min="2" max="<?= \DieEwigen\Core\ServerLimits::MAX_SECTOR_NUMBER ?>">
                    <span class="form-hint">Muss hinter den Spielsektoren liegen (Standard 250)</span>
                </div>
                <div class="form-group">
                    <label>Anzahl Sphärensektoren (max.)</label>
                    <input type="number" name="cfg_sphere_sector_max" value="<?= $val('sphere_sector_max') ?>" min="0" max="<?= \DieEwigen\Core\ServerLimits::MAX_SPHERE_SECTORS ?>">
                    <span class="form-hint">Standard 50 – leer gewordene werden neu vergeben</span>
                </div>
                <div class="form-group">
                    <label>Systeme pro Sphärensektor</label>
                    <input type="number" name="cfg_sphere_players_per_sector" value="<?= $val('sphere_players_per_sector') ?>" min="1" max="<?= \DieEwigen\Core\ServerLimits::MAX_PLAYERS_PER_SECTOR ?>">
                    <span class="form-hint">Standard 5, max. <?= \DieEwigen\Core\ServerLimits::MAX_PLAYERS_PER_SECTOR ?></span>
                </div>
                <div class="form-group">
                    <label>Nutzung</label>
                    <select name="cfg_sphere_once_per_round">
                        <option value="1" <?= (int)$val('sphere_once_per_round') === 1 ? 'selected' : '' ?>>Einmal pro Runde</option>
                        <option value="0" <?= (int)$val('sphere_once_per_round') === 0 ? 'selected' : '' ?>>Mehrfach (mit Abklingzeit)</option>
                    </select>
                    <span class="form-hint">Standard: einmal pro Runde je Spieler</span>
                </div>
                <div class="form-group">
                    <label>Abklingzeit (Stunden)</label>
                    <input type="number" name="cfg_sphere_cooldown_hours" value="<?= $val('sphere_cooldown_hours') ?>" min="0" max="720">
                    <span class="form-hint">nur bei „Mehrfach“: zwischen zwei Sprüngen (0 = keine)</span>
                </div>
            </div>
        </div>

        <!-- Startressourcen -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Startressourcen</div>
            <div class="config-grid">
                <?php foreach ([
                    'start_multiplex' => 'Multiplex',
                    'start_dyharra'   => 'Dyharra',
                    'start_iradium'   => 'Iradium',
                    'start_eternium'  => 'Eternium',
                ] as $key => $label): ?>
                <div class="form-group">
                    <label><?= $label ?></label>
                    <input type="number" name="cfg_<?= $key ?>" value="<?= $val($key) ?>" min="0">
                </div>
                <?php endforeach; ?>
                <div class="form-group">
                    <label>Späteinsteigerbonus (%)</label>
                    <input type="number" name="cfg_late_join_pct" value="<?= $val('late_join_pct') ?>" min="0" max="500">
                    <span class="form-hint">Einmalig beim Beitritt: Grundertrag × gelaufene WT × dieser Anteil (Original 20, 0 = aus)</span>
                </div>
                <div class="form-group">
                    <label>Späteinsteigerbonus: höchstens WT</label>
                    <input type="number" name="cfg_late_join_max_wt" value="<?= $val('late_join_max_wt') ?>" min="0">
                    <span class="form-hint">Original 40.000 (0 = ohne Grenze)</span>
                </div>
            </div>
        </div>

    </div><!-- /tab general -->

    <!-- ═══════════════════════════════════════════════════════════════════════
         TAB: WIRTSCHAFT
         ═══════════════════════════════════════════════════════════════════════ -->
    <div class="tab-pane" data-tab-pane="economy">

        <!-- Kollektoren -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Kollektoren &amp; Energie</div>
            <div class="alert alert-info" style="margin-bottom:1rem;">
                Energie fließt direkt Kollektor → Wandler. Kein Ressourcen-Lager für Energie.
            </div>
            <div class="config-grid">
                <div class="form-group" style="grid-column:1/-1;">
                    <span class="form-hint">Kosten nach dem Original: <strong>Basis + ⌊n² ÷ Teiler × Faktor⌋</strong>, n = vorhandene + im Bau befindliche Kollektoren (steigt beim Mehrfachbau je Kollektor). Original: Multiplex 1000 + n²/20·150, Dyharra 100 + n²/20·20.</span>
                </div>
                <div class="form-group">
                    <label>Basiskosten Multiplex</label>
                    <input type="number" name="cfg_collector_base_cost_m" value="<?= $val('collector_base_cost_m') ?>" min="0">
                    <span class="form-hint">Kosten des 1. Kollektors (Original 1000)</span>
                </div>
                <div class="form-group">
                    <label>Basiskosten Dyharra</label>
                    <input type="number" name="cfg_collector_base_cost_d" value="<?= $val('collector_base_cost_d') ?>" min="0">
                    <span class="form-hint">Kosten des 1. Kollektors (Original 100)</span>
                </div>
                <div class="form-group">
                    <label>Steigerungsfaktor Multiplex</label>
                    <input type="number" name="cfg_collector_cost_factor_m" value="<?= $val('collector_cost_factor_m') ?>" min="0" step="0.01">
                    <span class="form-hint">Faktor auf n²/Teiler (Original 150)</span>
                </div>
                <div class="form-group">
                    <label>Steigerungsfaktor Dyharra</label>
                    <input type="number" name="cfg_collector_cost_factor_d" value="<?= $val('collector_cost_factor_d') ?>" min="0" step="0.01">
                    <span class="form-hint">Faktor auf n²/Teiler (Original 20)</span>
                </div>
                <div class="form-group">
                    <label>Teiler (n²)</label>
                    <input type="number" name="cfg_collector_cost_divisor" value="<?= $val('collector_cost_divisor') ?>" min="1" step="0.01">
                    <span class="form-hint">Original 20 – größer = flachere Kurve</span>
                </div>
                <div class="form-group">
                    <label>Energie pro Kollektor/WT</label>
                    <input type="number" name="cfg_collector_energy_per_wt" value="<?= $val('collector_energy_per_wt') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Max. Kollektoren (0 = unbegrenzt)</label>
                    <input type="number" name="cfg_collector_max" value="<?= $val('collector_max') ?>" min="0">
                    <span class="form-hint">Max. baubare Kollektoren (geklaute zählen nicht)</span>
                </div>
                <div class="form-group">
                    <label>Bauzeit Kollektor (WT)</label>
                    <input type="number" name="cfg_collector_build_wt" value="<?= $val('collector_build_wt') ?>" min="1" max="100">
                    <span class="form-hint">Wie viele Wirtschaftsticks ein Kollektor im Bau ist.</span>
                </div>
                <div class="form-group">
                    <label>Energie pro Kriegsartefakt/WT</label>
                    <input type="number" name="cfg_war_artifact_energy_per_wt" value="<?= $val('war_artifact_energy_per_wt') ?>" min="0">
                    <span class="form-hint">Kriegsartefakte liefern dauerhaft Energie wie ein Kollektor (Original 100, 0 = aus).</span>
                </div>
                <div class="form-group">
                    <label>Kriegsartefakt je verlorene Punkte (Angreifer)</label>
                    <input type="number" name="cfg_war_artifact_points_attacker" value="<?= $val('war_artifact_points_attacker') ?>" min="0">
                    <span class="form-hint">Je <strong>volle</strong> Menge verlorener Einheitenpunkte ein Artefakt (Original 500.000, 0 = keine).</span>
                </div>
                <div class="form-group">
                    <label>Kriegsartefakt je verlorene Punkte (Verteidiger)</label>
                    <input type="number" name="cfg_war_artifact_points_defender" value="<?= $val('war_artifact_points_defender') ?>" min="0">
                    <span class="form-hint">Verlorene Schiffe und Türme zusammen (Original 450.000, 0 = keine).</span>
                </div>
            </div>
        </div>

        <!-- Wandler -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Wandler – Energiekosten pro Ressource</div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:0 2rem;">
                <div>
                    <div class="form-section-title" style="margin-bottom:0.75rem;">Standard-Wandler</div>
                    <div class="config-grid">
                        <?php foreach ([
                            'converter_ratio_multiplex' => '→ 1 Multiplex',
                            'converter_ratio_dyharra'   => '→ 1 Dyharra',
                            'converter_ratio_iradium'   => '→ 1 Iradium',
                            'converter_ratio_eternium'  => '→ 1 Eternium',
                        ] as $key => $label): ?>
                        <div class="form-group">
                            <label><?= $label ?></label>
                            <input type="number" name="cfg_<?= $key ?>" value="<?= $val($key) ?>" min="1" step="0.5">
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <div class="form-section-title" style="margin-bottom:0.75rem;">Erweiterter Wandler</div>
                    <div class="config-grid">
                        <?php foreach ([
                            'converter_adv_ratio_multiplex' => '→ 1 Multiplex',
                            'converter_adv_ratio_dyharra'   => '→ 1 Dyharra',
                            'converter_adv_ratio_iradium'   => '→ 1 Iradium',
                            'converter_adv_ratio_eternium'  => '→ 1 Eternium',
                        ] as $key => $label): ?>
                        <div class="form-group">
                            <label><?= $label ?></label>
                            <input type="number" name="cfg_<?= $key ?>" value="<?= $val($key) ?>" min="1" step="0.5">
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Grundertrag & Handel -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Grundertrag &amp; Handel</div>

            <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.5rem;">Grundertrag pro WT (unabhängig von Gebäuden)</div>
            <div class="config-grid" style="margin-bottom:1rem;">
                <div class="form-group">
                    <label>Multiplex / WT</label>
                    <input type="number" name="cfg_base_income_multiplex" value="<?= $val('base_income_multiplex') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Dyharra / WT</label>
                    <input type="number" name="cfg_base_income_dyharra" value="<?= $val('base_income_dyharra') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Iradium / WT</label>
                    <input type="number" name="cfg_base_income_iradium" value="<?= $val('base_income_iradium') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Eternium / WT</label>
                    <input type="number" name="cfg_base_income_eternium" value="<?= $val('base_income_eternium') ?>" min="0">
                </div>
            </div>

            <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.5rem; padding-top:0.5rem; border-top:1px solid var(--border);">Bonus mit Planetarer Börse gebaut</div>
            <div class="config-grid" style="margin-bottom:1rem;">
                <div class="form-group">
                    <label>Multiplex / WT</label>
                    <input type="number" name="cfg_trade_bonus_boerse_multiplex" value="<?= $val('trade_bonus_boerse_multiplex') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Dyharra / WT</label>
                    <input type="number" name="cfg_trade_bonus_boerse_dyharra" value="<?= $val('trade_bonus_boerse_dyharra') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Iradium / WT</label>
                    <input type="number" name="cfg_trade_bonus_boerse_iradium" value="<?= $val('trade_bonus_boerse_iradium') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Eternium / WT</label>
                    <input type="number" name="cfg_trade_bonus_boerse_eternium" value="<?= $val('trade_bonus_boerse_eternium') ?>" min="0">
                </div>
            </div>

            <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.5rem; padding-top:0.5rem; border-top:1px solid var(--border);">Bonus mit Weltraumhandelsgilde gebaut (überschreibt Börse-Bonus)</div>
            <div class="config-grid">
                <div class="form-group">
                    <label>Multiplex / WT</label>
                    <input type="number" name="cfg_trade_bonus_gilde_multiplex" value="<?= $val('trade_bonus_gilde_multiplex') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Dyharra / WT</label>
                    <input type="number" name="cfg_trade_bonus_gilde_dyharra" value="<?= $val('trade_bonus_gilde_dyharra') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Iradium / WT</label>
                    <input type="number" name="cfg_trade_bonus_gilde_iradium" value="<?= $val('trade_bonus_gilde_iradium') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Eternium / WT</label>
                    <input type="number" name="cfg_trade_bonus_gilde_eternium" value="<?= $val('trade_bonus_gilde_eternium') ?>" min="0">
                </div>
            </div>
        </div>

        <!-- Inaktivität -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Inaktive Accounts</div>
            <p style="margin:-0.5rem 0 1rem 0; color:var(--text-dim); font-size:0.9rem;">
                Wer so viele Tage nicht eingeloggt war, kommt in einen Urlaubsmodus, der sich jederzeit sofort beenden lässt, und wird nach Sektor 1 verschoben. NPCs sind ausgenommen.
            </p>
            <div class="config-grid">
                <div class="form-group">
                    <label>Inaktiv nach (Tagen)</label>
                    <input type="number" name="cfg_inactivity_days" value="<?= $val('inactivity_days') ?>" min="0" max="365">
                    <span class="form-hint">0 = abgeschaltet</span>
                </div>
                <div class="form-group">
                    <label>Live-Chat</label>
                    <select name="cfg_chat_enabled">
                        <option value="1" <?= (int)$val('chat_enabled') === 1 ? 'selected' : '' ?>>An</option>
                        <option value="0" <?= (int)$val('chat_enabled') === 0 ? 'selected' : '' ?>>Aus</option>
                    </select>
                    <span class="form-hint">Sektor-, Allianz-, Server- und serverübergreifender Chat</span>
                </div>
                <div class="form-group">
                    <label>Allianzprojekte</label>
                    <select name="cfg_alliance_projects_enabled">
                        <option value="1" <?= (int)$val('alliance_projects_enabled') === 1 ? 'selected' : '' ?>>An</option>
                        <option value="0" <?= (int)$val('alliance_projects_enabled') === 0 ? 'selected' : '' ?>>Aus</option>
                    </select>
                    <span class="form-hint">Allianzkasse, Artefakte, Projekte (u. a. Leitzentralen +% Kampfkraft), Aufgaben, tägliches Geschenk</span>
                </div>
                <div class="form-group">
                    <label>Allianzartefakt alle (WT)</label>
                    <input type="number" name="cfg_alliance_artifact_interval_wt" value="<?= $val('alliance_artifact_interval_wt') ?>" min="0" max="10000">
                    <span class="form-hint">Jede Allianz erhält in diesem Abstand ein Allianzartefakt (Original 96), 0 = nie</span>
                </div>
                <div class="form-group">
                    <label>Rundenreset: nicht übernehmen ab (Tagen)</label>
                    <input type="number" name="cfg_round_purge_inactive_days" value="<?= $val('round_purge_inactive_days') ?>" min="0" max="365">
                    <span class="form-hint">Spieler ohne Login seit so vielen Tagen oder im Inaktivitäts-Urlaub werden beim Reset entfernt (Account bleibt). 0 = alle übernehmen. Löschmodus wird immer vollzogen.</span>
                </div>
                <div class="form-group">
                    <label>Vorwarnung (Tage vor geplantem Reset)</label>
                    <input type="number" name="cfg_round_purge_warn_days" value="<?= $val('round_purge_warn_days') ?>" min="0" max="30">
                    <span class="form-hint">Nachricht im Spiel + Hinweis auf der Portal-Kachel. 0 = keine Warnung.</span>
                </div>
            </div>
        </div>

        <!-- Zufallsgeschenke -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Zufallsgeschenke pro Spieler pro WT</div>
            <p style="margin:-0.5rem 0 1rem 0; color:var(--text-dim); font-size:0.9rem;">
                Drei unabhängige Würfe pro Spieler pro WT. Tronic-Menge skaliert log10(WT+10)·2.3 — bei Rundenalter 30k+ wird die Obergrenze 10 erreicht.
            </p>
            <div class="config-grid">
                <div class="form-group">
                    <label>Tronic-Chance (0–1)</label>
                    <input type="number" name="cfg_tronic_chance" value="<?= $val('tronic_chance') ?>" min="0" max="1" step="0.01">
                </div>
                <div class="form-group">
                    <label>Tronic Minimum</label>
                    <input type="number" name="cfg_tronic_min" value="<?= $val('tronic_min') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Tronic Max (Anzeige)</label>
                    <input type="number" name="cfg_tronic_max" value="<?= $val('tronic_max') ?>" min="1">
                </div>

                <div class="form-group">
                    <label>Kollektor-Chance (0–1)</label>
                    <input type="number" name="cfg_gift_collector_chance" value="<?= $val('gift_collector_chance') ?>" min="0" max="1" step="0.001">
                </div>
                <div class="form-group">
                    <label>Kollektor Minimum</label>
                    <input type="number" name="cfg_gift_collector_min" value="<?= $val('gift_collector_min') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Kollektor Maximum</label>
                    <input type="number" name="cfg_gift_collector_max" value="<?= $val('gift_collector_max') ?>" min="1">
                </div>

                <div class="form-group">
                    <label>Agent-Chance (0–1)</label>
                    <input type="number" name="cfg_gift_agent_chance" value="<?= $val('gift_agent_chance') ?>" min="0" max="1" step="0.001">
                </div>
                <div class="form-group">
                    <label>Agent Minimum</label>
                    <input type="number" name="cfg_gift_agent_min" value="<?= $val('gift_agent_min') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Agent Maximum</label>
                    <input type="number" name="cfg_gift_agent_max" value="<?= $val('gift_agent_max') ?>" min="1">
                </div>
            </div>
        </div>

        <!-- Sektorartefakte -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Sektorartefakte</div>
            <p style="margin:-0.5rem 0 1rem 0; color:var(--text-dim); font-size:0.9rem;">
                Wandern ab dem Mindest-Rundenalter zwischen Sektoren. Nach Mindestaufenthalt steigt die Sprungchance pro Tick. Effekte (Bonus-Ressource, Kollektor-Output, Kollektor-Spawn) stehen pro Artefakt im Techtree.
            </p>
            <div class="config-grid">
                <div class="form-group">
                    <label>Aktiviert (0/1)</label>
                    <input type="number" name="cfg_artifact_enabled" value="<?= $val('artifact_enabled') ?>" min="0" max="1">
                </div>
                <div class="form-group">
                    <label>Mindest-Rundenalter (WT)</label>
                    <input type="number" name="cfg_artifact_min_round_age" value="<?= $val('artifact_min_round_age') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Mindestaufenthalt (Ticks)</label>
                    <input type="number" name="cfg_artifact_min_ticks_in_sector" value="<?= $val('artifact_min_ticks_in_sector') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Sprung-Chance pro Tick (0–1)</label>
                    <input type="number" name="cfg_artifact_jump_chance_per_tick" value="<?= $val('artifact_jump_chance_per_tick') ?>" min="0" max="1" step="0.01">
                </div>
            </div>
        </div>

    </div><!-- /tab economy -->

    <!-- ═══════════════════════════════════════════════════════════════════════
         TAB: KAMPF & GEHEIMDIENST
         ═══════════════════════════════════════════════════════════════════════ -->
    <div class="tab-pane" data-tab-pane="combat">

        <!-- Geheimdienst -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Geheimdienst</div>

            <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:1rem; padding:0.5rem 0.75rem; background:var(--bg-mid); border-radius:var(--radius);">
                Kosten und Bauzeit für Sonden und Agenten werden im <a href="<?= url('/admin/techtree?category=intel') ?>" style="color:var(--accent);">Techtree-Editor (Geheimdienst)</a> gepflegt.
                Die Entdeckungschance einer Sonde ergibt sich aus den Scanner-Gebäuden des Ziels:
                Weltraumscanner&nbsp;15&nbsp;%, Tachyonscanner&nbsp;30&nbsp;%, Neutronenscanner&nbsp;45&nbsp;% – das Ziel erfährt nur den Sektor der Sonde.
            </div>

            <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.5rem;">Agenten – nach dem Original</div>
            <div style="font-size:0.72rem; color:var(--accent); margin-bottom:0.5rem;">Erfolgschance = eigene Agenten ÷ Ziel-Agenten × (100 + Rassenmodifikator) %, Ziel ohne Agenten = Höchstwert. Verluste je Einsatzart fest wie im Original (Spionage 1–10 % nur bei Misserfolg, Sabotage 1–2 % / 2–4 %).</div>
            <div class="config-grid">
                <div class="form-group"><label>Max. Erfolgschance (%)</label><input type="number" name="cfg_intel_success_cap" value="<?= $val('intel_success_cap') ?>" min="1" max="100"><span class="form-hint">Original: 98</span></div>
                <div class="form-group"><label>Sektor 1 sperren (0/1)</label><input type="number" name="cfg_intel_block_sector1" value="<?= $val('intel_block_sector1') ?>" min="0" max="1"><span class="form-hint">1 = keine Sonden/Agenten von oder nach Sektor 1 (Original)</span></div>
            </div>
            <div style="font-size:0.72rem; color:var(--text-muted); margin:0.75rem 0 0.5rem;">Sabotage – Wirkungsdauer, Abklingzeit pro Ziel, Wirkung</div>
            <div class="config-grid">
                <div class="form-group"><label>Kollektoren: Dauer (WT)</label><input type="number" name="cfg_sab_collector_duration" value="<?= $val('sab_collector_duration') ?>" min="0"><span class="form-hint">Original: 20</span></div>
                <div class="form-group"><label>Kollektoren: Abklingzeit (WT)</label><input type="number" name="cfg_sab_collector_cooldown" value="<?= $val('sab_collector_cooldown') ?>" min="0"><span class="form-hint">Original: 96</span></div>
                <div class="form-group"><label>Kollektoren: −Energie je Kollektor</label><input type="number" name="cfg_sab_collector_malus" value="<?= $val('sab_collector_malus') ?>" min="0" step="0.1"><span class="form-hint">Original: 6</span></div>
                <div class="form-group"><label>Raumwerft: Dauer (WT)</label><input type="number" name="cfg_sab_shipyard_duration" value="<?= $val('sab_shipyard_duration') ?>" min="0"><span class="form-hint">Original: 12 – keine neuen Schiffe</span></div>
                <div class="form-group"><label>Raumwerft: Abklingzeit (WT)</label><input type="number" name="cfg_sab_shipyard_cooldown" value="<?= $val('sab_shipyard_cooldown') ?>" min="0"><span class="form-hint">Original: 96</span></div>
                <div class="form-group"><label>Missionssystem: Dauer (WT)</label><input type="number" name="cfg_sab_missions_duration" value="<?= $val('sab_missions_duration') ?>" min="0"><span class="form-hint">Original: 20</span></div>
                <div class="form-group"><label>Missionssystem: Abklingzeit (WT)</label><input type="number" name="cfg_sab_missions_cooldown" value="<?= $val('sab_missions_cooldown') ?>" min="0"><span class="form-hint">Original: 96</span></div>
                <div class="form-group"><label>Missionssystem: Dauer neuer Missionen +%</label><input type="number" name="cfg_sab_missions_pct" value="<?= $val('sab_missions_pct') ?>" min="0" step="0.1"><span class="form-hint">Original: 10</span></div>
            </div>
        </div>

        <!-- Kampf -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Kampf</div>
            <div class="config-grid">
                <div class="form-group">
                    <label>Schiffs- &amp; Verteidigungswerte</label>
                    <?php $__utCur = \DieEwigen\Core\UnitTemplates::idForServer(\DieEwigen\Core\Database::portal(), (int)$server['id']); ?>
                    <select name="cfg_unit_template">
                        <?php foreach (\DieEwigen\Core\UnitTemplates::all(\DieEwigen\Core\Database::portal()) as $__ut): ?>
                        <option value="<?= (int)$__ut['id'] ?>" <?= ($__utCur === (int)$__ut['id'] || (!$__utCur && $__ut['builtin'] === 'standard')) ? 'selected' : '' ?>><?= htmlspecialchars($__ut['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-hint">Vorlage für Kosten, Bauzeiten und Kampfwerte – verwalten unter <a href="<?= url('/admin/units') ?>">Einstellungen → Schiffe &amp; Verteidigung</a>.</span>
                </div>
                <div class="form-group">
                    <label>Feuerverteilung</label>
                    <select name="cfg_combat_fire_mode">
                        <?php foreach (\DieEwigen\Core\CombatEngine::FIRE_MODES as $fmK => $fmL): ?>
                        <option value="<?= $fmK ?>" <?= (string)$val('combat_fire_mode', 'chain') === $fmK ? 'selected' : '' ?>><?= htmlspecialchars($fmL) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-hint">Original: jede Klasse feuert ihre Ziele der Reihe nach, Kanonenfutter schützt die Großkampfschiffe vollständig. Anteilig: Feuer verteilt sich nach Größe × Wirkung auf alle Ziele – Futter fängt das meiste ab, ganz verschont bleibt keiner.</span>
                </div>
                <div class="form-group">
                    <label>Kampf abspielen</label>
                    <select name="cfg_battle_replay">
                        <option value="1" <?= (int)$val('battle_replay', 1) === 1 ? 'selected' : '' ?>>An</option>
                        <option value="0" <?= (int)$val('battle_replay', 1) === 0 ? 'selected' : '' ?>>Aus</option>
                    </select>
                    <span class="form-hint">Knopf im Kampfbericht, der den Ablauf (EMP- und Feuerphase je Klasse) Schritt für Schritt zeigt. Aus = Bericht wie bisher. Der Ablauf wird immer mitgespeichert.</span>
                </div>
                <div class="form-group">
                    <label>Verteidigungsbonus (%)</label>
                    <input type="number" name="cfg_defense_bonus" value="<?= $val('defense_bonus', 0) ?>" min="0" max="100">
                    <span class="form-hint">Zusätzliche HP für Verteidiger und Türme. Original: 0</span>
                </div>
                <div class="form-group">
                    <label>Planetarer Schild (%)</label>
                    <input type="number" name="cfg_planetary_shield_pct" value="<?= $val('planetary_shield_pct', 10) ?>" min="0" max="100">
                    <span class="form-hint">Weniger Turmverluste mit Gebäude „Planetarer Schild“. Original: 10</span>
                </div>
                <div class="form-group">
                    <label>Planetare Schilderweiterung (%)</label>
                    <input type="number" name="cfg_planetary_shield_ext_pct" value="<?= $val('planetary_shield_ext_pct', 5) ?>" min="0" max="100">
                    <span class="form-hint">Schwächt die EMP-Wirkung (Lähmung) des Angreifers. Original: 5</span>
                </div>
                <div class="form-group">
                    <label>Max. Kollektoren stehlen (%)</label>
                    <input type="number" name="cfg_collector_steal_pct" value="<?= $val('collector_steal_pct') ?>" min="0" max="100">
                    <span class="form-hint">Maximal % der Kollektoren die gestohlen werden können (1 Transmitter pro Kollektor)</span>
                </div>
                <div class="form-group">
                    <label>Recyclotron (%)</label>
                    <input type="number" name="cfg_recyclotron_rate" value="<?= $val('recyclotron_rate') ?>" min="0" max="100">
                    <span class="form-hint">Angegriffenes Ziel mit Recyclotron erhält diesen Anteil der Baukosten seiner zerstörten Schiffe/Anlagen zurück (ohne Tronic)</span>
                </div>
                <div class="form-group">
                    <label>Angriffs-Punktelimit</label>
                    <input type="number" name="cfg_attack_point_limit" value="<?= $val('attack_point_limit') ?>" min="0" max="1" step="0.05">
                    <span class="form-hint">Ziel muss mind. X × eigene Punkte haben (0.4 = 40 % – schützt schwächere Spieler)</span>
                </div>
            </div>

            <!-- Wirkungsgrad – nur noch die globale Freigrenze.
                 Die Support-Werte (trägt/braucht) pro Großschiff stehen jetzt
                 rassenspezifisch im Techtree (techtree_items.race_stats.support_carries/needs). -->
            <div style="font-size:0.72rem; color:var(--text-muted); margin:1rem 0 0.5rem; text-transform:uppercase; letter-spacing:0.04em; border-top:1px solid var(--border); padding-top:0.75rem;">
                Wirkungsgrad – Freigrenze
            </div>
            <div class="config-grid">
                <div class="form-group">
                    <label>Freigrenze Kleinschiffe</label>
                    <input type="number" name="cfg_wg_uanz" value="<?= $val('wg_uanz', 500) ?>" min="0" max="9999">
                    <span class="form-hint">Bis zu dieser Anzahl Jagdboote ist kein Support durch Großkampfschiffe nötig (Original: 500)</span>
                </div>
            </div>
            <p style="font-size:0.72rem; color:var(--text-muted); margin:0.75rem 0 0;">
                <strong>Support pro Großschiff:</strong> wird im
                <a href="<?= url('/admin/techtree') ?>" style="color:var(--accent);">Techtree-Editor</a>
                pro Schiff und Rasse gepflegt (Felder „Jagdboot-Support“ und „Jäger-Bedarf“ unter Wirkungsgrad).
            </p>
        </div>

    </div><!-- /tab combat -->

    <!-- ═══════════════════════════════════════════════════════════════════════
         TAB: SPIELREGELN
         ═══════════════════════════════════════════════════════════════════════ -->
    <div class="tab-pane" data-tab-pane="rules">

        <!-- Missionen -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Missionen (Missionszentrale)</div>
            <div class="config-grid">
                <div class="form-group">
                    <label>Missionen</label>
                    <select name="cfg_missions_enabled">
                        <option value="1" <?= $val('missions_enabled') != '0' ? 'selected' : '' ?>>An – Menüpunkt „Missionen“</option>
                        <option value="0" <?= $val('missions_enabled') == '0' ? 'selected' : '' ?>>Aus</option>
                    </select>
                    <span class="form-hint">Katalog für alle Server unter Admin → Missionen</span>
                </div>
                <div class="form-group">
                    <label>Gleichzeitige Missionen</label>
                    <input type="number" name="cfg_mission_max_active" value="<?= $val('mission_max_active') ?>" min="1" max="10">
                    <span class="form-hint">pro Spieler</span>
                </div>
                <div class="form-group">
                    <label>Belohnungen (%)</label>
                    <input type="number" name="cfg_mission_reward_pct" value="<?= $val('mission_reward_pct') ?>" min="0" max="1000" step="5">
                    <span class="form-hint">100 = Katalogwerte, 150 = anderthalbfach</span>
                </div>
                <div class="form-group">
                    <label>Skalierung: WT-Schritt</label>
                    <input type="number" name="cfg_mission_scale_wt" value="<?= $val('mission_scale_wt') ?>" min="1">
                    <span class="form-hint">Faktor = 1 + Stufe% · log₂(1 + WT / Schritt) – bei 500: WT 500 = ×2, WT 1.500 = ×3</span>
                </div>
                <div class="form-group">
                    <label>Skalierung: Stufe (%)</label>
                    <input type="number" name="cfg_mission_scale_pct" value="<?= $val('mission_scale_pct') ?>" min="0" max="500" step="5">
                    <span class="form-hint">0 = keine Steigerung mit dem Rundenalter</span>
                </div>
                <div class="form-group">
                    <label>Skalierung: max. Faktor</label>
                    <input type="number" name="cfg_mission_scale_max" value="<?= $val('mission_scale_max') ?>" min="1" max="100" step="0.5">
                </div>
            </div>
        </div>

        <!-- Botschutz (Core\BotGuard) -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title" style="display:flex; justify-content:space-between; align-items:center; gap:.5rem;">
                <span>🛡 Botschutz</span>
                <a href="<?= url('/admin/server/' . (int)$server['id'] . '/bots') ?>" class="btn btn-ghost btn-sm">Auffällige Spieler →</a>
            </div>
            <p class="form-hint" style="margin:-.25rem 0 .75rem;">
                Ein Captcha (5 Ziffern) erscheint nur bei Verdacht. Eine offene Prüfung gilt auf allen Geräten, bis sie gelöst ist.
                Der Chat zählt nicht mit.
            </p>
            <div class="config-grid">
                <div class="form-group">
                    <label>Botschutz</label>
                    <select name="cfg_bot_protection">
                        <option value="1" <?= $val('bot_protection') != '0' ? 'selected' : '' ?>>An</option>
                        <option value="0" <?= $val('bot_protection') == '0' ? 'selected' : '' ?>>Aus</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Aufrufe pro Minute</label>
                    <input type="number" name="cfg_bot_rate_per_min" value="<?= $val('bot_rate_per_min') ?>" min="0" max="1000">
                    <span class="form-hint">mehr Seitenaufrufe in 60 s → Prüfung (0 = aus)</span>
                </div>
                <div class="form-group">
                    <label>Takt-Erkennung</label>
                    <select name="cfg_bot_rhythm_check">
                        <option value="1" <?= $val('bot_rhythm_check') != '0' ? 'selected' : '' ?>>An</option>
                        <option value="0" <?= $val('bot_rhythm_check') == '0' ? 'selected' : '' ?>>Aus</option>
                    </select>
                    <span class="form-hint">25 Aufrufe in fast gleichem Abstand (Uhrwerk) → Prüfung</span>
                </div>
                <div class="form-group">
                    <label>Aktive Stunden je Tag</label>
                    <input type="number" name="cfg_bot_max_active_hours" value="<?= $val('bot_max_active_hours') ?>" min="0" max="24">
                    <span class="form-hint">ab hier gilt ein Tag als auffällig (0 = aus)</span>
                </div>
                <div class="form-group">
                    <label>Auffällige Tage (von 7)</label>
                    <input type="number" name="cfg_bot_suspicious_days" value="<?= $val('bot_suspicious_days') ?>" min="1" max="7">
                    <span class="form-hint">so viele → Prüfung, höchstens alle 12 h</span>
                </div>
                <div class="form-group">
                    <label>Regelmäßige Prüfung (Minuten)</label>
                    <input type="number" name="cfg_bot_check_interval_min" value="<?= $val('bot_check_interval_min') ?>" min="0" max="1440">
                    <span class="form-hint">zusätzlich alle X Minuten aktiver Nutzung (0 = aus; Original: 60)</span>
                </div>
                <div class="form-group">
                    <label>Fehlversuche bis Sperre</label>
                    <input type="number" name="cfg_bot_max_failures" value="<?= $val('bot_max_failures') ?>" min="1" max="50">
                </div>
                <div class="form-group">
                    <label>Sperre (Minuten)</label>
                    <input type="number" name="cfg_bot_lock_minutes" value="<?= $val('bot_lock_minutes') ?>" min="1" max="1440">
                </div>
            </div>
        </div>

        <!-- NPCs -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">NPCs (Bot-Spieler)</div>
            <div class="config-grid">
                <div class="form-group" style="grid-column:span 2;">
                    <label>NPCs aktivieren</label>
                    <div style="display:flex; gap:1.5rem; margin-top:0.3rem;">
                        <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                            <input type="radio" name="cfg_npc_enabled" value="1"
                                   <?= $val('npc_enabled') == '1' ? 'checked' : '' ?>>
                            Aktiviert
                        </label>
                        <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                            <input type="radio" name="cfg_npc_enabled" value="0"
                                   <?= $val('npc_enabled') != '1' ? 'checked' : '' ?>>
                            Deaktiviert
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label>Anzahl NPCs</label>
                    <input type="number" name="cfg_npc_count" value="<?= $val('npc_count') ?>" min="1" max="500">
                    <span class="form-hint">Zählen zur Gesamtkapazität des Servers</span>
                </div>
                <div class="form-group">
                    <label>Tagesrhythmus</label>
                    <select name="cfg_npc_schedule">
                        <option value="1" <?= $val('npc_schedule') != '0' ? 'selected' : '' ?>>An – feste Online-Zeiten pro NPC</option>
                        <option value="0" <?= $val('npc_schedule') == '0' ? 'selected' : '' ?>>Aus – immer aktiv</option>
                    </select>
                    <span class="form-hint">Jeder NPC hat eigene Online-Fenster (Feierabend, Nachteule, …) und handelt nur dann.</span>
                </div>
                <div class="form-group">
                    <label>Online-Dauer (%)</label>
                    <input type="number" name="cfg_npc_activity" value="<?= $val('npc_activity') ?>" min="10" max="500" step="10">
                    <span class="form-hint">100 = normal, 200 = doppelt so lange online</span>
                </div>
                <div class="form-group">
                    <label>Schwierigkeit</label>
                    <select name="cfg_npc_difficulty">
                        <?php foreach (\DieEwigen\Core\NpcProfile::DIFFICULTY as $dk => $dd): ?>
                        <option value="<?= $dk ?>" <?= (string)$val('npc_difficulty', 'normal') === $dk ? 'selected' : '' ?>><?= htmlspecialchars($dd['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-hint">Schwer: NPCs verbauen ihre Vorräte in Schiffe und Türme, helfen einander eher und schlagen nach Überfällen schneller zurück. Angriffsgrenzen und Neulingsschutz gelten immer.</span>
                </div>
                <div class="form-group" style="grid-column:span 2;">
                    <label>NPC-Angriffe</label>
                    <div style="display:flex; gap:1.5rem; margin-top:0.3rem; flex-wrap:wrap;">
                        <input type="hidden" name="cfg_npc_attack_players" value="0">
                        <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                            <input type="checkbox" name="cfg_npc_attack_players" value="1" <?= $val('npc_attack_players') == '1' ? 'checked' : '' ?>>
                            NPCs greifen Spieler an
                        </label>
                        <input type="hidden" name="cfg_npc_attack_npcs" value="0">
                        <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                            <input type="checkbox" name="cfg_npc_attack_npcs" value="1" <?= $val('npc_attack_npcs') == '1' ? 'checked' : '' ?>>
                            NPCs greifen andere NPCs an
                        </label>
                    </div>
                    <span class="form-hint">Unabhängig davon verteidigen online NPCs immer Spieler und NPCs ihres eigenen Sektors.
                        Angegriffen wird nie im eigenen Sektor und nie, solange dem eigenen Sektor ein Angriff droht.</span>
                </div>
                <div class="form-group">
                    <label>Max. NPC-Angriffe pro Spieler / 24 h</label>
                    <input type="number" name="cfg_npc_attack_max_per_target_day" value="<?= $val('npc_attack_max_per_target_day') ?>" min="0" max="50">
                    <span class="form-hint">Schutz für menschliche Spieler (0 = unbegrenzt)</span>
                </div>
                <div class="form-group">
                    <label>Neulingsschutz vor NPCs (Stunden)</label>
                    <input type="number" name="cfg_npc_newbie_protection_hours" value="<?= $val('npc_newbie_protection_hours') ?>" min="0" max="720">
                    <span class="form-hint">So lange nach Beitritt wird ein Spieler nicht von NPCs angegriffen</span>
                </div>
                <div class="form-group">
                    <label>NPC-Hyperfunk</label>
                    <select name="cfg_npc_chatter">
                        <option value="1" <?= $val('npc_chatter') != '0' ? 'selected' : '' ?>>An – NPCs funken (Verstärkung, Spott, Dank, Hilferufe)</option>
                        <option value="0" <?= $val('npc_chatter') == '0' ? 'selected' : '' ?>>Aus – NPCs schweigen</option>
                    </select>
                </div>
            </div>
            <?php
            // NPC-Übersicht: Persönlichkeit, Rhythmus und heutige Online-Fenster
            $npcList = []; $npcProfiles = [];
            if ($val('npc_enabled') == '1') {
                try {
                    $npcDb       = \DieEwigen\Core\Database::named($server['db_name']);
                    $npcProfiles = \DieEwigen\Core\NpcProfile::all($npcDb);
                    $npcList     = $npcDb->fetchAll(
                        "SELECT p.id, p.player_name, p.race, p.points, p.last_active,
                                sec.number AS sector_num, sys.system_number
                           FROM players p
                           LEFT JOIN systems sys ON sys.player_id = p.id
                           LEFT JOIN sectors sec ON sec.id = sys.sector_id
                          WHERE p.is_npc = 1
                          ORDER BY p.points DESC"
                    );
                } catch (\Throwable) { $npcList = []; }
            }
            $npcActivity = (int)$val('npc_activity', 100);
            $npcSchedule = $val('npc_schedule', 1) != '0';
            ?>
            <?php if ($npcList): ?>
            <details style="margin-top:1rem;">
                <summary style="cursor:pointer; color:var(--accent);">
                    NPC-Übersicht (<?= count($npcList) ?>, davon
                    <?= count(array_filter($npcList, fn($n) => $n['last_active'] && strtotime($n['last_active']) > time() - 300)) ?> online)
                </summary>
                <div style="overflow-x:auto; margin-top:0.75rem;">
                <table class="table" style="font-size:0.8rem;">
                    <thead><tr>
                        <th>Name</th><th>Rasse</th><th>Koord.</th><th style="text-align:right;">Punkte</th>
                        <th>Archetyp</th><th>Rhythmus</th><th>Online heute</th><th title="Effizienz / Aggression / Hilfsbereitschaft / Risiko">Eff / Agg / Hilfe / Risiko</th><th>Letzter Angriff</th><th>Status</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($npcList as $n):
                        $np   = $npcProfiles[(int)$n['id']] ?? null;
                        $arch = $np ? (\DieEwigen\Core\NpcProfile::ARCHETYPES[$np['archetype']] ?? null) : null;
                        $rhy  = $np ? (\DieEwigen\Core\NpcProfile::RHYTHMS[$np['rhythm']]['label'] ?? $np['rhythm']) : '—';
                        $wins = [];
                        if ($np && $npcSchedule) {
                            foreach (\DieEwigen\Core\NpcProfile::sessionsForDay($np, date('Y-m-d'), $npcActivity) as [$s, $e]) {
                                $wins[] = date('H:i', $s) . '–' . date('H:i', $e);
                            }
                        }
                        $isOn = $n['last_active'] && strtotime($n['last_active']) > time() - 300;
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($n['player_name']) ?></td>
                            <td style="color:var(--race-<?= htmlspecialchars($n['race']) ?>);"><?= htmlspecialchars($n['race']) ?></td>
                            <td><?= (int)$n['sector_num'] ?>:<?= (int)$n['system_number'] ?></td>
                            <td style="text-align:right;"><?= number_format((float)$n['points'], 0, ',', '.') ?></td>
                            <td title="<?= htmlspecialchars($arch['desc'] ?? '') ?>"><?= htmlspecialchars($arch['label'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($rhy) ?></td>
                            <td><?= !$npcSchedule ? 'immer' : ($wins ? implode(', ', $wins) : '<span style="color:var(--text-muted);">freier Tag</span>') ?></td>
                            <td><?= $np ? (int)$np['efficiency'] . ' / ' . (int)$np['aggression'] . ' / ' . (int)$np['helpfulness'] . ' / ' . (int)$np['risk'] : '—' ?></td>
                            <td><?= !empty($np['last_attack_at']) ? date('d.m. H:i', strtotime($np['last_attack_at'])) : '—' ?></td>
                            <td style="color:<?= $isOn ? 'var(--neon-green)' : 'var(--text-muted)' ?>;"><?= $isOn ? '● online' : 'offline' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <span class="form-hint">Persönlichkeiten werden bei jedem Rundenreset neu gewürfelt.</span>
            </details>
            <?php endif; ?>
        </div>

        <!-- Siegbedingung -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Siegbedingung</div>
            <div class="config-grid" style="margin-bottom:1rem;">
                <div class="form-group" style="grid-column:span 2;">
                    <label>Modus</label>
                    <div style="display:flex; gap:1.5rem; margin-top:0.3rem;">
                        <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                            <input type="radio" name="cfg_victory_mode" value="points"
                                   <?= $val('victory_mode') === 'points' ? 'checked' : '' ?>>
                            Punktegrenze erreicht
                        </label>
                        <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                            <input type="radio" name="cfg_victory_mode" value="ticks"
                                   <?= $val('victory_mode') === 'ticks' ? 'checked' : '' ?>>
                            Anzahl Wirtschaftsticks gespielt
                        </label>
                    </div>
                    <span class="form-hint">Wenn das Ziel erreicht wird, beginnt der "Erhabenen"-Kampf.</span>
                </div>
                <div class="form-group">
                    <label>Zielwert (Punkte oder WT-Anzahl)</label>
                    <input type="number" name="cfg_victory_value" value="<?= $val('victory_value') ?>" min="0">
                    <span class="form-hint">0 = Siegbedingung deaktiviert</span>
                </div>
                <div class="form-group">
                    <label>Mindestpunkte "Der Erhabene"</label>
                    <input type="number" name="cfg_victory_erhabener_pts" value="<?= $val('victory_erhabener_pts') ?>" min="0">
                    <span class="form-hint">0 = gleich wie Zielwert</span>
                </div>
                <div class="form-group">
                    <label>Haltedauer (WT)</label>
                    <input type="number" name="cfg_victory_erhabener_kts" value="<?= $val('victory_erhabener_kts') ?>" min="1">
                    <span class="form-hint">WT, die der Erhabene ununterbrochen die Führung halten muss</span>
                </div>
            </div>
        </div>

        <!-- Punkte -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Punktesystem</div>
            <div class="config-grid">
                <div class="form-group">
                    <label>Punkte pro Kollektor</label>
                    <input type="number" name="cfg_points_per_collector" value="<?= $val('points_per_collector') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Agenten-Cap für Punkte</label>
                    <input type="number" name="cfg_points_agent_cap" value="<?= $val('points_agent_cap') ?>" min="0">
                    <span class="form-hint">Agenten geben Punkte nur bis zu dieser Anzahl.</span>
                </div>
                <div class="form-group">
                    <label>Punkte pro Agent (bis Cap)</label>
                    <input type="number" name="cfg_points_per_agent" value="<?= $val('points_per_agent') ?>" min="0">
                </div>
            </div>
        </div>

    </div><!-- /tab rules -->

        <!-- Save-Leiste: gilt für alle Form-Tabs, ausgeblendet im Battleround-Tab -->
        <div id="form-save-bar" style="display:flex; gap:1rem; justify-content:flex-end; margin-top:0.5rem;">
            <a href="<?= url('/admin') ?>" class="btn btn-ghost">Abbrechen</a>
            <button type="submit" class="btn btn-primary btn-lg">Änderungen speichern</button>
        </div>

    </form>

    <!-- ═══════════════════════════════════════════════════════════════════════
         TAB: ALLGEMEIN – Rundensteuerung (eigene Forms, außerhalb des Save-Forms;
         zweiter Bereich mit data-tab-pane="general", wird mit dem Tab eingeblendet)
         ═══════════════════════════════════════════════════════════════════════ -->
    <div class="tab-pane active" data-tab-pane="general">

    <div class="card" style="margin-top:1.5rem; border-color:#1f5a3a;">
        <div class="card-title">Rundensteuerung</div>

        <!-- Status -->
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:0.75rem; margin-bottom:1.25rem; padding:0.75rem; background:var(--bg-mid); border-radius:var(--radius); font-size:0.8rem;">
            <div>
                <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em;">Status</div>
                <div style="font-weight:600; color:<?= $ticksOn ? 'var(--neon-green)' : 'var(--text-dim)' ?>;">
                    <?= $brActive ? '⚔ Battleround aktiv' : ($ticksOn ? 'Runde läuft (Ticks an)' : 'Ticks gestoppt') ?>
                </div>
            </div>
            <div>
                <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em;">Geplanter Rundenstart</div>
                <div style="font-weight:600;"><?= $fmt($nrStartAt) ?></div>
            </div>
            <div>
                <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em;">Battleround-Ende + Auto-Reset</div>
                <div><?= $fmt($brEndAt) ?></div>
            </div>
        </div>

        <!-- Neue Runde starten: geplant oder sofort -->
        <div style="margin-bottom:1.5rem;">
            <h3 style="font-size:0.9rem; color:var(--neon-green); margin:0 0 0.6rem;">Neue Runde starten</h3>
            <p style="font-size:0.78rem; color:var(--text-muted); margin-bottom:0.75rem;">
                Setzt <strong>alle Spieler zurück in Sektor 1</strong> (Startsektor) und aktiviert die Ticks (KT/WT/NPC).
                Üblicherweise vorher einen Rundenreset durchführen. Ein geplanter Start wird vom Cron zur angegebenen Zeit ausgelöst
                und muss mindestens 1 h nach einem geplanten Battleround-Ende liegen.
            </p>

            <form method="POST" action="<?= url('/admin/server/'.$server['id'].'/round/schedule') ?>" style="margin-bottom:0.9rem;">
                <div style="display:flex; gap:0.5rem; align-items:flex-end; flex-wrap:wrap;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label>Start planen</label>
                        <input type="datetime-local" name="next_round_start_at" value="<?= $toLocal($nrStartAt) ?>">
                    </div>
                    <button type="submit" class="btn btn-outline">Rundenstart planen</button>
                    <?php if ($nrStartAt): ?>
                    <button type="submit" name="clear" value="1" class="btn btn-ghost" formnovalidate
                            onclick="return confirm('Geplanten Rundenstart entfernen?');">Plan entfernen</button>
                    <?php endif; ?>
                </div>
            </form>

            <form method="POST" action="<?= url('/admin/server/'.$server['id'].'/round/start') ?>"
                  onsubmit="return confirm('Neue Runde jetzt starten? Alle Spieler werden in Sektor 1 versetzt und die Ticks laufen sofort.');">
                <button type="submit" class="btn btn-outline" <?= $ticksOn && !$brActive ? 'disabled' : '' ?>>
                    ▶ Neue Runde jetzt starten
                </button>
                <?php if ($ticksOn && !$brActive): ?>
                <span style="font-size:0.75rem; color:var(--text-muted); margin-left:0.5rem;">Ticks laufen bereits</span>
                <?php endif; ?>
            </form>
        </div>

        <!-- Rundenreset NOW (gefährlich) -->
        <div style="padding-top:1rem; border-top:1px solid #7a1f1f;">
            <h3 style="font-size:0.9rem; color:#f87171; margin:0 0 0.6rem;">⚠ Rundenreset jetzt durchführen</h3>
            <p style="font-size:0.78rem; color:var(--text-muted); margin-bottom:0.75rem;">
                Löscht <strong>alle</strong> Gebäude, Forschungen, Schiffe, Sonden, Agenten, Kollektoren, Allianzen,
                Hyperfunk- und Systemnachrichten, Sektordaten (inkl. Sektorartefakte), Bauaufträge, Flotten und den Tick-Zähler (neue Runde beginnt bei WT 0).
                Spieler-Accounts bleiben erhalten, werden auf Startwerte zurückgesetzt (Punkte 0, Rang Omega, Startressourcen)
                und <strong>zurück in Sektor 1</strong> versetzt.
                Setzt <code>ticks_enabled = 0</code> – danach die neue Runde sofort oder geplant starten.
                <strong>Nicht übernommen</strong> (Spieler + Servermitgliedschaft gelöscht, Portal-Account bleibt):
                Spieler im Löschmodus, im Inaktivitäts-Urlaub und ohne Login seit
                <?= (int)$val('round_purge_inactive_days') ?: '–' ?> Tagen (Spielregeln → Inaktive Accounts). NPCs und selbst gewählter Urlaub bleiben.
            </p>
            <details style="margin-bottom:0.75rem; font-size:0.8rem;">
                <summary style="cursor:pointer;">Würden jetzt nicht übernommen: <strong><?= count($purgePreview ?? []) ?></strong> Spieler</summary>
                <?php if (!empty($purgePreview)): ?>
                <div class="table-wrap" style="margin-top:0.5rem;">
                <table style="font-size:0.78rem;">
                    <thead><tr><th>Spieler</th><th>Grund</th><th>Zuletzt aktiv</th></tr></thead>
                    <tbody>
                    <?php foreach ($purgePreview as $pp): ?>
                        <tr>
                            <td><?= htmlspecialchars($pp['player_name']) ?></td>
                            <td><?= htmlspecialchars($pp['reason']) ?></td>
                            <td><?= $pp['last_active'] ? date('d.m.Y H:i', strtotime($pp['last_active'])) : '–' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php else: ?>
                <p class="text-muted" style="margin:0.4rem 0 0;">Keine.</p>
                <?php endif; ?>
            </details>
            <p style="font-size:0.78rem; color:#f87171; margin-bottom:0.75rem;">
                Zur Bestätigung den Server-Slug <code style="color:#f87171;"><?= htmlspecialchars($server['slug']) ?></code> exakt eintippen:
            </p>
            <form method="POST" action="<?= url('/admin/server/'.$server['id'].'/round/reset') ?>"
                  onsubmit="return confirm('LETZTE WARNUNG — Rundenreset ist UNWIDERRUFLICH. Wirklich ausführen?');">
                <div style="display:flex; gap:0.5rem; align-items:flex-start; max-width:520px;">
                    <input type="text" name="confirm_slug"
                           placeholder="Server-Slug eintippen…" autocomplete="off"
                           style="flex:1; border-color:#7a1f1f;">
                    <button type="submit" class="btn btn-outline" style="border-color:#7a1f1f; color:#f87171;">
                        Rundenreset ausführen
                    </button>
                </div>
            </form>
        </div>
    </div>

    </div><!-- /tab general – Rundensteuerung -->

    <!-- ═══════════════════════════════════════════════════════════════════════
         TAB: BATTLEROUND (eigene Forms, außerhalb des Save-Forms)
         ═══════════════════════════════════════════════════════════════════════ -->
    <div class="tab-pane" data-tab-pane="battleround">

    <div class="card" style="margin-top:0; border-color:#7a5a10;">
        <div class="card-title" style="color:var(--gold);">⚔ Battleround</div>

        <!-- Status -->
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:0.75rem; margin-bottom:1.25rem; padding:0.75rem; background:var(--bg-mid); border-radius:var(--radius); font-size:0.8rem;">
            <div>
                <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em;">Status</div>
                <div style="font-weight:600; color:<?= $brActive ? 'var(--gold)' : 'var(--text-dim)' ?>;">
                    <?= $brActive ? '⚔ Battleround aktiv' : ($ticksOn ? 'Normale Runde läuft' : 'Ticks gestoppt') ?>
                </div>
            </div>
            <div>
                <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em;">Geplanter Start</div>
                <div><?= $fmt($brStartAt) ?></div>
            </div>
            <div>
                <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em;">Geplantes Ende + Reset</div>
                <div><?= $fmt($brEndAt) ?></div>
            </div>
            <div>
                <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em;">Neue Runde startet</div>
                <div><?= $fmt($nrStartAt) ?></div>
            </div>
            <div>
                <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em;">Auto nach Rundenende</div>
                <div><?= $autoHrs ? "+{$autoHrs} h" : '—' ?></div>
            </div>
        </div>

        <!-- Battleround sofort starten -->
        <div style="margin-bottom:1.5rem;">
            <h3 style="font-size:0.9rem; color:var(--gold); margin:0 0 0.6rem;">Battleround sofort starten</h3>
            <p style="font-size:0.78rem; color:var(--text-muted); margin-bottom:0.75rem;">
                Schaltet alle Gebäude (außer Sektorgebäude) und Forschungen für jeden berechtigten Spieler frei.
                Vergibt die unten eingetragenen Ressourcen + Kollektoren. Holt alle Flotten nach Hause.
                Spieler im <strong>Löschmodus</strong> werden ignoriert; <strong>Urlaubsmodus</strong> wird einbezogen.
                Battleround läuft ohne Punkt-/WT-Limit weiter, bis sie manuell oder per Zeitplan beendet wird.
            </p>
            <p style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.5rem;">
                Eingegebene Werte werden gespeichert und beim nächsten Auto-Trigger durch den Cron erneut verwendet.
            </p>
            <form method="POST" action="<?= url('/admin/server/'.$server['id'].'/battleround/start') ?>"
                  onsubmit="return confirm('Battleround jetzt starten? Alle berechtigten Spieler bekommen Vollausbau + Ressourcen.');">
                <div class="config-grid" style="margin-bottom:0.75rem;">
                    <div class="form-group"><label>Multiplex / Spieler</label><input type="number" name="multiplex"   value="<?= $val('battleround_multiplex')  ?>" min="0"></div>
                    <div class="form-group"><label>Dyharra / Spieler</label><input  type="number" name="dyharra"     value="<?= $val('battleround_dyharra')    ?>" min="0"></div>
                    <div class="form-group"><label>Iradium / Spieler</label><input  type="number" name="iradium"     value="<?= $val('battleround_iradium')    ?>" min="0"></div>
                    <div class="form-group"><label>Eternium / Spieler</label><input type="number" name="eternium"    value="<?= $val('battleround_eternium')   ?>" min="0"></div>
                    <div class="form-group"><label>Tronic / Spieler</label><input   type="number" name="tronic"      value="<?= $val('battleround_tronic')     ?>" min="0"></div>
                    <div class="form-group"><label>Kollektoren / Spieler</label><input type="number" name="collectors" value="<?= $val('battleround_collectors') ?>" min="0"></div>
                </div>
                <div style="display:flex; gap:1.25rem; flex-wrap:wrap; margin-bottom:0.75rem;">
                    <label class="form-check" style="display:flex; align-items:center; gap:0.4rem; font-size:0.82rem;">
                        <input type="checkbox" name="include_npc" value="1" <?= (int)($config['battleround_include_npc'] ?? $defaults['battleround_include_npc'] ?? 0) === 1 ? 'checked' : '' ?>> NPCs einbeziehen
                    </label>
                    <label class="form-check" style="display:flex; align-items:center; gap:0.4rem; font-size:0.82rem;">
                        <input type="checkbox" name="include_sector1" value="1" <?= (int)($config['battleround_include_sector1'] ?? $defaults['battleround_include_sector1'] ?? 0) === 1 ? 'checked' : '' ?>> Spieler in Sektor 1 einbeziehen
                    </label>
                </div>
                <button type="submit" class="btn btn-primary">⚔ Battleround starten</button>
            </form>
        </div>

        <!-- Zeitplan -->
        <div style="margin-bottom:1.5rem; padding-top:1rem; border-top:1px solid var(--border);">
            <h3 style="font-size:0.9rem; color:var(--accent); margin:0 0 0.6rem;">Zeitplan</h3>
            <p style="font-size:0.78rem; color:var(--text-muted); margin-bottom:0.75rem;">
                Cron prüft jede Minute: bei Erreichen von <em>Battleround-Ende</em> wird automatisch ein Rundenreset durchgeführt.
                Den Start der neuen Runde planst du im Tab <em>Allgemein → Rundensteuerung</em> (min. 1 h nach dem Battleround-Ende).
                Auto-After-Hours startet eine Battleround N Stunden nachdem ein Spieler die normale Runde gewonnen hat.
            </p>
            <form method="POST" action="<?= url('/admin/server/'.$server['id'].'/battleround/schedule') ?>">
                <div class="config-grid" style="margin-bottom:0.75rem;">
                    <div class="form-group">
                        <label>Battleround-Ende (Auto-Reset)</label>
                        <input type="datetime-local" name="battleround_end_at" value="<?= $toLocal($brEndAt) ?>">
                    </div>
                    <div class="form-group">
                        <label>Auto-Battleround N Stunden nach Rundenende</label>
                        <input type="number" name="auto_battleround_hours_after_end" value="<?= htmlspecialchars((string)($autoHrs ?? '')) ?>" min="0" placeholder="leer = aus">
                    </div>
                </div>
                <div style="display:flex; gap:0.75rem;">
                    <button type="submit" class="btn btn-outline">Zeitplan speichern</button>
                    <button type="submit" formaction="<?= url('/admin/server/'.$server['id'].'/battleround/cancel') ?>"
                            class="btn btn-ghost"
                            onclick="return confirm('Battleround-Zeitplan (Start/Ende) abbrechen?');">
                        Battleround-Zeitplan abbrechen
                    </button>
                </div>
            </form>
        </div>
    </div>

    </div><!-- /tab battleround -->

</div>

<script>
function updateTotal() {
    const s = parseInt(document.querySelector('[name="cfg_sector_count"]').value) || 0;
    const p = parseInt(document.querySelector('[name="cfg_systems_per_sector"]').value) || 0;
    document.getElementById('total_players').textContent = (s * p).toLocaleString('de') + ' Spieler';
}

// ─── Tab-Navigation ───────────────────────────────────────────────────────────
(function() {
    const nav    = document.getElementById('settings-tabs');
    const panes  = document.querySelectorAll('[data-tab-pane]');
    const saveBar= document.getElementById('form-save-bar');
    const STORAGE_KEY = 'serverAdminTab:<?= (int)$server['id'] ?>';

    function activate(tab) {
        nav.querySelectorAll('button').forEach(b =>
            b.classList.toggle('active', b.dataset.tab === tab)
        );
        panes.forEach(p =>
            p.classList.toggle('active', p.dataset.tabPane === tab)
        );
        if (saveBar) saveBar.style.display = (tab === 'battleround') ? 'none' : '';
        try { localStorage.setItem(STORAGE_KEY, tab); } catch(_) {}
        if (history.replaceState) {
            const h = '#tab-' + tab;
            if (location.hash !== h) history.replaceState(null, '', h);
        }
    }

    nav.addEventListener('click', e => {
        const btn = e.target.closest('button[data-tab]');
        if (btn) activate(btn.dataset.tab);
    });

    // Initialer Tab: URL-Hash → localStorage → "general"
    let initial = 'general';
    if (location.hash.startsWith('#tab-')) initial = location.hash.slice(5);
    else { try { initial = localStorage.getItem(STORAGE_KEY) || 'general'; } catch(_) {} }
    if (!document.querySelector('[data-tab-pane="'+initial+'"]')) initial = 'general';
    activate(initial);
})();
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
