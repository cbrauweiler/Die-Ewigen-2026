<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Hält die Flottenaufteilung (fleets.ships_json) passend zum Schiffsbestand (ships).
 *
 * ships = Gesamtzahl je Typ, fleets = Verteilung auf Heimatflotte (Slot 0) und Flotten 1–3
 * (inkl. unterwegs). Wird der Bestand von außen geändert (Admin), landet die Differenz in
 * der Heimatflotte; fehlen Schiffe, werden sie zuerst aus der Heimatflotte, dann aus Flotten
 * zu Hause und erst zuletzt aus Flotten unterwegs abgezogen.
 */
final class FleetSync
{
    /** Gleicht alle Schiffstypen eines Spielers ab. */
    public static function reconcile(Database $db, int $pid): void
    {
        $totals = array_map('intval', array_column(
            $db->fetchAll("SELECT ship_type, quantity FROM ships WHERE player_id = ?", [$pid]),
            'quantity', 'ship_type'
        ));

        $home = $db->fetchOne("SELECT id, ships_json FROM fleets WHERE player_id = ? AND slot_number = 0 ORDER BY id LIMIT 1", [$pid]);
        if (!$home) {
            $db->insert('fleets', ['player_id' => $pid, 'slot_number' => 0, 'ships_json' => '{}', 'status' => 'home', 'mission' => null]);
            $home = $db->fetchOne("SELECT id, ships_json FROM fleets WHERE player_id = ? AND slot_number = 0 ORDER BY id LIMIT 1", [$pid]);
        }
        $homeId = (int)$home['id'];

        // Alle Flotten: Heimat zuerst, dann zu Hause, dann unterwegs (Abzugsreihenfolge)
        $rows = $db->fetchAll(
            "SELECT id, slot_number, status, ships_json FROM fleets WHERE player_id = ?
             ORDER BY (id = ?) DESC, (status = 'home') DESC, slot_number, id",
            [$pid, $homeId]
        );
        $fleets = [];
        foreach ($rows as $r) $fleets[(int)$r['id']] = json_decode($r['ships_json'] ?: '{}', true) ?: [];

        $types = array_keys($totals);
        foreach ($fleets as $ships) foreach ($ships as $t => $_) $types[] = (string)$t;
        $changed = [];
        foreach (array_unique($types) as $t) {
            $want = $totals[$t] ?? 0;
            $have = 0;
            foreach ($fleets as $ships) $have += (int)($ships[$t] ?? 0);
            $diff = $want - $have;
            if ($diff > 0) {
                $fleets[$homeId][$t] = (int)($fleets[$homeId][$t] ?? 0) + $diff;
                $changed[$homeId] = true;
            } elseif ($diff < 0) {
                $missing = -$diff;
                foreach ($fleets as $fid => &$ships) {
                    if ($missing <= 0) break;
                    $take = min($missing, (int)($ships[$t] ?? 0));
                    if ($take <= 0) continue;
                    $ships[$t] -= $take;
                    $missing   -= $take;
                    $changed[$fid] = true;
                }
                unset($ships);
            }
        }
        foreach (array_keys($changed) as $fid) {
            $ships = array_filter($fleets[$fid], fn($q) => (int)$q > 0);
            $db->execute("UPDATE fleets SET ships_json = ? WHERE id = ?", [json_encode($ships ?: new \stdClass()), $fid]);
        }
    }
}
