<?php
/**
 * DIE EWIGEN – Techtree
 *
 * Basiskosten gelten für Level 1. Jedes weitere Level kostet:
 *   cost * cost_factor^(level-1)
 *
 * requires: Array von Voraussetzungen
 *   ['type' => 'building'|'research', 'key' => '...', 'level' => N]
 *
 * Gebäude-Effekte (pro Level):
 *   energy_bonus     → +X% Energieerzeugung der Kollektoren
 *   build_speed      → -X% Bauzeit
 *   research_speed   → -X% Forschungszeit
 *   storage_bonus    → +X% Lagerkapazität
 *   shipyard_level   → Schaltet Schiffstypen frei
 *   intel_bonus      → +X% Geheimdienst-Effektivität
 *
 * Forschungs-Effekte (pro Level):
 *   attack_bonus     → +X% Angriffsstärke
 *   defense_bonus    → +X% Verteidigungsstärke
 *   armor_bonus      → +X% Schiffs-HP
 *   drive_bonus      → +X% Flottengeschwindigkeit
 *   espionage_bonus  → +X% Spionage-Erfolg
 *   hangar_bonus     → +X Jäger pro Träger
 *   energy_ratio     → -X% Energieverbrauch Wandler
 *   build_bonus      → -X% Bauzeit
 */

