<?php
/**
 * NPC-Tick – läuft nach dem WT (vom Master-Cron pro Server mit dessen Slug aufgerufen)
 *
 * Jeder NPC hat ein Profil (src/Core/NpcProfile.php): Archetyp, Tagesrhythmus,
 * Effizienz. Gehandelt wird nur, wenn der NPC seit dem letzten WT online war.
 * Dann baut er in der Reihenfolge seines Archetyps, stellt Schiffe nach seiner
 * Doktrin zusammen und verteilt sie auf die Flottenslots.
 */
define('ROOT', dirname(__DIR__));
// Autoloader (PSR-4 wie cron.php): dieses Skript läuft als eigener Prozess
spl_autoload_register(function (string $class): void {
    if (!str_starts_with($class, 'DieEwigen\\')) return;
    $file = ROOT . '/src/' . str_replace('\\', '/', substr($class, strlen('DieEwigen\\'))) . '.php';
    if (is_file($file)) require_once $file;
});
require ROOT . '/src/Core/Database.php';
require ROOT . '/src/Core/NpcProfile.php';

$portalCfg = require ROOT . '/config/portal.php';
date_default_timezone_set($portalCfg['app']['timezone'] ?? 'Europe/Berlin');

use DieEwigen\Core\Database;
use DieEwigen\Core\NpcProfile;

$onlySlug = $argv[1] ?? null;   // cron.php übergibt den Slug, damit jeder Server nur einmal tickt

$portalDb = Database::portal();
$servers  = $portalDb->fetchAll("SELECT * FROM servers WHERE status IN ('active','relocation') AND ticks_enabled = 1");

foreach ($servers as $server) {
    if ($onlySlug !== null && $server['slug'] !== $onlySlug) continue;
    \DieEwigen\Core\UnitTemplates::useServer((int)$server['id']);   // Schiffs-/Turmwerte der Server-Vorlage
    $cfg = loadServerCfg($portalDb, $server['id']);
    if (empty($cfg['npc_enabled']) || $cfg['npc_enabled'] != '1') continue;

    try {
        $db = Database::server($server['slug']);
        runNpcTick($db, $server, $cfg, $portalDb);
    } catch (\Throwable $e) {
        echo "[NPC] FEHLER {$server['slug']}: " . $e->getMessage() . "\n";
    }
}

// =============================================================================
function loadServerCfg(Database $portalDb, int $serverId): array
{
    $defaults = require ROOT . '/config/server_defaults.php';
    $rows = $portalDb->fetchAll(
        "SELECT config_key, config_value FROM server_config WHERE server_id=?", [$serverId]
    );
    foreach ($rows as $r) $defaults[$r['config_key']] = $r['config_value'];
    return $defaults;
}

// =============================================================================
// Techtree-Hilfen
function npcReqsMet(array $item, array $buildings, array $researched): bool
{
    foreach (json_decode($item['requires'] ?? '[]', true) ?: [] as $req) {
        if ($req['type'] === 'building' && !isset($buildings[$req['key']])) return false;
        if ($req['type'] === 'research' && !isset($researched[$req['key']])) return false;
    }
    return true;
}

function npcUnitCost(array $item, string $race): array
{
    $base      = json_decode($item['base_cost']  ?? '{}', true) ?: [];
    $raceCosts = json_decode($item['race_costs'] ?? '{}', true) ?: [];
    return !empty($raceCosts[$race]) ? array_merge($base, $raceCosts[$race]) : $base;
}

/** Ressourcenwert einer Kostenliste (knappe Ressourcen zählen mehr). */
function npcCostValue(array $cost): float
{
    $w = ['multiplex' => 1.0, 'dyharra' => 1.5, 'iradium' => 3.0, 'eternium' => 4.0, 'tronic' => 2000.0];
    $v = 0.0;
    foreach ($cost as $k => $amount) $v += (float)$amount * ($w[$k] ?? 1.0);
    return $v;
}

/** Schiffswerte inkl. rassenspezifischer Überschreibungen (wie MilitaryController). */
function npcShipStats(array $item, string $race): array
{
    $s  = json_decode($item['stats']      ?? '{}', true) ?: [];
    $rs = json_decode($item['race_stats'] ?? '{}', true) ?: [];
    if (!empty($rs[$race]) && is_array($rs[$race])) {
        foreach (['hp','attack','emp','speed','capacity','capacity_needed','support_carries','support_needs'] as $f) {
            if (isset($rs[$race][$f])) $s[$f] = $rs[$race][$f];
        }
    }
    return $s;
}

/**
 * Wie gut ist dieses Schiff für diese Rasse im Vergleich zu den anderen Rassen?
 * Kampfkraft pro Ressourcenwert, relativ zum Rassen-Durchschnitt, [0.75, 1.35].
 */
function npcRaceFactor(array $item, string $race): float
{
    $ratios = [];
    foreach (['eternal', 'ishtar', 'ktharr', 'ztahara'] as $r) {
        $s     = npcShipStats($item, $r);
        $power = sqrt(max(1.0, (float)($s['attack'] ?? 0) + 0.5 * (float)($s['emp'] ?? $s['defense'] ?? 0)) * max(1.0, (float)($s['hp'] ?? 1)));
        $value = npcCostValue(npcUnitCost($item, $r));
        if ($value > 0) $ratios[$r] = $power / $value;
    }
    if (!isset($ratios[$race]) || !$ratios) return 1.0;
    $avg = array_sum($ratios) / count($ratios);
    return $avg > 0 ? max(0.75, min(1.35, $ratios[$race] / $avg)) : 1.0;
}

