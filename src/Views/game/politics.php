<?php $pageTitle = 'Politik'; require ROOT . '/src/Views/game/partials/layout_start.php';

$resKeys   = ['multiplex','dyharra','iradium','eternium','tronic'];
$resColors = ['multiplex'=>'#4a9eff','dyharra'=>'#2ecc71','iradium'=>'#e67e22','eternium'=>'#8e44ad','tronic'=>'#ffd166'];
$resLabels = ['multiplex'=>'Multiplex','dyharra'=>'Dyharra','iradium'=>'Iradium','eternium'=>'Eternium','tronic'=>'Tronic'];

$pidById = [];
foreach ($members ?? [] as $m) $pidById[(int)$m['id']] = $m;

$commanderId = (int)($sector['commander_id']      ?? 0);
$bkId        = (int)($sector['base_commander_id'] ?? 0);
$commanderName = $commanderId && isset($pidById[$commanderId]) ? $pidById[$commanderId]['player_name'] : null;
$bkName        = $bkId && isset($pidById[$bkId])               ? $pidById[$bkId]['player_name']        : null;

// Tabs: jeder sieht 'allgemein'; 'kommandant' nur SK, 'basis' nur BK.
$availableTabs = ['allgemein' => '⚖ Allgemein'];
if (!empty($isCommander))     $availableTabs['kommandant'] = '👑 Sektorkommandant';
if (!empty($isBaseCommander)) $availableTabs['basis']      = '✦ Basiskommandant';

$tab = $_GET['tab'] ?? 'allgemein';
if (!array_key_exists($tab, $availableTabs)) $tab = 'allgemein';

$tabUrl = fn(string $t): string => url('/game/'.$slug.'/politics?tab='.$t);

// Gebäude-Namen-Lookup für gebaute Sektorgebäude
$buildingNameByKey = [];
foreach ($sectorBuildings ?? [] as $sb) $buildingNameByKey[$sb['key']] = $sb['general_name'];
?>

<div class="game-page-title">Politik</div>

<?php if (!empty($error)):   ?><div class="alert alert-error"><?=   htmlspecialchars($error)   ?></div><?php endif; ?>
<?php if (!empty($success)): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<?php if (empty($sector)): ?>
<div class="card"><p class="text-dim">Du bist keinem Sektor zugeordnet.</p></div>
<?php require ROOT . '/src/Views/game/partials/layout_end.php'; return; ?>
<?php endif; ?>

<!-- ═══ SEKTOR-HEADER ════════════════════════════════════════════════════════ -->
<div class="card" style="margin-bottom:1rem;">
    <div style="display:flex; flex-wrap:wrap; align-items:flex-end; gap:1rem; justify-content:space-between;">
        <div>
            <div style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.08em;">
                Sektor <?= (int)$sector['number'] ?>
            </div>
            <div style="font-size:1.4rem; font-weight:700;">
                <?= htmlspecialchars($sector['sector_name'] ?: ('Sektor '.$sector['number'])) ?>
            </div>
            <div style="font-size:0.78rem; color:var(--text-dim); margin-top:0.25rem;">
                Sektorkommandant:
                <strong style="color:var(--gold);"><?= $commanderName ? htmlspecialchars($commanderName) : '—' ?></strong>
                &nbsp;·&nbsp;
                Basiskommandant:
                <strong style="color:var(--accent);"><?= $bkName ? htmlspecialchars($bkName) : '—' ?></strong>
            </div>
        </div>
    </div>
</div>

<!-- ═══ TAB-NAVIGATION ══════════════════════════════════════════════════════ -->
<div style="display:flex; gap:0; border-bottom:1px solid var(--border); margin-bottom:1.25rem; flex-wrap:wrap;">
    <?php foreach ($availableTabs as $tk => $label): ?>
    <a href="<?= $tabUrl($tk) ?>"
       style="padding:0.6rem 1rem; font-size:0.85rem; text-decoration:none; white-space:nowrap;
              border-bottom:2px solid <?= $tab===$tk?'var(--accent)':'transparent' ?>;
              color:<?= $tab===$tk?'var(--accent)':'var(--text-dim)' ?>;">
        <?= $label ?>
    </a>
    <?php endforeach; ?>
</div>

