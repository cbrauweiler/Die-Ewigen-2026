<?php
/**
 * Master-Cron – läuft jede Minute
 * Crontab: * * * * * /usr/local/bin/php /volume2/web/Projekte/Die-Ewigen/cron/cron.php >> /var/log/die-ewigen-cron.log 2>&1
 */
define('ROOT', dirname(__DIR__));

// Zeitzone vor jedem date()-Aufruf setzen, sonst läuft die CLI in System-TZ
// (oft UTC) während die Web-Requests Europe/Berlin nutzen — Folge: messages
// aus dem Cron bekommen einen sent_at, der gegenüber Web-Inserts um die
// TZ-Differenz versetzt ist.
$portalCfg = require ROOT . '/config/portal.php';
date_default_timezone_set($portalCfg['app']['timezone'] ?? 'Europe/Berlin');

$minute = (int)date('i');
// Minuten seit Epoch: damit funktionieren auch Intervalle > 60 min (z. B. 120),
// bei denen „Minute der Stunde % Intervall“ nie oder zu oft 0 ergäbe.
$epochMinute = intdiv(time(), 60);

// Autoloader (PSR-4: DieEwigen\... → src/...), wie in index.php
spl_autoload_register(function (string $class): void {
    if (!str_starts_with($class, 'DieEwigen\\')) return;
    $file = ROOT . '/src/' . str_replace('\\', '/', substr($class, strlen('DieEwigen\\'))) . '.php';
    if (is_file($file)) require $file;
});

// Wartungsmodus (Update läuft) → keine Ticks. Herzschlag trotzdem setzen, sonst meldet
// die Alarmierung nach dem Update einen „Cron-Ausfall“.
if (is_file(ROOT . '/storage/maintenance.flag')) {
    echo '[CRON] Wartungsmodus aktiv – Ticks übersprungen (' . date('H:i') . ")\n";
    try { \DieEwigen\Core\Settings::set('cron_last_run', (string)time()); } catch (\Throwable) {}
    exit(0);
}

use DieEwigen\Core\Database;
use DieEwigen\Core\NpcCommander;
use DieEwigen\Core\NpcProfile;
use DieEwigen\Core\RoundManager;
use DieEwigen\Core\TickLog;

// Lock: läuft der vorige Aufruf noch, wird dieser übersprungen. Fällige WT/KT gehen dabei
// nicht verloren – TickLog::claim() holt sie im nächsten Aufruf nach – und es wird protokolliert.
$lockFile = ROOT . '/cron/cron.lock';
$lockFp   = fopen($lockFile, 'w');
if (!flock($lockFp, LOCK_EX | LOCK_NB)) {
    try {
        TickLog::write(Database::portal(), 0, 'cron', 'skipped', null, null, null,
            'Vorheriger Cron-Lauf läuft noch – Aufruf übersprungen, fällige Ticks folgen im nächsten Lauf.');
    } catch (\Throwable) {
    }
    exit(0);
}
register_shutdown_function(function() use ($lockFp) {
    flock($lockFp, LOCK_UN); fclose($lockFp);
});

// Herzschlag: lag der letzte Lauf zu lange zurück, meldet die Alarmierung den Ausfall
try { \DieEwigen\Core\Alerts::cronHeartbeat(); } catch (\Throwable $e) { echo "[CRON] Herzschlag FEHLER: " . $e->getMessage() . "\n"; }

// PHP-Binary des aktuell laufenden Prozesses
$phpBin = PHP_BINARY;

$portalDb = Database::portal();
$servers  = $portalDb->fetchAll("SELECT * FROM servers WHERE status IN ('active','relocation') AND ticks_enabled = 1");

