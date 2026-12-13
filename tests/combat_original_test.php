<?php
/**
 * Prüft die CombatEngine gegen einen unabhängigen Nachbau des Original-Kampfskripts
 * (de_2.0, tickler/kt_systemkampf.php + kt_einheitendaten.php).
 *
 * Der Nachbau arbeitet mit den Original-Tabellen (Einheitenwerte, Block-/Kampfmatrix,
 * umatrix/smatrix), die Engine mit den Werten aus install/techtree_seed.sql. Stimmen
 * beide überein, sind Seed-Daten UND Kampfregeln originalgetreu.
 *
 * Aufruf:  php tests/combat_original_test.php [Anzahl Zufallskämpfe, Standard 400]
 * Ergebnis: Exit-Code 0 = alles gleich, 1 = Abweichungen (werden aufgelistet).
 * Toleranz: ±1 Stück – das Original rechnet die Malus-Kette schrittweise, die Engine mit der
 * kumulierten Effektivität; an exakten Ganzzahlgrenzen kann die Rundung deshalb einmal kippen.
 */
define('ROOT', dirname(__DIR__));
require ROOT . '/src/Core/Commander.php';
require ROOT . '/src/Core/CombatEngine.php';
use DieEwigen\Core\CombatEngine;

$RUNS = (int)($argv[1] ?? 400);

// ── Original-Daten ───────────────────────────────────────────────────────────
const K = ['jaeger','jagdboot','zerstoerer','kreuzer','schlachtschiff','bomber','transmitterschiff','traeger',
           'frachter','titan','jaegergarnison','raketenturm','laserturm','autokanonenturm','plasmaturm'];
const RACES = ['eternal','ishtar','ktharr','ztahara'];
// [hp, aw, bw] je Rasse und Klasse
const U = [
    [[15,4,0],[60,8,8],[280,70,0],[590,148,0],[1452,330,0],[25,8,0],[40,0,0],[1550,194,0],[90,1.75,1],[14520,3300,165],[180,46,0],[23,6,0],[15,4,0],[39,10,0],[66,17,19]],
    [[16,3,0],[55,3,12],[290,58,0],[590,118,0],[1198,278,0],[20,0,5],[40,0,0],[1460,166,0],[90,2,4],[11980,2780,208],[198,54,0],[18,5,0],[10,2.5,0],[34,10,0],[69,19,20]],
    [[14,6,0],[56,16,4],[228,93,0],[462,188,0],[1083,400,0],[16,10,0],[40,0,0],[1376,280,0],[90,1.25,1],[10830,4000,100],[180,45,0],[16,4,0],[9,2.5,0],[31,8.5,0],[63,14,18]],
    [[10,2,0],[60,5,8],[336,63,0],[600,113,0],[1598,272,0],[30,6,0],[40,0,0],[1860,174,0],[90,1.25,1],[15980,2720,136],[96,24,0],[20,5,0],[11,2.5,0],[35,8,0],[64,16,19]],
];
const UMATRIX = [[10,22,34],[12,28,43],[6,14,26],[12,29,48]];
const SMATRIX = [[8,18],[8,18],[7,14],[12,30]];
const UANZ = 500;
const Z = [0,0, 0,0, 0,0, 0,0, 0,0, 0,0, 0,0, 0,0, 0,0, 0,0, 0,0, 0,0, 0,0, 0,0, 0,0];
const BLOCK = [Z, [3,0,4,20,9,0,2,25,7,-50,14,0,13,0,1,33,5,0,12,0,11,0,10,33,6,0,0,0,8,0], Z, Z, Z,
    [14,0,13,0,12,0,11,0,9,50,3,60,4,0,7,0,2,75,1,0,0,0,10,0,5,0,6,0,8,0], Z, Z,
    [3,0,9,0,4,20,2,25,7,-50,14,0,13,0,1,33,5,0,12,0,11,0,10,33,0,0,8,0,6,0],
    [3,0,4,20,2,25,7,0,9,-50,14,50,13,0,1,33,5,0,12,0,11,0,10,33,6,0,0,0,8,0],
    Z, Z, Z, Z, [9,0,4,0,3,0,7,50,2,0,1,50,5,0,0,0,8,0,6,0,0,0,0,0,0,0,0,0,0,0]];