function npcBuildTicks(array $item, string $race, float $speedFactor, int $fallback = 0): int
{
    $raceTicks = json_decode($item['race_ticks'] ?? '{}', true) ?: [];
    $base      = (int)($raceTicks[$race] ?? $item['build_ticks'] ?? $fallback);
    return $base <= 0 ? 0 : max(1, (int)ceil($base / $speedFactor));
}

function npcPay(Database $db, int $pid, array $cost): void
{
    if (!$cost) return;
    $sets = implode(', ', array_map(fn($r) => "`{$r}` = `{$r}` - ?", array_keys($cost)));
    $db->execute("UPDATE resources SET {$sets} WHERE player_id=?", [...array_values($cost), $pid]);
}

function npcEnqueue(Database $db, int $pid, string $type, string $key, int $qty, int $ticks, ?int $level = 1): void
{
    $db->insert('build_queue', [
        'player_id' => $pid, 'type' => $type, 'item_type' => $key,
        'level_target' => $level, 'quantity' => $qty,
        'ticks_total' => $ticks, 'ticks_remaining' => $ticks,
        'started_at' => date('Y-m-d H:i:s'),
        'finishes_at' => date('Y-m-d H:i:s', strtotime("+{$ticks} hours")),
    ]);
}

// =============================================================================
// Versucht ein Gebäude oder eine Forschung aus dem Techtree zu bauen.
// Gibt true zurück wenn ein Bauauftrag erstellt wurde.
function npcQueueItem(
    Database $db, int $pid, string $race, array $res, array $buildings, array $researched,
    array $item, float $speedFactor
): bool {
    $key = $item['key'];
    $cat = $item['category'];

    if ($cat === 'buildings' && isset($buildings[$key])) return false;
    if ($cat === 'research'  && isset($researched[$key])) return false;
    if (!npcReqsMet($item, $buildings, $researched)) return false;

    $costs = npcUnitCost($item, $race);
    foreach ($costs as $resKey => $amount) {
        if ((float)($res[$resKey] ?? 0) < (float)$amount) return false;
    }
    npcPay($db, $pid, $costs);

    $ticks = npcBuildTicks($item, $race, $speedFactor, 4);
    $type  = $cat === 'buildings' ? 'building' : 'research';
    npcEnqueue($db, $pid, $type, $key, 1, $ticks);
    echo "[NPC] #{$pid}: {$key} ({$type}) in Queue ({$ticks} WT)\n";
    return true;
}

// =============================================================================
// Schiffsbau nach Doktrin des Archetyps.
//
// Die Doktrin gibt Anteile am Flottenwert vor (nicht an der Stückzahl), gewichtet
// mit der Stärke des Schiffs für die eigene Rasse. Gebaut wird das Schiff mit dem
// größten Rückstand auf seinen Anteil. Jäger (capacity_needed > 0) werden nur so
// weit gebaut, wie Kreuzer/Schlachtschiffe/Träger sie tragen können – ungetragene
// Jäger fliegen mit Geschwindigkeit 9 und machen die ganze Flotte unbrauchbar langsam.
function npcBuildShip(
    Database $db, int $pid, string $race, array $res, array $buildings, array $researched,
    array $shipItems, array $profile, float $speedFactor, int $transmitterCap = PHP_INT_MAX,
    float $spendFactor = 1.0
): bool {
    if (!isset($buildings['raumwerft'])) return false;

    $arch     = NpcProfile::archetype($profile);
    $doctrine = NpcProfile::DOCTRINES[$arch['doctrine']] ?? NpcProfile::DOCTRINES['balanced'];
    $eff      = (int)$profile['efficiency'] / 100;

    // Baubare Schiffe
    $avail = [];
    foreach ($shipItems as $key => $item) {
        if (!npcReqsMet($item, $buildings, $researched)) continue;
        $unit = npcUnitCost($item, $race);
        if (!$unit || npcBuildTicks($item, $race, $speedFactor) <= 0) continue;
        $avail[$key] = ['item' => $item, 'unit' => $unit, 'value' => npcCostValue($unit), 'stats' => npcShipStats($item, $race)];
    }
    if (!$avail) return false;

    // Zielanteile: Doktrin × Rassenfaktor, nur baubare Schiffe
    $shares = [];
    foreach ($doctrine as $key => $share) {
        if (isset($avail[$key])) $shares[$key] = $share * npcRaceFactor($avail[$key]['item'], $race);
    }
    if (!$shares) {
        // Noch keine Doktrin-Schiffe erforscht → günstige Kampfschiffe als Übergang
        foreach ($avail as $key => $a) {
            if ((float)($a['stats']['attack'] ?? 0) > 0) $shares[$key] = 1 / max(1.0, $a['value']);
        }
    }
    // Bestand inkl. Bauaufträgen
    $count = [];
    foreach ($db->fetchAll("SELECT ship_type, quantity FROM ships WHERE player_id=?", [$pid]) as $r) {
        $count[$r['ship_type']] = (int)$r['quantity'];
    }
    foreach ($db->fetchAll(
        "SELECT item_type, SUM(quantity) qty FROM build_queue WHERE player_id=? AND type='ship' GROUP BY item_type", [$pid]
    ) as $r) {
        $count[$r['item_type']] = ($count[$r['item_type']] ?? 0) + (int)$r['qty'];
    }

    // Transmitter nur so viele, wie ein Raubzug überhaupt verbrauchen kann (Obergrenze
    // aus runNpcTick); darüber hinaus fließt ihr Anteil in die Kampfschiffe
    if (($count['transmitterschiff'] ?? 0) >= $transmitterCap) unset($shares['transmitterschiff']);

    if (!$shares) return false;
    $sum = array_sum($shares);
    foreach ($shares as $k => $v) $shares[$k] = $v / $sum;

    $totalValue = 0.0; $carrierCap = 0; $carriedLoad = 0;
    foreach ($count as $key => $n) {
        $a = $avail[$key] ?? null;
        $stats = $a['stats'] ?? (isset($shipItems[$key]) ? npcShipStats($shipItems[$key], $race) : []);
        $totalValue  += $n * ($a['value'] ?? (isset($shipItems[$key]) ? npcCostValue(npcUnitCost($shipItems[$key], $race)) : 0));
        $carrierCap  += $n * (int)($stats['capacity'] ?? 0);
        $carriedLoad += $n * (int)($stats['capacity_needed'] ?? 0);
    }

    // Rückstand je Typ: Sollanteil − Istanteil
    $deficit = [];
    foreach ($shares as $key => $share) {
        $cur = $totalValue > 0 ? ($count[$key] ?? 0) * $avail[$key]['value'] / $totalValue : 0.0;
        $deficit[$key] = $share - $cur;
    }
    arsort($deficit);

    // Anteil der Ressourcen, den der NPC pro Auftrag einsetzt (Effizienz)
    $spend = min(0.9, (0.15 + 0.3 * $eff) * $spendFactor);   // × Schwierigkeit

    foreach (array_keys($deficit) as $key) {
        $a = $avail[$key];
        $afford = PHP_INT_MAX;
        foreach ($a['unit'] as $rk => $c) {
            if ($c > 0) $afford = min($afford, (int)floor((float)($res[$rk] ?? 0) / $c));
        }
        if ($afford < 1 || $afford === PHP_INT_MAX) continue;

        $qty = max(1, (int)floor($afford * $spend));
        if ($key === 'transmitterschiff') {
            $qty = min($qty, $transmitterCap - ($count[$key] ?? 0));
            if ($qty < 1) continue;
        }
        $needs = (int)($a['stats']['capacity_needed'] ?? 0);
        if ($needs > 0) {
            $free = intdiv(max(0, $carrierCap - $carriedLoad), $needs);
            if ($free < 1) continue;          // erst Träger bauen
            $qty = min($qty, $free);
        }

        $cost = array_map(fn($c) => (int)ceil($c * $qty), $a['unit']);
        npcPay($db, $pid, $cost);
        $ticks = npcBuildTicks($a['item'], $race, $speedFactor);
        npcEnqueue($db, $pid, 'ship', $key, $qty, $ticks);
        echo "[NPC] #{$pid}: {$qty}x {$key} (Doktrin {$arch['doctrine']}, Soll "
            . round($shares[$key] * 100) . "%)\n";
        return true;
    }
    return false;
}