<?php if ($tab !== 'allgemein'): ?>
<!-- Sektorlager-Bestand für SK/BK (wird hier ausgegeben) -->
<div class="card pol-stock" style="margin-bottom:1rem;">
    <div class="card-title">Sektorlager</div>
    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(110px,1fr)); gap:0.6rem 1rem;">
        <?php foreach ($resKeys as $k): ?>
        <div style="display:flex; flex-direction:column; gap:0.1rem; padding-left:0.6rem; border-left:2px solid <?= $resColors[$k] ?>;">
            <span style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.05em;"><?= $resLabels[$k] ?></span>
            <strong style="font-size:0.95rem; color:<?= $resColors[$k] ?>;"><?= number_format((float)($stock[$k] ?? 0), 0, ',', '.') ?></strong>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($tab === 'allgemein'): ?>

<?php if (!empty($sector['sphere_code'])): ?>
<!-- Sphärensektor: Beitrittscode für die Unendlichkeitssphäre (Core\Sphere) -->
<div class="card sph-pol" style="margin-bottom:1rem;">
    <div class="card-title">∞ Sphärensektor</div>
    <div class="sph-pol-row">
        <div>
            <div class="sph-pol-lbl">Beitrittscode</div>
            <code class="sph-code sph-code-lg"><?= htmlspecialchars(\DieEwigen\Core\Sphere::formatCode($sector['sphere_code'])) ?></code>
        </div>
        <p class="sph-text" style="margin:0; flex:1; min-width:220px;">
            Mit diesem Code können Spieler mit einer Unendlichkeitssphäre (Optionen) deinem Sektor beitreten,
            solange Platz ist. Gib ihn nur an Mitspieler weiter, die ihr im Sektor haben wollt.
        </p>
        <?php if ($isCommander): ?>
        <form method="POST" action="<?= url('/game/'.$slug.'/politics/sphere-code') ?>"
              onsubmit="return confirm('Neuen Code erzeugen? Der alte gilt dann nicht mehr.');">
            <?= \DieEwigen\Core\Csrf::field() ?>
            <button type="submit" class="btn btn-outline btn-sm">Neuen Code erzeugen</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- ═══ ALLGEMEIN: SEKTOR-INFO ══════════════════════════════════════════════ -->
<div class="card" style="margin-bottom:1rem;">
    <div class="card-title">Sektor-Info</div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(260px,1fr)); gap:1rem;">

        <!-- Lagerbestand -->
        <div>
            <div style="font-size:0.72rem; color:var(--text-muted); text-transform:uppercase; margin-bottom:0.35rem;">Sektorlager</div>
            <div style="display:flex; flex-direction:column; gap:0.2rem;">
                <?php foreach ($resKeys as $k): ?>
                <div style="display:flex; justify-content:space-between; font-size:0.82rem;">
                    <span style="color:var(--text-muted);"><?= $resLabels[$k] ?></span>
                    <strong style="color:<?= $resColors[$k] ?>;">
                        <?= number_format((float)($stock[$k] ?? 0), 0, ',', '.') ?>
                    </strong>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Steuer & Streitkräfte -->
        <div>
            <div style="font-size:0.72rem; color:var(--text-muted); text-transform:uppercase; margin-bottom:0.35rem;">Eckdaten</div>
            <div style="display:flex; flex-direction:column; gap:0.2rem; font-size:0.82rem;">
                <div style="display:flex; justify-content:space-between;">
                    <span style="color:var(--text-muted);">Handelssteuer</span>
                    <strong><?= (int)$effectiveTaxPct ?>%</strong>
                </div>
                <?php if (!isset($builtSet['sektor_handelszentrum'])): ?>
                <div style="font-size:0.7rem; color:var(--text-muted);">(Server-Default — Sektorhandelszentrum nicht gebaut)</div>
                <?php endif; ?>
                <div style="display:flex; justify-content:space-between; margin-top:0.4rem;">
                    <span style="color:var(--text-muted);">Sektorraumschiffe</span>
                    <strong style="color:var(--accent);"><?= number_format((int)$shipQty) ?></strong>
                </div>
                <div style="display:flex; justify-content:space-between;">
                    <span style="color:var(--text-muted);">Sektor-Sonden</span>
                    <strong style="color:var(--accent);"><?= number_format((int)$probeQty) ?></strong>
                </div>
            </div>
        </div>

        <!-- Gebaute Gebäude -->
        <div>
            <div style="font-size:0.72rem; color:var(--text-muted); text-transform:uppercase; margin-bottom:0.35rem;">Gebaute Sektorgebäude</div>
            <?php if (empty($built)): ?>
            <div style="font-size:0.82rem; color:var(--text-muted);">— keine —</div>
            <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:0.2rem; font-size:0.82rem;">
                <?php foreach ($built as $bkey): ?>
                <div>✓ <?= htmlspecialchars($buildingNameByKey[$bkey] ?? $bkey) ?></div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Eingehende Sektorflotten (Warnung für alle Sektormitglieder) -->