const KAMPF = [
    [0,0,5,0,10,20,3,0,9,0,4,25,7,0,2,50,1,0,11,0,12,0,13,0,14,0,8,0,6,0],
    [0,0,9,0,10,0,5,20,11,0,1,25,13,0,2,50,3,0,4,0,7,0,12,0,14,0,8,0,6,0],
    [1,0,5,0,7,20,2,0,9,0,4,25,14,0,0,50,10,0,3,0,11,0,12,0,13,0,8,0,6,0],
    [2,0,3,0,11,20,4,0,9,0,7,25,12,0,1,50,0,0,10,0,5,0,13,0,14,0,8,0,6,0],
    [3,0,4,0,9,0,2,20,13,0,14,25,7,0,12,50,11,0,0,0,10,0,1,0,5,0,8,0,6,0],
    [14,0,13,0,9,0,12,20,11,0,4,25,3,0,7,50,0,0,10,0,5,0,1,0,2,0,8,0,6,0],
    [0,0,1,0,2,20,3,0,4,25,5,0,9,0,7,50,10,0,11,0,12,0,13,0,14,0,8,0,6,0],
    [0,0,10,0,5,20,12,0,11,25,1,0,9,0,2,50,3,0,4,0,7,0,13,0,14,0,8,0,6,0],
    [2,0,3,0,11,20,4,0,7,25,12,0,9,0,1,50,0,0,10,0,5,0,13,0,14,0,8,0,6,0],
    [2,0,3,5,11,20,4,0,5,44,7,0,12,0,1,0,0,0,10,0,13,0,14,0,8,0,9,0,6,0],
    [0,0,5,20,9,0,7,0,4,50,3,0,1,0,2,0,8,0,6,0,0,0,0,0,0,0,0,0,0,0],
    [1,0,0,20,9,0,5,0,2,0,3,0,4,0,7,0,8,0,6,0,0,0,0,0,0,0,0,0,0,0],
    [5,0,1,20,9,0,0,0,2,50,3,0,4,0,7,0,8,0,6,0,0,0,0,0,0,0,0,0,0,0],
    [2,0,3,0,4,20,9,0,7,50,1,0,5,0,0,0,8,0,6,0,0,0,0,0,0,0,0,0,0,0],
    [3,0,2,10,4,0,9,0,1,50,5,0,0,0,7,0,8,0,6,0,0,0,0,0,0,0,0,0,0,0],
];

function fleetLevelBonus(int $exp): float {
    for ($i = 0; $i < 24; $i++) { $c = $i === 0 ? 0 : $i * ($i - 1) * 30000 + 30000; if ($exp < $c) break; }
    return ((24 - (24 - $i + 1)) * 0.4) / 100;   // Original: getfleetlevel = 24 − i + 1
}
function wg1($j, $k, $s, $t, $r) {
    if ($j <= UANZ) return 1.0;
    $n = min(0.9, ($k * UMATRIX[$r][0] + $t * UMATRIX[$r][2]) / ($j - UANZ));
    $w = max(0.5, min(1, $n + ($s * UMATRIX[$r][1]) / ($j - UANZ)));
    return $w != 1 ? (UANZ + ($j - UANZ) * $w) / $j : 1.0;
}
function wg2($j, $k, $s, $r, $typ) {
    if ($j >= SMATRIX[$r][0] * $k) { $mk = 1; $j -= SMATRIX[$r][0] * $k; } else { $mk = max(0.2, $j / (SMATRIX[$r][0] * $k)); $j = 0; }
    $ms = $j >= SMATRIX[$r][1] * $s ? 1 : max(0.2, $j / (SMATRIX[$r][1] * $s));
    return $typ == 1 ? $mk : $ms;
}

