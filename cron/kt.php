<?php
/**
 * Kampftick (KT) – läuft nur wenn Minute % kt_interval === 0
 */
define('ROOT', dirname(__DIR__));
// Autoloader (PSR-4 wie cron.php): dieses Skript läuft als eigener Prozess
spl_autoload_register(function (string $class): void {
    if (!str_starts_with($class, 'DieEwigen\\')) return;
    $file = ROOT . '/src/' . str_replace('\\', '/', substr($class, strlen('DieEwigen\\'))) . '.php';
    if (is_file($file)) require_once $file;
});
require ROOT . '/src/Core/Database.php';
require ROOT . '/src/Core/Auth.php';
require ROOT . '/src/Core/CombatEngine.php';
require ROOT . '/src/Models/Techtree.php';
require ROOT . '/src/Core/Missions.php';

use DieEwigen\Core\Database;
use DieEwigen\Core\CombatEngine;

// Zeitzone wie Web-Requests (sonst sent_at von Battle-Reports gegenüber
// Warnungen aus MilitaryController um die TZ-Differenz versetzt).
$portalCfg = require ROOT . '/config/portal.php';
date_default_timezone_set($portalCfg['app']['timezone'] ?? 'Europe/Berlin');

// Nur zur richtigen Minute ausführen (Cron läuft jede Minute, wir filtern hier)
$currentMinute = intdiv(time(), 60);   // Epoch-Minute, wie cron.php (auch Intervalle > 60 min)

$portalDb = Database::portal();
$servers  = $portalDb->fetchAll(
    "SELECT s.*, sc.config_value AS kt_interval
     FROM servers s
     LEFT JOIN server_config sc ON sc.server_id = s.id AND sc.config_key = 'kt_interval'
     WHERE s.status IN ('active','relocation') AND s.ticks_enabled = 1"
);

// cron.php übergibt den Slug des fälligen Servers (sonst KT mehrfach pro Minute)
$onlySlug = $argv[1] ?? null;

foreach ($servers as $server) {
    if ($onlySlug !== null && $server['slug'] !== $onlySlug) continue;
    \DieEwigen\Core\UnitTemplates::useServer((int)$server['id']);   // Schiffs-/Turmwerte der Server-Vorlage
    $ktInterval = max(1, (int)($server['kt_interval'] ?? 3));

    // Mit Slug entscheidet cron.php (TickLog::claim), ob der KT fällig ist – auch verspätet
    // nachgeholt. Die eigene Minutenprüfung ließ nachgeholte KT bisher still ausfallen.
    // Ohne Slug (manueller Aufruf) gilt weiter: nur zur vollen Intervallminute.
    if ($onlySlug === null && $currentMinute % $ktInterval !== 0) {
        continue;
    }

    $dbName = $server['db_name'];
    try {
        $db = Database::server($server['slug']);
        runKT($db, $server, $portalDb);
    } catch (\Throwable $e) {
        echo "[KT]  FEHLER Server {$server['slug']}: " . $e->getMessage() . "\n";
    }
}

// =============================================================================
function runKT(\DieEwigen\Core\Database $db, array $server, \DieEwigen\Core\Database $portalDb): void
{
    echo "[KT]  Server: {$server['slug']}\n";

    // Gespielten KT hochzählen
    $tickNum = (int)($db->fetchValue("SELECT COALESCE(MAX(tick_number),0)+1 FROM tick_log WHERE type='kt'") ?? 1);
    $db->execute(
        "INSERT INTO tick_log (type, tick_number, executed_at) VALUES ('kt', ?, NOW())",
        [$tickNum]
    );

    // Flotten bewegen: arrives_in_ticks dekrementieren
    $db->execute(
        "UPDATE fleets SET arrives_in_ticks = arrives_in_ticks - 1
         WHERE status IN ('outbound','returning') AND arrives_in_ticks > 0"
    );

    // Verteidigende Flotten: Restdauer VOR den Ankünften verringern. Eine Verteidigung mit
    // X KT kämpft so im Ankunfts-KT + X weiteren KT (X = 3 → 4 Kampfticks), wie es Sektorstatus
    // und Militär anzeigen. Bei 0 kämpft sie in diesem KT noch mit und fliegt danach heim.
    $db->execute(
        "UPDATE fleets SET defend_ticks_remaining = defend_ticks_remaining - 1
         WHERE status='defending' AND defend_ticks_remaining > 0"
    );

    // Angekommene Flotten verarbeiten
    $arrived = $db->fetchAll(
        "SELECT * FROM fleets WHERE arrives_in_ticks = 0 AND status IN ('outbound','returning')"
    );

    // Angriffs-Flotten nach Ziel gruppieren: alle gleichzeitig ankommenden Angreifer
    // kämpfen gemeinsam als Multi-Angreifer-Verband
    $attacksByTarget = [];
    foreach ($arrived as $fleet) {
        if (($fleet['mission'] ?? '') === 'attack' && $fleet['target_player_id']) {
            $attacksByTarget[(int)$fleet['target_player_id']][] = $fleet;
        } else {
            processArrivedFleet($db, $fleet, $server, $portalDb);
        }
    }
    foreach ($attacksByTarget as $targetId => $attackFleets) {
        resolveCombat($db, $attackFleets, $targetId, $server, $portalDb);
    }

    // Rückkehrende Flotten die angekommen sind
    $returning = $db->fetchAll(
        "SELECT f.*, p.player_name FROM fleets f
         JOIN players p ON p.id = f.player_id
         WHERE f.status='returning' AND f.arrives_in_ticks <= 0"
    );
    foreach ($returning as $rf) {
        // Ziel-Info für Nachricht holen (vor dem NULL-setzen)
        $retTarget = null;
        if ($rf['target_player_id']) {
            $retTarget = $db->fetchOne(
                "SELECT p.player_name, sec.number AS sn, sys.system_number AS sys_n
                 FROM players p
                 JOIN systems sys ON sys.player_id = p.id
                 JOIN sectors sec ON sec.id = sys.sector_id
                 WHERE p.id = ?",
                [$rf['target_player_id']]
            );
        }
        $db->execute(
            "UPDATE fleets SET status='home', mission=NULL, target_player_id=NULL,
             arrives_in_ticks=NULL, ticks_total=NULL
             WHERE id=?", [$rf['id']]
        );
        $fromStr = $retTarget ? " von {$retTarget['sn']}:{$retTarget['sys_n']} {$retTarget['player_name']}" : '';
        sendSystemMessage($db, $rf['player_id'], 'Flotte zurückgekehrt',
            "Flotte {$rf['slot_number']}{$fromStr} ist sicher heimgekehrt.", 'combat');
    }

    // Verteidigende Flotten die fertig sind → zurückfliegen
    $doneDefending = $db->fetchAll(
        "SELECT * FROM fleets WHERE status='defending' AND defend_ticks_remaining <= 0"
    );
    foreach ($doneDefending as $fleet) {
        // Rückflug: gleiche Reisezeit wie Hinflug
        $returnTime = (int)($fleet['ticks_total'] ?? 2);
        $db->execute(
            "UPDATE fleets SET status='returning', mission='return',
             arrives_in_ticks=?, ticks_total=?,
             defend_ticks=NULL, defend_ticks_remaining=NULL
             WHERE id=?",
            [$returnTime, $returnTime, $fleet['id']]
        );
    }

    // Sektorflotten-Tick: Reise/Kampf/Rückkehr
    try { processSectorFleets($db); }
    catch (\Throwable $e) { echo "[KT]  Sektorflotten-Fehler: " . $e->getMessage() . "\n"; }

    // Erhabener: Titel, Countdown (Haltedauer in WT) und Rundenende laufen in cron/wt.php::checkVictory
    // bzw. RoundManager::finishRound – der KT fasst den Countdown nicht an.

    // Missionen (Missionszentrale): Restdauer in KT, fertige auswerten, Flottenslots freigeben
    try {
        $missionsDone = \DieEwigen\Core\Missions::process($db, loadConfig($db, (int)($server['id'] ?? 0), $portalDb));
        if ($missionsDone) echo "[KT]  {$missionsDone} Mission(en) abgeschlossen\n";
    } catch (\Throwable $e) {
        echo "[KT]  Missionen: Fehler {$e->getMessage()}\n";
    }

    echo "[KT]  Fertig.\n";
}

