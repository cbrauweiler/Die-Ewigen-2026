<?php

namespace DieEwigen\Core;

/**
 * CombatEngine – Kampfberechnung nach dem Original (de_2.0, tickler/kt_systemkampf.php).
 *
 * Ablauf (ein simultaner Einschlag):
 *  1. Werte je Seite und Einheitenklasse zu Pools summieren (rassenspezifisch je Gruppe):
 *       HP  = Stück × hp
 *       AW  = Stück × Wirkungsgrad × attack × (1 + Kommandantenbonus)
 *       EMP = Stück × Wirkungsgrad × emp    × (1 + Kommandantenbonus)
 *  2. EMP-Phase: in Klassenreihenfolge lähmt jede Klasse beider Seiten gegnerischen
 *     ANGRIFFSWERT entlang ihrer `emp_targets`. Gelähmter AW schießt nicht.
 *     Planetare Schilderweiterung des Ziels schwächt die EMP-Wirkung des Angreifers.
 *  3. Feuerphase: in Klassenreihenfolge schießt jede Klasse ihren restlichen AW auf
 *     die gegnerischen HP-Pools entlang ihrer `targets` (beide Seiten feuern mit den
 *     Werten nach der EMP-Phase – Verluste dieser Runde schießen noch mit).
 *  4. Verluste je Klasse = abgerundet Stück × zerstörter HP-Anteil (je Gruppe).
 *     Planetarer Schild senkt die Turmverluste.
 *  5. Sieger: Anteil verlorener HP (Verteidiger inkl. Türme). Wer weniger verliert,
 *     gewinnt – bei Gleichstand der Angreifer (wie im Original).
 *
 * Ziellisten (`targets` / `emp_targets` in techtree_items.stats):
 *   [{key, eff}] – der Reihe nach; `eff` = Anteil der Rest-Feuerkraft (bzw. Rest-EMP),
 *   der beim Ziel ankommt (1 = 100 %). Das entspricht der kumulierten Malus-Kette des
 *   Originals: ein Ziel mit eff 0,6 braucht pro HP 1/0,6 Rest-Feuerkraft. Fehlende Ziele
 *   werden übersprungen, Überschuss fließt zum nächsten Ziel, der Rest verpufft.
 *
 * Feuerverteilung (Server-Option `combat_fire_mode`):
 *   chain  – Original: der Reihe nach, ein nur teilweise getroffenes Ziel beendet das Feuer
 *            der Klasse. Was weiter hinten in der Liste steht, bleibt verschont, solange
 *            die vorderen Ziele nicht ganz zerstört sind (Kanonenfutter schützt die Großen).
 *   spread – anteilig: die Kraft wird auf ALLE vorhandenen Ziele der Liste verteilt,
 *            gewichtet nach Pool × eff (große Ziele und gute Wirkung ziehen mehr Feuer).
 *            Überschuss eines vernichteten Ziels geht an die übrigen. Kanonenfutter in
 *            Masse fängt weiter das meiste ab, nur unverwundbar ist niemand mehr.
 *   Gilt für EMP- und Feuerphase gleichermaßen.
 *
 * Wirkungsgrad (Träger-Support, `support_carries` / `support_needs` je Rasse):
 *   - Jagdboote: bis `wg_uanz` (500) voll; darüber unterstützen Kreuzer/Träger
 *     (max. 90 %) und Schlachtschiffe je `support_carries` Jagdboote, mind. 50 %.
 *   - Kreuzer, dann Schlachtschiffe brauchen je `support_needs` Jäger, mind. 20 %.
 *   - Alle anderen Klassen 100 %.
 */
class CombatEngine
{
    /** Klassenreihenfolge = Reihenfolge in EMP- und Feuerphase (Original-Index 0–9). */
    public const SHIP_CLASSES = [
        'jaeger', 'jagdboot', 'zerstoerer', 'kreuzer', 'schlachtschiff',
        'bomber', 'transmitterschiff', 'traeger', 'frachter', 'titan',
    ];

    /** Verteidigungsanlagen (Original-Index 10–14). */
    public const TOWER_CLASSES = [
        'jaegergarnison', 'raketenturm', 'laserturm', 'autokanonenturm', 'plasmaturm',
    ];

    private const UANZ_DEFAULT = 500;

    public const FIRE_MODES = ['chain' => 'Original (Zielreihenfolge)', 'spread' => 'Anteilig verteilt'];

