<?php

namespace DieEwigen\Core;

class BattleReportRenderer
{
    private const RACE_COLORS = [
        'eternal' => '#4a9eff',
        'ishtar'  => '#8899aa',
        'ktharr'  => '#e05252',
        'ztahara' => '#4caf50',
    ];
    private const RACE_LABELS = [
        'eternal' => 'Ewiger',
        'ishtar'  => 'Ishtar',
        'ktharr'  => "K'Tharr",
        'ztahara' => "Z'tah-ara",
    ];
    private const RACE_SHORT = [
        'eternal' => 'E',
        'ishtar'  => 'I',
        'ktharr'  => 'K',
        'ztahara' => 'Z',
    ];
    private const RACE_ORDER = ['eternal', 'ishtar', 'ktharr', 'ztahara'];

    public static function render(array $data, bool $compact = true, ?\DieEwigen\Core\Database $db = null): string
    {
        // Neues Format: 'attackers' (Array), Fallback: altes 'attacker' (Singular)
        $attGroups = $data['attackers'] ?? (isset($data['attacker']) ? [$data['attacker']] : []);
        $def      = $data['defender']          ?? [];
        $outcome  = $data['outcome']           ?? 'defender_wins';
        $stolen   = (int)($data['collectors_stolen'] ?? 0);
        $snap     = $data['techtree_snapshot'] ?? [];

        $defGroups = $def['groups'] ?? [[
            'race'         => $def['race']         ?? 'eternal',
            'fleet_before' => $def['fleet_before'] ?? [],
            'player_name'  => $def['player_name']  ?? '',
            'coord'        => $def['coord']         ?? null,
            'player_id'    => $def['player_id']     ?? null,
        ]];

        // Koordinaten nachladen wenn fehlen und DB verfügbar
        if ($db) {
            $loadCoord = function(?int $pid) use ($db): string {
                if (!$pid) return '?:?';
                try {
                    $c = $db->fetchOne(
                        "SELECT sec.number AS s, sys.system_number AS n
                         FROM systems sys JOIN sectors sec ON sec.id=sys.sector_id
                         WHERE sys.player_id=?", [$pid]
                    );
                    return $c ? $c['s'] . ':' . $c['n'] : '?:?';
                } catch (\Throwable $e) { return '?:?'; }
            };
            foreach ($attGroups as &$ag) {
                if (empty($ag['coord']) || $ag['coord'] === '?:?') {
                    $ag['coord'] = $loadCoord($ag['player_id'] ?? null);
                }
            }
            unset($ag);
            foreach ($defGroups as &$grp) {
                if (empty($grp['coord']) || $grp['coord'] === '?:?') {
                    $grp['coord'] = $loadCoord($grp['player_id'] ?? null);
                }
            }
            unset($grp);
        }

        $ocColor = match($outcome) {
            'attacker_wins'      => '#e05252',
            'mutual_destruction' => '#f0b429',
            default              => '#4a9eff',
        };
        $ocIcon = match($outcome) {
            'attacker_wins'      => '⚔',
            'mutual_destruction' => '💀',
            default              => '🛡',
        };
        $ocText = match($outcome) {
            'attacker_wins'      => 'Angreifer siegt',
            'mutual_destruction' => 'Gegenseitige Vernichtung',
            default              => 'Verteidiger hält stand',
        };

        // Schiffsklassen aus Snapshot
        $shipKeys = array_keys(array_filter($snap, fn($d) => ($d['category'] ?? '') === 'ships'));

        // Koordinaten-Badge-Hilfsfunktion
        $coordBadge = function(string $race, string $coord, string $playerName): string {
            $col   = self::RACE_COLORS[$race]  ?? '#888';
            $short = self::RACE_SHORT[$race]   ?? '?';
            $c = htmlspecialchars($coord);
            $n = htmlspecialchars($playerName);
            return "<span style='white-space:nowrap;'>"
                . "<span style='color:#7a8aaa;font-size:0.85em;'>{$c}</span> "
                . "<span style='color:#ccc;'>({$n})</span> "
                . "<span style='color:{$col};font-weight:700;font-size:0.9em;'>[{$short}]</span>"
                . "</span>";
        };

        $css = "
.br{background:#0b1120;color:#c8d4e8;font-size:0.82em;line-height:1.5;border-radius:6px;overflow:hidden;}
.br-oc{padding:7px 14px;font-weight:700;font-size:1.05em;border-bottom:2px solid;display:flex;align-items:center;gap:6px;}
.br-hgrid{display:grid;grid-template-columns:1fr 1fr;border-bottom:1px solid #1a2845;background:#0d1525;}
.br-hcell{padding:6px 12px;}
.br-hlbl{font-size:0.72em;color:#7a8aaa;text-transform:uppercase;letter-spacing:.05em;margin-bottom:3px;}
.br-stolen{padding:3px 12px;background:#e0525218;color:#e05252;font-size:0.82em;border-bottom:1px solid #1a2845;}
.br-sections{overflow-x:auto;}
.br-rs{display:grid;grid-template-columns:1fr 1fr;min-width:480px;border-top:2px solid;}
.br-side{padding:4px 6px;background:#0b1120;}
.br-sh{display:flex;align-items:baseline;gap:4px;padding:4px 6px;border-radius:3px;margin-bottom:3px;flex-wrap:wrap;}
.br-sname{font-weight:700;font-size:0.95em;}
.br-sstats{margin-left:auto;font-size:0.72em;color:#aaa;white-space:nowrap;}
.br-tbl{width:100%;border-collapse:collapse;font-size:0.82em;}
.br-tbl th{padding:2px 6px;color:#7a8aaa;font-weight:400;font-size:0.82em;border-bottom:1px solid #1a2640;white-space:nowrap;background:#0d1525;}
.br-tbl th:first-child{text-align:left;}
.br-tbl th:not(:first-child){text-align:right;}
.br-tbl td{padding:2px 6px;border-bottom:1px solid #101825;}
.br-tbl td:first-child{text-align:left;}
.br-tbl td:not(:first-child){text-align:right;}
.br-dim{opacity:0.28;}
.c-lost{color:#e05252;font-weight:600;}
.c-surv{color:#4caf50;}
.c-zero{color:#2a3a50;}
.br-tot{font-weight:700;border-top:1px solid #1a2845!important;background:#0d1525;}
.br-rec{padding:4px 12px;font-size:0.8em;color:#f0b429;border-top:1px solid #1a2845;background:#0d1525;}
.br-legend{padding:4px 12px;font-size:0.72em;color:#566a8a;border-top:1px solid #1a2845;background:#0d1525;}
        ";

        $b = "<style>{$css}</style><div class='br'>";

        // Outcome
        $b .= "<div class='br-oc' style='color:{$ocColor};border-color:{$ocColor};background:{$ocColor}10;'>"
            . "<span>{$ocIcon}</span><span>{$ocText}</span></div>";

        // Kopfzeile Angreifer | Verteidiger
        $b .= "<div class='br-hgrid'>";

        // Angreifer
        $b .= "<div class='br-hcell' style='border-right:1px solid #1e2d50;'>";
        $b .= "<div class='br-hlbl'>⚔ Angreifer</div>";
        $attParts = [];
        foreach ($attGroups as $ag) {
            $attParts[] = $coordBadge($ag['race'] ?? 'eternal', $ag['coord'] ?? '?:?', $ag['player_name'] ?? '—');
        }
        $b .= "<div>" . implode(', ', $attParts) . "</div>";
        $b .= "</div>";

        // Verteidiger
        $b .= "<div class='br-hcell'>";
        $b .= "<div class='br-hlbl'>🛡 Verteidiger</div>";
        $defParts = [];
        foreach ($defGroups as $grp) {
            $defParts[] = $coordBadge($grp['race'] ?? 'eternal', $grp['coord'] ?? '?:?', $grp['player_name'] ?? '—');
        }
        $b .= "<div>" . implode(', ', $defParts) . "</div>";
        $b .= "</div></div>";

        if ($stolen > 0) {
            $b .= "<div class='br-stolen'>⚠ " . number_format($stolen) . " Kollektoren gestohlen</div>";
        }

        // Angreifer nach Rasse gruppieren (analog zu defRaceFleet)
        $attRaceFleet = [];
        foreach ($attGroups as $ag) {
            $r     = $ag['race'] ?? 'eternal';
            $fleet = $ag['fleet_before'] ?? [];
            if (!isset($attRaceFleet[$r])) {
                $attRaceFleet[$r] = ['fleet'=>[],'losses'=>[],'surv'=>[],'blk'=>[],'aw'=>0.0,'hp'=>0.0,'lr'=>0.0];
            }
            if (isset($ag['blocked_own'])) {
                foreach ($fleet as $k => $q) {
                    $attRaceFleet[$r]['blkOwn'][$k] = ($attRaceFleet[$r]['blkOwn'][$k] ?? 0) + (int)($ag['blocked_own'][$k] ?? 0);
                }
            }
            foreach ($fleet as $k => $q) {
                $attRaceFleet[$r]['fleet'][$k]  = ($attRaceFleet[$r]['fleet'][$k]  ?? 0) + $q;
                $attRaceFleet[$r]['losses'][$k] = ($attRaceFleet[$r]['losses'][$k] ?? 0) + (int)($ag['losses'][$k]    ?? 0);
                $attRaceFleet[$r]['surv'][$k]   = ($attRaceFleet[$r]['surv'][$k]   ?? 0) + (int)($ag['survivors'][$k] ?? 0);
            }
            $attRaceFleet[$r]['aw'] += (float)($ag['aw']       ?? 0);
            $attRaceFleet[$r]['hp'] += (float)($ag['total_hp'] ?? 0);
            // loss_rate ist für alle Angreifer gleich (simultaner Einschlag)
            $attRaceFleet[$r]['lr']  = (float)($ag['loss_rate'] ?? 0);
        }

        // Prüfen ob der Snapshot bereits Stats enthält (seit dem Fix gespeichert)
        $snapHasStats = !empty($snap) && isset(array_values($snap)[0]['stats']);

        $defRaceFleet = [];
        $defLossRate  = ($def['loss_rate'] ?? 0) / 100;
        foreach ($defGroups as $grp) {
            $r     = $grp['race'] ?? 'eternal';
            $fleet = $grp['fleet_before'] ?? [];
            if (!isset($defRaceFleet[$r])) {
                $defRaceFleet[$r] = ['fleet'=>[],'losses'=>[],'surv'=>[],'blk'=>[],'aw'=>0,'hp'=>0,'lr'=>0];
            }
            if (isset($grp['aw'], $grp['total_hp'])) {
                $defRaceFleet[$r]['awOwn'] = ($defRaceFleet[$r]['awOwn'] ?? 0) + (float)$grp['aw'];
                $defRaceFleet[$r]['hpOwn'] = ($defRaceFleet[$r]['hpOwn'] ?? 0) + (float)$grp['total_hp'];
            }
            // Neue Berichte tragen die Verluste je Gruppe; alte nur eine Gesamtquote
            $hasOwn = isset($grp['losses']);
            foreach ($fleet as $k => $q) {
                $lost = $hasOwn ? min($q, (int)($grp['losses'][$k] ?? 0)) : min($q, (int)round($q * $defLossRate));
                if (isset($grp['blocked'])) {
                    $defRaceFleet[$r]['blkOwn'][$k] = ($defRaceFleet[$r]['blkOwn'][$k] ?? 0) + (int)($grp['blocked'][$k] ?? 0);
                }
                $defRaceFleet[$r]['fleet'][$k] = ($defRaceFleet[$r]['fleet'][$k] ?? 0) + $q;
                $defRaceFleet[$r]['losses'][$k]= ($defRaceFleet[$r]['losses'][$k]?? 0) + $lost;
                $defRaceFleet[$r]['surv'][$k]  = ($defRaceFleet[$r]['surv'][$k]  ?? 0) + ($q - $lost);

                if ($snapHasStats) {
                    // Rassenspezifische Stats nutzen wenn vorhanden, sonst Basis-Stats
                    $sStats = $snap[$k]['race_stats'][$r] ?? $snap[$k]['stats'] ?? [];
                    $defRaceFleet[$r]['aw'] += ((float)($sStats['attack'] ?? 0)) * $q;
                    $defRaceFleet[$r]['hp'] += ((float)($sStats['hp']     ?? 0)) * $q;
                }
            }
            $defRaceFleet[$r]['lr'] = (float)($def['loss_rate'] ?? 0);
        }

        // Geblockte Schiffe anteilig auf die Rassen-Gruppen verteilen, die diesen
        // Typ eingesetzt haben – nie mehr als eingesetzt. Jeder Angreifer-Eintrag
        // trägt die Gesamtblockade (nicht pro Flotte), daher nur einmal lesen.
        $attBlkTotal = $attGroups ? ($attGroups[array_key_first($attGroups)]['blocked'] ?? []) : [];
        foreach (self::splitBlocked($attBlkTotal, array_map(fn($e) => $e['fleet'], $attRaceFleet)) as $r => $blk) {
            $attRaceFleet[$r]['blk'] = $blk;
        }
        foreach (self::splitBlocked($def['blocked'] ?? [], array_map(fn($e) => $e['fleet'], $defRaceFleet)) as $r => $blk) {
            $defRaceFleet[$r]['blk'] = $blk;
        }
        foreach ($attRaceFleet as $r => &$e) {
            if (isset($e['blkOwn'])) $e['blk'] = $e['blkOwn'];
        }
        unset($e);
        // Neue Berichte: Blockade, AP und HP direkt je Gruppe (genauer als die Verteilung)
        foreach ($defRaceFleet as $r => &$e) {
            if (isset($e['blkOwn'])) $e['blk'] = $e['blkOwn'];
            if (isset($e['awOwn']))  { $e['aw'] = $e['awOwn']; $e['hp'] = $e['hpOwn']; }
        }
        unset($e);

        // Verteidigungsanlagen des Ziels (seit 1.5 im Kampf aktiv) in dessen Rassenabschnitt
        $towerBefore = array_filter($def['tower_before'] ?? [], fn($q) => (int)$q > 0);
        if ($towerBefore) {
            $tr = $def['race'] ?? ($defGroups[0]['race'] ?? 'eternal');
            $defRaceFleet[$tr] ??= ['fleet'=>[],'losses'=>[],'surv'=>[],'blk'=>[],'aw'=>0,'hp'=>0,'lr'=>(float)($def['loss_rate'] ?? 0)];
            foreach ($towerBefore as $k => $q) {
                $lost = (int)($def['tower_losses'][$k] ?? 0);
                $defRaceFleet[$tr]['fleet'][$k]  = (int)$q;
                $defRaceFleet[$tr]['losses'][$k] = $lost;
                $defRaceFleet[$tr]['surv'][$k]   = (int)($def['tower_survived'][$k] ?? ($q - $lost));
                $defRaceFleet[$tr]['blk'][$k]    = (int)($def['blocked'][$k] ?? 0);
            }
            $defRaceFleet[$tr]['aw'] += (float)($def['tower_aw'] ?? 0);
        }
        $towerKeys = array_keys(array_filter($snap, fn($d) => ($d['category'] ?? '') === 'defenses'));
        $rowKeys = fn(array $fleet) => array_merge($shipKeys,
            array_values(array_filter($towerKeys, fn($k) => (int)($fleet[$k] ?? 0) > 0)));

        // Fallback für alte Berichte ohne Stats im Snapshot: Gesamtwerte gleichmäßig verteilen
        if (!$snapHasStats) {
            $groupCount = count($defRaceFleet);
            foreach ($defRaceFleet as $r => &$entry) {
                $entry['aw'] = $groupCount > 0 ? (float)(($def['aw'] ?? 0) + ($def['tower_aw'] ?? 0)) / $groupCount : 0;
                $entry['hp'] = $groupCount > 0 ? (float)($def['total_hp'] ?? 0) / $groupCount : 0;
            }
            unset($entry);
        }

        $activeRaces = array_filter(self::RACE_ORDER,
            fn($r) => !empty($attRaceFleet[$r]) || !empty($defRaceFleet[$r])
        );

        $b .= "<div class='br-sections'>";
        foreach ($activeRaces as $race) {
            $col = self::RACE_COLORS[$race] ?? '#888';
            $b .= "<div class='br-rs' style='border-color:{$col}55;'>";

            // Angreifer-Seite
            $ad = $attRaceFleet[$race] ?? null;
            if ($ad && !empty($ad['fleet'])) {
                $b .= self::renderSide($race, $ad['fleet'], $ad['losses'], $ad['surv'], $ad['blk'],
                    $ad['aw'], $ad['hp'], $ad['lr'], $rowKeys($ad['fleet']), $snap, 'right:1px solid #1e2d50;');
            } else {
                $b .= "<div class='br-side' style='border-right:1px solid #1e2d50;opacity:0.2;padding:10px;font-size:0.8em;color:#7a8aaa;'>—</div>";
            }

            // Verteidiger-Seite
            $dd = $defRaceFleet[$race] ?? null;
            if ($dd && !empty($dd['fleet'])) {
                $b .= self::renderSide($race, $dd['fleet'], $dd['losses'], $dd['surv'], $dd['blk'],
                    $dd['aw'], $dd['hp'], $dd['lr'], $rowKeys($dd['fleet']), $snap, '');
            } else {
                $b .= "<div class='br-side' style='opacity:0.2;padding:10px;font-size:0.8em;color:#7a8aaa;'>—</div>";
            }

            $b .= "</div>";
        }
        $b .= "</div>";

        // Recyclotron-Erträge stehen NICHT im Bericht (sieht auch der Angreifer) –
        // nur das Ziel bekommt sie als eigene Nachricht „♻ Recyclotron“ (kt.php).

        // Legende
        $b .= "<div class='br-legend'>AP = Attack Points &nbsp;·&nbsp; HP = Health Points &nbsp;·&nbsp; Verlust in %</div>";

        $b .= "</div>";
        return $b;
    }

    /** Siehe CombatEngine::splitBlocked (gleiche Verteilung wie im Kampf). */
    public static function splitBlocked(array $total, array $fleets): array
    {
        return \DieEwigen\Core\CombatEngine::splitBlocked($total, $fleets);
    }

    private static function renderSide(
        string $race, array $fleet, array $losses, array $survivors, array $blocked,
        float $aw, float $hp, float $lr,
        array $shipKeys, array $snap, string $extraStyle
    ): string {
        $col   = self::RACE_COLORS[$race] ?? '#888';
        $label = self::RACE_LABELS[$race] ?? $race;

        $h = "<div class='br-side' style='{$extraStyle}'>";
        $h .= "<div class='br-sh' style='background:{$col}15;'>"
            . "<span class='br-sname' style='color:{$col};'>{$label}</span>"
            . "<span class='br-sstats'>"
            . "AP:&nbsp;" . number_format((int)$aw)
            . "&nbsp;&nbsp;HP:&nbsp;" . number_format((int)$hp)
            . "&nbsp;&nbsp;Verlust:&nbsp;<b style='color:" . ($lr > 0 ? '#e05252' : '#4caf50') . ";'>" . round($lr, 1) . "%</b>"
            . "</span></div>";

        $h .= "<table class='br-tbl'><thead><tr>"
            . "<th>Einheit</th><th>Einges.</th><th>Geblockt</th><th>Überlebt</th>"
            . "</tr></thead><tbody>";

        $totIn = $totBlk = $totSurv = 0;
        foreach ($shipKeys as $key) {
            $def  = $snap[$key] ?? [];
            $in   = (int)($fleet[$key]     ?? 0);
            $blk  = (int)($blocked[$key]   ?? 0);
            $surv = (int)($survivors[$key] ?? 0);
            $totIn += $in; $totBlk += $blk; $totSurv += $surv;
            // Rassenspezifischer Schiffsname aus techtree_snapshot
            $name = htmlspecialchars($def['race_names'][$race] ?? $def['name'] ?? $key);
            $dim  = $in === 0 ? " class='br-dim'" : '';
            $inS  = $in  > 0 ? number_format($in)  : "<span class='c-zero'>–</span>";
            $blkS = $blk > 0 ? "<span class='c-lost'>" . number_format($blk) . "</span>" : "<span class='c-zero'>–</span>";
            $srvS = $surv > 0 ? "<span class='c-surv'>" . number_format($surv) . "</span>" : "<span class='c-zero'>0</span>";
            $h .= "<tr{$dim}><td>{$name}</td><td>{$inS}</td><td>{$blkS}</td><td>{$srvS}</td></tr>";
        }

        $h .= "<tr class='br-tot'><td>Gesamt</td><td>" . number_format($totIn) . "</td>"
            . "<td>" . ($totBlk > 0 ? "<span class='c-lost'>" . number_format($totBlk) . "</span>" : "<span class='c-zero'>–</span>") . "</td>"
            . "<td><span class='c-surv'>" . number_format($totSurv) . "</span></td></tr>";

        $h .= "</tbody></table></div>";
        return $h;
    }
}
