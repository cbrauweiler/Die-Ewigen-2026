<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * TickLog – Taktung und Protokoll der Cron-Läufe (WT, KT, NPC, Umzug) je Server.
 *
 * Taktung über Zeitfenster („Slots“) statt „Minute % Intervall == 0“: Slot = ⌊Minute seit
 * Epoch ÷ Intervall⌋. Ein Tick ist fällig, sobald der aktuelle Slot größer ist als der
 * zuletzt ausgeführte (`tick_schedule`). Fällt ein Cron-Aufruf aus (Lock, weil der vorige
 * Lauf noch rechnet, Server kurz weg), holt der nächste Aufruf den Tick nach – vorher war
 * er einfach verschluckt. Mehrere verpasste Fenster werden NICHT nachgeholt (nur einer),
 * aber als Warnung protokolliert.
 *
 * Jeder Lauf landet in der Portal-DB `tick_runs` (Admin → Server → Log): Status
 * ok/warning/error/skipped, Dauer, Tick-Nummer, Kurzmeldung und die komplette Ausgabe.
 */
final class TickLog
{
    public const TYPES = ['wt' => 'WT', 'kt' => 'KT', 'npc' => 'NPC', 'relocation' => 'Umzug', 'cron' => 'Cron', 'backup' => 'Backup'];
    public const STATUS = ['ok' => 'OK', 'warning' => 'Warnung', 'error' => 'Fehler', 'skipped' => 'Übersprungen'];
    private const MAX_OUTPUT = 60000;

    private static bool $ready = false;