// =============================================================================
function processArrivedFleet(\DieEwigen\Core\Database $db, array $fleet, array $server, \DieEwigen\Core\Database $portalDb): void
{
    $pid      = $fleet['player_id'];
    $targetId = $fleet['target_player_id'];
    $mission  = $fleet['mission'];

    if ($mission === 'return' || !$targetId) {
        // Heimflug angekommen - wird durch UPDATE oben erledigt
        return;
    }

    if ($mission === 'defend') {
        // Verteidigungs-Status setzen
        $db->execute(
            "UPDATE fleets SET status='defending', arrives_in_ticks=NULL,
             defend_ticks_remaining = defend_ticks
             WHERE id=?",
            [$fleet['id']]
        );
        sendSystemMessage($db, $pid, 'Flotte angekommen',
            "Deine Flotte ist am Verteidigungsziel angekommen und verteidigt in diesem und den nächsten {$fleet['defend_ticks']} KT.");
        sendSystemMessage($db, $targetId, 'Verstärkung angekommen',
            "Eine verbündete Flotte unterstützt dein System in diesem und den nächsten {$fleet['defend_ticks']} KT.");
        return;
    }

    // Angriffs-Flotten werden in runKT() nach Ziel gruppiert und dort direkt
    // an resolveCombat() übergeben – hier landet mission='attack' nicht mehr.
}

