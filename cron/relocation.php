<?php
/**
 * Sektorumzug-Job
 * Verschiebt markierte Spieler aus Sektor 1 in freie Sektoren.
 * Läuft als eigener Cron, unabhängig vom WT.
 */
define('ROOT', dirname(__DIR__));
// Autoloader (PSR-4 wie cron.php): dieses Skript läuft als eigener Prozess
spl_autoload_register(function (string $class): void {
    if (!str_starts_with($class, 'DieEwigen\\')) return;
    $file = ROOT . '/src/' . str_replace('\\', '/', substr($class, strlen('DieEwigen\\'))) . '.php';
    if (is_file($file)) require_once $file;
});
require ROOT . '/src/Core/Database.php';

$portalCfg = require ROOT . '/config/portal.php';
date_default_timezone_set($portalCfg['app']['timezone'] ?? 'Europe/Berlin');

use DieEwigen\Core\Database;

$portalDb = Database::portal();
$servers  = $portalDb->fetchAll("SELECT * FROM servers WHERE status IN ('active','relocation') AND ticks_enabled = 1");

$onlySlug = $argv[1] ?? null;   // von cron.php pro Server übergeben

foreach ($servers as $server) {
    if ($onlySlug !== null && $server['slug'] !== $onlySlug) continue;
    try {
        $db = Database::server($server['slug']);
        runRelocation($db, $server, $portalDb);
    } catch (\Throwable $e) {
        echo "[RELOC] FEHLER {$server['slug']}: " . $e->getMessage() . "\n";
    }
}

// =============================================================================
function runRelocation(Database $db, array $server, Database $portalDb): void
{
    // Spieler die umzuziehen sind
    $pending = $db->fetchAll(
        "SELECT p.id, p.points,
                sys.id AS system_id, sys.sector_id AS old_sector_id
         FROM players p
         JOIN systems sys ON sys.player_id = p.id
         JOIN sectors sec ON sec.id = sys.sector_id
         WHERE COALESCE(p.relocation_pending, 0) = 1
           AND sec.number = 1
         ORDER BY p.points DESC"
    );

    if (empty($pending)) {
        // Server-Status wieder auf active setzen falls relocation
        if ($server['status'] === 'relocation') {
            $portalDb->execute("UPDATE servers SET status='active' WHERE id=?", [$server['id']]);
            echo "[RELOC] {$server['slug']}: Umzug abgeschlossen, Server wieder aktiv.\n";
        }
        return;
    }

    echo "[RELOC] {$server['slug']}: " . count($pending) . " Spieler umzuziehen.\n";

    // Server auf 'relocation' setzen (verhindert Beitritt + Login)
    $portalDb->execute("UPDATE servers SET status='relocation' WHERE id=?", [$server['id']]);

    $cfg = loadServerCfg($db, $server, $portalDb);
    $maxPerSector = (int)($cfg['systems_per_sector'] ?? 100);
    // Nur normale Spielsektoren (2 … sector_count + 1), nie Sphärensektoren der Unendlichkeitssphäre
    $maxSectorNum = 1 + max(1, (int)($cfg['sector_count'] ?? 25));

    foreach ($pending as $p) {
        // Sektor noch Sektor 1?
        $curSec = (int)($db->fetchValue(
            "SELECT sec.number FROM systems sys JOIN sectors sec ON sec.id=sys.sector_id WHERE sys.player_id=?",
            [$p['id']]
        ) ?? 0);
        if ($curSec !== 1) {
            // Schon umgezogen
            $db->execute("UPDATE players SET relocation_pending=0 WHERE id=?", [$p['id']]);
            continue;
        }

        // Freien Sektor finden
        $target = $db->fetchOne(
            "SELECT s.id, s.number FROM sectors s
             WHERE s.number BETWEEN 2 AND ? AND s.player_count < ?
             ORDER BY s.player_count ASC, RAND() LIMIT 1",
            [$maxSectorNum, $maxPerSector]
        );

        if (!$target) {
            echo "[RELOC] Spieler {$p['id']}: Kein freier Sektor.\n";
            continue;
        }

        // Freie System-Nummer im Zielsektor
        $usedNums = $db->fetchAll(
            "SELECT system_number FROM systems WHERE sector_id=? ORDER BY system_number ASC",
            [$target['id']]
        );
        $usedSet = array_flip(array_column($usedNums, 'system_number'));
        $nextSysNum = null;
        for ($slot = 1; $slot <= $maxPerSector + 50; $slot++) {
            if (!isset($usedSet[$slot])) { $nextSysNum = $slot; break; }
        }
        if ($nextSysNum === null) continue;

        // System & Spieler verschieben
        $db->execute(
            "UPDATE systems SET sector_id=?, system_number=? WHERE player_id=? AND sector_id=?",
            [$target['id'], $nextSysNum, $p['id'], $p['old_sector_id']]
        );
        $db->execute("UPDATE players SET sector_id=?, relocation_pending=0 WHERE id=?",
            [$target['id'], $p['id']]);

        // Zähler
        $db->execute("UPDATE sectors SET player_count=GREATEST(0,player_count-1) WHERE id=?", [$p['old_sector_id']]);
        $db->execute("UPDATE sectors SET player_count=player_count+1 WHERE id=?", [$target['id']]);

        // Nachricht an Spieler
        $db->insert('messages', [
            'player_id' => $p['id'],
            'type'      => 'sector',
            'subject'   => 'Sektorumzug',
            'body'      => "Glückwunsch! Du wurdest in Sektor {$target['number']} (System {$nextSysNum}) versetzt.",
            'sent_at'   => date('Y-m-d H:i:s'),
        ]);

        echo "[RELOC] Spieler {$p['id']} → Sektor {$target['number']}:{$nextSysNum}\n";
    }
}

// =============================================================================
function loadServerCfg(Database $db, array $server, Database $portalDb): array
{
    $defaults = require ROOT . '/config/server_defaults.php';
    $rows = $portalDb->fetchAll(
        "SELECT config_key, config_value FROM server_config WHERE server_id=?",
        [$server['id']]
    );
    foreach ($rows as $r) $defaults[$r['config_key']] = $r['config_value'];
    return $defaults;
}
