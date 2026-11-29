<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Database;
use DieEwigen\Core\CombatEngine;

class CombatSimulatorController
{
    /**
     * GET /admin/combat-simulator
     * Zeigt den Kampfsimulator mit Schiffs- und Turmdaten aus dem Techtree.
     */
    public function index(array $params): void
    {
        $portalDb = Database::portal();

        // Schiffsklassen aus Techtree laden
        $shipRows = $portalDb->fetchAll(
            "SELECT `key`, general_name, stats, active
             FROM techtree_items
             WHERE category = 'ships' AND active = 1
             ORDER BY sort_order ASC"
        );

        // Verteidigungs-/Turmklassen
        $towerRows = $portalDb->fetchAll(
            "SELECT `key`, general_name, stats, active
             FROM techtree_items
             WHERE category = 'defense' AND active = 1
             ORDER BY sort_order ASC"
        );

        $shipDefs  = self::buildUnitDefs($shipRows);
        $towerDefs = self::buildUnitDefs($towerRows);

        // Schiffs-Klassen-Labels
        $classLabels = [
            'jaeger'            => 'Kleinkampfschiff',
            'jagdboot'          => 'Kleinkampfschiff',
            'zerstoerer'        => 'Mittleres Kampfschiff',
            'kreuzer'           => 'Großkampfschiff',
            'schlachtschiff'    => 'Großkampfschiff',
            'bomber'            => 'Kleinkampfschiff',
            'transmitterschiff' => 'Speziell',
            'traeger'           => 'Großkampfschiff',
        ];

        foreach ($shipDefs as $key => &$def) {
            $def['class'] = $classLabels[$key] ?? '';
        }

        require __DIR__ . '/../Views/admin/combat-simulator.php';
    }

    // ─── Hilfsfunktionen ───────────────────────────────────────────

    private static function buildUnitDefs(array $rows): array
    {
        $defs = [];
        foreach ($rows as $row) {
            $stats = json_decode($row['stats'] ?? '{}', true) ?? [];
            $defs[$row['key']] = [
                'name'    => $row['general_name'],
                'attack'  => (int)($stats['attack'] ?? 0),
                'defense' => (int)($stats['defense'] ?? 0),
                'speed'   => (int)($stats['speed'] ?? 0),
                'costs'   => [
                    'm' => (int)($stats['cost_m'] ?? $stats['costs']['m'] ?? 0),
                    'd' => (int)($stats['cost_d'] ?? $stats['costs']['d'] ?? 0),
                    'i' => (int)($stats['cost_i'] ?? $stats['costs']['i'] ?? 0),
                    'e' => (int)($stats['cost_e'] ?? $stats['costs']['e'] ?? 0),
                    't' => (int)($stats['cost_t'] ?? $stats['costs']['t'] ?? 0),
                ],
            ];
        }
        return $defs;
    }

    /**
     * Fallback-Schiffsdaten falls Techtree leer ist (für die View).
     */
    public static function defaultShipDefs(): array
    {
        return [
            'jaeger'            => ['name'=>'Jäger',            'attack'=>10,  'defense'=>8,   'class'=>'Kleinkampfschiff',   'costs'=>['m'=>100,'d'=>50,'i'=>0,'e'=>20,'t'=>0]],
            'jagdboot'          => ['name'=>'Jagdboot',         'attack'=>18,  'defense'=>14,  'class'=>'Kleinkampfschiff',   'costs'=>['m'=>200,'d'=>100,'i'=>0,'e'=>40,'t'=>0]],
            'zerstoerer'        => ['name'=>'Zerstörer',        'attack'=>45,  'defense'=>35,  'class'=>'Mittleres Kampfschiff','costs'=>['m'=>500,'d'=>200,'i'=>50,'e'=>100,'t'=>0]],
            'kreuzer'           => ['name'=>'Kreuzer',          'attack'=>120, 'defense'=>90,  'class'=>'Großkampfschiff',    'costs'=>['m'=>1200,'d'=>600,'i'=>150,'e'=>250,'t'=>0]],
            'schlachtschiff'    => ['name'=>'Schlachtschiff',   'attack'=>350, 'defense'=>280, 'class'=>'Großkampfschiff',    'costs'=>['m'=>3500,'d'=>1500,'i'=>500,'e'=>700,'t'=>0]],
            'bomber'            => ['name'=>'Bomber',           'attack'=>80,  'defense'=>30,  'class'=>'Kleinkampfschiff',   'costs'=>['m'=>600,'d'=>300,'i'=>100,'e'=>150,'t'=>0]],
            'transmitterschiff' => ['name'=>'Transmitterschiff','attack'=>0,   'defense'=>20,  'class'=>'Speziell',           'costs'=>['m'=>800,'d'=>400,'i'=>200,'e'=>0,'t'=>100]],
            'traeger'           => ['name'=>'Träger',           'attack'=>200, 'defense'=>400, 'class'=>'Großkampfschiff',    'costs'=>['m'=>4000,'d'=>2000,'i'=>800,'e'=>500,'t'=>0]],
        ];
    }

    public static function defaultTowerDefs(): array
    {
        return [
            'orbitaljager_basis'              => ['name'=>'Orbitaljäger-Basis',             'attack'=>60,   'defense'=>80,  'class'=>'Leichte Verteidigung', 'costs'=>['m'=>500,'d'=>200,'i'=>100,'e'=>150,'t'=>0]],
            'flugkoerper_plattform'           => ['name'=>'Flugkörper-Plattform',           'attack'=>150,  'defense'=>120, 'class'=>'Mittlere Verteidigung', 'costs'=>['m'=>1200,'d'=>500,'i'=>200,'e'=>300,'t'=>0]],
            'energiegeschoss_plattform'       => ['name'=>'Energiegeschoss-Plattform',      'attack'=>300,  'defense'=>200, 'class'=>'Schwere Verteidigung',  'costs'=>['m'=>2500,'d'=>1000,'i'=>500,'e'=>600,'t'=>0]],
            'materiegeschoss_plattform'       => ['name'=>'Materiegeschoss-Plattform',      'attack'=>500,  'defense'=>350, 'class'=>'Schwere Verteidigung',  'costs'=>['m'=>4000,'d'=>1800,'i'=>800,'e'=>900,'t'=>50]],
            'hochenergiegeschoss_plattform'   => ['name'=>'Hochenergiegeschoss-Plattform',  'attack'=>900,  'defense'=>600, 'class'=>'Extreme Verteidigung',  'costs'=>['m'=>8000,'d'=>3500,'i'=>1500,'e'=>2000,'t'=>100]],
        ];
    }
}
