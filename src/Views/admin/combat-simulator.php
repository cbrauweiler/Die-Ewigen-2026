<?php
/**
 * Admin – Kampfsimulator
 * Simuliert einen Kampf zwischen zwei Flotten ohne Datenbankzugriff.
 * Optik angelehnt an das Original-Spiel.
 */
$slug = $params['slug'] ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<title>Kampfsimulator – Die Ewigen Admin</title>
<style>
:root {
    --bg:        #0d0f1a;
    --bg-mid:    #141828;
    --bg-card:   #1a1f35;
    --border:    #2a3050;
    --accent:    #4a9eff;
    --gold:      #f0b429;
    --red:       #e05252;
    --green:     #4caf50;
    --text:      #cdd5f0;
    --text-dim:  #8892b0;
    --text-muted:#5a6480;

    /* Rassen-Farben */
    --eternal:   #4a9eff;
    --ktharr:    #e05252;
    --ishtar:    #9c6fe0;
    --ztahara:   #4caf50;
}
* { box-sizing: border-box; margin: 0; padding: 0; }
body {
    background: var(--bg);
    color: var(--text);
    font-family: 'Courier New', monospace;
    font-size: 0.85rem;
    min-height: 100vh;
}

/* ── Layout ── */
.sim-wrapper { max-width: 1400px; margin: 0 auto; padding: 1.5rem; }
h1 { color: var(--gold); font-size: 1.4rem; margin-bottom: 1.5rem; letter-spacing: 0.05em; }
h2 { color: var(--accent); font-size: 1rem; margin-bottom: 0.75rem; border-bottom: 1px solid var(--border); padding-bottom: 0.4rem; }

.two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
.three-col { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1.5rem; }

.card {
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: 6px;
    padding: 1rem;
}

/* ── Eingabe-Tabelle (Original-Stil) ── */
table.fleet-input {
    width: 100%;
    border-collapse: collapse;
}
table.fleet-input th {
    background: var(--bg-mid);
    color: var(--text-dim);
    font-size: 0.75rem;
    padding: 0.35rem 0.5rem;
    text-align: left;
    border-bottom: 1px solid var(--border);
}
table.fleet-input td {
    padding: 0.3rem 0.5rem;
    border-bottom: 1px solid rgba(42,48,80,0.5);
    vertical-align: middle;
}
table.fleet-input tr:hover td { background: rgba(74,158,255,0.04); }

.ship-name { color: var(--text); font-weight: 500; }
.ship-class-badge {
    font-size: 0.65rem;
    color: var(--text-muted);
    display: block;
}
.qty-input {
    width: 80px;
    background: var(--bg-mid);
    border: 1px solid var(--border);
    color: var(--text);
    padding: 0.25rem 0.4rem;
    border-radius: 3px;
    font-family: inherit;
    font-size: 0.8rem;
    text-align: right;
}
.qty-input:focus { outline: none; border-color: var(--accent); }

/* ── Ergebnis-Tabelle (Original-Optik) ── */
table.result-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.8rem;
}
table.result-table th {
    background: var(--bg-mid);
    color: var(--text-dim);
    font-size: 0.72rem;
    padding: 0.35rem 0.6rem;
    text-align: right;
    border-bottom: 2px solid var(--border);
}
table.result-table th:first-child { text-align: left; }
table.result-table td {
    padding: 0.3rem 0.6rem;
    border-bottom: 1px solid rgba(42,48,80,0.4);
    text-align: right;
}
table.result-table td:first-child { text-align: left; color: var(--text); }
table.result-table .loss-cell { color: var(--red); }
table.result-table .surv-cell { color: var(--green); }
table.result-table .zero { color: var(--text-muted); }
table.result-table tfoot td {
    font-weight: 700;
    background: var(--bg-mid);
    border-top: 2px solid var(--border);
    color: var(--gold);
}

/* ── Kampfwerte-Banner ── */
.stats-banner {
    display: grid;
    grid-template-columns: repeat(4,1fr);
    gap: 0.5rem;
    margin-bottom: 1rem;
}
.stat-box {
    background: var(--bg-mid);
    border: 1px solid var(--border);
    border-radius: 4px;
    padding: 0.5rem 0.75rem;
    text-align: center;
}
.stat-box .label { color: var(--text-muted); font-size: 0.68rem; display: block; }
.stat-box .value { color: var(--gold); font-size: 1.1rem; font-weight: 700; }

