#!/usr/bin/env php
<?php
/**
 * DIE EWIGEN – Wirtschaftstick (WT)
 *
 * Cronjob: Intervall entsprechend wt_interval konfigurieren
 * Beispiel (jede Minute, Prüfung ob Tick fällig):
 *   * * * * * php /pfad/zum/projekt/cron/wt.php >> /pfad/logs/wt.log 2>&1
 *
 * Der Tick läuft nur wenn seit dem letzten Tick >= wt_interval Minuten vergangen sind.
 */

define('ROOT', dirname(__DIR__));
// Autoloader (PSR-4 wie cron.php): dieses Skript läuft als eigener Prozess
spl_autoload_register(function (string $class): void {
    if (!str_starts_with($class, 'DieEwigen\\')) return;
    $file = ROOT . '/src/' . str_replace('\\', '/', substr($class, strlen('DieEwigen\\'))) . '.php';
    if (is_file($file)) require_once $file;
});
require_once ROOT . '/src/Core/Database.php';
require_once ROOT . '/src/Core/Converters.php';
require_once ROOT . '/src/Core/Missions.php';
require_once ROOT . '/src/Models/Player.php';
require_once ROOT . '/src/Models/Techtree.php';

use DieEwigen\Core\Database;

$portalCfg = require ROOT . '/config/portal.php';
date_default_timezone_set($portalCfg['app']['timezone'] ?? 'Europe/Berlin');

$portalDb = Database::portal();
$servers  = $portalDb->fetchAll(
    "SELECT s.*, sc_wt.config_value AS wt_interval
     FROM servers s
     LEFT JOIN server_config sc_wt ON sc_wt.server_id = s.id AND sc_wt.config_key = 'wt_interval'
     WHERE s.status IN ('active','relocation') AND s.ticks_enabled = 1"
);

// cron.php übergibt den Slug des fälligen Servers – sonst bekämen alle Server
// bei jedem Aufruf einen WT (mehrfach pro Intervall bzw. im falschen Takt).
$onlySlug = $argv[1] ?? null;

foreach ($servers as $server) {
    if ($onlySlug !== null && $server['slug'] !== $onlySlug) continue;
    \DieEwigen\Core\UnitTemplates::useServer((int)$server['id']);   // Schiffs-/Turmwerte der Server-Vorlage
    $wtMinutes = max(1, (int)($server['wt_interval'] ?? 60));
    $db = Database::named($server['db_name']);

    // Timing wird vom Master-Cron (cron.php) gesteuert

    $start = microtime(true);
    echo "[WT] Server: {$server['name']} – " . date('Y-m-d H:i:s') . "\n";

    try {
        runWT($db, $server, $portalDb);
    } catch (\Throwable $e) {
        echo "[WT] FEHLER: " . $e->getMessage() . "\n";
        // Was bis zum Abbruch passiert ist, soll der Spieler trotzdem erfahren
        try { flushSystemMessages($db); } catch (\Throwable) {}
        continue;
    }

    $ms = round((microtime(true) - $start) * 1000);

    // Letzte Tick-Nummer ermitteln
    $lastNum = (int)$db->fetchValue("SELECT COALESCE(MAX(tick_number),0) FROM tick_log WHERE type='wt'");
    $db->insert('tick_log', [
        'type'        => 'wt',
        'tick_number' => $lastNum + 1,
        'executed_at' => date('Y-m-d H:i:s'),
        'duration_ms' => $ms,
    ]);
    echo "[WT] Fertig in {$ms}ms\n";
}

