<?php

namespace DieEwigen\Core;

/**
 * CombatEngine – Simultaner Kampf für Die Ewigen
 *
 * Mechaniken:
 *  - Wirkungsgrad:    Kleine Schiffe brauchen Support großer Schiffe
 *  - Blockmechanik:   Jagdboote/Bomber/Plasmaturm lähmen gegnerische Schiffe (BW-Wert = Lähmkraft)
 *                     Gelähmte Schiffe verlieren % ihrer Kampfkraft, schießen aber trotzdem
 *                     zurück (simultaner Einschlag). Die Zielreihenfolge kommt aus block_targets.
 *  - Zielzuweisung:   Sequentielles Overflow — jeder Schützen-Typ feuert seine gesamte AW
 *                     auf das erste lebende Ziel seiner Prio-Liste (`targets`).
 *                     Wenn der HP-Pool des Ziels durch laufende Schüsse erschöpft ist,
 *                     overflowt der Rest auf das nächste Ziel. Ein geteilter HP-Ledger
 *                     verhindert Overkill zwischen verschiedenen Schützen-Typen.
 *                     `eff` skaliert Schaden gegen das Ziel; `malus` wird ignoriert.
 *  - Planetarschild:  Reduziert Angriffsschaden auf Türme
 *  - Planetare SE:    Erhöht Planetarschild-Bonus
 *  - Recyclotron:     Verteidiger erhält % der zerstörten Einheiten als Ressourcen
 *  - Kommandanten-XP: Bonus auf AW basierend auf Erfahrung
 *  - Simultaner Einschlag: Beide Seiten schießen mit Ausgangswerten
 *
 * Stats-Felder in techtree_items.stats (JSON):
 *   hp           = Lebenspunkte (Panzerung – primärer Verteidigungswert)
 *   attack       = Angriffsstärke
 *   defense      = Lähmkraft (BW) – lähmt gegnerische Schiffe
 *   speed        = Sektorinterne KT-Flugzeit
 *   block_targets= JSON-Array: Zielreihenfolge für Blocken mit Effizienz%
 */
class CombatEngine
{
    public const SHIP_CLASSES = [
        'jaeger', 'jagdboot', 'zerstoerer', 'kreuzer',
        'schlachtschiff', 'bomber', 'transmitterschiff', 'traeger'
    ];

    public const TOWER_CLASSES = [
        'orbitaljager_basis', 'flugkoerper_plattform',
        'energiegeschoss_plattform', 'materiegeschoss_plattform',
        'hochenergiegeschoss_plattform'
    ];

    // Wirkungsgrad-Defaults (Original-Werte als Fallback)
    private const UANZ_DEFAULT    = 500;
    private const UMATRIX_DEFAULT = [10, 22, 34]; // [kreuzer, schlacht, traeger] pro Kleinschiff
    private const SMATRIX_DEFAULT = [8, 18, 8];   // Jäger pro [kreuzer, schlacht, traeger]

    // =========================================================================
    // Öffentliche API
    // =========================================================================

