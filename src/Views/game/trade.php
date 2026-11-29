<?php
$pageTitle = 'Handel';
require ROOT . '/src/Views/game/partials/layout_start.php';

$resLbls  = ['multiplex'=>'Multiplex','dyharra'=>'Dyharra','iradium'=>'Iradium','eternium'=>'Eternium'];
$resClrs  = ['multiplex'=>'#4a9eff','dyharra'=>'#2ecc71','iradium'=>'#e67e22','eternium'=>'#8e44ad'];

// Defaults synchron zu config/server_defaults.php — greifen auch wenn
// trade_value_* in server_config fehlt oder ≤ 0 ist (alte Installationen).
$tradeDefaults = ['multiplex' => 1, 'dyharra' => 2, 'iradium' => 3, 'eternium' => 4];
$tradeValues   = [];
foreach ($tradeDefaults as $r => $def) {
    $v = (int)($serverCfg['trade_value_' . $r] ?? 0);
    $tradeValues[$r] = $v > 0 ? $v : $def;
}
$cfgMinValue  = (int)($serverCfg['trade_min_value_pts']    ?? 100);
$cfgMaxDev    = (float)($serverCfg['trade_max_deviation_pct'] ?? 5);
$cfgTaxPct    = (float)($myTaxPct ?? $serverCfg['trade_tax_pct'] ?? 5);
$cfgTaxDefault= (float)($serverCfg['trade_tax_pct']        ?? 5);
$cfgPenalty   = (float)($serverCfg['trade_cancel_penalty_pct'] ?? 10);
$cfgMinDur    = (int)($serverCfg['trade_min_duration_wt']  ?? 60);
$cfgMaxDur    = (int)($serverCfg['trade_max_duration_wt']  ?? 120);
$cfgMaxVol    = (float)($serverCfg['trade_max_volume_pct'] ?? 25);

// Hilfsfunktionen (vor View-Body, damit überall verfügbar)
function tradeRenderItems(string $type, array $data, array $resLbls, array $resClrs, array $shipDefs): string {
    $parts = [];
    if ($type === 'resources') {
        foreach ($data as $k => $v) {
            if ($v <= 0) continue;
            $clr = $resClrs[$k] ?? 'var(--text)';
            $lbl = $resLbls[$k] ?? $k;
            $parts[] = '<span style="color:'.$clr.';">'.number_format((int)$v, 0, ',', '.').' '.$lbl.'</span>';
        }
    } else {
        foreach ($data as $k => $v) {
            if ($v <= 0) continue;
            $name = $shipDefs[$k]['name'] ?? $k;
            $parts[] = '<span style="color:var(--gold);">'.number_format((int)$v, 0, ',', '.').' '.htmlspecialchars($name).'</span>';
        }
    }
    return implode(' · ', $parts) ?: '—';
}
function tradeRelTime(int $sec): string {
    if ($sec <= 0) return 'jetzt';
    if ($sec < 60)    return $sec . 's';
    if ($sec < 3600)  return floor($sec/60) . ' Min';
    if ($sec < 86400) return floor($sec/3600) . 'h ' . floor(($sec%3600)/60) . 'min';
    return floor($sec/86400) . 'd ' . floor(($sec%86400)/3600) . 'h';
}

$availJs   = []; foreach ($resLbls as $r => $_) $availJs[$r]   = (int)($resources[$r] ?? 0);
$shipAvail = []; foreach ($shipDefs as $k => $d) $shipAvail[$k] = (int)($ships[$k] ?? 0);
$shipNames = []; foreach ($shipDefs as $k => $d) $shipNames[$k] = $d['name'] ?? $k;
// Tausch-Punktwert pro Schiff = Σ Baukosten × Ressourcen-Rate (rassenspezifisch).
// Spiegelt TradeController::shipTradeValue() — sonst weichen Client-Vorschau und Server-Validierung ab.
$shipTradeVal = [];
foreach ($shipDefs as $k => $d) {
    $sum = 0;
    foreach ($tradeValues as $r => $rate) {
        $sum += (int)($d['cost'][$r] ?? 0) * $rate;
    }
    $shipTradeVal[$k] = $sum;
}
$shipScores = [];
foreach ($shipDefs as $k => $d) {
    $shipScores[$k] = (int)($d['score'] ?? 0);
}
?>

