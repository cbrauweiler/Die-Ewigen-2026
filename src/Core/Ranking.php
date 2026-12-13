<?php

namespace DieEwigen\Core;

use DieEwigen\Models\Player;

/**
 * Rangliste (Spieler, Sektoren, Allianzen) und ihre Positionsänderungen.
 *
 * EINZIGE Stelle für die Reihenfolge: Seite und Messpunkt nutzen dieselben Abfragen,
 * damit „▲ 2“ genau zur angezeigten Liste passt. Positionen werden mit dem
 * Statistik-Messpunkt (PlayerStats::snapshot, 0/6/12/18 Uhr) festgehalten:
 * Spieler in `player_stats.rank_pos`, Sektoren/Allianzen in `rank_history`.
 * Die Seite vergleicht mit dem jüngsten Messpunkt.
 */
final class Ranking
{
    /** Anzeige-Grenze je Liste (Messpunkte speichern alle). */
    public const LIMIT = 100;

    private static array $ready = [];

    public static function ensureTable(Database $db): void
    {
        $key = spl_object_id($db);
        if (isset(self::$ready[$key])) return;
        self::$ready[$key] = true;
        try {
            $db->execute("CREATE TABLE IF NOT EXISTS `rank_history` (
                `kind`     CHAR(1)          NOT NULL,
                `ref_id`   INT UNSIGNED     NOT NULL,
                `taken_at` DATETIME         NOT NULL,
                `pos`      SMALLINT UNSIGNED NOT NULL,
                PRIMARY KEY (`kind`, `taken_at`, `ref_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable) {
        }
    }

    public static function players(Database $db, ?int $limit = self::LIMIT): array
    {
        $rankOrder = implode("','", Player::RANKS);
        return $db->fetchAll(
            "SELECT p.id, p.player_name, p.points, p.race, p.rank_label,
                    COALESCE(c.quantity, 0) AS collectors,
                    COALESCE(sec.number, '?') AS sector_num,
                    COALESCE(sys.system_number, '?') AS system_num
             FROM players p
             LEFT JOIN collectors c ON c.player_id = p.id
             LEFT JOIN systems sys ON sys.player_id = p.id
             LEFT JOIN sectors sec ON sec.id = sys.sector_id
             ORDER BY FIELD(p.rank_label, '{$rankOrder}') ASC, p.points DESC, p.player_name ASC, p.id ASC"
            . ($limit ? ' LIMIT ' . (int)$limit : '')
        );
    }

    /** Sektoren ohne Startsektor (1). */
    public static function sectors(Database $db, ?int $limit = self::LIMIT): array
    {
        return $db->fetchAll(
            "SELECT sec.id, sec.number, sec.sector_name AS sector_name,
                    SUM(p.points) AS total_points,
                    ROUND(AVG(p.points)) AS avg_points,
                    COUNT(p.id) AS member_count,
                    SUM(COALESCE(c.quantity,0)) AS total_collectors,
                    ROUND(AVG(COALESCE(c.quantity,0))) AS avg_collectors
             FROM sectors sec
             JOIN players p ON p.sector_id = sec.id
             LEFT JOIN collectors c ON c.player_id = p.id
             WHERE sec.number > 1
             GROUP BY sec.id
             ORDER BY total_points DESC, sec.number ASC"
            . ($limit ? ' LIMIT ' . (int)$limit : '')
        );
    }

    public static function alliances(Database $db, ?int $limit = self::LIMIT): array
    {
        return $db->fetchAll(
            "SELECT a.id, a.tag, a.name AS alliance_name,
                    COUNT(am.player_id) AS member_count,
                    SUM(p.points) AS total_points,
                    ROUND(AVG(p.points)) AS avg_points,
                    SUM(COALESCE(c.quantity,0)) AS total_collectors,
                    ROUND(AVG(COALESCE(c.quantity,0))) AS avg_collectors
             FROM alliances a
             JOIN alliance_members am ON am.alliance_id = a.id
             JOIN players p ON p.id = am.player_id
             LEFT JOIN collectors c ON c.player_id = p.id
             GROUP BY a.id
             ORDER BY total_points DESC, a.id ASC"
            . ($limit ? ' LIMIT ' . (int)$limit : '')
        );
    }

    /**
     * Positionen zum Messpunkt $takenAt festhalten (aus PlayerStats::snapshot, nach dem
     * Einfügen der player_stats-Zeilen). Fehler hier verhindern nie den Messpunkt.
     */
    public static function snapshot(Database $db, string $takenAt): void
    {
        try {
            $ids = array_column(self::players($db, null), 'id');
            foreach (array_chunk($ids, 500, true) as $chunk) {
                $case = '';
                $args = [];
                foreach ($chunk as $i => $id) { $case .= ' WHEN ? THEN ?'; $args[] = (int)$id; $args[] = $i + 1; }
                $args[] = $takenAt;
                $db->execute("UPDATE player_stats SET rank_pos = CASE player_id{$case} END
                              WHERE taken_at = ? AND player_id IN (" . implode(',', array_map('intval', $chunk)) . ")", $args);
            }
        } catch (\Throwable) {
            // Spalte fehlt (Migration noch nicht eingespielt) → nur keine Spieler-Positionen
        }
        self::ensureTable($db);
        try {
            $rows = [];
            foreach (['s' => self::sectors($db, null), 'a' => self::alliances($db, null)] as $kind => $list) {
                foreach (array_values($list) as $i => $r) $rows[] = [$kind, (int)$r['id'], $takenAt, $i + 1];
            }
            foreach (array_chunk($rows, 200) as $chunk) {
                $db->execute(
                    "INSERT IGNORE INTO rank_history (kind, ref_id, taken_at, pos) VALUES "
                    . implode(',', array_fill(0, count($chunk), '(?,?,?,?)')),
                    array_merge(...$chunk)
                );
            }
            // Positionen älter als 8 Tage braucht niemand mehr
            $db->execute("DELETE FROM rank_history WHERE taken_at < ?", [date('Y-m-d H:i:s', time() - 8 * 86400)]);
        } catch (\Throwable) {
        }
    }

    /**
     * Positionen beim jüngsten Messpunkt: ['at' => 'Y-m-d H:i:s'|null, 'pos' => [id => Platz]].
     * $kind: p (Spieler), s (Sektoren), a (Allianzen).
     */
    public static function previous(Database $db, string $kind): array
    {
        try {
            if ($kind === 'p') {
                $at = $db->fetchValue("SELECT MAX(taken_at) FROM player_stats WHERE rank_pos IS NOT NULL");
                if (!$at) return ['at' => null, 'pos' => []];
                $rows = $db->fetchAll("SELECT player_id AS id, rank_pos AS pos FROM player_stats WHERE taken_at = ? AND rank_pos IS NOT NULL", [$at]);
            } else {
                self::ensureTable($db);
                $at = $db->fetchValue("SELECT MAX(taken_at) FROM rank_history WHERE kind = ?", [$kind]);
                if (!$at) return ['at' => null, 'pos' => []];
                $rows = $db->fetchAll("SELECT ref_id AS id, pos FROM rank_history WHERE kind = ? AND taken_at = ?", [$kind, $at]);
            }
            return ['at' => (string)$at, 'pos' => array_column($rows, 'pos', 'id')];
        } catch (\Throwable) {
            return ['at' => null, 'pos' => []];
        }
    }

    /**
     * Änderung als ['cls' => up|down|same|new, 'text' => '▲ 3', 'title' => …] oder null
     * (kein Messpunkt vorhanden).
     */
    public static function delta(array $prev, int $id, int $pos): ?array
    {
        if ($prev['at'] === null) return null;
        $when = date('d.m. H:i', strtotime($prev['at'])) . ' Uhr';
        $old  = isset($prev['pos'][$id]) ? (int)$prev['pos'][$id] : null;
        if ($old === null) return ['cls' => 'new', 'text' => 'neu', 'title' => "Neu seit {$when}"];
        $d = $old - $pos;
        $n = abs($d) . (abs($d) === 1 ? ' Platz' : ' Plätze');
        if ($d > 0)  return ['cls' => 'up',   'text' => '▲ ' . $d, 'title' => "Platz {$old} am {$when} – {$n} gewonnen"];
        if ($d < 0)  return ['cls' => 'down', 'text' => '▼ ' . -$d, 'title' => "Platz {$old} am {$when} – {$n} verloren"];
        return ['cls' => 'same', 'text' => '–', 'title' => "Unverändert seit {$when}"];
    }
}