    public static function resolve(
        array $attackers,
        array $defender,
        array $config,
        array $techtree
    ): array {
        // 1. Flotten zusammenfassen
        $attFleet  = self::aggregateFleets($attackers);
        $defFleet  = $defender['fleet']  ?? [];
        $defTowers = $defender['towers'] ?? [];

        // 2. Kommandanten-Bonus
        $attCmdBonus = self::commanderBonus($attackers);
        $defCmdBonus = self::commanderBonusSingle($defender['commander_def'] ?? 0);

        // 3. Wirkungsgrade (Config-Werte für Trägersupport)
        // Wirkungsgrade und Lähmkraft rassenspezifisch berechnen
        // (werden für Anzeige und Block benötigt – vorab aggregieren)
        $attEff = self::calcEfficiency($attFleet, $techtree, $config); // Aggregiert OK für Wirkungsgrad
        $defEff = self::calcEfficiency($defFleet,  $techtree, $config);

        // Lähmkraft pro Rassen-Gruppe summieren (für Anzeige)
        $attLaehmkraft = 0;
        foreach ($attackers as $att) {
            $grpTT = self::buildRaceTT($techtree, $att['player']['race'] ?? $att['_race'] ?? 'eternal');
            foreach ($att['fleet'] ?? [] as $ship => $qty) {
                $attLaehmkraft += (float)($grpTT[$ship]['stats']['defense'] ?? 0) * $qty;
            }
        }

        // 4. Blockmechanik – pro Rassen-Gruppe mit rassenspezifischer Lähmkraft
        $attBlocked = array_fill_keys(array_merge(array_keys($defFleet), array_keys($defTowers)), 0);
        $defBlocked = array_fill_keys(array_keys($attFleet), 0);

        // Bereits Geblocktes wird jeder weiteren Gruppe mitgegeben: ein Schiff kann
        // insgesamt nur einmal geblockt werden (sonst „mehr geblockt als eingesetzt“).
        foreach ($attackers as $att) {
            $grpTT    = self::buildRaceTT($techtree, $att['player']['race'] ?? $att['_race'] ?? 'eternal');
            $grpBlock = self::calcBlocked($att['fleet'] ?? [], $defFleet, $defTowers, $grpTT, $attBlocked);
            foreach ($grpBlock as $ship => $qty) $attBlocked[$ship] = ($attBlocked[$ship] ?? 0) + $qty;
        }

        $defGroupsForBlock = $defender['groups'] ?? [['race' => $defender['player']['race'] ?? 'eternal',
                                                       'fleet' => $defFleet]];
        foreach (array_values($defGroupsForBlock) as $gi => $grp) {
            $grpTT    = self::buildRaceTT($techtree, $grp['race'] ?? 'eternal');
            // Türme gehören dem Ziel und blocken nur einmal (mit der ersten Gruppe)
            $combined = $grp['fleet'] ?? [];
            if ($gi === 0) {
                foreach ($defTowers as $t => $q) $combined[$t] = ($combined[$t] ?? 0) + $q;
            }
            $grpBlock = self::calcBlocked($combined, $attFleet, [], $grpTT, $defBlocked);
            foreach ($grpBlock as $ship => $qty) $defBlocked[$ship] = ($defBlocked[$ship] ?? 0) + $qty;
        }
        if (!$defGroupsForBlock && $defTowers) {
            $grpBlock = self::calcBlocked($defTowers, $attFleet, [], $techtree, $defBlocked);
            foreach ($grpBlock as $ship => $qty) $defBlocked[$ship] = ($defBlocked[$ship] ?? 0) + $qty;
        }

        // 5. Planetarschild
        $shieldBonus = self::calcPlanetaryShield(
            $defender['player'] ?? [], $defender['buildings'] ?? [], $config
        );

        // Verteidigungsbonus aus Config
        $defBonus = (float)($config['defense_bonus'] ?? 20) / 100;

        // 6. HP-Pools VOR dem Damage-Pass — Schützen müssen während der
        //    Allokation wissen, wie viel HP eines Ziels noch übrig ist, damit
        //    sie nach Saturation eines Primärziels auf die nächste Klasse
        //    overflowen statt es zu überkillen.
        $defGroupList = $defender['groups'] ?? [['race' => $defender['player']['race'] ?? 'eternal',
                                                  'fleet' => $defFleet,
                                                  'commander_def' => $defender['commander_def'] ?? 0]];

        $attHpPool = []; $defHpPool = []; $towerHpPool = [];
        foreach ($attackers as $att) {
            $grpTT = self::buildRaceTT($techtree, $att['player']['race'] ?? $att['_race'] ?? 'eternal');
            foreach ($att['fleet'] ?? [] as $ship => $qty) {
                $attHpPool[$ship] = ($attHpPool[$ship] ?? 0.0)
                    + max(1, (float)($grpTT[$ship]['stats']['hp'] ?? 1)) * $qty;
            }
        }
        foreach ($defGroupList as $grp) {
            $grpTT = self::buildRaceTT($techtree, $grp['race'] ?? 'eternal');
            foreach ($grp['fleet'] ?? [] as $ship => $qty) {
                $defHpPool[$ship] = ($defHpPool[$ship] ?? 0.0)
                    + max(1, (float)($grpTT[$ship]['stats']['hp'] ?? 1)) * (1 + $defBonus) * $qty;
            }
        }
        foreach ($defTowers as $tower => $qty) {
            $towerHpPool[$tower] = max(1, (float)($techtree[$tower]['stats']['hp'] ?? 1))
                                 * (1 + $shieldBonus) * (1 + $defBonus) * $qty;
        }

        // Verbleibende HP pro Zielklasse — werden während der Allokation dekrementiert.
        // Sequenzielles Overflow: jeder Schütze zieht von diesem Ledger ab,
        // bei 0 ist das Ziel saturiert und der nächste Schütze überspringt es.
        $attHpRemaining   = $attHpPool;
        $defHpRemaining   = $defHpPool;
        $towerHpRemaining = $towerHpPool;

        // 7. Kampfwerte + Schaden – alles rassenspezifisch pro Gruppe
        $defDamagePool   = array_fill_keys(array_keys($defFleet),  0.0);
        $towerDamagePool = array_fill_keys(array_keys($defTowers), 0.0);
        $attDamagePool   = array_fill_keys(array_keys($attFleet),  0.0);

        $attTotalAw = 0; $attHP = 0;
        $defTotalAw = 0; $defHP = 0;

        // Blockaden je Gruppe: die Gesamtblockade eines Typs wird anteilig auf die
        // Gruppen verteilt, die ihn einsetzen (sonst zöge jede Gruppe die volle
        // Blockade ab und es wären insgesamt mehr Schiffe gelähmt als geblockt).
        $defBlockedByAtt = self::splitBlocked($defBlocked, array_map(fn($a) => $a['fleet'] ?? [], $attackers));
        $attBlockedShips = array_diff_key($attBlocked, $defTowers);
        $attBlockedByDef = self::splitBlocked($attBlockedShips, array_map(fn($g) => $g['fleet'] ?? [], $defGroupList));
        $towerBlocked    = array_intersect_key($attBlocked, $defTowers);

        // Angreifer: pro Gruppe mit ihrer Rasse
        foreach ($attackers as $ai => $att) {
            $grpBlocked = $defBlockedByAtt[$ai] ?? [];
            $race     = $att['player']['race'] ?? $att['_race'] ?? 'eternal';
            $grpFleet = $att['fleet'] ?? [];
            $grpTT    = self::buildRaceTT($techtree, $race);
            $grpEff   = self::calcEfficiency($grpFleet, $grpTT, $config);
            $grpCmd   = self::commanderBonusSingle($att['commander_att'] ?? 0);
            $grpStats = self::calcCombatStats($grpFleet, $grpTT, $grpEff, $grpCmd, $grpBlocked);
            $attTotalAw += $grpStats['aw'];
            $attHP      += self::calcTotalHP($grpFleet, $grpTT, $grpEff);
            self::accumulateDamage($grpFleet, $defFleet,  $grpTT, $grpEff, $grpCmd, $grpBlocked, $defDamagePool,   $defHpRemaining,   1.0);
            self::accumulateDamage($grpFleet, $defTowers, $grpTT, $grpEff, $grpCmd, $grpBlocked, $towerDamagePool, $towerHpRemaining, 1.0 - $shieldBonus);
        }

        // Verteidiger: pro Gruppe
        foreach ($defGroupList as $di => $grp) {
            $grpBlocked = $attBlockedByDef[$di] ?? [];
            $race     = $grp['race'] ?? 'eternal';
            $grpFleet = $grp['fleet'] ?? [];
            $grpTT    = self::buildRaceTT($techtree, $race);
            $grpEff   = self::calcEfficiency($grpFleet, $grpTT, $config);
            $grpCmd   = self::commanderBonusSingle($grp['commander_def'] ?? 0);
            $grpStats = self::calcCombatStats($grpFleet, $grpTT, $grpEff, $grpCmd, $grpBlocked);
            $defTotalAw += $grpStats['aw'];
            $defHP      += self::calcTotalHP($grpFleet, $grpTT, $grpEff, $defBonus);
            self::accumulateDamage($grpFleet, $attFleet, $grpTT, $grpEff, $grpCmd, $grpBlocked, $attDamagePool, $attHpRemaining, 1.0);
        }
        // Türme (rassenunabhängig)
        $towerStats  = self::calcTowerStats($defTowers, $techtree, $shieldBonus, $towerBlocked);
        $defTotalAw += $towerStats['aw'];
        $defHP      += self::calcTowerHP($defTowers, $techtree, $shieldBonus, $defBonus);
        self::accumulateDamage($defTowers, $attFleet, $techtree, [], $defCmdBonus, $towerBlocked, $attDamagePool, $attHpRemaining, 1.0);

        $attStats = ['aw' => $attTotalAw];
        $defStats = ['aw' => $defTotalAw - $towerStats['aw']];

        $attLosses   = self::damageToLossesWeighted($attDamagePool,   $attFleet,  $attHpPool);
        $defLosses   = self::damageToLossesWeighted($defDamagePool,   $defFleet,  $defHpPool);
        $towerLosses = self::damageToLosses($towerDamagePool, $defTowers, $techtree, $defBonus);

        $attLossRate   = array_sum($attFleet)  > 0 ? array_sum($attLosses)   / array_sum($attFleet)  : 0.0;
        $defLossRate   = array_sum($defFleet)  > 0 ? array_sum($defLosses)   / array_sum($defFleet)  : 0.0;
        $towerLossRate = array_sum($defTowers) > 0 ? array_sum($towerLosses) / array_sum($defTowers) : 0.0;

        // 9. Überlebende
        $attSurvivors    = self::calcSurvivors($attFleet,  $attLosses);
        $defSurvivors    = self::calcSurvivors($defFleet,  $defLosses);
        $towerSurvivors  = self::calcSurvivors($defTowers, $towerLosses);

        // 10. Recyclotron
        $recycled = self::calcRecycling($defLosses, $towerLosses, $techtree, $config);

        // 11. Ergebnis – Original-Regel: höhere Verlustrate verliert
        //     Bei gleicher Rate gewinnt der Verteidiger (Heimvorteil)
        $defCombinedLoss = (array_sum($defFleet) + array_sum($defTowers)) > 0
            ? (float)(array_sum($defLosses) + array_sum($towerLosses))
              / (array_sum($defFleet) + array_sum($defTowers))
            : 0.0;
        $attCombinedLoss = array_sum($attFleet) > 0
            ? (float)array_sum($attLosses) / array_sum($attFleet)
            : 0.0;

        if ($attCombinedLoss === 0.0 && $defCombinedLoss === 0.0) {
            // Unverteidigtes Ziel: Angreifer landet ungehindert (z.B. nur Transmitter vs. leeres System)
            $defEmpty = array_sum($defFleet) === 0 && array_sum($defTowers) === 0;
            $outcome  = $defEmpty ? 'attacker_wins' : 'defender_wins';
        } elseif ($defCombinedLoss > $attCombinedLoss) {
            $outcome = 'attacker_wins'; // Verteidiger hat mehr % verloren
        } elseif ($attCombinedLoss > $defCombinedLoss) {
            $outcome = 'defender_wins'; // Angreifer hat mehr % verloren
        } else {
            $outcome = 'defender_wins'; // Unentschieden → Verteidiger gewinnt
        }

        // Lähmkraft Verteidiger rassenspezifisch
        $defLaehmkraft = 0;
        $defGroupsForLaehm = $defender['groups'] ?? [['race' => $defender['player']['race'] ?? 'eternal', 'fleet' => $defFleet]];
        foreach ($defGroupsForLaehm as $grp) {
            $grpTT = self::buildRaceTT($techtree, $grp['race'] ?? 'eternal');
            foreach ($grp['fleet'] ?? [] as $ship => $qty) {
                $defLaehmkraft += (float)($grpTT[$ship]['stats']['defense'] ?? 0) * $qty;
            }
        }
        foreach ($defTowers as $ship => $qty) {
            $defLaehmkraft += (float)($techtree[$ship]['stats']['defense'] ?? 0) * $qty;
        }

        return [
            'outcome'      => $outcome,
            'attacker' => [
                'fleet_before' => $attFleet,
                'losses'       => $attLosses,
                'survivors'    => $attSurvivors,
                'blocked'      => $defBlocked,
                'aw'           => $attStats['aw'],
                'bw'           => (int)$attLaehmkraft,  // Lähmkraft (für View-Kompatibilität)
                'efficiency'   => $attEff,
                'cmd_bonus'    => $attCmdBonus,
                'loss_rate'    => round($attLossRate * 100, 2),
                'total_hp'     => $attHP,
            ],
            'defender' => [
                'fleet_before'    => $defFleet,
                'towers_before'   => $defTowers,
                'losses'          => $defLosses,
                'tower_losses'    => $towerLosses,
                'survivors'       => $defSurvivors,
                'tower_survivors' => $towerSurvivors,
                'blocked'         => $attBlocked,
                'aw'              => $defStats['aw'],
                'bw'              => (int)$defLaehmkraft,  // Lähmkraft
                'tower_aw'        => $towerStats['aw'],
                'tower_bw'        => 0,  // Türme blocken nicht (kein eigener BW)
                'efficiency'      => $defEff,
                'cmd_bonus'       => $defCmdBonus,
                'loss_rate'       => round($defLossRate * 100, 2),
                'tower_loss_rate' => round($towerLossRate * 100, 2),
                'shield_bonus'    => round($shieldBonus * 100, 2),
                'defense_bonus'   => round($defBonus * 100, 2),
                'recycled'        => $recycled,
                'total_hp'        => $defHP,
            ],
            'per_attacker' => self::distributeAttackerLosses($attackers, $attLossRate, $techtree),
        ];
    }

