<?php
declare(strict_types=1);

namespace DieEwigen\Core;

use DieEwigen\Models\Techtree;

/**
 * SectorStatus – Daten für den Sektorstatus im Aufbau des Originals (de_2.0 secstatus.php).
 *
 *  1. Angreifer – Verteidiger: alle entdeckten Flotten auf Systeme des eigenen Sektors,
 *     sortiert nach Zielsystem, Ankunft, Herkunft (Sektor, System) und je Zielsystem
 *     gruppiert: Kopf (Ziel + Aktionen fürs Ziel), Flottenzeilen (Aktionen für die
 *     Herkunft) und „Verlauf je Kampftick“ (INC/DEF, Flottenpunkte, Namenslisten).
 *     Verteidiger zählen wie im Original ab Ankunft für ihre ganze Verteidigungszeit.
 *  2. Sektorflotten im Anflug (feindliche Sektorflotten).
 *  3. Flotten des Sektors: alle Flotten der Sektormitglieder unterwegs, sortiert nach
 *     Herkunftssystem, Auftrag (Angriff, Verteidigung, Rückflug, Mission) und Zeit;
 *     Spalten Ziel | Herkunft wie im Original, dazu die eigenen Sektorflotten.
 *
 * Getarnte Schiffe (Techtree race_stats.cloak, Original: Z-Zerstörer) angreifender Flotten
 * sind unsichtbar – in Schiffszahl, Flottenpunkten und Verlauf (Techtree::visibleShips).
 *
 * Abweichung vom Original: Herkunft/Ziel zeigen zusätzlich den Spielernamen.
 */
final class SectorStatus
{
    /** Reihenfolge der Aufträge in der Sektorflotten-Liste (Original: aktion 1–4). */
    private const ORDER = ['attack' => 1, 'defend' => 2, 'defending' => 2, 'return' => 3, 'mission' => 4];

    /** @var array<string, Techtree> */
    private array $tt = [];

    public function __construct(private Database $db, private int $sectorId) {}

    /** Flottenpunkte (Techtree-Punktewert × Anzahl, Rasse des Besitzers). */
    public function fleetPoints(string $race, array $ships): int
    {
        if ($race === '' || !$ships) return 0;
        $this->tt[$race] ??= new Techtree($race);
        return Intel::unitPoints($this->tt[$race], 'ships', $ships);
    }

    /**
     * Auftrag einer Flotte als [kind, Zeit in KT, bleibt]:
     * attack | defend (im Anflug, bleibt X KT) | defending (vor Ort, Zeit = Rest) | return | mission
     */
    public static function order(array $f): array
    {
        $status = (string)$f['status'];
        if ($status === 'defending') return ['defending', (int)($f['defend_ticks_remaining'] ?? 0), 0];
        if ($status === 'mission')   return ['mission', (int)($f['arrives_in_ticks'] ?? 0), 0];
        if ($status === 'returning' || $f['mission'] === 'return') return ['return', (int)($f['arrives_in_ticks'] ?? 0), 0];
        if ($f['mission'] === 'defend') return ['defend', (int)($f['arrives_in_ticks'] ?? 0), (int)($f['defend_ticks'] ?? 0)];
        return ['attack', (int)($f['arrives_in_ticks'] ?? 0), 0];
    }

    private static function shipsOf(?string $json): array
    {
        return array_filter(array_map('intval', json_decode($json ?? '{}', true) ?: []), fn($q) => $q > 0);
    }

    // -------------------------------------------------------------------------
    // 1. Angreifer – Verteidiger
    // -------------------------------------------------------------------------

