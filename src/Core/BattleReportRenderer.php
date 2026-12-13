<?php

namespace DieEwigen\Core;

/**
 * Kampfbericht im Aufbau des Originals (de_2.0 src/View/Kampfbericht.php::v1):
 * Kopf mit Ort und Ergebnis aus Sicht des Lesers, beide Seiten mit Teilnehmern,
 * Ergebnissatz, eigenes Ergebnis, eine Einheitentabelle (alle Einheiten der
 * beteiligten Rassen, Angreifer/Verteidiger/ggf. Eigene nebeneinander), Statistik
 * mit Anteilsbalken und Verhältnis, Siegregel und Textfassung zum Kopieren.
 * Stil: Block „Kampfbericht“ in assets/css/theme.css (.kb-*).
 *
 * Liest alle Berichtsformate (alt: 'attacker' Singular, ohne Gruppenverluste,
 * ohne Punkte im Snapshot – dann entfallen die Punktezeilen).
 */
class BattleReportRenderer
{
    private const RACES = [
        'eternal' => ['E', 'Ewige'],
        'ishtar'  => ['I', 'Ishtar'],
        'ktharr'  => ['K', "K'Tharr"],
        'ztahara' => ['Z', "Z'tah-ara"],
    ];
    private const RACE_ORDER = ['eternal', 'ishtar', 'ktharr', 'ztahara'];

    /** Nummeriert die Textfassungen je Seite. */
    private static int $nr = 0;
    private static bool $jsDone = false;
    private static bool $replayJsDone = false;
    /** Server-Option battle_replay: Knopf „Kampf abspielen“ anzeigen (GameController::init setzt ihn). */
    public static bool $replayEnabled = true;

