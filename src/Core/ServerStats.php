<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Öffentliche Serverstatistik (Menü Statistik → Server): anonyme Summen über alle
 * Spieler eines Servers – keine Namen, keine Koordinaten, keine Einzelwerte.
 *
 *   overview  – Spieler, NPCs, aktiv in 24 h, Allianzen, belegte Sektoren, Punkte, Kollektoren
 *   races     – Rassenverteilung (Spieler und NPCs getrennt)
 *   classes   – Schiffsklassen gesamt (Bestand aus `ships`)
 *   moves     – Flottenbewegungen nach Auftrag (wie Allianzflotten, nur anonym);
 *               getarnte Schiffe angreifender Flotten zählen nicht mit (Techtree::visibleShips)
 *   cols      – Kollektoren: Bestand, durch Kämpfe erbeutet (von Spielern / von NPCs), Raubzüge
 *   battles   – Kämpfe der Runde, letzte 24 h, Siegquote der Angreifer
 *   series    – Summe Punkte/Kollektoren aller Spieler je Messpunkt (player_stats, 7 Tage)
 *
 * Ergebnis wird je Server CACHE_SEC Sekunden in storage/cache zwischengespeichert,
 * damit die Seite bei vielen Spielern nicht jedes Mal alle Tabellen summiert.
 */
final class ServerStats
{
    public const CACHE_SEC = 300;
    public const MOVES = [
        'attack'   => 'Angriff',
        'defend'   => 'Verteidigung',
        'return'   => 'Rückflug',
        'mission'  => 'Mission',
        'home'     => 'Stationiert',
    ];

    public static function get(Database $db, string $slug): array
    {
        $file = ROOT . '/storage/cache/serverstats_' . preg_replace('/[^a-z0-9_]/i', '', $slug) . '.json';
        if (is_file($file) && filemtime($file) > time() - self::CACHE_SEC) {
            $data = json_decode((string)@file_get_contents($file), true);
            if (is_array($data)) return $data;
        }
        $data = self::compute($db);
        $dir = dirname($file);
        if (is_dir($dir) || @mkdir($dir, 0775, true)) {
            @file_put_contents($file, json_encode($data), LOCK_EX);
        }
        return $data;
    }