    public function incomingSystems(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT f.*,
                    p.player_name AS origin_name, p.race AS origin_race,
                    sec_o.number AS origin_sector, sys_o.system_number AS origin_system,
                    am.alliance_id, a.tag AS alliance_tag,
                    tp.player_name AS target_name,
                    tam.alliance_id AS target_alliance_id, ta.tag AS target_alliance_tag,
                    sec_t.number AS target_sector, sys_t.system_number AS target_system
             FROM fleets f
             JOIN players p ON p.id = f.player_id
             JOIN systems sys_o ON sys_o.player_id = p.id
             JOIN sectors sec_o ON sec_o.id = sys_o.sector_id
             JOIN players tp ON tp.id = f.target_player_id
             JOIN systems sys_t ON sys_t.player_id = tp.id
             JOIN sectors sec_t ON sec_t.id = sys_t.sector_id
             LEFT JOIN alliance_members am ON am.player_id = p.id
             LEFT JOIN alliances a ON a.id = am.alliance_id
             LEFT JOIN alliance_members tam ON tam.player_id = tp.id
             LEFT JOIN alliances ta ON ta.id = tam.alliance_id
             WHERE tp.sector_id = ? AND f.status IN ('outbound','defending')
               AND f.mission IN ('attack','defend') AND f.detected = 1",
            [$this->sectorId]
        );

        foreach ($rows as &$r) {
            [$r['kind'], $r['time'], $r['stays']] = self::order($r);
            // Wie im Original: getarnte Schiffe (Tarnvorrichtung, z.B. Z-Zerstörer) eines
            // Angreifers zählen weder bei den Schiffen noch bei den Flottenpunkten
            $r['ships'] = array_filter(
                Techtree::visibleShips((string)$r['origin_race'], self::shipsOf($r['ships_json']), $r['kind'] === 'attack'),
                fn($q) => $q > 0);
            $r['ship_count'] = array_sum($r['ships']);
            $r['fp'] = $this->fleetPoints((string)$r['origin_race'], $r['ships']);
            // Ankunft (ETA) für den Verlauf: vor Ort = 0, bleibt Restzeit
            $r['eta']  = $r['kind'] === 'defending' ? 0 : $r['time'];
            $r['stay'] = $r['kind'] === 'defending' ? $r['time'] : $r['stays'];
        }
        unset($r);

        // Original: ORDER BY zielsys, zeit, hsec, hsys
        usort($rows, fn($a, $b) =>
            [(int)$a['target_system'], $a['eta'], (int)$a['origin_sector'], (int)$a['origin_system']]
            <=> [(int)$b['target_system'], $b['eta'], (int)$b['origin_sector'], (int)$b['origin_system']]);

