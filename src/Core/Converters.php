<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Energieverteilung der Materiewandler (Tabelle `converters`, eine Zeile je
 * Ressource) – EINZIGE Stelle für die Regeln:
 *
 *  - Ohne Wandler: Standard 100 % Multiplex, 0 % D/I/E. So produziert der erste
 *    Wandler (immer der M-Wandler) sofort mit voller Energie.
 *  - Genau ein Wandler gebaut: er bekommt fest 100 % (in der UI gesperrt).
 *  - Ab zwei Wandlern: frei verteilbar auf die gebauten; nicht gebaute stehen
 *    fest auf 0 %. Summe der gebauten = 100 %.
 *  - Doppelte Zeilen je Ressource (Altlast) werden zusammengeführt.
 *
 * normalize() wird vom WT (Wandler fertig + Produktion), von der
 * Ressourcenseite und beim Speichern aufgerufen und heilt damit alte Daten.
 */
final class Converters
{
    public const RESOURCES = ['multiplex', 'dyharra', 'iradium', 'eternium'];

    /** Ressource => [Standard-Wandler, Hochleistungswandler] */
    public const BUILDINGS = [
        'multiplex' => ['umwandler_m', 'hochleistungsumwandler_m'],
        'dyharra'   => ['umwandler_d', 'hochleistungsumwandler_d'],
        'iradium'   => ['umwandler_i', 'hochleistungsumwandler_i'],
        'eternium'  => ['umwandler_e', 'hochleistungsumwandler_e'],
    ];

    /**
     * Wandler-Status je Ressource: 'none' | 'standard' | 'advanced'.
     * @param array $buildings building_type => beliebig (Set)
     */
    public static function status(array $buildings): array
    {
        $out = [];
        foreach (self::BUILDINGS as $res => [$std, $adv]) {
            $out[$res] = isset($buildings[$adv]) ? 'advanced' : (isset($buildings[$std]) ? 'standard' : 'none');
        }
        return $out;
    }

    /** Ressourcen mit gebautem Wandler, in fester Reihenfolge M, D, I, E. */
    public static function built(array $buildings): array
    {
        return array_keys(array_filter(self::status($buildings), fn($s) => $s !== 'none'));
    }

    /**
     * Wendet die Regeln auf gewünschte Anteile an (0..1 je Ressource).
     * @return array<string,float> Ressource => Anteil, Summe 1.0
     */
    public static function apply(array $shares, array $buildings): array
    {
        $built = self::built($buildings);
        $out   = array_fill_keys(self::RESOURCES, 0.0);

        if (count($built) === 0) { $out['multiplex'] = 1.0; return $out; }
        if (count($built) === 1) { $out[$built[0]]   = 1.0; return $out; }

        foreach ($built as $r) $out[$r] = max(0.0, min(1.0, (float)($shares[$r] ?? 0)));
        $sum = array_sum($out);
        if ($sum <= 0) {
            $out[$built[0]] = 1.0;                 // nichts verteilt → alles auf den ersten
        } elseif (abs($sum - 1.0) > 0.0001) {
            foreach ($out as $r => $v) $out[$r] = round($v / $sum, 4);   // auf 100 % skalieren
            $out[$built[0]] = round($out[$built[0]] + (1.0 - array_sum($out)), 4);
        }
        return $out;
    }

    /**
     * Liest die gespeicherten Anteile, wendet die Regeln an und schreibt sie nur
     * zurück, wenn sich etwas ändert (oder doppelte/fehlende Zeilen da sind).
     * @param array|null $buildings Set building_type => …; null = aus der DB laden
     * @return array<string,float> gültige Anteile
     */
    public static function normalize(Database $db, int $playerId, ?array $buildings = null, ?array $rows = null): array
    {
        $buildings ??= self::loadBuildings($db, $playerId);

        // $rows: vorgeladene converters-Zeilen (WT lädt sie für alle Spieler auf einmal)
        $rows ??= $db->fetchAll("SELECT active_resource, energy_share, type FROM converters WHERE player_id = ?", [$playerId]);
        $stored = [];
        $clean  = count($rows) === count(self::RESOURCES);
        foreach ($rows as $r) {
            $res = $r['active_resource'];
            if (!in_array($res, self::RESOURCES, true) || isset($stored[$res])) $clean = false;
            // Duplikate: der höchste Anteil gewinnt (die 0-%-Zeilen waren der Fehler)
            $stored[$res] = max($stored[$res] ?? 0.0, (float)$r['energy_share']);
        }

        $shares = self::apply($stored, $buildings);
        $status = self::status($buildings);
        if ($clean) {
            foreach ($rows as $r) {
                $res = $r['active_resource'];
                $type = $status[$res] === 'advanced' ? 'advanced' : 'standard';
                if (abs((float)$r['energy_share'] - $shares[$res]) > 0.00005 || $r['type'] !== $type) { $clean = false; break; }
            }
        }
        if (!$clean) self::write($db, $playerId, $shares, $status);
        return $shares;
    }

    /** Speichert gewünschte Anteile (nach den Regeln). */
    public static function save(Database $db, int $playerId, array $shares, ?array $buildings = null): array
    {
        $buildings ??= self::loadBuildings($db, $playerId);
        $valid = self::apply($shares, $buildings);
        self::write($db, $playerId, $valid, self::status($buildings));
        return $valid;
    }

    private static function write(Database $db, int $playerId, array $shares, array $status): void
    {
        $db->execute("DELETE FROM converters WHERE player_id = ?", [$playerId]);
        foreach (self::RESOURCES as $res) {
            $db->insert('converters', [
                'player_id'       => $playerId,
                'type'            => $status[$res] === 'advanced' ? 'advanced' : 'standard',
                'active_resource' => $res,
                'energy_share'    => round($shares[$res] ?? 0.0, 4),
            ]);
        }
    }

    private static function loadBuildings(Database $db, int $playerId): array
    {
        return array_flip(array_column(
            $db->fetchAll("SELECT building_type FROM buildings WHERE player_id = ?", [$playerId]), 'building_type'
        ));
    }
}