// =============================================================================
// $fleets = Array von Flotten-Rows aus der DB, alle mit mission='attack' auf $targetId
function resolveCombat(\DieEwigen\Core\Database $db, array $fleets, int $targetId, array $server, \DieEwigen\Core\Database $portalDb): void
{
    $serverId = $server['id'];

    // ── 1. Techtree aus Portal-DB laden ──────────────────────────────────────
    $items = $portalDb->fetchAll(
        "SELECT ti.*, ti.race_stats, ti.race_names
         FROM techtree_items ti
         WHERE ti.category IN ('ships','defenses') AND ti.active=1
         ORDER BY ti.sort_order"
    );
    $items = \DieEwigen\Core\UnitTemplates::overlay($items, (int)$serverId);
    $techtree = [];
    foreach ($items as $it) {
        $stats     = json_decode($it['stats']      ?? '{}', true) ?: [];
        $raceStats = json_decode($it['race_stats'] ?? '{}', true) ?: [];
        $raceNames = json_decode($it['race_names'] ?? '{}', true) ?: [];
        $baseCost  = json_decode($it['base_cost']  ?? '{}', true) ?: [];
        $raceCosts = json_decode($it['race_costs'] ?? '{}', true) ?: [];
        $maxScore = 0;
        $costsByRace = [];
        foreach (['eternal','ishtar','ktharr','ztahara'] as $race) {
            $cost = !empty($raceCosts[$race]) && is_array($raceCosts[$race])
                    ? array_merge($baseCost, $raceCosts[$race])
                    : $baseCost;
            $costsByRace[$race] = $cost;
            $rScore = \DieEwigen\Models\Techtree::calcScore($cost);
            $raceStats[$race]['score'] = $rScore;
            if ($rScore > $maxScore) $maxScore = $rScore;
        }
        $techtree[$it['key']] = [
            'key'        => $it['key'],
            'name'       => $it['general_name'],
            'category'   => $it['category'],
            'score'      => $maxScore,
            'stats'      => $stats,
            'race_stats' => $raceStats,
            'race_names' => $raceNames,
            'costs'      => $costsByRace,   // Baukosten je Rasse (Recyclotron)
        ];
    }

    // ── 2. Server-Config laden ────────────────────────────────────────────────
    $cfg = loadConfig($db, $serverId, $portalDb);

    // Kommandanten-Erfahrung (Core\Commander): je Flotte Angriff/Verteidigung, Türme je Spieler
    $allyRowsXp = $db->fetchAll("SELECT DISTINCT player_id FROM fleets WHERE target_player_id=? AND status='defending'", [$targetId]);
    $fleetXp = \DieEwigen\Core\Commander::load($db, array_merge(
        array_column($fleets, 'player_id'), [$targetId], array_column($allyRowsXp, 'player_id')));
    $xpOf = fn(int $pid, int $slot, string $kind): int => (int)($fleetXp[$pid][$slot][$kind] ?? 0);

    // ── 3. Angreifer-Daten (alle Flotten) ────────────────────────────────────
    $attackers   = [];  // für CombatEngine
    $fleetByIdx  = [];  // index → fleet-Row (für Verluste/Rückflug)
    $playerByIdx = [];  // index → player-Row

    foreach ($fleets as $fleetRow) {
        $pid       = $fleetRow['player_id'];
        $attPlayer = $db->fetchOne("SELECT id, race, player_name FROM players WHERE id=?", [$pid]);
        $attRace   = $attPlayer['race'] ?? 'eternal';
        $attShips  = array_filter(json_decode($fleetRow['ships_json'] ?? '{}', true) ?? [], fn($q) => $q > 0);

        // Inzwischen befreundet (Allianzbeitritt/Bündnis während des Flugs)? → kein Kampf, Heimflug
        if (\DieEwigen\Core\FleetDispatcher::isFriendly($db, (int)$pid, (int)$targetId)) {
            echo "[KT]  Flotte {$fleetRow['id']}: Ziel ist inzwischen verbündet, Angriff abgebrochen.\n";
            $db->execute(
                "UPDATE fleets SET status='returning', mission='return', arrives_in_ticks=?, ticks_total=? WHERE id=?",
                [(int)($fleetRow['ticks_total'] ?? 2), (int)($fleetRow['ticks_total'] ?? 2), $fleetRow['id']]
            );
            sendSystemMessage($db, (int)$pid, 'Angriff abgebrochen',
                'Deine Flotte hat den Angriff abgebrochen, weil das Ziel inzwischen zu deiner Allianz oder einer verbündeten Allianz gehört. Sie fliegt nach Hause.');
            continue;
        }

        if (empty($attShips)) {
            echo "[KT]  Leere Angreifer-Flotte {$fleetRow['id']}, heimschicken.\n";
            $db->execute(
                "UPDATE fleets SET status='returning', mission='return', arrives_in_ticks=?, ticks_total=? WHERE id=?",
                [(int)($fleetRow['ticks_total'] ?? 2), (int)($fleetRow['ticks_total'] ?? 2), $fleetRow['id']]
            );
            continue;
        }

        $idx = count($attackers);
        $attackers[$idx]   = [
            'fleet'         => $attShips,
            'player'        => ['id' => $pid, 'race' => $attRace, 'player_name' => $attPlayer['player_name']],
            'commander_att' => $xpOf((int)$pid, (int)$fleetRow['slot_number'], 'att'),
            'commander_def' => 0,
            '_race'         => $attRace,
            '_label'        => $attPlayer['player_name'],
        ];
        $fleetByIdx[$idx]  = $fleetRow;
        $playerByIdx[$idx] = $attPlayer;
    }

    if (empty($attackers)) {
        echo "[KT]  Alle Angreifer-Flotten leer, kein Kampf.\n";
        return;
    }

    // ── 4. Verteidiger-Daten ──────────────────────────────────────────────────
    $defPlayer = $db->fetchOne("SELECT id, race, player_name FROM players WHERE id=?", [$targetId]);
    $defRace   = $defPlayer['race'] ?? 'eternal';

    // Verteidigerflotten: home + defending + returning die in diesem Tick ankommen
    $defFleetRows = $db->fetchAll(
        "SELECT f.id, f.slot_number, f.ships_json, f.status, p.race
         FROM fleets f JOIN players p ON p.id=f.player_id
         WHERE f.player_id=? AND (
             f.status IN ('home','defending')
             OR (f.status = 'returning' AND f.arrives_in_ticks <= 0)
         )",
        [$targetId]
    );
    $defShipsAgg = [];
    $defFleetMap = [];
    $defParts    = [];   // je Flotte mit eigenem Verteidigungs-Kommandanten
    foreach ($defFleetRows as $df) {
        $s = array_filter(json_decode($df['ships_json'] ?? '{}', true) ?? [], fn($q) => $q > 0);
        $defFleetMap[$df['id']] = ['ships' => $s, 'slot' => $df['slot_number']];
        if ($s) $defParts[] = ['fleet' => $s, 'commander_def' => $xpOf((int)$targetId, (int)$df['slot_number'], 'def')];
        foreach ($s as $k => $q) $defShipsAgg[$k] = ($defShipsAgg[$k] ?? 0) + $q;
    }

    // Verbündete Verteidiger
    $allyFleets = $db->fetchAll(
        "SELECT f.id, f.slot_number, f.ships_json, f.player_id, p.race, p.player_name
         FROM fleets f JOIN players p ON p.id=f.player_id
         WHERE f.target_player_id=? AND f.status='defending'",
        [$targetId]
    );
    $allyFleetMap = [];

    $defGroups = [];
    $allyGroupIdx = [];   // ally fleet_id → Index in $defGroups
    if (!empty($defShipsAgg)) {
        $c = $db->fetchOne("SELECT sec.number AS s, sys.system_number AS n FROM systems sys JOIN sectors sec ON sec.id=sys.sector_id WHERE sys.player_id=?", [$targetId]);
        $defGroups[] = ['race' => $defRace, 'fleet' => $defShipsAgg, 'commander_def' => 0, 'parts' => $defParts,
                        'player_id' => $targetId, 'player_name' => $defPlayer['player_name'],
                        'coord' => $c ? $c['s'].':'.$c['n'] : '?:?'];
    }
    foreach ($allyFleets as $af) {
        $allyShips = array_filter(json_decode($af['ships_json'] ?? '{}', true) ?? [], fn($q) => $q > 0);
        if (!empty($allyShips)) {
            $allyFleetMap[$af['id']] = ['player_id' => $af['player_id'], 'ships' => $allyShips, 'slot' => (int)$af['slot_number']];
            $allyGroupIdx[$af['id']] = count($defGroups);
            $defGroups[] = ['race' => $af['race'], 'fleet' => $allyShips,
                            'commander_def' => $xpOf((int)$af['player_id'], (int)$af['slot_number'], 'def'),
                            'player_id' => $af['player_id'], 'player_name' => $af['player_name'] ?? ''];
        }
    }

    $defTowerRows = $db->fetchAll("SELECT defense_type, quantity FROM defenses WHERE player_id=?", [$targetId]);
    $defTowers    = [];
    foreach ($defTowerRows as $tr) {
        if ($tr['quantity'] > 0) $defTowers[$tr['defense_type']] = (int)$tr['quantity'];
    }

    $buildingRows = $db->fetchAll("SELECT building_type, level FROM buildings WHERE player_id=?", [$targetId]);
    $buildings    = [];
    foreach ($buildingRows as $br) {
        $buildings[] = ['building_type' => $br['building_type'], 'level' => $br['level']];
    }

    // ── 5. Engine aufrufen ────────────────────────────────────────────────────
    $defFleetAll = [];
    foreach ($defGroups as $grp) {
        foreach ($grp['fleet'] as $ship => $qty) {
            $defFleetAll[$ship] = ($defFleetAll[$ship] ?? 0) + $qty;
        }
    }

    // Allianz-Leitzentralen (Feuroka/Bloroka, + Bündnispartner über das Diplomatiezentrum)
    $allyBonus = \DieEwigen\Core\AllianceProjects::combatBonus($db,
        array_merge(array_map(fn($a) => (int)$a['player']['id'], $attackers), array_map(fn($g) => (int)$g['player_id'], $defGroups)), $cfg);
    foreach ($attackers as $i => $a) {
        $b = $allyBonus[(int)$a['player']['id']] ?? null;
        if ($b) { $attackers[$i]['ally_fire'] = $b['fire']; $attackers[$i]['ally_emp'] = $b['emp']; }
    }
    foreach ($defGroups as $i => $g) {
        $b = $allyBonus[(int)$g['player_id']] ?? null;
        if ($b) { $defGroups[$i]['ally_fire'] = $b['fire']; $defGroups[$i]['ally_emp'] = $b['emp']; }
    }

    $defender = [
        'fleet'         => $defFleetAll,
        'towers'        => $defTowers,
        'player'        => ['id' => $targetId, 'race' => $defRace],
        'commander_def' => $defGroups[0]['commander_def'] ?? 0,
        'tower_xp'      => \DieEwigen\Core\Commander::towerXp($db, (int)$targetId),
        'buildings'     => $buildings,
        'groups'        => $defGroups,
    ];

    $result      = \DieEwigen\Core\CombatEngine::resolve($attackers, $defender, \DieEwigen\Core\UnitTemplates::combatConfig($cfg, (int)$serverId), $techtree);
    $atkWins     = $result['outcome'] === 'attacker_wins';
    $defLosses   = $result['defender']['losses']       ?? [];
    $towerLosses = $result['defender']['tower_losses'] ?? [];
    $recycled    = $result['defender']['recycled']     ?? [];

    // ── 6. Angreifer-Verluste pro Flotte ─────────────────────────────────────
    $updatedFleetJson = []; // fleet_id → aktuelles ships_json nach Verlustabzug
    foreach ($result['per_attacker'] as $i => $perAtt) {
        $fleetRow  = $fleetByIdx[$i];
        $pid       = $fleetRow['player_id'];
        $shipsJson = json_decode($fleetRow['ships_json'] ?? '{}', true) ?? [];

        foreach ($perAtt['losses'] ?? [] as $shipType => $lost) {
            if ($lost <= 0) continue;
            $db->execute(
                "UPDATE ships SET quantity = GREATEST(0, quantity-?) WHERE player_id=? AND ship_type=?",
                [$lost, $pid, $shipType]
            );
            $shipsJson[$shipType] = max(0, ($shipsJson[$shipType] ?? 0) - $lost);
        }
        $db->execute("UPDATE fleets SET ships_json=? WHERE id=?", [json_encode($shipsJson), $fleetRow['id']]);
        $updatedFleetJson[$fleetRow['id']] = $shipsJson;
    }

    // ── 7. Verteidiger-Verluste ───────────────────────────────────────────────
    // Verluste je Gruppe aus der Engine; die Gruppe des Ziels (alle seine Flotten im
    // System) wird nach Stückzahl auf die einzelnen Flotten verteilt.
    $perDef        = $result['per_defender'] ?? [];
    $ownShipLosses = [];   // nur Schiffe des Ziels (für das Recyclotron)
    $applyFleetLoss = function (int $fleetId, array $ships, array $lostByType, int $ownerId) use ($db): void {
        $changed = false;
        foreach ($lostByType as $shipType => $lost) {
            $lost = min((int)$lost, (int)($ships[$shipType] ?? 0));
            if ($lost <= 0) continue;
            $ships[$shipType] -= $lost;
            $db->execute(
                "UPDATE ships SET quantity = GREATEST(0, quantity-?) WHERE player_id=? AND ship_type=?",
                [$lost, $ownerId, $shipType]
            );
            $changed = true;
        }
        if ($changed) $db->execute("UPDATE fleets SET ships_json=? WHERE id=?", [json_encode($ships), $fleetId]);
    };

    if (!empty($defShipsAgg)) {
        $ownLosses = array_filter($perDef[0]['losses'] ?? [], fn($q) => $q > 0);
        $ownShipLosses = $ownLosses;
        $split = \DieEwigen\Core\CombatEngine::splitBlocked(
            $ownLosses, array_map(fn($d) => $d['ships'], $defFleetMap)
        );
        foreach ($defFleetMap as $fleetId => $slotData) {
            $applyFleetLoss((int)$fleetId, $slotData['ships'], $split[$fleetId] ?? [], (int)$targetId);
        }
    }
    foreach ($allyFleetMap as $fleetId => $allyData) {
        $gi = $allyGroupIdx[$fleetId] ?? null;
        if ($gi === null) continue;
        $applyFleetLoss((int)$fleetId, $allyData['ships'], $perDef[$gi]['losses'] ?? [], (int)$allyData['player_id']);
    }

    foreach ($towerLosses as $defType => $lost) {
        if ($lost > 0) {
            $db->execute(
                "UPDATE defenses SET quantity = GREATEST(0, quantity-?) WHERE player_id=? AND defense_type=?",
                [$lost, $targetId, $defType]
            );
        }
    }

    // ── 7b. Kommandanten-Erfahrung (Original kt_systemkampf) ──────────────────
    // Erfahrung = eigene im Kampf zerstörte Einheiten × Punktewert ÷ 100; Angreifer → Angriffs-,
    // Verteidiger → Verteidigungserfahrung der jeweiligen Flotte, Türme → Turmerfahrung.
    $xpScore = fn(string $race) => fn(string $k): float =>
        (float)($techtree[$k]['race_stats'][$race]['score'] ?? $techtree[$k]['score'] ?? 0);
    $attXpGain = [];   // Index → Erfahrung
    $defXpGain = [];   // player_id → Erfahrung (Flotten)
    $towerXpGain = 0;
    try {
        \DieEwigen\Core\Commander::ensure($db);
        foreach ($result['per_attacker'] as $i => $perAtt) {
            $xp = \DieEwigen\Core\Commander::xpFromLosses($perAtt['losses'] ?? [], $xpScore((string)($playerByIdx[$i]['race'] ?? 'eternal')));
            $attXpGain[$i] = $xp;
            \DieEwigen\Core\Commander::add($db, (int)$fleetByIdx[$i]['player_id'], (int)$fleetByIdx[$i]['slot_number'], $xp, 0);
        }
        if (!empty($defShipsAgg)) {
            foreach ($defFleetMap as $fleetId => $slotData) {
                $xp = \DieEwigen\Core\Commander::xpFromLosses($split[$fleetId] ?? [], $xpScore($defRace));
                $defXpGain[$targetId] = ($defXpGain[$targetId] ?? 0) + $xp;
                \DieEwigen\Core\Commander::add($db, (int)$targetId, (int)$slotData['slot'], 0, $xp);
            }
        }
        foreach ($allyFleetMap as $fleetId => $allyData) {
            $gi = $allyGroupIdx[$fleetId] ?? null;
            if ($gi === null) continue;
            $xp = \DieEwigen\Core\Commander::xpFromLosses($perDef[$gi]['losses'] ?? [], $xpScore((string)$defGroups[$gi]['race']));
            $apid = (int)$allyData['player_id'];
            $defXpGain[$apid] = ($defXpGain[$apid] ?? 0) + $xp;
            \DieEwigen\Core\Commander::add($db, $apid, (int)$allyData['slot'], 0, $xp);
        }
        $towerXpGain = \DieEwigen\Core\Commander::xpFromLosses($towerLosses, $xpScore($defRace));
        \DieEwigen\Core\Commander::addTower($db, (int)$targetId, $towerXpGain);
    } catch (\Throwable $e) {
        echo "[KT]  Kommandanten-Erfahrung nicht gespeichert (Migration 2026-12-28_commander_xp fehlt?): {$e->getMessage()}\n";
    }

    // ── 8. Recyclotron ───────────────────────────────────────────────────────
    // Nur das angegriffene Ziel, nur mit Recyclotron: recyclotron_rate % der
    // Baukosten seiner eigenen zerstörten Schiffe und Verteidigungsanlagen
    // (nach eigener Rasse) – je Ressource, ohne Tronic.
    $recycled = ['multiplex' => 0, 'dyharra' => 0, 'iradium' => 0, 'eternium' => 0];
    $recRate  = max(0.0, min(100.0, (float)($cfg['recyclotron_rate'] ?? 0))) / 100;
    $hasRecyclotron = in_array('recyclotron', array_column($buildings, 'building_type'), true);
    if ($hasRecyclotron && $recRate > 0) {
        foreach ([$ownShipLosses, $towerLosses] as $losses) {
            foreach ($losses as $unit => $lost) {
                if ($lost <= 0) continue;
                $cost = $techtree[$unit]['costs'][$defRace] ?? [];
                foreach (array_keys($recycled) as $r) {
                    $recycled[$r] += (int)floor((float)($cost[$r] ?? 0) * $lost * $recRate);
                }
            }
        }
        if (array_sum($recycled) > 0) {
            $db->execute(
                "UPDATE resources SET multiplex = multiplex + ?, dyharra = dyharra + ?,
                                      iradium = iradium + ?, eternium = eternium + ?
                  WHERE player_id = ?",
                [$recycled['multiplex'], $recycled['dyharra'], $recycled['iradium'], $recycled['eternium'], $targetId]
            );
        }
    }

    // ── 9. Kollektoren klauen bei Sieg – wie im Original nach Flottenpunkten ──
    // Anteil = Punktewert der Flotte VOR dem Kampf (Stück × score der eigenen Rasse) ÷
    // Summe aller Angreifer, abgerundet, begrenzt durch die eigenen überlebenden
    // Transmitter (de_2.0 kt_systemkampf: $atter_pkt / $atter_pktges). Früher zählte der
    // Angriffswert nach der EMP-Phase – wer stark gelähmt wurde, bekam trotz mehr FP weniger.
    // Abweichung vom Original: Rundungsreste und Anteile, für die Transmitter fehlen,
    // verfallen nicht, sondern gehen nach FP absteigend an Angreifer mit freien Transmittern.
    $stolenByIdx = array_fill(0, count($attackers), 0);
    if ($atkWins) {
        $stealPct   = (float)($cfg['collector_steal_pct'] ?? 15);
        $targetCols = (int)($db->fetchValue(
            "SELECT COALESCE(quantity,0) FROM collectors WHERE player_id=?", [$targetId]
        ) ?? 0);
        $maxSteal = (int)floor($targetCols * $stealPct / 100);

        $transLeft = [];   // Index → überlebende Transmitter
        $fpByIdx   = [];   // Index → Flottenpunkte vor dem Kampf
        foreach ($result['per_attacker'] as $i => $perAtt) {
            $transLeft[$i] = (int)($perAtt['survivors']['transmitterschiff'] ?? 0);
            $race = (string)($playerByIdx[$i]['race'] ?? 'eternal');
            $fp = 0.0;
            foreach (($attackers[$i]['fleet'] ?? []) as $k => $q) {
                $fp += (int)$q * (float)($techtree[$k]['race_stats'][$race]['score'] ?? $techtree[$k]['score'] ?? 0);
            }
            $fpByIdx[$i] = $fp;
        }
        $totalStolen = min($maxSteal, array_sum($transLeft));

        if ($totalStolen > 0) {
            $totalFp   = array_sum($fpByIdx);
            $remaining = $totalStolen;

            foreach ($result['per_attacker'] as $i => $perAtt) {
                if ($transLeft[$i] <= 0) continue;
                $share = $totalFp > 0
                    ? (int)floor($totalStolen * $fpByIdx[$i] / $totalFp)
                    : (int)floor($totalStolen / count($attackers));
                $stolenByIdx[$i] = min($share, $transLeft[$i], $remaining);
                $remaining -= $stolenByIdx[$i];
            }

            // Rest nach Flottenpunkten absteigend an Angreifer mit freien Transmittern
            if ($remaining > 0) {
                $order = array_keys($fpByIdx);
                usort($order, fn($a, $b) => $fpByIdx[$b] <=> $fpByIdx[$a] ?: $a <=> $b);
                foreach ($order as $i) {
                    if ($remaining <= 0) break;
                    $cap = $transLeft[$i] - $stolenByIdx[$i];
                    if ($cap > 0) {
                        $add = min($remaining, $cap);
                        $stolenByIdx[$i] += $add;
                        $remaining       -= $add;
                    }
                }
            }

            $totalStolenActual = array_sum($stolenByIdx);
            if ($totalStolenActual > 0) {
                $db->execute(
                    "UPDATE collectors SET quantity=GREATEST(0,quantity-?) WHERE player_id=?",
                    [$totalStolenActual, $targetId]
                );
                echo "[KT]  {$totalStolenActual} Kollektoren von Spieler #{$targetId} abgezogen.\n";
            }

            foreach ($stolenByIdx as $i => $myStolen) {
                if ($myStolen <= 0) continue;
                $fleetRow = $fleetByIdx[$i];
                $pid      = $fleetRow['player_id'];
                $db->execute(
                    "INSERT INTO collectors (player_id,quantity) VALUES(?,?) ON DUPLICATE KEY UPDATE quantity=quantity+?",
                    [$pid, $myStolen, $myStolen]
                );
                $db->execute(
                    "UPDATE ships SET quantity=GREATEST(0,quantity-?) WHERE player_id=? AND ship_type='transmitterschiff'",
                    [$myStolen, $pid]
                );
                // Zähler für die Fortschrittsbelohnung „Erbeute Kollektoren“
                try {
                    $db->execute("UPDATE players SET collectors_stolen = collectors_stolen + ? WHERE id = ?", [$myStolen, $pid]);
                    \DieEwigen\Core\AllianceProjects::jobCount($db, (int)$pid, 'steal_collectors', (int)$myStolen);
                } catch (\Throwable) {
                }
                $fShips = $updatedFleetJson[$fleetRow['id']] ?? (json_decode($fleetRow['ships_json'] ?? '{}', true) ?? []);
                $fShips['transmitterschiff'] = max(0, ($fShips['transmitterschiff'] ?? 0) - $myStolen);
                $db->execute("UPDATE fleets SET ships_json=? WHERE id=?", [json_encode($fShips), $fleetRow['id']]);
                $updatedFleetJson[$fleetRow['id']] = $fShips;
            }
        }
    }

    // ── 10. Überlebende Angreifer-Flotten heimschicken ────────────────────────
    $defSys = $db->fetchOne(
        "SELECT sec.number AS sn FROM systems sys JOIN sectors sec ON sec.id=sys.sector_id WHERE sys.player_id=?",
        [$targetId]
    );
    foreach ($result['per_attacker'] as $i => $perAtt) {
        $fleetRow  = $fleetByIdx[$i];
        $pid       = $fleetRow['player_id'];
        // Verwende updatedFleetJson damit geopferte Transmitterschiffe nicht wieder auftauchen
        $survivors = array_filter(
            $updatedFleetJson[$fleetRow['id']] ?? ($perAtt['survivors'] ?? []),
            fn($q) => $q > 0
        );

        if (empty($survivors)) {
            $db->execute("DELETE FROM fleets WHERE id=?", [$fleetRow['id']]);
            echo "[KT]  Angreifer-Flotte {$fleetRow['id']} vollständig vernichtet, gelöscht.\n";
        } else {
            $attSys = $db->fetchOne(
                "SELECT sec.number AS sn FROM systems sys JOIN sectors sec ON sec.id=sys.sector_id WHERE sys.player_id=?",
                [$pid]
            );
            $returnTime = calcReturnTime($survivors, (int)($attSys['sn'] ?? 1), (int)($defSys['sn'] ?? 1), $portalDb, (string)($playerByIdx[$i]['race'] ?? 'eternal'));
            $db->execute(
                "UPDATE fleets SET status='returning', mission='return', ships_json=?, arrives_in_ticks=?, ticks_total=? WHERE id=?",
                [json_encode($survivors), $returnTime, $returnTime, $fleetRow['id']]
            );
        }
    }

    // ── 10b. Kriegsartefakte (Original kt_systemkampf: Erfahrung aus Verlusten) ──
    // Je volle „verlorene Punkte pro Artefakt“ gibt es ein Kriegsartefakt; es liefert
    // dauerhaft Energie wie ein Kollektor (cron/wt.php). Verteidiger: Türme zählen mit.
    $unitScore = fn(string $k, string $race): float =>
        (float)($techtree[$k]['race_stats'][$race]['score'] ?? $techtree[$k]['score'] ?? 0);
    $lostPoints = function (array $losses, string $race) use ($unitScore): float {
        $sum = 0.0;
        foreach ($losses as $k => $q) $sum += (int)$q * $unitScore((string)$k, $race);
        return $sum;
    };
    $attLost = [];   // Index → verlorene Punkte
    foreach ($result['per_attacker'] as $i => $perAtt) {
        $attLost[$i] = $lostPoints($perAtt['losses'] ?? [], (string)($playerByIdx[$i]['race'] ?? 'eternal'));
    }
    $defLost = [];   // player_id → verlorene Punkte
    foreach ($defGroups as $gi => $g) {
        $gp = (int)($g['player_id'] ?? $targetId);
        $defLost[$gp] = ($defLost[$gp] ?? 0) + $lostPoints($perDef[$gi]['losses'] ?? [], (string)$g['race']);
    }
    $defLost[$targetId] = ($defLost[$targetId] ?? 0) + $lostPoints($towerLosses, $defRace);

    $warArtAtt = (float)($cfg['war_artifact_points_attacker'] ?? 500000);
    $warArtDef = (float)($cfg['war_artifact_points_defender'] ?? 450000);
    $attWarArt = [];
    $warArtByPlayer = [];
    foreach ($attLost as $i => $pts) {
        $attWarArt[$i] = $warArtAtt > 0 ? (int)floor($pts / $warArtAtt) : 0;
        $pid = (int)$fleetByIdx[$i]['player_id'];
        $warArtByPlayer[$pid] = ($warArtByPlayer[$pid] ?? 0) + $attWarArt[$i];
    }
    $defWarArt = [];
    foreach ($defLost as $pid => $pts) {
        $defWarArt[$pid] = $warArtDef > 0 ? (int)floor($pts / $warArtDef) : 0;
        $warArtByPlayer[$pid] = ($warArtByPlayer[$pid] ?? 0) + $defWarArt[$pid];
    }
    foreach ($warArtByPlayer as $pid => $n) {
        if ($n <= 0) continue;
        try {
            $db->execute("UPDATE players SET war_artifacts = war_artifacts + ? WHERE id = ?", [$n, $pid]);
            \DieEwigen\Core\AllianceProjects::jobCount($db, (int)$pid, 'war_artifacts', (int)$n);
            echo "[KT]  Spieler #{$pid} erhält {$n} Kriegsartefakt(e).\n";
        } catch (\Throwable $e) {
            echo "[KT]  Kriegsartefakte nicht gespeichert (Migration 2026-12-13_war_artifacts fehlt?): {$e->getMessage()}\n";
        }
    }

    // ── 11. Battle Report in DB speichern ────────────────────────────────────
    $winnerEnum = match($result['outcome']) {
        'attacker_wins'      => 'attacker',
        'mutual_destruction' => 'draw',
        default              => 'defender',
    };

    // Angreifer-Array für result_json (ein Eintrag pro Flotte)
    $attLossRate       = (float)($result['attacker']['loss_rate'] ?? 0);
    $attackersForReport = [];
    foreach ($result['per_attacker'] as $i => $perAtt) {
        $fleetRow  = $fleetByIdx[$i];
        $pid       = $fleetRow['player_id'];
        $attPlayer = $playerByIdx[$i];
        $attRace   = $attPlayer['race'] ?? 'eternal';
        $c = $db->fetchOne(
            "SELECT sec.number AS s, sys.system_number AS n FROM systems sys JOIN sectors sec ON sec.id=sys.sector_id WHERE sys.player_id=?",
            [$pid]
        );
        $attackersForReport[] = [
            'player_id'         => $pid,
            'player_name'       => $attPlayer['player_name'],
            'race'              => $attRace,
            'coord'             => $c ? $c['s'].':'.$c['n'] : '?:?',
            'fleet_before'      => $attackers[$i]['fleet'],
            // Beim Kollektorraub verbrauchte Transmitter zählen wie im Original als zerstört
            'losses'            => ($stolenByIdx[$i] ?? 0) > 0
                ? array_merge($perAtt['losses'] ?? [], ['transmitterschiff' =>
                      (int)($perAtt['losses']['transmitterschiff'] ?? 0) + (int)$stolenByIdx[$i]])
                : ($perAtt['losses'] ?? []),
            'survivors'         => $updatedFleetJson[$fleetRow['id']] ?? ($perAtt['survivors'] ?? []),
            'blocked'           => $result['attacker']['blocked'] ?? [],   // Gesamt (ältere Berichte)
            'blocked_own'       => $perAtt['blocked'] ?? [],
            'aw'                => (float)($perAtt['aw']       ?? 0),
            'total_hp'          => (float)($perAtt['total_hp'] ?? 0),
            'loss_rate'         => $attLossRate,
            'collectors_stolen' => $stolenByIdx[$i] ?? 0,
            'lost_points'       => $attLost[$i] ?? 0,
            'war_artifacts'     => $attWarArt[$i] ?? 0,
            'exp'               => $attXpGain[$i] ?? 0,
        ];
    }

    $defCoord = $db->fetchOne(
        "SELECT sec.number AS s, sys.system_number AS n FROM systems sys JOIN sectors sec ON sec.id=sys.sector_id WHERE sys.player_id=?",
        [$targetId]
    );

    $reportJson = json_encode([
        'outcome'   => $result['outcome'],
        'attackers' => $attackersForReport,
        'defender'  => [
            'player_id'    => $targetId,
            'player_name'  => $defPlayer['player_name'],
            'race'         => $defRace,
            'coord'        => $defCoord ? $defCoord['s'].':'.$defCoord['n'] : '?:?',
            'groups'       => array_map(fn($g, $gi) => [
                'race'         => $g['race'],
                'player_id'    => $g['player_id'] ?? $targetId,
                'player_name'  => $g['player_name'] ?? $defPlayer['player_name'],
                'coord'        => $g['coord'] ?? null,
                'fleet_before' => $g['fleet'],
                'losses'       => $perDef[$gi]['losses']    ?? [],
                'survivors'    => $perDef[$gi]['survivors'] ?? [],
                'blocked'      => $perDef[$gi]['blocked']   ?? [],
                'aw'           => (float)($perDef[$gi]['aw']       ?? 0),
                'total_hp'     => (float)($perDef[$gi]['total_hp'] ?? 0),
            ], $defGroups, array_keys($defGroups)),
            // Kriegsartefakte und verlorene Punkte je Verteidiger-Spieler (Ziel inkl. Türme)
            'war_artifacts' => $defWarArt,
            'lost_points'   => $defLost,
            'exp'           => $defXpGain,     // player_id → Flotten-Erfahrung
            'tower_exp'     => $towerXpGain,
            'fleet_before'  => $result['defender']['fleet_before'],
            'tower_before'  => $result['defender']['towers_before'] ?? $defTowers,
            'losses'        => $defLosses,
            'tower_losses'  => $towerLosses,
            'survivors'     => $result['defender']['survivors']      ?? [],
            'tower_survived'=> $result['defender']['tower_survivors'] ?? [],
            'blocked'       => $result['defender']['blocked']        ?? [],
            'aw'            => ($result['defender']['aw'] ?? 0) + ($result['defender']['tower_aw'] ?? 0),
            'total_hp'      => $result['defender']['total_hp']       ?? 0,
            'loss_rate'     => $result['defender']['loss_rate']      ?? 0,
            'shield_bonus'  => $result['defender']['shield_bonus']   ?? 0,
            'hp_loss_rate'  => $result['defender']['hp_loss_rate']   ?? 0,
            'tower_aw'      => $result['defender']['tower_aw']       ?? 0,
            'recycled'      => $recycled,
        ],
        'collectors_stolen' => array_sum($stolenByIdx),
        // Ablauf für „Kampf abspielen“ (immer gespeichert, Anzeige per Server-Option battle_replay)
        'replay'            => ['steps' => $result['replay'] ?? [], 'mode' => ($cfg['combat_fire_mode'] ?? 'chain') === 'spread' ? 'spread' : 'chain'],
        'techtree_snapshot' => array_map(fn($d) => [
            'name'       => $d['name'],
            'race_names' => $d['race_names'] ?? [],
            'category'   => $d['category'],
            'stats'      => $d['stats']      ?? [],
            'race_stats' => $d['race_stats'] ?? [],
        ], $techtree),
    ]);

    $firstFleet = $fleetByIdx[0] ?? [];
    $reportId   = $db->insert('battle_reports', [
        'attacker_id'       => $firstFleet['player_id'] ?? null,
        'defender_id'       => $targetId,
        'attacker_fleet_id' => $firstFleet['id']        ?? null,
        'defender_fleet_id' => null,
        'winner'            => $winnerEnum,
        'collectors_stolen' => array_sum($stolenByIdx),
        'result_json'       => $reportJson,
        'happened_at'       => date('Y-m-d H:i:s'),
    ]);

    // ── 12. Systemnachrichten ────────────────────────────────────────────────
    $outcomeText = match($result['outcome']) {
        'attacker_wins'      => '⚔ Angreifer siegt',
        'mutual_destruction' => '💀 Gegenseitige Vernichtung',
        default              => '🛡 Verteidiger hält stand',
    };
    $attRate = round($attLossRate, 1);
    $defRate = round(($result['defender']['loss_rate'] ?? 0), 1);
    $msgBody = "battle_report:{$reportId}";

    foreach ($attackers as $i => $att) {
        sendSystemMessage($db, $att['player']['id'], 'Kampfbericht', $msgBody, 'combat');
    }
    sendSystemMessage($db, $targetId, 'Es hat ein Kampf stattgefunden', $msgBody, 'combat');
    if (array_sum($recycled) > 0) {
        $recLabels = ['multiplex' => 'Multiplex', 'dyharra' => 'Dyharra', 'iradium' => 'Iradium', 'eternium' => 'Eternium'];
        $recLines  = [];
        foreach ($recycled as $r => $amount) {
            if ($amount > 0) $recLines[] = $recLabels[$r] . ': ' . number_format($amount, 0, ',', '.');
        }
        sendSystemMessage($db, $targetId, '♻ Recyclotron',
            "Dein Recyclotron hat die Trümmer des Kampfes verwertet und folgende Ressourcen zurückgewonnen:\n"
            . implode("\n", $recLines), 'combat');
    }
    foreach ($allyFleetMap as $allyData) {
        sendSystemMessage($db, $allyData['player_id'], 'Kampf – Verbündeter', $msgBody, 'combat');
    }

    // Push „Kampf stattgefunden“ (Mein Konto → Benachrichtigungen, nur Menschen mit Gerät)
    $ownLostOf = [];   // player_id → verlorene Einheiten
    foreach ($result['per_attacker'] as $i => $perAtt) {
        $p = (int)$fleetByIdx[$i]['player_id'];
        $ownLostOf[$p] = ($ownLostOf[$p] ?? 0) + array_sum(array_map('intval', $perAtt['losses'] ?? []));
    }
    foreach ($defGroups as $gi => $g) {
        $p = (int)($g['player_id'] ?? $targetId);
        $ownLostOf[$p] = ($ownLostOf[$p] ?? 0) + array_sum(array_map('intval', $perDef[$gi]['losses'] ?? []));
    }
    $ownLostOf[$targetId] = ($ownLostOf[$targetId] ?? 0) + array_sum(array_map('intval', $towerLosses));
    $attPids  = array_map(fn($a) => (int)$a['player']['id'], $attackers);
    $coordTxt = $defCoord ? $defCoord['s'] . ':' . $defCoord['n'] : '';
    \DieEwigen\Core\AttackNotify::queuePush($db, (string)$server['slug'], array_keys($ownLostOf), 'battle',
        function (int $p) use ($attPids, $result, $defPlayer, $coordTxt, $ownLostOf, $stolenByIdx, $fleetByIdx, $reportId, $server) {
            $isAtt = in_array($p, $attPids, true);
            $won   = $result['outcome'] === 'attacker_wins' ? $isAtt : ($result['outcome'] === 'mutual_destruction' ? null : !$isAtt);
            $res   = $won === null ? 'Gegenseitige Vernichtung' : ($won ? 'Sieg' : 'Niederlage');
            $stolen = 0;
            foreach ($stolenByIdx as $i => $n) if ((int)$fleetByIdx[$i]['player_id'] === $p) $stolen += (int)$n;
            $role = $isAtt ? 'Dein Angriff auf ' . $defPlayer['player_name']
                  : ($p === (int)$defPlayer['id'] ? 'Angriff auf dein System' : 'Deine Verteidigung bei ' . $defPlayer['player_name']);
            return [
                'title' => '⚔ Kampf bei ' . $coordTxt . ': ' . $res,
                'body'  => $role . ($coordTxt ? " ({$coordTxt})" : '') . ".\nVerloren: " . number_format($ownLostOf[$p] ?? 0, 0, ',', '.') . ' Einheiten'
                         . ($stolen > 0 ? ' · Kollektoren +' . number_format($stolen, 0, ',', '.') : '')
                         . (!$isAtt && $p === (int)$defPlayer['id'] && array_sum($stolenByIdx) > 0
                            ? ' · Kollektoren −' . number_format(array_sum($stolenByIdx), 0, ',', '.') : ''),
                'url'   => '/game/' . $server['slug'] . '/battle-report/' . $reportId,
            ];
        });

    $attNames = implode(', ', array_map(fn($a) => $a['player']['player_name'], $attackers));
    echo "[KT]  Kampf [{$attNames}] vs {$defPlayer['player_name']}: {$outcomeText} (Att: {$attRate}%, Def: {$defRate}%) Report ID: {$reportId}\n";
}

