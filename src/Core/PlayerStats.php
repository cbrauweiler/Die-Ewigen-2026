<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Spielerstatistik (Original: statistics.php) – EINZIGE Stelle für die Regeln.
 *
 *  - Verlauf: Punkte + Kollektoren aller Spieler werden alle 6 Stunden (0, 6, 12, 18 Uhr)
 *    in `player_stats` festgehalten (cron.php → snapshot(); fällt ein Aufruf aus, holt der
 *    nächste den Zeitpunkt nach). Rundenreset leert die Tabelle → Verlauf = ganze Runde.
 *  - Onlinezeiten: je Spieler, Tag und Stunde die höchste Stufe in `player_activity`
 *    (0 = inaktiv, 1 = nur Chat, 2 = aktiv) – wie Original de_user_stat.h0…h23.
 *    GameController::init() meldet jede Seite (Stufe 2), ChatController Chat-Nutzung (1);
 *    Chat-Abfragen im Hintergrund zählen nicht. Pro Stunde höchstens ein Schreibzugriff
 *    (Session-Cache).
 *  - Kollektorenraub: aus `battle_reports.result_json` (attackers[].collectors_stolen),
 *    also ohne eigene Tabelle und automatisch auf die laufende Runde beschränkt.
 */
final class PlayerStats
{
    public const LEVELS = [0 => 'inaktiv', 1 => 'nur Chat aktiv', 2 => 'aktiv'];
    public const SNAPSHOT_HOURS = 6;
    public const ACTIVITY_DAYS = 7;

    private static array $ready = [];