    /** Fallback, falls im Techtree keine Support-Werte gepflegt sind (Original-Matrizen). */
    private const SUPPORT_DEFAULT = [
        //            Jagdboot-Support (umatrix)            Jäger-Bedarf (smatrix)
        'eternal' => ['carries' => [10, 22, 34], 'needs' => [8, 18]],
        'ishtar'  => ['carries' => [12, 28, 43], 'needs' => [8, 18]],
        'ktharr'  => ['carries' => [6, 14, 26],  'needs' => [7, 14]],
        'ztahara' => ['carries' => [12, 29, 48], 'needs' => [12, 30]],
    ];

    // =========================================================================
    // Öffentliche API
    // =========================================================================

    /**
     * @param array $attackers [{fleet, player:{id,race}, commander_att, _race?}]
     * @param array $defender  {fleet, towers, player:{id,race}, commander_def, buildings, groups?:[{race,fleet,commander_def}]}
     * @param array $config    Server-Config (wg_uanz, defense_bonus, planetary_shield_pct, planetary_shield_ext_pct)
     * @param array $techtree  key => {stats, race_stats, ...}
     */
    public static function resolve(array $attackers, array $defender, array $config, array $techtree): array
    {
        $attackers = array_values($attackers);
        $defRace   = (string)($defender['player']['race'] ?? ($defender['groups'][0]['race'] ?? 'eternal'));
        $defGroups = array_values($defender['groups'] ?? [[
            'race' => $defRace, 'fleet' => $defender['fleet'] ?? [], 'commander_def' => $defender['commander_def'] ?? 0,
        ]]);
        $towers    = array_filter(array_map('intval', $defender['towers'] ?? []), fn($q) => $q > 0);

        $uanz      = (int)($config['wg_uanz'] ?? self::UANZ_DEFAULT);
        $defBonus  = max(0.0, (float)($config['defense_bonus'] ?? 0)) / 100;
        [$psPct, $psextPct] = self::planetaryShield($defender['buildings'] ?? [], $config);
        $spread    = ($config['combat_fire_mode'] ?? 'chain') === 'spread';
        // Rasseneigenschaft „Verluste minimieren“ (Vorlage, z. B. Ishtar): Anteil der
        // zerstörten Schiffe, der gerettet wird – senkt Stückverluste UND zählt bei der
        // Siegerermittlung (gerettete HP gelten als nicht verloren). Nie für Türme.
        $lossRed   = array_map(fn($v) => max(0.0, min(0.9, (float)$v / 100)), (array)($config['race_loss_reduction'] ?? []));

        // ── 1. Einheiten je Seite sammeln ────────────────────────────────────
        // Eintrag: [group, key, qty, hp, aw, emp] – aw/emp inkl. Wirkungsgrad und Bonus
        $attUnits = [];
        foreach ($attackers as $gi => $att) {
            $race  = (string)($att['player']['race'] ?? $att['_race'] ?? 'eternal');
            $fleet = self::cleanFleet($att['fleet'] ?? []);
            $tt    = self::buildRaceTT($techtree, $race);
            $bonus = 1 + self::commanderBonusSingle((int)($att['commander_att'] ?? 0));
            // Allianz-Leitzentralen (Feuroka/Bloroka): additiv zum Kommandantenbonus
            [$aFire, $aEmp] = self::allyBonus($att);
            $eff   = self::calcEfficiency($fleet, $tt, $race, $uanz);
            foreach ($fleet as $k => $q) {
                $s = $tt[$k]['stats'] ?? [];
                $attUnits[] = ['g' => $gi, 'k' => $k, 'q' => $q, 'w' => $eff[$k] ?? 1.0, 'lr' => $lossRed[$race] ?? 0.0,
                    'hp'  => $q * (float)($s['hp'] ?? 0),
                    'aw'  => $q * ($eff[$k] ?? 1.0) * (float)($s['attack'] ?? 0) * ($bonus + $aFire),
                    'emp' => $q * ($eff[$k] ?? 1.0) * (float)($s['emp'] ?? 0) * ($bonus + $aEmp)];
            }
        }
        $defUnits = [];
        foreach ($defGroups as $gi => $grp) {
            $race  = (string)($grp['race'] ?? 'eternal');
            $fleet = self::cleanFleet($grp['fleet'] ?? []);
            $tt    = self::buildRaceTT($techtree, $race);
            $bonus = 1 + self::commanderBonusSingle((int)($grp['commander_def'] ?? 0));
            // Mehrere Flotten eines Spielers in einer Gruppe (Ziel daheim): jede mit eigenem
            // Kommandanten → Bonus je Klasse nach Stückzahl gewichtet (Original: je Flotte).
            $partBonus = self::partBonus($grp['parts'] ?? []);
            [$aFire, $aEmp] = self::allyBonus($grp);
            $eff   = self::calcEfficiency($fleet, $tt, $race, $uanz);
            foreach ($fleet as $k => $q) {
                $s = $tt[$k]['stats'] ?? [];
                $b = $partBonus[$k] ?? $bonus;
                $defUnits[] = ['g' => $gi, 'k' => $k, 'q' => $q, 'w' => $eff[$k] ?? 1.0, 'lr' => $lossRed[$race] ?? 0.0,
                    'hp'  => $q * (float)($s['hp'] ?? 0) * (1 + $defBonus),
                    'aw'  => $q * ($eff[$k] ?? 1.0) * (float)($s['attack'] ?? 0) * ($b + $aFire),
                    'emp' => $q * ($eff[$k] ?? 1.0) * (float)($s['emp'] ?? 0) * ($b + $aEmp)];
            }
        }
        // Türme gehören dem Ziel: dessen Rasse und eigene Turmerfahrung (Original defenseexp)
        $towerTT    = self::buildRaceTT($techtree, $defRace);
        $towerBonus = 1 + self::commanderBonusSingle((int)($defender['tower_xp'] ?? $defender['commander_def'] ?? 0));
        $towerUnits = [];
        foreach ($towers as $k => $q) {
            $s = $towerTT[$k]['stats'] ?? [];
            $towerUnits[$k] = ['k' => $k, 'q' => $q,
                'hp'  => $q * (float)($s['hp'] ?? 0) * (1 + $defBonus),
                'aw'  => $q * (float)($s['attack'] ?? 0) * $towerBonus,
                'emp' => $q * (float)($s['emp'] ?? 0) * $towerBonus];
        }

        // ── 2. Pools je Klasse ───────────────────────────────────────────────
        $pool = fn(array $units, string $f) => array_reduce($units,
            function ($c, $u) use ($f) { $c[$u['k']] = ($c[$u['k']] ?? 0.0) + $u[$f]; return $c; }, []);
        $aHp = $pool($attUnits, 'hp');  $aAw = $pool($attUnits, 'aw');  $aEmp = $pool($attUnits, 'emp');
        $dHp = $pool($defUnits, 'hp');  $dAw = $pool($defUnits, 'aw');  $dEmp = $pool($defUnits, 'emp');
        foreach ($towerUnits as $k => $t) { $dHp[$k] = $t['hp']; $dAw[$k] = $t['aw']; $dEmp[$k] = $t['emp']; }

        $order = self::classOrder($techtree, array_keys($aHp + $dHp));

        // Ablauf für „Kampf abspielen“ (Original kt_systemkampf $kb_ablauf): je Schuss
        // [Phase e|f, Seite a|v, Schützenklasse, Zielklasse, Anteil in % der Zielklasse]
        // – EMP vom Angriffswert, Feuer von den HP, jeweils vom Wert vor dem Kampf.
        // Reine Mitschrift aus der Pool-Differenz, ändert die Rechnung nicht.
        $replay = [];
        $rec = function (string $ph, string $side, string $from, array $before, array $after, array $total) use (&$replay): void {
            foreach ($before as $t => $v) {
                $d = $v - ($after[$t] ?? 0);
                $pct = ($total[$t] ?? 0) > 0 ? round($d * 100 / $total[$t], 1) : 0;
                if ($pct >= 0.1) $replay[] = [$ph, $side, $from, $t, $pct];
            }
        };

        // ── 3. EMP-Phase: lähmt Angriffswert ─────────────────────────────────
        $aAwRest = $aAw; $dAwRest = $dAw;
        foreach ($order as $k) {
            if (($aEmp[$k] ?? 0) > 0) {
                $b = $dAwRest;
                self::fire($aEmp[$k], self::targetList($techtree, $k, 'emp_targets'), $dAwRest, $psextPct / 100, $spread);
                $rec('e', 'a', $k, $b, $dAwRest, $dAw);
            }
            if (($dEmp[$k] ?? 0) > 0) {
                $b = $aAwRest;
                self::fire($dEmp[$k], self::targetList($techtree, $k, 'emp_targets'), $aAwRest, 0.0, $spread);
                $rec('e', 'v', $k, $b, $aAwRest, $aAw);
            }
        }

        // ── 4. Feuerphase: zerstört HP ───────────────────────────────────────
        $aHpRest = $aHp; $dHpRest = $dHp;
        foreach ($order as $k) {
            if (($aAwRest[$k] ?? 0) > 0) {
                $b = $dHpRest;
                self::fire($aAwRest[$k], self::targetList($techtree, $k, 'targets'), $dHpRest, 0.0, $spread);
                $rec('f', 'a', $k, $b, $dHpRest, $dHp);
            }
            if (($dAwRest[$k] ?? 0) > 0) {
                $b = $aHpRest;
                self::fire($dAwRest[$k], self::targetList($techtree, $k, 'targets'), $aHpRest, 0.0, $spread);
                $rec('f', 'v', $k, $b, $aHpRest, $aHp);
            }
        }

        // ── 5. Ergebnisse je Gruppe ──────────────────────────────────────────
        $share = fn(array $total, array $rest, string $k) =>
            ($total[$k] ?? 0) > 0 ? max(0.0, min(1.0, ($total[$k] - ($rest[$k] ?? 0)) / $total[$k])) : 0.0;

        $perAtt = [];
        foreach ($attackers as $gi => $att) {
            $perAtt[$gi] = ['player_id' => $att['player']['id'] ?? null, 'fleet' => self::cleanFleet($att['fleet'] ?? []),
                            'losses' => [], 'survivors' => [], 'blocked' => [], 'aw' => 0.0, 'total_hp' => 0.0, 'efficiency' => []];
        }
        foreach ($attUnits as $u) {
            $lost = self::floorQ($u['q'] * $share($aHp, $aHpRest, $u['k']) * (1 - $u['lr']));
            $blk  = self::floorQ($u['q'] * $share($aAw, $aAwRest, $u['k']));
            $p = &$perAtt[$u['g']];
            $p['losses'][$u['k']]     = $lost;
            $p['survivors'][$u['k']]  = $u['q'] - $lost;
            $p['blocked'][$u['k']]    = $blk;
            $p['efficiency'][$u['k']] = round($u['w'], 4);
            $p['aw'] += $u['aw'];
            $p['total_hp'] += $u['hp'];
            unset($p);
        }
        $perDef = [];
        foreach ($defGroups as $gi => $grp) {
            $perDef[$gi] = ['player_id' => $grp['player_id'] ?? null, 'race' => $grp['race'] ?? 'eternal',
                            'fleet' => self::cleanFleet($grp['fleet'] ?? []),
                            'losses' => [], 'survivors' => [], 'blocked' => [], 'aw' => 0.0, 'total_hp' => 0.0, 'efficiency' => []];
        }
        foreach ($defUnits as $u) {
            $lost = self::floorQ($u['q'] * $share($dHp, $dHpRest, $u['k']) * (1 - $u['lr']));
            $blk  = self::floorQ($u['q'] * $share($dAw, $dAwRest, $u['k']));
            $p = &$perDef[$u['g']];
            $p['losses'][$u['k']]     = $lost;
            $p['survivors'][$u['k']]  = $u['q'] - $lost;
            $p['blocked'][$u['k']]    = $blk;
            $p['efficiency'][$u['k']] = round($u['w'], 4);
            $p['aw'] += $u['aw'];
            $p['total_hp'] += $u['hp'];
            unset($p);
        }
        $towerLosses = []; $towerSurv = []; $towerBlocked = []; $towerAw = 0.0; $towerHp = 0.0;
        foreach ($towerUnits as $k => $t) {
            $lost = self::floorQ($t['q'] * $share($dHp, $dHpRest, $k));
            if ($psPct > 0) $lost = (int)floor($lost - $lost / 100 * $psPct);   // Planetarer Schild
            $towerLosses[$k]  = $lost;
            $towerSurv[$k]    = $t['q'] - $lost;
            $towerBlocked[$k] = self::floorQ($t['q'] * $share($dAw, $dAwRest, $k));
            $towerAw += $t['aw'];
            $towerHp += $t['hp'];
        }

        // Summen über alle Gruppen
        $sum = function (array $groups, string $f): array {
            $out = [];
            foreach ($groups as $g) foreach ($g[$f] as $k => $v) $out[$k] = ($out[$k] ?? 0) + $v;
            return $out;
        };
        $attFleet = $sum($perAtt, 'fleet');   $defFleet = $sum($perDef, 'fleet');
        $attLoss  = $sum($perAtt, 'losses');  $defLoss  = $sum($perDef, 'losses');
        $attBlk   = $sum($perAtt, 'blocked'); $defBlk   = $sum($perDef, 'blocked');

        // ── 6. Sieger: Anteil verlorener HP (Original: zra >= zrd → Angreifer) ─
        // Gerettete HP (Verluste minimieren) zählen nicht als verloren
        $saved = function (array $units, array $hp, array $rest) use ($share): float {
            $s = 0.0;
            foreach ($units as $u) if ($u['lr'] > 0) $s += $u['hp'] * $share($hp, $rest, $u['k']) * $u['lr'];
            return $s;
        };
        $aAll  = array_sum($aHp);  $aLost = max(1e-6, $aAll - array_sum($aHpRest) - $saved($attUnits, $aHp, $aHpRest));
        $dAll  = array_sum($dHp);  $dLost = max(1e-6, $dAll - array_sum($dHpRest) - $saved($defUnits, $dHp, $dHpRest));
        $outcome = ($aAll / $aLost) >= ($dAll / $dLost) ? 'attacker_wins' : 'defender_wins';

        $shipHpLoss = function (array $hp, array $rest, array $keys): float {
            $all = 0.0; $left = 0.0;
            foreach ($keys as $k) { $all += $hp[$k] ?? 0; $left += $rest[$k] ?? 0; }
            return $all > 0 ? round((1 - $left / $all) * 100, 2) : 0.0;
        };
        $attLossRate   = $shipHpLoss($aHp, $aHpRest, array_keys($aHp));
        $defLossRate   = $shipHpLoss($dHp, $dHpRest, array_keys($defFleet));
        $towerLossRate = $shipHpLoss($dHp, $dHpRest, array_keys($towerUnits));
        foreach ($perAtt as &$p) $p['loss_rate'] = $attLossRate;
        unset($p);
        foreach ($perDef as &$p) $p['loss_rate'] = $defLossRate;
        unset($p);

        $weightedEff = function (array $groups): array {
            $num = []; $den = [];
            foreach ($groups as $g) foreach ($g['efficiency'] as $k => $w) {
                $num[$k] = ($num[$k] ?? 0) + $w * $g['fleet'][$k];
                $den[$k] = ($den[$k] ?? 0) + $g['fleet'][$k];
            }
            return array_map(fn($k) => round($num[$k] / max(1, $den[$k]), 4), array_combine(array_keys($num), array_keys($num)));
        };

        return [
            'outcome'  => $outcome,
            'replay'   => $replay,
            'attacker' => [
                'fleet_before' => $attFleet,
                'losses'       => $attLoss,
                'survivors'    => self::calcSurvivors($attFleet, $attLoss),
                'blocked'      => $attBlk,                 // eigene, vom Verteidiger gelähmte Schiffe
                'aw'           => (int)round(array_sum($aAw)),
                'bw'           => (int)round(array_sum($aEmp)),
                'efficiency'   => $weightedEff($perAtt),
                'cmd_bonus'    => self::commanderBonus($attackers),
                'loss_rate'    => $attLossRate,            // % verlorene HP
                'total_hp'     => (int)round($aAll),
            ],
            'defender' => [
                'fleet_before'    => $defFleet,
                'towers_before'   => $towers,
                'losses'          => $defLoss,
                'tower_losses'    => $towerLosses,
                'survivors'       => self::calcSurvivors($defFleet, $defLoss),
                'tower_survivors' => $towerSurv,
                'blocked'         => $defBlk + $towerBlocked,   // eigene, vom Angreifer gelähmte Einheiten
                'aw'              => (int)round(array_sum($dAw) - $towerAw),
                'bw'              => (int)round(array_sum($dEmp)),
                'tower_aw'        => (int)round($towerAw),
                'tower_bw'        => (int)round(array_sum(array_column($towerUnits, 'emp'))),
                'efficiency'      => $weightedEff($perDef),
                'cmd_bonus'       => self::commanderBonusSingle((int)($defender['commander_def'] ?? 0)),
                'loss_rate'       => $defLossRate,
                'tower_loss_rate' => $towerLossRate,
                'hp_loss_rate'    => round((1 - array_sum($dHpRest) / max(1e-6, $dAll)) * 100, 2),
                'shield_bonus'    => $psPct,               // Planetarer Schild: −% Turmverluste
                'shield_ext'      => $psextPct,            // Planetare Schilderweiterung: −% gegnerische EMP-Wirkung
                'defense_bonus'   => round($defBonus * 100, 2),
                'recycled'        => ['m' => 0, 'd' => 0, 'i' => 0, 'e' => 0, 't' => 0],  // berechnet kt.php
                'total_hp'        => (int)round($dAll),
            ],
            'per_attacker' => $perAtt,
            'per_defender' => $perDef,
        ];
    }