// =============================================================================
// Verteilt die Schiffe im Heimatsystem auf die Flottenslots:
// Slot 1 = Angriff, Slot 2 = Verteidigung, Slot 0 = Heimatflotte, Slot 3 = Reserve (leer).
// Jäger kommen nur in Slots, deren Träger sie aufnehmen können. Slots, die
// unterwegs sind, bleiben unangetastet.
function npcAssignFleets(Database $db, int $pid, string $race, array $profile, array $shipItems,
                         ?array $fleetRows = null, ?array $shipRows = null): void
{
    $fleets = [];
    $fleetRows ??= $db->fetchAll("SELECT slot_number, status, ships_json FROM fleets WHERE player_id=?", [$pid]);
    foreach ($fleetRows as $f) {
        $fleets[(int)$f['slot_number']] = $f;
    }
    for ($slot = 0; $slot <= 3; $slot++) {
        if (!isset($fleets[$slot])) {
            $db->insert('fleets', ['player_id' => $pid, 'slot_number' => $slot, 'ships_json' => '{}', 'status' => 'home']);
            $fleets[$slot] = ['slot_number' => $slot, 'status' => 'home', 'ships_json' => '{}'];
        }
    }

    $total = [];
    $shipRows ??= $db->fetchAll("SELECT ship_type, quantity FROM ships WHERE player_id=?", [$pid]);
    foreach ($shipRows as $r) {
        $total[$r['ship_type']] = (int)$r['quantity'];
    }
    $homeSlots = [];
    foreach ($fleets as $slot => $f) {
        if ($f['status'] !== 'home') {
            foreach (json_decode($f['ships_json'] ?? '{}', true) ?: [] as $k => $q) {
                $total[$k] = ($total[$k] ?? 0) - (int)$q;
            }
        } else {
            $homeSlots[$slot] = true;
        }
    }
    if (!isset($homeSlots[0])) return;   // sollte nie passieren (Slot 0 fliegt nicht)

    $split = NpcProfile::archetype($profile)['fleet_split'];
    $share = [
        1 => isset($homeSlots[1]) ? (float)($split[1] ?? 0) : 0.0,
        2 => isset($homeSlots[2]) ? (float)($split[2] ?? 0) : 0.0,
    ];

    $new   = [0 => [], 1 => [], 2 => [], 3 => []];
    $cap   = [0 => 0, 1 => 0, 2 => 0];
    $stats = [];
    foreach ($total as $k => $n) {
        $stats[$k] = isset($shipItems[$k]) ? npcShipStats($shipItems[$k], $race) : [];
    }

    // 1) Schiffe ohne Trägerbedarf anteilig verteilen
    foreach ($total as $k => $n) {
        if ($n <= 0 || (int)($stats[$k]['capacity_needed'] ?? 0) > 0) continue;
        $s1 = (int)floor($n * $share[1]);
        $s2 = (int)floor($n * $share[2]);
        $parts = [0 => $n - $s1 - $s2, 1 => $s1, 2 => $s2];
        foreach ($parts as $slot => $q) {
            if ($q <= 0) continue;
            $new[$slot][$k] = $q;
            $cap[$slot] += $q * (int)($stats[$k]['capacity'] ?? 0);
        }
    }
    // 2) Jäger & Co. auf die Trägerkapazität der Angriffs- und Verteidigungsflotte, Rest daheim
    foreach ($total as $k => $n) {
        $needs = (int)($stats[$k]['capacity_needed'] ?? 0);
        if ($n <= 0 || $needs === 0) continue;
        foreach ([1, 2] as $slot) {
            $q = min($n, intdiv($cap[$slot], $needs));
            if ($q > 0) {
                $new[$slot][$k] = $q;
                $cap[$slot] -= $q * $needs;
                $n -= $q;
            }
        }
        if ($n > 0) $new[0][$k] = $n;
    }

    foreach (array_keys($homeSlots) as $slot) {
        $json = json_encode((object)$new[$slot]);
        if ($json !== ($fleets[$slot]['ships_json'] ?? '')) {
            $db->execute("UPDATE fleets SET ships_json=? WHERE player_id=? AND slot_number=?", [$json, $pid, $slot]);
        }
    }
}