/* ── Ergebnis-Header ── */
.outcome-banner {
    text-align: center;
    padding: 1.2rem;
    border-radius: 6px;
    margin-bottom: 1.5rem;
    font-size: 1.3rem;
    font-weight: 700;
    letter-spacing: 0.08em;
}
.outcome-att   { background: rgba(224,82,82,0.15);  border: 1px solid var(--red);   color: var(--red);   }
.outcome-def   { background: rgba(76,175,80,0.15);  border: 1px solid var(--green); color: var(--green); }
.outcome-draw  { background: rgba(240,180,41,0.15); border: 1px solid var(--gold);  color: var(--gold);  }

/* ── Wirkungsgrad-Balken ── */
.eff-bar { display: flex; align-items: center; gap: 0.4rem; }
.eff-bar-inner {
    flex: 1; height: 6px; background: var(--border); border-radius: 3px; overflow: hidden;
}
.eff-bar-fill { height: 100%; border-radius: 3px; transition: width 0.3s; }
.eff-val { font-size: 0.7rem; color: var(--text-dim); width: 36px; text-align: right; }

/* ── Recyclotron ── */
.recyclo-row { display: flex; gap: 1rem; flex-wrap: wrap; margin-top: 0.5rem; }
.recyclo-chip {
    background: var(--bg-mid);
    border: 1px solid var(--border);
    border-radius: 3px;
    padding: 0.2rem 0.5rem;
    font-size: 0.78rem;
    color: var(--gold);
}
.recyclo-chip .res-label { color: var(--text-muted); font-size: 0.68rem; }

/* ── Buttons ── */
.btn {
    padding: 0.5rem 1.2rem;
    border-radius: 4px;
    border: none;
    cursor: pointer;
    font-family: inherit;
    font-size: 0.85rem;
    font-weight: 600;
    transition: opacity 0.15s;
}
.btn:hover { opacity: 0.85; }
.btn-primary { background: var(--accent); color: #000; }
.btn-secondary { background: var(--bg-mid); color: var(--text-dim); border: 1px solid var(--border); }

/* ── Config-Inputs ── */
.cfg-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; }
.cfg-row { display: flex; flex-direction: column; gap: 0.2rem; }
.cfg-label { font-size: 0.72rem; color: var(--text-muted); }
.cfg-input {
    background: var(--bg-mid); border: 1px solid var(--border);
    color: var(--text); padding: 0.3rem 0.5rem; border-radius: 3px;
    font-family: inherit; font-size: 0.8rem;
}
.cfg-input:focus { outline: none; border-color: var(--accent); }

/* ── Tooltips ── */
[title] { cursor: help; border-bottom: 1px dotted var(--text-muted); }

/* ── Responsive ── */
@media (max-width: 900px) {
    .two-col { grid-template-columns: 1fr; }
    .three-col { grid-template-columns: 1fr; }
}
</style>
</head>
<body>
<div class="sim-wrapper">

<h1>⚔ Kampfsimulator</h1>

<div id="sim-app">

<!-- ══════════════════════════════════════════════════════════
     EINGABE
══════════════════════════════════════════════════════════ -->
<form id="sim-form">

<div class="two-col" style="margin-bottom:1.5rem;">

    <!-- ANGREIFER -->
    <div class="card">
        <h2>Angreifer</h2>
        <table class="fleet-input" id="att-table">
            <thead>
                <tr>
                    <th>Einheit</th>
                    <th style="text-align:right;">AW</th>
                    <th style="text-align:right;">BW</th>
                    <th style="text-align:right;">Anzahl</th>
                </tr>
            </thead>
            <tbody id="att-ships"></tbody>
        </table>

        <div style="margin-top:1rem; display:flex; flex-direction:column; gap:0.5rem;">
            <div class="cfg-row">
                <label class="cfg-label" title="Erfahrungspunkte des Flottenkommandanten (beeinflusst AW/BW-Bonus)">Kommandant-Erfahrung (Att)</label>
                <input class="cfg-input" type="number" id="att-cmd" value="0" min="0">
            </div>
        </div>
    </div>

    <!-- VERTEIDIGER -->
    <div class="card">
        <h2>Verteidiger</h2>
        <table class="fleet-input" id="def-table">
            <thead>
                <tr>
                    <th>Einheit</th>
                    <th style="text-align:right;">AW</th>
                    <th style="text-align:right;">BW</th>
                    <th style="text-align:right;">Anzahl</th>
                </tr>
            </thead>
            <tbody id="def-ships"></tbody>
        </table>

        <div style="margin-top:0.75rem; border-top:1px solid var(--border); padding-top:0.75rem;">
            <div style="color:var(--text-muted); font-size:0.72rem; margin-bottom:0.5rem;">Verteidigungsanlagen</div>
            <table class="fleet-input">
                <thead>
                    <tr>
                        <th>Turm</th>
                        <th style="text-align:right;">AW</th>
                        <th style="text-align:right;">BW</th>
                        <th style="text-align:right;">Anzahl</th>
                    </tr>
                </thead>
                <tbody id="def-towers"></tbody>
            </table>
        </div>

        <div style="margin-top:1rem; display:grid; grid-template-columns:1fr 1fr; gap:0.5rem;">
            <div class="cfg-row">
                <label class="cfg-label" title="Erfahrungspunkte des Flottenkommandanten">Kommandant-Erfahrung (Def)</label>
                <input class="cfg-input" type="number" id="def-cmd" value="0" min="0">
            </div>
            <div class="cfg-row">
                <label class="cfg-label" title="Planetarschild (Level) – erhöht BW der Türme">Planetarschild Level</label>
                <input class="cfg-input" type="number" id="ps-level" value="0" min="0" max="10">
            </div>
            <div class="cfg-row">
                <label class="cfg-label" title="Planetare Schilderweiterung (Level) – zusätzlicher BW-Bonus">Schilderweiterung Level</label>
                <input class="cfg-input" type="number" id="pse-level" value="0" min="0" max="10">
            </div>
        </div>
    </div>