    /**
     * Simulator-Einstiegspunkt (ohne vollständige Spieler-Objekte).
     */
    public static function simulate(
        array $attFleet, array $defFleet, array $defTowers,
        array $config, array $techtree,
        int $attCmdExp = 0, int $defCmdExp = 0, array $defBuildings = []
    ): array {
        return self::resolve(
            [['fleet' => $attFleet, 'player' => ['id'=>0], 'commander_att' => $attCmdExp, 'commander_def' => 0]],
            ['fleet' => $defFleet, 'towers' => $defTowers, 'player' => ['id'=>0],
             'commander_def' => $defCmdExp, 'buildings' => $defBuildings],
            $config, $techtree
        );
    }

    /**
     * Verteilt Blockaden (Typ => Anzahl über alle Gruppen) anteilig nach Stückzahl
     * auf die Gruppen, die den Typ einsetzen (Größter-Rest-Verfahren), gedeckelt
     * auf das jeweils Eingesetzte. Schlüssel der Rückgabe = Schlüssel von $fleets.
     *
     * @param array<string,int>              $total  Typ => geblockt gesamt
     * @param array<array-key,array<string,int>> $fleets Gruppe => (Typ => eingesetzt)
     * @return array<array-key,array<string,int>>         Gruppe => (Typ => geblockt)
     */
    public static function splitBlocked(array $total, array $fleets): array
    {
        $out = array_fill_keys(array_keys($fleets), []);
        foreach ($total as $type => $n) {
            $n = (int)$n;
            if ($n <= 0) continue;
            $have = [];
            foreach ($fleets as $g => $fleet) {
                if ((int)($fleet[$type] ?? 0) > 0) $have[$g] = (int)$fleet[$type];
            }
            $sum = array_sum($have);
            if ($sum <= 0) continue;
            $n = min($n, $sum);

            $alloc = []; $rest = [];
            foreach ($have as $g => $q) {
                $exact     = $n * $q / $sum;
                $alloc[$g] = min($q, (int)floor($exact));
                $rest[$g]  = $exact - floor($exact);
            }
            $left = $n - array_sum($alloc);
            arsort($rest);
            foreach (array_keys($rest) as $g) {
                if ($left <= 0) break;
                if ($alloc[$g] < $have[$g]) { $alloc[$g]++; $left--; }
            }
            foreach ($alloc as $g => $a) {
                if ($a > 0) $out[$g][$type] = $a;
            }
        }
        return $out;
    }

    public static function shipClasses(): array  { return self::SHIP_CLASSES; }
    public static function towerClasses(): array { return self::TOWER_CLASSES; }

    // =========================================================================
    // Blockmechanik
    // =========================================================================