    /**
     * @param array         $data     result_json des Berichts
     * @param bool          $compact  (ohne Wirkung, für alte Aufrufer)
     * @param Database|null $db       Server-DB zum Nachladen fehlender Koordinaten
     * @param int|null      $viewerId Spieler, aus dessen Sicht berichtet wird (eigener Name, „Dein Ergebnis“)
     * @param bool          $foreign  Bericht eines anderen Spielers (Geheimdienst): „Ergebnis von …“
     */
    public static function render(array $data, bool $compact = true, ?Database $db = null, ?int $viewerId = null, bool $foreign = false): string
    {
        $atts   = $data['attackers'] ?? (isset($data['attacker']) ? [$data['attacker']] : []);
        $def    = $data['defender'] ?? [];
        $snap   = $data['techtree_snapshot'] ?? [];
        $stolen = (int)($data['collectors_stolen'] ?? 0);
        $groups = $def['groups'] ?? [[
            'race'         => $def['race'] ?? 'eternal',
            'fleet_before' => $def['fleet_before'] ?? [],
            'player_name'  => $def['player_name'] ?? '',
            'coord'        => $def['coord'] ?? null,
            'player_id'    => $def['player_id'] ?? null,
        ]];
        $targetId = (int)($def['player_id'] ?? ($groups[0]['player_id'] ?? 0));
        $tRace    = (string)($def['race'] ?? ($groups[0]['race'] ?? 'eternal'));

        // Koordinaten nachladen, wo sie fehlen
        if ($db) {
            $coordOf = function (?int $pid) use ($db): string {
                if (!$pid) return '?:?';
                try {
                    $c = $db->fetchOne("SELECT sec.number AS s, sys.system_number AS n FROM systems sys
                                        JOIN sectors sec ON sec.id = sys.sector_id WHERE sys.player_id = ?", [$pid]);
                    return $c ? $c['s'] . ':' . $c['n'] : '?:?';
                } catch (\Throwable) { return '?:?'; }
            };
            foreach ($atts as &$a)   if (empty($a['coord']) || $a['coord'] === '?:?') $a['coord'] = $coordOf($a['player_id'] ?? null);
            unset($a);
            foreach ($groups as &$g) if (empty($g['coord']) || $g['coord'] === '?:?') $g['coord'] = $coordOf($g['player_id'] ?? null);
            unset($g);
        }
        $ort = (string)($def['coord'] ?? ($groups[0]['coord'] ?? '?:?'));

        // ── Einheiten je Seite, Rasse und Typ: [eingesetzt, geblockt, verloren] ──
        $side = ['a' => [], 'v' => []];
        $add  = function (string $s, string $r, string $k, int $in, int $blk, int $lost) use (&$side): void {
            $c = $side[$s][$r][$k] ?? [0, 0, 0];
            $side[$s][$r][$k] = [$c[0] + $in, $c[1] + $blk, $c[2] + min($in, $lost)];
        };
        $own = [];  // Einheiten des Lesers: Typ => [in, blk, lost]
        $ownRace = '';
        $mySide  = '';

        // Angreifer: Geblockt je Flotte (neu) oder Gesamtblockade anteilig (alt)
        $attFleets = [];
        foreach ($atts as $i => $a) $attFleets[$i] = $a['fleet_before'] ?? [];
        $attBlkSplit = CombatEngine::splitBlocked($atts[array_key_first($atts) ?? 0]['blocked'] ?? [], $attFleets);
        foreach ($atts as $i => $a) {
            $r = (string)($a['race'] ?? 'eternal');
            $mine = $viewerId !== null && (int)($a['player_id'] ?? 0) === $viewerId;
            if ($mine) { $mySide = 'a'; $ownRace = $r; }
            foreach ($a['fleet_before'] ?? [] as $k => $q) {
                $q = (int)$q;
                if ($q <= 0) continue;
                $blk  = (int)(isset($a['blocked_own']) ? ($a['blocked_own'][$k] ?? 0) : ($attBlkSplit[$i][$k] ?? 0));
                // Verluste = im Kampf zerstört; beim Kollektorraub verbrauchte Transmitter fehlen
                // bei älteren Berichten in losses, stecken aber in survivors (Original: zählen als zerstört)
                $lost = isset($a['losses'][$k]) ? (int)$a['losses'][$k] : 0;
                if (isset($a['survivors'])) $lost = max($lost, $q - (int)($a['survivors'][$k] ?? 0));
                $add('a', $r, (string)$k, $q, $blk, $lost);
                if ($mine) $own[$k] = [($own[$k][0] ?? 0) + $q, ($own[$k][1] ?? 0) + $blk, ($own[$k][2] ?? 0) + min($q, $lost)];
            }
        }

        // Verteidiger: Verluste je Gruppe (neu) oder Gesamtquote (alt)
        $defRate   = (float)($def['loss_rate'] ?? 0) / 100;
        $defFleets = array_map(fn($g) => $g['fleet_before'] ?? [], $groups);
        $defBlkSplit = CombatEngine::splitBlocked($def['blocked'] ?? [], $defFleets);
        foreach ($groups as $gi => $g) {
            $r = (string)($g['race'] ?? 'eternal');
            $mine = $viewerId !== null && (int)($g['player_id'] ?? 0) === $viewerId;
            if ($mine) { $mySide = 'v'; $ownRace = $r; }
            foreach ($g['fleet_before'] ?? [] as $k => $q) {
                $q = (int)$q;
                if ($q <= 0) continue;
                $blk  = (int)(isset($g['blocked']) ? ($g['blocked'][$k] ?? 0) : ($defBlkSplit[$gi][$k] ?? 0));
                $lost = isset($g['losses']) ? (int)($g['losses'][$k] ?? 0) : (int)round($q * $defRate);
                $add('v', $r, (string)$k, $q, $blk, $lost);
                if ($mine) $own[$k] = [($own[$k][0] ?? 0) + $q, ($own[$k][1] ?? 0) + $blk, ($own[$k][2] ?? 0) + min($q, $lost)];
            }
        }
        if ($viewerId !== null && $mySide === '' && $viewerId === $targetId) $mySide = 'v';   // nur Türme

        // Türme des Ziels
        $towers = [];
        foreach ($def['tower_before'] ?? [] as $k => $q) {
            if ((int)$q > 0) $towers[$k] = [(int)$q, (int)($def['blocked'][$k] ?? 0), min((int)$q, (int)($def['tower_losses'][$k] ?? 0))];
        }

        // ── Punkte (aus dem Snapshot; alte Berichte haben keine) ──
        $score = fn(string $k, string $r): float => (float)($snap[$k]['race_stats'][$r]['score'] ?? 0);
        $hasScore = false;
        foreach ($snap as $s) if (!empty($s['race_stats']) && is_array($s['race_stats'])) {
            foreach ($s['race_stats'] as $rs) if (isset($rs['score'])) { $hasScore = true; break 2; }
        }
        $sum = ['a' => [0, 0, 0, 0], 'v' => [0, 0, 0, 0]];   // Anzahl, verloren, Punktewert, verlorene Punkte
        foreach ($side as $s => $byRace) foreach ($byRace as $r => $units) foreach ($units as $k => [$in, , $lost]) {
            $p = $score($k, $r);
            $sum[$s][0] += $in; $sum[$s][1] += $lost; $sum[$s][2] += $in * $p; $sum[$s][3] += $lost * $p;
        }
        foreach ($towers as $k => [$in, , $lost]) {
            $p = $score($k, $tRace);
            $sum['v'][0] += $in; $sum['v'][1] += $lost; $sum['v'][2] += $in * $p; $sum['v'][3] += $lost * $p;
        }

        // Hitpoint-Verluste entscheiden den Sieg
        $hpq = [
            'a' => (float)($atts[array_key_first($atts) ?? 0]['loss_rate'] ?? 0),
            'v' => (float)($def['hp_loss_rate'] ?? $def['loss_rate'] ?? 0),
        ];
        $better = abs($hpq['a'] - $hpq['v']) < 0.005 ? '' : ($hpq['a'] < $hpq['v'] ? 'a' : 'v');

        // ── Ergebnis aus Sicht des Lesers ──
        $outcome = (string)($data['outcome'] ?? 'defender_wins');
        $z  = fn($n): string => number_format((float)$n, 0, ',', '.');
        $pz = fn($t, $g): string => number_format($g > 0 ? $t * 100 / $g : 0, 1, ',', '.') . ' %';
        $kol = fn(int $n): string => $z($n) . ' Kollektor' . ($n === 1 ? '' : 'en');
        if ($outcome === 'attacker_wins' && $stolen > 0) {
            $chip = $mySide === 'a' ? $kol($stolen) . ' erobert' : $kol($stolen) . ' verloren';
            $tone = $mySide === 'a' ? 'good' : ($mySide === 'v' ? 'bad' : '');
            $satz = 'Der Verteidiger verliert ' . $kol($stolen) . ', die Angreifer erbeuten sie mit ihren Transmitterschiffen.';
        } elseif ($outcome === 'attacker_wins') {
            $chip = 'Angreifer siegt';
            $tone = $mySide === 'a' ? 'good' : ($mySide === 'v' ? 'bad' : '');
            $satz = 'Die Angreifer gewinnen den Kampf, erbeuten aber keine Kollektoren (keine Transmitterschiffe übrig oder nichts zu holen).';
        } elseif ($outcome === 'mutual_destruction') {
            $chip = 'Gegenseitige Vernichtung';
            $tone = 'bad';
            $satz = 'Beide Seiten wurden vernichtet, kein Kollektor hat den Besitzer gewechselt.';
        } else {
            $chip = 'Angriff abgewehrt';
            $tone = $mySide === 'v' ? 'good' : ($mySide === 'a' ? 'bad' : '');
            $satz = 'Der Angriff wurde abgewehrt, kein Kollektor hat den Besitzer gewechselt.';
        }

        $badge = function (array $p) use ($viewerId): string {
            $r     = (string)($p['race'] ?? 'eternal');
            $short = self::RACES[$r][0] ?? '?';
            $me    = $viewerId !== null && (int)($p['player_id'] ?? 0) === $viewerId ? ' kb-me' : '';
            return '<span class="kb-name kb-r-' . htmlspecialchars($r) . $me . '">' . htmlspecialchars((string)($p['player_name'] ?? '—'))
                 . ' [' . $short . '] <small>(' . htmlspecialchars((string)($p['coord'] ?? '?:?')) . ')</small></span>';
        };
        // Verteidiger-Teilnehmer je Spieler nur einmal (mehrere Flotten eines Verbündeten)
        $defPeople = [];
        foreach ($groups as $g) $defPeople[(int)($g['player_id'] ?? 0) ?: count($defPeople) . 'x'] ??= $g;
        if ($targetId && !isset($defPeople[$targetId])) {
            $defPeople = [$targetId => ['player_id' => $targetId, 'player_name' => $def['player_name'] ?? '', 'race' => $tRace, 'coord' => $ort]] + $defPeople;
        }
        $attPeople = [];
        foreach ($atts as $a) $attPeople[(int)($a['player_id'] ?? 0) ?: count($attPeople) . 'x'] ??= $a;

        // ── HTML ──
        $h = '<div class="kb">';
        $h .= '<div class="kb-head"><div><span class="kb-type">Kampf im System</span><b class="kb-ort">' . htmlspecialchars($ort) . '</b></div>'
            . '<span class="kb-result' . ($tone ? ' kb-' . $tone : '') . '">' . $chip . '</span></div>';

        $h .= '<div class="kb-sides">';
        foreach (['a' => ['⚔ Angreifer', $attPeople], 'v' => ['🛡 Verteidiger', $defPeople]] as $s => [$lbl, $list]) {
            $h .= '<div class="kb-side kb-side-' . $s . '"><div class="kb-side-head"><span class="kb-type">' . $lbl . '</span>'
                . ($better === $s ? '<span class="kb-chip kb-chip-good" title="Diese Seite hat anteilig weniger Hitpoints verloren.">weniger Verluste</span>' : '')
                . '</div><div class="kb-names">' . implode('', array_map($badge, $list)) . '</div></div>';
        }
        $h .= '</div><p class="kb-text">' . $satz . '</p>';

        // Eigenes Ergebnis (Original: Admiral-EP, Kriegsartefakte, Recycling, Kopfgeld – hier: Verluste, Artefakte, Kollektoren)
        $multi   = $mySide === 'a' ? count($attPeople) > 1 : ($mySide === 'v' && count($defPeople) > 1);
        $ownName = '';
        if ($mySide !== '') {
            $myIn = $myLost = 0; $myLostPts = 0.0;
            foreach ($own as $k => [$in, , $lost]) { $myIn += $in; $myLost += $lost; $myLostPts += $lost * $score($k, $ownRace); }
            if ($mySide === 'v' && $viewerId === $targetId) {
                foreach ($towers as $k => [$in, , $lost]) { $myIn += $in; $myLost += $lost; $myLostPts += $lost * $score($k, $tRace); }
            }
            $warArt = null; $myStolen = 0; $myExp = null; $myTowerExp = null;
            if ($mySide === 'a') {
                foreach ($atts as $a) if ((int)($a['player_id'] ?? 0) === $viewerId) {
                    if (isset($a['war_artifacts'])) $warArt = ($warArt ?? 0) + (int)$a['war_artifacts'];
                    if (isset($a['exp'])) $myExp = ($myExp ?? 0) + (int)$a['exp'];
                    $myStolen += (int)($a['collectors_stolen'] ?? 0);
                }
            } else {
                if (isset($def['war_artifacts'])) {
                    $warArt = (int)($def['war_artifacts'][$viewerId] ?? $def['war_artifacts'][(string)$viewerId] ?? 0);
                }
                if (isset($def['exp'])) $myExp = (int)($def['exp'][$viewerId] ?? $def['exp'][(string)$viewerId] ?? 0);
                if (isset($def['tower_exp']) && $viewerId === $targetId) $myTowerExp = (int)$def['tower_exp'];
            }
            foreach ($attPeople + $defPeople as $p) if ((int)($p['player_id'] ?? 0) === $viewerId) $ownName = (string)($p['player_name'] ?? '');

            $chips = '<span class="kb-chip">Eingesetzt <b>' . $z($myIn) . '</b></span>'
                   . '<span class="kb-chip">Verloren <b>' . $z($myLost) . '</b> Einheiten'
                   . ($hasScore ? ' · <b>' . $z($myLostPts) . '</b> Punkte' : '') . '</span>';
            if ($multi) $chips .= '<span class="kb-chip" title="Anteil deiner Einheiten an der eigenen Seite">Anteil <b>' . $pz($myIn, $sum[$mySide][0]) . '</b></span>';
            if ($warArt !== null) {
                $chips .= '<span class="kb-chip' . ($warArt > 0 ? ' kb-chip-good' : '') . '" title="Kriegsartefakte gibt es für große Verluste. Sie liefern dauerhaft Energie wie Kollektoren.">Kriegsartefakte <b>+' . $z($warArt) . '</b></span>';
            }
            // Kommandanten-Erfahrung (Original: Admiral-EP) – fehlt in Berichten vor Einführung
            if ($myExp !== null) {
                $chips .= '<span class="kb-chip' . ($myExp > 0 ? ' kb-chip-good' : '') . '" title="Erfahrung für den Kommandanten der Flotte (' . ($mySide === 'a' ? 'Angriff' : 'Verteidigung') . '): eigene zerstörte Einheiten × Punkte ÷ 100.">Erfahrung <b>+' . $z($myExp) . '</b></span>';
            }
            if ($myTowerExp !== null && $myTowerExp > 0) {
                $chips .= '<span class="kb-chip kb-chip-good" title="Erfahrung der Verteidigungsanlagen">Turmerfahrung <b>+' . $z($myTowerExp) . '</b></span>';
            }
            if ($mySide === 'a' && $myStolen > 0) $chips .= '<span class="kb-chip kb-chip-good">Kollektoren <b>+' . $z($myStolen) . '</b></span>';
            $title = $foreign ? 'Ergebnis von ' . htmlspecialchars($ownName) : 'Dein Ergebnis';
            $h .= '<div class="kb-mine"><span class="kb-type">' . $title . '</span><div class="kb-chips">' . $chips . '</div></div>';
        }

        // Einheitentabelle: alle Einheiten der beteiligten Rassen (wie im Original)
        $races    = array_values(array_filter(self::RACE_ORDER, fn($r) => isset($side['a'][$r]) || isset($side['v'][$r])));
        $shipKeys = array_keys(array_filter($snap, fn($x) => ($x['category'] ?? '') === 'ships'));
        if (!$shipKeys) {   // Snapshot fehlt: nur eingesetzte Typen
            foreach ($side as $byRace) foreach ($byRace as $units) foreach ($units as $k => $_) $shipKeys[$k] = $k;
            $shipKeys = array_values($shipKeys);
        }
        $nm = fn(string $k, string $r): string => htmlspecialchars((string)($snap[$k]['race_names'][$r] ?? $snap[$k]['name'] ?? $k));
        $grp = $multi ? 3 : 2;
        $cells = function (?array $g) use ($z): string {
            if ($g === null) return str_repeat('<td class="kb-empty">–</td>', 3);
            $surv = $g[0] - $g[2];
            return '<td>' . $z($g[0]) . '</td><td' . ($g[1] ? ' class="kb-blk"' : '') . '>' . $z($g[1]) . '</td>'
                 . '<td class="' . ($surv > 0 ? 'kb-surv' : ($g[0] > 0 ? 'kb-dead' : 'kb-zero')) . '">' . $z($surv) . '</td>';
        };
        $rows = '';
        $txt  = ['a' => '', 'v' => '', 'e' => ''];
        foreach ($races as $r) {
            foreach ($shipKeys as $k) {
                $ga = $side['a'][$r][$k] ?? null;
                $gv = $side['v'][$r][$k] ?? null;
                $rows .= '<tr class="kb-r-' . $r . (!$ga && !$gv ? ' kb-dim' : '') . '"><td>' . $nm($k, $r) . '</td>'
                       . $cells($ga ?? [0, 0, 0]) . $cells($gv ?? [0, 0, 0])
                       . ($multi ? $cells($r === $ownRace ? ($own[$k] ?? [0, 0, 0]) : null) : '') . '</tr>';
                $plain = html_entity_decode($nm($k, $r), ENT_QUOTES, 'UTF-8');
                if ($ga) $txt['a'] .= "  {$plain}: {$z($ga[0])} eingesetzt, {$z($ga[2])} verloren\n";
                if ($gv) $txt['v'] .= "  {$plain}: {$z($gv[0])} eingesetzt, {$z($gv[2])} verloren\n";
                if ($multi && $r === $ownRace && !empty($own[$k])) $txt['e'] .= "  {$plain}: {$z($own[$k][0])} eingesetzt, {$z($own[$k][2])} verloren\n";
            }
        }
        if ($towers) {
            $rows .= '<tr class="kb-sep"><td colspan="' . (1 + 3 * $grp) . '">Verteidigungsanlagen</td></tr>';
            $txt['v'] .= "  Verteidigungsanlagen:\n";
            foreach ($towers as $k => $g) {
                $rows .= '<tr class="kb-r-' . $tRace . '"><td>' . $nm($k, $tRace) . '</td>' . $cells(null) . $cells($g) . ($multi ? $cells(null) : '') . '</tr>';
                $txt['v'] .= '    ' . html_entity_decode($nm($k, $tRace), ENT_QUOTES, 'UTF-8') . ": {$z($g[0])} eingesetzt, {$z($g[2])} verloren\n";
            }
        }
        $h .= '<div class="kb-scroll"><table class="kb-units"><thead><tr class="kb-groups"><th></th>'
            . '<th colspan="3" class="kb-ga">Angreifer</th><th colspan="3" class="kb-gv">Verteidiger</th>'
            . ($multi ? '<th colspan="3" class="kb-ge">Eigene</th>' : '') . '</tr><tr class="kb-sub"><th>Einheit</th>'
            . str_repeat('<th>Einges.</th><th>Geblockt</th><th>Überlebt</th>', $grp) . '</tr></thead><tbody>' . $rows . '</tbody></table></div>';

        // Statistik
        $bil = function (string $lbl, float $a, float $v, string $at, string $vt): string {
            $p = $a + $v > 0 ? (int)round($a * 100 / ($a + $v)) : 50;
            $verh = $a > 0 ? '1 : ' . number_format($v / $a, 2, ',', '.') : '–';
            return "<tr><td>{$lbl}</td><td>{$at}</td><td class='kb-share-cell'><div class='kb-share'><span class='kb-share-a' style='width:{$p}%'></span>"
                 . "<span class='kb-share-v' style='width:" . (100 - $p) . "%'></span></div></td><td>{$vt}</td><td class='kb-ratio'>{$verh}</td></tr>";
        };
        $pct = fn(float $v): string => number_format($v, 1, ',', '.') . ' %';
        $h .= '<div class="kb-stats"><span class="kb-type">Statistik</span><div class="kb-scroll kb-scroll-flat"><table class="kb-bil"><thead><tr><th></th><th>Angreifer</th><th class="kb-share-cell"></th><th>Verteidiger</th><th>Verhältnis</th></tr></thead><tbody>'
            . $bil('Einheiten', $sum['a'][0], $sum['v'][0], $z($sum['a'][0]), $z($sum['v'][0]))
            . $bil('Verlorene Einheiten', $sum['a'][1], $sum['v'][1], $z($sum['a'][1]) . ' <small>' . $pz($sum['a'][1], $sum['a'][0]) . '</small>', $z($sum['v'][1]) . ' <small>' . $pz($sum['v'][1], $sum['v'][0]) . '</small>')
            . ($hasScore
                ? $bil('Punktewert', $sum['a'][2], $sum['v'][2], $z($sum['a'][2]), $z($sum['v'][2]))
                . $bil('Verlorene Punkte', $sum['a'][3], $sum['v'][3], $z($sum['a'][3]) . ' <small>' . $pz($sum['a'][3], $sum['a'][2]) . '</small>', $z($sum['v'][3]) . ' <small>' . $pz($sum['v'][3], $sum['v'][2]) . '</small>')
                : '')
            . $bil('Verlorene Hitpoints', $hpq['a'], $hpq['v'], $pct($hpq['a']), $pct($hpq['v']))
            . '</tbody></table></div></div>';

        // Textfassung zum Kopieren
        self::$nr++;
        $replay = self::replayBox($data, $side, $towers, $tRace, $shipKeys, $snap, $chip);
        $names = fn(array $list): string => implode(', ', array_map(fn($p) => ($p['player_name'] ?? '—') . ' [' . (self::RACES[$p['race'] ?? ''][0] ?? '?') . '](' . ($p['coord'] ?? '?:?') . ')', $list));
        $text = "Kampfbericht {$ort}\nAngreifer: " . $names($attPeople) . "\nVerteidiger: " . $names($defPeople) . "\n{$satz}\n\n"
              . "Angreifer:\n{$txt['a']}Verteidiger:\n{$txt['v']}"
              . ($txt['e'] !== '' ? ($foreign ? 'Einheiten von ' . $ownName : 'Deine Einheiten') . ":\n{$txt['e']}" : '')
              . "\nStatistik (Angreifer / Verteidiger):\n"
              . "  Einheiten: {$z($sum['a'][0])} / {$z($sum['v'][0])}\n"
              . "  Verlorene Einheiten: {$z($sum['a'][1])} ({$pz($sum['a'][1], $sum['a'][0])}) / {$z($sum['v'][1])} ({$pz($sum['v'][1], $sum['v'][0])})\n"
              . ($hasScore ? "  Punktewert: {$z($sum['a'][2])} / {$z($sum['v'][2])}\n"
                           . "  Verlorene Punkte: {$z($sum['a'][3])} ({$pz($sum['a'][3], $sum['a'][2])}) / {$z($sum['v'][3])} ({$pz($sum['v'][3], $sum['v'][2])})\n" : '')
              . "  Verlorene Hitpoints: {$pct($hpq['a'])} / {$pct($hpq['v'])}\n";

        $h .= '<div class="kb-foot"><details class="kb-rule"><summary>Wie wird der Sieger bestimmt?</summary><p>Es gewinnt die Seite, die im Verhältnis zu ihren gesamten Hitpoints weniger verloren hat (alle Boni eingerechnet).<br>'
            . 'Verluste Angreifer: ' . number_format($hpq['a'], 2, ',', '.') . ' % · Verluste Verteidiger: ' . number_format($hpq['v'], 2, ',', '.') . ' %</p></details>'
            . '<span class="kb-foot-btns">'
            . ($replay !== '' ? '<button type="button" class="btn btn-ghost btn-sm" data-kb-replay="kb-replay-' . self::$nr . '" aria-expanded="false">▶ Kampf abspielen</button>' : '')
            . '<button type="button" class="btn btn-ghost btn-sm kb-copy" data-kb-copy="kb-text-' . self::$nr . '">📋 Als Text kopieren</button></span>'
            . '<textarea id="kb-text-' . self::$nr . '" class="kb-source" hidden readonly>' . htmlspecialchars($text) . '</textarea></div>';
        $h .= $replay;
        $h .= '</div>';

        if (!self::$jsDone) {
            self::$jsDone = true;
            $h .= <<<'JS'
<script>
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-kb-copy]');
    if (!b) return;
    var src = document.getElementById(b.getAttribute('data-kb-copy'));
    if (!src) return;
    var done = function () { var t = b.textContent; b.textContent = '✓ Kopiert'; setTimeout(function () { b.textContent = t; }, 1500); };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(src.value).then(done);
    } else {
        src.hidden = false; src.select(); try { document.execCommand('copy'); done(); } catch (x) {} src.hidden = true;
    }
});
</script>
JS;
        }
        if ($replay !== '' && !self::$replayJsDone) {
            self::$replayJsDone = true;
            $h .= self::replayJs();
        }
        return $h;
    }

    /** Siehe CombatEngine::splitBlocked (gleiche Verteilung wie im Kampf). */
    /**
     * Kasten „Ablauf des Kampfes“ (Original Kampfbericht::ablauf): je Seite die Klassen mit
     * Anzahl als Balken, die Schritte aus result_json.replay als JSON. Ohne Aufzeichnung
     * (alte Berichte) oder bei abgeschalteter Server-Option leer.
     */
    private static function replayBox(array $data, array $side, array $towers, string $tRace, array $shipKeys, array $snap, string $chip): string
    {
        $steps = $data['replay']['steps'] ?? [];
        if (!self::$replayEnabled || !is_array($steps) || !$steps) return '';
        $units = ['a' => [], 'v' => []];
        foreach (['a', 'v'] as $sd) {
            foreach ($shipKeys as $k) {
                $q = 0; $races = [];
                foreach ($side[$sd] as $r => $byKey) if (($byKey[$k][0] ?? 0) > 0) { $q += $byKey[$k][0]; $races[] = $r; }
                if ($q <= 0) continue;
                $name = count($races) === 1
                    ? (string)($snap[$k]['race_names'][$races[0]] ?? $snap[$k]['name'] ?? $k)
                    : (string)(ServerStats::CLASS_NAMES[$k] ?? $snap[$k]['name'] ?? $k);
                $units[$sd][] = ['k' => $k, 'n' => $name, 'q' => $q, 'r' => count($races) === 1 ? $races[0] : ''];
            }
        }
        foreach ($towers as $k => $g) {
            $units['v'][] = ['k' => $k, 'n' => (string)($snap[$k]['race_names'][$tRace] ?? $snap[$k]['name'] ?? $k), 'q' => $g[0], 'r' => $tRace, 't' => 1];
        }
        $payload = ['units' => $units, 'steps' => array_values($steps),
                    'mode' => ($data['replay']['mode'] ?? 'chain') === 'spread' ? 'spread' : 'chain', 'result' => $chip];
        $id = 'kb-replay-' . self::$nr;
        return '<div class="kb-replay" id="' . $id . '" hidden data-replay="' . htmlspecialchars(json_encode($payload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') . '">'
            . '<div class="kb-rp-head"><span class="kb-type">Ablauf des Kampfes</span><span class="kb-rp-count"></span></div>'
            . '<div class="kb-rp-sides"><div class="kb-rp-side" data-side="a"><div class="kb-rp-title">⚔ Angreifer</div></div>'
            . '<div class="kb-rp-side" data-side="v"><div class="kb-rp-title">🛡 Verteidiger</div></div></div>'
            . '<div class="kb-rp-text" aria-live="polite"></div>'
            . '<div class="kb-rp-ctrl">'
            . '<button type="button" class="btn btn-ghost btn-sm" data-rp="first" title="Zum Anfang">⏮</button>'
            . '<button type="button" class="btn btn-ghost btn-sm" data-rp="prev" title="Schritt zurück">◀</button>'
            . '<button type="button" class="btn btn-primary btn-sm kb-rp-play" data-rp="play">▶ Abspielen</button>'
            . '<button type="button" class="btn btn-ghost btn-sm" data-rp="next" title="Schritt vor">▶|</button>'
            . '<button type="button" class="btn btn-ghost btn-sm" data-rp="last" title="Zum Ende">⏭</button>'
            . '<span class="kb-rp-speed">Tempo <button type="button" class="kb-rp-sp on" data-sp="1">1×</button><button type="button" class="kb-rp-sp" data-sp="2">2×</button><button type="button" class="kb-rp-sp" data-sp="4">4×</button></span>'
            . '<input type="range" class="kb-rp-range" min="0" value="0" aria-label="Schritt">'
            . '</div>'
            . '<div class="kb-rp-legend"><span><i class="kb-rp-l-emp"></i> gelähmt (Anteil der Kampfkraft)</span><span><i class="kb-rp-l-hit"></i> zerstört (Anteil der Hitpoints)</span>'
            . '<span>Feuerverteilung: ' . ($payload['mode'] === 'spread' ? 'anteilig auf alle Ziele' : 'Original – Ziele der Reihe nach') . '</span></div>'
            . '</div>';
    }

    private static function replayJs(): string
    {
        return <<<'JS'
<script>
(function () {
    function setup(box) {
        if (box._rp) return box._rp;
        var d = JSON.parse(box.getAttribute('data-replay')), rows = {a: {}, v: {}}, names = {a: {}, v: {}};
        ['a', 'v'].forEach(function (s) {
            var col = box.querySelector('.kb-rp-side[data-side="' + s + '"]');
            d.units[s].forEach(function (u) {
                names[s][u.k] = u.n;
                var row = document.createElement('div');
                row.className = 'kb-rp-row' + (u.r ? ' kb-r-' + u.r : '') + (u.t ? ' kb-rp-tower' : '');
                var nm = document.createElement('span'); nm.className = 'kb-rp-name';
                nm.textContent = u.n + ' '; var q = document.createElement('small'); q.textContent = u.q.toLocaleString('de-DE'); nm.appendChild(q);
                var bar = document.createElement('span'); bar.className = 'kb-rp-bar';
                var e = document.createElement('i'); e.className = 'kb-rp-emp';
                var h = document.createElement('i'); h.className = 'kb-rp-hit';
                bar.appendChild(e); bar.appendChild(h); row.appendChild(nm); row.appendChild(bar); col.appendChild(row);
                rows[s][u.k] = {e: e, h: h, row: row};
            });
        });
        var st = {d: d, rows: rows, names: names, i: 0, timer: null, speed: 1,
                  text: box.querySelector('.kb-rp-text'), count: box.querySelector('.kb-rp-count'),
                  range: box.querySelector('.kb-rp-range'), play: box.querySelector('.kb-rp-play')};
        st.range.max = d.steps.length;
        box._rp = st;
        draw(st);
        return st;
    }
    function draw(st) {
        var acc = {a: {}, v: {}};
        for (var j = 0; j < st.i; j++) {
            var s = st.d.steps[j], tSide = s[1] === 'a' ? 'v' : 'a', key = s[3], a = acc[tSide][key] || (acc[tSide][key] = {e: 0, h: 0});
            if (s[0] === 'e') a.e += s[4]; else a.h += s[4];
        }
        ['a', 'v'].forEach(function (sd) {
            Object.keys(st.rows[sd]).forEach(function (k) {
                var r = st.rows[sd][k], a = acc[sd][k] || {e: 0, h: 0}, h = Math.min(100, a.h), e = Math.min(100 - h, a.e);
                r.h.style.width = h + '%'; r.e.style.width = e + '%'; r.e.style.left = h + '%';
                r.row.classList.remove('kb-rp-hot', 'kb-rp-src');
            });
        });
        st.count.textContent = 'Schritt ' + st.i + ' / ' + st.d.steps.length;
        st.range.value = st.i;
        if (st.i === 0) { st.text.textContent = 'Bereit – zuerst lähmen die EMP-Waffen, dann feuern alle Waffen.'; return; }
        var s = st.d.steps[st.i - 1], src = s[1], tgt = src === 'a' ? 'v' : 'a';
        if (st.rows[src][s[2]]) st.rows[src][s[2]].row.classList.add('kb-rp-src');
        if (st.rows[tgt][s[3]]) st.rows[tgt][s[3]].row.classList.add('kb-rp-hot');
        var who = function (sd, k) { return (st.names[sd][k] || k) + (sd === 'a' ? ' (Angreifer)' : ' (Verteidiger)'); };
        var pct = s[4].toLocaleString('de-DE') + ' %';
        st.text.textContent = s[0] === 'e'
            ? '⚡ EMP-Phase: ' + who(src, s[2]) + ' lähmen ' + pct + ' der Kampfkraft von ' + who(tgt, s[3]) + '.'
            : '💥 Feuerphase: ' + who(src, s[2]) + ' zerstören ' + pct + ' von ' + who(tgt, s[3]) + '.';
        if (st.i === st.d.steps.length) st.text.textContent += '  –  Ergebnis: ' + st.d.result;
    }
    function stop(st) { clearInterval(st.timer); st.timer = null; st.play.textContent = '▶ Abspielen'; }
    function go(st, i) { st.i = Math.max(0, Math.min(st.d.steps.length, i)); draw(st); }
    function play(st) {
        if (st.timer) return stop(st);
        if (st.i >= st.d.steps.length) go(st, 0);
        st.play.textContent = '⏸ Pause';
        st.timer = setInterval(function () { if (st.i >= st.d.steps.length) return stop(st); go(st, st.i + 1); }, 900 / st.speed);
    }
    document.addEventListener('click', function (ev) {
        var t = ev.target.closest('[data-kb-replay]');
        if (t) {
            var box = document.getElementById(t.getAttribute('data-kb-replay')); if (!box) return;
            var open = box.hidden; box.hidden = !open;
            t.setAttribute('aria-expanded', open ? 'true' : 'false');
            t.textContent = open ? '✕ Ablauf schließen' : '▶ Kampf abspielen';
            var st = setup(box);
            if (open) { go(st, 0); play(st); box.scrollIntoView({block: 'nearest', behavior: 'smooth'}); } else stop(st);
            return;
        }
        var b = ev.target.closest('.kb-replay [data-rp], .kb-replay [data-sp]');
        if (!b) return;
        var st = setup(b.closest('.kb-replay'));
        if (b.hasAttribute('data-sp')) {
            st.speed = +b.getAttribute('data-sp');
            b.parentNode.querySelectorAll('.kb-rp-sp').forEach(function (x) { x.classList.toggle('on', x === b); });
            if (st.timer) { stop(st); play(st); }
            return;
        }
        var a = b.getAttribute('data-rp');
        if (a === 'play') return play(st);
        stop(st);
        go(st, a === 'first' ? 0 : a === 'last' ? st.d.steps.length : st.i + (a === 'next' ? 1 : -1));
    });
    document.addEventListener('input', function (ev) {
        if (!ev.target.classList.contains('kb-rp-range')) return;
        var st = setup(ev.target.closest('.kb-replay')); stop(st); go(st, +ev.target.value);
    });
})();
</script>
JS;
    }

    public static function splitBlocked(array $total, array $fleets): array
    {
        return CombatEngine::splitBlocked($total, $fleets);
    }
}