    /** Simulator-Einstiegspunkt (ohne vollständige Spieler-Objekte). */
    public static function simulate(
        array $attFleet, array $defFleet, array $defTowers,
        array $config, array $techtree,
        int $attCmdExp = 0, int $defCmdExp = 0, array $defBuildings = []
    ): array {
        return self::resolve(
            [['fleet' => $attFleet, 'player' => ['id' => 0], 'commander_att' => $attCmdExp]],
            ['fleet' => $defFleet, 'towers' => $defTowers, 'player' => ['id' => 0],
             'commander_def' => $defCmdExp, 'buildings' => $defBuildings],
            $config, $techtree
        );
    }

    /**
     * Verteilt Mengen (Typ => Anzahl über alle Gruppen) anteilig nach Stückzahl auf
     * die Gruppen, die den Typ einsetzen (Größter-Rest-Verfahren), gedeckelt auf das
     * jeweils Eingesetzte. Schlüssel der Rückgabe = Schlüssel von $fleets.
     *
     * @param array<string,int>                  $total  Typ => Anzahl gesamt
     * @param array<array-key,array<string,int>> $fleets Gruppe => (Typ => eingesetzt)
     * @return array<array-key,array<string,int>>         Gruppe => (Typ => Anteil)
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
    // Kern: eine Klasse feuert (EMP oder Waffen) entlang ihrer Zielliste
    // =========================================================================

    /**
     * $power  = Rest-Feuerkraft der Klasse (roh, vor Ziel-Effektivität)
     * $list   = [{key, eff}] in Reihenfolge
     * $pools  = gegnerische Pools (AW bei EMP, HP bei Waffen) – werden verringert
     * $absorb = Anteil, den das Ziel abfängt (Planetare Schilderweiterung, nur EMP des Angreifers)
     *
     * Wie im Original: reicht die Kraft für das ganze Ziel, wird es geleert und die
     * Kraft läuft weiter; sonst wird das Ziel teilweise getroffen und die Klasse ist fertig.
     * $spread = anteilige Verteilung (siehe Klassenkommentar, fireSpread).
     */
    private static function fire(float $power, array $list, array &$pools, float $absorb, bool $spread = false): void
    {
        if ($spread) { self::fireSpread($power, $list, $pools, $absorb); return; }
        foreach ($list as $t) {
            if ($power <= 0) return;
            $key = (string)($t['key'] ?? '');
            $eff = (float)($t['eff'] ?? 1);
            if ($eff <= 0 || $key === '') continue;
            $target = $pools[$key] ?? 0.0;
            $hit    = $power * $eff;                     // Kraft, die beim Ziel ankommt
            if ($hit * (1 - $absorb) >= $target) {
                if ($target <= 0) continue;              // Klasse nicht (mehr) vorhanden
                $pools[$key] = 0.0;
                $power -= $target / $eff;
            } else {
                $pools[$key] = $target - $hit * (1 - $absorb);
                return;
            }
        }
    }