</div>

<!-- SERVER-CONFIG -->
<div class="card" style="margin-bottom:1.5rem;">
    <h2>Server-Konfiguration</h2>
    <div class="cfg-grid">
        <div class="cfg-row">
            <label class="cfg-label" title="Verteidigungsbonus in % auf den BW des Verteidigers">Verteidigungsbonus (%)</label>
            <input class="cfg-input" type="number" id="cfg-defbonus" value="20" min="0" max="200">
        </div>
        <div class="cfg-row">
            <label class="cfg-label" title="Recyclotron-Rate in % der zerstörten Einheiten (Ressourcen zurück an Verteidiger)">Recyclotron-Rate (%)</label>
            <input class="cfg-input" type="number" id="cfg-recyclo" value="0" min="0" max="100">
        </div>
        <div class="cfg-row">
            <label class="cfg-label" title="Planetarschild-Bonus pro Level in %">Schild-Bonus/Level (%)</label>
            <input class="cfg-input" type="number" id="cfg-ps-per-level" value="5" min="0" max="20">
        </div>
        <div class="cfg-row">
            <label class="cfg-label" title="Schilderweiterung-Bonus pro Level in %">Schilderw.-Bonus/Level (%)</label>
            <input class="cfg-input" type="number" id="cfg-pse-per-level" value="3" min="0" max="15">
        </div>
        <div class="cfg-row">
            <label class="cfg-label" title="Maximaler Gesamt-Planetarschild in %">Schild-Maximum (%)</label>
            <input class="cfg-input" type="number" id="cfg-ps-max" value="75" min="0" max="100">
        </div>
    </div>
</div>

<div style="display:flex; gap:0.75rem; margin-bottom:2rem;">
    <button type="button" class="btn btn-primary" onclick="simulate()">⚔ Kampf simulieren</button>
    <button type="button" class="btn btn-secondary" onclick="resetForm()">↺ Zurücksetzen</button>
    <button type="button" class="btn btn-secondary" onclick="loadPreset('balanced')">Beispiel: Ausgeglichen</button>
    <button type="button" class="btn btn-secondary" onclick="loadPreset('david_goliath')">Beispiel: David vs. Goliath</button>
</div>

</form>

<!-- ══════════════════════════════════════════════════════════
     ERGEBNIS
