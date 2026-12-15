<?php
$pageTitle = 'Server anlegen';
require ROOT . '/src/Views/partials/header.php';

$d = fn(string $key, mixed $fallback = '') =>
    htmlspecialchars((string)($_POST['cfg_'.$key] ?? $defaults[$key] ?? $fallback));
?>

<div class="container">

    <div style="margin-bottom:2rem;">
        <a href="<?= url('/admin') ?>" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">← Zurück</a>
        <h1 class="page-title">Neuen Server anlegen</h1>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="<?= url('/admin/server/create') ?>">

        <!-- Basis -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Server-Informationen</div>
            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Servername</label>
                    <input type="text" id="name" name="name"
                           value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
                           required placeholder="SDE" oninput="onNameInput(this.value)">
                    <span class="form-hint">URL-Kürzel wird automatisch aus dem Namen erzeugt.</span>
                </div>
                <div class="form-group">
                    <label for="db_name">Datenbankname</label>
                    <input type="text" id="db_name" name="db_name"
                           value="<?= htmlspecialchars($_POST['db_name'] ?? '') ?>"
                           required placeholder="die_ewigen_srv_sde"
                           pattern="[A-Za-z0-9_]+" minlength="2" maxlength="64">
                    <span class="form-hint">Tatsächlicher Name der MySQL-/MariaDB-Datenbank. Auf Shared Hosting muss die DB ggf. vorab leer angelegt sein.</span>
                </div>
                <div class="form-group">
                    <label for="galaxy_name">Universumsname</label>
                    <input type="text" id="galaxy_name" name="galaxy_name"
                           value="<?= htmlspecialchars($_POST['galaxy_name'] ?? '') ?>"
                           placeholder="z.B. Altair-Universum">
                </div>
                <div class="form-group">
                    <label for="type">Server-Typ</label>
                    <select id="type" name="type">
                        <option value="production" <?= ($_POST['type'] ?? '') === 'production' ? 'selected' : '' ?>>Produktiv (PROD)</option>
                        <option value="dev"        <?= ($_POST['type'] ?? '') === 'dev'        ? 'selected' : '' ?>>Entwicklung (DEV) – resetbar</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="active">Aktiv</option>
                        <option value="maintenance">Wartungsmodus</option>
                        <option value="closed">Geschlossen</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="registration">Registrierung</label>
                    <select id="registration" name="registration">
                        <option value="open">Offen</option>
                        <option value="invite">Nur auf Einladung</option>
                        <option value="closed">Geschlossen</option>
                    </select>
                </div>
                <div class="form-group" style="align-self:end;">
                    <label class="form-check">
                        <input type="checkbox" name="visible" value="1"
                               <?= isset($_POST['visible']) || !isset($_POST['name']) ? 'checked' : '' ?>>
                        Im Portal sichtbar
                    </label>
                </div>
                <div class="form-group" style="align-self:end;">
                    <label class="form-check">
                        <input type="checkbox" name="ticks_enabled" value="1"
                               <?= isset($_POST['ticks_enabled']) ? 'checked' : '' ?>>
                        Ticks aktiv (WT/KT laufen)
                    </label>
                    <span class="form-hint">Standard: deaktiviert – erst nach Rundenstart einschalten.</span>
                </div>
            </div>
        </div>

        <!-- Tick-System -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Tick-System</div>
            <div class="alert alert-info" style="margin-bottom:1rem;">
                <strong>WT</strong> (Wirtschaftstick) – Kollektoren, Wandler, Bau, Forschung, Tronics &nbsp;·&nbsp;
                <strong>KT</strong> (Kampftick) – Flottenbewegungen, Kämpfe, Geheimdienstmissionen
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label for="cfg_wt_interval">Wirtschaftstick-Intervall (Minuten)</label>
                    <input type="number" id="cfg_wt_interval" name="cfg_wt_interval"
                           value="<?= $d('wt_interval') ?>" min="1">
                    <span class="form-hint">z.B. 60 = stündlich, 30 = halbstündlich</span>
                </div>
                <div class="form-group">
                    <label for="cfg_kt_interval">Kampftick-Intervall (Minuten)</label>
                    <input type="number" id="cfg_kt_interval" name="cfg_kt_interval"
                           value="<?= $d('kt_interval') ?>" min="1">
                    <span class="form-hint">z.B. 15 = alle 15 Minuten</span>
                </div>
                <div class="form-group">
                    <label for="cfg_speed_factor">Geschwindigkeitsfaktor</label>
                    <input type="number" id="cfg_speed_factor" name="cfg_speed_factor"
                           value="<?= $d('speed_factor') ?>" min="0.1" max="100" step="0.1">
                    <span class="form-hint">1.0 = normal · 10.0 = DEV</span>
                </div>
            </div>
        </div>

        <!-- Sektor-Struktur -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Sektor-Struktur</div>
            <div class="config-grid">
                <div class="form-group">
                    <label for="cfg_sector_count">Anzahl Spielsektoren</label>
                    <input type="number" id="cfg_sector_count" name="cfg_sector_count" max="<?= \DieEwigen\Core\ServerLimits::MAX_SECTORS ?>"
                           value="<?= $d('sector_count') ?>" min="1"
                           oninput="updateTotal()">
                    <span class="form-hint">Sektor 1 (Startsektor) ist zusätzlich und wird nicht mitgezählt.</span>
                </div>
                <div class="form-group">
                    <label for="cfg_systems_per_sector">Systeme pro Sektor (Max.)</label>
                    <input type="number" id="cfg_systems_per_sector" name="cfg_systems_per_sector" max="<?= \DieEwigen\Core\ServerLimits::MAX_PLAYERS_PER_SECTOR ?>"
                           value="<?= $d('systems_per_sector') ?>" min="1"
                           oninput="updateTotal()">
                </div>
                <div class="form-group">
                    <label>Gesamtkapazität</label>
                    <div id="total_players" style="
                        background:var(--bg-deep); border:1px solid var(--border-bright);
                        border-radius:var(--radius); padding:0.6rem 0.9rem;
                        color:var(--accent); font-weight:600; font-size:0.9rem;">
                        <?= ($defaults['sector_count'] ?? 5) * ($defaults['systems_per_sector'] ?? 100) ?> Spieler
                    </div>
                    <span class="form-hint">Sektoren × Systeme pro Sektor</span>
                </div>
                <div class="form-group">
                    <label for="cfg_sector_promotion_points">Aufstiegspunkte</label>
                    <input type="number" id="cfg_sector_promotion_points" name="cfg_sector_promotion_points"
                           value="<?= $d('sector_promotion_points') ?>" min="1">
                    <span class="form-hint">Punkte ab denen Spieler in höhere Sektoren aufsteigen.</span>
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
                    <input type="number" name="cfg_<?= $key ?>" value="<?= $d($key) ?>" min="0">
                </div>
                <?php endforeach; ?>
                <div class="form-group">
                    <label>Späteinsteigerbonus (%)</label>
                    <input type="number" name="cfg_late_join_pct" value="<?= $d('late_join_pct') ?>" min="0" max="500">
                    <span class="form-hint">Einmalig beim Beitritt: Grundertrag × gelaufene WT × dieser Anteil (Original 20, 0 = aus)</span>
                </div>
                <div class="form-group">
                    <label>Späteinsteigerbonus: höchstens WT</label>
                    <input type="number" name="cfg_late_join_max_wt" value="<?= $d('late_join_max_wt') ?>" min="0">
                    <span class="form-hint">Original 40.000 (0 = ohne Grenze)</span>
                </div>
            </div>
        </div>

        <!-- Kollektoren -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Kollektoren & Energie</div>
            <div class="alert alert-info" style="margin-bottom:1rem;">
                Kollektoren produzieren pro WT Energie, die <strong>direkt und verlustfrei</strong>
                an aktive Wandler fließt. Energie ist kein lagerbarer Rohstoff.
            </div>
            <div class="config-grid">
                <div class="form-group" style="grid-column:1/-1;">
                    <span class="form-hint">Kosten nach dem Original: <strong>Basis + ⌊n² ÷ Teiler × Faktor⌋</strong>, n = vorhandene + im Bau befindliche Kollektoren (steigt beim Mehrfachbau je Kollektor). Original: Multiplex 1000 + n²/20·150, Dyharra 100 + n²/20·20.</span>
                </div>
                <div class="form-group">
                    <label>Basiskosten Multiplex</label>
                    <input type="number" name="cfg_collector_base_cost_m" value="<?= $d('collector_base_cost_m') ?>" min="0">
                    <span class="form-hint">Kosten des 1. Kollektors (Original 1000)</span>
                </div>
                <div class="form-group">
                    <label>Basiskosten Dyharra</label>
                    <input type="number" name="cfg_collector_base_cost_d" value="<?= $d('collector_base_cost_d') ?>" min="0">
                    <span class="form-hint">Kosten des 1. Kollektors (Original 100)</span>
                </div>
                <div class="form-group">
                    <label>Steigerungsfaktor Multiplex</label>
                    <input type="number" name="cfg_collector_cost_factor_m" value="<?= $d('collector_cost_factor_m') ?>" min="0" step="0.01">
                    <span class="form-hint">Faktor auf n²/Teiler (Original 150)</span>
                </div>
                <div class="form-group">
                    <label>Steigerungsfaktor Dyharra</label>
                    <input type="number" name="cfg_collector_cost_factor_d" value="<?= $d('collector_cost_factor_d') ?>" min="0" step="0.01">
                    <span class="form-hint">Faktor auf n²/Teiler (Original 20)</span>
                </div>
                <div class="form-group">
                    <label>Teiler (n²)</label>
                    <input type="number" name="cfg_collector_cost_divisor" value="<?= $d('collector_cost_divisor') ?>" min="1" step="0.01">
                    <span class="form-hint">Original 20 – größer = flachere Kurve</span>
                </div>
                <div class="form-group">
                    <label>Energie pro Kollektor/WT</label>
                    <input type="number" name="cfg_collector_energy_per_wt" value="<?= $d('collector_energy_per_wt') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Max. Kollektoren (0 = unbegrenzt)</label>
                    <input type="number" name="cfg_collector_max" value="<?= $d('collector_max') ?>" min="0">
                    <span class="form-hint">Max. baubare Kollektoren (geklaute zählen nicht)</span>
                </div>
                <div class="form-group">
                    <label>Bauzeit Kollektor (WT)</label>
                    <input type="number" name="cfg_collector_build_wt" value="<?= $d('collector_build_wt') ?>" min="1" max="100">
                    <span class="form-hint">Wie viele Wirtschaftsticks ein Kollektor im Bau ist.</span>
                </div>
                <div class="form-group">
                    <label>Energie pro Kriegsartefakt/WT</label>
                    <input type="number" name="cfg_war_artifact_energy_per_wt" value="<?= $d('war_artifact_energy_per_wt') ?>" min="0">
                    <span class="form-hint">Kriegsartefakte liefern dauerhaft Energie wie ein Kollektor (Original 100, 0 = aus).</span>
                </div>
                <div class="form-group">
                    <label>Kriegsartefakt je verlorene Punkte (Angreifer)</label>
                    <input type="number" name="cfg_war_artifact_points_attacker" value="<?= $d('war_artifact_points_attacker') ?>" min="0">
                    <span class="form-hint">Je <strong>volle</strong> Menge verlorener Einheitenpunkte ein Artefakt (Original 500.000, 0 = keine).</span>
                </div>
                <div class="form-group">
                    <label>Kriegsartefakt je verlorene Punkte (Verteidiger)</label>
                    <input type="number" name="cfg_war_artifact_points_defender" value="<?= $d('war_artifact_points_defender') ?>" min="0">
                    <span class="form-hint">Verlorene Schiffe und Türme zusammen (Original 450.000, 0 = keine).</span>
                </div>

            </div>
        </div>

        <!-- Wandler -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Wandler – Energiekosten pro Ressource</div>
            <p class="text-sm text-dim" style="margin-bottom:1rem;">
                Wieviel Energie kostet 1 Einheit der jeweiligen Ressource. Spieler teilen ihre Gesamtenergie prozentual auf ihre aktiven Wandler auf.
            </p>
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
                            <input type="number" name="cfg_<?= $key ?>" value="<?= $d($key) ?>" min="1" step="0.5">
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
                            <input type="number" name="cfg_<?= $key ?>" value="<?= $d($key) ?>" min="1" step="0.5">
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>






        <!-- Grundertrag & Handel -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Grundertrag & Handel</div>

            <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.5rem;">Grundertrag pro WT (unabhängig von Gebäuden)</div>
            <div class="config-grid" style="margin-bottom:1rem;">
                <div class="form-group">
                    <label>Multiplex / WT</label>
                    <input type="number" name="cfg_base_income_multiplex" value="<?= $d('base_income_multiplex') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Dyharra / WT</label>
                    <input type="number" name="cfg_base_income_dyharra" value="<?= $d('base_income_dyharra') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Iradium / WT</label>
                    <input type="number" name="cfg_base_income_iradium" value="<?= $d('base_income_iradium') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Eternium / WT</label>
                    <input type="number" name="cfg_base_income_eternium" value="<?= $d('base_income_eternium') ?>" min="0">
                </div>
            </div>

            <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.5rem; padding-top:0.5rem; border-top:1px solid var(--border);">Bonus mit Planetarer Börse gebaut</div>
            <div class="config-grid" style="margin-bottom:1rem;">
                <div class="form-group">
                    <label>Multiplex / WT</label>
                    <input type="number" name="cfg_trade_bonus_boerse_multiplex" value="<?= $d('trade_bonus_boerse_multiplex') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Dyharra / WT</label>
                    <input type="number" name="cfg_trade_bonus_boerse_dyharra" value="<?= $d('trade_bonus_boerse_dyharra') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Iradium / WT</label>
                    <input type="number" name="cfg_trade_bonus_boerse_iradium" value="<?= $d('trade_bonus_boerse_iradium') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Eternium / WT</label>
                    <input type="number" name="cfg_trade_bonus_boerse_eternium" value="<?= $d('trade_bonus_boerse_eternium') ?>" min="0">
                </div>
            </div>

            <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.5rem; padding-top:0.5rem; border-top:1px solid var(--border);">Bonus mit Weltraumhandelsgilde gebaut (überschreibt Börse-Bonus)</div>
            <div class="config-grid">
                <div class="form-group">
                    <label>Multiplex / WT</label>
                    <input type="number" name="cfg_trade_bonus_gilde_multiplex" value="<?= $d('trade_bonus_gilde_multiplex') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Dyharra / WT</label>
                    <input type="number" name="cfg_trade_bonus_gilde_dyharra" value="<?= $d('trade_bonus_gilde_dyharra') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Iradium / WT</label>
                    <input type="number" name="cfg_trade_bonus_gilde_iradium" value="<?= $d('trade_bonus_gilde_iradium') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Eternium / WT</label>
                    <input type="number" name="cfg_trade_bonus_gilde_eternium" value="<?= $d('trade_bonus_gilde_eternium') ?>" min="0">
                </div>
            </div>
        </div>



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
                <div class="form-group"><label>Max. Erfolgschance (%)</label><input type="number" name="cfg_intel_success_cap" value="<?= $d('intel_success_cap') ?>" min="1" max="100"><span class="form-hint">Original: 98</span></div>
                <div class="form-group"><label>Sektor 1 sperren (0/1)</label><input type="number" name="cfg_intel_block_sector1" value="<?= $d('intel_block_sector1') ?>" min="0" max="1"><span class="form-hint">1 = keine Sonden/Agenten von oder nach Sektor 1 (Original)</span></div>
            </div>
            <div style="font-size:0.72rem; color:var(--text-muted); margin:0.75rem 0 0.5rem;">Sabotage – Wirkungsdauer, Abklingzeit pro Ziel, Wirkung</div>
            <div class="config-grid">
                <div class="form-group"><label>Kollektoren: Dauer (WT)</label><input type="number" name="cfg_sab_collector_duration" value="<?= $d('sab_collector_duration') ?>" min="0"><span class="form-hint">Original: 20</span></div>
                <div class="form-group"><label>Kollektoren: Abklingzeit (WT)</label><input type="number" name="cfg_sab_collector_cooldown" value="<?= $d('sab_collector_cooldown') ?>" min="0"><span class="form-hint">Original: 96</span></div>
                <div class="form-group"><label>Kollektoren: −Energie je Kollektor</label><input type="number" name="cfg_sab_collector_malus" value="<?= $d('sab_collector_malus') ?>" min="0" step="0.1"><span class="form-hint">Original: 6</span></div>
                <div class="form-group"><label>Raumwerft: Dauer (WT)</label><input type="number" name="cfg_sab_shipyard_duration" value="<?= $d('sab_shipyard_duration') ?>" min="0"><span class="form-hint">Original: 12 – keine neuen Schiffe</span></div>
                <div class="form-group"><label>Raumwerft: Abklingzeit (WT)</label><input type="number" name="cfg_sab_shipyard_cooldown" value="<?= $d('sab_shipyard_cooldown') ?>" min="0"><span class="form-hint">Original: 96</span></div>
                <div class="form-group"><label>Missionssystem: Dauer (WT)</label><input type="number" name="cfg_sab_missions_duration" value="<?= $d('sab_missions_duration') ?>" min="0"><span class="form-hint">Original: 20</span></div>
                <div class="form-group"><label>Missionssystem: Abklingzeit (WT)</label><input type="number" name="cfg_sab_missions_cooldown" value="<?= $d('sab_missions_cooldown') ?>" min="0"><span class="form-hint">Original: 96</span></div>
                <div class="form-group"><label>Missionssystem: Dauer neuer Missionen +%</label><input type="number" name="cfg_sab_missions_pct" value="<?= $d('sab_missions_pct') ?>" min="0" step="0.1"><span class="form-hint">Original: 10</span></div>
            </div>
        </div>




        <!-- Kampf -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Kampf</div>
            <div class="config-grid">
                <div class="form-group">
                    <label>Schiffs- &amp; Verteidigungswerte</label>
                    <?php $__utCur = (int)$d('unit_template', 0); ?>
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
                        <option value="<?= $fmK ?>" <?= (string)$d('combat_fire_mode', 'chain') === $fmK ? 'selected' : '' ?>><?= htmlspecialchars($fmL) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-hint">Original: jede Klasse feuert ihre Ziele der Reihe nach, Kanonenfutter schützt die Großkampfschiffe vollständig. Anteilig: Feuer verteilt sich nach Größe × Wirkung auf alle Ziele – Futter fängt das meiste ab, ganz verschont bleibt keiner.</span>
                </div>
                <div class="form-group">
                    <label>Kampf abspielen</label>
                    <select name="cfg_battle_replay">
                        <option value="1" <?= (int)$d('battle_replay', 1) === 1 ? 'selected' : '' ?>>An</option>
                        <option value="0" <?= (int)$d('battle_replay', 1) === 0 ? 'selected' : '' ?>>Aus</option>
                    </select>
                    <span class="form-hint">Knopf im Kampfbericht, der den Ablauf Schritt für Schritt zeigt. Aus = Bericht wie bisher.</span>
                </div>
                <div class="form-group">
                    <label>Verteidigungsbonus (%)</label>
                    <input type="number" name="cfg_defense_bonus" value="<?= $d('defense_bonus', 0) ?>" min="0" max="100">
                    <span class="form-hint">Zusätzliche HP für Verteidiger und Türme. Original: 0</span>
                </div>
                <div class="form-group">
                    <label>Planetarer Schild (%)</label>
                    <input type="number" name="cfg_planetary_shield_pct" value="<?= $d('planetary_shield_pct', 10) ?>" min="0" max="100">
                    <span class="form-hint">Weniger Turmverluste mit Gebäude „Planetarer Schild“. Original: 10</span>
                </div>
                <div class="form-group">
                    <label>Planetare Schilderweiterung (%)</label>
                    <input type="number" name="cfg_planetary_shield_ext_pct" value="<?= $d('planetary_shield_ext_pct', 5) ?>" min="0" max="100">
                    <span class="form-hint">Schwächt die EMP-Wirkung (Lähmung) des Angreifers. Original: 5</span>
                </div>
                <div class="form-group">
                    <label>Max. Kollektoren stehlen (%)</label>
                    <input type="number" name="cfg_collector_steal_pct" value="<?= $d('collector_steal_pct') ?>" min="0" max="100">
                    <span class="form-hint">Maximal % der Kollektoren die gestohlen werden können (1 Transmitter pro Kollektor)</span>
                </div>
                <div class="form-group">
                    <label>Recyclotron (%)</label>
                    <input type="number" name="cfg_recyclotron_rate" value="<?= $d('recyclotron_rate') ?>" min="0" max="100">
                    <span class="form-hint">Angegriffenes Ziel mit Recyclotron erhält diesen Anteil der Baukosten seiner zerstörten Schiffe/Anlagen zurück (ohne Tronic)</span>
                </div>
            </div>

            <!-- Wirkungsgrad – nur globale Freigrenze, Support-Werte stehen rassenspezifisch im Techtree -->
            <div style="font-size:0.72rem; color:var(--text-muted); margin:1rem 0 0.5rem; text-transform:uppercase; letter-spacing:0.04em; border-top:1px solid var(--border); padding-top:0.75rem;">
                Wirkungsgrad – Freigrenze
            </div>
            <div class="config-grid">
                <div class="form-group">
                    <label>Freigrenze Kleinschiffe</label>
                    <input type="number" name="cfg_wg_uanz" value="<?= $d('wg_uanz', 500) ?>" min="0" max="9999">
                    <span class="form-hint">Bis zu dieser Anzahl Jagdboote ist kein Support durch Großkampfschiffe nötig (Original: 500)</span>
                </div>
            </div>
            <p style="font-size:0.72rem; color:var(--text-muted); margin:0.75rem 0 0;">
                <strong>Support pro Großschiff:</strong> wird im Techtree-Editor pro Schiff und Rasse gepflegt
                (Felder „Kampf-Support: trägt X / braucht X" im Schiffs-Edit).
            </p>
        </div>

        <!-- Missionen -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Missionen (Missionszentrale)</div>
            <div class="config-grid">
                <div class="form-group">
                    <label>Missionen</label>
                    <select name="cfg_missions_enabled">
                        <option value="1" <?= $d('missions_enabled') != '0' ? 'selected' : '' ?>>An – Menüpunkt „Missionen“</option>
                        <option value="0" <?= $d('missions_enabled') == '0' ? 'selected' : '' ?>>Aus</option>
                    </select>
                    <span class="form-hint">Katalog für alle Server unter Admin → Missionen</span>
                </div>
                <div class="form-group">
                    <label>Gleichzeitige Missionen</label>
                    <input type="number" name="cfg_mission_max_active" value="<?= $d('mission_max_active') ?>" min="1" max="10">
                    <span class="form-hint">pro Spieler</span>
                </div>
                <div class="form-group">
                    <label>Belohnungen (%)</label>
                    <input type="number" name="cfg_mission_reward_pct" value="<?= $d('mission_reward_pct') ?>" min="0" max="1000" step="5">
                    <span class="form-hint">100 = Katalogwerte, 150 = anderthalbfach</span>
                </div>
                <div class="form-group">
                    <label>Skalierung: WT-Schritt</label>
                    <input type="number" name="cfg_mission_scale_wt" value="<?= $d('mission_scale_wt') ?>" min="1">
                    <span class="form-hint">Faktor = 1 + Stufe% · log₂(1 + WT / Schritt) – bei 500: WT 500 = ×2, WT 1.500 = ×3</span>
                </div>
                <div class="form-group">
                    <label>Skalierung: Stufe (%)</label>
                    <input type="number" name="cfg_mission_scale_pct" value="<?= $d('mission_scale_pct') ?>" min="0" max="500" step="5">
                    <span class="form-hint">0 = keine Steigerung mit dem Rundenalter</span>
                </div>
                <div class="form-group">
                    <label>Skalierung: max. Faktor</label>
                    <input type="number" name="cfg_mission_scale_max" value="<?= $d('mission_scale_max') ?>" min="1" max="100" step="0.5">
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
                                   <?= $d('npc_enabled') == '1' ? 'checked' : '' ?>>
                            Aktiviert
                        </label>
                        <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                            <input type="radio" name="cfg_npc_enabled" value="0"
                                   <?= $d('npc_enabled') != '1' ? 'checked' : '' ?>>
                            Deaktiviert
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label>Anzahl NPCs</label>
                    <input type="number" name="cfg_npc_count" value="<?= $d('npc_count') ?>" min="1" max="500">
                    <span class="form-hint">Zählen zur Gesamtkapazität des Servers</span>
                </div>
                <div class="form-group">
                    <label>Tagesrhythmus</label>
                    <select name="cfg_npc_schedule">
                        <option value="1" <?= $d('npc_schedule') != '0' ? 'selected' : '' ?>>An – feste Online-Zeiten pro NPC</option>
                        <option value="0" <?= $d('npc_schedule') == '0' ? 'selected' : '' ?>>Aus – immer aktiv</option>
                    </select>
                    <span class="form-hint">Jeder NPC hat eigene Online-Fenster (Feierabend, Nachteule, …) und handelt nur dann.</span>
                </div>
                <div class="form-group">
                    <label>Online-Dauer (%)</label>
                    <input type="number" name="cfg_npc_activity" value="<?= $d('npc_activity') ?>" min="10" max="500" step="10">
                    <span class="form-hint">100 = normal, 200 = doppelt so lange online</span>
                </div>
                <div class="form-group">
                    <label>Schwierigkeit</label>
                    <select name="cfg_npc_difficulty">
                        <?php foreach (\DieEwigen\Core\NpcProfile::DIFFICULTY as $dk => $dd): ?>
                        <option value="<?= $dk ?>" <?= (string)$d('npc_difficulty', 'normal') === $dk ? 'selected' : '' ?>><?= htmlspecialchars($dd['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-hint">Schwer: NPCs verbauen ihre Vorräte in Schiffe und Türme, helfen einander eher und schlagen nach Überfällen schneller zurück. Angriffsgrenzen und Neulingsschutz gelten immer.</span>
                </div>
                <div class="form-group" style="grid-column:span 2;">
                    <label>NPC-Angriffe</label>
                    <div style="display:flex; gap:1.5rem; margin-top:0.3rem; flex-wrap:wrap;">
                        <input type="hidden" name="cfg_npc_attack_players" value="0">
                        <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                            <input type="checkbox" name="cfg_npc_attack_players" value="1" <?= $d('npc_attack_players') == '1' ? 'checked' : '' ?>>
                            NPCs greifen Spieler an
                        </label>
                        <input type="hidden" name="cfg_npc_attack_npcs" value="0">
                        <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                            <input type="checkbox" name="cfg_npc_attack_npcs" value="1" <?= $d('npc_attack_npcs') == '1' ? 'checked' : '' ?>>
                            NPCs greifen andere NPCs an
                        </label>
                    </div>
                    <span class="form-hint">Unabhängig davon verteidigen online NPCs immer Spieler und NPCs ihres eigenen Sektors.
                        Angegriffen wird nie im eigenen Sektor und nie, solange dem eigenen Sektor ein Angriff droht.</span>
                </div>
                <div class="form-group">
                    <label>Max. NPC-Angriffe pro Spieler / 24 h</label>
                    <input type="number" name="cfg_npc_attack_max_per_target_day" value="<?= $d('npc_attack_max_per_target_day') ?>" min="0" max="50">
                    <span class="form-hint">Schutz für menschliche Spieler (0 = unbegrenzt)</span>
                </div>
                <div class="form-group">
                    <label>Neulingsschutz vor NPCs (Stunden)</label>
                    <input type="number" name="cfg_npc_newbie_protection_hours" value="<?= $d('npc_newbie_protection_hours') ?>" min="0" max="720">
                    <span class="form-hint">So lange nach Beitritt wird ein Spieler nicht von NPCs angegriffen</span>
                </div>
                <div class="form-group">
                    <label>NPC-Hyperfunk</label>
                    <select name="cfg_npc_chatter">
                        <option value="1" <?= $d('npc_chatter') != '0' ? 'selected' : '' ?>>An – NPCs funken (Verstärkung, Spott, Dank, Hilferufe)</option>
                        <option value="0" <?= $d('npc_chatter') == '0' ? 'selected' : '' ?>>Aus – NPCs schweigen</option>
                    </select>
                </div>
            </div>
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
                                   <?= $d('victory_mode') === 'points' ? 'checked' : '' ?>>
                            Punktegrenze erreicht
                        </label>
                        <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                            <input type="radio" name="cfg_victory_mode" value="ticks"
                                   <?= $d('victory_mode') === 'ticks' ? 'checked' : '' ?>>
                            Anzahl Wirtschaftsticks gespielt
                        </label>
                    </div>
                    <span class="form-hint">Wenn das Ziel erreicht wird, beginnt der "Erhabenen"-Kampf.</span>
                </div>
                <div class="form-group">
                    <label>Zielwert (Punkte oder WT-Anzahl)</label>
                    <input type="number" name="cfg_victory_value" value="<?= $d('victory_value') ?>" min="0">
                    <span class="form-hint">0 = Siegbedingung deaktiviert</span>
                </div>
                <div class="form-group">
                    <label>Mindestpunkte "Der Erhabene"</label>
                    <input type="number" name="cfg_victory_erhabener_pts" value="<?= $d('victory_erhabener_pts') ?>" min="0">
                    <span class="form-hint">0 = gleich wie Zielwert</span>
                </div>
                <div class="form-group">
                    <label>Haltedauer (WT)</label>
                    <input type="number" name="cfg_victory_erhabener_kts" value="<?= $d('victory_erhabener_kts') ?>" min="1">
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
                    <input type="number" name="cfg_points_per_collector" value="<?= $d('points_per_collector') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Agenten-Cap für Punkte</label>
                    <input type="number" name="cfg_points_agent_cap" value="<?= $d('points_agent_cap') ?>" min="0">
                    <span class="form-hint">Agenten geben Punkte nur bis zu dieser Anzahl.</span>
                </div>
                <div class="form-group">
                    <label>Punkte pro Agent (bis Cap)</label>
                    <input type="number" name="cfg_points_per_agent" value="<?= $d('points_per_agent') ?>" min="0">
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
                    <input type="number" name="cfg_inactivity_days" value="<?= $d('inactivity_days') ?>" min="0" max="365">
                    <span class="form-hint">0 = abgeschaltet</span>
                </div>
                <div class="form-group">
                    <label>Live-Chat</label>
                    <select name="cfg_chat_enabled">
                        <option value="1" <?= (int)$d('chat_enabled') === 1 ? 'selected' : '' ?>>An</option>
                        <option value="0" <?= (int)$d('chat_enabled') === 0 ? 'selected' : '' ?>>Aus</option>
                    </select>
                    <span class="form-hint">Sektor-, Allianz-, Server- und serverübergreifender Chat</span>
                </div>
                <div class="form-group">
                    <label>Allianzprojekte</label>
                    <select name="cfg_alliance_projects_enabled">
                        <option value="1" <?= (int)$d('alliance_projects_enabled') === 1 ? 'selected' : '' ?>>An</option>
                        <option value="0" <?= (int)$d('alliance_projects_enabled') === 0 ? 'selected' : '' ?>>Aus</option>
                    </select>
                    <span class="form-hint">Allianzkasse, Artefakte, Projekte (u. a. Leitzentralen +% Kampfkraft), Aufgaben, tägliches Geschenk</span>
                </div>
                <div class="form-group">
                    <label>Allianzartefakt alle (WT)</label>
                    <input type="number" name="cfg_alliance_artifact_interval_wt" value="<?= $d('alliance_artifact_interval_wt') ?>" min="0" max="10000">
                    <span class="form-hint">Jede Allianz erhält in diesem Abstand ein Allianzartefakt (Original 96), 0 = nie</span>
                </div>
                <div class="form-group">
                    <label>Rundenreset: nicht übernehmen ab (Tagen)</label>
                    <input type="number" name="cfg_round_purge_inactive_days" value="<?= $d('round_purge_inactive_days') ?>" min="0" max="365">
                    <span class="form-hint">Spieler ohne Login seit so vielen Tagen oder im Inaktivitäts-Urlaub werden beim Reset entfernt (Account bleibt). 0 = alle übernehmen. Löschmodus wird immer vollzogen.</span>
                </div>
                <div class="form-group">
                    <label>Vorwarnung (Tage vor geplantem Reset)</label>
                    <input type="number" name="cfg_round_purge_warn_days" value="<?= $d('round_purge_warn_days') ?>" min="0" max="30">
                    <span class="form-hint">Nachricht im Spiel + Hinweis auf der Portal-Kachel. 0 = keine Warnung.</span>
                </div>
            </div>
        </div>

        <!-- Tronics + Zufallsgeschenke -->
        <div class="card" style="margin-bottom:2rem;">
            <div class="card-title">Zufallsgeschenke pro Spieler pro WT</div>
            <p style="margin:-0.5rem 0 1rem 0; color:var(--text-dim); font-size:0.9rem;">
                Drei unabhängige Würfe pro Spieler pro WT. Tronic-Menge skaliert log10(WT+10)·2.3 — bei Rundenalter 30k+ wird die Obergrenze 10 erreicht.
            </p>
            <div class="config-grid">
                <div class="form-group">
                    <label>Tronic-Chance (0–1)</label>
                    <input type="number" name="cfg_tronic_chance" value="<?= $d('tronic_chance') ?>" min="0" max="1" step="0.01">
                </div>
                <div class="form-group">
                    <label>Tronic Minimum</label>
                    <input type="number" name="cfg_tronic_min" value="<?= $d('tronic_min') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Tronic Max (Anzeige)</label>
                    <input type="number" name="cfg_tronic_max" value="<?= $d('tronic_max') ?>" min="1">
                </div>

                <div class="form-group">
                    <label>Kollektor-Chance (0–1)</label>
                    <input type="number" name="cfg_gift_collector_chance" value="<?= $d('gift_collector_chance') ?>" min="0" max="1" step="0.001">
                </div>
                <div class="form-group">
                    <label>Kollektor Minimum</label>
                    <input type="number" name="cfg_gift_collector_min" value="<?= $d('gift_collector_min') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Kollektor Maximum</label>
                    <input type="number" name="cfg_gift_collector_max" value="<?= $d('gift_collector_max') ?>" min="1">
                </div>

                <div class="form-group">
                    <label>Agent-Chance (0–1)</label>
                    <input type="number" name="cfg_gift_agent_chance" value="<?= $d('gift_agent_chance') ?>" min="0" max="1" step="0.001">
                </div>
                <div class="form-group">
                    <label>Agent Minimum</label>
                    <input type="number" name="cfg_gift_agent_min" value="<?= $d('gift_agent_min') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Agent Maximum</label>
                    <input type="number" name="cfg_gift_agent_max" value="<?= $d('gift_agent_max') ?>" min="1">
                </div>
            </div>
        </div>

        <!-- Sektorartefakte -->
        <div class="card" style="margin-bottom:2rem;">
            <div class="card-title">Sektorartefakte</div>
            <p style="margin:-0.5rem 0 1rem 0; color:var(--text-dim); font-size:0.9rem;">
                Wandern ab dem Mindest-Rundenalter zwischen Sektoren. Nach Mindestaufenthalt steigt die Sprungchance pro Tick.
            </p>
            <div class="config-grid">
                <div class="form-group">
                    <label>Aktiviert (0/1)</label>
                    <input type="number" name="cfg_artifact_enabled" value="<?= $d('artifact_enabled') ?>" min="0" max="1">
                </div>
                <div class="form-group">
                    <label>Mindest-Rundenalter (WT)</label>
                    <input type="number" name="cfg_artifact_min_round_age" value="<?= $d('artifact_min_round_age') ?>" min="0">
                </div>
                <div class="form-group">
                    <label>Mindestaufenthalt (Ticks)</label>
                    <input type="number" name="cfg_artifact_min_ticks_in_sector" value="<?= $d('artifact_min_ticks_in_sector') ?>" min="1">
                </div>
                <div class="form-group">
                    <label>Sprung-Chance pro Tick (0–1)</label>
                    <input type="number" name="cfg_artifact_jump_chance_per_tick" value="<?= $d('artifact_jump_chance_per_tick') ?>" min="0" max="1" step="0.01">
                </div>
            </div>
        </div>

        <div style="display:flex; gap:1rem; justify-content:flex-end;">
            <a href="<?= url('/admin') ?>" class="btn btn-ghost">Abbrechen</a>
            <button type="submit" class="btn btn-primary btn-lg">Server anlegen →</button>
        </div>

    </form>
<script>
// DB-Name automatisch vorschlagen (kann manuell überschrieben werden)
function slugify(s) {
    return s.toLowerCase()
        .normalize('NFD').replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
}
function onNameInput(val) {
    const dbField = document.getElementById('db_name');
    if (!dbField) return;
    if (dbField.dataset.touched === '1') return; // nicht überschreiben wenn manuell editiert
    const slug = slugify(val);
    dbField.value = slug ? 'die_ewigen_srv_' + slug : '';
}
document.getElementById('db_name')?.addEventListener('input', function() {
    this.dataset.touched = '1';
});
</script>

</div>

<script>
function updateTotal() {
    const s = parseInt(document.getElementById('cfg_sector_count').value) || 0;
    const p = parseInt(document.getElementById('cfg_systems_per_sector').value) || 0;
    document.getElementById('total_players').textContent = (s * p).toLocaleString('de') + ' Spieler';
}
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
