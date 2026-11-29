<?php
/**
 * NPC-Tick – läuft nach dem WT
 * Lässt NPCs selbstständig Gebäude/Forschungen/Kollektoren/Schiffe/Verteidigung bauen
 */
define('ROOT', dirname(__DIR__));
require ROOT . '/src/Core/Database.php';
require ROOT . '/config/server_defaults.php';

$portalCfg = require ROOT . '/config/portal.php';
date_default_timezone_set($portalCfg['app']['timezone'] ?? 'Europe/Berlin');

use DieEwigen\Core\Database;

$portalDb = Database::portal();
$servers  = $portalDb->fetchAll("SELECT * FROM servers WHERE status IN ('active','relocation') AND ticks_enabled = 1");

foreach ($servers as $server) {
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
// Deterministische "Persönlichkeit" pro NPC — gleiche pid + aspect liefert
// immer den gleichen Wert in [0.0, 1.0). Damit verhalten sich NPCs unterscheidbar,
// ohne dass Persistenz nötig wäre.
function npcSeed(int $pid, string $aspect): float
{
    return (hexdec(substr(md5($aspect . ':' . $pid), 0, 8)) % 10000) / 10000.0;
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

    $reqs = json_decode($item['requires'] ?? '[]', true) ?? [];
    foreach ($reqs as $req) {
        if ($req['type'] === 'building' && !isset($buildings[$req['key']])) return false;
        if ($req['type'] === 'research' && !isset($researched[$req['key']])) return false;
    }

    $raceCosts = json_decode($item['race_costs'] ?? '{}', true) ?? [];
    $costs = !empty($raceCosts[$race])
        ? array_merge(json_decode($item['base_cost'] ?? '{}', true) ?: [], $raceCosts[$race])
        : (json_decode($item['base_cost'] ?? '{}', true) ?: []);

    foreach ($costs as $resKey => $amount) {
        if ((float)($res[$resKey] ?? 0) < (float)$amount) return false;
    }

    if (!empty($costs)) {
        $sets = implode(', ', array_map(fn($r) => "`{$r}` = `{$r}` - ?", array_keys($costs)));
        $db->execute("UPDATE resources SET {$sets} WHERE player_id=?", [...array_values($costs), $pid]);
    }

    $raceTicks = json_decode($item['race_ticks'] ?? '{}', true) ?? [];
    $ticks = max(1, (int)ceil((int)($raceTicks[$race] ?? $item['build_ticks'] ?? 4) / $speedFactor));

    $type = $cat === 'buildings' ? 'building' : 'research';
    $db->insert('build_queue', [
        'player_id' => $pid, 'type' => $type, 'item_type' => $key,
        'level_target' => 1, 'quantity' => 1,
        'ticks_total' => $ticks, 'ticks_remaining' => $ticks,
        'started_at' => date('Y-m-d H:i:s'),
        'finishes_at' => date('Y-m-d H:i:s', strtotime("+{$ticks} hours")),
    ]);
    echo "[NPC] #{$pid}: {$key} ({$type}) in Queue ({$ticks} WT)\n";
    return true;
}

// =============================================================================
// Baut Schiffe. Phase 1: unter Mindestziel → dringend aufbauen.
// Phase 2: Ziele erfüllt → Wartungsmodus, immer weiterbauen (kontinuierlich).
// Gibt true zurück wenn ein Bauauftrag erstellt wurde.
function npcBuildShip(
    Database $db, int $pid, string $race, array $cfg, array $res,
    array $buildings, array $researched, Database $portalDb
): bool {
    if (!isset($buildings['raumwerft'])) return false;

    // Mindestbestand (Phase 1)
    $minTargets = [
        'jaeger'            => (int)($cfg['npc_ship_target_jaeger']        ?? 300),
        'jagdboot'          => (int)($cfg['npc_ship_target_jagdboot']       ?? 80),
        'zerstoerer'        => (int)($cfg['npc_ship_target_zerstoerer']     ?? 80),
        'kreuzer'           => (int)($cfg['npc_ship_target_kreuzer']        ?? 40),
        'schlachtschiff'    => (int)($cfg['npc_ship_target_schlachtschiff'] ?? 20),
        'bomber'            => (int)($cfg['npc_ship_target_bomber']         ?? 20),
        'transmitterschiff' => (int)($cfg['npc_ship_target_transmitter']    ?? 15),
        'traeger'           => (int)($cfg['npc_ship_target_traeger']        ?? 8),
    ];

    // Rassenspezifische Batch-Gewichtung (Faktor auf Batchgröße)
    $raceWeights = [
        'eternal'  => ['jaeger'=>1.0,'jagdboot'=>1.0,'zerstoerer'=>1.0,'kreuzer'=>1.0,'schlachtschiff'=>1.0,'bomber'=>1.0,'transmitterschiff'=>1.0,'traeger'=>1.0],
        'ishtar'   => ['jaeger'=>1.3,'jagdboot'=>1.5,'zerstoerer'=>0.7,'kreuzer'=>1.5,'schlachtschiff'=>0.7,'bomber'=>0.7,'transmitterschiff'=>1.0,'traeger'=>0.8],
        'ktharr'   => ['jaeger'=>1.3,'jagdboot'=>0.7,'zerstoerer'=>0.7,'kreuzer'=>1.5,'schlachtschiff'=>1.5,'bomber'=>0.7,'transmitterschiff'=>1.0,'traeger'=>0.8],
        'ztahara'  => ['jaeger'=>1.3,'jagdboot'=>0.7,'zerstoerer'=>1.5,'kreuzer'=>1.5,'schlachtschiff'=>0.7,'bomber'=>0.7,'transmitterschiff'=>1.0,'traeger'=>0.8],
    ];
    $weights = $raceWeights[$race] ?? array_fill_keys(array_keys($minTargets), 1.0);

    // Persönlichkeit: jeder NPC bekommt einen eigenen Batch-Multiplier und
    // Schiffstyp-Präferenzen, damit Doktrinen sichtbar unterschiedlich werden.
    $batchMult = 0.7 + npcSeed($pid, 'ship_batch') * 0.8; // [0.7, 1.5]
    foreach ($weights as $sk => $w) {
        $weights[$sk] = $w * (0.75 + npcSeed($pid, 'pref_' . $sk) * 0.5); // ±25 %
    }

    $currentShips = [];
    foreach ($db->fetchAll("SELECT ship_type, quantity FROM ships WHERE player_id=?", [$pid]) as $sr) {
        $currentShips[$sr['ship_type']] = (int)$sr['quantity'];
    }
    // In-Bau Schiffe mitzählen, sonst werden bei parallelen Orders die Quoten falsch berechnet
    // und der NPC würde mehrfach hintereinander denselben Typ queuen.
    foreach ($db->fetchAll(
        "SELECT item_type, SUM(quantity) qty FROM build_queue
         WHERE player_id=? AND type='ship' GROUP BY item_type", [$pid]
    ) as $qr) {
        $currentShips[$qr['item_type']] = ($currentShips[$qr['item_type']] ?? 0) + (int)$qr['qty'];
    }

    $shipItems = $portalDb->fetchAll(
        "SELECT `key`, base_cost, race_costs, build_ticks, race_ticks, requires
         FROM techtree_items WHERE category='ships' AND active=1 ORDER BY sort_order ASC"
    );
    $shipByKey = array_column($shipItems, null, 'key');

    $batch       = max(1, (int)round((int)($cfg['npc_ship_batch'] ?? 20) * $batchMult));
    $speedFactor = max(0.1, (float)($cfg['speed_factor'] ?? 1.0));

    // Prüft Voraussetzungen + Kosten und reiht ggf. Schiff in Queue ein
    $tryBuildShip = function(string $shipKey, int $qty) use (
        $db, $pid, $race, $res, $buildings, $researched, $shipByKey, $speedFactor
    ): bool {
        $item = $shipByKey[$shipKey] ?? null;
        if (!$item || $qty <= 0) return false;

        $reqs = json_decode($item['requires'] ?? '[]', true) ?? [];
        foreach ($reqs as $req) {
            if ($req['type'] === 'building' && !isset($buildings[$req['key']])) return false;
            if ($req['type'] === 'research' && !isset($researched[$req['key']])) return false;
        }

        $base      = json_decode($item['base_cost']  ?? '{}', true) ?: [];
        $raceCosts = json_decode($item['race_costs'] ?? '{}', true) ?: [];
        $unitCost  = !empty($raceCosts[$race]) ? array_merge($base, $raceCosts[$race]) : $base;
        $totalCost = array_map(fn($c) => (int)ceil($c * $qty), $unitCost);

        foreach ($totalCost as $resKey => $amount) {
            if ((float)($res[$resKey] ?? 0) < $amount) return false;
        }

        if (!empty($totalCost)) {
            $sets = implode(', ', array_map(fn($r) => "`{$r}` = `{$r}` - ?", array_keys($totalCost)));
            $db->execute("UPDATE resources SET {$sets} WHERE player_id=?", [...array_values($totalCost), $pid]);
        }

        // Bauzeit kommt aus dem Techtree (race_ticks bevorzugt, sonst build_ticks).
        // Kein magischer Fallback — fehlt der Wert, ist es ein Datenfehler im Techtree.
        $raceTicks = json_decode($item['race_ticks'] ?? '{}', true) ?: [];
        $baseTicks = (int)($raceTicks[$race] ?? $item['build_ticks'] ?? 0);
        if ($baseTicks <= 0) return false;
        $ticks     = max(1, (int)ceil($baseTicks / $speedFactor));

        $db->insert('build_queue', [
            'player_id' => $pid, 'type' => 'ship', 'item_type' => $shipKey,
            'level_target' => 1, 'quantity' => $qty,
            'ticks_total' => $ticks, 'ticks_remaining' => $ticks,
            'started_at' => date('Y-m-d H:i:s'),
            'finishes_at' => date('Y-m-d H:i:s', strtotime("+{$ticks} hours")),
        ]);
        return true;
    };

    // Phase 1: Mindestbestand auffüllen
    foreach ($minTargets as $shipKey => $target) {
        $current = $currentShips[$shipKey] ?? 0;
        if ($current >= $target) continue;
        $w   = $weights[$shipKey] ?? 1.0;
        $qty = min((int)ceil($batch * $w), $target - $current);
        if ($tryBuildShip($shipKey, $qty)) {
            echo "[NPC] #{$pid}: {$qty}x {$shipKey} aufbauen ({$current}/{$target})\n";
            return true;
        }
    }

    // Phase 2: Wartungsmodus – Flottenzusammensetzung nach idealen Quoten halten
    // Das Schiff mit dem größten Defizit zur Zielquote bekommt Priorität.
    $idealRatios = [
        'jaeger'         => 0.42,
        'jagdboot'       => 0.16,
        'zerstoerer'     => 0.16,
        'kreuzer'        => 0.12,
        'schlachtschiff' => 0.07,
        'bomber'         => 0.05,
        'traeger'        => 0.02,
    ];
    // NPC-Persönlichkeit: Idealquoten jittern (±20 %) und renormalisieren,
    // damit nicht jeder NPC die identische Flottenstruktur anstrebt.
    foreach ($idealRatios as $sk => $r) {
        $idealRatios[$sk] = $r * (0.8 + npcSeed($pid, 'ratio_' . $sk) * 0.4);
    }
    $sumR = array_sum($idealRatios) ?: 1.0;
    foreach ($idealRatios as $sk => $r) $idealRatios[$sk] = $r / $sumR;

    $totalFleet = max(1, array_sum($currentShips));
    $bestShip   = null;
    $bestDeficit = -1.0;

    foreach ($idealRatios as $shipKey => $ratio) {
        $current = $currentShips[$shipKey] ?? 0;
        $ideal   = max(1, (int)round($totalFleet * $ratio));
        $deficit = ($ideal - $current) / $ideal;
        if ($deficit > $bestDeficit) {
            $bestDeficit = $deficit;
            $bestShip    = $shipKey;
        }
    }

    if ($bestShip !== null) {
        $w   = $weights[$bestShip] ?? 1.0;
        $qty = max(1, (int)ceil($batch * $w));
        if ($tryBuildShip($bestShip, $qty)) {
            echo "[NPC] #{$pid}: {$qty}x {$bestShip} Wartung (" . number_format($bestDeficit * 100, 0) . "% Defizit)\n";
            return true;
        }
    }

    // Fallback: irgendein erschwingliches Schiff aus der Prioritätsliste
    foreach (array_keys($minTargets) as $shipKey) {
        $qty = max(1, (int)ceil($batch * ($weights[$shipKey] ?? 1.0) * 0.5));
        if ($tryBuildShip($shipKey, $qty)) {
            echo "[NPC] #{$pid}: {$qty}x {$shipKey} (Fallback)\n";
            return true;
        }
    }

    return false;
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

    $defItems = $portalDb->fetchAll(
        "SELECT `key`, base_cost, race_costs, build_ticks, race_ticks, requires
         FROM techtree_items WHERE category='defenses' AND active=1 ORDER BY sort_order ASC"
    );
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

        $reqs = json_decode($item['requires'] ?? '[]', true) ?? [];
        foreach ($reqs as $req) {
            if ($req['type'] === 'building' && !isset($buildings[$req['key']])) return false;
            if ($req['type'] === 'research' && !isset($researched[$req['key']])) return false;
        }

        $base      = json_decode($item['base_cost']  ?? '{}', true) ?: [];
        $raceCosts = json_decode($item['race_costs'] ?? '{}', true) ?: [];
        $unitCost  = !empty($raceCosts[$race]) ? array_merge($base, $raceCosts[$race]) : $base;
        $totalCost = array_map(fn($c) => (int)ceil($c * $qty), $unitCost);

        foreach ($totalCost as $resKey => $amount) {
            if ((float)($res[$resKey] ?? 0) < $amount) return false;
        }

        if (!empty($totalCost)) {
            $sets = implode(', ', array_map(fn($r) => "`{$r}` = `{$r}` - ?", array_keys($totalCost)));
            $db->execute("UPDATE resources SET {$sets} WHERE player_id=?", [...array_values($totalCost), $pid]);
        }

        $raceTicks = json_decode($item['race_ticks'] ?? '{}', true) ?: [];
        $baseTicks = (int)($raceTicks[$race] ?? $item['build_ticks'] ?? 20);
        $ticks     = max(1, (int)ceil($baseTicks / $speedFactor));

        $db->insert('build_queue', [
            'player_id' => $pid, 'type' => 'defense', 'item_type' => $defKey,
            'level_target' => null, 'quantity' => $qty,
            'ticks_total' => $ticks, 'ticks_remaining' => $ticks,
            'started_at' => date('Y-m-d H:i:s'),
            'finishes_at' => date('Y-m-d H:i:s', strtotime("+{$ticks} hours")),
        ]);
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
// Wird jeden Tick aufgerufen, damit nach dem Bau weiterer Wandler die Anteile
// automatisch korrekt verteilt werden (WT setzt neue Wandler auf 0%).
function npcUpdateConverters(Database $db, int $pid, array $buildings): void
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

    // Alle Converter-Zeilen neu schreiben (WT und NPC laufen nicht gleichzeitig)
    $db->execute("DELETE FROM converters WHERE player_id=?", [$pid]);
    foreach ($activeRes as $res => $type) {
        $db->execute(
            "INSERT INTO converters (player_id, active_resource, energy_share, type) VALUES (?,?,?,?)",
            [$pid, $res, $shares[$res], $type]
        );
    }
}

// =============================================================================
function runNpcTick(Database $db, array $server, array $cfg, Database $portalDb): void
{
    $npcCount = (int)($cfg['npc_count'] ?? 10);
    ensureNpcs($db, $server, $cfg, $portalDb, $npcCount);

    $npcs = $db->fetchAll("SELECT * FROM players WHERE is_npc = 1");
    foreach ($npcs as $npc) {
        try {
            tickNpc($db, $npc, $cfg, $portalDb, $server);
        } catch (\Throwable $e) {
            echo "[NPC] Fehler NPC #{$npc['id']}: " . $e->getMessage() . "\n";
        }
    }
    echo "[NPC] " . count($npcs) . " NPCs getickt.\n";
}

// =============================================================================
function tickNpc(Database $db, array $npc, array $cfg, Database $portalDb, array $server): void
{
    $pid  = $npc['id'];
    $race = $npc['race'];

    // Gebäude immer laden – Wandler-Schlüssel wird jedes Tick neu gesetzt,
    // damit nach dem Bau weiterer Wandler die Anteile sofort korrekt sind.
    $bldRows   = $db->fetchAll("SELECT building_type FROM buildings WHERE player_id=?", [$pid]);
    $buildings = array_flip(array_column($bldRows, 'building_type'));
    npcUpdateConverters($db, $pid, $buildings);

    // Bauwarteschlange pro Typ: menschliche Spieler haben 5 unabhängige Slots
    // (building/research/ship/defense/collector). Für NPCs entsprechend abbilden,
    // sonst legt der Tick nur ein einziges Item parallel auf — und Reiche NPCs
    // dümpeln mit vollen Lagern und wenig Schiffen vor sich hin.
    $busy = [];
    foreach ($db->fetchAll(
        "SELECT type, COUNT(*) cnt FROM build_queue WHERE player_id=? GROUP BY type", [$pid]
    ) as $r) {
        $busy[$r['type']] = (int)$r['cnt'];
    }
    $maxShipQ = max(1, (int)($cfg['npc_max_ship_queue'] ?? 5));
    $maxDefQ  = max(1, (int)($cfg['npc_max_def_queue']  ?? 3));

    $bldFree  = ($busy['building']  ?? 0) === 0;
    $resFree  = ($busy['research']  ?? 0) === 0;
    $colFree  = ($busy['collector'] ?? 0) === 0;
    $shipOpen = max(0, $maxShipQ - ($busy['ship']    ?? 0));
    $defOpen  = max(0, $maxDefQ  - ($busy['defense'] ?? 0));

    // Wenn alle Slots dicht sind, gibt's diese Runde nichts zu tun
    if (!$bldFree && !$resFree && !$colFree && $shipOpen === 0 && $defOpen === 0) return;

    $res        = $db->fetchOne("SELECT * FROM resources WHERE player_id=?", [$pid]);
    if (!$res) return;
    $resRows    = $db->fetchAll("SELECT research_type FROM research WHERE player_id=?", [$pid]);
    $researched = array_flip(array_column($resRows, 'research_type'));
    $colCount   = (int)($db->fetchValue("SELECT COALESCE(quantity,0) FROM collectors WHERE player_id=?", [$pid]) ?? 0);
    $colMax     = (int)($cfg['collector_max'] ?? 0);

    $speedFactor = max(0.1, (float)($cfg['speed_factor'] ?? 1.0));

    // Techtree (Gebäude + Forschung) laden
    $ttItems = $portalDb->fetchAll(
        "SELECT * FROM techtree_items WHERE category IN ('buildings','research') AND active=1 ORDER BY sort_order ASC"
    );
    $ttByKey = array_column($ttItems, null, 'key');

    // Hilfsfunktion: versucht einen Techtree-Eintrag zu bauen. Respektiert die
    // jeweils freie Queue für Gebäude/Forschung und aktualisiert die Slot-Flags
    // sowie die in-memory Ressourcen nach erfolgreicher Order.
    $tryBuild = function(string $key) use (
        $db, $pid, $race, &$res, $buildings, $researched, $ttByKey, $speedFactor,
        &$bldFree, &$resFree
    ): bool {
        $item = $ttByKey[$key] ?? null;
        if (!$item) return false;
        $cat = $item['category'];
        if ($cat === 'buildings' && !$bldFree) return false;
        if ($cat === 'research'  && !$resFree) return false;
        if (!npcQueueItem($db, $pid, $race, $res, $buildings, $researched, $item, $speedFactor)) return false;
        $res = $db->fetchOne("SELECT * FROM resources WHERE player_id=?", [$pid]);
        if ($cat === 'buildings') $bldFree = false; else $resFree = false;
        return true;
    };

    // Kollektor-Order (Slot „collector")
    $tryCollector = function() use (
        $db, $pid, $cfg, &$res, &$colFree, $colCount
    ): bool {
        if (!$colFree) return false;
        $costM = (float)($cfg['collector_base_cost_m'] ?? 300) * pow((float)($cfg['collector_cost_exponent'] ?? 1.12), $colCount);
        $costD = (float)($cfg['collector_base_cost_d'] ?? 300) * pow((float)($cfg['collector_cost_exponent'] ?? 1.12), $colCount);
        if ((float)$res['multiplex'] < $costM || (float)$res['dyharra'] < $costD) return false;
        $buildTicks = (int)($cfg['collector_build_wt'] ?? 4);
        $db->execute("UPDATE resources SET multiplex=multiplex-?, dyharra=dyharra-? WHERE player_id=?",
            [ceil($costM), ceil($costD), $pid]);
        $db->insert('build_queue', [
            'player_id' => $pid, 'type' => 'collector', 'item_type' => 'collector',
            'quantity' => 1, 'ticks_total' => $buildTicks, 'ticks_remaining' => $buildTicks,
            'started_at' => date('Y-m-d H:i:s'),
            'finishes_at' => date('Y-m-d H:i:s', strtotime("+{$buildTicks} hours")),
        ]);
        $colFree = false;
        $res = $db->fetchOne("SELECT * FROM resources WHERE player_id=?", [$pid]);
        return true;
    };

    // ── Stufe 1: Kerninfrastruktur (ohne diese geht nichts) ──────────────────
    foreach (['konstruktionszentrum', 'kollektorfabrik', 'umwandler_m', 'umwandler_d'] as $key) {
        if (!$bldFree) break;
        if (!isset($buildings[$key])) $tryBuild($key);
    }

    // ── Stufe 2: Forschung-Hub + militärische Schlüsselgebäude ───────────────
    foreach (['forschungszentrum', 'raumwerft', 'verteidigungszentrum'] as $key) {
        if (!$bldFree) break;
        if (!isset($buildings[$key])) $tryBuild($key);
    }

    // ── Stufe 3: Frühe Kollektoren (bei sehr niedrigem Bestand) ─────────────
    $hasWandler = isset($buildings['umwandler_m']) || isset($buildings['umwandler_d']);
    $colTarget  = $colMax > 0 ? min($colMax, max(50, (int)($colMax * 0.4))) : 100;

    if (isset($buildings['kollektorfabrik']) && $hasWandler && $colCount < (int)($colTarget * 0.3)) {
        if ($tryCollector()) {
            echo "[NPC] #{$pid}: Kollektor (Notaufbau, {$colCount} vorhanden)\n";
        }
    }

    // ── Stufe 4: Flotte parallel queuen ──────────────────────────────────────
    // Mehrere Bauaufträge gleichzeitig auflegen, solange Ressourcen reichen und
    // die Queue Plätze frei hat. Ressourcen werden zwischen den Aufrufen neu
    // geladen, damit der nächste Aufruf den aktuellen Stand sieht.
    if (isset($buildings['raumwerft'])) {
        while ($shipOpen > 0) {
            if (!npcBuildShip($db, $pid, $race, $cfg, $res, $buildings, $researched, $portalDb)) break;
            $shipOpen--;
            $res = $db->fetchOne("SELECT * FROM resources WHERE player_id=?", [$pid]);
        }
    }

    // ── Stufe 5: Weitere Prioritätsgebäude ───────────────────────────────────
    $expandPrio = [
        'hochleistungsumwandler_m',
        'hochleistungsumwandler_d',
        'recyclotron',
        'umwandler_i',
        'umwandler_e',
        'planetarschild',
        'planetare_schilderweiterung',
    ];
    foreach ($expandPrio as $key) {
        if (!$bldFree) break;
        if (!isset($buildings[$key])) $tryBuild($key);
    }

    // ── Stufe 6: Kollektoren bis Normziel ────────────────────────────────────
    if (isset($buildings['kollektorfabrik']) && $hasWandler && $colCount < $colTarget) {
        if ($tryCollector()) {
            echo "[NPC] #{$pid}: Kollektor ({$colCount}/{$colTarget})\n";
        }
    }

    // ── Stufe 7: Rest des Techtrees (Gebäude + Forschung in Reihenfolge) ─────
    $skip = ['konstruktionszentrum','kollektorfabrik','umwandler_m','umwandler_d',
            'forschungszentrum','raumwerft','verteidigungszentrum',
            'hochleistungsumwandler_m','hochleistungsumwandler_d','recyclotron',
            'umwandler_i','umwandler_e','planetarschild','planetare_schilderweiterung'];
    foreach ($ttItems as $it) {
        if (!$bldFree && !$resFree) break;
        if (in_array($it['key'], $skip, true)) continue;
        $tryBuild($it['key']);
    }

    // ── Stufe 8: Verteidigung parallel queuen ────────────────────────────────
    if (isset($buildings['verteidigungszentrum'])) {
        while ($defOpen > 0) {
            if (!npcBuildDefense($db, $pid, $race, $cfg, $res, $buildings, $researched, $portalDb)) break;
            $defOpen--;
            $res = $db->fetchOne("SELECT * FROM resources WHERE player_id=?", [$pid]);
        }
    }

    // Bewusst keine Stufe für „Kollektoren über Normziel": die Kosten wachsen
    // exponentiell (cost_exponent), ab ~colTarget lohnt der nächste Kollektor
    // nicht mehr — überschüssige Ressourcen sollen in Schiffe/Verteidigung fließen.
}

// =============================================================================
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
    echo "[NPC] Freie Systeme: {$freeSystems}, MaxSysNum: {$maxSysNum}\n";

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

    $adjectives = ['Alpha','Beta','Gamma','Delta','Zeta','Omega','Nova','Helix','Quantum','Stellar',
                   'Dark','Iron','Silver','Gold','Cyber','Nano','Proto','Ultra','Hyper','Mega'];
    $nouns = ['Wolf','Eagle','Fox','Bear','Lion','Shark','Drake','Viper','Hawk','Falcon',
              'Storm','Blade','Fire','Ice','Void','Star','Rock','Stone','Steel','Titan'];

    if (empty($systems)) {
        echo "[NPC] Keine freien Systeme in Sektor 1 gefunden!\n";
        return;
    }
    echo "[NPC] Erstelle " . count($systems) . " NPCs...\n";

    foreach ($systems as $sys) {
        $name = $adjectives[array_rand($adjectives)] . $nouns[array_rand($nouns)] . rand(100,999);
        $race = $races[array_rand($races)];

        try {
            $accountId = $portalDb->insert('accounts', [
                'username'      => 'NPC_'.$name,
                'email'         => 'npc_'.strtolower($name).'@npc.internal',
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

            $db->insert('resources', [
                'player_id' => $pid,
                'multiplex' => 5000, 'dyharra' => 2000,
                'iradium' => 500, 'eternium' => 200, 'tronic' => 0,
            ]);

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
