<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Kampf-KI der NPCs. Läuft minütlich aus dem Master-Cron (cron.php).
 *
 * Sektorverteidigung (höchstes Gut): Online-NPCs schicken ihre Verteidigungs-
 * flotte (Slot 2, bei hoher Hilfsbereitschaft zusätzlich Slot 1) zu Spielern
 * und NPCs ihres Sektors, auf die ein entdeckter Angriff zufliegt. Das Timing
 * ist so gewählt, dass die Flotte vor oder mit dem Angreifer ankommt
 * (Verteidiger, die im selben KT eintreffen, kämpfen mit).
 *
 * Es gelten dieselben Regeln wie für Spieler (FleetDispatcher), und NPCs
 * sehen nur, was ein Spieler im Sektor auch sehen würde (detected = 1).
 */
final class NpcCommander
{
    private FleetDispatcher $dispatcher;
    private array $profiles = [];
    private bool $schedule;
    private int $activity;
    /** Verhalten nach Schwierigkeit (NpcProfile::DIFFICULTY). */
    private array $diff;

    private ?Database $portal;

    /** Techtree im Format der CombatEngine (pro Lauf einmal geladen). */
    private ?array $combatTT = null;

    public function __construct(
        private Database $db,
        private string $slug,
        private array $cfg,
        ?Database $portal = null
    ) {
        $this->portal     = $portal;
        $this->dispatcher = new FleetDispatcher($db, $slug, $cfg, $portal);
        $this->schedule   = (int)($cfg['npc_schedule'] ?? 1) === 1;
        $this->activity   = (int)($cfg['npc_activity'] ?? 100);
        $this->diff       = NpcProfile::difficulty($cfg);
    }

    /** Ein online NPC denkt im Schnitt alle N Minuten über einen Angriff nach. */
    public int $thinkEvery = 20;

    /** Hyperfunk der NPCs; null = abgeschaltet. Für Tests vor run() setzbar. */
    public ?NpcChatter $chatter = null;

    /** @var array<int,int> NPC-Angriffe je Ziel in den letzten 24 h (inkl. laufender), pro Lauf gecacht */
    private array $attacksToday = [];

    /** @return string[] Protokollzeilen */
    public function run(): array
    {
        $this->profiles = NpcProfile::all($this->db);
        $log = [];

        if ($this->chatter === null && (int)($this->cfg['npc_chatter'] ?? 1) === 1) {
            $this->chatter = new NpcChatter($this->db, $this->slug, $this->profiles);
        }
        if ($this->chatter) {
            try {
                $n = $this->chatter->reactToBattles();
                if ($n) $log[] = "{$n} Funkspruch/-sprüche zu Kämpfen";
            } catch (\Throwable $e) {
                $log[] = 'Hyperfunk-Fehler: ' . $e->getMessage();
            }
        }

        // Erst den eigenen Sektor schützen, laufende Angriffe prüfen, dann (falls erlaubt) angreifen
        return array_merge($log, $this->defendSector(), $this->reconsider(), $this->attack());
    }

    // ─── Angriffe ────────────────────────────────────────────────────────────