    public static function ensureTables(Database $portal): void
    {
        if (self::$ready) return;
        try {
            $portal->execute("CREATE TABLE IF NOT EXISTS `tick_runs` (
                `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `server_id`   INT UNSIGNED NOT NULL DEFAULT 0,
                `type`        VARCHAR(16)  NOT NULL,
                `status`      VARCHAR(10)  NOT NULL DEFAULT 'ok',
                `started_at`  DATETIME     NOT NULL,
                `duration_ms` INT UNSIGNED NULL,
                `tick_number` INT UNSIGNED NULL,
                `message`     VARCHAR(255) NULL,
                `output`      MEDIUMTEXT   NULL,
                PRIMARY KEY (`id`),
                KEY `idx_tr_server` (`server_id`, `started_at`),
                KEY `idx_tr_filter` (`server_id`, `type`, `status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $portal->execute("CREATE TABLE IF NOT EXISTS `tick_schedule` (
                `server_id` INT UNSIGNED NOT NULL,
                `type`      VARCHAR(16)  NOT NULL,
                `last_slot` BIGINT       NOT NULL,
                PRIMARY KEY (`server_id`, `type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable) {
        }
        self::$ready = true;
    }

    /**
     * Fällig? Reserviert den Slot sofort (vor dem Lauf), damit ein paralleler Aufruf ihn
     * nicht doppelt ausführt. Rückgabe null = nicht fällig, sonst ['missed' => n, 'late' => bool].
     */
    public static function claim(Database $portal, int $serverId, string $type, int $epochMinute, int $interval): ?array
    {
        self::ensureTables($portal);
        $interval = max(1, $interval);
        $slot     = intdiv($epochMinute, $interval);
        $onTime   = $epochMinute % $interval === 0;
        try {
            $last = $portal->fetchValue("SELECT last_slot FROM tick_schedule WHERE server_id = ? AND type = ?", [$serverId, $type]);
            if ($last === null || $last === false) {
                // Erster Lauf mit der neuen Taktung: verhalten wie bisher (nur zur vollen Intervallminute)
                $portal->execute("INSERT IGNORE INTO tick_schedule (server_id, type, last_slot) VALUES (?, ?, ?)",
                    [$serverId, $type, $onTime ? $slot - 1 : $slot]);
                $last = $onTime ? $slot - 1 : $slot;
            }
            $last = (int)$last;
            if ($slot <= $last) return null;
            // Intervall verkleinert/vergrößert → alter Slot passt nicht mehr: neu einrasten
            if ($slot - $last > 10000) $last = $slot - 1;
            $st = $portal->pdo()->prepare("UPDATE tick_schedule SET last_slot = ? WHERE server_id = ? AND type = ? AND last_slot = ?");
            $st->execute([$slot, $serverId, $type, $last]);
            if ($st->rowCount() !== 1) return null; // anderer Prozess war schneller
            return ['missed' => max(0, $slot - $last - 1), 'late' => !$onTime];
        } catch (\Throwable) {
            // Fallback ohne Tabelle: alte Regel
            return $onTime ? ['missed' => 0, 'late' => false] : null;
        }
    }

    /**
     * Skript (cron/wt.php …) als eigenen Prozess starten, Ausgabe durchreichen und protokollieren.
     * $tickCounter: fn(): int – liefert die aktuelle Tick-Nummer (vorher/nachher), um „kein Tick
     * gezählt“ zu erkennen (z. B. runWT() mit Ausnahme abgebrochen).
     */
    public static function run(Database $portal, int $serverId, string $type, string $script, string $slug,
                               ?callable $tickCounter = null, array $note = []): string
    {
        $before = null;
        if ($tickCounter) { try { $before = (int)$tickCounter(); } catch (\Throwable) {} }

        $started = date('Y-m-d H:i:s');
        $t0      = microtime(true);
        $cmd     = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($slug) . ' 2>&1';
        $output  = '';
        $exit    = 0;
        $proc = @proc_open($cmd, [1 => ['pipe', 'w']], $pipes);
        if (is_resource($proc)) {
            while (($line = fgets($pipes[1])) !== false) {
                echo $line;
                if (strlen($output) < self::MAX_OUTPUT) $output .= $line;
            }
            fclose($pipes[1]);
            $exit = proc_close($proc);
        } else {
            $output = "Prozess konnte nicht gestartet werden: {$cmd}\n";
            $exit   = -1;
            echo $output;
        }
        $ms = (int)round((microtime(true) - $t0) * 1000);

        $after = null;
        if ($tickCounter) { try { $after = (int)$tickCounter(); } catch (\Throwable) {} }

        [$status, $message] = self::classify($output, $exit);
        if ($before !== null && $after !== null && $after <= $before && $status !== 'error') {
            $status  = 'error';
            $message = 'Kein ' . (self::TYPES[$type] ?? $type) . ' gezählt (tick_log unverändert)' . ($message ? ' – ' . $message : '');
        }
        if (!empty($note['missed'])) {
            if ($status === 'ok') $status = 'warning';
            $message = trim($note['missed'] . ' Takt(e) verpasst, nur einer nachgeholt. ' . $message);
        } elseif (!empty($note['late'])) {
            if ($status === 'ok') $status = 'warning';
            $message = trim('Verspätet nachgeholt (Cron-Aufruf zur Taktminute fiel aus). ' . $message);
        }

        self::write($portal, $serverId, $type, $status, $started, $ms, $after ?: null, $message, $output);
        return $status;
    }

    /** Freien Eintrag schreiben (z. B. „Cron übersprungen“). */
    public static function write(Database $portal, int $serverId, string $type, string $status, ?string $started,
                                 ?int $ms, ?int $tick, ?string $message, ?string $output = null): void
    {
        self::ensureTables($portal);
        try {
            $portal->insert('tick_runs', [
                'server_id'   => $serverId,
                'type'        => $type,
                'status'      => $status,
                'started_at'  => $started ?? date('Y-m-d H:i:s'),
                'duration_ms' => $ms,
                'tick_number' => $tick,
                'message'     => $message !== null ? mb_substr($message, 0, 255) : null,
                'output'      => $output,
            ]);
        } catch (\Throwable) {
        }
    }

    /** Status aus Exit-Code und Ausgabe ableiten: [status, Kurzmeldung]. */
    public static function classify(string $output, int $exit): array
    {
        $first = function (string $re) use ($output): ?string {
            foreach (preg_split('/\R/', $output) as $l) if (preg_match($re, $l)) return trim($l);
            return null;
        };
        if ($line = $first('/Fatal error|Uncaught|FEHLER|Fehler:|Exception|SQLSTATE/i')) return ['error', $line];
        if ($exit !== 0) return ['error', "Exit-Code {$exit}"];
        if ($line = $first('/\bWarning:|\bDeprecated:|\bNotice:|nicht gespeichert|fehlgeschlagen/i')) return ['warning', $line];
        if ($line = $first('/Fertig in \d+ ?ms|Fertig\./')) return ['ok', $line];
        return ['ok', null];
    }

    /** Alte Einträge löschen (täglich aus cron.php). */
    public static function cleanup(Database $portal, int $days = 30): void
    {
        self::ensureTables($portal);
        try {
            $portal->execute("DELETE FROM tick_runs WHERE started_at < ?", [date('Y-m-d H:i:s', time() - max(1, $days) * 86400)]);
        } catch (\Throwable) {
        }
    }
}