// =============================================================================
function runWT(\DieEwigen\Core\Database $db, array $server, \DieEwigen\Core\Database $portalDb): void
{
    $cfg = loadConfig($db, $server['id'], $portalDb);

    // Laufzeit je Phase (steht in der Ausgabe → Admin → Server → Log)
    $phT   = microtime(true);
    $phLog = [];
    $mark  = function (string $label) use (&$phT, &$phLog): void {
        $now = microtime(true);
        $phLog[] = $label . ' ' . (int)round(($now - $phT) * 1000) . 'ms';
        $phT = $now;
    };

    // Auto-Migration: optionale Spalten sicherstellen, damit der Cron auch auf
    // älteren Servern ohne diese Spalten funktioniert. Nur wenn etwas fehlt –
    // vorher liefen die 8 DDL-Befehle (inkl. ALTER auf techtree_items) bei jedem WT.
    if (!wtSchemaComplete($db, $portalDb)) {
        foreach ([
            "ALTER TABLE players ADD COLUMN IF NOT EXISTS vacation_started_at DATETIME DEFAULT NULL",
            "ALTER TABLE players ADD COLUMN IF NOT EXISTS deletion_at DATETIME DEFAULT NULL",
            "ALTER TABLE players ADD COLUMN IF NOT EXISTS deletion_relocated TINYINT(1) NOT NULL DEFAULT 0",
            "ALTER TABLE players ADD COLUMN IF NOT EXISTS vacation_inactive TINYINT(1) NOT NULL DEFAULT 0",
            "CREATE TABLE IF NOT EXISTS `sector_fleets` (
                `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `origin_sector_id` INT UNSIGNED NOT NULL,
                `target_sector_id` INT UNSIGNED NOT NULL,
                `quantity`         INT UNSIGNED NOT NULL,
                `status`           ENUM('outbound','returning') NOT NULL DEFAULT 'outbound',
                `ticks_remaining`  SMALLINT UNSIGNED NOT NULL,
                `ticks_total`      SMALLINT UNSIGNED NOT NULL,
                `launched_by`      INT UNSIGNED DEFAULT NULL,
                `launched_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_origin` (`origin_sector_id`),
                KEY `idx_target` (`target_sector_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `sector_artifacts` (
                `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `artifact_key`    VARCHAR(64)  NOT NULL,
                `sector_id`       INT UNSIGNED NOT NULL,
                `ticks_in_sector` INT UNSIGNED NOT NULL DEFAULT 0,
                `spawned_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `last_jump_at`    DATETIME     DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_artifact_key` (`artifact_key`),
                KEY `idx_sector` (`sector_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ] as $alter) {
            try { $db->execute($alter); } catch (\Throwable) {}
        }

        // Portal-seitige ENUM-Erweiterung für Artefakte (idempotent, ignoriert Fehler).
        try {
            $portalDb->execute(
                "ALTER TABLE techtree_items MODIFY COLUMN `category`
                 ENUM('buildings','research','ships','defenses','intel','sector_buildings','sector_artifacts') NOT NULL"
            );
            $portalDb->execute(
                "ALTER TABLE techtree_categories MODIFY COLUMN `type`
                 ENUM('buildings','research','ships','defenses','intel','sector_buildings','sector_artifacts') NOT NULL"
            );
            $portalDb->execute(
                "INSERT IGNORE INTO techtree_categories (`type`,`key`,`label`,`color`,`sort_order`,`active`)
                 VALUES ('sector_artifacts','general','Allgemein','var(--gold)',1,1)"
            );
        } catch (\Throwable) {}
    }
    $mark('Schema');

    // 0. Inaktive Accounts → Urlaubsmodus (sofort beendbar) + Sektor 1
    processInactivePlayers($db, $cfg);
    $mark('Inaktive');

    // Pausierte Spieler (manueller Urlaub, befristeter Urlaub oder Löschmodus)
    // bekommen weder Ressourcen noch Baufortschritt.
    $pauseFilter = "(vacation_started_at IS NOT NULL"
                 . " OR (vacation_until IS NOT NULL AND vacation_until > NOW())"
                 . " OR deletion_at IS NOT NULL)";

    // 1. Bauwarteschlange: ticks_remaining dekrementieren — pausierte Spieler überspringen
    $db->execute(
        "UPDATE build_queue SET ticks_remaining = ticks_remaining - 1
         WHERE ticks_remaining > 0
           AND player_id NOT IN (SELECT id FROM players WHERE {$pauseFilter})"
    );

    // 2. Fertige Einträge verbuchen
    $done = $db->fetchAll("SELECT * FROM build_queue WHERE ticks_remaining = 0");
    if (!empty($done)) {
        echo "[WT]  Fertige Einträge: " . implode(', ', array_map(fn($d) => $d['type'].'×'.$d['quantity'], $done)) . "\n";
    }

    // Kollektoren pro Spieler zusammenfassen für eine gemeinsame Meldung
    $collectorsByPlayer = [];
    $nonCollectors      = [];
    foreach ($done as $item) {
        if ($item['type'] === 'collector') {
            $pid = $item['player_id'];
            $collectorsByPlayer[$pid] = ($collectorsByPlayer[$pid] ?? 0) + (int)$item['quantity'];
        } else {
            $nonCollectors[] = $item;
        }
    }
    // Kollektoren als Einzel-Batch pro Spieler verbuchen
    foreach ($collectorsByPlayer as $pid => $totalQty) {
        processFinished($db, [
            'player_id' => $pid,
            'type'      => 'collector',
            'item_type' => 'collector',
            'quantity'  => $totalQty,
        ], $cfg);
    }
    // Alles andere einzeln
    foreach ($nonCollectors as $item) {
        processFinished($db, $item, $cfg);
    }
    $db->execute("DELETE FROM build_queue WHERE ticks_remaining = 0");
    $mark('Bauschleife');

    // 2b. Sektor-Bauschleife verarbeiten (Sektorgebäude/Schiffe/Sonden)
    processSectorQueue($db);

    // 2c. Handel: eingetroffene Schiffslieferungen + abgelaufene Anbote
    processTradeDeliveries($db);
    processTradeExpirations($db);
    $mark('Sektor/Handel');

    // 2d. Missionen laufen seit 08.12.2026 im KT (cron/kt.php)

    // 3a. Sektorartefakte: Sprung-Logik & passive Bonus-Ressourcen vor processPlayerWT,
    //     damit der Kollektor-Output-Bonus beim Wandler-Schritt schon greift.
    $artifactSectorBonus = processSectorArtifactsPhase1($db, $cfg, $portalDb);
    $mark('Artefakte');

    // 3b. Kollektoren → Energie → Wandler → Ressourcen — pausierte Spieler ausschließen
    $players = $db->fetchAll(
        "SELECT * FROM players
         WHERE vacation_started_at IS NULL
           AND (vacation_until IS NULL OR vacation_until < NOW())
           AND deletion_at IS NULL"
    );
    // Geheimdienst-Sabotage „Kollektoren“: −sab_collector_malus Energie je Kollektor (Original: 6)
    $sabotaged = \DieEwigen\Core\Intel::activeAll($db, (int)$db->fetchValue("SELECT COALESCE(MAX(tick_number),0) FROM tick_log WHERE type='wt'"));
    $sabMalus  = \DieEwigen\Core\Intel::sabotageParams('collector', $cfg)['effect'];
    processIncome($db, $players, $cfg, $artifactSectorBonus['collector_pct'] ?? [], $sabotaged, $sabMalus);
    $mark('Ertrag');

    // 3c. Kollektor-Spawn-Effekte (würfeln pro Spieler im Sektor)
    processSectorArtifactsPhase2($db, $cfg, $artifactSectorBonus, $players);

    // 4. Zufallsgeschenke (Tronic, Kollektor, Agent) — unabhängige Rolls pro Spieler
    distributeRandomGifts($db, $players, $cfg);
    $mark('Geschenke');

    // 4b. Account-Löschmodus: Sektor-1-Move nach 1 Tag, Komplettlöschung nach 7 Tagen
    processAccountDeletions($db, $portalDb, (int)$server['id']);
    $mark('Löschmodus');

    // 5. Punkte für alle Spieler neu berechnen (sauber, nicht kumulativ). Vor dem
    //    Sektoraufstieg, damit dieser die Punkte inkl. der Bauten dieses WT sieht.
    recalcAllPoints($db, $cfg, $portalDb);
    $mark('Punkte');

    // 6. Sektor-Aufstieg prüfen
    markPlayersForRelocation($db, $cfg);

    // 7. Spielerzahlen pro Sektor aktualisieren
    $db->execute(
        "UPDATE sectors s SET player_count =
         (SELECT COUNT(*) FROM players p WHERE p.sector_id = s.id)"
    );

    // 8. Siegbedingung prüfen
    checkVictory($db, $cfg, $portalDb, (int)$server['id']);
    $mark('Umzug/Sieg');

    flushSystemMessages($db);
    $mark('Nachrichten');
    echo "[WT]  Phasen: " . implode(' · ', $phLog) . "\n";
}

// =============================================================================
function processFinished(\DieEwigen\Core\Database $db, array $item, array $cfg): void
{
    $pid = $item['player_id'];
    $qty = (int)$item['quantity'];

    switch ($item['type']) {
        case 'collector':
            // Kollektoren zum Spieler hinzufügen
            $db->execute(
                "INSERT INTO collectors (player_id, quantity) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE quantity = quantity + ?",
                [$pid, $qty, $qty]
            );
            // Systemnachricht
            sendSystemMessage($db, $pid, 'Kollektor fertig',
                "{$qty} Kollektor(en) wurden erfolgreich fertiggestellt.");
            break;

        case 'building':
            $db->execute(
                "INSERT INTO buildings (player_id, building_type, level) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE level = level + 1",
                [$pid, $item['item_type']]
            );
            $playerRace = wtPlayerRace($db, (int)$pid);
            $bldName    = getTechName($item['item_type'], 'buildings', $playerRace);
            sendSystemMessage($db, $pid, 'Gebäude fertig',
                "✓ {$bldName} wurde erfolgreich errichtet.");
            // Neuer Wandler: Energieverteilung nach den Regeln prüfen (erster/einziger
            // Wandler = 100 %, weitere ändern die bestehende Verteilung nicht)
            if (in_array($item['item_type'], array_merge(...array_values(\DieEwigen\Core\Converters::BUILDINGS)), true)) {
                \DieEwigen\Core\Converters::normalize($db, (int)$pid);
            }
            break;

        case 'research':
            $db->execute(
                "INSERT INTO research (player_id, research_type, level) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE level = level + 1",
                [$pid, $item['item_type']]
            );
            $playerRace = wtPlayerRace($db, (int)$pid);
            $resName    = getTechName($item['item_type'], 'research', $playerRace);
            sendSystemMessage($db, $pid, 'Forschung abgeschlossen',
                "✓ {$resName} wurde erfolgreich erforscht.");
            break;

        case 'ship':
            $db->execute(
                "INSERT INTO ships (player_id, ship_type, quantity) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE quantity = quantity + ?",
                [$pid, $item['item_type'], $qty, $qty]
            );
            // Schiffe in Heimatflotte (slot 0)
            $fleet = $db->fetchOne("SELECT id, ships_json FROM fleets WHERE player_id = ? AND slot_number = 0", [$pid]);
            if ($fleet) {
                $ships = json_decode($fleet['ships_json'] ?: '{}', true);
                $ships[$item['item_type']] = ($ships[$item['item_type']] ?? 0) + $qty;
                $db->execute("UPDATE fleets SET ships_json = ? WHERE id = ?",
                    [json_encode($ships), $fleet['id']]);
            }
            break;

        case 'defense':
            $db->execute(
                "INSERT INTO defenses (player_id, defense_type, quantity) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE quantity = quantity + ?",
                [$pid, $item['item_type'], $qty, $qty]
            );
            break;

        case 'probe':
            try {
                $db->execute(
                    "INSERT INTO intel_probes (player_id, quantity) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE quantity = quantity + ?",
                    [$pid, $qty, $qty]
                );
                sendSystemMessage($db, $pid, 'Sonden fertig',
                    "{$qty} Sonde(n) einsatzbereit.");
                echo "[WT]  Sonden: +{$qty} für Spieler {$pid}\n";
            } catch (\Throwable $e) {
                echo "[WT]  FEHLER Sonden: " . $e->getMessage() . "\n";
            }
            break;

        case 'agent':
            try {
                $db->execute(
                    "INSERT INTO intel_agents (player_id, quantity) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE quantity = quantity + ?",
                    [$pid, $qty, $qty]
                );
                sendSystemMessage($db, $pid, 'Agenten ausgebildet',
                    "{$qty} Agent(en) sind einsatzbereit.");
                echo "[WT]  Agenten: +{$qty} für Spieler {$pid}\n";
            } catch (\Throwable $e) {
                echo "[WT]  FEHLER Agenten: " . $e->getMessage() . "\n";
            }
            break;
    }
}

// =============================================================================
// Ertrag aller (nicht pausierten) Spieler: Gebäude, Kollektoren und Wandler werden mit je
// EINER Abfrage für alle geladen, die Gutschrift läuft als Mehrzeilen-Upsert. Vorher
// 5–6 Abfragen je Spieler (bei vielen Spielern der größte Teil der WT-Laufzeit).
function processIncome(\DieEwigen\Core\Database $db, array $players, array $cfg, array $boostBySector,
                       array $sabotaged, float $sabMalus): void
{
    if (!$players) return;
    $in = implode(',', array_map(fn($p) => (int)$p['id'], $players));

    $buildings = [];
    foreach ($db->fetchAll("SELECT player_id, building_type FROM buildings WHERE player_id IN ({$in})") as $r) {
        $buildings[(int)$r['player_id']][$r['building_type']] = true;
    }
    $collectors = [];
    foreach ($db->fetchAll("SELECT player_id, quantity FROM collectors WHERE player_id IN ({$in})") as $r) {
        $collectors[(int)$r['player_id']] = (int)$r['quantity'];
    }
    $converters = [];
    foreach ($db->fetchAll("SELECT player_id, active_resource, energy_share, type FROM converters WHERE player_id IN ({$in})") as $r) {
        $converters[(int)$r['player_id']][] = $r;
    }

    $rows = [];
    foreach ($players as $p) {
        $pid = (int)$p['id'];
        $u = calcPlayerIncome($db, $p, $cfg,
            $buildings[$pid] ?? [], $collectors[$pid] ?? 0, $converters[$pid] ?? [],
            (float)($boostBySector[$p['sector_id']] ?? 0),
            isset($sabotaged[$pid]['collector']) ? $sabMalus : 0.0);
        if ($u) $rows[] = [$pid, $u['multiplex'] ?? 0, $u['dyharra'] ?? 0, $u['iradium'] ?? 0, $u['eternium'] ?? 0];
    }

    // Fehlende resources-Zeile wird mit dem Ertrag angelegt (wie vorher: 0 + Ertrag)
    foreach (array_chunk($rows, 500) as $chunk) {
        $db->execute(
            "INSERT INTO resources (player_id, multiplex, dyharra, iradium, eternium) VALUES "
            . implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?)'))
            . " ON DUPLICATE KEY UPDATE multiplex = multiplex + VALUES(multiplex), dyharra = dyharra + VALUES(dyharra),
                                        iradium = iradium + VALUES(iradium), eternium = eternium + VALUES(eternium)",
            array_merge(...$chunk)
        );
    }
}