<?php if (!empty($incomingFleets)): ?>
<div class="card" style="margin-bottom:1rem; border:1px solid var(--red);">
    <div class="card-title" style="color:var(--red);">⚠ Eingehende Sektorflotten</div>
    <div style="display:flex; flex-direction:column; gap:0.4rem;">
        <?php foreach ($incomingFleets as $f): ?>
        <div style="display:flex; gap:0.6rem; align-items:center; font-size:0.85rem;">
            <strong>Sektor <?= (int)$f['origin_number'] ?><?= $f['origin_name'] ? ' – '.htmlspecialchars($f['origin_name']) : '' ?></strong>
            <span style="color:var(--text-dim);">×<?= number_format((int)$f['quantity']) ?> Schiff(e)</span>
            <span style="margin-left:auto; color:var(--gold); font-weight:600;">noch <?= (int)$f['ticks_remaining'] ?> KT</span>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Wahl SK -->
<div class="card" style="margin-bottom:1rem;">
    <div class="card-title">Wahl des Sektorkommandanten</div>
    <p class="text-sm text-dim" style="margin-bottom:0.875rem;">
        Stimmen abgegeben: <strong><?= (int)$totalVotes ?></strong> · Mitglieder: <strong><?= count($members) ?></strong>.
        Einfache Mehrheit der Abgegebenen wählt den SK. Die Stimme kann jederzeit geändert werden.
    </p>
    <form method="POST" action="<?= url('/game/'.$slug.'/politics/vote') ?>">
        <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:0.5rem;">
            <?php foreach ($members as $m):
                $mid    = (int)$m['id'];
                $votes  = (int)($tally[$mid] ?? 0);
                $isMe   = $mid === (int)$player['id'];
                $voted  = $myVote === $mid;
                $isSk   = $mid === $commanderId;
            ?>
            <label style="display:flex; align-items:center; gap:0.6rem; padding:0.5rem 0.75rem;
                          background:<?= $voted ? 'rgba(74,158,255,0.15)' : 'var(--bg-mid)' ?>;
                          border:1px solid <?= $voted ? 'var(--accent)' : 'var(--border)' ?>;
                          border-radius:4px; cursor:pointer;">
                <input type="radio" name="candidate_player_id" value="<?= $mid ?>"
                       <?= $voted ? 'checked' : '' ?>
                       style="accent-color:var(--accent);">
                <div style="flex:1; min-width:0;">
                    <div style="font-weight:600; font-size:0.88rem;">
                        <?= htmlspecialchars($m['player_name']) ?>
                        <?php if ($isMe): ?><span style="color:var(--text-muted); font-size:0.72rem;">(du)</span><?php endif; ?>
                        <?php if ($isSk): ?><span style="color:var(--gold); font-size:0.72rem;">· SK</span><?php endif; ?>
                    </div>
                    <div style="font-size:0.72rem; color:var(--text-muted);">
                        <?= number_format((int)$m['points']) ?> Pkt
                    </div>
                </div>
                <div style="font-size:0.85rem; font-weight:700; color:<?= $voted ? 'var(--accent)' : 'var(--gold)' ?>;">
                    <?= $votes ?> <span style="font-weight:400; font-size:0.7rem; color:var(--text-muted);">Stimme<?= $votes !== 1 ? 'n' : '' ?></span>
                </div>
            </label>
            <?php endforeach; ?>
        </div>
        <div style="margin-top:0.875rem;">
            <button type="submit" class="btn btn-primary">Stimme abgeben</button>
        </div>
    </form>
</div>