    /**
     * Anteilige Verteilung: Rohkraft je Ziel ∝ Pool × eff. Ziele, die ihr Anteil schon
     * vernichtet, werden geleert und der übrige Anteil in der nächsten Runde neu verteilt
     * (höchstens so viele Runden wie Ziele). Ein Ziel, das nur in der Liste steht, aber
     * nicht vorhanden ist, bekommt nichts.
     */
    private static function fireSpread(float $power, array $list, array &$pools, float $absorb): void
    {
        $eff = [];
        foreach ($list as $t) {
            $key = (string)($t['key'] ?? ''); $e = (float)($t['eff'] ?? 1);
            if ($key !== '' && $e > 0 && !isset($eff[$key])) $eff[$key] = $e * (1 - $absorb);
        }
        for ($round = 0; $round <= count($eff) && $power > 1e-9; $round++) {
            $live = array_filter($eff, fn($e, $k) => ($pools[$k] ?? 0) > 0, ARRAY_FILTER_USE_BOTH);
            if (!$live) return;
            $wSum = 0.0;
            foreach ($live as $k => $e) $wSum += $pools[$k] * $e;
            if ($wSum <= 0) return;
            $killed = false; $left = 0.0;
            foreach ($live as $k => $e) {
                $raw = $power * $pools[$k] * $e / $wSum;   // Rohkraft für dieses Ziel
                $hit = $raw * $e;
                if ($hit >= $pools[$k]) {
                    $left += $raw - $pools[$k] / $e;        // ungenutzte Rohkraft zurück
                    $pools[$k] = 0.0;
                    $killed = true;
                } else {
                    $pools[$k] -= $hit;
                }
            }
            if (!$killed) return;
            $power = $left;
        }
    }

