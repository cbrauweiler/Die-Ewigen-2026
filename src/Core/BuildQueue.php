<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Anzeige-Hilfe für Bauwarteschlangen (Spieler- und Sektor-Queue).
 *
 * Sortiert nach verbleibenden WT (kürzeste zuerst) und fasst Aufträge mit
 * gleicher Art, gleichem Objekt und gleicher Rest-WT zu einer Zeile zusammen
 * (Mengen werden addiert). Nur für die Darstellung – die Datenbank bleibt
 * unverändert, einzelne Auftrags-IDs gehen dabei verloren.
 */
final class BuildQueue
{
    /**
     * @param array<int, array<string, mixed>> $rows Zeilen aus build_queue bzw. sector_build_queue
     * @return array<int, array<string, mixed>>
     */
    public static function grouped(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $key = ($row['type'] ?? '') . '|' . ($row['item_type'] ?? $row['item_key'] ?? '') . '|' . (int)($row['ticks_remaining'] ?? 0);
            if (!isset($groups[$key])) {
                $groups[$key] = $row;
                $groups[$key]['quantity'] = (int)($row['quantity'] ?? 1);
                continue;
            }
            $groups[$key]['quantity']   += (int)($row['quantity'] ?? 1);
            $groups[$key]['ticks_total'] = max((int)$groups[$key]['ticks_total'], (int)($row['ticks_total'] ?? 0));
        }
        $groups = array_values($groups);
        // usort ist seit PHP 8 stabil: bei gleicher Rest-WT bleibt die Auftragsreihenfolge
        usort($groups, fn($a, $b) => (int)$a['ticks_remaining'] <=> (int)$b['ticks_remaining']);
        return $groups;
    }
}