══════════════════════════════════════════════════════════ -->
<div id="result-section" style="display:none;">
    <div id="outcome-banner" class="outcome-banner"></div>

    <!-- Kampfwerte -->
    <div class="stats-banner" id="stats-banner"></div>

    <div class="two-col" style="margin-bottom:1.5rem;">

        <!-- Angreifer-Ergebnis -->
        <div class="card">
            <h2>⚔ Angreifer – Kampfergebnis</h2>
            <div style="margin-bottom:0.75rem;">
                <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.4rem;">WIRKUNGSGRADE</div>
                <div id="att-eff"></div>
            </div>
            <table class="result-table">
                <thead>
                    <tr>
                        <th>Einheit</th>
                        <th>Vorher</th>
                        <th>Verluste</th>
                        <th>Überlebend</th>
                    </tr>
                </thead>
                <tbody id="att-result-body"></tbody>
                <tfoot><tr id="att-result-foot"></tr></tfoot>
            </table>
        </div>

        <!-- Verteidiger-Ergebnis -->
        <div class="card">
            <h2>🛡 Verteidiger – Kampfergebnis</h2>
            <div style="margin-bottom:0.75rem;">
                <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.4rem;">WIRKUNGSGRADE FLOTTE</div>
                <div id="def-eff"></div>
            </div>
            <table class="result-table">
                <thead>
                    <tr>
                        <th>Einheit</th>
                        <th>Vorher</th>
                        <th>Verluste</th>
                        <th>Überlebend</th>
                    </tr>
                </thead>
                <tbody id="def-result-body"></tbody>
                <tfoot><tr id="def-result-foot"></tr></tfoot>
            </table>

            <!-- Türme -->
            <div style="margin-top:1rem; border-top:1px solid var(--border); padding-top:0.75rem;">
                <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.4rem;">
                    VERTEIDIGUNGSANLAGEN
                    <span id="shield-info" style="margin-left:0.5rem; color:var(--accent);"></span>
                </div>
                <table class="result-table">
                    <thead>
                        <tr>
                            <th>Turm</th>
                            <th>Vorher</th>
                            <th>Verluste</th>
                            <th>Überlebend</th>
                        </tr>
                    </thead>
                    <tbody id="tower-result-body"></tbody>
                    <tfoot><tr id="tower-result-foot"></tr></tfoot>
                </table>
            </div>

            <!-- Recyclotron -->
            <div id="recyclo-section" style="display:none; margin-top:1rem; border-top:1px solid var(--border); padding-top:0.75rem;">
                <div style="font-size:0.72rem; color:var(--text-muted); margin-bottom:0.4rem;">♻ RECYCLOTRON-ERTRAG</div>
                <div id="recyclo-resources"></div>
            </div>
        </div>
    </div>

    <!-- Detail-Log -->
    <div class="card">
        <h2>Kampf-Log</h2>
        <div id="combat-log" style="font-size:0.78rem; line-height:1.8; color:var(--text-dim); font-family:'Courier New',monospace; max-height:400px; overflow-y:auto;"></div>
    </div>
</div>

</div><!-- #sim-app -->

<script>
// ═══════════════════════════════════════════════════════════
// SCHIFFSDATEN (aus Techtree – wird vom PHP übergeben)
// ═══════════════════════════════════════════════════════════
const SHIPS = <?= json_encode($shipDefs ?? \DieEwigen\Controllers\CombatSimulatorController::defaultShipDefs(), JSON_UNESCAPED_UNICODE) ?>;
const TOWERS = <?= json_encode($towerDefs ?? \DieEwigen\Controllers\CombatSimulatorController::defaultTowerDefs(), JSON_UNESCAPED_UNICODE) ?>;

// ═══════════════════════════════════════════════════════════
// WIRKUNGSGRAD-ENGINE (JS-Port der PHP CombatEngine)
// ═══════════════════════════════════════════════════════════

const SUPPORT_MATRIX = {
    jaeger:   { kreuzer: 0.10, schlachtschiff: 0.05, traeger: 0.08, frei: 20 },
    jagdboot: { kreuzer: 0.15, schlachtschiff: 0.08, traeger: 0.10, frei: 15 },
    bomber:   { kreuzer: 0.12, schlachtschiff: 0.06, traeger: 0.08, frei: 10 },
};
const BIGSHIP_SUPPORT = {
    kreuzer:        { jaeger: 15 },
    schlachtschiff: { jaeger: 50 },
    traeger:        { jaeger: 30 },
};

function fleetLevel(exp) {
    for (let i = 24; i >= 0; i--) {
        const thr = i > 0 ? (i*(i-1)*30000 + 30000) : 0;
        if (exp >= thr) return i;
    }
    return 0;
}

function cmdBonus(exp) {
    return ((24 - fleetLevel(exp)) * 0.4) / 100;
}

function smallShipEff(ship, fleet, qty) {
    const cfg = SUPPORT_MATRIX[ship];
    if (qty <= cfg.frei) return 1.0;
    const exceed = qty - cfg.frei;
    let sN = ((fleet.kreuzer||0)*cfg.kreuzer + (fleet.traeger||0)*(cfg.traeger||0)) / exceed;
    sN = Math.min(0.9, sN);
    let sS = cfg.schlachtschiff ? ((fleet.schlachtschiff||0)*cfg.schlachtschiff)/exceed : 0;
    let wgrad = Math.max(0.5, Math.min(1.0, sN + sS));
    return (cfg.frei + exceed * wgrad) / qty;
}

function bigShipEff(ship, fleet, qty) {
    const cfg = BIGSHIP_SUPPORT[ship];
    const needed = cfg.jaeger * qty;
    if (needed <= 0 || (fleet.jaeger||0) >= needed) return 1.0;
    return Math.max(0.2, (fleet.jaeger||0) / needed);
}