// =============================================================================
// Baut Verteidigungsanlagen. Erfordert verteidigungszentrum.
// Gibt true zurück wenn ein Bauauftrag erstellt wurde.
function npcBuildDefense(
    Database $db, int $pid, string $race, array $cfg, array $res,
    array $buildings, array $researched, Database $portalDb
): bool {
    if (!isset($buildings['verteidigungszentrum'])) return false;

    // Reihenfolge: günstigste/nützlichste zuerst
    // Mindestbestände – wenn erfüllt, Wartungsmodus (weiterrotieren)
    $defTargets = [
        'laserturm'       => (int)($cfg['npc_def_target_laser']     ?? 30),
        'raketenturm'     => (int)($cfg['npc_def_target_rakete']     ?? 20),
        'autokanonenturm' => (int)($cfg['npc_def_target_autokanone'] ?? 15),
        'plasmaturm'      => (int)($cfg['npc_def_target_plasma']     ?? 10),
        'jaegergarnison'  => (int)($cfg['npc_def_target_garnison']   ?? 5),
    ];

    $defItems = \DieEwigen\Core\UnitTemplates::overlay($portalDb->fetchAll(
        "SELECT `key`, base_cost, race_costs, build_ticks, race_ticks, requires
         FROM techtree_items WHERE category='defenses' AND active=1 ORDER BY sort_order ASC"
    ));
    $defByKey = array_column($defItems, null, 'key');

    $currentDef = [];
    foreach ($db->fetchAll("SELECT defense_type, quantity FROM defenses WHERE player_id=?", [$pid]) as $dr) {
        $currentDef[$dr['defense_type']] = (int)$dr['quantity'];
    }
    // In-Bau Verteidigung mitzählen, sonst spammt der NPC bei parallelen Orders denselben Turm.
    foreach ($db->fetchAll(
        "SELECT item_type, SUM(quantity) qty FROM build_queue
         WHERE player_id=? AND type='defense' GROUP BY item_type", [$pid]
    ) as $qr) {
        $currentDef[$qr['item_type']] = ($currentDef[$qr['item_type']] ?? 0) + (int)$qr['qty'];
    }

    $batch       = max(1, (int)($cfg['npc_def_batch'] ?? 5));
    $speedFactor = max(0.1, (float)($cfg['speed_factor'] ?? 1.0));

    $tryBuildDef = function(string $defKey, int $qty) use (
        $db, $pid, $race, $res, $buildings, $researched, $defByKey, $speedFactor
    ): bool {
        $item = $defByKey[$defKey] ?? null;
        if (!$item || $qty <= 0) return false;
        if (!npcReqsMet($item, $buildings, $researched)) return false;

        $totalCost = array_map(fn($c) => (int)ceil($c * $qty), npcUnitCost($item, $race));
        foreach ($totalCost as $resKey => $amount) {
            if ((float)($res[$resKey] ?? 0) < $amount) return false;
        }
        npcPay($db, $pid, $totalCost);
        npcEnqueue($db, $pid, 'defense', $defKey, $qty, npcBuildTicks($item, $race, $speedFactor, 20), null);
        return true;
    };

    // Phase 1: Mindestbestand aufbauen
    foreach ($defTargets as $defKey => $target) {
        $current = $currentDef[$defKey] ?? 0;
        if ($current >= $target) continue;
        $qty = min($batch, $target - $current);
        if ($tryBuildDef($defKey, $qty)) {
            echo "[NPC] #{$pid}: {$qty}x {$defKey} aufbauen ({$current}/{$target})\n";
            return true;
        }
    }

    // Phase 2a (Schwierigkeit „Schwer“): einen festen Anteil der Vorräte verbauen, zuerst den Turm
    // mit dem größten Rückstand zum Mischungsverhältnis der Mindestbestände
    $towerPct = \DieEwigen\Core\NpcProfile::difficulty($cfg)['tower_pct'];
    if ($towerPct > 0) {
        $fill = [];
        foreach ($defTargets as $defKey => $target) {
            if ($target > 0) $fill[$defKey] = ($currentDef[$defKey] ?? 0) / $target;
        }
        asort($fill);
        foreach (array_keys($fill) as $defKey) {
            $afford = null;
            foreach (isset($defByKey[$defKey]) ? npcUnitCost($defByKey[$defKey], $race) : [] as $resKey => $c) {
                if ($c <= 0) continue;
                $n = (int)floor((float)($res[$resKey] ?? 0) / $c);
                $afford = $afford === null ? $n : min($afford, $n);
            }
            $qty = (int)floor(($afford ?? 0) * $towerPct);
            if ($qty > $batch && $tryBuildDef($defKey, $qty)) {
                echo "[NPC] #{$pid}: {$qty}x {$defKey} (Ausbau Verteidigung)\n";
                return true;
            }
        }
    }

    // Phase 2: Wartungsmodus – günstigsten erschwinglichen Turm weiterrotieren
    foreach (array_keys($defTargets) as $defKey) {
        if ($tryBuildDef($defKey, $batch)) {
            echo "[NPC] #{$pid}: {$batch}x {$defKey} (Verteidigung Wartung)\n";
            return true;
        }
    }

    return false;
}