    /**
     * Berechnet wie viele Schiffe der Zielflotte durch die Lähmkraft der Angreifer-Flotte
     * geblockt (gelähmt) werden.
     *
     * Rückgabe: ['ship_key' => anzahl_geblockt, ...]
     *
     * Mechanik:
     *  - Jedes Schiff mit defense > 0 hat block_targets im Stats-JSON
     *  - block_targets: [{target, efficiency}] – Reihenfolge und Effizienz%
     *  - Gesamte Lähmkraft = sum(defense * qty * eff)
     *  - Wird der Reihe nach auf Ziele verteilt; ein Schiff gilt als geblockt
     *    wenn es vollständig durch die Lähmkraft abgedeckt ist (1 Lähmkraft = 1 HP blockiert)
     */
    // Fallback targets (Angriffspriorität) aus kampfmatrix – greift wenn DB leer
    // Format: [{key, eff, malus}] – eff=Effizienzfaktor, malus=%-Abzug auf verbleibenden AW
    private const TARGETS_DEFAULT = [
        'jaeger' => [
            ['key'=>'jaeger',         'eff'=>1.00,'malus'=>0],
            ['key'=>'bomber',         'eff'=>1.00,'malus'=>0],
            ['key'=>'orbitaljager_basis','eff'=>0.80,'malus'=>20],
            ['key'=>'kreuzer',        'eff'=>0.80,'malus'=>0],
            ['key'=>'traeger',        'eff'=>0.60,'malus'=>0],
            ['key'=>'schlachtschiff', 'eff'=>0.60,'malus'=>25],
            ['key'=>'traeger',        'eff'=>0.30,'malus'=>0],
            ['key'=>'zerstoerer',     'eff'=>0.30,'malus'=>50],
            ['key'=>'jagdboot',       'eff'=>0.30,'malus'=>0],
        ],
        'jagdboot' => [
            ['key'=>'jaeger',         'eff'=>1.00,'malus'=>0],
            ['key'=>'traeger',        'eff'=>1.00,'malus'=>0],
            ['key'=>'orbitaljager_basis','eff'=>0.80,'malus'=>0],
            ['key'=>'bomber',         'eff'=>0.80,'malus'=>20],
            ['key'=>'flugkoerper_plattform','eff'=>0.60,'malus'=>0],
            ['key'=>'jagdboot',       'eff'=>0.60,'malus'=>25],
            ['key'=>'materiegeschoss_plattform','eff'=>0.30,'malus'=>0],
            ['key'=>'zerstoerer',     'eff'=>0.30,'malus'=>50],
            ['key'=>'kreuzer',        'eff'=>0.30,'malus'=>0],
        ],
        'zerstoerer' => [
            ['key'=>'jagdboot',       'eff'=>1.00,'malus'=>0],
            ['key'=>'bomber',         'eff'=>1.00,'malus'=>0],
            ['key'=>'traeger',        'eff'=>0.80,'malus'=>20],
            ['key'=>'zerstoerer',     'eff'=>0.80,'malus'=>0],
            ['key'=>'schlachtschiff', 'eff'=>0.60,'malus'=>25],
            ['key'=>'hochenergiegeschoss_plattform','eff'=>0.30,'malus'=>0],
            ['key'=>'jaeger',         'eff'=>0.30,'malus'=>50],
            ['key'=>'orbitaljager_basis','eff'=>0.30,'malus'=>0],
            ['key'=>'kreuzer',        'eff'=>0.30,'malus'=>0],
        ],
        'kreuzer' => [
            ['key'=>'zerstoerer',     'eff'=>1.00,'malus'=>0],
            ['key'=>'kreuzer',        'eff'=>1.00,'malus'=>0],
            ['key'=>'flugkoerper_plattform','eff'=>0.80,'malus'=>20],
            ['key'=>'schlachtschiff', 'eff'=>0.80,'malus'=>0],
            ['key'=>'traeger',        'eff'=>0.60,'malus'=>25],
            ['key'=>'energiegeschoss_plattform','eff'=>0.30,'malus'=>0],
            ['key'=>'jagdboot',       'eff'=>0.30,'malus'=>50],
            ['key'=>'jaeger',         'eff'=>0.30,'malus'=>0],
        ],
        'schlachtschiff' => [
            ['key'=>'kreuzer',        'eff'=>1.00,'malus'=>0],
            ['key'=>'schlachtschiff', 'eff'=>1.00,'malus'=>0],
            ['key'=>'zerstoerer',     'eff'=>0.80,'malus'=>20],
            ['key'=>'materiegeschoss_plattform','eff'=>0.60,'malus'=>0],
            ['key'=>'hochenergiegeschoss_plattform','eff'=>0.60,'malus'=>25],
            ['key'=>'traeger',        'eff'=>0.30,'malus'=>0],
            ['key'=>'energiegeschoss_plattform','eff'=>0.30,'malus'=>50],
            ['key'=>'jaeger',         'eff'=>0.30,'malus'=>0],
        ],
        'bomber' => [
            ['key'=>'hochenergiegeschoss_plattform','eff'=>1.00,'malus'=>0],
            ['key'=>'materiegeschoss_plattform','eff'=>1.00,'malus'=>0],
            ['key'=>'energiegeschoss_plattform','eff'=>0.80,'malus'=>20],
            ['key'=>'flugkoerper_plattform','eff'=>0.60,'malus'=>0],
            ['key'=>'schlachtschiff', 'eff'=>0.60,'malus'=>25],
            ['key'=>'kreuzer',        'eff'=>0.30,'malus'=>0],
            ['key'=>'traeger',        'eff'=>0.30,'malus'=>50],
        ],
        'transmitterschiff' => [],  // kämpft nicht
        'traeger' => [
            ['key'=>'jaeger',         'eff'=>1.00,'malus'=>0],
            ['key'=>'orbitaljager_basis','eff'=>1.00,'malus'=>0],
            ['key'=>'bomber',         'eff'=>0.80,'malus'=>20],
            ['key'=>'energiegeschoss_plattform','eff'=>0.60,'malus'=>0],
            ['key'=>'flugkoerper_plattform','eff'=>0.60,'malus'=>25],
            ['key'=>'jagdboot',       'eff'=>0.30,'malus'=>0],
            ['key'=>'zerstoerer',     'eff'=>0.30,'malus'=>50],
        ],
        'orbitaljager_basis' => [
            ['key'=>'jaeger',         'eff'=>1.00,'malus'=>0],
            ['key'=>'bomber',         'eff'=>0.80,'malus'=>20],
            ['key'=>'schlachtschiff', 'eff'=>0.60,'malus'=>25],
            ['key'=>'kreuzer',        'eff'=>0.30,'malus'=>0],
            ['key'=>'jagdboot',       'eff'=>0.30,'malus'=>0],
            ['key'=>'zerstoerer',     'eff'=>0.30,'malus'=>0],
        ],
        'flugkoerper_plattform' => [
            ['key'=>'jagdboot',       'eff'=>1.00,'malus'=>0],
            ['key'=>'jaeger',         'eff'=>0.80,'malus'=>20],
            ['key'=>'zerstoerer',     'eff'=>0.60,'malus'=>0],
            ['key'=>'kreuzer',        'eff'=>0.30,'malus'=>0],
            ['key'=>'traeger',        'eff'=>0.30,'malus'=>0],
        ],
        'energiegeschoss_plattform' => [
            ['key'=>'bomber',         'eff'=>1.00,'malus'=>0],
            ['key'=>'jagdboot',       'eff'=>0.80,'malus'=>20],
            ['key'=>'jaeger',         'eff'=>0.60,'malus'=>0],
            ['key'=>'zerstoerer',     'eff'=>0.30,'malus'=>50],
            ['key'=>'kreuzer',        'eff'=>0.30,'malus'=>0],
        ],
        'materiegeschoss_plattform' => [
            ['key'=>'zerstoerer',     'eff'=>1.00,'malus'=>0],
            ['key'=>'kreuzer',        'eff'=>1.00,'malus'=>0],
            ['key'=>'schlachtschiff', 'eff'=>0.80,'malus'=>20],
            ['key'=>'traeger',        'eff'=>0.60,'malus'=>50],
            ['key'=>'jagdboot',       'eff'=>0.30,'malus'=>0],
        ],
        'hochenergiegeschoss_plattform' => [
            ['key'=>'kreuzer',        'eff'=>1.00,'malus'=>0],
            ['key'=>'zerstoerer',     'eff'=>0.80,'malus'=>10],
            ['key'=>'schlachtschiff', 'eff'=>0.80,'malus'=>0],
            ['key'=>'jagdboot',       'eff'=>0.60,'malus'=>50],
            ['key'=>'jaeger',         'eff'=>0.30,'malus'=>0],
        ],
    ];