    public static function compute(Database $db): array
    {
        $now = time();
        $day = date('Y-m-d H:i:s', $now - 86400);

        // ── Überblick ────────────────────────────────────────────────────────
        $p = $db->fetchOne(
            "SELECT SUM(is_npc = 0) AS humans, SUM(is_npc = 1) AS npcs,
                    SUM(is_npc = 0 AND last_active >= ?) AS active,
                    COALESCE(SUM(points), 0) AS points
               FROM players", [$day]) ?: [];
        $overview = [
            'humans'     => (int)($p['humans'] ?? 0),
            'npcs'       => (int)($p['npcs'] ?? 0),
            'active'     => (int)($p['active'] ?? 0),
            'points'     => (int)($p['points'] ?? 0),
            'alliances'  => (int)(self::safe(fn() => $db->fetchValue("SELECT COUNT(*) FROM alliances")) ?? 0),
            'sectors'    => (int)($db->fetchValue("SELECT COUNT(DISTINCT sector_id) FROM systems") ?? 0),
            'collectors' => (int)($db->fetchValue("SELECT COALESCE(SUM(quantity), 0) FROM collectors") ?? 0),
        ];

        // ── Rassen ───────────────────────────────────────────────────────────
        $races = [];
        foreach ($db->fetchAll("SELECT race, is_npc, COUNT(*) AS n FROM players GROUP BY race, is_npc") as $r) {
            $k = (string)$r['race'];
            $races[$k] ??= ['humans' => 0, 'npcs' => 0];
            $races[$k][(int)$r['is_npc'] === 1 ? 'npcs' : 'humans'] += (int)$r['n'];
        }

        // ── Schiffsklassen (Bestand) ─────────────────────────────────────────
        $classes = [];
        foreach ($db->fetchAll("SELECT ship_type, SUM(quantity) AS n FROM ships GROUP BY ship_type HAVING n > 0") as $r) {
            $classes[(string)$r['ship_type']] = (int)$r['n'];
        }

        // ── Flottenbewegungen (anonym, Schiffe je Auftrag und Klasse) ────────
        $moves = array_fill_keys(array_keys(self::MOVES), ['fleets' => 0, 'ships' => []]);
        foreach ($db->fetchAll(
            "SELECT f.status, f.mission, f.ships_json, p.race FROM fleets f JOIN players p ON p.id = f.player_id"
        ) as $f) {
            $kind = match (true) {
                $f['status'] === 'mission'                                  => 'mission',
                $f['status'] === 'returning'                                => 'return',
                $f['status'] === 'defending'                                => 'defend',
                $f['status'] === 'outbound' && $f['mission'] === 'attack'   => 'attack',
                $f['status'] === 'outbound'                                 => 'defend',
                default                                                     => 'home',
            };
            $ships = \DieEwigen\Models\Techtree::visibleShips((string)$f['race'], $f['ships_json'], $kind === 'attack');
            $ships = array_filter($ships, fn($q) => $q > 0);
            if (!$ships) continue;
            $moves[$kind]['fleets']++;
            foreach ($ships as $k => $q) $moves[$kind]['ships'][$k] = ($moves[$kind]['ships'][$k] ?? 0) + $q;
        }

        // ── Kämpfe + Kollektorenraub (Runde) ─────────────────────────────────
        $b = $db->fetchOne(
            "SELECT COUNT(*) AS n, SUM(winner = 'attacker') AS won, SUM(happened_at >= ?) AS day,
                    COALESCE(SUM(collectors_stolen), 0) AS stolen,
                    SUM(collectors_stolen > 0) AS raids,
                    COALESCE(MAX(collectors_stolen), 0) AS biggest,
                    COALESCE(SUM(IF(happened_at >= ?, collectors_stolen, 0)), 0) AS stolen_day
               FROM battle_reports", [$day, $day]) ?: [];
        $battles = [
            'total' => (int)($b['n'] ?? 0),
            'won'   => (int)($b['won'] ?? 0),
            'day'   => (int)($b['day'] ?? 0),
        ];
        // Erbeutet von Spielern / von NPCs (Angreifer-Einträge im Bericht)
        $npcIds = array_flip(array_map('intval', array_column($db->fetchAll("SELECT id FROM players WHERE is_npc = 1"), 'id')));
        $byHumans = 0; $byNpcs = 0;
        foreach ($db->fetchAll("SELECT attacker_id, collectors_stolen, result_json FROM battle_reports WHERE collectors_stolen > 0") as $r) {
            $rep = json_decode((string)$r['result_json'], true) ?: [];
            $att = $rep['attackers'] ?? [];
            if (!$att) {   // altes Format: alles dem ersten Angreifer zurechnen
                $att = [['player_id' => (int)$r['attacker_id'], 'collectors_stolen' => (int)$r['collectors_stolen']]];
            }
            foreach ($att as $a) {
                $n = (int)($a['collectors_stolen'] ?? 0);
                if (isset($npcIds[(int)($a['player_id'] ?? 0)])) $byNpcs += $n; else $byHumans += $n;
            }
        }
        $cols = [
            'total'      => $overview['collectors'],
            'avg'        => $overview['humans'] + $overview['npcs'] > 0
                            ? $overview['collectors'] / ($overview['humans'] + $overview['npcs']) : 0,
            'stolen'     => (int)($b['stolen'] ?? 0),
            'stolen_day' => (int)($b['stolen_day'] ?? 0),
            'raids'      => (int)($b['raids'] ?? 0),
            'biggest'    => (int)($b['biggest'] ?? 0),
            'by_humans'  => $byHumans,
            'by_npcs'    => $byNpcs,
        ];

        // ── Verlauf (Summe aller Spieler je Messpunkt) ───────────────────────
        $series = [];
        $since = date('Y-m-d H:i:s', $now - PlayerStats::SERIES_DAYS * 86400);
        foreach (self::safe(fn() => $db->fetchAll(
            "SELECT taken_at, SUM(points) AS points, SUM(collectors) AS collectors
               FROM player_stats WHERE taken_at >= ? GROUP BY taken_at ORDER BY taken_at", [$since])) ?? [] as $r) {
            $series[] = ['t' => (string)$r['taken_at'], 'points' => (int)$r['points'], 'collectors' => (int)$r['collectors']];
        }
        $series[] = ['t' => date('Y-m-d H:i:s', $now), 'points' => $overview['points'],
                     'collectors' => $overview['collectors'], 'now' => true];

        return [
            'at'       => date('Y-m-d H:i:s', $now),
            'overview' => $overview,
            'races'    => $races,
            'classes'  => $classes,
            'moves'    => $moves,
            'battles'  => $battles,
            'cols'     => $cols,
            'series'   => $series,
        ];
    }

    /** Schiffsklassen in Techtree-Reihenfolge mit neutralem Namen: [key => name]. */
    public static function shipNames(): array
    {
        $out = [];
        try {
            foreach (Database::portal()->fetchAll(
                "SELECT `key`, general_name FROM techtree_items WHERE category = 'ships' ORDER BY sort_order, id"
            ) as $r) {
                $out[(string)$r['key']] = (string)$r['general_name'];
            }
        } catch (\Throwable) {
        }
        return $out;
    }

    private static function safe(callable $fn): mixed
    {
        try { return $fn(); } catch (\Throwable) { return null; }
    }
}