function calcEfficiency(fleet) {
    const eff = {};
    for (const [ship, qty] of Object.entries(fleet)) {
        if (qty <= 0) { eff[ship] = 1.0; continue; }
        if (SUPPORT_MATRIX[ship]) eff[ship] = smallShipEff(ship, fleet, qty);
        else if (BIGSHIP_SUPPORT[ship]) eff[ship] = bigShipEff(ship, fleet, qty);
        else eff[ship] = 1.0;
    }
    return eff;
}

function calcStats(fleet, units, eff, cmd) {
    let aw = 0, bw = 0;
    for (const [ship, qty] of Object.entries(fleet)) {
        if (qty <= 0) continue;
        const u = units[ship];
        if (!u) continue;
        const e = eff[ship] ?? 1.0;
        aw += Math.round((u.attack||0) * qty * e * (1+cmd));
        bw += Math.round((u.defense||0) * qty * e * (1+cmd));
    }
    return {aw, bw};
}

function planetaryShieldBonus(psLevel, pseLevel, cfgPsPerLevel, cfgPsePerLevel, cfgPsMax) {
    const base = psLevel * cfgPsPerLevel;
    const ext  = pseLevel * cfgPsePerLevel;
    return Math.min(cfgPsMax, base + ext) / 100;
}

function lossRate(enemyAw, ownBw) {
    if (enemyAw <= 0) return 0;
    return Math.min(1.0, enemyAw / (enemyAw + Math.max(1, ownBw)));
}

function applyLosses(fleet, rate) {
    const losses = {};
    for (const [ship, qty] of Object.entries(fleet)) {
        losses[ship] = Math.min(qty, Math.round(qty * rate));
    }
    return losses;
}

function survivors(fleet, losses) {
    const surv = {};
    for (const [ship, qty] of Object.entries(fleet)) {
        surv[ship] = Math.max(0, qty - (losses[ship]||0));
    }
    return surv;
}

function calcRecycling(defLosses, towerLosses, rate) {
    const res = {M:0,D:0,I:0,E:0,T:0};
    if (rate <= 0) return res;
    const all = {...defLosses, ...towerLosses};
    for (const [ship, qty] of Object.entries(all)) {
        const u = SHIPS[ship] || TOWERS[ship];
        if (!u || qty <= 0) continue;
        const c = u.costs || {};
        res.M += Math.floor((c.m||0)*qty*rate/100);
        res.D += Math.floor((c.d||0)*qty*rate/100);
        res.I += Math.floor((c.i||0)*qty*rate/100);
        res.E += Math.floor((c.e||0)*qty*rate/100);
        res.T += Math.floor((c.t||0)*qty*rate/100);
    }
    return res;
}

// ═══════════════════════════════════════════════════════════
// RENDER
// ═══════════════════════════════════════════════════════════
function buildFleetInputs() {
    buildInputTable('att-ships', SHIPS);
    buildInputTable('def-ships', SHIPS);
    buildInputTable('def-towers', TOWERS);
}