    // Fallback block_targets für Schiffe die noch keinen DB-Eintrag haben
    private const BLOCK_TARGETS_DEFAULT = [
        'jagdboot' => [
            ['target'=>'kreuzer',                      'efficiency'=>100],
            ['target'=>'schlachtschiff',                'efficiency'=>80],
            ['target'=>'zerstoerer',                    'efficiency'=>90],
            ['target'=>'traeger',                       'efficiency'=>90],
            ['target'=>'hochenergiegeschoss_plattform', 'efficiency'=>90],
            ['target'=>'materiegeschoss_plattform',     'efficiency'=>60],
            ['target'=>'jagdboot',                      'efficiency'=>60],
            ['target'=>'bomber',                        'efficiency'=>60],
            ['target'=>'energiegeschoss_plattform',     'efficiency'=>60],
            ['target'=>'flugkoerper_plattform',         'efficiency'=>40],
            ['target'=>'orbitaljager_basis',            'efficiency'=>40],
            ['target'=>'transmitterschiff',             'efficiency'=>40],
            ['target'=>'jaeger',                        'efficiency'=>40],
        ],
        'bomber' => [
            ['target'=>'hochenergiegeschoss_plattform', 'efficiency'=>100],
            ['target'=>'materiegeschoss_plattform',     'efficiency'=>100],
            ['target'=>'energiegeschoss_plattform',     'efficiency'=>100],
            ['target'=>'flugkoerper_plattform',         'efficiency'=>100],
            ['target'=>'kreuzer',                       'efficiency'=>20],
            ['target'=>'schlachtschiff',                'efficiency'=>20],
            ['target'=>'traeger',                       'efficiency'=>20],
            ['target'=>'zerstoerer',                    'efficiency'=>5],
            ['target'=>'jagdboot',                      'efficiency'=>5],
            ['target'=>'jaeger',                        'efficiency'=>5],
            ['target'=>'orbitaljager_basis',            'efficiency'=>5],
        ],
        'hochenergiegeschoss_plattform' => [
            ['target'=>'schlachtschiff', 'efficiency'=>100],
            ['target'=>'kreuzer',        'efficiency'=>50],
            ['target'=>'traeger',        'efficiency'=>50],
            ['target'=>'zerstoerer',     'efficiency'=>25],
            ['target'=>'jagdboot',       'efficiency'=>25],
            ['target'=>'bomber',         'efficiency'=>25],
            ['target'=>'jaeger',         'efficiency'=>25],
        ],
    ];

    // Lähmkraft (defense-Wert) Fallback falls nicht in DB
    private const DEFENSE_DEFAULT = [
        'jagdboot'                      => 8,
        'bomber'                        => 5,
        'hochenergiegeschoss_plattform' => 19,
    ];

    private static function calcBlocked(
        array $blockerFleet, array $targetFleet, array $targetTowers, array $techtree, array $alreadyBlocked = []
    ): array {
        $blocked = [];
        // Initialisieren
        foreach (array_merge($targetFleet, $targetTowers) as $ship => $qty) {
            $blocked[$ship] = 0;
        }

        foreach ($blockerFleet as $blockerShip => $blockerQty) {
            if ($blockerQty <= 0) continue;
            $stats       = $techtree[$blockerShip]['stats'] ?? [];

            // Lähmkraft: aus DB oder Fallback (0 in DB = auch Fallback)
            $unitLaehm = (float)$stats['defense'];
            if ($unitLaehm <= 0) {
                $unitLaehm = (float)(self::DEFENSE_DEFAULT[$blockerShip] ?? 0);
            }
            if ($unitLaehm <= 0) continue;

            // block_targets: aus DB oder Fallback (leeres Array = auch Fallback)
            $blockTargets = !empty($stats['block_targets'])
                ? $stats['block_targets']
                : (self::BLOCK_TARGETS_DEFAULT[$blockerShip] ?? []);
            if (empty($blockTargets)) continue;

            // Verfügbare Lähmkraft dieser Schiffsklasse
            $remainingLaehm = $unitLaehm * $blockerQty;

            foreach ($blockTargets as $bt) {
                $targetKey = $bt['target'] ?? '';
                $eff       = (float)($bt['efficiency'] ?? 100) / 100;
                if ($eff <= 0) continue;

                // Nur noch nicht geblockte Ziele (über alle Blocker-Typen und Gruppen)
                $targetQty = ($targetFleet[$targetKey] ?? 0) + ($targetTowers[$targetKey] ?? 0)
                           - ($blocked[$targetKey] ?? 0) - ($alreadyBlocked[$targetKey] ?? 0);
                if ($targetQty <= 0) continue;

                // HP des Zielschiffs (1 HP = 1 benötigte Lähmkraft um es zu blocken)
                $targetStats = $techtree[$targetKey]['stats'] ?? [];
                $targetHp    = (float)($targetStats['hp'] ?? 1);

                // Effektive Lähmkraft gegen dieses Ziel
                $effLaehm = $remainingLaehm * $eff;

                // Wie viele Schiffe können damit geblockt werden?
                $canBlock = (int)floor($effLaehm / max(1, $targetHp));
                $actuallyBlocked = min($targetQty, $canBlock);

                $blocked[$targetKey] = ($blocked[$targetKey] ?? 0) + $actuallyBlocked;

                // Verbrauchte Lähmkraft abziehen
                $remainingLaehm -= ($actuallyBlocked * $targetHp) / max(0.01, $eff);
                if ($remainingLaehm <= 0) break;
            }
        }

        return $blocked;
    }

    // =========================================================================
    // Kampfwerte
    // =========================================================================