    /** Zielliste einer Klasse; unterstützt das alte Format block_targets [{target, efficiency%}]. */
    private static function targetList(array $techtree, string $key, string $field): array
    {
        $s = $techtree[$key]['stats'] ?? [];
        if (!empty($s[$field]) && is_array($s[$field])) {
            return array_values(array_filter(array_map(fn($t) => [
                'key' => (string)($t['key'] ?? $t['target'] ?? ''),
                'eff' => isset($t['eff']) ? (float)$t['eff'] : (float)($t['efficiency'] ?? 100) / 100,
            ], $s[$field]), fn($t) => $t['key'] !== ''));
        }
        if ($field === 'emp_targets' && !empty($s['block_targets'])) {
            return self::targetList(['x' => ['stats' => ['emp_targets' => $s['block_targets']]]], 'x', 'emp_targets');
        }
        if ($field === 'targets') {
            // Keine Liste gepflegt → alle Einheiten gleichrangig (Schiffe, dann Türme)
            return array_map(fn($k) => ['key' => $k, 'eff' => 1.0], array_merge(self::SHIP_CLASSES, self::TOWER_CLASSES));
        }
        return [];
    }

    /** Feste Klassenreihenfolge; unbekannte (selbst angelegte) Klassen danach in Techtree-Reihenfolge. */
    private static function classOrder(array $techtree, array $present): array
    {
        $order = array_merge(self::SHIP_CLASSES, self::TOWER_CLASSES);
        foreach (array_keys($techtree) as $k) if (!in_array($k, $order, true)) $order[] = $k;
        foreach ($present as $k) if (!in_array($k, $order, true)) $order[] = $k;
        return $order;
    }

