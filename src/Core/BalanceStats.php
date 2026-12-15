<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Balance-Auswertung für Admins (Tools → Balance): was passiert in echten Kämpfen?
 *
 * Quelle: battle_reports der laufenden Runde (der Reset leert sie), in 500er-Blöcken und nur mit
 * den nötigen JSON-Teilen (der techtree_snapshot je Bericht wird nie geladen), dazu der aktuelle
 * Schiffsbestand. Ergebnis wird je Server + Zeitraum + Beteiligten (WHO) CACHE_SEC Sekunden zwischengespeichert.
 *
 * Kennzahlen:
 *  - je Rasse: Angriffe/Siegquote, Verteidigungen/Haltequote, verlorene vs. vernichtete Punkte (Effizienz),
 *    Ø HP-Verlust, erbeutete Kollektoren
 *  - Rassen-Matrix Angreifer × Verteidiger (Siegquote des Angreifers)
 *  - Mensch/NPC-Paarungen
 *  - Schiffsklassen und Türme: eingesetzt, verloren, Verlustquote (Angriff/Verteidigung getrennt)
 *  - Flottenzusammensetzung der Menschen je Rasse (Anteil am Flottenpunktwert je Klasse)
 */
final class BalanceStats
{
    public const CACHE_SEC = 300;
    /** Filter nach Beteiligten: Mensch = ein Angreifer, das Ziel oder ein Verteidiger ist ein Mensch. */
    public const WHO = ['all' => 'Alle', 'human' => 'Mit Menschen', 'npc' => 'Nur NPCs'];
    public const RACES = ['eternal', 'ishtar', 'ktharr', 'ztahara'];

    public static function get(Database $db, int $serverId, int $days, bool $fresh = false, string $who = 'all'): array
    {
        $file = ROOT . "/storage/cache/balance_{$serverId}_{$days}_{$who}.json";
        if (!$fresh && is_file($file) && filemtime($file) > time() - self::CACHE_SEC) {
            $data = json_decode((string)@file_get_contents($file), true);
            if (is_array($data)) return $data;
        }
        $data = self::compute($db, $serverId, $days, $who);
        $dir = dirname($file);
        if (is_dir($dir) || @mkdir($dir, 0775, true)) @file_put_contents($file, json_encode($data), LOCK_EX);
        return $data;
    }