/** Ertrag eines Spielers für diesen WT: ['multiplex' => x, …] (leer = nichts). */
function calcPlayerIncome(\DieEwigen\Core\Database $db, array $player, array $cfg, array $bldBuilt, int $collectorCount,
                          array $converterRows, float $collectorBoostPct = 0.0, float $collectorMalus = 0.0): array
{
    $pid = $player['id'];
    $updates = [];

    // 1. Grundertrag
    foreach (['multiplex','dyharra','iradium','eternium'] as $res) {
        $base = (float)($cfg["base_income_{$res}"] ?? 0);
        if ($base > 0) $updates[$res] = ($updates[$res] ?? 0) + $base;
    }

    // 2. Handelsboni (Gebäude prüfen)
    foreach (['multiplex','dyharra','iradium','eternium'] as $res) {
        // Börse und Gilde sind additiv - beide geben Bonus wenn gebaut
        if (isset($bldBuilt['planetare_boerse'])) {
            $updates[$res] = ($updates[$res] ?? 0) + (float)($cfg["trade_bonus_boerse_{$res}"] ?? 0);
        }
        if (isset($bldBuilt['weltraumhandelsgilde'])) {
            $updates[$res] = ($updates[$res] ?? 0) + (float)($cfg["trade_bonus_gilde_{$res}"] ?? 0);
        }
    }

    // 3. Kollektoren → Energie → Wandler → Ressourcen
    // Kriegsartefakte: fester Energiestrom je Artefakt (Original sv_kriegsartefaktertrag),
    // ohne Sektorartefakt-Boost und ohne Sabotage-Malus
    $warEnergy = (int)($player['war_artifacts'] ?? 0) * max(0.0, (float)($cfg['war_artifact_energy_per_wt'] ?? 100));

    if ($collectorCount > 0 || $warEnergy > 0) {
        $energyPerWt = max(0.0, (float)($cfg['collector_energy_per_wt'] ?? 10) - $collectorMalus);
        $totalEnergy = $collectorCount * $energyPerWt;
        // Sektorartefakt-Boost (additiv in %): wandelt 15 → Faktor 1.15
        if ($collectorBoostPct > 0) {
            $totalEnergy *= (1.0 + $collectorBoostPct / 100.0);
        }
        $totalEnergy += $warEnergy;

        // Gültige Verteilung (heilt doppelte/fehlende Zeilen, Standard 100 % M)
        $converters = [];
        foreach (\DieEwigen\Core\Converters::normalize($db, (int)$pid, $bldBuilt, $converterRows) as $res => $share) {
            if ($share > 0) $converters[] = ['active_resource' => $res, 'energy_share' => $share];
        }

        // Wandler-Typ pro Ressource aus Gebäuden bestimmen
        $wandlerType = [
            'multiplex' => isset($bldBuilt['hochleistungsumwandler_m']) ? 'advanced' : (isset($bldBuilt['umwandler_m']) ? 'standard' : 'none'),
            'dyharra'   => isset($bldBuilt['hochleistungsumwandler_d']) ? 'advanced' : (isset($bldBuilt['umwandler_d']) ? 'standard' : 'none'),
            'iradium'   => isset($bldBuilt['hochleistungsumwandler_i']) ? 'advanced' : (isset($bldBuilt['umwandler_i']) ? 'standard' : 'none'),
            'eternium'  => isset($bldBuilt['hochleistungsumwandler_e']) ? 'advanced' : (isset($bldBuilt['umwandler_e']) ? 'standard' : 'none'),
        ];

        foreach ($converters as $conv) {
            $res   = $conv['active_resource'];
            $type  = $wandlerType[$res] ?? 'none';
            if ($type === 'none') continue;

            $share    = (float)$conv['energy_share'];
            $energy   = $totalEnergy * $share;
            $ratioKey = $type === 'advanced'
                ? "converter_adv_ratio_{$res}"
                : "converter_ratio_{$res}";
            $ratio = (float)($cfg[$ratioKey] ?? 2);
            if ($ratio <= 0) continue;

            $produced = $energy / $ratio;
            if ($produced > 0) {
                $updates[$res] = ($updates[$res] ?? 0) + $produced;
            }
        }
    }

    return $updates;
}


// =============================================================================
// Zufallsgeschenke pro WT: Tronic, Kollektor, Agent — drei unabhängige Rolls
// pro Spieler. Tronic-Menge skaliert logarithmisch mit dem Rundenalter:
// bei WT 1 ≈ 2, bei 1000 ≈ 7, bei 30k+ erreicht sie die harte Obergrenze 10.
function distributeRandomGifts(\DieEwigen\Core\Database $db, array $players, array $cfg): void
{
    // Sektor 1 (Startsektor/Verbannung) bekommt keine Zufallsereignisse
    // (über systems, das ist die maßgebliche Position des Systems)
    $inSector1 = array_flip(array_map('intval', array_column($db->fetchAll(
        "SELECT sys.player_id FROM systems sys JOIN sectors sec ON sec.id = sys.sector_id WHERE sec.number = 1"
    ), 'player_id')));
    $players = array_values(array_filter($players, fn($p) => !isset($inSector1[(int)$p['id']])));
    if (empty($players)) return;

    // Aktuelles Rundenalter (vorheriger Tick — der aktuelle wird erst nach runWT() geloggt)
    $wt = (int)$db->fetchValue("SELECT COALESCE(MAX(tick_number),0) FROM tick_log WHERE type='wt'");
    $wt = max(1, $wt);

    // ── Tronic ────────────────────────────────────────────────────────────
    $tronicChance = (float)($cfg['tronic_chance'] ?? 0.05);
    $tronicMin    = max(1, (int)($cfg['tronic_min'] ?? 1));
    // Logarithmische Skala: round(log10(WT+10) * 2.3), in [tronicMin, 10] gekappt.
    $tronicCap    = max($tronicMin, min(10, (int)round(log10($wt + 10) * 2.3)));

    $tronicTexts = [
        'In einem Asteroidenfeld hast du {n} Tronic gefunden.',
        'Bei einer Razzia hast du {n} Tronic konfisziert.',
        'Ein havariiertes Frachtraumschiff enthielt {n} Tronic.',
        'Deine Sensoren entdeckten {n} Tronic in einem Trümmerfeld.',
        'Beim Scannen eines Anomaliefeldes wurden {n} Tronic gesichert.',
        'Ein anonymer Informant lieferte dir {n} Tronic.',
        'Im Wrack einer alten Raumstation fandest du {n} Tronic.',
        'Deine Scouts bargen {n} Tronic aus einem treibenden Container.',
        'Ein Handelskonvoi hinterließ {n} Tronic als Wegzoll.',
        'Quantenfluktuationen materialisierten {n} Tronic in deinem Lager.',
        'Ein abgestürzter Satellit barg {n} Tronic in seinem Inneren.',
        'Deine Bergungsdrohnen fanden {n} Tronic in den Tiefen des Alls.',
        'Ein kosmisches Ereignis hinterließ {n} Tronic in deiner Umlaufbahn.',
        'Schmuggler hinterließen {n} Tronic bei einer überstürzten Flucht.',
        'Bei Wartungsarbeiten an deinen Anlagen wurden {n} Tronic entdeckt.',
    ];

    // ── Kollektor ─────────────────────────────────────────────────────────
    $colChance = (float)($cfg['gift_collector_chance'] ?? 0.01);
    $colMin    = max(1, (int)($cfg['gift_collector_min'] ?? 1));
    $colMax    = max($colMin, (int)($cfg['gift_collector_max'] ?? 2));

    $colTexts = [
        'Ein treibender Kollektor wurde in deinen Orbit gezogen — {n} Stück gewonnen.',
        'Schiffbrüchige hinterließen {n} funktionsfähige Kollektoren.',
        'Aus den Trümmern einer alten Raumstation wurden {n} Kollektoren geborgen.',
        'Eine Wartungscrew aktivierte {n} verlassene Kollektoren in deinem Sektor.',
        'Ein Bergungsschiff übergab dir {n} reparierte Kollektoren.',
    ];

    // ── Agent ─────────────────────────────────────────────────────────────
    $agChance = (float)($cfg['gift_agent_chance'] ?? 0.005);
    $agMin    = max(1, (int)($cfg['gift_agent_min'] ?? 1));
    $agMax    = max($agMin, (int)($cfg['gift_agent_max'] ?? 1));

    $agTexts = [
        'Ein abgesprungener Doppelagent stellt sich in deine Dienste — {n} Agent(en).',
        'Aus dem Hyperfunkrauschen meldeten sich {n} verlorene Operative.',
        'Ein Konvoi schmuggelte dir {n} ausgebildete Agent(en) zu.',
        'Deine Geheimdienstkontakte rekrutierten überraschend {n} Agent(en).',
        'Aus dem Schatten der gegnerischen Linien überlief(en) {n} Agent(en).',
    ];

    foreach ($players as $p) {
        $pid = $p['id'];

        // Tronic
        if (mt_rand(0, 10000) / 10000 <= $tronicChance) {
            $amount = mt_rand($tronicMin, $tronicCap);
            $db->execute("UPDATE resources SET tronic = tronic + ? WHERE player_id = ?", [$amount, $pid]);
            $msg = str_replace('{n}', (string)$amount, $tronicTexts[array_rand($tronicTexts)]);
            sendSystemMessage($db, $pid, 'Tronic gefunden', $msg, 'tronic');
        }

        // Kollektor
        if ($colChance > 0 && mt_rand(0, 10000) / 10000 <= $colChance) {
            $amount = mt_rand($colMin, $colMax);
            $db->execute(
                "INSERT INTO collectors (player_id, quantity) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)",
                [$pid, $amount]
            );
            $msg = str_replace('{n}', (string)$amount, $colTexts[array_rand($colTexts)]);
            sendSystemMessage($db, $pid, 'Kollektor gefunden', $msg, 'collector');
        }

        // Agent
        if ($agChance > 0 && mt_rand(0, 10000) / 10000 <= $agChance) {
            $amount = mt_rand($agMin, $agMax);
            $db->execute(
                "INSERT INTO intel_agents (player_id, quantity) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)",
                [$pid, $amount]
            );
            $msg = str_replace('{n}', (string)$amount, $agTexts[array_rand($agTexts)]);
            sendSystemMessage($db, $pid, 'Agent gewonnen', $msg, 'agent');
        }
    }
}