    // =========================================================================
    // Wirkungsgrad
    // =========================================================================

    /** @return array<string,float> Wirkungsgrad je Klasse (nur Jagdboote, Kreuzer, Schlachtschiffe < 1 möglich) */
    private static function calcEfficiency(array $fleet, array $raceTT, string $race, int $uanz): array
    {
        $eff = array_fill_keys(array_keys($fleet), 1.0);
        $j = (int)($fleet['jaeger'] ?? 0);
        $b = (int)($fleet['jagdboot'] ?? 0);
        $k = (int)($fleet['kreuzer'] ?? 0);
        $s = (int)($fleet['schlachtschiff'] ?? 0);
        $t = (int)($fleet['traeger'] ?? 0);

        // Jagdboote brauchen ab der Freigrenze Support durch Großkampfschiffe
        if ($b > 0 && $b > $uanz) {
            $uK = self::support($raceTT, $race, 'kreuzer',        'support_carries');
            $uS = self::support($raceTT, $race, 'schlachtschiff', 'support_carries');
            $uT = self::support($raceTT, $race, 'traeger',        'support_carries');
            $n  = min(0.9, ($k * $uK + $t * $uT) / ($b - $uanz));
            $w  = max(0.5, min(1.0, $n + ($s * $uS) / ($b - $uanz)));
            if ($w < 1.0) $eff['jagdboot'] = ($uanz + ($b - $uanz) * $w) / $b;
        }

        // Kreuzer, danach Schlachtschiffe brauchen Jäger
        $nK = self::support($raceTT, $race, 'kreuzer',        'support_needs');
        $nS = self::support($raceTT, $race, 'schlachtschiff', 'support_needs');
        if ($k > 0 && $nK > 0) {
            if ($j >= $nK * $k) { $j -= $nK * $k; }
            else { $eff['kreuzer'] = max(0.2, $j / ($nK * $k)); $j = 0; }
        }
        if ($s > 0 && $nS > 0 && $j < $nS * $s) {
            $eff['schlachtschiff'] = max(0.2, $j / ($nS * $s));
        }
        return $eff;
    }