// =============================================================================
function loadConfig(\DieEwigen\Core\Database $db, int $serverId, \DieEwigen\Core\Database $portalDb): array
{
    $rows = $portalDb->fetchAll(
        "SELECT config_key, config_value FROM server_config WHERE server_id = ?",
        [$serverId]
    );
    $defaults = require ROOT . '/config/server_defaults.php';
    $cfg = $defaults;
    foreach ($rows as $r) {
        $cfg[$r['config_key']] = $r['config_value'];
    }
    return $cfg;
}

// =============================================================================
// Rückreisezeit nach Kampf berechnen – identische Logik wie MilitaryController::sendFleet().
// Sprungfeldbegrenzer-Modifier gelten nur beim Anflug, nicht beim Rückflug.
function calcReturnTime(array $survivors, int $attSectorNum, int $defSectorNum, \DieEwigen\Core\Database $portalDb, string $race = 'eternal'): int
{
    $secDiff = abs($attSectorNum - $defSectorNum);
    $distCategory = match(true) {
        $secDiff === 0  => 'near',
        $secDiff <= 2   => 'adjacent',
        default         => 'far',
    };

    // Ship-Stats aus Portal-DB laden (nur überlebende Typen)
    $shipKeys = array_keys(array_filter($survivors, fn($q) => (int)$q > 0));
    $shipStats = [];
    if ($shipKeys) {
        $ph   = implode(',', array_fill(0, count($shipKeys), '?'));
        $rows = $portalDb->fetchAll(
            "SELECT `key`, stats, race_stats FROM techtree_items WHERE category='ships' AND `key` IN ($ph)",
            $shipKeys
        );
        $rows = \DieEwigen\Core\UnitTemplates::overlay($rows);
        foreach ($rows as $r) {
            $st = json_decode($r['stats'] ?? '{}', true) ?: [];
            // Rassenspezifische Werte (Speed, Trägerkapazität) wie beim Hinflug (FleetDispatcher)
            $rs = json_decode($r['race_stats'] ?? '{}', true) ?: [];
            if (!empty($rs[$race]) && is_array($rs[$race])) {
                foreach (['speed', 'capacity', 'capacity_needed'] as $fk) {
                    if (isset($rs[$race][$fk])) $st[$fk] = $rs[$race][$fk];
                }
            }
            $shipStats[$r['key']] = $st;
        }
    }

    // Trägerkapazität: getragene Jäger zählen nicht für die Flottengeschwindigkeit
    $carrierCap = 0;
    foreach ($survivors as $skey => $qty) {
        if ($qty <= 0) continue;
        $cap = (int)($shipStats[$skey]['capacity'] ?? 0);
        if ($cap > 0) $carrierCap += (int)$qty * $cap;
    }
    $carriedJ = min((int)($survivors['jaeger'] ?? 0), $carrierCap);

    $defaultSpds = ['jaeger'=>2,'jagdboot'=>2,'zerstoerer'=>3,'kreuzer'=>3,'schlachtschiff'=>4,'bomber'=>3,'transmitterschiff'=>2,'traeger'=>4];
    $baseSpeed = 0;
    foreach ($survivors as $skey => $qty) {
        if ($qty <= 0) continue;
        if ($skey === 'jaeger' && $carriedJ >= $qty) continue; // vollständig getragen
        $spd = (int)($shipStats[$skey]['speed'] ?? 0);
        if ($spd === 0) $spd = $defaultSpds[$skey] ?? 3;
        if ($spd > $baseSpeed) $baseSpeed = $spd;
    }
    if ($baseSpeed === 0) $baseSpeed = 2;

    return match($distCategory) {
        'near'     => $baseSpeed,
        'adjacent' => $baseSpeed + 1,
        default    => $baseSpeed + 2,
    };
}

