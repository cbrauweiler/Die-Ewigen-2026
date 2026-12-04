<?php

namespace DieEwigen\Core;

/**
 * Kollektor-Baukosten nach dem Original (de_2.0 resource.php):
 *
 *   Multiplex = floor(1000 + floor(n² / 20 · 150))
 *   Dyharra   = floor( 100 + floor(n² / 20 ·  20))
 *
 * n = vorhandene Kollektoren + Kollektoren im Bau. Beim Mehrfachbau steigt n
 * mit jedem Kollektor um 1. Alle Parameter sind pro Server einstellbar
 * (collector_base_cost_m/d, collector_cost_factor_m/d, collector_cost_divisor).
 */
final class CollectorCost
{
    /** Parameter aus der Server-Config (mit Original-Defaults). */
    public static function params(array $cfg): array
    {
        return [
            'base_m'  => (float)($cfg['collector_base_cost_m']   ?? 1000),
            'base_d'  => (float)($cfg['collector_base_cost_d']   ?? 100),
            'fac_m'   => (float)($cfg['collector_cost_factor_m'] ?? 150),
            'fac_d'   => (float)($cfg['collector_cost_factor_d'] ?? 20),
            'divisor' => max(1.0, (float)($cfg['collector_cost_divisor'] ?? 20)),
        ];
    }

    /** Kosten des Kollektors, wenn bereits $n Kollektoren existieren/im Bau sind. */
    public static function single(int $n, array $cfg): array
    {
        $p  = self::params($cfg);
        $sq = $n * $n / $p['divisor'];
        return [
            'multiplex' => (int)floor($p['base_m'] + floor($sq * $p['fac_m'])),
            'dyharra'   => (int)floor($p['base_d'] + floor($sq * $p['fac_d'])),
        ];
    }

    /**
     * Wie viele von $requested Kollektoren sind ab Bestand $n mit den Rohstoffen
     * bezahlbar? Liefert ['count' => int, 'multiplex' => Summe, 'dyharra' => Summe].
     */
    public static function affordable(int $n, int $requested, float $resM, float $resD, array $cfg): array
    {
        $count = 0; $sumM = 0; $sumD = 0;
        for ($i = 0; $i < $requested; $i++) {
            $c = self::single($n + $i, $cfg);
            if ($sumM + $c['multiplex'] > $resM || $sumD + $c['dyharra'] > $resD) break;
            $sumM += $c['multiplex'];
            $sumD += $c['dyharra'];
            $count++;
        }
        return ['count' => $count, 'multiplex' => $sumM, 'dyharra' => $sumD];
    }
}