    /**
     * Online-NPCs greifen an, wenn die Server-Einstellungen das Ziel erlauben
     * (npc_attack_players / npc_attack_npcs). Nie im eigenen Sektor und nie, solange
     * dem eigenen Sektor ein Angriff droht. Menschen sind durch Neulingsschutz und eine
     * Tagesobergrenze an NPC-Angriffen geschützt.
     *
     * Volle Stärke: alle Flotten daheim werden in Flotte 1 zusammengezogen (vorsichtige
     * NPCs mit risk < 40 behalten ihre Verteidigungsflotte 2). Machbarkeit: grobe
     * Schätzung (Heimatflotten, Türme, Verteidiger vor Ort/im Anflug, die Hälfte der
     * Heimatflotten gerade aktiver Sektornachbarn als mögliche Verstärkung), danach werden die besten Ziele mit der
     * echten CombatEngine durchgerechnet – angegriffen wird nur, was die Simulation gewinnt.
     */
    public function attack(): array
    {
        $vsPlayers = (int)($this->cfg['npc_attack_players'] ?? 0) === 1;
        $vsNpcs    = (int)($this->cfg['npc_attack_npcs']    ?? 0) === 1;
        if (!$vsPlayers && !$vsNpcs) return [];

        $log       = [];
        $now       = time();
        $maxPerDay = max(0, (int)($this->cfg['npc_attack_max_per_target_day'] ?? 2));
        $newbieSec = max(0, (int)($this->cfg['npc_newbie_protection_hours'] ?? 48)) * 3600;
        $limit     = (float)($this->cfg['attack_point_limit'] ?? 0.4);
        $targets   = null;

        foreach ($this->npcRows() as $pid => $npc) {
            $profile = $this->profiles[$pid] ?? null;
            if (!$profile || FleetDispatcher::isPaused($npc)) continue;
            if ($this->schedule && !NpcProfile::isOnline($profile, $now, $this->activity)) continue;
            if (random_int(1, max(1, $this->thinkEvery)) !== 1) continue;

            // Abklingzeit: 2 h (Aggression 100) bis 24 h (Aggression 0)
            // × Schwierigkeit; auf „Schwer“ kürzer, wenn ihn zuletzt ein Mensch angegriffen hat
            $cooldown = (2 + (100 - (int)$profile['aggression']) / 100 * 22) * 3600 * $this->diff['cooldown'];
            if ($this->diff['cooldown_grudge'] < 1.0 && $this->raidedByHuman((int)$pid)) $cooldown *= $this->diff['cooldown_grudge'];
            $cooldown = (int)$cooldown;
            if (!empty($profile['last_attack_at']) && strtotime($profile['last_attack_at']) > $now - $cooldown) continue;

            // Höchstes Gut: droht dem eigenen Sektor etwas, bleibt die Flotte daheim
            if ($this->sectorThreatened((int)$npc['sector_id'])) continue;

            // Alle Flotten daheim zusammenziehen; Flotte 1 muss frei sein (sie fliegt)
            $keepDef = (int)$profile['risk'] < 40;
            $slotRows = [];
            foreach ($this->db->fetchAll("SELECT slot_number, status, ships_json FROM fleets WHERE player_id=?", [$pid]) as $fr) {
                $slotRows[(int)$fr['slot_number']] = $fr;
            }
            if (($slotRows[1]['status'] ?? '') !== 'home') continue;
            $ships = []; $useSlots = [];
            foreach ($slotRows as $sn => $fr) {
                if ($fr['status'] !== 'home' || ($keepDef && $sn === 2)) continue;
                $useSlots[] = $sn;
                foreach (json_decode($fr['ships_json'] ?? '{}', true) ?: [] as $k => $q) {
                    if ((int)$q > 0) $ships[$k] = ($ships[$k] ?? 0) + (int)$q;
                }
            }
            if (!$ships || !$this->hasCombatShips($ships, $npc['race'])) continue;
            // Jäger nur so viele, wie die Träger der Angriffsflotte aufnehmen – ungetragene
            // Jäger fliegen mit Speed 9 und machen aus dem Angriff einen ETA-10-Anflug.
            // Der Rest bleibt in der Heimatflotte (Slot 0) und verteidigt.
            $leftover = $this->uncarried($ships, $npc['race']);
            foreach ($leftover as $k => $q) {
                $ships[$k] -= $q;
                if ($ships[$k] <= 0) unset($ships[$k]);
            }
            if (!$ships || !$this->hasCombatShips($ships, $npc['race'])) continue;
            $myPower = $this->power($ships, $npc['race']);
            if ($myPower <= 0) continue;

            $targets ??= $this->loadTargets();
            $grudges = $this->grudges($pid);
            $margin  = 2.0 - (int)$profile['risk'] / 100;     // Risiko 100 → 1,0×, Risiko 0 → 2,0×
            $myPts   = (int)$npc['points'];

            $cands = [];
            foreach ($targets as $tid => $t) {
                if ($tid === $pid || (int)$t['sector_id'] === (int)$npc['sector_id']) continue;
                if ((int)$t['is_npc'] === 1 ? !$vsNpcs : !$vsPlayers) continue;
                if (FleetDispatcher::isPaused($t)) continue;
                // Kein Pulk: fliegt schon ein NPC-Angriff auf das Ziel, sucht sich der nächste ein anderes
                if (($t['npc_incoming'] ?? 0) > 0) continue;
                if ($myPts > 0 && (int)$t['points'] < (int)floor($myPts * $limit)) continue;
                if ((int)$t['is_npc'] === 0) {
                    if ($newbieSec > 0 && !empty($t['created_at']) && strtotime($t['created_at']) > $now - $newbieSec) continue;
                    if ($maxPerDay > 0 && $this->attacksOnToday($tid) >= $maxPerDay) continue;
                }

                // Aufklärung ist nie perfekt: ±30 % Schätzfehler, stündlich neu.
                // Verteidigung = vor Ort + im Anflug + ein Teil der Sektornachbarn (Verstärkung)
                $noise = 0.7 + NpcProfile::roll($pid, "est:$tid:" . date('YmdH', $now)) * 0.6;
                $est   = ($t['def_power'] + 0.5 * $t['reinf_power']) * $noise;
                if ($myPower < $est * $margin) continue;

                $travel = $this->dispatcher->travelTime($npc, $ships, $tid, (int)$t['sector_num'], true);
                $score  = sqrt((int)$t['collectors'] + 5)
                        * (1 + $this->diff['grudge'] * ($grudges[$tid] ?? 0))
                        * min($myPower / max(1.0, $est), 3.0)
                        / max(1, $travel);
                $cands[] = ['t' => $t, 'score' => $score, 'noise' => $noise, 'travel' => $travel];
            }
            if (!$cands) continue;

            // Die besten Ziele mit der echten Kampf-Engine durchrechnen
            usort($cands, fn($a, $b) => $b['score'] <=> $a['score']);
            $best = null;
            $maxLoss = 25 + (int)$profile['risk'] * 0.4;     // akzeptierter HP-Verlust in %: 25 (vorsichtig) … 65 (wagemutig)
            foreach (array_slice($cands, 0, 3) as $c) {
                $sim = $this->simulate($ships, $npc['race'], (int)$c['t']['id'], $c['noise'], $c['travel']);
                if ($sim !== null && $sim['outcome'] === 'attacker_wins' && $sim['loss'] <= $maxLoss) { $best = $c['t']; break; }
            }
            if (!$best) continue;

            // Volle Stärke: alles Genutzte in Flotte 1 legen, die anderen Slots leeren
            // Übrige Jäger → Heimatflotte (Slot 0; fehlt sie, wird sie angelegt)
            if ($leftover && !isset($slotRows[0])) {
                $this->db->insert('fleets', ['player_id' => $pid, 'slot_number' => 0, 'ships_json' => '{}', 'status' => 'home', 'mission' => null]);
                $useSlots[] = 0;
            }
            // Ablage für die Jäger: Slot 0, sonst ein anderer genutzter Slot daheim
            $leftSlot = in_array(0, $useSlots, true) ? 0 : (array_values(array_diff($useSlots, [1]))[0] ?? -1);
            if ($leftover && $leftSlot < 0) continue;
            foreach ($useSlots as $sn) {
                $json = $sn === 1 ? $ships : ($sn === $leftSlot ? $leftover : []);
                $this->db->execute("UPDATE fleets SET ships_json = ? WHERE player_id = ? AND slot_number = ? AND status = 'home'",
                    [$json ? json_encode($json) : '{}', $pid, $sn]);
            }

            $res = $this->dispatcher->send($npc, 1, 'attack', (int)$best['sector_num'], (int)$best['system_num']);
            if (!$res['ok']) continue;

            $this->db->execute("UPDATE npc_profiles SET last_attack_at = ? WHERE player_id = ?", [date('Y-m-d H:i:s', $now), $pid]);
            $this->profiles[$pid]['last_attack_at'] = date('Y-m-d H:i:s', $now);
            $this->attacksToday[(int)$best['id']] = $this->attacksOnToday((int)$best['id']) + 1;
            $targets[(int)$best['id']]['npc_incoming'] = ($targets[(int)$best['id']]['npc_incoming'] ?? 0) + 1;
            $why = isset($grudges[(int)$best['id']]) ? ' (Vergeltung)' : '';
            $log[] = "#{$pid} greift #{$best['id']} an{$why} (ETA {$res['eta']} KT, Kraft "
                   . round($myPower) . " vs. ~" . round($best['def_power']) . ")";
        }
        return $log;
    }