    public static function compute(Database $db, int $serverId, int $days, string $who = 'all'): array
    {
        $since = $days > 0 ? date('Y-m-d H:i:s', time() - $days * 86400) : '1970-01-01 00:00:00';
        $npc = [];
        foreach ($db->fetchAll("SELECT id, is_npc FROM players") as $p) $npc[(int)$p['id']] = (int)$p['is_npc'] === 1;

        $race = array_fill_keys(self::RACES, [
            'att' => 0, 'att_win' => 0, 'def' => 0, 'def_hold' => 0,
            'lost' => 0, 'killed' => 0, 'att_hp' => 0.0, 'def_hp' => 0.0, 'stolen' => 0,
        ]);
        $matrix = [];   // [attRace][defRace] = [n, win]
        $pairs  = [];   // 'Mensch → NPC' => [n, win]
        $units  = ['att' => [], 'def' => [], 'tower' => []];   // [key] = [before, lost]
        $battles = 0; $first = $last = null;

        $add = function (array &$bucket, array $before, array $losses): void {
            foreach ($before as $k => $q) {
                $q = (int)$q;
                if ($q <= 0) continue;
                $bucket[$k][0] = ($bucket[$k][0] ?? 0) + $q;
                $bucket[$k][1] = ($bucket[$k][1] ?? 0) + min($q, (int)($losses[$k] ?? 0));
            }
        };

        $lastId = 0;
        while (true) {
            $rows = $db->fetchAll(
                "SELECT id, winner, defender_id, happened_at,
                        JSON_EXTRACT(result_json, '$.attackers')            AS att,
                        JSON_EXTRACT(result_json, '$.defender.race')        AS drace,
                        JSON_EXTRACT(result_json, '$.defender.groups')      AS dgroups,
                        JSON_EXTRACT(result_json, '$.defender.lost_points') AS dlost,
                        JSON_EXTRACT(result_json, '$.defender.hp_loss_rate') AS dhp,
                        JSON_EXTRACT(result_json, '$.defender.tower_before') AS tb,
                        JSON_EXTRACT(result_json, '$.defender.tower_losses') AS tl
                   FROM battle_reports WHERE id > ? AND happened_at >= ? ORDER BY id LIMIT 500", [$lastId, $since]);
            if (!$rows) break;
            foreach ($rows as $r) {
                $lastId = (int)$r['id'];
                $att    = json_decode((string)$r['att'], true) ?: [];
                $dRace  = (string)(json_decode((string)$r['drace'], true) ?? '');
                $groups = json_decode((string)$r['dgroups'], true) ?: [];
                $dLost  = array_sum(array_map('intval', (array)(json_decode((string)$r['dlost'], true) ?: [])));
                if (!$att || !isset($race[$dRace])) continue;
                if ($who !== 'all') {
                    $human = false;
                    foreach ([(int)$r['defender_id'], ...array_column($att, 'player_id'), ...array_column($groups, 'player_id')] as $id) {
                        if (($npc[(int)$id] ?? null) === false) { $human = true; break; }
                    }
                    if ($human !== ($who === 'human')) continue;
                }
                $battles++;
                if ($first === null || $r['happened_at'] < $first) $first = $r['happened_at'];
                if ($last === null || $r['happened_at'] > $last)   $last  = $r['happened_at'];
                $aWin  = $r['winner'] === 'attacker';
                $aLost = 0;

                foreach ($att as $a) {
                    $ar = (string)($a['race'] ?? '');
                    $aLost += (int)($a['lost_points'] ?? 0);
                    $add($units['att'], (array)($a['fleet_before'] ?? []), (array)($a['losses'] ?? []));
                    if (!isset($race[$ar])) continue;
                    $race[$ar]['att']++;
                    $race[$ar]['att_win'] += $aWin ? 1 : 0;
                    $race[$ar]['lost']    += (int)($a['lost_points'] ?? 0);
                    $race[$ar]['att_hp']  += (float)($a['loss_rate'] ?? 0);
                    $race[$ar]['stolen']  += (int)($a['collectors_stolen'] ?? 0);
                    $matrix[$ar][$dRace][0] = ($matrix[$ar][$dRace][0] ?? 0) + 1;
                    $matrix[$ar][$dRace][1] = ($matrix[$ar][$dRace][1] ?? 0) + ($aWin ? 1 : 0);
                    $pk = (($npc[(int)($a['player_id'] ?? 0)] ?? false) ? 'NPC' : 'Mensch') . ' → '
                        . (($npc[(int)$r['defender_id']] ?? false) ? 'NPC' : 'Mensch');
                    $pairs[$pk][0] = ($pairs[$pk][0] ?? 0) + 1;
                    $pairs[$pk][1] = ($pairs[$pk][1] ?? 0) + ($aWin ? 1 : 0);
                }
                // Vernichtete Punkte: was die Angreifer zerstört haben, zählt anteilig je Angreifer-Rasse
                $share = count($att) ? $dLost / count($att) : 0;
                foreach ($att as $a) if (isset($race[(string)($a['race'] ?? '')])) $race[(string)$a['race']]['killed'] += (int)round($share);

                $race[$dRace]['def']++;
                $race[$dRace]['def_hold'] += $r['winner'] === 'defender' ? 1 : 0;
                $race[$dRace]['lost']     += $dLost;
                $race[$dRace]['killed']   += $aLost;
                $race[$dRace]['def_hp']   += (float)(json_decode((string)$r['dhp'], true) ?? 0);
                foreach ($groups as $g) $add($units['def'], (array)($g['fleet_before'] ?? []), (array)($g['losses'] ?? []));
                $add($units['tower'], (array)(json_decode((string)$r['tb'], true) ?: []), (array)(json_decode((string)$r['tl'], true) ?: []));
            }
        }

        foreach ($race as &$x) {
            $x['att_rate'] = $x['att'] ? round($x['att_win'] / $x['att'] * 100, 1) : null;
            $x['def_rate'] = $x['def'] ? round($x['def_hold'] / $x['def'] * 100, 1) : null;
            $x['att_hp']   = $x['att'] ? round($x['att_hp'] / $x['att'], 1) : null;
            $x['def_hp']   = $x['def'] ? round($x['def_hp'] / $x['def'], 1) : null;
            $x['eff']      = $x['lost'] > 0 ? round($x['killed'] / $x['lost'], 2) : null;
        }
        unset($x);

        return [
            'computed_at' => date('Y-m-d H:i:s'),
            'days'        => $days,
            'battles'     => $battles,
            'first'       => $first,
            'last'        => $last,
            'races'       => $race,
            'matrix'      => $matrix,
            'pairs'       => $pairs,
            'units'       => $units,
            'fleets'      => self::fleetMix($db, $serverId),
            'players'     => $db->fetchAll(
                "SELECT race, SUM(is_npc = 0) AS humans, SUM(is_npc = 1) AS npcs,
                        ROUND(AVG(CASE WHEN is_npc = 0 THEN points END)) AS avg_points
                   FROM players GROUP BY race"),
        ];
    }

    /** Flottenpunktwert der Menschen je Rasse und Schiffsklasse (Stück × score der Rasse, Vorlage des Servers). */
    private static function fleetMix(Database $db, int $serverId): array
    {
        $score = [];
        try {
            $rows = UnitTemplates::overlay(Database::portal()->fetchAll(
                "SELECT `key`, stats, race_stats FROM techtree_items WHERE category = 'ships'"), $serverId);
            foreach ($rows as $t) {
                $st = is_array($t['stats']) ? $t['stats'] : (json_decode((string)$t['stats'], true) ?: []);
                $rs = is_array($t['race_stats']) ? $t['race_stats'] : (json_decode((string)$t['race_stats'], true) ?: []);
                foreach (self::RACES as $r) $score[$r][$t['key']] = (float)($rs[$r]['score'] ?? $st['score'] ?? 0);
            }
        } catch (\Throwable) {}

        $out = [];
        foreach ($db->fetchAll(
            "SELECT p.race, s.ship_type, SUM(s.quantity) AS n
               FROM ships s JOIN players p ON p.id = s.player_id
              WHERE p.is_npc = 0 AND s.quantity > 0
              GROUP BY p.race, s.ship_type") as $r) {
            $fp = (float)$r['n'] * ($score[$r['race']][$r['ship_type']] ?? 0);
            $out[$r['race']][$r['ship_type']] = ['n' => (int)$r['n'], 'fp' => $fp];
        }
        return $out;
    }

    /** Anzeigenamen: Schiffsklassen (neutral) + Türme. */
    public static function unitNames(): array
    {
        $out = ServerStats::shipNames();
        try {
            foreach (Database::portal()->fetchAll(
                "SELECT `key`, general_name FROM techtree_items WHERE category = 'defenses' ORDER BY sort_order, id") as $r) {
                $out[(string)$r['key']] = (string)$r['general_name'];
            }
        } catch (\Throwable) {}
        return $out;
    }
}