    /** Support-Wert aus dem rassenspezifischen Techtree, sonst Original-Default. */
    private static function support(array $raceTT, string $race, string $ship, string $field): float
    {
        $v = $raceTT[$ship]['stats'][$field] ?? null;
        if ($v !== null && $v !== '') return (float)$v;
        $d   = self::SUPPORT_DEFAULT[$race] ?? self::SUPPORT_DEFAULT['eternal'];
        $idx = ['kreuzer' => 0, 'schlachtschiff' => 1, 'traeger' => 2][$ship] ?? null;
        if ($idx === null) return 0.0;
        return $field === 'support_carries' ? (float)$d['carries'][$idx] : (float)($d['needs'][$idx] ?? 0);
    }

    // =========================================================================
    // Hilfsfunktionen
    // =========================================================================

    /**
     * Rassenspezifischer Techtree: race_stats[race] überschreibt die Basiswerte.
     * Ziellisten (targets, emp_targets) kommen immer aus den Basis-Stats.
     * `defense` ist der frühere Name von `emp` (Lähmkraft) und wird noch gelesen.
     */
    private static function buildRaceTT(array $techtree, string $race): array
    {
        $out = [];
        foreach ($techtree as $key => $def) {
            $s  = $def['stats'] ?? [];
            $rs = $def['race_stats'][$race] ?? [];
            $pick = fn(string $f, ?string $old = null) =>
                $rs[$f] ?? ($old !== null ? ($rs[$old] ?? null) : null) ?? $s[$f] ?? ($old !== null ? ($s[$old] ?? null) : null);
            $merged = $s;
            $merged['hp']     = (float)($pick('hp') ?? 0);
            $merged['attack'] = (float)($pick('attack') ?? 0);
            $merged['emp']    = (float)($pick('emp', 'defense') ?? 0);
            foreach (['speed', 'capacity', 'capacity_needed'] as $f) $merged[$f] = (int)($pick($f) ?? 0);
            foreach (['support_carries', 'support_needs'] as $f) {
                $v = $pick($f);
                $merged[$f] = ($v === null || $v === '') ? null : (float)$v;
            }
            $out[$key] = ['stats' => $merged, 'race_stats' => $def['race_stats'] ?? [], 'costs' => $def['costs'] ?? []];
        }
        return $out;
    }