return [

    // =========================================================================
    // GEBÄUDE
    // =========================================================================
    'buildings' => [

        // ── Produktion ────────────────────────────────────────────────────────

        'collector' => [
            'category'    => 'production',
            'max_level'   => null,       // unbegrenzt (Kosten steigen exponentiell)
            'base_cost'   => ['multiplex' => 300, 'dyharra' => 300],
            'cost_factor' => 1.6,        // Kosten × 1.6 pro vorhandenem Kollektor
            'build_ticks' => 4,          // Standard (überschreibbar per server_config)
            'effect'      => ['energy_per_wt' => 10],
            'requires'    => [],
            'description' => 'Produziert Energie pro Wirtschaftstick. Kosten steigen exponentiell.',
        ],

        'converter' => [
            'category'    => 'production',
            'max_level'   => 1,
            'base_cost'   => ['multiplex' => 2000, 'dyharra' => 1000, 'iradium' => 500],
            'cost_factor' => 1.0,
            'build_ticks' => 8,
            'effect'      => ['unlocks' => 'standard_conversion'],
            'requires'    => [],
            'description' => 'Ermöglicht die Umwandlung von Energie in Ressourcen (Standard-Verhältnis).',
        ],

        'converter_adv' => [
            'category'    => 'production',
            'max_level'   => 1,
            'base_cost'   => ['multiplex' => 8000, 'dyharra' => 4000, 'iradium' => 2000, 'eternium' => 500],
            'cost_factor' => 1.0,
            'build_ticks' => 16,
            'effect'      => ['unlocks' => 'advanced_conversion'],
            'requires'    => [
                ['type' => 'building',  'key' => 'converter',     'level' => 1],
                ['type' => 'research',  'key' => 'construction',  'level' => 3],
            ],
            'description' => 'Verbessert die Wandler-Verhältnisse auf den erweiterten Standard.',
        ],

        // ── Infrastruktur ─────────────────────────────────────────────────────

        'power_plant' => [
            'category'    => 'infrastructure',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 500, 'dyharra' => 250],
            'cost_factor' => 1.5,
            'build_ticks' => 2,
            'effect'      => ['energy_bonus' => 5],  // +5% Energie pro Level
            'requires'    => [],
            'description' => 'Steigert die Energieproduktion der Kollektoren um 5% pro Level.',
        ],

        'storage' => [
            'category'    => 'infrastructure',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 400, 'dyharra' => 200],
            'cost_factor' => 1.4,
            'build_ticks' => 2,
            'effect'      => ['storage_bonus' => 20], // +20% Lager pro Level
            'requires'    => [],
            'description' => 'Erhöht die maximale Lagerkapazität aller Ressourcen um 20% pro Level.',
        ],

        // ── Forschung ─────────────────────────────────────────────────────────

        'lab' => [
            'category'    => 'research',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 800, 'dyharra' => 400, 'iradium' => 200],
            'cost_factor' => 1.6,
            'build_ticks' => 4,
            'effect'      => ['research_speed' => 5], // -5% Forschungszeit pro Level
            'requires'    => [],
            'description' => 'Ermöglicht Forschungen und reduziert Forschungszeiten um 5% pro Level.',
        ],

        // ── Militär ───────────────────────────────────────────────────────────

        'shipyard' => [
            'category'    => 'military',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 1000, 'dyharra' => 500, 'iradium' => 300],
            'cost_factor' => 1.5,
            'build_ticks' => 6,
            'effect'      => ['build_speed' => 3, 'shipyard_level' => 1],
            'requires'    => [
                ['type' => 'research', 'key' => 'construction', 'level' => 1],
            ],
            'description' => 'Schaltet Schiffstypen frei und reduziert Produktionszeiten um 3% pro Level.',
        ],

        'defense_hub' => [
            'category'    => 'military',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 600, 'dyharra' => 800, 'iradium' => 200],
            'cost_factor' => 1.5,
            'build_ticks' => 4,
            'effect'      => ['defense_bonus' => 2], // +2% Verteidigung pro Level
            'requires'    => [
                ['type' => 'building', 'key' => 'shipyard', 'level' => 2],
            ],
            'description' => 'Ermöglicht den Bau von Verteidigungsanlagen. +2% Verteidigung pro Level.',
        ],

        // ── Geheimdienst ──────────────────────────────────────────────────────

        'intel_center' => [
            'category'    => 'intel',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 700, 'iradium' => 400, 'eternium' => 100],
            'cost_factor' => 1.6,
            'build_ticks' => 5,
            'effect'      => ['intel_bonus' => 5], // +5% Geheimdienst pro Level
            'requires'    => [
                ['type' => 'building',  'key' => 'lab',       'level' => 3],
                ['type' => 'research',  'key' => 'espionage', 'level' => 1],
            ],
            'description' => 'Ermöglicht Geheimdienstmissionen. +5% Effektivität pro Level.',
        ],

    ],

    // =========================================================================
    // FORSCHUNGEN
    // =========================================================================
    'research' => [

        // ── Militär ───────────────────────────────────────────────────────────

        'weapons' => [
            'category'    => 'military',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 500, 'iradium' => 300],
            'cost_factor' => 1.6,
            'research_ticks' => 3,
            'effect'      => ['attack_bonus' => 3], // +3% Angriff pro Level
            'requires'    => [
                ['type' => 'building', 'key' => 'lab', 'level' => 1],
            ],
            'description' => 'Steigert die Angriffsstärke aller Schiffe um 3% pro Level.',
        ],

        'shields' => [
            'category'    => 'military',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 400, 'dyharra' => 300],
            'cost_factor' => 1.6,
            'research_ticks' => 3,
            'effect'      => ['defense_bonus' => 3],
            'requires'    => [
                ['type' => 'building', 'key' => 'lab', 'level' => 1],
            ],
            'description' => 'Steigert die Verteidigungsstärke aller Schiffe um 3% pro Level.',
        ],

        'armor' => [
            'category'    => 'military',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 600, 'iradium' => 200, 'eternium' => 100],
            'cost_factor' => 1.7,
            'research_ticks' => 4,
            'effect'      => ['armor_bonus' => 4], // +4% HP pro Level
            'requires'    => [
                ['type' => 'building',  'key' => 'lab',     'level' => 2],
                ['type' => 'research',  'key' => 'shields', 'level' => 2],
            ],
            'description' => 'Erhöht die Hüllenpunkte (HP) aller Schiffe um 4% pro Level.',
        ],

        'drive' => [
            'category'    => 'military',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 400, 'iradium' => 400],
            'cost_factor' => 1.6,
            'research_ticks' => 4,
            'effect'      => ['drive_bonus' => 5], // +5% Flottengeschwindigkeit pro Level
            'requires'    => [
                ['type' => 'building', 'key' => 'lab', 'level' => 2],
            ],
            'description' => 'Erhöht die Geschwindigkeit aller Flotten um 5% pro Level.',
        ],

        'hangar' => [
            'category'    => 'military',
            'max_level'   => 10,
            'base_cost'   => ['multiplex' => 800, 'iradium' => 500, 'eternium' => 200],
            'cost_factor' => 1.8,
            'research_ticks' => 6,
            'effect'      => ['hangar_bonus' => 2], // +2 Jäger pro Träger pro Level
            'requires'    => [
                ['type' => 'building',  'key' => 'shipyard', 'level' => 3],
                ['type' => 'research',  'key' => 'drive',    'level' => 2],
            ],
            'description' => 'Erhöht die Hangar-Kapazität von Kreuzern und Schlachtern um 2 Jäger pro Level.',
        ],

        // ── Infrastruktur ─────────────────────────────────────────────────────

        'construction' => [
            'category'    => 'infrastructure',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 300, 'dyharra' => 300],
            'cost_factor' => 1.5,
            'research_ticks' => 2,
            'effect'      => ['build_bonus' => 3], // -3% Bauzeit pro Level
            'requires'    => [
                ['type' => 'building', 'key' => 'lab', 'level' => 2],
            ],
            'description' => 'Reduziert alle Bauzeiten um 3% pro Level.',
        ],

        'energy' => [
            'category'    => 'production',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 400, 'iradium' => 200],
            'cost_factor' => 1.5,
            'research_ticks' => 3,
            'effect'      => ['energy_ratio' => 3], // -3% Energieverbrauch Wandler pro Level
            'requires'    => [
                ['type' => 'building', 'key' => 'lab',         'level' => 1],
                ['type' => 'building', 'key' => 'power_plant', 'level' => 2],
            ],
            'description' => 'Reduziert den Energieverbrauch der Wandler um 3% pro Level.',
        ],

        // ── Geheimdienst ──────────────────────────────────────────────────────

        'espionage' => [
            'category'    => 'intel',
            'max_level'   => 20,
            'base_cost'   => ['multiplex' => 300, 'eternium' => 200],
            'cost_factor' => 1.6,
            'research_ticks' => 3,
            'effect'      => ['espionage_bonus' => 4],
            'requires'    => [
                ['type' => 'building', 'key' => 'lab', 'level' => 3],
            ],
            'description' => 'Erhöht die Erfolgswahrscheinlichkeit von Geheimdienstmissionen um 4% pro Level.',
        ],

    ],

    // =========================================================================
    // SCHIFFE – Voraussetzungen zum Bauen
    // =========================================================================
    'ships' => [

        'fighter' => [
            'base_cost'      => ['multiplex' => 100, 'iradium' => 50],
            'cost_factor'    => 1.0,
            'production_ticks' => 1,
            'stats'          => ['hp' => 80,  'attack' => 30,  'defense' => 20,  'speed' => 1],
            'hangar'         => false, // kann nicht in Hangar
            'requires'       => [
                ['type' => 'building', 'key' => 'shipyard', 'level' => 1],
            ],
            'description'    => 'Schneller Nahkampfjäger. Sehr langsam als eigenständige Flotte, kann in Kreuzern/Schlachtern transportiert werden.',
        ],

        'scout' => [
            'base_cost'      => ['multiplex' => 150, 'dyharra' => 100],
            'cost_factor'    => 1.0,
            'production_ticks' => 1,
            'stats'          => ['hp' => 60,  'attack' => 20,  'defense' => 15,  'speed' => 8],
            'hangar'         => false,
            'requires'       => [
                ['type' => 'building',  'key' => 'shipyard', 'level' => 1],
                ['type' => 'research',  'key' => 'drive',    'level' => 1],
            ],
            'description'    => 'Schnelles Aufklärungsschiff. Schwach bewaffnet, aber schnell.',
        ],

        'destroyer' => [
            'base_cost'      => ['multiplex' => 400, 'iradium' => 200, 'dyharra' => 100],
            'cost_factor'    => 1.0,
            'production_ticks' => 2,
            'stats'          => ['hp' => 200, 'attack' => 80,  'defense' => 60,  'speed' => 5],
            'hangar'         => false,
            'requires'       => [
                ['type' => 'building',  'key' => 'shipyard', 'level' => 3],
                ['type' => 'research',  'key' => 'weapons',  'level' => 2],
            ],
            'description'    => 'Mittelschweres Kampfschiff. Gutes Angriff/Verteidigung-Verhältnis.',
        ],

        'cruiser' => [
            'base_cost'      => ['multiplex' => 1200, 'iradium' => 600, 'eternium' => 100],
            'cost_factor'    => 1.0,
            'production_ticks' => 4,
            'stats'          => ['hp' => 600, 'attack' => 150, 'defense' => 120, 'speed' => 6],
            'hangar'         => true,  // trägt Jäger
            'requires'       => [
                ['type' => 'building',  'key' => 'shipyard', 'level' => 5],
                ['type' => 'research',  'key' => 'weapons',  'level' => 3],
                ['type' => 'research',  'key' => 'shields',  'level' => 2],
            ],
            'description'    => 'Schwerer Kreuzer mit Hangar für Jäger.',
        ],

        'battleship' => [
            'base_cost'      => ['multiplex' => 4000, 'iradium' => 2000, 'eternium' => 500, 'dyharra' => 1000],
            'cost_factor'    => 1.0,
            'production_ticks' => 8,
            'stats'          => ['hp' => 2000,'attack' => 500, 'defense' => 400, 'speed' => 4],
            'hangar'         => true,
            'requires'       => [
                ['type' => 'building',  'key' => 'shipyard', 'level' => 8],
                ['type' => 'research',  'key' => 'weapons',  'level' => 5],
                ['type' => 'research',  'key' => 'armor',    'level' => 3],
                ['type' => 'research',  'key' => 'drive',    'level' => 4],
            ],
            'description'    => 'Mächtigstes Kampfschiff. Langsam aber extrem stark. Trägt viele Jäger.',
        ],

        'transmitter' => [
            'base_cost'      => ['multiplex' => 10000, 'eternium' => 3000, 'tronic' => 50],
            'cost_factor'    => 1.0,
            'production_ticks' => 16,
            'stats'          => ['hp' => 500, 'attack' => 50,  'defense' => 100, 'speed' => 3],
            'hangar'         => false,
            'requires'       => [
                ['type' => 'building',  'key' => 'shipyard',     'level' => 10],
                ['type' => 'research',  'key' => 'construction', 'level' => 5],
                ['type' => 'research',  'key' => 'energy',       'level' => 5],
            ],
            'description'    => 'Spezialschiff für besondere Missionen. Benötigt Tronics in der Produktion.',
        ],

    ],

    // =========================================================================
    // VERTEIDIGUNGSANLAGEN
    // =========================================================================
    'defenses' => [

        'cannon_light' => [
            'base_cost'      => ['multiplex' => 80, 'iradium' => 40],
            'cost_factor'    => 1.0,
            'production_ticks' => 1,
            'stats'          => ['hp' => 100, 'attack' => 40, 'defense' => 20],
            'requires'       => [
                ['type' => 'building', 'key' => 'defense_hub', 'level' => 1],
            ],
            'description'    => 'Leichte Kanone. Schnell zu bauen, schwach.',
        ],

        'cannon_heavy' => [
            'base_cost'      => ['multiplex' => 300, 'iradium' => 150, 'dyharra' => 100],
            'cost_factor'    => 1.0,
            'production_ticks' => 2,
            'stats'          => ['hp' => 400, 'attack' => 150, 'defense' => 80],
            'requires'       => [
                ['type' => 'building',  'key' => 'defense_hub', 'level' => 3],
                ['type' => 'research',  'key' => 'weapons',     'level' => 2],
            ],
            'description'    => 'Schwere Kanone. Hoher Schaden gegen einzelne Schiffe.',
        ],

        'shield_gen' => [
            'base_cost'      => ['multiplex' => 500, 'dyharra' => 400, 'eternium' => 50],
            'cost_factor'    => 1.0,
            'production_ticks' => 3,
            'stats'          => ['hp' => 800, 'attack' => 30, 'defense' => 300],
            'requires'       => [
                ['type' => 'building',  'key' => 'defense_hub', 'level' => 5],
                ['type' => 'research',  'key' => 'shields',     'level' => 3],
            ],
            'description'    => 'Schildgenerator. Hohe Verteidigung, schützt andere Anlagen.',
        ],

        'missile_bat' => [
            'base_cost'      => ['multiplex' => 200, 'iradium' => 300],
            'cost_factor'    => 1.0,
            'production_ticks' => 2,
            'stats'          => ['hp' => 200, 'attack' => 200, 'defense' => 40],
            'requires'       => [
                ['type' => 'building',  'key' => 'defense_hub', 'level' => 4],
                ['type' => 'research',  'key' => 'weapons',     'level' => 3],
            ],
            'description'    => 'Raketenbatterie. Sehr hoher Angriff, aber wenig HP.',
        ],

    ],

];