// =============================================================================
// Setzt den Ressourcenschlüssel (energy_share) aller Wandler neu.
// Wird bei jedem aktiven Tick aufgerufen, damit nach dem Bau weiterer Wandler die
// Anteile automatisch korrekt verteilt werden (WT setzt neue Wandler auf 0%).
function npcUpdateConverters(Database $db, int $pid, array $buildings, ?array $convRows = null): void
{
    // Welche Ressource wird von welchem Wandler produziert?
    $wandlerByRes = [
        'multiplex' => ['umwandler_m', 'hochleistungsumwandler_m'],
        'dyharra'   => ['umwandler_d', 'hochleistungsumwandler_d'],
        'iradium'   => ['umwandler_i', 'hochleistungsumwandler_i'],
        'eternium'  => ['umwandler_e', 'hochleistungsumwandler_e'],
    ];

    // Idealverteilung (Gewichte, müssen nicht auf 100 summieren)
    $idealWeights = ['multiplex' => 40, 'dyharra' => 35, 'iradium' => 15, 'eternium' => 10];

    // Nur Ressourcen berücksichtigen, für die ein Wandler gebaut ist
    $activeRes = []; // res => 'standard'|'advanced'
    foreach ($wandlerByRes as $res => [$std, $adv]) {
        if (isset($buildings[$adv])) {
            $activeRes[$res] = 'advanced';
        } elseif (isset($buildings[$std])) {
            $activeRes[$res] = 'standard';
        }
    }

    if (empty($activeRes)) return;

    // Anteile normiert auf 1.0 berechnen
    $totalWeight = array_sum(array_map(fn($r) => $idealWeights[$r], array_keys($activeRes)));
    $resKeys     = array_keys($activeRes);
    $lastIdx     = count($resKeys) - 1;
    $assigned    = 0.0;
    $shares      = [];
    foreach ($resKeys as $j => $res) {
        if ($j === $lastIdx) {
            $shares[$res] = round(1.0 - $assigned, 4);
        } else {
            $s = round($idealWeights[$res] / $totalWeight, 4);
            $shares[$res] = $s;
            $assigned    += $s;
        }
    }

    // Über Converters (Regeln + immer 4 Zeilen) und nur bei Änderung schreiben. Vorher schrieb
    // der NPC nur die gebauten Wandler (2–3 Zeilen); der WT „heilte“ das jedes Mal wieder auf
    // 4 Zeilen – je NPC und WT zehn unnötige Schreibzugriffe.
    $current = \DieEwigen\Core\Converters::normalize($db, $pid, $buildings, $convRows);
    $want    = \DieEwigen\Core\Converters::apply($shares, $buildings);
    foreach ($want as $res => $share) {
        if (abs(($current[$res] ?? 0.0) - $share) > 0.00005) {
            \DieEwigen\Core\Converters::save($db, $pid, $want, $buildings);
            return;
        }
    }
}

// =============================================================================
function runNpcTick(Database $db, array $server, array $cfg, Database $portalDb): void
{
    $npcCount = (int)($cfg['npc_count'] ?? 10);
    ensureNpcs($db, $server, $cfg, $portalDb, $npcCount);

    $profiles = NpcProfile::all($db);
    $schedule = (int)($cfg['npc_schedule'] ?? 1) === 1;
    $activity = (int)($cfg['npc_activity'] ?? 100);
    $now      = time();
    $window   = max(1, (int)($cfg['wt_interval'] ?? 60)) * 60;

    // Techtree einmal pro Server laden
    $ttItems = $portalDb->fetchAll(
        "SELECT * FROM techtree_items WHERE category IN ('buildings','research') AND active=1 ORDER BY sort_order ASC"
    );
    $shipItems = array_column(\DieEwigen\Core\UnitTemplates::overlay($portalDb->fetchAll(
        "SELECT `key`, base_cost, race_costs, build_ticks, race_ticks, requires, stats, race_stats
         FROM techtree_items WHERE category='ships' AND active=1 ORDER BY sort_order ASC"
    )), null, 'key');

    $npcs   = $db->fetchAll("SELECT * FROM players WHERE is_npc = 1");
    // Obergrenze Transmitter: ein Raubzug stiehlt höchstens collector_steal_pct % der
    // Kollektoren des Ziels → größter Bestand im Spiel × Quote × 1,5 (Verluste) + 10
    $maxCol = (int)($db->fetchValue("SELECT COALESCE(MAX(quantity), 0) FROM collectors") ?? 0);
    $cfg['__transmitter_cap'] = (int)ceil($maxCol * (float)($cfg['collector_steal_pct'] ?? 15) / 100 * 1.5) + 10;
    $pre    = npcPreload($db, array_map(fn($n) => (int)$n['id'], $npcs));
    $active = 0;
    foreach ($npcs as $npc) {
        $profile = $profiles[(int)$npc['id']] ?? null;
        if (!$profile) continue;
        // Nur handeln, wenn der NPC seit dem letzten WT online war
        if ($schedule && !NpcProfile::onlineBetween($profile, $now - $window + 1, $now, $activity)) continue;
        $active++;
        try {
            tickNpc($db, $npc, $cfg, $portalDb, $profile, $ttItems, $shipItems, $pre);
        } catch (\Throwable $e) {
            echo "[NPC] Fehler NPC #{$npc['id']}: " . $e->getMessage() . "\n";
        }
    }
    echo "[NPC] {$active}/" . count($npcs) . " NPCs aktiv.\n";
}