// =============================================================================
// Sektorartefakte Phase 1 (vor processPlayerWT):
//  - Spawnen wenn Rundenalter erreicht und Artefakt noch nicht im Spiel
//  - Sprung-Logik (zufälliger Sektor, Wahrscheinlichkeit steigt nach Mindestaufenthalt)
//  - Bonus-Ressourcen direkt verbuchen (resource-Effekt)
//  - Kollektor-Boost-Map zurückgeben → wird in processPlayerWT angewendet
//
// Rückgabe: ['collector_pct' => [sector_id => pct], 'collector_spawn' => [sector_id => chance], 'instances' => [...]]
function processSectorArtifactsPhase1(\DieEwigen\Core\Database $db, array $cfg, \DieEwigen\Core\Database $portalDb): array
{
    $empty = ['collector_pct' => [], 'collector_spawn' => [], 'instances' => []];

    if (empty($cfg['artifact_enabled'])) return $empty;

    $wt = (int)$db->fetchValue("SELECT COALESCE(MAX(tick_number),0) FROM tick_log WHERE type='wt'");
    $minAge = (int)($cfg['artifact_min_round_age'] ?? 100);
    if ($wt < $minAge) return $empty;

    $minTicks = max(1, (int)($cfg['artifact_min_ticks_in_sector'] ?? 20));
    $jumpInc  = max(0.0, (float)($cfg['artifact_jump_chance_per_tick'] ?? 0.03));

    // Verfügbare Artefakt-Definitionen aus dem Techtree
    $defs = $portalDb->fetchAll(
        "SELECT `key`, general_name, effects FROM techtree_items
         WHERE category='sector_artifacts' AND active=1"
    );
    if (empty($defs)) return $empty;
    $defsByKey = array_column($defs, null, 'key');

    // Sektoren (ohne Startsektor 1, dort spielen NPCs/Neueinsteiger)
    $sectors = $db->fetchAll("SELECT id, number FROM sectors WHERE number > 1");
    if (empty($sectors)) return $empty;
    $sectorIds = array_column($sectors, 'id');

    // ── Sicherheitsnetz: Artefakte aus Sektor 1 zwangs-umziehen ──
    // Sollte ein Artefakt aus Altdaten oder einem Bug in Sektor 1 hängen,
    // wird es hier sofort in einen zufälligen anderen Sektor verschoben.
    $startSectorId = (int)$db->fetchValue("SELECT id FROM sectors WHERE number = 1 LIMIT 1");
    if ($startSectorId > 0) {
        $stuck = $db->fetchAll("SELECT * FROM sector_artifacts WHERE sector_id = ?", [$startSectorId]);
        foreach ($stuck as $s) {
            $target = $sectorIds[array_rand($sectorIds)];
            $db->execute(
                "UPDATE sector_artifacts SET sector_id = ?, ticks_in_sector = 0, last_jump_at = NOW() WHERE id = ?",
                [$target, $s['id']]
            );
            $def = $defsByKey[$s['artifact_key']] ?? null;
            $name = $def['general_name'] ?? $s['artifact_key'];
            notifySectorPlayers($db, $target, '✨ Artefakt erschienen',
                "Das Artefakt »{$name}« ist in eurem Sektor materialisiert.", 'artifact');
            echo "[WT] Artefakt '{$s['artifact_key']}' aus Sektor 1 nach {$target} verschoben (Startsektor-Schutz)\n";
        }
    }

    // ── Mehrfach-Belegung auflösen: ein Sektor darf nur ein Artefakt halten ──
    // Wird typischerweise durch eine Sektorflotten-Eroberung erzeugt (captureSectorArtifacts).
    // Wir würfeln pro betroffenem Sektor eines der Artefakte raus.
    $dupRows = $db->fetchAll(
        "SELECT sector_id FROM sector_artifacts GROUP BY sector_id HAVING COUNT(*) > 1"
    );
    foreach ($dupRows as $row) {
        $secId = (int)$row['sector_id'];
        $arts  = $db->fetchAll("SELECT * FROM sector_artifacts WHERE sector_id = ?", [$secId]);
        // wiederholt rauswerfen, bis nur noch eines übrig ist
        while (count($arts) > 1) {
            $kickIdx = array_rand($arts);
            $kick    = $arts[$kickIdx];
            $candidates = array_values(array_filter($sectorIds, fn($s) => $s !== $secId));
            if (empty($candidates)) break;
            $newSec = $candidates[array_rand($candidates)];

            $def  = $defsByKey[$kick['artifact_key']] ?? null;
            $name = $def['general_name'] ?? $kick['artifact_key'];

            $db->execute(
                "UPDATE sector_artifacts SET sector_id = ?, ticks_in_sector = 0, last_jump_at = NOW() WHERE id = ?",
                [$newSec, $kick['id']]
            );
            notifySectorPlayers($db, $secId, '✦ Artefakt fortgesprungen',
                "Zwei Artefakte konnten nicht zusammen im Sektor verweilen — »{$name}« ist verschwunden.", 'artifact');
            notifySectorPlayers($db, $newSec, '✨ Artefakt erschienen',
                "Das Artefakt »{$name}« ist in eurem Sektor materialisiert.", 'artifact');
            echo "[WT] Artefakt '{$kick['artifact_key']}' aus Sektor {$secId} verdrängt → {$newSec} (Doppelbelegung)\n";

            array_splice($arts, $kickIdx, 1);
        }
    }

    // ── Initial-Spawn fehlender Artefakte ──
    foreach ($defs as $def) {
        $exists = $db->fetchValue(
            "SELECT id FROM sector_artifacts WHERE artifact_key = ?", [$def['key']]
        );
        if ($exists) continue;
        $secId = $sectorIds[array_rand($sectorIds)];
        $db->insert('sector_artifacts', [
            'artifact_key'    => $def['key'],
            'sector_id'       => $secId,
            'ticks_in_sector' => 0,
        ]);
        notifySectorPlayers($db, $secId, '✨ Artefakt erschienen',
            "Das Artefakt »{$def['general_name']}« ist in eurem Sektor materialisiert.", 'artifact');
        echo "[WT] Artefakt '{$def['key']}' spawnt in Sektor {$secId}\n";
    }

    // ── Sprung-Logik ──
    $instances = $db->fetchAll("SELECT * FROM sector_artifacts");
    foreach ($instances as $inst) {
        $tInSec = (int)$inst['ticks_in_sector'];
        if ($tInSec < $minTicks) continue;
        $chance = ($tInSec - $minTicks + 1) * $jumpInc;
        if ((mt_rand(0, 10000) / 10000) > min(1.0, $chance)) continue;

        // Sprungziel: irgendein anderer Sektor (≠ aktueller)
        $candidates = array_values(array_filter($sectorIds, fn($s) => $s !== (int)$inst['sector_id']));
        if (empty($candidates)) continue;
        $newSec = $candidates[array_rand($candidates)];

        $def = $defsByKey[$inst['artifact_key']] ?? null;
        $name = $def['general_name'] ?? $inst['artifact_key'];

        $db->execute(
            "UPDATE sector_artifacts SET sector_id = ?, ticks_in_sector = 0, last_jump_at = NOW() WHERE id = ?",
            [$newSec, $inst['id']]
        );
        notifySectorPlayers($db, (int)$inst['sector_id'], '✦ Artefakt fortgesprungen',
            "Das Artefakt »{$name}« ist aus eurem Sektor verschwunden.", 'artifact');
        notifySectorPlayers($db, $newSec, '✨ Artefakt erschienen',
            "Das Artefakt »{$name}« ist in eurem Sektor materialisiert.", 'artifact');
        echo "[WT] Artefakt '{$inst['artifact_key']}' springt {$inst['sector_id']} → {$newSec}\n";

        $inst['sector_id'] = $newSec;
        $inst['ticks_in_sector'] = 0;
    }

    // ── Effekte aggregieren + sofortige Bonus-Ressourcen verbuchen ──
    $collectorBoost = []; // sector_id => prozentpunkte
    $collectorSpawn = []; // sector_id => kumulierte chance

    foreach ($instances as $inst) {
        $def = $defsByKey[$inst['artifact_key']] ?? null;
        if (!$def) continue;
        $effects = json_decode($def['effects'] ?? '[]', true) ?: [];
        $secId   = (int)$inst['sector_id'];

        foreach ($effects as $eff) {
            $type = $eff['type'] ?? '';
            if ($type === 'bonus_resource') {
                $resKey = $eff['resource'] ?? '';
                $amount = (int)($eff['amount'] ?? 0);
                if (!in_array($resKey, ['multiplex','dyharra','iradium','eternium','tronic'], true)) continue;
                if ($amount <= 0) continue;
                // An ALLE aktiven Spieler im Sektor verteilen
                $db->execute(
                    "UPDATE resources r
                     JOIN players p ON p.id = r.player_id
                     SET r.`{$resKey}` = r.`{$resKey}` + ?
                     WHERE p.sector_id = ?
                       AND p.vacation_started_at IS NULL
                       AND (p.vacation_until IS NULL OR p.vacation_until < NOW())
                       AND p.deletion_at IS NULL",
                    [$amount, $secId]
                );
            } elseif ($type === 'collector_output_pct') {
                $pct = (float)($eff['pct'] ?? 0);
                $collectorBoost[$secId] = ($collectorBoost[$secId] ?? 0) + $pct;
            } elseif ($type === 'collector_spawn') {
                $chance = (float)($eff['chance'] ?? 0);
                $collectorSpawn[$secId] = ($collectorSpawn[$secId] ?? 0) + $chance;
            }
        }
    }

    // ── ticks_in_sector++ (nur für nicht-frisch-gesprungene) ──
    // Hinweis: Frisch gesprungene Instanzen wurden oben auf ticks_in_sector=0 gesetzt
    // — sie zählen ab nächstem WT.
    $db->execute(
        "UPDATE sector_artifacts SET ticks_in_sector = ticks_in_sector + 1
         WHERE last_jump_at IS NULL OR last_jump_at < (NOW() - INTERVAL 30 SECOND)"
    );

    return [
        'collector_pct'   => $collectorBoost,
        'collector_spawn' => $collectorSpawn,
        'instances'       => $instances,
    ];
}

// Phase 2 (nach processPlayerWT): Kollektor-Spawn-Würfe pro Spieler.
function processSectorArtifactsPhase2(
    \DieEwigen\Core\Database $db, array $cfg, array $artifactState, array $players
): void {
    if (empty($artifactState['collector_spawn'])) return;

    foreach ($players as $p) {
        $secId  = (int)$p['sector_id'];
        $chance = (float)($artifactState['collector_spawn'][$secId] ?? 0);
        if ($chance <= 0) continue;
        if ((mt_rand(0, 10000) / 10000) > min(1.0, $chance)) continue;

        $pid = $p['id'];
        $db->execute(
            "INSERT INTO collectors (player_id, quantity) VALUES (?, 1)
             ON DUPLICATE KEY UPDATE quantity = quantity + 1",
            [$pid]
        );
        sendSystemMessage($db, $pid, '✨ Artefakt-Bonus',
            'Das Sektorartefakt hat einen zusätzlichen Kollektor in eurem Orbit aktiviert.', 'artifact');
    }
}

// Benachrichtigt alle aktiven Spieler im Sektor mit einer Systemnachricht.
function notifySectorPlayers(\DieEwigen\Core\Database $db, int $sectorId, string $subject, string $body, string $type): void
{
    $players = $db->fetchAll(
        "SELECT id FROM players WHERE sector_id = ?
         AND vacation_started_at IS NULL
         AND (vacation_until IS NULL OR vacation_until < NOW())
         AND deletion_at IS NULL",
        [$sectorId]
    );
    foreach ($players as $p) {
        sendSystemMessage($db, (int)$p['id'], $subject, $body, $type);
    }
}

