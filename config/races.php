<?php
/**
 * DIE EWIGEN – Rassen-Definitionen
 *
 * Alle Rassen teilen dieselben Spielmechaniken. Unterschiede:
 *   - Namen für Schiffe, Gebäude, Forschungen
 *   - Boni/Mali als Multiplikatoren (1.0 = normal)
 *   - Startkosten-Modifikatoren
 *
 * Modifikatoren:
 *   production_*   → Ressourcenproduktion (1.2 = +20%)
 *   cost_*         → Baukosten           (0.8 = -20% günstiger)
 *   combat_attack  → Angriffsstärke
 *   combat_defense → Verteidigungsstärke
 *   research_speed → Forschungsgeschwindigkeit
 *   build_speed    → Baugeschwindigkeit
 *   trade_bonus    → Handelsbonus
 *   intel_bonus    → Geheimdienst-Effektivität
 *
 * color = --accent des Rassen-Themes in assets/css/theme.css (bei Änderung beide anpassen).
 */

return [

    // =========================================================================
    'eternal' => [
        'id'          => 'eternal',
        'name'        => 'Ewiger',
        'description' => 'Die Allround-Rasse. Ausgewogen in allen Bereichen. Ideal für Einsteiger.',
        'color'       => '#5aa8ff',

        'modifiers' => [
            'production_multiplex'  => 1.0,
            'production_dyharra'    => 1.0,
            'production_iradium'    => 1.0,
            'production_eternium'   => 1.0,
            'cost_buildings'        => 1.0,
            'cost_ships'            => 1.0,
            'cost_research'         => 1.0,
            'combat_attack'         => 1.0,
            'combat_defense'        => 1.0,
            'research_speed'        => 1.0,
            'build_speed'           => 1.0,
            'trade_bonus'           => 1.0,
            'intel_bonus'           => 1.0,
            'hangar_bonus'          => 1.0,   // Hangar-Kapazität Multiplikator
        ],

        'ships' => [
            'fighter'     => 'Lichtwächter',
            'scout'       => 'Späher',
            'destroyer'   => 'Vernichter',
            'cruiser'     => 'Raumkreuzer',
            'battleship'  => 'Ewigenschlachter',
            'transmitter' => 'Transmitter',
        ],

        'buildings' => [
            'metal_mine'      => 'Multiplexförderer',
            'crystal_mine'    => 'Dyharrawerk',
            'gas_plant'       => 'Iradiumraffinerie',
            'rare_extractor'  => 'Eterniumsonde',
            'power_plant'     => 'Energiezelle',
            'shipyard'        => 'Werft',
            'lab'             => 'Forschungslabor',
            'defense_hub'     => 'Verteidigungszentrum',
            'intel_center'    => 'Geheimdienstzentrale',
            'storage'         => 'Lager',
            'colony_hub'      => 'Koloniebasis',
        ],

        'research' => [
            'weapons'         => 'Waffenforschung',
            'shields'         => 'Schildtechnik',
            'drive'           => 'Antriebstechnik',
            'energy'          => 'Energieforschung',
            'espionage'       => 'Geheimdiensttechnik',
            'hangar'          => 'Hangaroptimierung',
            'armor'           => 'Panzerung',
            'construction'    => 'Konstruktionstechnik',
        ],
    ],

    // =========================================================================
    'ishtar' => [
        'id'          => 'ishtar',
        'name'        => 'Ishtar',
        'description' => 'Die Händler-Rasse. Exzellente Produktion und Handel, starke Verteidigung, aber schwächerer Angriff.',
        'color'       => '#a9b9cc',

        'modifiers' => [
            'production_multiplex'  => 1.3,   // +30% Produktion
            'production_dyharra'    => 1.3,
            'production_iradium'    => 1.1,
            'production_eternium'   => 1.0,
            'cost_buildings'        => 1.2,   // +20% teurer
            'cost_ships'            => 1.25,
            'cost_research'         => 1.1,
            'combat_attack'         => 0.8,   // -20% Angriff
            'combat_defense'        => 1.3,   // +30% Verteidigung
            'research_speed'        => 0.9,
            'build_speed'           => 1.0,
            'trade_bonus'           => 1.5,   // +50% Handelsbonus
            'intel_bonus'           => 1.1,
            'hangar_bonus'          => 1.0,
        ],

        'ships' => [
            'fighter'     => 'Scherge',
            'scout'       => 'Händlerspäher',
            'destroyer'   => 'Ishtar-Brecher',
            'cruiser'     => 'Konvoi-Kreuzer',
            'battleship'  => 'Ishtar-Festung',
            'transmitter' => 'Quantenportal',
        ],

        'buildings' => [
            'metal_mine'      => 'Multiplexkammer',
            'crystal_mine'    => 'Dyharrasynthesizer',
            'gas_plant'       => 'Iradiumkondensator',
            'rare_extractor'  => 'Eterniumfilter',
            'power_plant'     => 'Ishtar-Reaktor',
            'shipyard'        => 'Konstruktionsdock',
            'lab'             => 'Analyselabor',
            'defense_hub'     => 'Schildgenerator',
            'intel_center'    => 'Handelsnachrichtendienst',
            'storage'         => 'Handelsmagazin',
            'colony_hub'      => 'Handelsposten',
        ],

        'research' => [
            'weapons'         => 'Waffensysteme',
            'shields'         => 'Schildmatrix',
            'drive'           => 'Sprungantrieb',
            'energy'          => 'Plasmatechnik',
            'espionage'       => 'Handelsspionage',
            'hangar'          => 'Frachtraumoptimierung',
            'armor'           => 'Verbundpanzerung',
            'construction'    => 'Modulbautechnik',
        ],
    ],

    // =========================================================================
    'ktharr' => [
        'id'          => 'ktharr',
        'name'        => "K'Tharr",
        'description' => "Die Krieger-Rasse. Überlegene Kampfkraft und Schiffe, aber schwache Verteidigung und teure Forschung.",
        'color'       => '#e2584a',

        'modifiers' => [
            'production_multiplex'  => 0.9,
            'production_dyharra'    => 0.9,
            'production_iradium'    => 1.0,
            'production_eternium'   => 0.8,
            'cost_buildings'        => 0.9,
            'cost_ships'            => 0.85,  // -15% günstigere Schiffe
            'cost_research'         => 1.3,   // +30% teurere Forschung
            'combat_attack'         => 1.4,   // +40% Angriff
            'combat_defense'        => 0.75,  // -25% Verteidigung
            'research_speed'        => 0.8,   // langsamer
            'build_speed'           => 1.1,
            'trade_bonus'           => 0.8,
            'intel_bonus'           => 0.9,
            'hangar_bonus'          => 1.25,  // +25% mehr Jäger pro Träger
        ],

        'ships' => [
            'fighter'     => "K'Tharr-Klaue",
            'scout'       => 'Spähtöter',
            'destroyer'   => 'Blutbrecher',
            'cruiser'     => "K'Tharr-Jäger",
            'battleship'  => 'Schlachtfürst',
            'transmitter' => 'Raumreißer',
        ],

        'buildings' => [
            'metal_mine'      => 'Multiplexschmelze',
            'crystal_mine'    => 'Dyharra-Reißer',
            'gas_plant'       => 'Iradiumverdichter',
            'rare_extractor'  => 'Eterniumbohrer',
            'power_plant'     => "K'Tharr-Triebwerk",
            'shipyard'        => 'Kriegswerft',
            'lab'             => 'Kriegsforschung',
            'defense_hub'     => 'Waffenfestung',
            'intel_center'    => 'Aufklärungszentrum',
            'storage'         => 'Kriegslager',
            'colony_hub'      => 'Eroberungsbase',
        ],

        'research' => [
            'weapons'         => 'Waffenverstärker',
            'shields'         => 'Defensivschilde',
            'drive'           => 'Kriegsantrieb',
            'energy'          => 'Energiewaffe',
            'espionage'       => 'Kriegsspionage',
            'hangar'          => 'Kriegshangar',
            'armor'           => 'Kampfpanzerung',
            'construction'    => 'Kriegsbautechnik',
        ],
    ],

    // =========================================================================
    'ztahara' => [
        'id'          => 'ztahara',
        'name'        => "Z'tah-ara",
        'description' => "Meister des Geheimdienstes und der Forschung. Schnelle Wissenschaft, aber militärisch unterdurchschnittlich.",
        'color'       => '#4cc274',

        'modifiers' => [
            'production_multiplex'  => 1.0,
            'production_dyharra'    => 1.1,
            'production_iradium'    => 1.2,
            'production_eternium'   => 1.1,
            'cost_buildings'        => 1.0,
            'cost_ships'            => 1.1,
            'cost_research'         => 0.75,  // -25% günstigere Forschung
            'combat_attack'         => 0.85,
            'combat_defense'        => 0.9,
            'research_speed'        => 1.4,   // +40% schnellere Forschung
            'build_speed'           => 0.95,
            'trade_bonus'           => 1.1,
            'intel_bonus'           => 1.5,   // +50% Geheimdienst
            'hangar_bonus'          => 0.9,
        ],

        'ships' => [
            'fighter'     => "Z'ara-Schatten",
            'scout'       => 'Schattenseher',
            'destroyer'   => 'Stiller Vernichter',
            'cruiser'     => "Z'tah-Gleiter",
            'battleship'  => 'Leerenschlächter',
            'transmitter' => 'Dimensionsfalter',
        ],

        'buildings' => [
            'metal_mine'      => 'Multiplexofen',
            'crystal_mine'    => 'Dyharraextraktor',
            'gas_plant'       => 'Iradiumsynthese',
            'rare_extractor'  => 'Eterniumfokus',
            'power_plant'     => "Z'ara-Reaktor",
            'shipyard'        => 'Schattenwerft',
            'lab'             => "Z'tah-Forschungszentrum",
            'defense_hub'     => 'Täuschungsnetz',
            'intel_center'    => "Z'tah-Geheimzentrale",
            'storage'         => 'Schattenlager',
            'colony_hub'      => 'Infiltrationsbasis',
        ],

        'research' => [
            'weapons'         => 'Schattenwaffen',
            'shields'         => 'Tarnschilde',
            'drive'           => 'Schattenantrieb',
            'energy'          => 'Leereenergie',
            'espionage'       => "Z'tah-Aufklärung",
            'hangar'          => 'Schattenhangar',
            'armor'           => 'Tarnpanzerung',
            'construction'    => 'Leerebautechnik',
        ],
    ],

];