<!-- Sektorartefakte-Übersicht -->
<?php if (!empty($artifactsOverview)):
    $effectLabel = function(array $eff) use ($resLabels): string {
        $type = $eff['type'] ?? '';
        if ($type === 'bonus_resource') {
            $r   = $eff['resource'] ?? '';
            $amt = (int)($eff['amount'] ?? 0);
            $lbl = $resLabels[$r] ?? $r;
            return "+{$amt} {$lbl} pro WT (alle Sektorspieler)";
        }
        if ($type === 'collector_output_pct') {
            $pct = (float)($eff['pct'] ?? 0);
            return "+{$pct}% Kollektor-Output im Sektor";
        }
        if ($type === 'collector_spawn') {
            $ch = round(((float)($eff['chance'] ?? 0)) * 100, 1);
            return "{$ch}% Chance pro WT auf Gratis-Kollektor (pro Spieler)";
        }
        return $type;
    };
?>
<div class="card" style="margin-bottom:1rem;">
    <div class="card-title">Sektorartefakte</div>
    <p class="text-sm text-dim" style="margin-bottom:0.875rem;">
        Pro Sektor kann nur ein Artefakt verweilen. Sie wandern selbständig oder werden durch Sektorflotten erbeutet.
    </p>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Artefakt</th>
                <th>Effekt</th>
                <th style="width:140px;">Sektor</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($artifactsOverview as $a): ?>
        <tr style="<?= $a['is_here'] ? 'background:rgba(255,209,102,0.08);' : '' ?>">
            <td style="font-weight:600; color:var(--gold);">
                ✦ <?= htmlspecialchars($a['name']) ?>
            </td>
            <td style="font-size:0.82rem;">
                <?php if (empty($a['effects'])): ?>
                <span class="text-muted">—</span>
                <?php else: ?>
                <?php foreach ($a['effects'] as $eff): ?>
                <div><?= htmlspecialchars($effectLabel($eff)) ?></div>
                <?php endforeach; ?>
                <?php endif; ?>
            </td>
            <td>
                <?php if ($a['sector_number'] === null): ?>
                <span class="text-muted">noch nicht erschienen</span>
                <?php else: ?>
                <span class="coord-badge"><?= (int)$a['sector_number'] ?></span>
                <?php if (!empty($a['sector_name'])): ?>
                <span style="font-size:0.78rem; color:var(--text-dim);"><?= htmlspecialchars($a['sector_name']) ?></span>
                <?php endif; ?>
                <?php if ($a['is_here']): ?>
                <div style="font-size:0.7rem; color:var(--gold);">hier</div>
                <?php endif; ?>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<?php endif; /* tab === 'allgemein' */ ?>

<?php if ($tab === 'kommandant' && $isCommander): ?>