foreach ($servers as $server) {
    $rows = $portalDb->fetchAll(
        "SELECT config_key, config_value FROM server_config WHERE server_id=?",
        [$server['id']]
    );
    $defaults = require ROOT . '/config/server_defaults.php';
    $cfg = $defaults;
    foreach ($rows as $r) $cfg[$r['config_key']] = $r['config_value'];

    $wtInterval = max(1, (int)($cfg['wt_interval'] ?? 60));
    $ktInterval = max(1, (int)($cfg['kt_interval'] ?? 3));
    $npcEnabled = (int)($cfg['npc_enabled'] ?? 0);

    $sid    = (int)$server['id'];
    $srvDbT = Database::named($server['db_name']);
    $tickNo = fn(string $t) => fn() => (int)$srvDbT->fetchValue(
        "SELECT COALESCE(MAX(tick_number),0) FROM tick_log WHERE type = ?", [$t]);

    // WT/KT nach Zeitfenstern (TickLog::claim): ausgefallene Cron-Aufrufe werden nachgeholt,
    // jeder Lauf landet im Protokoll (Admin → Server → Log)
    $wtDue = TickLog::claim($portalDb, $sid, 'wt', $epochMinute, $wtInterval);
    if ($wtDue !== null) {
        echo "[CRON] WT: {$server['slug']}\n";
        TickLog::run($portalDb, $sid, 'wt', ROOT . '/cron/wt.php', $server['slug'], $tickNo('wt'), $wtDue);
    }

    $ktDue = TickLog::claim($portalDb, $sid, 'kt', $epochMinute, $ktInterval);
    if ($ktDue !== null) {
        echo "[CRON] KT: {$server['slug']}\n";
        TickLog::run($portalDb, $sid, 'kt', ROOT . '/cron/kt.php', $server['slug'], $tickNo('kt'), $ktDue);
    }

    if ($npcEnabled && $wtDue !== null) {
        echo "[CRON] NPC: {$server['slug']}\n";
        TickLog::run($portalDb, $sid, 'npc', ROOT . '/cron/npc.php', $server['slug']);
    }

    // NPC-Präsenz (online NPCs minütlich als aktiv markieren) + Kampf-KI
    // (Sektorverteidigung) – minütlich, damit Verteidiger rechtzeitig starten.
    if ($npcEnabled) {
        try {
            $srvDb = Database::server($server['slug']);
            \DieEwigen\Core\UnitTemplates::useServer($sid);
            NpcProfile::touchOnline($srvDb, $cfg);
            foreach ((new NpcCommander($srvDb, $server['slug'], $cfg, $portalDb))->run() as $line) {
                echo "[NPC-KI] {$server['slug']}: {$line}\n";
            }
        } catch (\Throwable $e) {
            echo "[CRON] NPC-KI FEHLER {$server['slug']}: " . $e->getMessage() . "\n";
        }
    }

    // Statistik: Punkte + Kollektoren alle 6 Stunden (0/6/12/18 Uhr) festhalten; ein
    // ausgefallener Aufruf wird beim nächsten nachgeholt (1 Prüfabfrage pro Minute)
    if (\DieEwigen\Core\PlayerStats::snapshot($srvDbT)) {
        echo "[CRON] Statistik-Messpunkt: {$server['slug']}\n";
    }

    if ($minute % 10 === 0) {
        echo "[CRON] Relocation: {$server['slug']}\n";
        TickLog::run($portalDb, $sid, 'relocation', ROOT . '/cron/relocation.php', $server['slug']);
    }
}

// =============================================================================
// Battleround/Reset-Scheduling — läuft auch wenn ticks_enabled=0, weil genau
// das die Zustände sind in denen Auto-Reset und Neue-Runde-Start fällig werden.
// =============================================================================
$scheduledServers = $portalDb->fetchAll(
    "SELECT * FROM servers
     WHERE status IN ('active','relocation')
       AND (battleround_start_at IS NOT NULL
         OR battleround_end_at   IS NOT NULL
         OR next_round_start_at  IS NOT NULL)"
);
$nowSql = date('Y-m-d H:i:s');
$rm     = new RoundManager($portalDb);

foreach ($scheduledServers as $srv) {
    $sid = (int)$srv['id'];

    // 1) Battleround starten (z.B. von wt.php nach Rundenende geplant).
    //    Werte aus server_config — Defaults aus config/server_defaults.php.
    if (!empty($srv['battleround_start_at'])
        && $srv['battleround_start_at'] <= $nowSql
        && (int)$srv['battleround_active'] === 0) {
        echo "[CRON] Auto-Battleround start: {$srv['slug']}\n";
        $defaults = require ROOT . '/config/server_defaults.php';
        $rows     = $portalDb->fetchAll(
            "SELECT config_key, config_value FROM server_config WHERE server_id = ?",
            [$sid]
        );
        $sCfg = $defaults;
        foreach ($rows as $r) $sCfg[$r['config_key']] = $r['config_value'];

        try {
            $rm->startBattleround($sid, [
                'multiplex'       => (int)($sCfg['battleround_multiplex']       ?? 0),
                'dyharra'         => (int)($sCfg['battleround_dyharra']         ?? 0),
                'iradium'         => (int)($sCfg['battleround_iradium']         ?? 0),
                'eternium'        => (int)($sCfg['battleround_eternium']        ?? 0),
                'tronic'          => (int)($sCfg['battleround_tronic']          ?? 0),
                'collectors'      => (int)($sCfg['battleround_collectors']      ?? 0),
                'include_npc'     => (int)($sCfg['battleround_include_npc']     ?? 0) === 1,
                'include_sector1' => (int)($sCfg['battleround_include_sector1'] ?? 0) === 1,
            ]);
        } catch (\Throwable $e) {
            echo "[CRON]   FEHLER: ".$e->getMessage()."\n";
        }
    }

    // 2a) Vorwarnung an Spieler, die beim geplanten Reset nicht übernommen werden
    if (!empty($srv['battleround_end_at']) && $srv['battleround_end_at'] > $nowSql) {
        try {
            $warned = $rm->warnPurgeCandidates($srv, Database::named($srv['db_name']), $rm->serverConfig($sid));
            if ($warned) echo "[CRON] Reset-Vorwarnung an {$warned} Spieler: {$srv['slug']}\n";
        } catch (\Throwable $e) {
            echo "[CRON]   Vorwarnung FEHLER: ".$e->getMessage()."\n";
        }
    }

    // 2) Battleround beenden + Rundenreset
    if (!empty($srv['battleround_end_at']) && $srv['battleround_end_at'] <= $nowSql) {
        echo "[CRON] Auto-Reset: {$srv['slug']}\n";
        try {
            $rm->endRoundAndReset($sid);
        } catch (\Throwable $e) {
            echo "[CRON]   FEHLER: ".$e->getMessage()."\n";
        }
    }

    // 3) Neue Runde starten (Ticks an)
    if (!empty($srv['next_round_start_at']) && $srv['next_round_start_at'] <= $nowSql) {
        echo "[CRON] Auto-Start neue Runde: {$srv['slug']}\n";
        try {
            $rm->startNewRound($sid);
        } catch (\Throwable $e) {
            echo "[CRON]   FEHLER: ".$e->getMessage()."\n";
        }
    }
}