// =============================================================================
// Sektorflotten-Tick:
//  - ticks_remaining aller Sektorflotten dekrementieren
//  - outbound bei 0: einfacher Kampf gegen Sektorraumschiffe des Ziels;
//    Überlebende treten Rückreise an, totale Verluste werden gelöscht
//  - returning bei 0: Schiffe in den Heimatsektor zurückbuchen
function processSectorFleets(\DieEwigen\Core\Database $db): void
{
    // Tabelle existiert evtl. noch nicht auf alten Servern
    try {
        $db->execute(
            "UPDATE sector_fleets SET ticks_remaining = ticks_remaining - 1
             WHERE ticks_remaining > 0"
        );
        $arrived = $db->fetchAll("SELECT * FROM sector_fleets WHERE ticks_remaining <= 0");
    } catch (\Throwable $e) {
        return; // Migration noch nicht eingespielt
    }
    if (empty($arrived)) return;

    foreach ($arrived as $f) {
        $fid       = (int)$f['id'];
        $originId  = (int)$f['origin_sector_id'];
        $targetId  = (int)$f['target_sector_id'];
        $atkQty    = (int)$f['quantity'];

        if ($f['status'] === 'returning') {
            // Schiffe in den Heimatsektor zurückbuchen
            $db->execute(
                "INSERT INTO sector_ships (sector_id, quantity) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)",
                [$originId, $atkQty]
            );
            $db->execute("DELETE FROM sector_fleets WHERE id = ?", [$fid]);
            notifySectorLeadership($db, $originId, 'Sektorflotte zurück',
                "✓ {$atkQty} Sektorraumschiff(e) sind in den Heimatsektor zurückgekehrt.");
            echo "[KT]  Sektorflotte #{$fid} zurück: +{$atkQty} → Sektor {$originId}\n";
            continue;
        }

        // outbound → Kampf
        $defQty = (int)($db->fetchValue("SELECT quantity FROM sector_ships WHERE sector_id = ?", [$targetId]) ?? 0);

        // Einfacher Kampf: beide Seiten verlieren min(A, D).
        // Bleibt Anzahl >0 → diese Seite gewinnt; beide 0 → Patt.
        $losses    = min($atkQty, $defQty);
        $atkSurv   = $atkQty - $losses;
        $defSurv   = $defQty - $losses;

        // Verteidiger-Verluste verbuchen
        if ($losses > 0 && $defQty > 0) {
            $db->execute(
                "UPDATE sector_ships SET quantity = GREATEST(0, quantity - ?) WHERE sector_id = ?",
                [$losses, $targetId]
            );
        }

        $outcome = $atkSurv > 0 && $defSurv === 0
            ? 'attacker_wins'
            : ($defSurv > 0 && $atkSurv === 0 ? 'defender_wins' : 'draw');

        $originNum = (int)($db->fetchValue("SELECT number FROM sectors WHERE id = ?", [$originId]) ?? 0);
        $targetNum = (int)($db->fetchValue("SELECT number FROM sectors WHERE id = ?", [$targetId]) ?? 0);
        $outcomeText = match($outcome) {
            'attacker_wins'  => '⚔ Angreifer siegt',
            'defender_wins'  => '🛡 Verteidiger hält stand',
            default          => '⚖ Patt',
        };
        $body = "Sektorflotten-Kampf {$outcomeText}\n"
              . "Angreifer (Sektor {$originNum}): {$atkQty} → {$atkSurv} Schiff(e)\n"
              . "Verteidiger (Sektor {$targetNum}): {$defQty} → {$defSurv} Schiff(e)";

        // Artefakte im Zielsektor erobern, wenn Angreifer komplett durchbricht
        if ($outcome === 'attacker_wins') {
            $captured = captureSectorArtifacts($db, $targetId, $originId);
            if (!empty($captured)) {
                $names = implode(', ', array_map(fn($a) => '»'.$a.'«', $captured));
                $body .= "\nErbeutete Artefakte: {$names}";
            }
        }

        notifySectorLeadership($db, $originId, 'Sektorflotten-Kampf',  $body);
        notifySectorLeadership($db, $targetId, 'Sektorflotten-Kampf',  $body);

        echo "[KT]  Sektorflotte #{$fid}: Sektor {$originNum}({$atkQty}) vs Sektor {$targetNum}({$defQty}) → {$outcome}\n";

        if ($atkSurv > 0) {
            // Überlebende treten Rückreise an
            $tt = max(1, (int)$f['ticks_total']);
            $db->execute(
                "UPDATE sector_fleets
                 SET quantity = ?, status = 'returning', ticks_remaining = ?
                 WHERE id = ?",
                [$atkSurv, $tt, $fid]
            );
        } else {
            $db->execute("DELETE FROM sector_fleets WHERE id = ?", [$fid]);
        }
    }
}