    private static function cleanFleet(array $fleet): array
    {
        $out = [];
        foreach ($fleet as $k => $q) if ((int)$q > 0) $out[(string)$k] = (int)$q;
        return $out;
    }

    /** Abrunden mit Toleranz gegen Fließkomma-Rauschen (0,9999999 → 1). */
    private static function floorQ(float $v): int
    {
        return (int)floor($v + 1e-9);
    }

    private static function calcSurvivors(array $fleet, array $losses): array
    {
        $out = [];
        foreach ($fleet as $k => $q) $out[$k] = max(0, $q - ($losses[$k] ?? 0));
        return $out;
    }

    /**
     * Planetarer Schild (−% Turmverluste) und Planetare Schilderweiterung
     * (−% EMP-Wirkung des Angreifers) des Ziels. Original: 10 % bzw. 5 %.
     * @return array{0: float, 1: float}
     */
    private static function planetaryShield(array $buildings, array $config): array
    {
        $ps = 0.0; $ext = 0.0;
        foreach ($buildings as $b) {
            $type = $b['building_type'] ?? $b['type'] ?? '';
            if ((int)($b['level'] ?? 1) < 1) continue;
            if ($type === 'planetarer_schild')           $ps  = (float)($config['planetary_shield_pct'] ?? 10);
            if ($type === 'planetare_schilderweiterung') $ext = (float)($config['planetary_shield_ext_pct'] ?? 5);
        }
        return [max(0.0, min(100.0, $ps)), max(0.0, min(100.0, $ext))];
    }

    private static function commanderBonus(array $attackers): float
    {
        if (empty($attackers)) return 0.0;
        return array_sum(array_map(fn($a) => self::commanderBonusSingle((int)($a['commander_att'] ?? 0)), $attackers))
             / count($attackers);
    }

    /** Original: (24 − Flottenstufe) × 0,4 % – ohne Erfahrung 0 %, höchstens 9,2 % (Core\Commander). */
    private static function commanderBonusSingle(int $exp): float
    {
        return Commander::bonus($exp);
    }

    /** Allianz-Leitzentralen einer Seite/Gruppe: [Feuer, EMP] als Anteil (0.05 = +5 %), je max. 50 %. */
    private static function allyBonus(array $side): array
    {
        return [max(0.0, min(0.5, (float)($side['ally_fire'] ?? 0))), max(0.0, min(0.5, (float)($side['ally_emp'] ?? 0)))];
    }

    /** [key => 1 + gewichteter Bonus] aus [['fleet' => [...], 'commander_def' => xp], …]. */
    private static function partBonus(array $parts): array
    {
        $qty = []; $sum = [];
        foreach ($parts as $p) {
            $b = 1 + self::commanderBonusSingle((int)($p['commander_def'] ?? 0));
            foreach (self::cleanFleet($p['fleet'] ?? []) as $k => $q) {
                $qty[$k] = ($qty[$k] ?? 0) + $q;
                $sum[$k] = ($sum[$k] ?? 0.0) + $q * $b;
            }
        }
        $out = [];
        foreach ($qty as $k => $q) if ($q > 0) $out[$k] = $sum[$k] / $q;
        return $out;
    }
}