<div class="game-page-title">Handel</div>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<?php if (!$hasGilde): ?>
<div class="card">
    <div class="alert alert-info">
        Du benötigst die <strong>Weltraumhandelsgilde</strong>, um am Handel teilnehmen zu können.
    </div>
</div>
<?php else: ?>

<style>
.trade-tabs { display:flex; gap:0.4rem; margin-bottom:1rem; flex-wrap:wrap; }
.trade-tab { padding:0.5rem 1rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:6px; cursor:pointer; font-size:0.85rem; color:var(--text-dim); }
.trade-tab.active { background:var(--accent-bg, rgba(74,158,255,0.15)); color:var(--accent); border-color:var(--accent); font-weight:600; }
.trade-section { display:none; }
.trade-section.active { display:block; }
.trade-form-row { display:flex; gap:0.6rem; flex-wrap:wrap; align-items:end; margin-bottom:0.875rem; }
.trade-field { display:flex; flex-direction:column; gap:0.2rem; }
.trade-field > label { font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em; }
.trade-field input, .trade-field select { padding:0.4rem 0.5rem; font-size:0.85rem; }
.trade-summary { background:rgba(0,0,0,0.15); border:1px solid var(--border); border-radius:6px; padding:0.6rem 0.85rem; font-size:0.85rem; line-height:1.7; }
.dir-toggle { display:flex; gap:0.4rem; margin-bottom:0.875rem; }
.dir-toggle label { padding:0.35rem 0.75rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:6px; cursor:pointer; font-size:0.78rem; }
.dir-toggle input[type=radio] { display:none; }
.dir-toggle input[type=radio]:checked + label { background:var(--accent-bg, rgba(74,158,255,0.15)); color:var(--accent); border-color:var(--accent); font-weight:600; }
</style>

<div class="trade-tabs">
    <button type="button" class="trade-tab active" data-tab="resources" onclick="switchTab('resources')">Ressourcen ↔ Ressourcen</button>
    <button type="button" class="trade-tab" data-tab="ships" onclick="switchTab('ships')">Schiffe ↔ Ressourcen</button>
</div>
<?php
$volPct   = $tradeVolumeLimit > 0 ? min(100, $tradeVolumeUsed / $tradeVolumeLimit * 100) : 0;
$volColor = $volPct >= 100 ? 'var(--red)' : ($volPct >= 80 ? 'var(--gold)' : 'var(--accent)');
?>
<div style="margin-bottom:1rem;">
    <div style="display:flex; justify-content:space-between; font-size:0.75rem; color:var(--text-muted); margin-bottom:0.3rem;">
        <span>Handelsvolumen (max. <?= $cfgMaxVol ?>% der Punkte)</span>
        <span><?= number_format($tradeVolumeUsed, 0, ',', '.') ?> / <?= number_format($tradeVolumeLimit, 0, ',', '.') ?> Pkt</span>
    </div>
    <div style="background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; height:8px; overflow:hidden;">
        <div id="vol-bar" style="width:<?= number_format($volPct, 2, '.', '') ?>%; height:100%; background:<?= $volColor ?>; transition:width 0.3s;"></div>
    </div>
</div>