<!-- ═══ SEKTORKOMMANDANT-TAB ═══════════════════════════════════════════════ -->
<div class="card" style="margin-bottom:1rem; border:1px solid var(--gold);">
    <div class="card-title" style="color:var(--gold);">Sektor-Verwaltung</div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:1rem;">
        <!-- Sektor umbenennen -->
        <form method="POST" action="<?= url('/game/'.$slug.'/politics/rename') ?>">
            <label style="font-size:0.78rem; color:var(--text-dim); display:block; margin-bottom:0.3rem;">
                Sektorname
            </label>
            <div style="display:flex; gap:0.5rem;">
                <input type="text" name="sector_name" maxlength="64" required
                       value="<?= htmlspecialchars($sector['sector_name'] ?? '') ?>"
                       style="flex:1; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text);">
                <button type="submit" class="btn btn-outline btn-sm">Umbenennen</button>
            </div>
        </form>

        <!-- Basiskommandant -->
        <form method="POST" action="<?= url('/game/'.$slug.'/politics/appoint-bk') ?>">
            <label style="font-size:0.78rem; color:var(--text-dim); display:block; margin-bottom:0.3rem;">
                Basiskommandant
            </label>
            <div style="display:flex; gap:0.5rem;">
                <select name="base_commander_id"
                        style="flex:1; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text);">
                    <option value="">— niemand —</option>
                    <?php foreach ($members as $m): ?>
                    <option value="<?= (int)$m['id'] ?>" <?= $bkId === (int)$m['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($m['player_name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-outline btn-sm">Ernennen</button>
            </div>
        </form>

        <!-- Handelssteuer (nur wenn Sektorhandelszentrum) -->
        <?php if (isset($builtSet['sektor_handelszentrum'])): ?>
        <form method="POST" action="<?= url('/game/'.$slug.'/politics/set-tax') ?>">
            <label style="font-size:0.78rem; color:var(--text-dim); display:block; margin-bottom:0.3rem;">
                Handelssteuer (0–10%)
            </label>
            <div style="display:flex; gap:0.5rem;">
                <input type="number" name="tax_pct" min="0" max="10" required
                       value="<?= (int)($sector['tax_pct'] ?? 0) ?>"
                       style="width:70px; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); text-align:center;">
                <button type="submit" class="btn btn-outline btn-sm">Setzen</button>
            </div>
        </form>
        <?php else: ?>
        <div style="opacity:0.5;">
            <label style="font-size:0.78rem; color:var(--text-dim); display:block; margin-bottom:0.3rem;">
                Handelssteuer
            </label>
            <span style="font-size:0.78rem; color:var(--text-muted);">benötigt Sektorhandelszentrum</span>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Sektorgebäude bauen -->
<div class="card" style="margin-bottom:1rem;">
    <div class="card-title">Sektorgebäude</div>

    <?php if (empty($sectorBuildings)): ?>
    <p class="text-dim" style="font-size:0.85rem;">Keine Sektorgebäude im Techtree.</p>
    <?php else: ?>

    <?php
    // Aktiver Bauauftrag (Gebäude) – nur einer
    $activeBuild = null;
    foreach ($queueRows ?? [] as $q) {
        if ($q['type'] === 'building') { $activeBuild = $q; break; }
    }
    ?>
    <?php if ($activeBuild): ?>
    <div style="background:var(--bg-mid); border:1px solid var(--accent); border-radius:4px;
                padding:0.6rem 0.75rem; margin-bottom:0.75rem; display:flex; align-items:center; gap:0.75rem;">
        <span class="queue-type-badge" style="background:var(--accent);">im Bau</span>
        <span style="flex:1;"><?= htmlspecialchars($buildingNameByKey[$activeBuild['item_key']] ?? $activeBuild['item_key']) ?></span>
        <?php
            $tt = max(1, (int)$activeBuild['ticks_total']);
            $tr = (int)$activeBuild['ticks_remaining'];
            $pct = round(($tt - $tr) / $tt * 100);
        ?>
        <div class="progress-bar-wrap" style="width:120px; margin:0;">
            <div class="progress-bar-fill" style="width:<?= $pct ?>%;"></div>
        </div>
        <strong style="color:var(--gold); min-width:48px; text-align:right;"><?= $tr ?> WT</strong>
    </div>
    <?php endif; ?>

    <div style="display:grid; grid-template-columns:1fr; gap:0.5rem;">
        <?php foreach ($sectorBuildings as $sb):
            $key = $sb['key'];
            $isBuilt   = isset($builtSet[$key]);
            $isPending = $activeBuild && $activeBuild['item_key'] === $key;
            $reqsMet   = true;
            $missing   = [];
            foreach ($sb['requires'] as $req) {
                if (($req['type'] ?? '') !== 'building') continue;
                $rk = $req['key'] ?? '';
                if (!str_starts_with($rk, 'sektor_')) continue;
                if (!isset($builtSet[$rk])) { $reqsMet = false; $missing[] = $rk; }
            }
            $costAffordable = true;
            foreach ($sb['base_cost'] as $rk => $rv) {
                if ((float)($stock[$rk] ?? 0) < (float)$rv) { $costAffordable = false; break; }
            }
        ?>
        <div style="border:1px solid var(--border); border-radius:4px; padding:0.6rem 0.75rem;
                    background:<?= $isBuilt ? 'rgba(46,204,113,0.07)' : 'var(--bg-mid)' ?>;">
            <div style="display:flex; align-items:center; gap:0.75rem; flex-wrap:wrap;">
                <strong style="font-size:0.92rem;"><?= htmlspecialchars($sb['general_name']) ?></strong>
                <?php if ($isBuilt): ?>
                    <span class="badge badge-active">Gebaut</span>
                <?php elseif ($isPending): ?>
                    <span class="badge badge-maint">im Bau</span>
                <?php elseif (!$reqsMet): ?>
                    <span class="badge badge-closed">Voraussetzung fehlt</span>
                <?php endif; ?>
                <span style="margin-left:auto; font-size:0.72rem; color:var(--text-muted);">
                    Bauzeit: <?= (int)$sb['build_ticks'] ?> WT
                </span>
            </div>
            <?php if (!$isBuilt): ?>
            <div style="display:flex; gap:0.6rem; flex-wrap:wrap; margin-top:0.4rem; font-size:0.75rem;">
                <?php foreach ($sb['base_cost'] as $rk => $rv):
                    if (!isset($resLabels[$rk])) continue;
                    $have = (float)($stock[$rk] ?? 0);
                    $ok   = $have >= (float)$rv;
                ?>
                <span style="color:<?= $ok ? 'var(--text-dim)' : 'var(--red)' ?>;">
                    <?= $resLabels[$rk] ?>: <?= number_format((float)$rv, 0, ',', '.') ?>
                </span>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if (!$isBuilt && !$isPending && !$activeBuild): ?>
            <form method="POST" action="<?= url('/game/'.$slug.'/politics/build-sector-building') ?>" style="margin-top:0.5rem;">
                <input type="hidden" name="building_key" value="<?= htmlspecialchars($key) ?>">
                <button type="submit" class="btn btn-primary btn-sm"
                        <?= ($reqsMet && $costAffordable) ? '' : 'disabled style="opacity:0.5;"' ?>>
                    Bauen
                </button>
                <?php if (!$reqsMet): ?>
                <span style="font-size:0.7rem; color:var(--red); margin-left:0.5rem;">
                    benötigt: <?= htmlspecialchars(implode(', ', $missing)) ?>
                </span>
                <?php elseif (!$costAffordable): ?>
                <span style="font-size:0.7rem; color:var(--red); margin-left:0.5rem;">
                    Sektorlager reicht nicht
                </span>
                <?php endif; ?>
            </form>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php endif; /* tab === 'kommandant' */ ?>

<?php if ($tab === 'basis' && $isBaseCommander): ?>

<!-- ═══ BASISKOMMANDANT-TAB ════════════════════════════════════════════════ -->
<div class="card" style="margin-bottom:1rem; border:1px solid var(--accent);">
    <div class="card-title" style="color:var(--accent);">Produktion</div>

    <div style="display:grid; grid-template-columns:1fr; gap:1rem;">

        <!-- Sektorraumschiffe bauen -->
        <div>
            <div style="font-weight:600; margin-bottom:0.4rem;">Sektorraumschiffe</div>
            <div style="font-size:0.78rem; color:var(--text-dim); margin-bottom:0.3rem;">
                Bestand: <strong style="color:var(--accent);"><?= number_format((int)$shipQty) ?></strong>
                · Bauzeit: <?= (int)$sectorCfg['ship_wt'] ?> WT
                · Reisezeit: <?= (int)$sectorCfg['ship_kt'] ?> KT (fix)
                · Kosten/Stück:
                <?php foreach ($sectorCfg['ship_cost'] as $rk => $rv): ?>
                <?= $resLabels[$rk] ?? $rk ?> <?= number_format((float)$rv, 0, ',', '.') ?>·
                <?php endforeach; ?>
            </div>
            <?php if (isset($builtSet['sektor_raumwerft'])): ?>
            <form method="POST" action="<?= url('/game/'.$slug.'/politics/build-sector-ships') ?>"
                  style="display:flex; gap:0.5rem; align-items:center;">
                <input type="number" name="quantity" min="1" max="999" value="1"
                       style="width:80px; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); text-align:center;"
                       onfocus="this.select()">
                <button type="submit" class="btn btn-primary btn-sm">Bauen</button>
            </form>
            <?php else: ?>
            <span style="font-size:0.78rem; color:var(--red);">Sektorraumwerft nicht gebaut</span>
            <?php endif; ?>
        </div>

        <!-- Sektor-Sonden -->
        <div>
            <div style="font-weight:600; margin-bottom:0.4rem;">Sektor-Sonden</div>
            <div style="font-size:0.78rem; color:var(--text-dim); margin-bottom:0.3rem;">
                Bestand: <strong style="color:var(--accent);"><?= number_format((int)$probeQty) ?></strong>
                · Bauzeit: <?= (int)$sectorCfg['probe_wt'] ?> WT
                · Sofortiger Bericht beim Abschuss
                · Erkennung: <?= round($sectorCfg['probe_detect']*100) ?>%
            </div>
            <?php if (isset($builtSet['sektor_scannerphalanx'])): ?>
            <form method="POST" action="<?= url('/game/'.$slug.'/politics/build-sector-probes') ?>"
                  style="display:flex; gap:0.5rem; align-items:center;">
                <input type="number" name="quantity" min="1" max="99" value="1"
                       style="width:70px; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); text-align:center;"
                       onfocus="this.select()">
                <button type="submit" class="btn btn-outline btn-sm">Sonden bauen</button>
            </form>
            <?php else: ?>
            <span style="font-size:0.78rem; color:var(--red);">Scannerphalanx nicht gebaut</span>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Missionen: Sonden + Sektorschiffe abschicken -->
<div class="card" style="margin-bottom:1rem; border:1px solid var(--accent);">
    <div class="card-title" style="color:var(--accent);">Missionen</div>

    <div style="display:grid; grid-template-columns:1fr; gap:1rem;">

        <!-- Sonde abschicken -->
        <div>
            <div style="font-weight:600; margin-bottom:0.4rem;">Sonde abschicken</div>
            <?php if (!isset($builtSet['sektor_scannerphalanx'])): ?>
            <span style="font-size:0.78rem; color:var(--red);">Scannerphalanx nicht gebaut</span>
            <?php elseif ($probeQty < 1): ?>
            <span style="font-size:0.78rem; color:var(--text-muted);">Keine Sonden im Bestand.</span>
            <?php elseif (empty($otherSectors)): ?>
            <span style="font-size:0.78rem; color:var(--text-muted);">Keine Zielsektoren verfügbar.</span>
            <?php else: ?>
            <form method="POST" action="<?= url('/game/'.$slug.'/politics/launch-sector-probe') ?>"
                  style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                <select name="target_sector_id"
                        style="padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text);">
                    <?php foreach ($otherSectors as $os): ?>
                    <option value="<?= (int)$os['id'] ?>">
                        Sektor <?= (int)$os['number'] ?><?= $os['sector_name'] ? ' – '.htmlspecialchars($os['sector_name']) : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-sm">Sonde abschicken</button>
            </form>
            <?php endif; ?>
        </div>

        <!-- Sektorraumschiffe abschicken -->
        <div>
            <div style="font-weight:600; margin-bottom:0.4rem;">Sektorraumschiffe abschicken</div>
            <div style="font-size:0.78rem; color:var(--text-dim); margin-bottom:0.3rem;">
                Bei Ankunft kämpfen die Schiffe gegen die Sektorraumschiffe des Zielsektors.
                Reisezeit: <?= (int)$sectorCfg['ship_kt'] ?> KT.
            </div>
            <?php if ($shipQty < 1): ?>
            <span style="font-size:0.78rem; color:var(--text-muted);">Keine Sektorraumschiffe im Bestand.</span>
            <?php elseif (empty($otherSectors)): ?>
            <span style="font-size:0.78rem; color:var(--text-muted);">Keine Zielsektoren verfügbar.</span>
            <?php else: ?>
            <form method="POST" action="<?= url('/game/'.$slug.'/politics/send-sector-ships') ?>"
                  style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                <input type="number" name="quantity" min="1" max="<?= (int)$shipQty ?>" value="1"
                       style="width:80px; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); text-align:center;"
                       onfocus="this.select()">
                <select name="target_sector_id"
                        style="padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text);">
                    <?php foreach ($otherSectors as $os): ?>
                    <option value="<?= (int)$os['id'] ?>">
                        Sektor <?= (int)$os['number'] ?><?= $os['sector_name'] ? ' – '.htmlspecialchars($os['sector_name']) : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-sm">Abschicken</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Bauwarteschlange (Schiffe + Sonden) -->
<?php
$unitJobs = array_filter($queueRows ?? [], fn($q) => in_array($q['type'], ['ship','probe']));
?>
<?php if (!empty($unitJobs)): ?>
<div class="card" style="margin-bottom:1rem;">
    <div class="card-title">Bauwarteschlange</div>
    <div style="display:flex; flex-direction:column; gap:0.5rem;">
        <?php foreach (\DieEwigen\Core\BuildQueue::grouped($unitJobs) as $q):
            $tt  = max(1, (int)$q['ticks_total']);
            $tr  = (int)$q['ticks_remaining'];
            $pct = round(($tt - $tr) / $tt * 100);
            $label = $q['type'] === 'ship' ? 'Sektorraumschiff' : 'Sektor-Sonde';
        ?>
        <div style="display:flex; align-items:center; gap:0.6rem; font-size:0.82rem;">
            <span class="queue-type-badge" style="min-width:120px; text-align:center;"><?= $label ?></span>
            <span style="flex:1; color:var(--text-dim);">×<?= number_format((int)$q['quantity']) ?></span>
            <div class="progress-bar-wrap" style="width:90px; margin:0;">
                <div class="progress-bar-fill" style="width:<?= $pct ?>%;"></div>
            </div>
            <strong style="color:var(--gold); min-width:48px; text-align:right;"><?= $tr ?> WT</strong>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Eigene Sektorflotten unterwegs -->
<?php if (!empty($ownFleets)): ?>
<div class="card" style="margin-bottom:1rem;">
    <div class="card-title">Eigene Sektorflotten</div>
    <div style="display:flex; flex-direction:column; gap:0.5rem;">
        <?php foreach ($ownFleets as $f):
            $tt = max(1, (int)$f['ticks_total']);
            $tr = (int)$f['ticks_remaining'];
            $pct = round(($tt - $tr) / $tt * 100);
            $statusLabel = $f['status'] === 'outbound' ? '→ unterwegs' : '↩ Rückkehr';
            $statusColor = $f['status'] === 'outbound' ? 'var(--accent)' : 'var(--gold)';
        ?>
        <div style="display:flex; align-items:center; gap:0.6rem; font-size:0.82rem;">
            <span style="min-width:110px; color:<?= $statusColor ?>; font-weight:600;"><?= $statusLabel ?></span>
            <span style="flex:1; color:var(--text-dim);">
                Sektor <?= (int)$f['target_number'] ?><?= $f['target_name'] ? ' – '.htmlspecialchars($f['target_name']) : '' ?>
                · ×<?= number_format((int)$f['quantity']) ?>
            </span>
            <div class="progress-bar-wrap" style="width:90px; margin:0;">
                <div class="progress-bar-fill" style="width:<?= $pct ?>%;"></div>
            </div>
            <strong style="color:var(--gold); min-width:48px; text-align:right;"><?= $tr ?> KT</strong>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Sondenberichte (privat für BK) -->
<?php if (!empty($reports)): ?>
<div class="card" style="margin-bottom:1rem;">
    <div class="card-title">Sondenberichte</div>
    <div style="display:flex; flex-direction:column; gap:0.6rem;">
        <?php foreach ($reports as $r):
            $tres = json_decode($r['target_resources'] ?? '{}', true) ?: [];
            $tblds = json_decode($r['target_buildings'] ?? '[]', true) ?: [];
        ?>
        <div style="background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; padding:0.6rem 0.75rem;">
            <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap; margin-bottom:0.3rem;">
                <strong>Sektor <?= (int)$r['target_number'] ?><?= $r['target_name'] ? ' – '.htmlspecialchars($r['target_name']) : '' ?></strong>
                <span style="font-size:0.72rem; color:var(--text-muted);">
                    <?= date('d.m.Y H:i', strtotime($r['created_at'])) ?>
                </span>
                <?php if ($r['detected']): ?>
                <span class="badge badge-closed" style="font-size:0.65rem;">entdeckt</span>
                <?php endif; ?>
            </div>
            <div style="font-size:0.78rem; color:var(--text-dim); display:flex; gap:0.6rem; flex-wrap:wrap;">
                <span><strong>Schiffe:</strong> <?= number_format((int)$r['target_ships']) ?></span>
                <span>·</span>
                <?php foreach ($resKeys as $rk):
                    $val = (float)($tres[$rk] ?? 0); ?>
                <span style="color:<?= $resColors[$rk] ?>;">
                    <?= $resLabels[$rk] ?>: <?= number_format($val, 0, ',', '.') ?>
                </span>
                <?php endforeach; ?>
            </div>
            <?php if (!empty($tblds)): ?>
            <div style="font-size:0.74rem; color:var(--text-muted); margin-top:0.3rem;">
                Gebäude: <?= htmlspecialchars(implode(', ', array_map(fn($k) => $buildingNameByKey[$k] ?? $k, $tblds))) ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; /* reports */ ?>

<?php endif; /* tab === 'basis' */ ?>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