/**
 * Daten aller NPCs mit je EINER Abfrage laden (vorher ~11 Abfragen je NPC). Jeder NPC ändert
 * im Tick nur seine eigenen Daten, der Stand vom Anfang des Laufs ist also für jeden aktuell;
 * Ressourcen werden nach jedem Bauauftrag weiterhin frisch gelesen.
 */
function npcPreload(Database $db, array $ids): array
{
    $pre = ['buildings' => [], 'converters' => [], 'busy' => [], 'resources' => [], 'research' => [],
            'collectors' => [], 'fleets' => [], 'ships' => [], 'sabotage' => [], 'wt' => 0];
    if (!$ids) return $pre;
    $in = implode(',', array_map('intval', $ids));
    foreach ($db->fetchAll("SELECT player_id, building_type FROM buildings WHERE player_id IN ({$in})") as $r) {
        $pre['buildings'][(int)$r['player_id']][$r['building_type']] = true;
    }
    foreach ($db->fetchAll("SELECT player_id, active_resource, energy_share, type FROM converters WHERE player_id IN ({$in})") as $r) {
        $pre['converters'][(int)$r['player_id']][] = $r;
    }
    foreach ($db->fetchAll("SELECT player_id, type, COUNT(*) cnt FROM build_queue WHERE player_id IN ({$in}) GROUP BY player_id, type") as $r) {
        $pre['busy'][(int)$r['player_id']][$r['type']] = (int)$r['cnt'];
    }
    foreach ($db->fetchAll("SELECT * FROM resources WHERE player_id IN ({$in})") as $r) {
        $pre['resources'][(int)$r['player_id']] = $r;
    }
    foreach ($db->fetchAll("SELECT player_id, research_type FROM research WHERE player_id IN ({$in})") as $r) {
        $pre['research'][(int)$r['player_id']][$r['research_type']] = true;
    }
    foreach ($db->fetchAll("SELECT player_id, quantity FROM collectors WHERE player_id IN ({$in})") as $r) {
        $pre['collectors'][(int)$r['player_id']] = (int)$r['quantity'];
    }
    foreach ($db->fetchAll("SELECT player_id, slot_number, status, ships_json FROM fleets WHERE player_id IN ({$in})") as $r) {
        $pre['fleets'][(int)$r['player_id']][] = $r;
    }
    foreach ($db->fetchAll("SELECT player_id, ship_type, quantity FROM ships WHERE player_id IN ({$in})") as $r) {
        $pre['ships'][(int)$r['player_id']][] = $r;
    }
    $pre['wt']       = \DieEwigen\Core\Missions::roundWt($db);
    $pre['sabotage'] = \DieEwigen\Core\Intel::activeAll($db, $pre['wt']);
    return $pre;
}