function buildInputTable(tbodyId, units) {
    const tbody = document.getElementById(tbodyId);
    for (const [key, u] of Object.entries(units)) {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <span class="ship-name">${u.name}</span>
                <span class="ship-class-badge">${u.class||''}</span>
            </td>
            <td style="text-align:right;color:var(--accent);">${(u.attack||0).toLocaleString()}</td>
            <td style="text-align:right;color:var(--text-dim);">${(u.defense||0).toLocaleString()}</td>
            <td>
                <input class="qty-input" type="number"
                       id="${tbodyId}-${key}" name="${key}"
                       value="0" min="0" max="9999999">
            </td>`;
        tbody.appendChild(tr);
    }
}

function getFleet(tbodyId, units) {
    const fleet = {};
    for (const key of Object.keys(units)) {
        const el = document.getElementById(`${tbodyId}-${key}`);
        fleet[key] = el ? parseInt(el.value)||0 : 0;
    }
    return fleet;
}

// ─── Simulate ───────────────────────────────────────────────
function simulate() {
    const attFleet  = getFleet('att-ships', SHIPS);
    const defFleet  = getFleet('def-ships', SHIPS);
    const defTowers = getFleet('def-towers', TOWERS);

    const attCmdExp = parseInt(document.getElementById('att-cmd').value)||0;
    const defCmdExp = parseInt(document.getElementById('def-cmd').value)||0;
    const psLevel   = parseInt(document.getElementById('ps-level').value)||0;
    const pseLevel  = parseInt(document.getElementById('pse-level').value)||0;

    const cfgDefBonus    = parseFloat(document.getElementById('cfg-defbonus').value)||20;
    const cfgRecyclo     = parseFloat(document.getElementById('cfg-recyclo').value)||0;
    const cfgPsPerLevel  = parseFloat(document.getElementById('cfg-ps-per-level').value)||5;
    const cfgPsePerLevel = parseFloat(document.getElementById('cfg-pse-per-level').value)||3;
    const cfgPsMax       = parseFloat(document.getElementById('cfg-ps-max').value)||75;

    // Wirkungsgrade
    const attEff = calcEfficiency(attFleet);
    const defEff = calcEfficiency(defFleet);

    // Kommandanten-Bonus
    const attCmd = cmdBonus(attCmdExp);
    const defCmd = cmdBonus(defCmdExp);

    // Planetarschild
    const shieldBonus = planetaryShieldBonus(psLevel, pseLevel, cfgPsPerLevel, cfgPsePerLevel, cfgPsMax);

    // Stats
    const attS = calcStats(attFleet, SHIPS, attEff, attCmd);
    let   defS = calcStats(defFleet, SHIPS, defEff, defCmd);
    const twrS = calcTowerStats(defTowers, shieldBonus);

    // Verteidigungsbonus
    defS.bw  = Math.round(defS.bw  * (1 + cfgDefBonus/100));
    twrS.bw  = Math.round(twrS.bw  * (1 + cfgDefBonus/100));

    const defTotalBw = defS.bw + twrS.bw;
    const defTotalAw = defS.aw + twrS.aw;

    // Verlustraten (simultan – Ausgangswerte)
    const attLossRate    = lossRate(defTotalAw, attS.bw);
    const defLossRate    = lossRate(attS.aw, defTotalBw);
    const towerShieldAw  = Math.round(attS.aw * (1 - shieldBonus));
    const towerLossRate  = lossRate(towerShieldAw, twrS.bw);

    // Verluste
    const attLosses    = applyLosses(attFleet, attLossRate);
    const defLosses    = applyLosses(defFleet, defLossRate);
    const towerLosses  = applyLosses(defTowers, towerLossRate);

    const attSurv   = survivors(attFleet, attLosses);
    const defSurv   = survivors(defFleet, defLosses);
    const towerSurv = survivors(defTowers, towerLosses);

    const recycled = calcRecycling(defLosses, towerLosses, cfgRecyclo);

    // Ergebnis
    const attTotal = Object.values(attSurv).reduce((a,b)=>a+b,0);
    const defTotal = Object.values(defSurv).reduce((a,b)=>a+b,0)
                   + Object.values(towerSurv).reduce((a,b)=>a+b,0);
    let outcome;
    if (attTotal > 0 && defTotal === 0) outcome = 'att';
    else if (attTotal === 0 && defTotal > 0) outcome = 'def';
    else if (attTotal === 0 && defTotal === 0) outcome = 'draw';
    else outcome = 'def';

    renderResult({
        attFleet, defFleet, defTowers,
        attLosses, defLosses, towerLosses,
        attSurv, defSurv, towerSurv,
        attEff, defEff, attCmd, defCmd,
        attS, defS, twrS,
        attLossRate, defLossRate, towerLossRate,
        shieldBonus, cfgDefBonus, recycled, cfgRecyclo,
        outcome
    });
}

function calcTowerStats(towers, shield) {
    let aw = 0, bw = 0;
    for (const [k, qty] of Object.entries(towers)) {
        if (qty <= 0) continue;
        const u = TOWERS[k]; if (!u) continue;
        aw += Math.round((u.attack||0)*qty);
        bw += Math.round((u.defense||0)*qty*(1+shield));
    }
    return {aw, bw};
}

function renderResult(r) {
    document.getElementById('result-section').style.display = '';

    // Outcome-Banner
    const ob = document.getElementById('outcome-banner');
    if (r.outcome==='att') {
        ob.className='outcome-banner outcome-att';
        ob.textContent='⚔ ANGREIFER SIEGT';
    } else if (r.outcome==='def') {
        ob.className='outcome-banner outcome-def';
        ob.textContent='🛡 VERTEIDIGER HÄLT STAND';
    } else {
        ob.className='outcome-banner outcome-draw';
        ob.textContent='💀 GEGENSEITIGE VERNICHTUNG';
    }

    // Stats-Banner
    document.getElementById('stats-banner').innerHTML = `
        <div class="stat-box">
            <span class="label">Angreifer AW</span>
            <span class="value">${r.attS.aw.toLocaleString()}</span>
        </div>
        <div class="stat-box">
            <span class="label">Angreifer BW</span>
            <span class="value">${r.attS.bw.toLocaleString()}</span>
        </div>
        <div class="stat-box">
            <span class="label">Verteidiger AW (Fl.+Türme)</span>
            <span class="value">${(r.defS.aw+r.twrS.aw).toLocaleString()}</span>
        </div>
        <div class="stat-box">
            <span class="label">Verteidiger BW (Fl.+Türme)</span>
            <span class="value">${(r.defS.bw+r.twrS.bw).toLocaleString()}</span>
        </div>
        <div class="stat-box">
            <span class="label">Verlustrate Angreifer</span>
            <span class="value" style="color:var(--red);">${(r.attLossRate*100).toFixed(1)}%</span>
        </div>
        <div class="stat-box">
            <span class="label">Verlustrate Verteidiger</span>
            <span class="value" style="color:var(--red);">${(r.defLossRate*100).toFixed(1)}%</span>
        </div>
        <div class="stat-box">
            <span class="label">Verlustrate Türme</span>
            <span class="value" style="color:var(--red);">${(r.towerLossRate*100).toFixed(1)}%</span>
        </div>
        <div class="stat-box">
            <span class="label">Planetarschild</span>
            <span class="value" style="color:var(--accent);">${(r.shieldBonus*100).toFixed(1)}%</span>
        </div>
    `;

    // Wirkungsgrade
    renderEfficiency('att-eff', r.attEff, r.attFleet);
    renderEfficiency('def-eff', r.defEff, r.defFleet);

    // Ergebnistabellen
    renderResultTable('att-result-body','att-result-foot', r.attFleet, r.attLosses, r.attSurv, SHIPS);
    renderResultTable('def-result-body','def-result-foot', r.defFleet, r.defLosses, r.defSurv, SHIPS);
    renderResultTable('tower-result-body','tower-result-foot', r.defTowers, r.towerLosses, r.towerSurv, TOWERS);

    // Shield-Info
    document.getElementById('shield-info').textContent =
        r.shieldBonus > 0 ? `Planetarschild: +${(r.shieldBonus*100).toFixed(1)}% BW` : '';

    // Recyclotron
    const rSection = document.getElementById('recyclo-section');
    if (r.cfgRecyclo > 0) {
        rSection.style.display = '';
        document.getElementById('recyclo-resources').innerHTML = `
            <div class="recyclo-row">
                <div class="recyclo-chip"><span class="res-label">Metal</span><br>${r.recycled.M.toLocaleString()}</div>
                <div class="recyclo-chip"><span class="res-label">Deuterium</span><br>${r.recycled.D.toLocaleString()}</div>
                <div class="recyclo-chip"><span class="res-label">Iridium</span><br>${r.recycled.I.toLocaleString()}</div>
                <div class="recyclo-chip"><span class="res-label">Energie</span><br>${r.recycled.E.toLocaleString()}</div>
                <div class="recyclo-chip"><span class="res-label">Tritonium</span><br>${r.recycled.T.toLocaleString()}</div>
                <div class="recyclo-chip" style="border-color:var(--text-muted); color:var(--text-muted);">
                    <span class="res-label">Rate</span><br>${r.cfgRecyclo}%
                </div>
            </div>`;
    } else {
        rSection.style.display = 'none';
    }

    // Combat Log
    renderLog(r);

    document.getElementById('result-section').scrollIntoView({behavior:'smooth'});
}

function renderEfficiency(containerId, eff, fleet) {
    const el = document.getElementById(containerId);
    let html = '';
    for (const [ship, e] of Object.entries(eff)) {
        if ((fleet[ship]||0) <= 0) continue;
        const u = SHIPS[ship] || TOWERS[ship];
        if (!u) continue;
        const pct = Math.round(e*100);
        const color = pct >= 95 ? 'var(--green)' : pct >= 70 ? 'var(--gold)' : 'var(--red)';
        html += `<div class="eff-bar" style="margin-bottom:0.25rem;">
            <span style="width:110px;color:var(--text-dim);font-size:0.72rem;overflow:hidden;white-space:nowrap;">${u.name}</span>
            <div class="eff-bar-inner">
                <div class="eff-bar-fill" style="width:${pct}%;background:${color};"></div>
            </div>
            <span class="eff-val" style="color:${color};">${pct}%</span>
        </div>`;
    }
    el.innerHTML = html || '<span style="color:var(--text-muted);font-size:0.75rem;">–</span>';
}

function renderResultTable(tbodyId, tfootId, fleet, losses, surv, units) {
    let html = '';
    let totBefore=0, totLoss=0, totSurv=0;
    for (const [ship, qty] of Object.entries(fleet)) {
        if (qty <= 0) continue;
        const u = units[ship];
        const loss = losses[ship]||0;
        const sv   = surv[ship]||0;
        totBefore += qty; totLoss += loss; totSurv += sv;
        html += `<tr>
            <td>${u ? u.name : ship}</td>
            <td>${qty.toLocaleString()}</td>
            <td class="${loss>0?'loss-cell':'zero'}">${loss>0?'-'+loss.toLocaleString():'0'}</td>
            <td class="${sv>0?'surv-cell':'zero'}">${sv.toLocaleString()}</td>
        </tr>`;
    }
    if (!html) html = '<tr><td colspan="4" style="color:var(--text-muted);text-align:center;">–</td></tr>';
    document.getElementById(tbodyId).innerHTML = html;
    document.getElementById(tfootId).innerHTML = `
        <td>Gesamt</td>
        <td>${totBefore.toLocaleString()}</td>
        <td class="loss-cell">${totLoss>0?'-'+totLoss.toLocaleString():'0'}</td>
        <td class="surv-cell">${totSurv.toLocaleString()}</td>`;
}

function renderLog(r) {
    const lines = [];
    lines.push(`═══════════════════════════════════════════════════`);
    lines.push(`KAMPF-SIMULATION  ${new Date().toLocaleString('de-DE')}`);
    lines.push(`═══════════════════════════════════════════════════`);
    lines.push(`Kommandant Angreifer: Level ${fleetLevel(parseInt(document.getElementById('att-cmd').value)||0)} (+${(r.attCmd*100).toFixed(2)}% AW/BW)`);
    lines.push(`Kommandant Verteidiger: Level ${fleetLevel(parseInt(document.getElementById('def-cmd').value)||0)} (+${(r.defCmd*100).toFixed(2)}% AW/BW)`);
    lines.push(`Planetarschild: ${(r.shieldBonus*100).toFixed(1)}%  |  Verteidigungsbonus: +${r.cfgDefBonus}%`);
    lines.push(`───────────────────────────────────────────────────`);
    lines.push(`ANGREIFER – AW: ${r.attS.aw.toLocaleString()}  BW: ${r.attS.bw.toLocaleString()}  Verlustrate: ${(r.attLossRate*100).toFixed(2)}%`);
    lines.push(`VERTEIDIGER – AW: ${(r.defS.aw+r.twrS.aw).toLocaleString()}  BW: ${(r.defS.bw+r.twrS.bw).toLocaleString()}  Verlustrate: ${(r.defLossRate*100).toFixed(2)}%  Türme: ${(r.towerLossRate*100).toFixed(2)}%`);
    lines.push(`───────────────────────────────────────────────────`);
    const outcomeText = r.outcome==='att'?'ANGREIFER SIEGT':r.outcome==='def'?'VERTEIDIGER HÄLT STAND':'GEGENSEITIGE VERNICHTUNG';
    lines.push(`ERGEBNIS: ${outcomeText}`);
    lines.push(`═══════════════════════════════════════════════════`);
    document.getElementById('combat-log').innerHTML = lines.map(l =>
        `<div style="padding:0.1rem 0;">${l}</div>`
    ).join('');
}

// ─── Presets ────────────────────────────────────────────────
const PRESETS = {
    balanced: {
        att: { jaeger:500, kreuzer:50, schlachtschiff:10 },
        def: { jaeger:400, kreuzer:40, schlachtschiff:8 },
        towers: { orbitaljäger_basis:20, flugkoerper_plattform:10 },
        ps: 2, pse: 1,
    },
    david_goliath: {
        att: { jaeger:50, jagdboot:20 },
        def: { jaeger:500, kreuzer:100, schlachtschiff:30, traeger:5 },
        towers: { energiegeschoss_plattform:30, hochenergiegeschoss_plattform:10 },
        ps: 5, pse: 3,
    }
};

function loadPreset(name) {
    const p = PRESETS[name]; if (!p) return;
    for (const key of Object.keys(SHIPS)) {
        const el = document.getElementById(`att-ships-${key}`);
        if (el) el.value = p.att[key] || 0;
    }
    for (const key of Object.keys(SHIPS)) {
        const el = document.getElementById(`def-ships-${key}`);
        if (el) el.value = p.def[key] || 0;
    }
    for (const key of Object.keys(TOWERS)) {
        const el = document.getElementById(`def-towers-${key}`);
        if (el) el.value = p.towers[key] || 0;
    }
    document.getElementById('ps-level').value = p.ps || 0;
    document.getElementById('pse-level').value = p.pse || 0;
    simulate();
}

function resetForm() {
    document.querySelectorAll('.qty-input').forEach(el => el.value = 0);
    document.getElementById('att-cmd').value = 0;
    document.getElementById('def-cmd').value = 0;
    document.getElementById('ps-level').value = 0;
    document.getElementById('pse-level').value = 0;
    document.getElementById('result-section').style.display = 'none';
}

// Init
buildFleetInputs();
</script>
</body>
</html>
