<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Obergrenzen der Sektorstruktur (Admin → Server anlegen/bearbeiten). EINZIGE Stelle.
 * 200 Sektoren × 10 Systeme = höchstens 2.000 Spieler in den normalen Sektoren;
 * Sphärensektoren (Unendlichkeitssphäre) liegen in einem eigenen Nummernbereich dahinter.
 */
final class ServerLimits
{
    public const MAX_SECTORS            = 200;
    public const MAX_PLAYERS_PER_SECTOR = 10;
    public const MAX_SPHERE_SECTORS     = 200;
    public const MAX_SECTOR_NUMBER      = 9999;

    /**
     * Gesendete Config-Werte begrenzen. $current = bisherige Werte (für Felder, die nicht
     * mitgeschickt wurden). Rückgabe: bereinigte Werte + Hinweise für die Erfolgsmeldung.
     * @return array{0: array, 1: string[]}
     */
    public static function clamp(array $config, array $current = []): array
    {
        $notes = [];
        $fix = function (string $k, int $min, int $max, string $label) use (&$config, &$notes): void {
            if (!isset($config[$k])) return;
            $v = (int)$config[$k];
            $c = max($min, min($max, $v));
            if ($c !== $v) $notes[] = "{$label} auf {$c} begrenzt.";
            $config[$k] = (string)$c;
        };
        $fix('sector_count', 1, self::MAX_SECTORS, 'Anzahl Spielsektoren');
        $fix('systems_per_sector', 1, self::MAX_PLAYERS_PER_SECTOR, 'Systeme pro Sektor');
        $fix('sphere_players_per_sector', 1, self::MAX_PLAYERS_PER_SECTOR, 'Systeme pro Sphärensektor');
        $fix('sphere_sector_max', 0, self::MAX_SPHERE_SECTORS, 'Anzahl Sphärensektoren');

        // Sphärenbereich muss hinter den normalen Sektoren liegen
        $get = fn(string $k, int $def) => (int)($config[$k] ?? $current[$k] ?? $def);   // nach dem Begrenzen
        if (isset($config['sphere_sector_start']) || isset($config['sector_count'])) {
            $minStart = $get('sector_count', 25) + 2;
            $maxStart = self::MAX_SECTOR_NUMBER - max(1, $get('sphere_sector_max', 50)) + 1;
            $start    = $get('sphere_sector_start', 250);
            $c = max($minStart, min($maxStart, $start));
            if ($c !== $start) $notes[] = "Erster Sphärensektor auf {$c} gesetzt (muss hinter den Spielsektoren liegen).";
            $config['sphere_sector_start'] = (string)$c;
        }
        return [$config, $notes];
    }
}