    private static function calcCombatStats(
        array $fleet, array $techtree, array $efficiency, float $cmdBonus, array $blocked
    ): array {
        $aw = 0;
        foreach ($fleet as $ship => $qty) {
            if ($qty <= 0) continue;
            $stats  = $techtree[$ship]['stats'] ?? [];
            $unitAw = (float)($stats['attack'] ?? 0);
            $eff    = $efficiency[$ship] ?? 1.0;

            // Gelähmte Schiffe schießen nicht (werden aus der AW-Berechnung rausgenommen)
            $activeQty = max(0, $qty - ($blocked[$ship] ?? 0));
            $aw += (int)round($unitAw * $activeQty * $eff * (1 + $cmdBonus));
        }
        return ['aw' => $aw];
    }

    private static function calcTowerStats(
        array $towers, array $techtree, float $shieldBonus, array $blocked
    ): array {
        $aw = 0;
        foreach ($towers as $tower => $qty) {
            if ($qty <= 0) continue;
            $stats  = $techtree[$tower]['stats'] ?? [];
            $unitAw = (float)($stats['attack'] ?? 0);
            $activeQty = max(0, $qty - ($blocked[$tower] ?? 0));
            $aw += (int)round($unitAw * $activeQty);
        }
        return ['aw' => $aw];
    }

    /**
     * Gesamt-HP einer Flotte (= primärer Verteidigungswert gegen Verluste).
     */
    private static function calcTotalHP(
        array $fleet, array $techtree, array $efficiency, float $defBonus = 0.0
    ): int {
        $hp = 0;
        foreach ($fleet as $ship => $qty) {
            if ($qty <= 0) continue;
            $stats  = $techtree[$ship]['stats'] ?? [];
            $unitHp = (float)($stats['hp'] ?? 0);
            $eff    = $efficiency[$ship] ?? 1.0;
            $hp += (int)round($unitHp * $qty * $eff * (1 + $defBonus));
        }
        return $hp;
    }

    private static function calcTowerHP(
        array $towers, array $techtree, float $shieldBonus, float $defBonus
    ): int {
        $hp = 0;
        foreach ($towers as $tower => $qty) {
            if ($qty <= 0) continue;
            $stats  = $techtree[$tower]['stats'] ?? [];
            $unitHp = (float)($stats['hp'] ?? 0);
            // Planetarschild und Verteidigungsbonus erhöhen Tower-HP
            $hp += (int)round($unitHp * $qty * (1 + $shieldBonus) * (1 + $defBonus));
        }
        return $hp;
    }

    // =========================================================================
    // Verlustberechnung
    // =========================================================================

    private static function calcLossRate(int $enemyAw, int $ownHp): float
    {
        if ($enemyAw <= 0) return 0.0;
        return min(1.0, $enemyAw / ($enemyAw + max(1, $ownHp)));
    }

    private static function calcTowerLossRate(
        int $attAw, array $towers, array $techtree, float $shieldBonus, float $defBonus
    ): float {
        // Keine Türme = keine Verlustrate
        if (empty($towers) || array_sum($towers) === 0) return 0.0;
        // Planetarschild reduziert effektiven Angriff auf Türme
        $effectiveAw = (int)round($attAw * (1 - $shieldBonus));
        $towerHp     = self::calcTowerHP($towers, $techtree, $shieldBonus, $defBonus);
        return self::calcLossRate($effectiveAw, $towerHp);
    }

    private static function applyLosses(array $fleet, float $lossRate): array
    {
        $losses = [];
        foreach ($fleet as $ship => $qty) {
            $losses[$ship] = min($qty, (int)round($qty * $lossRate));
        }
        return $losses;
    }