<!-- ═══ FORM: RESSOURCEN ═══════════════════════════════════════════════════ -->
<div class="trade-section active" id="section-resources">
<div class="card" style="margin-bottom:1rem;">
    <div class="card-title">Neues Ressourcen-Angebot</div>
    <p class="text-sm text-dim" style="margin-bottom:0.875rem;">
        Steuer <strong style="color:<?= $cfgTaxPct < $cfgTaxDefault ? 'var(--neon-green)' : 'var(--text)' ?>;"><?= $cfgTaxPct ?>%</strong>
        <?php if ($cfgTaxPct < $cfgTaxDefault): ?><span style="color:var(--text-muted); font-size:0.72rem;">(Sektorhandelszentrum, Standard <?= $cfgTaxDefault ?>%)</span><?php endif; ?>
        · max. Aufschlag <strong>±<?= $cfgMaxDev ?>%</strong>
        · Mindestwert <strong><?= $cfgMinValue ?> Pkt</strong>
        · Mindestlaufzeit <strong><?= $cfgMinDur ?> WT</strong> · Auto-Expire nach <strong><?= $cfgMaxDur ?> WT</strong>
        · Strafgebühr <strong><?= $cfgPenalty ?>%</strong>
    </p>
    <form method="POST" action="<?= url('/game/'.$slug.'/trade/create') ?>" id="form-resources">
        <input type="hidden" name="offer_type" value="resources">
        <input type="hidden" name="want_type"  value="resources">
        <?php foreach ($resLbls as $r => $_): ?>
        <input type="hidden" name="offer[<?= $r ?>]" id="hidden_offer_<?= $r ?>" value="0">
        <input type="hidden" name="want[<?= $r ?>]"  id="hidden_want_<?= $r ?>"  value="0">
        <?php endforeach; ?>

        <div class="trade-form-row">
            <div class="trade-field">
                <label>Menge</label>
                <input type="number" id="r_offer_amount" min="1" value="0" style="width:130px;" oninput="recalcResources()" onfocus="this.select()">
            </div>
            <div class="trade-field">
                <label>Anbieten</label>
                <select id="r_offer_res" onchange="recalcResources()" style="min-width:130px;">
                    <?php foreach ($resLbls as $r => $l): ?>
                    <option value="<?= $r ?>" data-rate="<?= $tradeValues[$r] ?>"><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="trade-field" style="font-size:1.4rem; align-self:center; padding-bottom:0.25rem; color:var(--text-muted);">→</div>
            <div class="trade-field">
                <label>Haben möchte</label>
                <select id="r_want_res" onchange="recalcResources()" style="min-width:130px;">
                    <?php foreach ($resLbls as $r => $l): ?>
                    <option value="<?= $r ?>" data-rate="<?= $tradeValues[$r] ?>"><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="trade-field" style="flex:1; min-width:200px;">
                <label>Aufschlag <span id="r_markup_disp" style="color:var(--accent);">0%</span></label>
                <input type="range" id="r_markup" min="<?= -$cfgMaxDev ?>" max="<?= $cfgMaxDev ?>" step="0.1" value="0" oninput="recalcResources()" style="width:100%;">
            </div>
        </div>
        <div class="trade-summary" id="r_summary">—</div>
        <div style="display:flex; align-items:center; gap:0.75rem; margin-top:0.875rem; flex-wrap:wrap;">
            <span id="r_status" style="font-size:0.78rem;"></span>
            <button type="submit" class="btn btn-primary" id="r_submit" style="margin-left:auto;" disabled>Anbot einstellen</button>
        </div>
    </form>
</div>
</div>