        $systems = [];
        foreach ($rows as $r) {
            $tid = (int)$r['target_player_id'];
            $systems[$tid] ??= [
                'target_id'          => $tid,
                'coord'              => $r['target_sector'] . ':' . $r['target_system'],
                'name'               => $r['target_name'],
                'alliance_tag'       => $r['target_alliance_tag'],
                'fleets'             => [],
                'ticks'              => [],
            ];
            $systems[$tid]['fleets'][] = $r;
        }
        foreach ($systems as &$s) $s['ticks'] = self::tickRows($s['fleets']);
        unset($s);
        return array_values($systems);
    }

    /**
     * Verlauf je Kampftick wie im Original: INC = ankommende Angreifer-Schiffe,
     * DEF = anwesende Verteidiger (ab Ankunft für die ganze Verteidigungszeit),
     * Flottenpunkte beider Seiten und Herkunftslisten (nur bei Ankunft).
     */
    private static function tickRows(array $fleets): array
    {
        $t = [];
        $add = function (int $j) use (&$t) {
            $t[$j] ??= ['eta' => $j, 'inc' => 0, 'def' => 0, 'fp_att' => 0, 'fp_def' => 0, 'attackers' => [], 'defenders' => []];
        };
        foreach ($fleets as $f) {
            $label = $f['origin_sector'] . ':' . $f['origin_system'] . ' ' . $f['origin_name'];
            if ($f['kind'] === 'attack') {
                $add($f['eta']);
                $t[$f['eta']]['inc']    += $f['ship_count'];
                $t[$f['eta']]['fp_att'] += $f['fp'];
                if (!in_array($label, $t[$f['eta']]['attackers'], true)) $t[$f['eta']]['attackers'][] = $label;
            } else {
                for ($j = 0; $j <= $f['stay']; $j++) {
                    $add($f['eta'] + $j);
                    $t[$f['eta'] + $j]['def']    += $f['ship_count'];
                    $t[$f['eta'] + $j]['fp_def'] += $f['fp'];
                }
                if (!in_array($label, $t[$f['eta']]['defenders'], true)) $t[$f['eta']]['defenders'][] = $label;
            }
        }
        ksort($t);
        return array_values($t);
    }

    // -------------------------------------------------------------------------
    // 2. Sektorflotten im Anflug
    // -------------------------------------------------------------------------

    public function incomingSectorFleets(): array
    {
        try {
            return $this->db->fetchAll(
                "SELECT sf.*, os.number AS origin_number, os.sector_name AS origin_name
                 FROM sector_fleets sf JOIN sectors os ON os.id = sf.origin_sector_id
                 WHERE sf.target_sector_id = ? AND sf.status = 'outbound'
                 ORDER BY sf.ticks_remaining, os.number",
                [$this->sectorId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    // -------------------------------------------------------------------------
    // 3. Flotten des Sektors
    // -------------------------------------------------------------------------

    public function sectorFleets(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT f.*,
                    p.player_name AS origin_name, p.race AS origin_race,
                    sec_o.number AS origin_sector, sys_o.system_number AS origin_system,
                    tp.player_name AS target_name, tp.race AS target_race,
                    sec_t.number AS target_sector, sys_t.system_number AS target_system,
                    tam.alliance_id AS target_alliance_id, ta.tag AS target_alliance_tag
             FROM fleets f
             JOIN players p ON p.id = f.player_id
             JOIN systems sys_o ON sys_o.player_id = p.id
             JOIN sectors sec_o ON sec_o.id = sys_o.sector_id
             LEFT JOIN players tp ON tp.id = f.target_player_id
             LEFT JOIN systems sys_t ON sys_t.player_id = tp.id
             LEFT JOIN sectors sec_t ON sec_t.id = sys_t.sector_id
             LEFT JOIN alliance_members tam ON tam.player_id = tp.id
             LEFT JOIN alliances ta ON ta.id = tam.alliance_id
             WHERE p.sector_id = ? AND f.status IN ('outbound','defending','returning','mission')",
            [$this->sectorId]
        );
        foreach ($rows as &$r) {
            [$r['kind'], $r['time'], $r['stays']] = self::order($r);
            // Wie im Original: getarnte Schiffe (Tarnvorrichtung, z.B. Z-Zerstörer) eines
            // Angreifers zählen weder bei den Schiffen noch bei den Flottenpunkten
            $r['ships'] = array_filter(
                Techtree::visibleShips((string)$r['origin_race'], self::shipsOf($r['ships_json']), $r['kind'] === 'attack'),
                fn($q) => $q > 0);
            $r['ship_count'] = array_sum($r['ships']);
            $r['fp'] = $this->fleetPoints((string)$r['origin_race'], $r['ships']);
        }
        unset($r);
        // Original: ORDER BY hsys, aktion, zeit
        usort($rows, fn($a, $b) =>
            [(int)$a['origin_system'], self::ORDER[$a['kind']] ?? 9, $a['time'], (int)$a['slot_number']]
            <=> [(int)$b['origin_system'], self::ORDER[$b['kind']] ?? 9, $b['time'], (int)$b['slot_number']]);
        return $rows;
    }

    public function ownSectorFleets(): array
    {
        try {
            return $this->db->fetchAll(
                "SELECT sf.*, ts.number AS target_number, ts.sector_name AS target_name
                 FROM sector_fleets sf JOIN sectors ts ON ts.id = sf.target_sector_id
                 WHERE sf.origin_sector_id = ?
                 ORDER BY (sf.status = 'returning'), sf.ticks_remaining",
                [$this->sectorId]
            );
        } catch (\Throwable) {
            return [];
        }
    }
}