    /**
     * Rückzug: Kurz vor dem Einschlag (≤ 3 KT) schaut ein Online-NPC – wie ein Spieler per
     * Sonde – noch einmal aufs Ziel. Gewinnt die Simulation gegen das, was jetzt dort steht
     * oder rechtzeitig zur Verteidigung ankommt, nicht mehr (oder würde der Sieg deutlich
     * mehr kosten als seine Schmerzgrenze), ruft er die Flotte zurück. Offline merkt er
     * nichts. Der Schätzfehler (±15 %) wird je KT einmal gewürfelt, die Prüfung jede Minute
     * kommt also im selben KT zum selben Ergebnis; Abklingzeit läuft normal weiter.
     */
    public function reconsider(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT f.player_id, f.slot_number, f.ships_json, f.target_player_id, f.arrives_in_ticks
               FROM fleets f JOIN players p ON p.id = f.player_id
              WHERE p.is_npc = 1 AND f.status = 'outbound' AND f.mission = 'attack'
                AND f.arrives_in_ticks BETWEEN 1 AND 3"
        );
        if (!$rows) return [];
        $log = []; $now = time(); $npcs = null;
        foreach ($rows as $f) {
            $pid     = (int)$f['player_id'];
            $tid     = (int)$f['target_player_id'];
            $eta     = (int)$f['arrives_in_ticks'];
            $profile = $this->profiles[$pid] ?? null;
            if (!$profile || $tid <= 0) continue;
            if ($this->schedule && !NpcProfile::isOnline($profile, $now, $this->activity)) continue;
            $npcs ??= $this->npcRows();
            $npc = $npcs[$pid] ?? null;
            $ships = array_filter(array_map('intval', json_decode($f['ships_json'] ?? '{}', true) ?: []));
            if (!$npc || !$ships) continue;

            $noise = 0.85 + NpcProfile::roll($pid, "recall:$tid:$eta:" . (int)$f['slot_number']) * 0.3;
            $sim   = $this->simulate($ships, $npc['race'], $tid, $noise, $eta);
            if ($sim === null) continue;
            $risk    = (int)$profile['risk'];
            $maxLoss = 25 + $risk * 0.4 + 15;                  // etwas mehr Luft als beim Losschicken
            $lost    = $sim['outcome'] !== 'attacker_wins';
            $costly  = !$lost && $sim['loss'] > $maxLoss && $risk < 70;   // Wagemutige ziehen Teuer-Siege durch
            if (!$lost && !$costly) continue;

            $res = $this->dispatcher->recall($pid, (int)$f['slot_number']);
            if ($res['ok']) {
                $log[] = "#{$pid} bricht Angriff auf #{$tid} ab (" . ($lost ? 'keine Siegchance' : 'zu teuer, ' . round($sim['loss']) . ' % Verlust')
                       . ", noch {$eta} KT)";
            }
        }
        return $log;
    }

    /** Alle möglichen Ziele mit Sektor, Koordinaten, Kollektoren und Verteidigungskraft. */
    private function loadTargets(): array
    {
        $targets = [];
        foreach ($this->db->fetchAll(
            "SELECT p.id, p.race, p.points, p.is_npc, p.created_at, p.last_active,
                    p.vacation_until, p.vacation_started_at, p.deletion_at,
                    sys.sector_id, sec.number AS sector_num, sys.system_number AS system_num,
                    COALESCE(c.quantity, 0) AS collectors
               FROM players p
               JOIN systems sys ON sys.player_id = p.id
               JOIN sectors sec ON sec.id = sys.sector_id
               LEFT JOIN collectors c ON c.player_id = p.id"
        ) as $t) {
            $t['id'] = (int)$t['id'];
            $t['units'] = [];   // [[ships|defenses, race, units], …]
            $targets[$t['id']] = $t;
        }

        // Alle eigenen Flotten des Ziels – auch unterwegs (Angriff, Verteidigung, Rückflug,
        // Mission): der NPC weiß nicht, wo sie gerade sind, und nutzt eine abwesende Flotte
        // nicht aus. Dazu fremde Verteidiger vor Ort oder im Anflug zum Ziel.
        $homePower = [];
        foreach ($this->db->fetchAll(
            "SELECT f.player_id, f.target_player_id, f.status, f.mission, f.ships_json, p.race
               FROM fleets f JOIN players p ON p.id = f.player_id"
        ) as $f) {
            $owner = (int)$f['player_id'];
            $units = json_decode($f['ships_json'] ?? '{}', true) ?: [];
            if (!$units) continue;
            if (isset($targets[$owner])) $targets[$owner]['units'][] = ['ships', $f['race'], $units];
            $helping = $f['status'] === 'defending' || ($f['status'] === 'outbound' && $f['mission'] === 'defend');
            $at = (int)$f['target_player_id'];
            if ($helping && $at !== $owner && isset($targets[$at])) $targets[$at]['units'][] = ['ships', $f['race'], $units];
            if ($f['status'] === 'home') $homePower[$owner] = ($homePower[$owner] ?? 0.0) + $this->power($units, $f['race']);
        }
        // Mögliche Verstärkung: Heimatflotten der Sektormitglieder, die gerade aktiv sind
        // (letzte 30 min – nur die können rechtzeitig reagieren; Sektor 1 hilft nicht)
        $activeSince = time() - 1800;
        $sectorPower = []; $activePower = [];
        foreach ($targets as $tid => $t) {
            $isActive = !empty($t['last_active']) && strtotime((string)$t['last_active']) >= $activeSince;
            $activePower[$tid] = $isActive ? ($homePower[$tid] ?? 0.0) : 0.0;
            $sectorPower[(int)$t['sector_id']] = ($sectorPower[(int)$t['sector_id']] ?? 0.0) + $activePower[$tid];
        }
        foreach ($targets as $tid => $t) {
            $targets[$tid]['reinf_power'] = (int)$t['sector_num'] === 1 ? 0.0
                : max(0.0, ($sectorPower[(int)$t['sector_id']] ?? 0.0) - $activePower[$tid]);
        }
        // Laufende NPC-Angriffe je Ziel (gegen Pulkbildung)
        foreach ($this->db->fetchAll(
            "SELECT f.target_player_id AS tid, COUNT(*) AS n FROM fleets f JOIN players a ON a.id = f.player_id
              WHERE a.is_npc = 1 AND f.mission = 'attack' AND f.status = 'outbound' GROUP BY f.target_player_id"
        ) as $r) {
            if (isset($targets[(int)$r['tid']])) $targets[(int)$r['tid']]['npc_incoming'] = (int)$r['n'];
        }

        $defs = [];
        foreach ($this->db->fetchAll("SELECT player_id, defense_type, quantity FROM defenses") as $d) {
            $defs[(int)$d['player_id']][$d['defense_type']] = (int)$d['quantity'];
        }
        foreach ($defs as $tid => $units) {
            if (isset($targets[$tid])) $targets[$tid]['units'][] = ['defenses', $targets[$tid]['race'], $units];
        }

        foreach ($targets as $tid => $t) {
            $att = 0.0; $hp = 0.0;
            foreach ($t['units'] as [$cat, $race, $units]) {
                [$a, $h] = $this->attHp($units, $race, $cat);
                $att += $a; $hp += $h;
            }
            $targets[$tid]['def_power'] = sqrt($att * $hp);
            unset($targets[$tid]['units']);
        }
        return $targets;
    }

    /** Wie oft haben NPCs dieses Ziel in den letzten 24 h angegriffen (inkl. laufender Angriffe)? */
    private function attacksOnToday(int $targetId): int
    {
        if (isset($this->attacksToday[$targetId])) return $this->attacksToday[$targetId];
        $since = date('Y-m-d H:i:s', time() - 86400);
        $done = (int)$this->db->fetchValue(
            "SELECT COUNT(*) FROM battle_reports br JOIN players a ON a.id = br.attacker_id
              WHERE a.is_npc = 1 AND br.defender_id = ? AND br.happened_at > ?",
            [$targetId, $since]
        );
        $flying = (int)$this->db->fetchValue(
            "SELECT COUNT(*) FROM fleets f JOIN players a ON a.id = f.player_id
              WHERE a.is_npc = 1 AND f.mission = 'attack' AND f.status = 'outbound' AND f.target_player_id = ?",
            [$targetId]
        );
        return $this->attacksToday[$targetId] = $done + $flying;
    }

    /** Gedächtnis: wer hat diesen NPC in den letzten 72 h angegriffen? attacker_id => Anzahl */
    private function grudges(int $pid): array
    {
        $out = [];
        foreach ($this->db->fetchAll(
            "SELECT attacker_id, COUNT(*) AS n FROM battle_reports
              WHERE defender_id = ? AND happened_at > ? GROUP BY attacker_id",
            [$pid, date('Y-m-d H:i:s', time() - 72 * 3600)]
        ) as $r) {
            $out[(int)$r['attacker_id']] = (int)$r['n'];
        }
        return $out;
    }

    /** Hat ein Mensch diesen NPC in den letzten 72 h angegriffen? */
    private function raidedByHuman(int $pid): bool
    {
        return (bool)$this->db->fetchValue(
            "SELECT 1 FROM battle_reports b JOIN players a ON a.id = b.attacker_id
              WHERE b.defender_id = ? AND a.is_npc = 0 AND b.happened_at > ? LIMIT 1",
            [$pid, date('Y-m-d H:i:s', time() - 72 * 3600)]
        );
    }

    /** Fliegt ein entdeckter Angriff von außen auf ein Mitglied dieses Sektors (≤ 6 KT)? */
    private function sectorThreatened(int $sectorId): bool
    {
        return (bool)$this->db->fetchValue(
            "SELECT 1 FROM fleets f
               JOIN systems t ON t.player_id = f.target_player_id
               JOIN systems a ON a.player_id = f.player_id
              WHERE f.mission = 'attack' AND f.status = 'outbound' AND f.detected = 1
                AND f.arrives_in_ticks <= 6 AND t.sector_id = ? AND a.sector_id <> t.sector_id
              LIMIT 1",
            [$sectorId]
        );
    }

    /** NPC-Zeilen inkl. Sektor (player_id => Zeile). */
    private function npcRows(): array
    {
        $out = [];
        foreach ($this->db->fetchAll(
            "SELECT p.*, sys.sector_id AS sector_id, sec.number AS sector_num, sys.system_number AS system_num
               FROM players p JOIN systems sys ON sys.player_id = p.id JOIN sectors sec ON sec.id = sys.sector_id
              WHERE p.is_npc = 1"
        ) as $n) {
            $out[(int)$n['id']] = $n;
        }
        return $out;
    }

    /**
     * Probekampf mit der CombatEngine gegen das, was beim Ziel steht oder zur Verteidigung
     * anfliegt (Mengen × Schätzfehler). Mit $arrival zählen anfliegende Verteidiger nur,
     * wenn sie spätestens mit dem Angreifer ankommen (sonst verpassen sie den Kampf).
     * Rückgabe: outcome + HP-Verlust des Angreifers in %.
     */
    private function simulate(array $ships, string $race, int $targetId, float $noise, ?int $arrival = null): ?array
    {
        try {
            $tgt = $this->db->fetchOne("SELECT race FROM players WHERE id = ?", [$targetId]);
            if (!$tgt) return null;
            $scale = fn(array $u) => array_map(fn($q) => (int)round((int)$q * $noise), array_filter($u, fn($q) => (int)$q > 0));

            $own = []; $groups = [];
            foreach ($this->db->fetchAll(
                "SELECT f.player_id, f.status, f.ships_json, f.arrives_in_ticks, p.race FROM fleets f JOIN players p ON p.id = f.player_id
                  WHERE f.player_id = ?
                     OR (f.target_player_id = ? AND f.mission = 'defend' AND f.status IN ('outbound','defending'))",
                [$targetId, $targetId]
            ) as $f) {
                // Eigene Flotten des Ziels zählen immer (auch unterwegs, siehe loadTargets);
                // fremde Verteidiger nur, wenn sie spätestens mit dem Angreifer ankommen.
                if ((int)$f['player_id'] !== $targetId && $arrival !== null
                    && $f['status'] === 'outbound' && (int)$f['arrives_in_ticks'] > $arrival) continue;
                $u = json_decode($f['ships_json'] ?? '{}', true) ?: [];
                if ((int)$f['player_id'] === $targetId) {
                    foreach ($u as $k => $q) $own[$k] = ($own[$k] ?? 0) + (int)$q;
                } elseif ($u) {
                    $groups[] = ['race' => $f['race'], 'fleet' => $scale($u), 'commander_def' => 0];
                }
            }
            array_unshift($groups, ['race' => $tgt['race'], 'fleet' => $scale($own), 'commander_def' => 0]);

            $towers = [];
            foreach ($this->db->fetchAll("SELECT defense_type, quantity FROM defenses WHERE player_id = ?", [$targetId]) as $d) {
                $towers[$d['defense_type']] = (int)$d['quantity'];
            }
            $buildings = $this->db->fetchAll("SELECT building_type, level FROM buildings WHERE player_id = ?", [$targetId]);

            $fleetAll = [];
            foreach ($groups as $g) foreach ($g['fleet'] as $k => $q) $fleetAll[$k] = ($fleetAll[$k] ?? 0) + $q;

            $r = CombatEngine::resolve(
                [['fleet' => $ships, 'player' => ['id' => 0, 'race' => $race], 'commander_att' => 0, '_race' => $race]],
                ['fleet' => $fleetAll, 'towers' => $scale($towers), 'player' => ['id' => $targetId, 'race' => $tgt['race']],
                 'commander_def' => 0, 'buildings' => $buildings, 'groups' => $groups],
                UnitTemplates::combatConfig($this->cfg), $this->combatTechtree()
            );
            return ['outcome' => (string)$r['outcome'], 'loss' => (float)($r['attacker']['loss_rate'] ?? 100)];
        } catch (\Throwable) {
            return null;
        }
    }

    /** Schiffe + Türme mit Basis- und Rassenwerten (Format wie cron/kt.php). */
    private function combatTechtree(): array
    {
        if ($this->combatTT !== null) return $this->combatTT;
        $tt = [];
        foreach (UnitTemplates::overlay(($this->portal ?? Database::portal())->fetchAll(
            "SELECT `key`, category, stats, race_stats FROM techtree_items WHERE category IN ('ships','defenses') AND active = 1"
        )) as $it) {
            $tt[$it['key']] = [
                'key' => $it['key'], 'category' => $it['category'],
                'stats'      => json_decode($it['stats'] ?? '{}', true) ?: [],
                'race_stats' => json_decode($it['race_stats'] ?? '{}', true) ?: [],
            ];
        }
        return $this->combatTT = $tt;
    }

    // ─── Sektorverteidigung ──────────────────────────────────────────────────

    public function defendSector(): array
    {
        $log = [];
        $now = time();

        // Entdeckte Angriffe, die noch unterwegs sind
        $threats = $this->db->fetchAll(
            "SELECT f.id, f.player_id AS attacker_id, f.target_player_id AS target_id,
                    f.arrives_in_ticks AS eta, f.ships_json,
                    att.race AS attacker_race, att_sys.sector_id AS attacker_sector,
                    t_sys.sector_id AS sector_id, t_sec.number AS sector_num, t_sys.system_number AS system_num
               FROM fleets f
               JOIN players att      ON att.id = f.player_id
               JOIN systems att_sys  ON att_sys.player_id = f.player_id
               JOIN systems t_sys    ON t_sys.player_id = f.target_player_id
               JOIN sectors t_sec    ON t_sec.id = t_sys.sector_id
              WHERE f.status = 'outbound' AND f.mission = 'attack' AND f.detected = 1
                AND f.arrives_in_ticks >= 1
              ORDER BY f.arrives_in_ticks ASC"
        );
        if (!$threats) return $log;

        // Angriffe auf dasselbe Ziel mit derselben Ankunft kämpfen gemeinsam
        $waves = [];
        foreach ($threats as $t) {
            // Sektorinterne Streitigkeiten: NPCs mischen sich nicht ein
            if ((int)$t['attacker_sector'] === (int)$t['sector_id']) continue;
            $key = $t['target_id'] . ':' . $t['eta'];
            $waves[$key] ??= $t + ['att_ships' => [], 'att_power' => 0.0];
            $ships = json_decode($t['ships_json'] ?? '{}', true) ?: [];
            foreach ($ships as $k => $q) $waves[$key]['att_ships'][$k] = ($waves[$key]['att_ships'][$k] ?? 0) + (int)$q;
            $waves[$key]['att_power'] += $this->power($ships, $t['attacker_race']);
        }

        $npcs = $this->npcRows();

        foreach ($waves as $w) {
            $targetId = (int)$w['target_id'];
            $eta      = (int)$w['eta'];

            // Bereits zugesagte Verteidigung: Ziel daheim + defending + Verteidiger im Anflug
            $defPower = $this->defensePower($targetId);

            foreach ($npcs as $pid => $npc) {
                if ($pid === $targetId || (int)$npc['sector_id'] !== (int)$w['sector_id']) continue;
                if (FleetDispatcher::isPaused($npc)) continue;
                $profile = $this->profiles[$pid] ?? null;
                if (!$profile) continue;
                if ($this->schedule && !NpcProfile::isOnline($profile, $now, $this->activity)) continue;

                // Genug Verteidigung beisammen → niemanden mehr hinschicken
                if ($defPower >= $w['att_power'] * $this->diff['help_goal']) break;

                // Selbst bald angegriffen → Flotte bleibt daheim
                if ($this->underThreat($pid)) continue;

                $slots   = (int)$profile['helpfulness'] >= $this->diff['help_slot1'] ? [2, 1] : [2];
                $radioed = false;
                foreach ($slots as $slot) {
                    $fleet = $this->db->fetchOne(
                        "SELECT status, ships_json FROM fleets WHERE player_id=? AND slot_number=?", [$pid, $slot]
                    );
                    $ships = $fleet ? array_filter(json_decode($fleet['ships_json'] ?? '{}', true) ?: [], fn($q) => (int)$q > 0) : [];
                    if (!$fleet || $fleet['status'] !== 'home' || !$ships) continue;
                    if (!$this->hasCombatShips($ships, $npc['race'])) continue;

                    $travel = $this->dispatcher->travelTime($npc, $ships, $targetId, (int)$w['sector_num'], false);
                    if ($travel > $eta) continue;          // käme zu spät
                    // Ankunft in KT $travel, verteidigt dort + $hold weitere KT →
                    // muss bis KT $eta bleiben: hold ≥ eta − travel (max. 3).
                    $need = $eta - $travel;
                    if ($need > 3) continue;               // noch zu früh, später losfliegen
                    $hold = min(3, $need + 1);             // + 1 KT Puffer für Nachzügler

                    // Aussichtslos? Vorsichtige NPCs opfern ihre Flotte nicht.
                    $myPower = $this->power($ships, $npc['race']);
                    if (($defPower + $myPower) < $w['att_power'] * 0.3 && (int)$profile['risk'] < 40) continue;

                    $res = $this->dispatcher->send($npc, $slot, 'defend' . $hold, (int)$w['sector_num'], (int)$w['system_num']);
                    if ($res['ok']) {
                        $defPower += $myPower;
                        if ($this->chatter && !$radioed) {
                            $radioed = true;
                            try {   // Funkspruch ist Kosmetik – darf die Verteidigung nie stoppen
                                $tName = (string)$this->db->fetchValue("SELECT player_name FROM players WHERE id = ?", [$targetId]);
                                $this->chatter->defending($npc, [
                                    'player_name' => $tName, 'coord' => $w['sector_num'] . ':' . $w['system_num'],
                                ], $slot, $travel);
                            } catch (\Throwable) {}
                        }
                        $log[] = "#{$pid} verteidigt #{$targetId} mit Flotte {$slot} (ETA {$travel}, Angriff in {$eta} KT, hält {$hold} KT)";
                    }
                }
            }
        }
        return $log;
    }

    // ─── Hilfen ──────────────────────────────────────────────────────────────

    /**
     * Grobe Kampfkraft (Lanchester): Σ Angriff × Σ HP, als Wurzel, damit sich
     * Werte addieren lassen.
     */
    public function power(array $ships, string $race): float
    {
        [$att, $hp] = $this->attHp($ships, $race, 'ships');
        return sqrt(max(0.0, $att * $hp));
    }

    /** Summe aus Angriff (+ halbe EMP-Lähmkraft) und HP einer Einheitenliste. */
    private function attHp(array $units, string $race, string $category): array
    {
        $units = array_filter($units, fn($q) => (int)$q > 0);
        $stats = $this->dispatcher->unitStats(array_keys($units), $race, $category);
        $att = 0.0; $hp = 0.0;
        foreach ($units as $k => $q) {
            $att += (int)$q * ((float)($stats[$k]['attack'] ?? 0) + 0.5 * (float)($stats[$k]['emp'] ?? $stats[$k]['defense'] ?? 0));
            $hp  += (int)$q * (float)($stats[$k]['hp'] ?? 0);
        }
        return [$att, $hp];
    }

    /** Kampfkraft, die beim Ziel steht oder unterwegs ist, um es zu verteidigen. */
    private function defensePower(int $targetId): float
    {
        $power = 0.0;
        $rows = $this->db->fetchAll(
            "SELECT f.ships_json, p.race FROM fleets f JOIN players p ON p.id = f.player_id
              WHERE (f.player_id = ? AND f.status IN ('home','defending'))
                 OR (f.target_player_id = ? AND f.mission = 'defend' AND f.status IN ('outbound','defending'))",
            [$targetId, $targetId]
        );
        foreach ($rows as $r) {
            $power += $this->power(json_decode($r['ships_json'] ?? '{}', true) ?: [], $r['race']);
        }
        return $power;
    }

    /** Fliegt auf diesen NPC ein entdeckter Angriff zu, der in ≤ 4 KT einschlägt? */
    private function underThreat(int $pid): bool
    {
        return (bool)$this->db->fetchValue(
            "SELECT 1 FROM fleets WHERE target_player_id = ? AND mission = 'attack' AND status = 'outbound'
                AND detected = 1 AND arrives_in_ticks <= 4 LIMIT 1",
            [$pid]
        );
    }

    /**
     * Schiffe, die keinen Trägerplatz finden (capacity_needed > 0, über der Summe der
     * capacity aller übrigen Schiffe). Rückgabe: [key => Anzahl, die zurückbleibt].
     */
    private function uncarried(array $ships, string $race): array
    {
        $stats = $this->dispatcher->shipStats(array_keys($ships), $race);
        $cap = 0;
        foreach ($ships as $k => $q) {
            if ((int)($stats[$k]['capacity_needed'] ?? 0) === 0) $cap += (int)$q * (int)($stats[$k]['capacity'] ?? 0);
        }
        $left = [];
        foreach ($ships as $k => $q) {
            $need = (int)($stats[$k]['capacity_needed'] ?? 0);
            if ($need <= 0) continue;
            $fit = min((int)$q, intdiv(max(0, $cap), $need));
            $cap -= $fit * $need;
            if ($q - $fit > 0) $left[$k] = (int)$q - $fit;
        }
        return $left;
    }

    private function hasCombatShips(array $ships, string $race): bool
    {
        foreach ($this->dispatcher->shipStats(array_keys($ships), $race) as $s) {
            if ((float)($s['attack'] ?? 0) > 0) return true;
        }
        return false;
    }
}