    /**
     * Baut einen rassenspezifischen Techtree aus dem Basis-Techtree.
     * HP, attack, defense, speed kommen aus race_stats[race], falls vorhanden.
     * block_targets und targets kommen IMMER aus basis-stats.
     */
    private static function buildRaceTT(array $techtree, string $race): array
    {
        $out = [];
        foreach ($techtree as $key => $def) {
            $s  = $def['stats'] ?? [];
            $rs = $def['race_stats'][$race] ?? [];
            $merged = array_merge($s, [
                'hp'              => (int)($rs['hp']              ?? $s['hp']              ?? 0),
                'attack'          => (int)($rs['attack']          ?? $s['attack']          ?? 0),
                'defense'         => (int)($rs['defense']         ?? $s['defense']         ?? 0),
                'speed'           => (int)($rs['speed']           ?? $s['speed']           ?? 0),
                // Logistik/Combat-Support (race-overridable)
                'capacity'        => (int)($rs['capacity']        ?? $s['capacity']        ?? 0),
                'capacity_needed' => (int)($rs['capacity_needed'] ?? $s['capacity_needed'] ?? 0),
                'support_carries' => (int)($rs['support_carries'] ?? $s['support_carries'] ?? 0),
                'support_needs'   => (int)($rs['support_needs']   ?? $s['support_needs']   ?? 0),
            ]);
            // block_targets und targets immer aus Basis-Stats
            $merged['block_targets'] = !empty($s['block_targets']) ? $s['block_targets'] : [];
            $merged['targets']       = !empty($s['targets'])       ? $s['targets']       : [];
            $out[$key] = [
                'stats'      => $merged,
                'race_stats' => $def['race_stats'] ?? [],
                'costs'      => $def['costs'] ?? [],
                'score'      => (int)($rs['score'] ?? $def['score'] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * Akkumuliert Schaden einer Angreifer-Flotte auf einen Schaden-Pool —
     * sequentielles Overflow nach Zielprioritäten.
     *
     * Jeder Schützen-Typ feuert seine gesamte AW auf das erste lebende Ziel
     * seiner Prio-Liste. Wenn dessen restlicher HP-Pool aufgebraucht ist,
     * fließt der Rest auf das nächste Ziel. Der HP-Ledger ($targetHpRemaining)
     * wird zwischen Schützen geteilt, damit Schütze B nicht erneut auf ein
     * Ziel feuert, das Schütze A bereits vernichtet hat (kein Overkill).
     *
     * Die Schützen werden in fester Reihenfolge (SHIP_CLASSES + TOWER_CLASSES)
     * abgearbeitet — kleine, schnelle Schiffe zuerst — damit das Ergebnis
     * reproduzierbar ist.
     *
     * @param array $attackerFleet      Schießende Einheiten mit Mengen
     * @param array $targetFleet        Ziel-Mengen (für „existiert noch?"-Check)
     * @param array $raceTT             Rassenspezifischer Techtree (aus buildRaceTT)
     * @param array $efficiency         Wirkungsgrade der Schützen
     * @param float $cmdBonus           Kommandanten-Bonus
     * @param array $blocked            Gelähmte Schützen
     * @param array &$damagePool        Schadenspool (wird akkumuliert)
     * @param array &$targetHpRemaining Restliche HP pro Ziel (wird dekrementiert)
     * @param float $awFactor           Multiplikator auf AW (z.B. Schildreduktion)
     */
    private static function accumulateDamage(
        array  $attackerFleet,
        array  $targetFleet,
        array  $raceTT,
        array  $efficiency,
        float  $cmdBonus,
        array  $blocked,
        array  &$damagePool,
        array  &$targetHpRemaining,
        float  $awFactor = 1.0
    ): void {
        // Schützen-Reihenfolge: Schiffsklassen + Türme. Unbekannte Keys ans Ende.
        $order   = array_merge(self::SHIP_CLASSES, self::TOWER_CLASSES);
        $orderIx = array_flip($order);
        $shooters = array_keys($attackerFleet);
        usort($shooters, fn($a, $b) =>
            ($orderIx[$a] ?? 999) <=> ($orderIx[$b] ?? 999)
        );

        foreach ($shooters as $attShip) {
            $attQty = (int)($attackerFleet[$attShip] ?? 0);
            if ($attQty <= 0) continue;
            $stats   = $raceTT[$attShip]['stats'] ?? [];
            $unitAw  = (float)($stats['attack'] ?? 0);
            $eff     = $efficiency[$attShip] ?? 1.0;
            $active  = max(0, $attQty - ($blocked[$attShip] ?? 0));
            $totalAw = $unitAw * $active * $eff * (1 + $cmdBonus) * $awFactor;
            if ($totalAw <= 0) continue;

            $targets = !empty($stats['targets'])
                ? $stats['targets']
                : (self::TARGETS_DEFAULT[$attShip] ?? []);

            // Kein Prio-Eintrag → gleichmäßig auf vorhandene Ziele (selten,
            // greift praktisch nur bei manuell eingefügten neuen Schiffen).
            if (empty($targets)) {
                $present = [];
                foreach ($targetFleet as $ts => $tq) {
                    if ($tq > 0 && ($targetHpRemaining[$ts] ?? 0) > 0) $present[] = $ts;
                }
                if (empty($present)) continue;
                $perTarget = $totalAw / count($present);
                foreach ($present as $ts) {
                    $damagePool[$ts] = ($damagePool[$ts] ?? 0.0) + $perTarget;
                    $targetHpRemaining[$ts] = max(0.0, ($targetHpRemaining[$ts] ?? 0) - $perTarget);
                }
                continue;
            }

            $remaining = $totalAw;
            foreach ($targets as $t) {
                if ($remaining <= 0) break;
                $tKey = $t['key'] ?? '';
                $tEff = (float)($t['eff'] ?? 1.0);
                if ($tEff <= 0) continue;
                if (($targetFleet[$tKey] ?? 0) <= 0) continue;

                $hpLeft = $targetHpRemaining[$tKey] ?? 0.0;
                if ($hpLeft <= 0) continue;  // bereits durch vorherigen Schützen saturiert

                // AW, die nötig wäre, um den verbliebenen HP-Pool zu vernichten.
                // (tEff < 1 = weniger effizient gegen dieses Ziel → mehr AW pro HP)
                $awForKill  = $hpLeft / $tEff;
                $awApplied  = min($remaining, $awForKill);
                $realDamage = $awApplied * $tEff;

                $damagePool[$tKey]        = ($damagePool[$tKey] ?? 0.0) + $realDamage;
                $targetHpRemaining[$tKey] = max(0.0, $hpLeft - $realDamage);
                $remaining               -= $awApplied;
            }
            // Übrige AW (alle Prio-Ziele saturiert oder fehlen) verpufft.
        }
    }

    /**
     * Wandelt einen Schadenspool in Verluste um.
     * Verlust = min(qty, round(qty * damage / (hp * qty * (1+defBonus))))
     */
    /**
     * Verluste aus Schadenspool mit vorberechnetem HP-Pool (rassengewichtet).
     * $hpPool[$ship] = Summe(hp_per_unit * qty) über alle Gruppen dieser Seite.
     */
    private static function damageToLossesWeighted(
        array $damagePool,
        array $fleet,
        array $hpPool
    ): array {
        $losses = [];
        foreach ($fleet as $ship => $qty) {
            if ($qty <= 0) { $losses[$ship] = 0; continue; }
            $totalHp = max(1.0, $hpPool[$ship] ?? 1.0);
            $dmg     = $damagePool[$ship] ?? 0.0;
            $rate    = min(1.0, $dmg / $totalHp);
            $losses[$ship] = min($qty, (int)round($qty * $rate));
        }
        return $losses;
    }

    private static function damageToLosses(
        array $damagePool,
        array $fleet,
        array $techtree,
        float $defBonus
    ): array {
        $losses = [];
        foreach ($fleet as $ship => $qty) {
            if ($qty <= 0) { $losses[$ship] = 0; continue; }
            $stats   = $techtree[$ship]['stats'] ?? [];
            $unitHp  = max(1, (float)($stats['hp'] ?? 1)) * (1 + $defBonus);
            $totalHp = $unitHp * $qty;
            $dmg     = $damagePool[$ship] ?? 0.0;
            $rate    = min(1.0, $dmg / $totalHp);
            $losses[$ship] = min($qty, (int)round($qty * $rate));
        }
        return $losses;
    }

    private static function calcSurvivors(array $fleet, array $losses): array
    {
        $survivors = [];
        foreach ($fleet as $ship => $qty) {
            $survivors[$ship] = max(0, $qty - ($losses[$ship] ?? 0));
        }
        return $survivors;
    }

    // =========================================================================
    // Wirkungsgrad
    // =========================================================================

    private static function calcEfficiency(array $fleet, array $techtree, array $config = []): array
    {
        $eff = [];
        $smallShips = ['jaeger', 'jagdboot', 'bomber'];
        $bigShips   = ['kreuzer', 'schlachtschiff', 'traeger'];
        foreach ($fleet as $ship => $qty) {
            if ($qty <= 0) { $eff[$ship] = 1.0; continue; }
            if (in_array($ship, $smallShips))  $eff[$ship] = self::smallShipEfficiency($ship, $fleet, $qty, $config, $techtree);
            elseif (in_array($ship, $bigShips)) $eff[$ship] = self::bigShipEfficiency($ship, $fleet, $qty, $config, $techtree);
            else $eff[$ship] = 1.0;
        }
        return $eff;
    }

    /**
     * Liest support_carries / support_needs aus dem (race-resolved) Techtree
     * pro Großschiff. Fallback-Reihenfolge:
     *   1. raceTT[ship]['stats'][$field]
     *   2. $config["wg_..."]  (alte Server-Setting für Backward-Compat)
     *   3. Hard-Default (Original-Werte)
     */
    private static function supportValue(array $raceTT, string $ship, string $field, array $config, int $hardDefault, ?string $legacyCfg = null): int
    {
        $v = (int)($raceTT[$ship]['stats'][$field] ?? 0);
        if ($v > 0) return $v;
        if ($legacyCfg !== null && isset($config[$legacyCfg])) return (int)$config[$legacyCfg];
        return $hardDefault;
    }

    private static function smallShipEfficiency(string $ship, array $fleet, int $qty, array $config = [], array $raceTT = []): float
    {
        $uanz = (int)($config['wg_uanz'] ?? self::UANZ_DEFAULT);

        // Bis zur Freigrenze: 100% Wirkungsgrad
        if ($qty <= $uanz) return 1.0;

        // support_carries pro Großschiff aus raceTT (mit Fallback auf alte wg_*-Configs)
        $uK = self::supportValue($raceTT, 'kreuzer',        'support_carries', $config, self::UMATRIX_DEFAULT[0], 'wg_kreuzer');
        $uS = self::supportValue($raceTT, 'schlachtschiff', 'support_carries', $config, self::UMATRIX_DEFAULT[1], 'wg_schlacht');
        $uT = self::supportValue($raceTT, 'traeger',        'support_carries', $config, self::UMATRIX_DEFAULT[2], 'wg_traeger');

        $exceed = $qty - $uanz;
        $k = (int)($fleet['kreuzer']        ?? 0);
        $s = (int)($fleet['schlachtschiff'] ?? 0);
        $t = (int)($fleet['traeger']        ?? 0);

        // Wirkungsgrad durch Kreuzer + Träger (max 90%)
        $wgrad_n = ($k * $uK + $t * $uT) / $exceed;
        if ($wgrad_n > 0.9) $wgrad_n = 0.9;

        // Wirkungsgrad durch Schlachtschiffe
        $wgrad_s = ($s * $uS) / $exceed;

        $wgrad = $wgrad_n + $wgrad_s;
        if ($wgrad > 1.0)  $wgrad = 1.0;
        elseif ($wgrad < 0.5) $wgrad = 0.5;

        return ($uanz + ($qty - $uanz) * $wgrad) / $qty;
    }

    private static function bigShipEfficiency(string $ship, array $fleet, int $qty, array $config = [], array $raceTT = []): float
    {
        // support_needs pro Großschiff aus raceTT (mit Fallback auf alte wg_sm_*-Configs)
        $smK = self::supportValue($raceTT, 'kreuzer',        'support_needs', $config, self::SMATRIX_DEFAULT[0], 'wg_sm_kreuzer');
        $smS = self::supportValue($raceTT, 'schlachtschiff', 'support_needs', $config, self::SMATRIX_DEFAULT[1], 'wg_sm_schlacht');
        $smT = self::supportValue($raceTT, 'traeger',        'support_needs', $config, self::SMATRIX_DEFAULT[2], 'wg_sm_traeger');

        $jaeger = (int)($fleet['jaeger'] ?? 0);
        $remainingJaeger = $jaeger;

        if ($ship === 'kreuzer') {
            $needed = $smK * $qty;
            if ($remainingJaeger >= $needed) return 1.0;
            return max(0.2, $needed > 0 ? $remainingJaeger / $needed : 1.0);
        }
        if ($ship === 'schlachtschiff') {
            // Kreuzer-Bedarf zuerst abziehen
            $kreuzerBedarf = $smK * (int)($fleet['kreuzer'] ?? 0);
            $remainingJaeger = max(0, $remainingJaeger - $kreuzerBedarf);
            $needed = $smS * $qty;
            if ($remainingJaeger >= $needed) return 1.0;
            return max(0.2, $needed > 0 ? $remainingJaeger / $needed : 1.0);
        }
        if ($ship === 'traeger') {
            // Kreuzer- und Schlachtschiff-Bedarf vorab decken
            $kreuzerBedarf = $smK * (int)($fleet['kreuzer']        ?? 0);
            $schlachtBedarf= $smS * (int)($fleet['schlachtschiff'] ?? 0);
            $remainingJaeger = max(0, $remainingJaeger - $kreuzerBedarf - $schlachtBedarf);
            $needed = $smT * $qty;
            if ($remainingJaeger >= $needed) return 1.0;
            return max(0.2, $needed > 0 ? $remainingJaeger / $needed : 1.0);
        }
        return 1.0;
    }

    // =========================================================================
    // Hilfsfunktionen
    // =========================================================================

    private static function aggregateFleets(array $attackers): array
    {
        $total = [];
        foreach ($attackers as $att) {
            foreach (($att['fleet'] ?? []) as $ship => $qty) {
                $total[$ship] = ($total[$ship] ?? 0) + (int)$qty;
            }
        }
        return $total;
    }

    private static function commanderBonus(array $attackers): float
    {
        if (empty($attackers)) return 0.0;
        return array_sum(array_map(
            fn($a) => self::commanderBonusSingle($a['commander_att'] ?? 0), $attackers
        )) / count($attackers);
    }

    private static function commanderBonusSingle(int $exp): float
    {
        return ((24 - self::fleetLevel($exp)) * 0.4) / 100;
    }

    private static function fleetLevel(int $exp): int
    {
        for ($i = 24; $i >= 0; $i--) {
            if ($exp >= ($i > 0 ? $i * ($i-1) * 30000 + 30000 : 0)) return $i;
        }
        return 0;
    }

    private static function calcPlanetaryShield(array $player, array $buildings, array $config): float
    {
        $base = 0.0; $ext = 0.0;
        foreach ($buildings as $bldg) {
            $type = $bldg['building_type'] ?? $bldg['type'] ?? '';
            $lvl  = (int)($bldg['level'] ?? 1);
            if ($type === 'planetarschild')             $base += (float)($config['planetary_shield_per_level'] ?? 5) * $lvl;
            if ($type === 'planetare_schilderweiterung') $ext  += (float)($config['planetary_shield_ext_per_level'] ?? 3) * $lvl;
        }
        return min((float)($config['planetary_shield_max'] ?? 75), $base + $ext) / 100;
    }

    private static function calcRecycling(array $defLosses, array $towerLosses, array $techtree, array $config): array
    {
        $rate = (float)($config['recyclotron_rate'] ?? 0) / 100;
        if ($rate <= 0) return ['m'=>0,'d'=>0,'i'=>0,'e'=>0,'t'=>0];
        $res = ['m'=>0,'d'=>0,'i'=>0,'e'=>0,'t'=>0];
        foreach (array_merge($defLosses, $towerLosses) as $ship => $qty) {
            if ($qty <= 0) continue;
            $costs = $techtree[$ship]['stats']['costs'] ?? ($techtree[$ship]['costs'] ?? []);
            foreach (['m','d','i','e','t'] as $r) {
                $res[$r] += (int)floor(($costs[$r] ?? 0) * $qty * $rate);
            }
        }
        return $res;
    }

    private static function distributeAttackerLosses(array $attackers, float $lossRate, array $techtree): array
    {
        $result = [];
        foreach ($attackers as $i => $att) {
            $fleet     = $att['fleet'] ?? [];
            $race      = $att['player']['race'] ?? $att['_race'] ?? 'eternal';
            $losses    = self::applyLosses($fleet, $lossRate);
            $survivors = self::calcSurvivors($fleet, $losses);
            $grpTT = self::buildRaceTT($techtree, $race);
            $grpAw = 0.0;
            $grpHp = 0.0;
            foreach ($fleet as $ship => $qty) {
                if ($qty <= 0) continue;
                $st     = $grpTT[$ship]['stats'] ?? [];
                $grpAw += ((float)($st['attack'] ?? 0)) * $qty;
                $grpHp += ((float)($st['hp']     ?? 0)) * $qty;
            }
            $result[$i] = [
                'player_id' => $att['player']['id'] ?? null,
                'losses'    => $losses,
                'survivors' => $survivors,
                'aw'        => $grpAw,
                'total_hp'  => $grpHp,
            ];
        }
        return $result;
    }
}