/** Original-Algorithmus. Gruppen: [{race, fleet}], Türme gehören der ersten Verteidiger-Gruppe. */
function original(array $att, array $def, array $towers, bool $ps, bool $psextOn): array {
    $n = count(K);
    $side = function (array $groups) use ($n) {
        $hp = $aw = $bw = array_fill(0, $n, 0.0);
        foreach ($groups as $g) {
            $r = array_search($g['race'], RACES); $f = $g['fleet']; $bonus = 1 + fleetLevelBonus(0);
            for ($i = 0; $i < 10; $i++) {
                $q = $f[K[$i]] ?? 0; $w = 1;
                if ($i == 1) $w = wg1($q, $f['kreuzer'] ?? 0, $f['schlachtschiff'] ?? 0, $f['traeger'] ?? 0, $r);
                if ($i == 3) $w = wg2($f['jaeger'] ?? 0, $f['kreuzer'] ?? 0, $f['schlachtschiff'] ?? 0, $r, 1);
                if ($i == 4) $w = wg2($f['jaeger'] ?? 0, $f['kreuzer'] ?? 0, $f['schlachtschiff'] ?? 0, $r, 2);
                $hp[$i] += $q * U[$r][$i][0]; $aw[$i] += $q * $w * U[$r][$i][1] * $bonus; $bw[$i] += $q * $w * U[$r][$i][2] * $bonus;
            }
        }
        return [$hp, $aw, $bw];
    };
    [$ahp, $aaw, $abw] = $side($att);
    [$dhp, $daw, $dbw] = $side($def);
    $tr = array_search($def[0]['race'] ?? 'eternal', RACES); $tb = 1 + fleetLevelBonus(0);
    for ($i = 10; $i < $n; $i++) {
        $q = $towers[K[$i]] ?? 0;
        $dhp[$i] = $q * U[$tr][$i][0]; $daw[$i] = $q * U[$tr][$i][1] * $tb; $dbw[$i] = $q * U[$tr][$i][2] * $tb;
    }
    $psext = $psextOn ? 0.05 : 0;
    $aawR = $aaw; $dawR = $daw;
    for ($i = 0; $i < $n; $i++) {
        $bw = $abw[$i];
        if ($bw > 0) for ($j = 0; $j < $n; $j++) {
            $bw -= $bw / 100 * BLOCK[$i][$j * 2 + 1]; $z = BLOCK[$i][$j * 2];
            if (($bw - $bw * $psext) >= $dawR[$z]) { $bw -= $dawR[$z]; $dawR[$z] = 0; }
            else { $dawR[$z] -= ($bw - $bw * $psext); break; }
        }
        $bw = $dbw[$i];
        if ($bw > 0) for ($j = 0; $j < $n; $j++) {
            $bw -= $bw / 100 * BLOCK[$i][$j * 2 + 1]; $z = BLOCK[$i][$j * 2];
            if ($bw >= $aawR[$z]) { $bw -= $aawR[$z]; $aawR[$z] = 0; } else { $aawR[$z] -= $bw; break; }
        }
    }
    $aawE = $aawR; $dawE = $dawR;   // Angriffswert nach der EMP-Phase (für „Geblockt“)
    $ahpR = $ahp; $dhpR = $dhp;
    for ($i = 0; $i < $n; $i++) {
        if ($aawR[$i] > 0) for ($j = 0; $j < $n; $j++) {
            $aawR[$i] -= $aawR[$i] / 100 * KAMPF[$i][$j * 2 + 1]; $z = KAMPF[$i][$j * 2];
            if ($aawR[$i] >= $dhpR[$z]) { $aawR[$i] -= $dhpR[$z]; $dhpR[$z] = 0; } else { $dhpR[$z] -= $aawR[$i]; $aawR[$i] = 0; break; }
        }
        if ($dawR[$i] > 0) for ($j = 0; $j < $n; $j++) {
            $dawR[$i] -= $dawR[$i] / 100 * KAMPF[$i][$j * 2 + 1]; $z = KAMPF[$i][$j * 2];
            if ($dawR[$i] >= $ahpR[$z]) { $dawR[$i] -= $ahpR[$z]; $ahpR[$z] = 0; } else { $ahpR[$z] -= $dawR[$i]; $dawR[$i] = 0; break; }
        }
    }
    // Verluste/Blockade je Gruppe (eine Gruppe je Rasse → identisch zur Original-Rassenaufteilung)
    $per = function (array $groups, $hpG, $hpR, $awG, $awR) {
        $out = [];
        foreach ($groups as $gi => $g) {
            foreach ($g['fleet'] as $k => $q) {
                $i = array_search($k, K);
                $out[$gi]['loss'][$k] = $hpG[$i] > 0 ? (int)floor($q * ($hpG[$i] - $hpR[$i]) / $hpG[$i] + 1e-9) : 0;
                $out[$gi]['blk'][$k]  = $awG[$i] > 0 ? (int)floor($q * ($awG[$i] - $awR[$i]) / $awG[$i] + 1e-9) : 0;
            }
        }
        return $out;
    };
    $tl = [];
    for ($i = 10; $i < $n; $i++) {
        $q = $towers[K[$i]] ?? 0; if (!$q) continue;
        $l = (int)floor(($dhp[$i] - $dhpR[$i]) / U[$tr][$i][0] + 1e-9);
        if ($ps) $l = (int)floor($l - $l / 100 * 10);
        $tl[K[$i]] = $l;
    }
    $va = max(1e-6, array_sum($ahp) - array_sum($ahpR)); $vd = max(1e-6, array_sum($dhp) - array_sum($dhpR));
    return ['att' => $per($att, $ahp, $ahpR, $aaw, $aawE), 'def' => $per($def, $dhp, $dhpR, $daw, $dawE),
            'towers' => $tl, 'winner' => (array_sum($ahp) / $va) >= (array_sum($dhp) / $vd) ? 'attacker_wins' : 'defender_wins'];
}