<!-- ═══ FORM: SCHIFFE ═══════════════════════════════════════════════════════ -->
<div class="trade-section" id="section-ships">
<div class="card" style="margin-bottom:1rem;">
    <div class="card-title">Neues Schiffshandelsangebot <span style="font-size:0.72rem; color:var(--text-muted); font-weight:400;">— nur an gleiche Rasse (<?= htmlspecialchars($raceConfig['name'] ?? $player['race']) ?>)</span></div>
    <p class="text-sm text-dim" style="margin-bottom:0.875rem;">
        Schiffe werden bei Trade-Erstellung aus deiner Heimatflotte abgezogen und sind nicht mehr angreifbar.
        Lieferzeit basiert auf Bauzeit · Modus: <strong><?= htmlspecialchars($serverCfg['trade_ship_delivery_mode'] ?? 'half') ?></strong>
    </p>
    <form method="POST" action="<?= url('/game/'.$slug.'/trade/create') ?>" id="form-ships">
        <input type="hidden" name="offer_type" id="s_offer_type" value="ships">
        <input type="hidden" name="want_type"  id="s_want_type"  value="resources">
        <!-- Hidden Felder werden vor Submit per JS gefüllt -->
        <input type="hidden" name="offer[__resource__]" id="s_hidden_offer_res"  value="">
        <input type="hidden" name="offer[__ship__]"     id="s_hidden_offer_ship" value="">
        <input type="hidden" name="want[__resource__]"  id="s_hidden_want_res"   value="">
        <input type="hidden" name="want[__ship__]"      id="s_hidden_want_ship"  value="">

        <div class="dir-toggle">
            <input type="radio" name="dir" id="dir-sell-ships" value="sell-ships" checked onchange="updateShipDir()">
            <label for="dir-sell-ships">Ich gebe Schiffe</label>
            <input type="radio" name="dir" id="dir-buy-ships" value="buy-ships" onchange="updateShipDir()">
            <label for="dir-buy-ships">Ich gebe Ressourcen</label>
        </div>

        <div class="trade-form-row">
            <div class="trade-field">
                <label>Menge</label>
                <input type="number" id="s_amount" min="1" value="0" style="width:130px;" oninput="recalcShips()" onfocus="this.select()">
            </div>
            <div class="trade-field">
                <label id="s_offer_label">Schiff anbieten</label>
                <select id="s_offer_ship" onchange="recalcShips()" style="min-width:170px;">
                    <?php foreach ($shipDefs as $k => $d):
                        $have = (int)($shipAvail[$k] ?? 0);
                        if ($have <= 0) continue;
                    ?>
                    <option value="<?= htmlspecialchars($k) ?>" data-tradeval="<?= $shipTradeVal[$k] ?>" data-have="<?= $have ?>">
                        <?= htmlspecialchars($d['name']) ?> (<?= number_format($have, 0, ',', '.') ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
                <select id="s_offer_res" onchange="recalcShips()" style="min-width:170px; display:none;">
                    <?php foreach ($resLbls as $r => $l): ?>
                    <option value="<?= $r ?>" data-rate="<?= $tradeValues[$r] ?>" data-have="<?= (int)($resources[$r] ?? 0) ?>"><?= $l ?> (<?= number_format((int)($resources[$r] ?? 0), 0, ',', '.') ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="trade-field" style="font-size:1.4rem; align-self:center; padding-bottom:0.25rem; color:var(--text-muted);">→</div>
            <div class="trade-field">
                <label id="s_want_label">Gegen Ressource</label>
                <select id="s_want_res" onchange="recalcShips()" style="min-width:170px;">
                    <?php foreach ($resLbls as $r => $l): ?>
                    <option value="<?= $r ?>" data-rate="<?= $tradeValues[$r] ?>"><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="s_want_ship" onchange="recalcShips()" style="min-width:170px; display:none;">
                    <?php foreach ($shipDefs as $k => $d): ?>
                    <option value="<?= htmlspecialchars($k) ?>" data-tradeval="<?= $shipTradeVal[$k] ?>"><?= htmlspecialchars($d['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="trade-field" style="flex:1; min-width:200px;">
                <label>Aufschlag <span id="s_markup_disp" style="color:var(--accent);">0%</span></label>
                <input type="range" id="s_markup" min="<?= -$cfgMaxDev ?>" max="<?= $cfgMaxDev ?>" step="0.1" value="0" oninput="recalcShips()" style="width:100%;">
            </div>
        </div>
        <div class="trade-summary" id="s_summary">—</div>
        <div style="display:flex; align-items:center; gap:0.75rem; margin-top:0.875rem; flex-wrap:wrap;">
            <span id="s_status" style="font-size:0.78rem;"></span>
            <button type="submit" class="btn btn-primary" id="s_submit" style="margin-left:auto;" disabled>Anbot einstellen</button>
        </div>
    </form>
</div>
</div>

<!-- ═══ EINGEHENDE LIEFERUNGEN ═══════════════════════════════════════════════ -->
<?php if (!empty($pendingDeliveries)): ?>
<div class="card" style="margin-bottom:1rem;">
    <div class="card-title">Eingehende Schiffslieferungen</div>
    <div class="table-wrap">
    <table style="width:100%; font-size:0.82rem;">
        <thead>
            <tr><th style="text-align:left;">Schiffe</th><th style="text-align:right;">Eintrifft in</th></tr>
        </thead>
        <tbody>
        <?php foreach ($pendingDeliveries as $d):
            $remain = strtotime($d['arrives_at']) - time();
            $name = $shipDefs[$d['ship_type']]['name'] ?? $d['ship_type'];
        ?>
        <tr>
            <td><?= number_format((int)$d['quantity'], 0, ',', '.') ?> <?= htmlspecialchars($name) ?></td>
            <td style="text-align:right; color:var(--gold);"><?= tradeRelTime($remain) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<!-- ═══ EIGENE ANGEBOTE ═════════════════════════════════════════════════════ -->
<?php if (!empty($myOffers)): ?>
<div class="card" style="margin-bottom:1rem;">
    <div class="card-title">Meine offenen Anbote (<?= count($myOffers) ?>)</div>
    <div class="table-wrap">
    <table style="width:100%; font-size:0.82rem;">
        <thead>
            <tr>
                <th style="text-align:left;">Ich biete</th>
                <th style="text-align:left;">Ich will</th>
                <th style="text-align:right;">Wert</th>
                <th style="text-align:right;">Stornier­bar ab</th>
                <th style="text-align:right;">Läuft ab</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($myOffers as $o):
            $oData = json_decode($o['offer_data'], true) ?: [];
            $wData = json_decode($o['want_data'],  true) ?: [];
            $minTs = strtotime($o['min_until']);
            $expTs = strtotime($o['expires_at']);
            $now   = time();
            $cancelable = $minTs <= $now;
        ?>
        <tr>
            <td><?= tradeRenderItems($o['offer_type'], $oData, $resLbls, $resClrs, $shipDefs) ?></td>
            <td><?= tradeRenderItems($o['want_type'],  $wData, $resLbls, $resClrs, $shipDefs) ?></td>
            <td style="text-align:right; color:var(--gold);"><?= number_format((int)$o['offer_value'], 0, ',', '.') ?></td>
            <td style="text-align:right; font-size:0.72rem; color:<?= $cancelable ? 'var(--neon-green)' : 'var(--gold)' ?>;">
                <?= $cancelable ? 'jetzt' : 'in ' . tradeRelTime($minTs - $now) ?>
            </td>
            <td style="text-align:right; font-size:0.72rem; color:var(--text-muted);">
                in <?= tradeRelTime($expTs - $now) ?>
            </td>
            <td style="text-align:right;">
                <form method="POST" action="<?= url('/game/'.$slug.'/trade/cancel/'.(int)$o['id']) ?>"
                      style="display:inline;"
                      onsubmit="return confirm('Anbot stornieren?<?= $o['offer_type'] === 'resources' ? ' Strafgebühr '.$cfgPenalty.'% ans Sektorlager.' : ' Schiffe werden zurückgebucht.' ?>')">
                    <button type="submit" class="btn btn-outline btn-sm" <?= $cancelable ? '' : 'disabled' ?>>Stornieren</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<!-- ═══ MARKTLISTE (anonym) ═════════════════════════════════════════════════ -->
<div class="card">
    <div class="card-title">Marktangebote (<?= count($marketOffers) ?>)</div>
    <?php if (empty($marketOffers)): ?>
    <p class="text-dim">Aktuell keine Anbote im Markt.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table style="width:100%; font-size:0.82rem;">
        <thead>
            <tr>
                <th style="text-align:left;">Anbot</th>
                <th style="text-align:left;">Forderung</th>
                <th style="text-align:right;">Wert</th>
                <th style="text-align:left;">Beschränkung</th>
                <th style="text-align:right;">Läuft ab</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($marketOffers as $o):
            $oData = json_decode($o['offer_data'], true) ?: [];
            $wData = json_decode($o['want_data'],  true) ?: [];
            $expTs = strtotime($o['expires_at']);
            $now   = time();
            $shipDeal = $o['offer_type'] === 'ships' || $o['want_type'] === 'ships';
            $myRace   = (string)$player['race'];
            $rrace    = $o['restricted_race'] ?? null;
            $blocked  = $shipDeal && $rrace && $rrace !== $myRace;
        ?>
        <tr<?= $blocked ? ' style="opacity:0.45;"' : '' ?>>
            <td><?= tradeRenderItems($o['offer_type'], $oData, $resLbls, $resClrs, $shipDefs) ?></td>
            <td><?= tradeRenderItems($o['want_type'],  $wData, $resLbls, $resClrs, $shipDefs) ?></td>
            <td style="text-align:right; color:var(--gold);"><?= number_format((int)$o['offer_value'], 0, ',', '.') ?></td>
            <td style="font-size:0.72rem; color:var(--text-muted);">
                <?= $rrace ? 'Rasse: <strong>'.htmlspecialchars(ucfirst($rrace)).'</strong>' : '—' ?>
            </td>
            <td style="text-align:right; font-size:0.72rem; color:var(--text-muted);">
                in <?= tradeRelTime($expTs - $now) ?>
            </td>
            <td style="text-align:right;">
                <?php if ($blocked): ?>
                <span style="font-size:0.72rem; color:var(--red);">andere Rasse</span>
                <?php else: ?>
                <form method="POST" action="<?= url('/game/'.$slug.'/trade/accept/'.(int)$o['id']) ?>"
                      style="display:inline;"
                      onsubmit="return confirm('Trade annehmen?')">
                    <button type="submit" class="btn btn-primary btn-sm">Annehmen</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<script>
const MIN_VAL       = <?= $cfgMinValue ?>;
const MAX_DEV       = <?= $cfgMaxDev ?>;
const RES_KEYS      = ['multiplex','dyharra','iradium','eternium'];
const RES_LABELS    = <?= json_encode($resLbls) ?>;
const RES_AVAIL     = <?= json_encode($availJs) ?>;
const SHIP_AVAIL    = <?= json_encode($shipAvail) ?>;
const SHIP_TRADEVAL = <?= json_encode($shipTradeVal) ?>;
const SHIP_SCORES   = <?= json_encode($shipScores) ?>;
const SHIP_NAMES    = <?= json_encode($shipNames) ?>;
const TRADE_VOL_USED  = <?= $tradeVolumeUsed ?>;
const TRADE_VOL_LIMIT = <?= $tradeVolumeLimit ?>;

function fmt(n) { return Math.round(n).toLocaleString('de-DE'); }

function switchTab(tab) {
    document.querySelectorAll('.trade-tab').forEach(t => t.classList.toggle('active', t.dataset.tab === tab));
    document.querySelectorAll('.trade-section').forEach(s => s.classList.toggle('active', s.id === 'section-' + tab));
}

// ─── Ressourcen-Trade ──────────────────────────────────────────────────────
function getRate(selectId) {
    const sel = document.getElementById(selectId);
    return parseFloat(sel.options[sel.selectedIndex].dataset.rate);
}
function recalcResources() {
    const amount   = parseInt(document.getElementById('r_offer_amount').value) || 0;
    const offerRes = document.getElementById('r_offer_res').value;
    const wantRes  = document.getElementById('r_want_res').value;
    const markup   = parseFloat(document.getElementById('r_markup').value) || 0;
    document.getElementById('r_markup_disp').textContent = (markup >= 0 ? '+' : '') + markup.toFixed(1) + '%';

    const offerRate = getRate('r_offer_res');
    const wantRate  = getRate('r_want_res');
    const offerVal  = amount * offerRate;
    const wantVal   = offerVal * (1 + markup / 100);
    const wantQty   = wantRate > 0 ? Math.round(wantVal / wantRate) : 0;

    RES_KEYS.forEach(r => {
        document.getElementById('hidden_offer_' + r).value = (r === offerRes) ? amount  : 0;
        document.getElementById('hidden_want_'  + r).value = (r === wantRes)  ? wantQty : 0;
    });

    const status = document.getElementById('r_status'), submit = document.getElementById('r_submit'), summary = document.getElementById('r_summary');
    let msg = '', ok = true;
    if (offerRes === wantRes)        { msg = '⚠ Ressourcen müssen unterschiedlich sein.'; ok = false; }
    else if (amount <= 0)            { msg = 'Bitte eine Menge eingeben.'; ok = false; }
    else if (amount > RES_AVAIL[offerRes]) { msg = `Nicht genügend ${RES_LABELS[offerRes]} verfügbar.`; ok = false; }
    else if (offerVal < MIN_VAL || wantVal < MIN_VAL) { msg = `Mindestwert ${MIN_VAL} Pkt nicht erreicht.`; ok = false; }
    else if (TRADE_VOL_LIMIT > 0 && TRADE_VOL_USED + Math.floor(offerVal / 100) > TRADE_VOL_LIMIT) {
        msg = `Handelsvolumen-Limit: noch ${fmt(Math.max(0, TRADE_VOL_LIMIT - TRADE_VOL_USED))} Pkt verfügbar.`; ok = false;
    }
    else                             { msg = 'OK'; }

    summary.innerHTML = (amount > 0 && offerRes !== wantRes)
        ? `Du gibst <strong>${fmt(amount)} ${RES_LABELS[offerRes]}</strong> (${fmt(offerVal)} Pkt) gegen <strong>${fmt(wantQty)} ${RES_LABELS[wantRes]}</strong> (${fmt(wantVal)} Pkt) · Aufschlag <strong>${markup.toFixed(1)}%</strong>`
        : '—';
    status.textContent  = msg;
    status.style.color  = ok ? 'var(--neon-green)' : 'var(--red)';
    submit.disabled     = !ok;
}
document.getElementById('r_offer_res').addEventListener('change', () => {
    document.getElementById('r_offer_amount').max = RES_AVAIL[document.getElementById('r_offer_res').value];
});
document.getElementById('r_offer_res').dispatchEvent(new Event('change'));
recalcResources();

// ─── Schiffshandel ─────────────────────────────────────────────────────────
function updateShipDir() {
    const dir = document.querySelector('input[name="dir"]:checked').value;
    const sellShips = (dir === 'sell-ships');
    document.getElementById('s_offer_ship').style.display = sellShips ? '' : 'none';
    document.getElementById('s_offer_res' ).style.display = sellShips ? 'none' : '';
    document.getElementById('s_want_res'  ).style.display = sellShips ? '' : 'none';
    document.getElementById('s_want_ship' ).style.display = sellShips ? 'none' : '';
    document.getElementById('s_offer_label').textContent = sellShips ? 'Schiff anbieten' : 'Ressource anbieten';
    document.getElementById('s_want_label' ).textContent = sellShips ? 'Gegen Ressource' : 'Gegen Schiff';
    document.getElementById('s_offer_type').value = sellShips ? 'ships' : 'resources';
    document.getElementById('s_want_type' ).value = sellShips ? 'resources' : 'ships';
    recalcShips();
}
function recalcShips() {
    const dir       = document.querySelector('input[name="dir"]:checked').value;
    const sellShips = (dir === 'sell-ships');
    const amount    = parseInt(document.getElementById('s_amount').value) || 0;
    const markup    = parseFloat(document.getElementById('s_markup').value) || 0;
    document.getElementById('s_markup_disp').textContent = (markup >= 0 ? '+' : '') + markup.toFixed(1) + '%';

    let offerKey, offerRate, offerLabel, wantKey, wantRate, wantLabel, available;
    if (sellShips) {
        const sel = document.getElementById('s_offer_ship');
        if (!sel.options.length) {
            document.getElementById('s_summary').textContent = 'Keine Schiffe verfügbar.';
            document.getElementById('s_submit').disabled = true; return;
        }
        offerKey   = sel.value;
        offerRate  = parseInt(sel.options[sel.selectedIndex].dataset.tradeval);
        offerLabel = SHIP_NAMES[offerKey];
        available  = parseInt(sel.options[sel.selectedIndex].dataset.have);
        const ws   = document.getElementById('s_want_res');
        wantKey    = ws.value;
        wantRate   = parseFloat(ws.options[ws.selectedIndex].dataset.rate);
        wantLabel  = RES_LABELS[wantKey];
    } else {
        const ors  = document.getElementById('s_offer_res');
        offerKey   = ors.value;
        offerRate  = parseFloat(ors.options[ors.selectedIndex].dataset.rate);
        offerLabel = RES_LABELS[offerKey];
        available  = parseInt(ors.options[ors.selectedIndex].dataset.have);
        const ws   = document.getElementById('s_want_ship');
        wantKey    = ws.value;
        wantRate   = parseInt(ws.options[ws.selectedIndex].dataset.tradeval);
        wantLabel  = SHIP_NAMES[wantKey];
    }
    if (!offerRate || !wantRate) { document.getElementById('s_summary').textContent = 'Schiff-Score fehlt im Techtree.'; document.getElementById('s_submit').disabled = true; return; }

    const offerVal = amount * offerRate;
    const wantVal  = offerVal * (1 + markup / 100);
    const wantQty  = Math.round(wantVal / wantRate);

    // Hidden inputs füllen — wir nutzen nur EINEN offer- und EINEN want-Key
    // Resette zuerst alle möglichen Felder
    ['s_hidden_offer_res','s_hidden_offer_ship','s_hidden_want_res','s_hidden_want_ship'].forEach(id => {
        const el = document.getElementById(id); el.value = ''; el.name = '';
    });
    if (sellShips) {
        const eo = document.getElementById('s_hidden_offer_ship');
        eo.name  = 'offer[' + offerKey + ']'; eo.value = amount;
        const ew = document.getElementById('s_hidden_want_res');
        ew.name  = 'want[' + wantKey + ']';   ew.value = wantQty;
    } else {
        const eo = document.getElementById('s_hidden_offer_res');
        eo.name  = 'offer[' + offerKey + ']'; eo.value = amount;
        const ew = document.getElementById('s_hidden_want_ship');
        ew.name  = 'want[' + wantKey + ']';   ew.value = wantQty;
    }

    // Punktebeiträge für Volumen-Limit und Anzeige (wie WT: score×qty für Schiffe, ÷100 für Ressourcen)
    const offerScore = sellShips
        ? amount * (SHIP_SCORES[offerKey] || 0)
        : Math.floor(offerVal / 100);
    const wantScore = sellShips
        ? Math.round(wantVal / wantRate) * 0  // Ressourcen-Gegenwert nicht für Volumen relevant
        : wantQty * (SHIP_SCORES[wantKey] || 0);

    const status = document.getElementById('s_status'), submit = document.getElementById('s_submit'), summary = document.getElementById('s_summary');
    let msg = '', ok = true;
    if (amount <= 0)               { msg = 'Bitte eine Menge eingeben.'; ok = false; }
    else if (amount > available)   { msg = `Nicht genügend ${offerLabel} verfügbar (${fmt(available)}).`; ok = false; }
    else if (offerVal < MIN_VAL || wantVal < MIN_VAL) { msg = `Mindestwert ${MIN_VAL} Pkt nicht erreicht.`; ok = false; }
    else if (wantQty <= 0)         { msg = 'Forderung wäre 0 — Menge oder Aufschlag anpassen.'; ok = false; }
    else if (TRADE_VOL_LIMIT > 0 && TRADE_VOL_USED + offerScore > TRADE_VOL_LIMIT) {
        msg = `Handelsvolumen-Limit: noch ${fmt(Math.max(0, TRADE_VOL_LIMIT - TRADE_VOL_USED))} Pkt verfügbar.`; ok = false;
    }
    else                           { msg = 'OK'; }

    const offerPktDisp = sellShips ? fmt(offerScore) : fmt(offerVal);
    const wantPktDisp  = sellShips ? fmt(wantVal) : fmt(wantScore);
    summary.innerHTML = (amount > 0)
        ? `Du gibst <strong>${fmt(amount)} ${offerLabel}</strong> (${offerPktDisp} Pkt) gegen <strong>${fmt(wantQty)} ${wantLabel}</strong> (${wantPktDisp} Pkt) · Aufschlag <strong>${markup.toFixed(1)}%</strong>`
        : '—';
    status.textContent  = msg;
    status.style.color  = ok ? 'var(--neon-green)' : 'var(--red)';
    submit.disabled     = !ok;
}
updateShipDir();
</script>

<?php endif; // hasGilde ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