// =============================================================================
function tickNpc(
    Database $db, array $npc, array $cfg, Database $portalDb,
    array $profile, array $ttItems, array $shipItems, array $pre
): void {
    $pid  = (int)$npc['id'];
    $race = $npc['race'];
    $arch = NpcProfile::archetype($profile);
    $eff  = (int)$profile['efficiency'];

    // Würfelt, ob der NPC sich in diesem Tick um einen Bereich kümmert –
    // weniger effiziente NPCs lassen öfter etwas liegen.
    $bothers = fn(): bool => random_int(1, 100) <= $eff;

    $buildings = $pre['buildings'][$pid] ?? [];
    npcUpdateConverters($db, $pid, $buildings, $pre['converters'][$pid] ?? []);

    // Bauwarteschlangen: building/research/collector je 1, Schiffe/Verteidigung mehrere
    $busy = $pre['busy'][$pid] ?? [];
    $maxShipQ = max(1, (int)round((int)($cfg['npc_max_ship_queue'] ?? 5) * $arch['ship_queue']));
    $maxDefQ  = max(1, (int)round((int)($cfg['npc_max_def_queue']  ?? 3) * $arch['def_queue']));

    $bldFree  = ($busy['building']  ?? 0) === 0;
    $resFree  = ($busy['research']  ?? 0) === 0;
    $colFree  = ($busy['collector'] ?? 0) === 0;
    $shipOpen = max(0, $maxShipQ - ($busy['ship']    ?? 0));
    $defOpen  = max(0, $maxDefQ  - ($busy['defense'] ?? 0));

    $res = $pre['resources'][$pid] ?? null;
    if (!$res) return;
    $researched = $pre['research'][$pid] ?? [];
    $colCount   = (int)($pre['collectors'][$pid] ?? 0);
    $colMax     = (int)($cfg['collector_max'] ?? 0);

    $speedFactor = max(0.1, (float)($cfg['speed_factor'] ?? 1.0));
    $ttByKey     = array_column($ttItems, null, 'key');
    $reload      = function () use ($db, $pid, &$res) {
        $res = $db->fetchOne("SELECT * FROM resources WHERE player_id=?", [$pid]);
    };

    $tryBuild = function(string $key) use (
        $db, $pid, $race, &$res, $buildings, $researched, $ttByKey, $speedFactor,
        &$bldFree, &$resFree, $reload
    ): bool {
        $item = $ttByKey[$key] ?? null;
        if (!$item) return false;
        $cat = $item['category'];
        if ($cat === 'buildings' && !$bldFree) return false;
        if ($cat === 'research'  && !$resFree) return false;
        if (!npcQueueItem($db, $pid, $race, $res, $buildings, $researched, $item, $speedFactor)) return false;
        $reload();
        if ($cat === 'buildings') $bldFree = false; else $resFree = false;
        return true;
    };

    $tryCollector = function() use ($db, $pid, $cfg, &$res, &$colFree, $colCount, $reload): bool {
        if (!$colFree) return false;
        $c     = \DieEwigen\Core\CollectorCost::single($colCount, $cfg);
        $costM = $c['multiplex'];
        $costD = $c['dyharra'];
        if ((float)$res['multiplex'] < $costM || (float)$res['dyharra'] < $costD) return false;
        $buildTicks = (int)($cfg['collector_build_wt'] ?? 4);
        $db->execute("UPDATE resources SET multiplex=multiplex-?, dyharra=dyharra-? WHERE player_id=?",
            [ceil($costM), ceil($costD), $pid]);
        npcEnqueue($db, $pid, 'collector', 'collector', 1, $buildTicks, null);
        $colFree = false;
        $reload();
        return true;
    };

    // ── Kerninfrastruktur (ohne diese geht nichts) – immer ───────────────────
    foreach (['konstruktionszentrum', 'kollektorfabrik', 'umwandler_m', 'umwandler_d',
              'forschungszentrum', 'raumwerft', 'verteidigungszentrum'] as $key) {
        if (!$bldFree) break;
        if (!isset($buildings[$key])) $tryBuild($key);
    }

    $hasWandler = isset($buildings['umwandler_m']) || isset($buildings['umwandler_d']);
    $baseTarget = $colMax > 0 ? min($colMax, max(50, (int)($colMax * 0.4))) : 100;
    $colTarget  = (int)round($baseTarget * $arch['collector_factor']);
    if ($colMax > 0) $colTarget = min($colMax, $colTarget);
    $canCollect = isset($buildings['kollektorfabrik']) && $hasWandler;

    // ── Notkollektoren bei sehr niedrigem Bestand – immer ────────────────────
    if ($canCollect && $colCount < (int)($colTarget * 0.3) && $tryCollector()) {
        echo "[NPC] #{$pid}: Kollektor (Notaufbau, {$colCount} vorhanden)\n";
    }

    $expandPrio = [
        'hochleistungsumwandler_m', 'hochleistungsumwandler_d', 'recyclotron',
        'umwandler_i', 'umwandler_e', 'planetarschild', 'planetare_schilderweiterung',
    ];
    $core = ['konstruktionszentrum','kollektorfabrik','umwandler_m','umwandler_d',
             'forschungszentrum','raumwerft','verteidigungszentrum'];

    // ── Optionale Schritte in der Reihenfolge des Archetyps ──────────────────
    foreach ($arch['order'] as $step) {
        if (!$bothers()) continue;
        switch ($step) {
            case 'collectors':
                if ($canCollect && $colCount < $colTarget && $tryCollector()) {
                    echo "[NPC] #{$pid}: Kollektor ({$colCount}/{$colTarget})\n";
                }
                break;

            case 'ships':
                if (!isset($buildings['raumwerft'])) break;
                if (isset($pre['sabotage'][$pid]['shipyard'])) break; // Raumwerft sabotiert
                if ($colCount < (int)($colTarget * $arch['military_gate'])) break;
                while ($shipOpen > 0
                    && npcBuildShip($db, $pid, $race, $res, $buildings, $researched, $shipItems, $profile, $speedFactor,
                                    (int)($cfg['__transmitter_cap'] ?? PHP_INT_MAX),
                                    \DieEwigen\Core\NpcProfile::difficulty($cfg)['spend'])) {
                    $shipOpen--;
                    $reload();
                }
                break;

            case 'expand':
                foreach ($expandPrio as $key) {
                    if (!$bldFree) break;
                    if (!isset($buildings[$key])) $tryBuild($key);
                }
                break;

            case 'techtree':
                foreach ($ttItems as $it) {
                    if (!$bldFree && !$resFree) break;
                    if (in_array($it['key'], $core, true) || in_array($it['key'], $expandPrio, true)) continue;
                    $tryBuild($it['key']);
                }
                break;

            case 'defense':
                if (!isset($buildings['verteidigungszentrum'])) break;
                while ($defOpen > 0
                    && npcBuildDefense($db, $pid, $race, $cfg, $res, $buildings, $researched, $portalDb)) {
                    $defOpen--;
                    $reload();
                }
                break;
        }
    }

    // ── Flottenaufstellung ───────────────────────────────────────────────────
    npcAssignFleets($db, $pid, $race, $profile, $shipItems, $pre['fleets'][$pid] ?? [], $pre['ships'][$pid] ?? []);
}