// =============================================================================
// Portal: Mail-Warteschlange, Aufräumen, Datensparsamkeit
// =============================================================================
try {
    $mailStats = \DieEwigen\Core\Mailer::processQueue();
    if ($mailStats['sent'] || $mailStats['failed']) {
        echo "[CRON] Mails: {$mailStats['sent']} gesendet, {$mailStats['failed']} fehlgeschlagen\n";
    }
} catch (\Throwable $e) {
    echo "[CRON] Mail-Warteschlange FEHLER: " . $e->getMessage() . "\n";
}

// Angriffswarnungen (Mail/Push/Discord): Warteschlange aus FleetDispatcher::send bündeln und senden
try {
    $nStats = \DieEwigen\Core\AttackNotify::process($portalDb);
    if ($nStats['sent'] || $nStats['waiting']) echo "[CRON] Angriffswarnungen: {$nStats['sent']} gesendet, {$nStats['waiting']} warten\n";
} catch (\Throwable $e) {
    echo "[CRON] Angriffswarnungen FEHLER: " . $e->getMessage() . "\n";
}

// stündlich: abgelaufene Tokens + nie bestätigte Registrierungen (48 h)
if ((int)date('i') === 7) {
    try {
        \DieEwigen\Core\AccountMail::cleanup();
    } catch (\Throwable $e) {
        echo "[CRON] Account-Aufräumen FEHLER: " . $e->getMessage() . "\n";
    }
}

// täglich 03:17: IP/Browserkennung in Protokollen nach log_retention_days entfernen
if (date('H:i') === '03:17') {
    TickLog::cleanup($portalDb, 30); // Tick-Protokoll 30 Tage
    $retDays = (int)\DieEwigen\Core\Settings::get('log_retention_days', '90');
    if ($retDays > 0) {
        $cut = date('Y-m-d H:i:s', time() - $retDays * 86400);
        try {
            $portalDb->execute("UPDATE account_log SET ip_address = NULL, user_agent = NULL
                                WHERE created_at < ? AND (ip_address IS NOT NULL OR user_agent IS NOT NULL)", [$cut]);
        } catch (\Throwable $e) {}
        foreach ($portalDb->fetchAll("SELECT slug, db_name FROM servers") as $srvL) {
            try {
                Database::named($srvL['db_name'])->execute("UPDATE action_log SET ip_address = NULL, user_agent = NULL
                                WHERE created_at < ? AND (ip_address IS NOT NULL OR user_agent IS NOT NULL)", [$cut]);
            } catch (\Throwable $e) {}
        }
    }
}

// =============================================================================
// Betrieb: Datenbank-Backup (eigener Prozess) + Alarmierung
// =============================================================================
try {
    $bk = \DieEwigen\Core\DbBackup::settings();
    if ($bk['enabled'] && date('H:i') === $bk['time']) {
        echo "[CRON] Datenbank-Backup gestartet\n";
        \DieEwigen\Core\DbBackup::spawn();
    }
} catch (\Throwable $e) {
    echo "[CRON] Backup-Start FEHLER: " . $e->getMessage() . "\n";
}
try {
    foreach (\DieEwigen\Core\Alerts::evaluate($portalDb) as $a) echo "[CRON] Alarm: {$a}\n";
} catch (\Throwable $e) {
    echo "[CRON] Alarmprüfung FEHLER: " . $e->getMessage() . "\n";
}