// =============================================================================
// Verschiebt alle Sektorartefakte vom Zielsektor in den Origin-Sektor.
// Liefert die Liste der erbeuteten Artefakt-Namen zurück (für Kampfbericht).
// Spieler in beiden Sektoren bekommen eine Systemnachricht.
function captureSectorArtifacts(\DieEwigen\Core\Database $db, int $fromSector, int $toSector): array
{
    try {
        $artifacts = $db->fetchAll(
            "SELECT * FROM sector_artifacts WHERE sector_id = ?", [$fromSector]
        );
    } catch (\Throwable) {
        return []; // Tabelle existiert evtl. noch nicht
    }
    if (empty($artifacts)) return [];

    // Sektor 1 ist Startsektor und darf nie Träger eines Artefakts werden.
    // Falls eine Sektor-1-Flotte gewänne, würde das Artefakt im Quellsektor bleiben.
    $toNumber = (int)($db->fetchValue("SELECT number FROM sectors WHERE id = ?", [$toSector]) ?? 0);
    if ($toNumber === 1) return [];

    $portalDb = \DieEwigen\Core\Database::portal();
    $names    = [];

    foreach ($artifacts as $a) {
        $name = (string)$portalDb->fetchValue(
            "SELECT general_name FROM techtree_items WHERE category='sector_artifacts' AND `key` = ?",
            [$a['artifact_key']]
        );
        if ($name === '') $name = $a['artifact_key'];
        $names[] = $name;

        $db->execute(
            "UPDATE sector_artifacts SET sector_id = ?, ticks_in_sector = 0, last_jump_at = NOW() WHERE id = ?",
            [$toSector, $a['id']]
        );
        // Spieler in beiden Sektoren informieren — pausierte/gelöschte überspringen
        $msgFrom = "Das Artefakt »{$name}« wurde aus eurem Sektor entführt.";
        $msgTo   = "Eure Sektorflotte hat das Artefakt »{$name}« erbeutet.";
        $activeFilter = "vacation_started_at IS NULL
                         AND (vacation_until IS NULL OR vacation_until < NOW())
                         AND deletion_at IS NULL";
        foreach ($db->fetchAll("SELECT id FROM players WHERE sector_id = ? AND {$activeFilter}", [$fromSector]) as $p) {
            sendSystemMessage($db, (int)$p['id'], '✦ Artefakt verloren', $msgFrom, 'artifact');
        }
        foreach ($db->fetchAll("SELECT id FROM players WHERE sector_id = ? AND {$activeFilter}", [$toSector]) as $p) {
            sendSystemMessage($db, (int)$p['id'], '✨ Artefakt erbeutet', $msgTo, 'artifact');
        }
        echo "[KT]  Artefakt '{$a['artifact_key']}' erobert: Sektor {$fromSector} → {$toSector}\n";
    }

    return $names;
}