// ── Seed laden (Engine-Techtree) ─────────────────────────────────────────────
function seedTechtree(string $file): array {
    $tt = [];
    foreach (explode("\n", file_get_contents($file)) as $line) {
        if (!preg_match("/^\((?:\d+, )?'(ships|defenses)'/", $line)) continue;
        $vals = []; $i = 1; $n = strlen($line);
        while ($i < $n) {
            while ($i < $n && ($line[$i] === ' ' || $line[$i] === ',')) $i++;
            if ($i >= $n || $line[$i] === ')') break;
            if ($line[$i] === "'") { $i++; $v = '';
                while ($i < $n) { if ($line[$i] === '\\') { $v .= $line[$i + 1]; $i += 2; continue; } if ($line[$i] === "'") { $i++; break; } $v .= $line[$i++]; }
                $vals[] = $v;
            } else { $j = $i; while ($j < $n && $line[$j] !== ',' && $line[$j] !== ')') $j++; $vals[] = trim(substr($line, $i, $j - $i)); $i = $j; }
        }
        // Zeilen mit id: stats = 13, race_stats = 18; ohne id (neue Schiffe): stats = 12, race_stats = 15
        $withId = is_numeric($vals[0]);
        $key   = $withId ? $vals[2] : $vals[1];
        $stats = $withId ? $vals[13] : $vals[12];
        $rs    = $withId ? $vals[18] : $vals[15];
        $tt[$key] = ['stats' => json_decode($stats, true) ?: [], 'race_stats' => json_decode($rs, true) ?: []];
    }
    return $tt;
}
$tt = seedTechtree(ROOT . '/install/techtree_seed.sql');

// ── Vergleich ────────────────────────────────────────────────────────────────
function runEngine(array $att, array $def, array $towers, bool $ps, bool $psext, array $tt): array {
    $b = [];
    if ($ps)    $b[] = ['building_type' => 'planetarer_schild', 'level' => 1];
    if ($psext) $b[] = ['building_type' => 'planetare_schilderweiterung', 'level' => 1];
    return CombatEngine::resolve(
        array_map(fn($g) => ['fleet' => $g['fleet'], 'player' => ['id' => 1, 'race' => $g['race']], 'commander_att' => 0], $att),
        ['fleet' => [], 'towers' => $towers, 'player' => ['id' => 2, 'race' => $def[0]['race'] ?? 'eternal'],
         'commander_def' => 0, 'buildings' => $b,
         'groups' => array_map(fn($g) => ['race' => $g['race'], 'fleet' => $g['fleet'], 'commander_def' => 0], $def)],
        ['wg_uanz' => 500, 'defense_bonus' => 0, 'planetary_shield_pct' => 10, 'planetary_shield_ext_pct' => 5], $tt
    );
}