// =============================================================================
function npcRandomName(): string
{
    $first = ['Aurel','Kaeto','Vexa','Torin','Lyra','Dorn','Sirius','Nyx','Orion','Kael','Mira','Zarek',
              'Thalos','Ilka','Ragnar','Selene','Corvin','Juna','Varek','Eris','Talon','Ysra','Brann','Calyx',
              'Daro','Fenna','Garrik','Hesper','Ivo','Jorah','Kesh','Lenya','Malek','Noor','Oskan','Pyra'];
    $second = ['Varn','Solis','Krat','Morrow','Veyl','Draxis','Halden','Strand','Rook','Quill','Asch',
               'Dunkelbach','Sternfall','Eisenhart','Weltenbruch','Nachtmahr','Graufels','Lichtweber'];
    $tags = ['SFC','NOVA','VOID','IRON','ECHO','TITAN','RIFT','ZERO'];

    $a = $first[array_rand($first)];
    $b = $second[array_rand($second)];
    return match (random_int(0, 5)) {
        0       => $a,
        1       => $a . ' ' . $b,
        2       => '[' . $tags[array_rand($tags)] . '] ' . $a,
        3       => $a . random_int(7, 99),
        4       => strtolower($a) . '_' . strtolower(substr($b, 0, 4)),
        default => $b,
    };
}

function ensureNpcs(Database $db, array $server, array $cfg, Database $portalDb, int $target): void
{
    $existing = (int)$db->fetchValue("SELECT COUNT(*) FROM players WHERE is_npc = 1");
    if ($existing >= $target) return;

    $races = ['eternal','ishtar','ktharr','ztahara'];
    $startSector = $db->fetchOne("SELECT id FROM sectors WHERE number=1 LIMIT 1");
    if (!$startSector) return;

    $needed = $target - $existing;
    echo "[NPC] Ziel: {$target}, Vorhanden: {$existing}, Benötigt: {$needed}\n";

    $maxSysNum = (int)($db->fetchValue(
        "SELECT COALESCE(MAX(system_number),0) FROM systems WHERE sector_id=?",
        [$startSector['id']]
    ) ?? 0);
    $freeSystems = (int)($db->fetchValue(
        "SELECT COUNT(*) FROM systems WHERE sector_id=? AND player_id IS NULL",
        [$startSector['id']]
    ) ?? 0);

    while ($freeSystems < $needed) {
        $maxSysNum++;
        $db->execute("INSERT INTO systems (sector_id, system_number) VALUES (?, ?)",
            [$startSector['id'], $maxSysNum]);
        $freeSystems++;
    }

    $systems = $db->fetchAll(
        "SELECT s.id, s.system_number FROM systems s
         WHERE s.sector_id = ? AND s.player_id IS NULL
         ORDER BY s.system_number ASC LIMIT ?",
        [$startSector['id'], (int)$needed]
    );
    if (empty($systems)) {
        echo "[NPC] Keine freien Systeme in Sektor 1 gefunden!\n";
        return;
    }

    // Startressourcen wie bei menschlichen Spielern
    $start = [
        'multiplex' => (float)($cfg['start_multiplex'] ?? 10000),
        'dyharra'   => (float)($cfg['start_dyharra']   ?? 4000),
        'iradium'   => (float)($cfg['start_iradium']   ?? 0),
        'eternium'  => (float)($cfg['start_eternium']  ?? 0),
        'tronic'    => (float)($cfg['start_tronic']    ?? 0),
    ];

    foreach ($systems as $sys) {
        // Eindeutigen Namen finden (Spielername case-insensitive, Account-Name global)
        $name = null;
        for ($try = 0; $try < 20; $try++) {
            $cand = mb_substr(npcRandomName(), 0, 28);
            $username = 'NPC_' . preg_replace('/[^A-Za-z0-9_]/', '', $cand) . random_int(10, 99);
            if ((int)$db->fetchValue("SELECT COUNT(*) FROM players WHERE LOWER(player_name)=LOWER(?)", [$cand]) === 0
                && (int)$portalDb->fetchValue("SELECT COUNT(*) FROM accounts WHERE username=?", [$username]) === 0) {
                $name = $cand;
                break;
            }
        }
        if ($name === null) continue;
        $race = $races[array_rand($races)];

        try {
            $accountId = $portalDb->insert('accounts', [
                'username'      => $username,
                'email'         => strtolower($username) . '.' . $server['slug'] . '@npc.internal',
                'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT),
                'created_at'    => date('Y-m-d H:i:s'),
            ]);

            $pid = (int)$db->insert('players', [
                'account_id'  => $accountId,
                'player_name' => $name,
                'race'        => $race,
                'sector_id'   => $startSector['id'],
                'is_npc'      => 1,
            ]);

            $db->execute("UPDATE systems SET player_id=? WHERE id=?", [$pid, $sys['id']]);
            $db->insert('resources', ['player_id' => $pid] + $start);

            for ($slot = 0; $slot <= 3; $slot++) {
                $db->insert('fleets', ['player_id' => $pid, 'slot_number' => $slot,
                                       'ships_json' => '{}', 'status' => 'home']);
            }

            echo "[NPC] Erstellt: {$name} ({$race}) in Sektor 1:{$sys['system_number']}\n";
        } catch (\Throwable $e) {
            echo "[NPC] FEHLER beim Erstellen von {$name}: " . $e->getMessage() . "\n";
        }
    }
}