// =============================================================================
// Schickt eine Nachricht an SK und BK eines Sektors (falls gesetzt).
// Hält dieselbe Person beide Ämter, wird die Meldung nur einmal zugestellt.
function notifySectorLeadership(\DieEwigen\Core\Database $db, int $sectorId, string $subject, string $body): void
{
    $row = $db->fetchOne("SELECT commander_id, base_commander_id FROM sectors WHERE id = ?", [$sectorId]);
    if (!$row) return;
    $recipients = [];
    foreach (['commander_id', 'base_commander_id'] as $key) {
        $pid = (int)($row[$key] ?? 0);
        if ($pid > 0) $recipients[$pid] = true;
    }
    foreach (array_keys($recipients) as $pid) {
        sendSystemMessage($db, $pid, $subject, $body, 'sector');
    }
}

// =============================================================================
function sendSystemMessage(\DieEwigen\Core\Database $db, int $playerId, string $subject, string $body, string $type = 'system'): void
{
    $row = [
        'player_id' => $playerId,
        'type'      => $type,
        'subject'   => $subject,
        'body'      => $body,
        'sent_at'   => date('Y-m-d H:i:s'),
    ];
    try {
        $db->insert('messages', $row);
    } catch (\Throwable $e) {
        // Unbekannter Typ (alte ENUM-Spalte) darf den KT nicht abbrechen → als 'system' zustellen
        if ($type === 'system') throw $e;
        echo "[KT]  Warning: Nachrichtentyp '{$type}' abgelehnt, als 'system' gesendet\n";
        $db->insert('messages', ['type' => 'system'] + $row);
    }
}