function compare(array $att, array $def, array $towers, bool $ps, bool $psext, array $tt, string $label): array {
    $o = original($att, $def, $towers, $ps, $psext);
    $e = runEngine($att, $def, $towers, $ps, $psext, $tt);
    $err = [];
    if ($o['winner'] !== $e['outcome']) $err[] = "Sieger: Original {$o['winner']}, Engine {$e['outcome']}";
    foreach (['att' => 'per_attacker', 'def' => 'per_defender'] as $s => $ek) {
        foreach ($o[$s] as $gi => $g) {
            foreach (['loss' => 'losses', 'blk' => 'blocked'] as $of => $ef) {
                foreach ($g[$of] as $k => $v) {
                    $d = abs((int)($e[$ek][$gi][$ef][$k] ?? 0) - $v);
                    if ($d > 1) $err[] = "$s#$gi $ef $k: Original $v, Engine " . ($e[$ek][$gi][$ef][$k] ?? 0);
                    elseif ($d === 1) $GLOBALS['offByOne']++;   // Fließkomma an der Ganzzahlgrenze
                }
            }
        }
    }
    foreach ($o['towers'] as $k => $v) if (abs((int)($e['defender']['tower_losses'][$k] ?? 0) - $v) > 1) $err[] = "Turmverlust $k: Original $v, Engine " . ($e['defender']['tower_losses'][$k] ?? 0);
    return $err ? ["[$label]\n  " . implode("\n  ", array_slice($err, 0, 8))] : [];
}

$fails = [];
$offByOne = 0;
// Fester Fall: Kampfbericht sane (Ishtar) → StellarEagle800 (Z'tah-ara)
$fails = array_merge($fails, compare(
    [['race' => 'ishtar', 'fleet' => ['jaeger' => 10000, 'jagdboot' => 7500, 'zerstoerer' => 1500, 'kreuzer' => 1000, 'transmitterschiff' => 247]]],
    [['race' => 'ztahara', 'fleet' => ['jaeger' => 12183, 'jagdboot' => 1590, 'zerstoerer' => 706, 'kreuzer' => 338, 'schlachtschiff' => 72, 'transmitterschiff' => 14]]],
    [], false, false, $tt, 'sane vs StellarEagle800'));

mt_srand(20261205);
$ships = array_slice(K, 0, 10);
$towersK = array_slice(K, 10);
$randFleet = function () use ($ships) {
    $f = [];
    foreach ($ships as $k) {
        if (mt_rand(0, 100) < 35) continue;
        $max = match ($k) { 'jaeger' => 20000, 'jagdboot' => 9000, 'bomber' => 6000, 'titan' => 15, 'zerstoerer', 'transmitterschiff', 'frachter' => 2000, default => 1200 };
        $f[$k] = mt_rand(1, $max);
    }
    return $f ?: ['jaeger' => 100];
};
for ($run = 0; $run < $RUNS; $run++) {
    $races = RACES; shuffle($races);
    $att = [['race' => $races[0], 'fleet' => $randFleet()]];
    if (mt_rand(0, 2) === 0) $att[] = ['race' => $races[1], 'fleet' => $randFleet()];
    $def = mt_rand(0, 6) === 0 ? [] : [['race' => $races[2], 'fleet' => $randFleet()]];
    if ($def && mt_rand(0, 2) === 0) $def[] = ['race' => $races[3], 'fleet' => $randFleet()];
    $towers = [];
    if (mt_rand(0, 1)) foreach ($towersK as $k) if (mt_rand(0, 1)) $towers[$k] = mt_rand(1, 3000);
    if (!$def) $def = [['race' => $races[2], 'fleet' => []]];
    $fails = array_merge($fails, compare($att, $def, $towers, (bool)mt_rand(0, 1), (bool)mt_rand(0, 1), $tt, "Zufallskampf $run"));
}

if ($fails) {
    echo count($fails) . " von " . ($RUNS + 1) . " Kämpfen weichen ab:\n" . implode("\n", array_slice($fails, 0, 15)) . "\n";
    exit(1);
}
echo "OK – " . ($RUNS + 1) . " Kämpfe wie im Original (Verluste, Blockade, Turmverluste, Sieger)"
   . ($offByOne ? "; $offByOne Werte um 1 Stück verschieden (Fließkomma-Rundung an der Ganzzahlgrenze)" : '') . ".\n";
