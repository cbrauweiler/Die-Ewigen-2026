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

    public function __construct(
        private Database $db,
        private string $slug,
        private array $cfg,
        ?Database $portal = null
    ) {
        $this->dispatcher = new FleetDispatcher($db, $slug, $cfg, $portal);
        $this->schedule   = (int)($cfg['npc_schedule'] ?? 1) === 1;
        $this->activity   = (int)($cfg['npc_activity'] ?? 100);
    }

    /** @return string[] Protokollzeilen */
    public function run(): array
    {
        $this->profiles = NpcProfile::all($this->db);
        return $this->defendSector();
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

        $npcs = [];
        foreach ($this->db->fetchAll(
            "SELECT p.*, sys.sector_id AS sector_id FROM players p JOIN systems sys ON sys.player_id = p.id WHERE p.is_npc = 1"
        ) as $n) {
            $npcs[(int)$n['id']] = $n;
        }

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
                if ($defPower >= $w['att_power'] * 1.5) break;

                // Selbst bald angegriffen → Flotte bleibt daheim
                if ($this->underThreat($pid)) continue;

                $slots = (int)$profile['helpfulness'] >= 60 ? [2, 1] : [2];
                foreach ($slots as $slot) {
                    $fleet = $this->db->fetchOne(
                        "SELECT status, ships_json FROM fleets WHERE player_id=? AND slot_number=?", [$pid, $slot]
                    );
                    $ships = $fleet ? array_filter(json_decode($fleet['ships_json'] ?? '{}', true) ?: [], fn($q) => (int)$q > 0) : [];
                    if (!$fleet || $fleet['status'] !== 'home' || !$ships) continue;
                    if (!$this->hasCombatShips($ships, $npc['race'])) continue;

                    $travel = $this->dispatcher->travelTime($npc, $ships, $targetId, (int)$w['sector_num'], false);
                    if ($travel > $eta) continue;          // käme zu spät
                    // Ankunft in KT $travel, verteidigt $hold KT (inkl. Ankunfts-KT) →
                    // muss bis KT $eta bleiben: hold ≥ eta − travel + 1 (max. 3).
                    $need = $eta - $travel + 1;
                    if ($need > 3) continue;               // noch zu früh, später losfliegen
                    $hold = min(3, $need + 1);             // + 1 KT Puffer für Nachzügler

                    // Aussichtslos? Vorsichtige NPCs opfern ihre Flotte nicht.
                    $myPower = $this->power($ships, $npc['race']);
                    if (($defPower + $myPower) < $w['att_power'] * 0.3 && (int)$profile['risk'] < 40) continue;

                    $res = $this->dispatcher->send($npc, $slot, 'defend' . $hold, (int)$w['sector_num'], (int)$w['system_num']);
                    if ($res['ok']) {
                        $defPower += $myPower;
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
        $stats = $this->dispatcher->shipStats(array_keys(array_filter($ships, fn($q) => (int)$q > 0)), $race);
        $att = 0.0; $hp = 0.0;
        foreach ($ships as $k => $q) {
            $q = (int)$q;
            if ($q <= 0) continue;
            $att += $q * ((float)($stats[$k]['attack'] ?? 0) + 0.5 * (float)($stats[$k]['defense'] ?? 0));
            $hp  += $q * (float)($stats[$k]['hp'] ?? 0);
        }
        return sqrt(max(0.0, $att * $hp));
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

    private function hasCombatShips(array $ships, string $race): bool
    {
        foreach ($this->dispatcher->shipStats(array_keys($ships), $race) as $s) {
            if ((float)($s['attack'] ?? 0) > 0) return true;
        }
        return false;
    }
}