// =============================================================================
function markPlayersForRelocation(\DieEwigen\Core\Database $db, array $cfg): void
{
    $threshold = (int)($cfg['sector_promotion_points'] ?? 5000);

    try {
        $candidates = $db->fetchAll(
            "SELECT p.id FROM players p
             JOIN systems sys ON sys.player_id = p.id
             JOIN sectors sec ON sec.id = sys.sector_id
             WHERE sec.number = 1 AND p.points >= ?
               AND COALESCE(p.relocation_pending, 0) = 0
               AND p.vacation_started_at IS NULL AND p.deletion_at IS NULL",   // NPCs ziehen genauso um wie Spieler; pausierte bleiben in Sektor 1
            [$threshold]
        );

        if (empty($candidates)) return;

        $ids = array_column($candidates, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $db->execute(
            "UPDATE players SET relocation_pending = 1 WHERE id IN ({$placeholders})",
            $ids
        );

        echo "[WT]  " . count($ids) . " Spieler für Sektorumzug markiert.\n";
    } catch (\Throwable $e) {
        echo "[WT]  Relocation-Markierung: " . $e->getMessage() . "\n";
    }
}

// =============================================================================
function checkSectorPromotion(\DieEwigen\Core\Database $db, array $cfg): void
{
    $threshold    = (int)($cfg['sector_promotion_points'] ?? 5000);
    $maxPerSector = (int)($cfg['systems_per_sector'] ?? 100);
    // Nur normale Spielsektoren (2 … sector_count + 1), nie Sphärensektoren der Unendlichkeitssphäre
    $maxSectorNum = 1 + max(1, (int)($cfg['sector_count'] ?? 25));

    // Spieler in Sektor 1 die die Schwelle überschreiten
    $candidates = $db->fetchAll(
        "SELECT p.id, p.points, sys.id AS system_id, sys.sector_id AS old_sector_id
         FROM players p
         JOIN systems sys ON sys.player_id = p.id
         JOIN sectors sec ON sec.id = sys.sector_id
         WHERE sec.number = 1 AND p.points >= ?
           AND p.vacation_started_at IS NULL AND p.deletion_at IS NULL",
        [$threshold]
    );

    if (empty($candidates)) return;

    // Alle nicht-vollen Sektoren > 1 laden und nach Belegung sortieren
    // Sektoren mit gleicher Belegung werden zufällig sortiert (RAND())
    $availSectors = $db->fetchAll(
        "SELECT s.id, s.number, s.player_count
         FROM sectors s
         WHERE s.number BETWEEN 2 AND ? AND s.player_count < ?
         ORDER BY s.player_count ASC, RAND()",
        [$maxSectorNum, $maxPerSector]
    );

    if (empty($availSectors)) {
        echo "[WT]  Sektoraufstieg: Keine freien Sektoren verfügbar.\n";
        return;
    }

    foreach ($candidates as $p) {
        // Erneut prüfen: Spieler noch in Sektor 1?
        // (könnte in derselben Runde mehrfach auftauchen)
        $currentSector = $db->fetchValue(
            "SELECT sec.number FROM systems sys
             JOIN sectors sec ON sec.id = sys.sector_id
             WHERE sys.player_id = ?",
            [$p['id']]
        );
        if ((int)$currentSector !== 1) continue;

        // Sektor mit wenigsten Spielern wählen (zufällig wenn gleich voll)
        // Sektoren-Liste neu laden damit player_count aktuell ist
        $target = $db->fetchOne(
            "SELECT id, player_count FROM sectors
             WHERE number BETWEEN 2 AND ? AND player_count < ?
             ORDER BY player_count ASC, RAND()
             LIMIT 1",
            [$maxSectorNum, $maxPerSector]
        );

        if (!$target) {
            echo "[WT]  Sektoraufstieg: Spieler {$p['id']} – kein freier Sektor.\n";
            continue;
        }

        // Freien Slot (1 bis maxPerSector) im Zielsektor finden
        $usedNums = $db->fetchAll(
            "SELECT system_number FROM systems WHERE sector_id = ? ORDER BY system_number ASC",
            [$target['id']]
        );
        $usedSet = array_flip(array_column($usedNums, 'system_number'));
        $nextSysNum = null;
        for ($slot = 1; $slot <= $maxPerSector; $slot++) {
            if (!isset($usedSet[$slot])) {
                $nextSysNum = $slot;
                break;
            }
        }
        if ($nextSysNum === null) {
            echo "[WT]  Sektoraufstieg: Sektor {$target['id']} hat keine freien Slots trotz player_count < max.\n";
            // player_count korrigieren
            $db->execute("UPDATE sectors SET player_count = ? WHERE id = ?",
                [count($usedNums), $target['id']]);
            continue;
        }

        // System atomar verschieben
        $db->execute(
            "UPDATE systems SET sector_id = ?, system_number = ? WHERE player_id = ? AND sector_id = ?",
            [$target['id'], $nextSysNum, $p['id'], $p['old_sector_id']]
        );

        // Nur wenn wirklich verschoben (affected rows > 0 wäre ideal, aber wir prüfen nochmal)
        $newSector = $db->fetchValue(
            "SELECT sector_id FROM systems WHERE player_id = ?",
            [$p['id']]
        );

        if ((int)$newSector !== (int)$target['id']) {
            echo "[WT]  Sektoraufstieg: Verschiebung für Spieler {$p['id']} fehlgeschlagen.\n";
            continue;
        }

        // Spieler-Datensatz aktualisieren
        $db->execute(
            "UPDATE players SET sector_id = ? WHERE id = ?",
            [$target['id'], $p['id']]
        );

        // Sektorzähler aktualisieren
        $db->execute(
            "UPDATE sectors SET player_count = IF(player_count > 0, player_count - 1, 0) WHERE id = ?",
            [$p['old_sector_id']]
        );
        $db->execute(
            "UPDATE sectors SET player_count = player_count + 1 WHERE id = ?",
            [$target['id']]
        );

        $sectorNum = $db->fetchValue("SELECT number FROM sectors WHERE id = ?", [$target['id']]);
        echo "[WT]  Sektoraufstieg: Spieler {$p['id']} → Sektor {$sectorNum} (System {$nextSysNum})\n";

        sendSystemMessage($db, $p['id'], 'Sektoraufstieg',
            "Du hast {$threshold} Punkte überschritten und wurdest in Sektor {$sectorNum} versetzt. " .
            "Dein System trägt die Koordinate {$sectorNum}:{$nextSysNum}.");
    }
}


// =============================================================================
function recalcAllPoints(\DieEwigen\Core\Database $db, array $cfg, \DieEwigen\Core\Database $portalDb): void
{
    $colPts = (int)($cfg['points_per_collector'] ?? 150);

    // Alle Techtree-Items laden, Score wird pro Rasse aus base_cost + race_costs berechnet:
    // (M·1 + D·2 + I·3 + E·4) / 10 — siehe \DieEwigen\Models\Techtree::calcScore()
    $ttItems = \DieEwigen\Core\UnitTemplates::overlay($portalDb->fetchAll("SELECT category, `key`, base_cost, race_costs FROM techtree_items"));
    $scores  = []; // [category][key][race] = int
    foreach ($ttItems as $it) {
        $base = json_decode($it['base_cost']  ?? '{}', true) ?: [];
        $rc   = json_decode($it['race_costs'] ?? '{}', true) ?: [];
        foreach (['eternal','ishtar','ktharr','ztahara'] as $race) {
            $cost = !empty($rc[$race]) && is_array($rc[$race]) ? array_merge($base, $rc[$race]) : $base;
            $scores[$it['category']][$it['key']][$race] = \DieEwigen\Models\Techtree::calcScore($cost);
        }
    }

    // Trade-Anteile vorab aggregieren — Punkte bleiben beim Anbieter,
    // Lieferungen zählen schon beim Empfänger (siehe CLAUDE.md / Trade-Konzept).
    $tradeOffersResources = []; // [pid][res] = qty
    $tradeOffersShips     = []; // [pid][ship_type] = qty
    $tradeDeliveryShips   = []; // [pid][ship_type] = qty
    try {
        $rows = $db->fetchAll(
            "SELECT player_id, offer_type, offer_data FROM trade_offers WHERE status = 'open'"
        );
        foreach ($rows as $r) {
            $data = json_decode($r['offer_data'], true) ?: [];
            $pid  = (int)$r['player_id'];
            if ($r['offer_type'] === 'resources') {
                foreach ($data as $k => $v) {
                    $tradeOffersResources[$pid][$k] = ($tradeOffersResources[$pid][$k] ?? 0) + (float)$v;
                }
            } else {
                foreach ($data as $k => $v) {
                    $tradeOffersShips[$pid][$k] = ($tradeOffersShips[$pid][$k] ?? 0) + (int)$v;
                }
            }
        }
        $rows = $db->fetchAll(
            "SELECT player_id, ship_type, quantity FROM trade_ship_deliveries WHERE arrives_at > NOW()"
        );
        foreach ($rows as $r) {
            $tradeDeliveryShips[(int)$r['player_id']][$r['ship_type']]
                = ($tradeDeliveryShips[(int)$r['player_id']][$r['ship_type']] ?? 0) + (int)$r['quantity'];
        }
    } catch (\Throwable $e) {
        // Trade-Tabellen existieren evtl. noch nicht — ignorieren
    }

    // Schiffe auf Missionen zählen weiter zu den Punkten
    $missionShips = \DieEwigen\Core\Missions::shipsOnMission($db);

    // Bestände aller Spieler mit je EINER Abfrage (vorher 7 Abfragen je Spieler)
    $byPlayer = function (string $sql) use ($db): array {
        $out = [];
        foreach ($db->fetchAll($sql) as $r) $out[(int)$r['player_id']][] = $r;
        return $out;
    };
    $allCollectors = array_column($db->fetchAll("SELECT player_id, quantity FROM collectors"), 'quantity', 'player_id');
    $allBuildings  = $byPlayer("SELECT player_id, building_type FROM buildings");
    $allResearch   = $byPlayer("SELECT player_id, research_type FROM research");
    $allShips      = $byPlayer("SELECT player_id, ship_type, quantity FROM ships");
    $allDefenses   = $byPlayer("SELECT player_id, defense_type, quantity FROM defenses");
    $allResources  = array_column($db->fetchAll("SELECT player_id, multiplex, dyharra, iradium, eternium FROM resources"), null, 'player_id');

    $players = $db->fetchAll("SELECT id, race FROM players");
    $points  = [];
    foreach ($players as $p) {
        $pid  = (int)$p['id'];
        $race = $p['race'] ?? 'eternal';

        // Kollektoren
        $colCount = (int)($allCollectors[$pid] ?? 0);
        $pts = $colCount * $colPts;

        // Gebäude
        foreach ($allBuildings[$pid] ?? [] as $b) {
            $pts += $scores['buildings'][$b['building_type']][$race] ?? 0;
        }

        // Forschungen
        foreach ($allResearch[$pid] ?? [] as $r) {
            $pts += $scores['research'][$r['research_type']][$race] ?? 0;
        }

        // Schiffe (score × anzahl) — inkl. in offenen Trade-Anboten und ausstehenden Lieferungen
        foreach ($allShips[$pid] ?? [] as $s) {
            $pts += (($scores['ships'][$s['ship_type']][$race] ?? 0) * (int)$s['quantity']);
        }
        foreach (($tradeOffersShips[$pid] ?? []) as $sk => $qty) {
            $pts += (($scores['ships'][$sk][$race] ?? 0) * (int)$qty);
        }
        foreach (($tradeDeliveryShips[$pid] ?? []) as $sk => $qty) {
            $pts += (($scores['ships'][$sk][$race] ?? 0) * (int)$qty);
        }
        foreach (($missionShips[(int)$pid] ?? []) as $sk => $qty) {
            $pts += (($scores['ships'][$sk][$race] ?? 0) * (int)$qty);
        }

        // Verteidigung (score × anzahl)
        foreach ($allDefenses[$pid] ?? [] as $d) {
            $pts += (($scores['defenses'][$d['defense_type']][$race] ?? 0) * (int)$d['quantity']);
        }

        // Ressourcen-Punkte: (1×M + 2×D + 3×I + 4×E) / 100
        // Inkl. Ressourcen, die in offenen Trade-Anboten eingefroren sind.
        $res = $allResources[$pid] ?? null;
        $resSum = ['multiplex'=>0,'dyharra'=>0,'iradium'=>0,'eternium'=>0];
        if ($res) {
            foreach ($resSum as $k => $_) $resSum[$k] = (float)($res[$k] ?? 0);
        }
        foreach (($tradeOffersResources[$pid] ?? []) as $k => $v) {
            $resSum[$k] = ($resSum[$k] ?? 0) + (float)$v;
        }
        $pts += (int)(($resSum['multiplex'] * 1 +
                       $resSum['dyharra']   * 2 +
                       $resSum['iradium']   * 3 +
                       $resSum['eternium']  * 4) / 100);

        $points[$pid] = (int)$pts;
    }

    // Punkte + Ränge in einem Bulk-Update (Rang nach Punkten, bei Gleichstand nach id)
    uksort($points, fn($a, $b) => [$points[$b], $a] <=> [$points[$a], $b]);
    $total = count($points);
    $pos   = 0;
    $sets  = [];
    foreach ($points as $pid => $pts) {
        $rank   = addslashes(\DieEwigen\Models\Player::calcRank(++$pos, $total));
        $sets[] = [$pid, $pts, $rank];
    }
    foreach (array_chunk($sets, 500) as $chunk) {
        $ptCases = implode(' ', array_map(fn($r) => "WHEN {$r[0]} THEN {$r[1]}", $chunk));
        $rkCases = implode(' ', array_map(fn($r) => "WHEN {$r[0]} THEN '{$r[2]}'", $chunk));
        $ids     = implode(',', array_column($chunk, 0));
        $db->execute("UPDATE players SET points = CASE id {$ptCases} END, rank_label = CASE id {$rkCases} END WHERE id IN ({$ids})");
    }

    // rank_label wird in checkVictory() aktuell gehalten

    echo "[WT]  Punkte neu berechnet für " . count($players) . " Spieler\n";
}


// =============================================================================
function checkVictory(\DieEwigen\Core\Database $db, array $cfg, \DieEwigen\Core\Database $portalDb, int $serverId = 0): void
{
    $victoryMode = $cfg['victory_mode'] ?? 'points';
    $victoryVal  = (int)($cfg['victory_value'] ?? 0);
    if ($victoryVal <= 0) return;

    if ($victoryMode === 'ticks') {
        $totalWt = (int)($db->fetchValue("SELECT COUNT(*) FROM tick_log WHERE type='wt'") ?? 0);
        if ($totalWt < $victoryVal) return;
    }

    $thresholdPts    = (int)($cfg['victory_erhabener_pts'] ?? 0);
    if ($thresholdPts <= 0) $thresholdPts = $victoryVal;
    $erhabenDuration = (int)($cfg['victory_erhabener_kts'] ?? 10);

    // Tabelle sicherstellen
    try {
        $db->execute("CREATE TABLE IF NOT EXISTS `erhabener` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `player_id` INT UNSIGNED NOT NULL,
            `wts_remaining` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            `active` TINYINT(1) NOT NULL DEFAULT 1,
            `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (\Throwable $e) {}

    // Aktuellen Erhabenen laden
    $current = $db->fetchOne("SELECT * FROM erhabener WHERE active=1 ORDER BY id DESC LIMIT 1");

    // Führenden Spieler ermitteln
    $leader = $db->fetchOne(
        "SELECT id, player_name, points FROM players ORDER BY points DESC LIMIT 1"
    );
    if (!$leader) return;

    $leaderQualifies = ((int)$leader['points'] >= $thresholdPts);

    // ── Fall A: Kein aktiver Erhabener ───────────────────────────────────────
    if (!$current) {
        if (!$leaderQualifies) return;
        // Ersten Erhabenen setzen
        $db->insert('erhabener', [
            'player_id'     => $leader['id'],
            'wts_remaining' => $erhabenDuration,
            'active'        => 1,
            'started_at'    => date('Y-m-d H:i:s'),
        ]);
        $db->execute("UPDATE players SET rank_label=? WHERE id=?",
            ["Der Erhabene", $leader['id']]);
        sendSystemMessage($db, $leader['id'], '👑 Der Erhabene',
            "Du hast {$thresholdPts} Punkte überschritten und trägst nun den Titel 'Der Erhabene'.\n" .
            "Halte die Führung für {$erhabenDuration} WT um die Runde zu gewinnen!\n\n" .
            "Du kannst gestürzt werden wenn:\n" .
            "• Deine Punkte unter {$thresholdPts} fallen\n" .
            "• Ein anderer Spieler mehr Punkte als du erreicht");
        echo "[WT]  Erster Erhabener: Spieler {$leader['id']} ({$leader['player_name']})\n";
        return;
    }

    $currentPid    = (int)$current['player_id'];
    $currentPlayer = $db->fetchOne("SELECT id, player_name, points FROM players WHERE id=?", [$currentPid]);
    $currentPts    = (int)($currentPlayer['points'] ?? 0);
    $remaining     = (int)$current['wts_remaining'];

    // ── Fall B: Aktueller Erhabener fällt unter die Punktegrenze ────────────
    if ($currentPts < $thresholdPts) {
        $db->execute("UPDATE erhabener SET active=0 WHERE active=1");
        sendSystemMessage($db, $currentPid, '👑 Erhabener gestürzt – Punkte',
            "Deine Punkte ({$currentPts}) sind unter die Mindestgrenze ({$thresholdPts}) gefallen.\n" .
            "Du hast den Titel 'Der Erhabene' verloren.");
        echo "[WT]  Erhabener gestürzt (Punkte): Spieler {$currentPid}\n";

        // Prüfen ob neuer Qualifikant da
        if ($leaderQualifies && (int)$leader['id'] !== $currentPid) {
            $db->insert('erhabener', [
                'player_id'     => $leader['id'],
                'wts_remaining' => $erhabenDuration,
                'active'        => 1,
                'started_at'    => date('Y-m-d H:i:s'),
            ]);
            sendSystemMessage($db, $leader['id'], '👑 Der Erhabene',
                "Du hast den Titel 'Der Erhabene' übernommen!\n" .
                "Halte die Führung für {$erhabenDuration} WT um die Runde zu gewinnen!");
            echo "[WT]  Neuer Erhabener: Spieler {$leader['id']} ({$leader['player_name']})\n";
        }
        return;
    }

    // ── Fall C: Ein anderer Spieler überholt den aktuellen Erhabenen ─────────
    if ((int)$leader['id'] !== $currentPid && $leaderQualifies) {
        // Neuer Anführer hat mehr Punkte und überschreitet die Grenze
        $db->execute("UPDATE erhabener SET active=0 WHERE active=1");

        sendSystemMessage($db, $currentPid, '👑 Erhabener gestürzt – Überholt',
            "{$leader['player_name']} hat dich mit " . number_format($leader['points']) .
            " Punkten überholt (du: " . number_format($currentPts) . ").\n" .
            "Du hast den Titel 'Der Erhabene' verloren. Die Haltezeit begann von vorne.");

        $db->insert('erhabener', [
            'player_id'     => $leader['id'],
            'wts_remaining' => $erhabenDuration,
            'active'        => 1,
            'started_at'    => date('Y-m-d H:i:s'),
        ]);
        sendSystemMessage($db, $leader['id'], '👑 Der Erhabene',
            "Du hast {$currentPlayer['player_name']} überholt und trägst nun den Titel 'Der Erhabene'.\n" .
            "Halte die Führung für {$erhabenDuration} WT um die Runde zu gewinnen!");
        echo "[WT]  Erhabener gewechselt: {$currentPid} → {$leader['id']} ({$leader['player_name']})\n";
        return;
    }

    // ── Fall D: Gleicher Erhabener, Countdown läuft ───────────────────────────
    if ($remaining > 0) {
        $newRemaining = $remaining - 1;
        $db->execute("UPDATE erhabener SET wts_remaining=? WHERE active=1", [$newRemaining]);
        // rank_label sofort nach Dekrementierung aktualisieren
        if ($newRemaining > 0) {
            $db->execute("UPDATE players SET rank_label=? WHERE id=?",
                ["Der Erhabene", $currentPid]);
        }
        echo "[WT]  Erhabener {$currentPid} ({$currentPlayer['player_name']}): noch {$newRemaining} WT\n";

        if ($newRemaining === 0) {
            // RUNDENENDE – rank_label abschließend setzen
            $db->execute("UPDATE erhabener SET active=0 WHERE active=1");
            $db->execute("UPDATE players SET rank_label='🏆 Der Erhabene' WHERE id=?", [$currentPid]);
            $portalDb->execute("UPDATE servers SET ticks_enabled=0 WHERE id=?", [$serverId]);

            // Wenn der Server eine Auto-Battleround konfiguriert hat: Startzeit
            // einplanen — der Master-Cron triggert dann RoundManager::startBattleround().
            $autoHrs = (int)($portalDb->fetchValue(
                "SELECT auto_battleround_hours_after_end FROM servers WHERE id = ?", [$serverId]
            ) ?? 0);
            if ($autoHrs > 0) {
                $portalDb->execute(
                    "UPDATE servers
                        SET battleround_start_at = DATE_ADD(NOW(), INTERVAL ? HOUR)
                      WHERE id = ?",
                    [$autoHrs, $serverId]
                );
                echo "[WT]  Auto-Battleround in {$autoHrs} h geplant.\n";
            }
            sendSystemMessage($db, $currentPid, '🏆 RUNDENENDE – SIEG!',
                "Du hast die Runde gewonnen! {$erhabenDuration} WT als Erhabener gehalten.\nGlückwunsch!");
            $others = $db->fetchAll("SELECT id FROM players WHERE id != ?", [$currentPid]);
            foreach ($others as $o) {
                sendSystemMessage($db, $o['id'], '🏆 RUNDENENDE',
                    "{$currentPlayer['player_name']} hat die Runde gewonnen!");
            }
            echo "[WT]  RUNDENENDE: Spieler {$currentPid} ({$currentPlayer['player_name']}) hat gewonnen!\n";
        }
    }
}

// =============================================================================
/**
 * Sektor-Bauschleife: Gebäude, Sektorraumschiffe, Sektor-Sonden.
 * Dekrementiert ticks_remaining; bei 0 wird der Auftrag verbucht.
 */
function processSectorQueue(\DieEwigen\Core\Database $db): void
{
    // Tabelle existiert ggf. noch nicht
    try {
        $db->execute(
            "UPDATE sector_build_queue SET ticks_remaining = ticks_remaining - 1
             WHERE ticks_remaining > 0"
        );
        $done = $db->fetchAll("SELECT * FROM sector_build_queue WHERE ticks_remaining = 0");
    } catch (\Throwable $e) {
        return; // Migration noch nicht eingespielt
    }
    if (empty($done)) return;

    foreach ($done as $job) {
        $sectorId = (int)$job['sector_id'];
        $type     = $job['type'];
        $qty      = max(1, (int)$job['quantity']);

        if ($type === 'building') {
            $key = (string)$job['item_key'];
            $db->execute(
                "INSERT IGNORE INTO sector_buildings (sector_id, building_key, built_at)
                 VALUES (?, ?, NOW())",
                [$sectorId, $key]
            );
            // Sektormitglieder benachrichtigen
            $name = getTechName($key, 'buildings');
            $members = $db->fetchAll("SELECT id FROM players WHERE sector_id = ?", [$sectorId]);
            foreach ($members as $m) {
                sendSystemMessage($db, (int)$m['id'], 'Sektorgebäude fertig',
                    "✓ {$name} wurde im Sektor fertiggestellt.", 'building');
            }
            echo "[WT]  Sektorgebäude {$key} fertig (Sektor {$sectorId})\n";
        } elseif ($type === 'ship') {
            $db->execute(
                "INSERT INTO sector_ships (sector_id, quantity) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)",
                [$sectorId, $qty]
            );
            $bk = (int)($db->fetchValue("SELECT base_commander_id FROM sectors WHERE id = ?", [$sectorId]) ?? 0);
            if ($bk) {
                sendSystemMessage($db, $bk, 'Sektorraumschiffe fertig',
                    "✓ {$qty} Sektorraumschiff(e) wurden fertiggestellt.", 'ship');
            }
            echo "[WT]  Sektorraumschiffe ×{$qty} fertig (Sektor {$sectorId})\n";
        } elseif ($type === 'probe') {
            $db->execute(
                "INSERT INTO sector_probes (sector_id, quantity) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)",
                [$sectorId, $qty]
            );
            $bk = (int)($db->fetchValue("SELECT base_commander_id FROM sectors WHERE id = ?", [$sectorId]) ?? 0);
            if ($bk) {
                sendSystemMessage($db, $bk, 'Sektor-Sonden fertig',
                    "◎ {$qty} Sektor-Sonde(n) wurden fertiggestellt.", 'intel');
            }
            echo "[WT]  Sektor-Sonden ×{$qty} fertig (Sektor {$sectorId})\n";
        }
    }
    $db->execute("DELETE FROM sector_build_queue WHERE ticks_remaining = 0");
}

// =============================================================================
function getTechName(string $key, string $category, ?string $race = null): string
{
    // Techtree-Namen einmal pro WT laden statt eine Portal-Abfrage je Meldung
    static $names = null;
    if ($names === null) {
        $names = [];
        foreach (\DieEwigen\Core\Database::portal()->fetchAll(
            "SELECT category, `key`, general_name, race_names FROM techtree_items") as $r) {
            $names[$r['category']][$r['key']] = $r;
        }
    }
    $row = $names[$category][$key] ?? null;
    if (!$row) return $key;
    if ($race !== null && !empty($row['race_names'])) {
        $rn = json_decode($row['race_names'], true) ?: [];
        if (!empty($rn[$race])) return $rn[$race];
    }
    return $row['general_name'] ?? $key;
}

// =============================================================================
// Rasse eines Spielers (einmal pro WT für alle geladen). Punkte für fertige Bauten
// vergibt recalcAllPoints() – das frühere addScore() je Eintrag war doppelte Arbeit.
function wtPlayerRace(\DieEwigen\Core\Database $db, int $pid): string
{
    static $races = null;
    $races ??= array_column($db->fetchAll("SELECT id, race FROM players"), 'race', 'id');
    return $races[$pid] ?? (string)($db->fetchValue("SELECT race FROM players WHERE id = ?", [$pid]) ?: 'eternal');
}

// =============================================================================
// Systemnachrichten werden gesammelt und am Ende des WT (bzw. bei Abbruch) mit
// wenigen Mehrzeilen-INSERTs geschrieben – vorher ein INSERT je Nachricht.
function sendSystemMessage(\DieEwigen\Core\Database $db, int $playerId, string $subject, string $body, string $type = 'system'): void
{
    $GLOBALS['__wtMessages'][] = [$playerId, $type, $subject, $body, date('Y-m-d H:i:s')];
}

function flushSystemMessages(\DieEwigen\Core\Database $db): void
{
    $rows = $GLOBALS['__wtMessages'] ?? [];
    $GLOBALS['__wtMessages'] = [];
    foreach (array_chunk($rows, 200) as $chunk) {
        try {
            $db->execute(
                "INSERT INTO messages (player_id, type, subject, body, sent_at) VALUES "
                . implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?)')),
                array_merge(...$chunk)
            );
        } catch (\Throwable $e) {
            // Eine fehlerhafte Nachricht (z. B. Typ, den die Spalte nicht kennt) darf weder die
            // übrigen Nachrichten noch den WT kosten: einzeln, notfalls als Typ 'system'.
            echo "[WT]  Warning: Nachrichten-Block nicht gespeichert, einzeln: " . $e->getMessage() . "\n";
            foreach ($chunk as $row) {
                try {
                    $db->execute("INSERT INTO messages (player_id, type, subject, body, sent_at) VALUES (?, ?, ?, ?, ?)", $row);
                } catch (\Throwable) {
                    try {
                        $row[1] = 'system';
                        $db->execute("INSERT INTO messages (player_id, type, subject, body, sent_at) VALUES (?, ?, ?, ?, ?)", $row);
                    } catch (\Throwable $e2) {
                        echo "[WT]  Warning: Nachricht an Spieler {$row[0]} nicht gespeichert: " . $e2->getMessage() . "\n";
                    }
                }
            }
        }
    }
}

// =============================================================================
// Löschmodus: Stage 1 (≥1d) verschiebt das System in Sektor 1, Stage 2 (≥7d)
// löscht den Spieler komplett aus der Server-DB. Während des gesamten Modus
// werden Ressourcen und Baufortschritt bereits oben übersprungen./** System eines Spielers nach Sektor 1 verschieben (nächste freie Systemnummer, Sektorzähler pflegen). */
function moveToStartSector(\DieEwigen\Core\Database $db, int $pid, int $startSecId): void
{
    if ($startSecId <= 0) return;
    $oldSec = (int)$db->fetchValue("SELECT sector_id FROM systems WHERE player_id = ?", [$pid]);
    if ($oldSec === $startSecId) return;
    // Nächste freie System-Nummer in Sektor 1 (in Sektor 1 gibt es kein Limit)
    $nextNum = (int)$db->fetchValue(
        "SELECT COALESCE(MAX(system_number),0) + 1 FROM systems WHERE sector_id = ?",
        [$startSecId]
    );
    $db->execute("UPDATE systems SET sector_id = ?, system_number = ? WHERE player_id = ?", [$startSecId, $nextNum, $pid]);
    $db->execute("UPDATE players SET sector_id = ?, relocation_pending = 0 WHERE id = ?", [$startSecId, $pid]);
    if ($oldSec) {
        $db->execute("UPDATE sectors SET player_count = IF(player_count > 0, player_count - 1, 0) WHERE id = ?", [$oldSec]);
    }
    $db->execute("UPDATE sectors SET player_count = player_count + 1 WHERE id = ?", [$startSecId]);
}

/**
 * Inaktive Accounts (kein Request seit inactivity_days Tagen) in einen Urlaubsmodus versetzen,
 * der sich sofort wieder beenden lässt (vacation_inactive = 1), und nach Sektor 1 verschieben.
 * NPCs, bereits pausierte Spieler und Spieler im Löschmodus sind ausgenommen.
 */
function processInactivePlayers(\DieEwigen\Core\Database $db, array $cfg): void
{
    $days = (int)($cfg['inactivity_days'] ?? 14);
    if ($days <= 0) return;
    try {
        $inactive = $db->fetchAll(
            "SELECT id FROM players
             WHERE COALESCE(is_npc, 0) = 0
               AND vacation_started_at IS NULL
               AND deletion_at IS NULL
               AND COALESCE(last_active, created_at) < (NOW() - INTERVAL ? DAY)",
            [$days]
        );
    } catch (\Throwable) {
        return; // Spalten fehlen auf altem Server
    }
    if (!$inactive) return;
    $startSecId = (int)$db->fetchValue("SELECT id FROM sectors WHERE number = 1 LIMIT 1");
    foreach ($inactive as $p) {
        $pid = (int)$p['id'];
        $db->execute("UPDATE players SET vacation_started_at = NOW(), vacation_inactive = 1 WHERE id = ?", [$pid]);
        // Laufende Angriffe von und auf den Spieler zurückrufen (wie beim manuellen Urlaub)
        foreach (['player_id', 'target_player_id'] as $col) {
            $db->execute(
                "UPDATE fleets SET status='returning', mission='return', target_player_id=NULL,
                        arrives_in_ticks=GREATEST(1, ticks_total - arrives_in_ticks)
                 WHERE {$col} = ? AND status = 'outbound'",
                [$pid]
            );
        }
        moveToStartSector($db, $pid, $startSecId);
        sendSystemMessage($db, $pid, 'Urlaubsmodus wegen Inaktivität',
            "Du warst seit über {$days} Tagen nicht mehr im Spiel. Dein Account wurde in den Urlaubsmodus versetzt " .
            "und dein System nach Sektor 1 verschoben. Der Urlaubsmodus endet automatisch, sobald du den Server wieder betrittst.", 'system');
        echo "[WT]  Inaktiv seit {$days} Tagen: Spieler {$pid} → Urlaubsmodus + Sektor 1
";
    }
}


// =============================================================================
function processAccountDeletions(\DieEwigen\Core\Database $db, \DieEwigen\Core\Database $portalDb, int $serverId): void
{
    // ── Stage 1: Sektor-1-Move nach 1 Tag ────────────────────────────────────
    try {
        $stage1 = $db->fetchAll(
            "SELECT id, deletion_at FROM players
             WHERE deletion_at IS NOT NULL
               AND deletion_at <= (NOW() - INTERVAL 1 DAY)
               AND COALESCE(deletion_relocated,0) = 0"
        );
    } catch (\Throwable $e) {
        return; // deletion_at-Spalte fehlt — keine Aktion
    }
    if (!empty($stage1)) {
        // Sektor 1 ermitteln
        $startSec = $db->fetchOne("SELECT id FROM sectors WHERE number = 1 LIMIT 1");
        $startSecId = $startSec ? (int)$startSec['id'] : 0;

        foreach ($stage1 as $p) {
            $pid = (int)$p['id'];
            moveToStartSector($db, $pid, $startSecId);
            $db->execute("UPDATE players SET deletion_relocated = 1 WHERE id = ?", [$pid]);
            sendSystemMessage($db, $pid, 'Account-Löschung: Sektor 1',
                "Du befindest dich seit über 24h im Löschmodus. Dein System wurde nach Sektor 1 verschoben. " .
                "Endgültige Löschung erfolgt 7 Tage nach Aktivierung.", 'system');
            echo "[WT]  Löschmodus Stage 1: Spieler {$pid} → Sektor 1\n";
        }
    }

    // ── Stage 2: Komplettlöschung nach 7 Tagen ────────────────────────────────
    $stage2 = $db->fetchAll(
        "SELECT id, account_id FROM players
         WHERE deletion_at IS NOT NULL
           AND deletion_at <= (NOW() - INTERVAL 7 DAY)"
    );
    foreach ($stage2 as $p) {
        $pid = (int)$p['id'];
        \DieEwigen\Core\PlayerPurge::purge($db, $pid);

        // Portal-Mitgliedschaft entfernen, damit der Account beim nächsten Server-Besuch
        // wieder neu beitreten muss (oder, falls leer, nur die Mitgliedschaft löscht).
        try {
            $portalDb->execute(
                "DELETE FROM server_members WHERE server_id = ? AND account_id = ?",
                [$serverId, (int)$p['account_id']]
            );
        } catch (\Throwable) {}

        echo "[WT]  Löschmodus Stage 2: Spieler {$pid} komplett gelöscht.\n";
    }
}

// =============================================================================
/** Alle Spalten/Tabellen, die runWT() früher bei jedem WT per DDL angelegt hat, vorhanden? (2 Abfragen statt 8 DDL) */
function wtSchemaComplete(\DieEwigen\Core\Database $db, \DieEwigen\Core\Database $portalDb): bool
{
    try {
        $n = (int)$db->fetchValue(
            "SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'players'
                       AND COLUMN_NAME IN ('vacation_started_at','deletion_at','deletion_relocated','vacation_inactive'))
                  + (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
                       AND TABLE_NAME IN ('sector_fleets','sector_artifacts'))"
        );
        if ($n < 6) return false;
        $enum = (int)$portalDb->fetchValue(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
               AND ((TABLE_NAME = 'techtree_items' AND COLUMN_NAME = 'category') OR (TABLE_NAME = 'techtree_categories' AND COLUMN_NAME = 'type'))
               AND COLUMN_TYPE LIKE '%sector_artifacts%'"
        );
        return $enum === 2;
    } catch (\Throwable) {
        return false;
    }
}

function loadConfig(\DieEwigen\Core\Database $db, int $serverId, \DieEwigen\Core\Database $portalDb): array
{
    $rows = $portalDb->fetchAll(
        "SELECT config_key, config_value FROM server_config WHERE server_id = ?",
        [$serverId]
    );
    $cfg = [];
    foreach ($rows as $r) $cfg[$r['config_key']] = $r['config_value'];
    return $cfg;
}

// =============================================================================
// Handel: eingetroffene Schiffslieferungen → ships-Tabelle einbuchen
// =============================================================================
function processTradeDeliveries(\DieEwigen\Core\Database $db): void
{
    try {
        $rows = $db->fetchAll(
            "SELECT * FROM trade_ship_deliveries WHERE arrives_at <= NOW()"
        );
    } catch (\Throwable $e) {
        return; // Tabelle fehlt — Trade-System nie initialisiert
    }
    if (!$rows) return;

    // Sammle Mengen pro Spieler+Schiffstyp für Heimflotte + Sammelnachricht
    $byPlayer = [];
    foreach ($rows as $r) {
        $pid = (int)$r['player_id'];
        $sk  = $r['ship_type'];
        $qty = (int)$r['quantity'];
        $db->execute(
            "INSERT INTO ships (player_id, ship_type, quantity) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)",
            [$pid, $sk, $qty]
        );
        $byPlayer[$pid][$sk] = ($byPlayer[$pid][$sk] ?? 0) + $qty;
    }
    $db->execute("DELETE FROM trade_ship_deliveries WHERE arrives_at <= NOW()");

    // Heimflotte (slot 0) für jeden Empfänger aktualisieren
    foreach ($byPlayer as $pid => $shipMap) {
        $fleet = $db->fetchOne(
            "SELECT id, ships_json FROM fleets WHERE player_id = ? AND slot_number = 0", [$pid]
        );
        if ($fleet) {
            $fShips = json_decode($fleet['ships_json'] ?: '{}', true) ?: [];
            foreach ($shipMap as $sk => $qty) {
                $fShips[$sk] = ($fShips[$sk] ?? 0) + $qty;
            }
            $db->execute("UPDATE fleets SET ships_json = ? WHERE id = ?",
                [json_encode($fShips), $fleet['id']]);
        }
    }

    // Schiffsnamen aus Portal-DB (rassen-aware geht hier zu weit, general_name reicht)
    $portalDb = \DieEwigen\Core\Database::portal();
    foreach ($byPlayer as $pid => $shipMap) {
        $parts = [];
        foreach ($shipMap as $sk => $qty) {
            $name = $portalDb->fetchValue(
                "SELECT general_name FROM techtree_items WHERE category='ships' AND `key`=? LIMIT 1",
                [$sk]
            ) ?: $sk;
            $parts[] = number_format($qty) . ' × ' . $name;
        }
        sendSystemMessage($db, $pid, 'Schiffslieferung eingetroffen',
            'Aus dem Handel sind eingetroffen: ' . implode(', ', $parts) . '.', 'trade');
    }
}

// =============================================================================
// Handel: abgelaufene Anbote zurückbuchen (keine Strafgebühr bei Auto-Expire)
// =============================================================================
function processTradeExpirations(\DieEwigen\Core\Database $db): void
{
    try {
        $rows = $db->fetchAll(
            "SELECT * FROM trade_offers WHERE status = 'open' AND expires_at <= NOW()"
        );
    } catch (\Throwable $e) {
        return;
    }
    if (!$rows) return;

    foreach ($rows as $o) {
        $pid       = (int)$o['player_id'];
        $offerType = $o['offer_type'];
        $offerData = json_decode($o['offer_data'], true) ?: [];

        if ($offerType === 'resources') {
            $upd  = [];
            $bind = [];
            foreach ($offerData as $r => $qty) {
                $upd[]  = "{$r} = {$r} + ?";
                $bind[] = (float)$qty;
            }
            if ($upd) {
                $bind[] = $pid;
                $db->execute("UPDATE resources SET " . implode(', ', $upd) . " WHERE player_id = ?", $bind);
            }
        } else { // ships
            foreach ($offerData as $sk => $qty) {
                $db->execute(
                    "INSERT INTO ships (player_id, ship_type, quantity) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)",
                    [$pid, $sk, (int)$qty]
                );
            }
            // Heimflotte (slot 0) synchronisieren
            $fleet = $db->fetchOne(
                "SELECT id, ships_json FROM fleets WHERE player_id = ? AND slot_number = 0", [$pid]
            );
            if ($fleet) {
                $fShips = json_decode($fleet['ships_json'] ?: '{}', true) ?: [];
                foreach ($offerData as $sk => $qty) {
                    $fShips[$sk] = ($fShips[$sk] ?? 0) + (int)$qty;
                }
                $db->execute("UPDATE fleets SET ships_json = ? WHERE id = ?",
                    [json_encode($fShips), $fleet['id']]);
            }
        }

        $db->execute(
            "UPDATE trade_offers SET status='expired', completed_at=NOW() WHERE id=?",
            [(int)$o['id']]
        );
        $db->insert('trade_log', [
            'offer_id' => (int)$o['id'],
            'event'    => 'expired',
            'actor_id' => null,
            'data_json'=> null,
        ]);
        sendSystemMessage($db, $pid, 'Handelsangebot abgelaufen',
            'Dein Handelsangebot wurde nach Ablauf der Maximaldauer zurückgebucht.', 'trade');
    }
}