    public static function ensureTables(Database $db): void
    {
        $key = spl_object_id($db);
        if (isset(self::$ready[$key])) return;
        self::$ready[$key] = true;
        try {
            $db->execute("CREATE TABLE IF NOT EXISTS `player_stats` (
                `player_id`  INT UNSIGNED    NOT NULL,
                `taken_at`   DATETIME        NOT NULL,
                `points`     BIGINT          NOT NULL DEFAULT 0,
                `collectors` INT UNSIGNED    NOT NULL DEFAULT 0,
                `rank_pos`   SMALLINT UNSIGNED DEFAULT NULL,
                PRIMARY KEY (`player_id`, `taken_at`),
                KEY `idx_ps_taken` (`taken_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $db->execute("CREATE TABLE IF NOT EXISTS `player_activity` (
                `player_id` INT UNSIGNED     NOT NULL,
                `day`       DATE             NOT NULL,
                `hour`      TINYINT UNSIGNED NOT NULL,
                `level`     TINYINT UNSIGNED NOT NULL DEFAULT 2,
                PRIMARY KEY (`player_id`, `day`, `hour`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable) {
        }
    }

    // ── Verlauf ─────────────────────────────────────────────────────────────

    /** Zeitpunkt des aktuellen 6-Stunden-Fensters (z. B. 2026-12-07 12:00:00). */
    public static function currentSlot(?int $now = null): string
    {
        $now ??= time();
        $h = intdiv((int)date('G', $now), self::SNAPSHOT_HOURS) * self::SNAPSHOT_HOURS;
        return date('Y-m-d', $now) . sprintf(' %02d:00:00', $h);
    }

    /** Punkte + Kollektoren aller Spieler festhalten, falls für das aktuelle Fenster noch nicht geschehen. */
    public static function snapshot(Database $db, ?int $now = null): bool
    {
        self::ensureTables($db);
        $slot = self::currentSlot($now);
        try {
            if ($db->fetchValue("SELECT 1 FROM player_stats WHERE taken_at = ? LIMIT 1", [$slot])) return false;
            $db->execute(
                "INSERT IGNORE INTO player_stats (player_id, taken_at, points, collectors)
                 SELECT p.id, ?, COALESCE(p.points, 0), COALESCE(c.quantity, 0)
                   FROM players p LEFT JOIN collectors c ON c.player_id = p.id",
                [$slot]
            );
            // Ranglistenplätze zum selben Messpunkt (Positionsänderungen in der Rangliste)
            Ranking::snapshot($db, $slot);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Verlauf eines Spielers: [['t' => 'Y-m-d H:i:s', 'points' => n, 'collectors' => n], …] (älteste zuerst). */
    /** Zeitraum der Verlaufsdiagramme in Tagen. */
    public const SERIES_DAYS = 7;

    /** Messpunkte der letzten SERIES_DAYS Tage (PHP-Zeit, nicht NOW() – Zeitzonen können abweichen). */
    public static function series(Database $db, int $pid): array
    {
        self::ensureTables($db);
        $since = date('Y-m-d H:i:s', time() - self::SERIES_DAYS * 86400);
        try {
            return array_map(fn($r) => [
                't'          => (string)$r['taken_at'],
                'points'     => (int)$r['points'],
                'collectors' => (int)$r['collectors'],
            ], $db->fetchAll("SELECT taken_at, points, collectors FROM player_stats WHERE player_id = ? AND taken_at >= ? ORDER BY taken_at", [$pid, $since]));
        } catch (\Throwable) {
            return [];
        }
    }

    // ── Onlinezeiten ────────────────────────────────────────────────────────

    /** Aktivität in der laufenden Stunde melden (höchste Stufe zählt). */
    public static function track(Database $db, string $slug, int $pid, int $level): void
    {
        if ($level <= 0) return;
        $hourKey = date('Y-m-d H');
        $cache   = &$_SESSION['__activity'][$slug];
        if (is_array($cache ?? null) && ($cache[0] ?? '') === $hourKey && (int)($cache[1] ?? 0) >= $level) return;
        self::ensureTables($db);
        try {
            $db->execute(
                "INSERT INTO player_activity (player_id, day, hour, level) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE level = GREATEST(level, VALUES(level))",
                [$pid, date('Y-m-d'), (int)date('G'), $level]
            );
            $cache = [$hourKey, max($level, ($cache[0] ?? '') === $hourKey ? (int)($cache[1] ?? 0) : 0)];
        } catch (\Throwable) {
        }
    }

    /**
     * Raster der letzten Tage, neuester zuerst: [['day' => 'Y-m-d', 'hours' => [0..23 => Stufe]], …].
     * Stunden nach „jetzt“ sind null (noch nicht vergangen).
     */
    public static function activity(Database $db, int $pid, int $days = self::ACTIVITY_DAYS): array
    {
        self::ensureTables($db);
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $have = [];
        try {
            foreach ($db->fetchAll("SELECT day, hour, level FROM player_activity WHERE player_id = ? AND day >= ?", [$pid, $from]) as $r) {
                $have[(string)$r['day']][(int)$r['hour']] = (int)$r['level'];
            }
        } catch (\Throwable) {
        }
        $today = date('Y-m-d');
        $nowH  = (int)date('G');
        $out   = [];
        for ($i = 0; $i < $days; $i++) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $hours = [];
            for ($h = 0; $h < 24; $h++) {
                $hours[$h] = ($d === $today && $h > $nowH) ? null : ($have[$d][$h] ?? 0);
            }
            $out[] = ['day' => $d, 'hours' => $hours];
        }
        return $out;
    }

    // ── Kollektorenraub ─────────────────────────────────────────────────────

    /**
     * ['stolen' => eigene Beute, 'lost' => an andere verloren], je Eintrag:
     * time, report_id, player_id, name, coord (zum Kampfzeitpunkt), quantity. Neueste zuerst.
     */
    public static function collectorThefts(Database $db, int $pid): array
    {
        $out = ['stolen' => [], 'lost' => []];
        try {
            // Mehrere Angreifer je Kampf möglich → eigene Beteiligung über die Angreiferliste im Bericht
            $rows = $db->fetchAll(
                "SELECT id, attacker_id, defender_id, happened_at, result_json FROM battle_reports
                  WHERE collectors_stolen > 0
                    AND (defender_id = ? OR attacker_id = ?
                         OR JSON_CONTAINS(JSON_EXTRACT(result_json, '$.attackers[*].player_id'), ?))
                  ORDER BY happened_at DESC, id DESC",
                [$pid, $pid, (string)$pid]
            );
        } catch (\Throwable) {
            // Fallback ohne JSON_SEARCH (z. B. sehr alte MySQL): alle Berichte mit Raub, Filter in PHP
            try {
                $rows = $db->fetchAll(
                    "SELECT id, attacker_id, defender_id, happened_at, result_json FROM battle_reports
                      WHERE collectors_stolen > 0 ORDER BY happened_at DESC, id DESC");
            } catch (\Throwable) {
                return $out;
            }
        }

        foreach ($rows as $r) {
            $data = json_decode((string)$r['result_json'], true) ?: [];
            $def  = $data['defender'] ?? [];
            $defId = (int)($def['player_id'] ?? $r['defender_id'] ?? 0);
            foreach ($data['attackers'] ?? [] as $a) {
                $qty = (int)($a['collectors_stolen'] ?? 0);
                if ($qty <= 0) continue;
                $attId = (int)($a['player_id'] ?? 0);
                if ($attId === $pid) {
                    $out['stolen'][] = [
                        'time' => (string)$r['happened_at'], 'report_id' => (int)$r['id'], 'quantity' => $qty,
                        'player_id' => $defId, 'name' => (string)($def['player_name'] ?? ''), 'coord' => (string)($def['coord'] ?? ''),
                    ];
                } elseif ($defId === $pid) {
                    $out['lost'][] = [
                        'time' => (string)$r['happened_at'], 'report_id' => (int)$r['id'], 'quantity' => $qty,
                        'player_id' => $attId, 'name' => (string)($a['player_name'] ?? ''), 'coord' => (string)($a['coord'] ?? ''),
                    ];
                }
            }
        }
        return $out;
    }
}
