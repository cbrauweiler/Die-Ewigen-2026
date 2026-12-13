<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Flotten losschicken (Angriff / Verteidigung) – gemeinsame Logik für
 * Spieler (MilitaryController) und NPCs (NpcCommander).
 *
 * Prüft alle Spielregeln (Pause-Status, Ziel, Punktegrenze, Flottenstatus),
 * berechnet die Reisezeit (Distanz, langsamstes Schiff, Trägerkapazität,
 * Sprungfeldbegrenzer), würfelt die Scanner-Erkennung, benachrichtigt das Ziel
 * und setzt die Flotte auf 'outbound'.
 */
final class FleetDispatcher
{
    public const MISSIONS = ['attack', 'defend1', 'defend2', 'defend3'];

    /** Fallback-Geschwindigkeiten, falls im Techtree keine hinterlegt ist. */
    private const DEFAULT_SPEEDS = ['jaeger'=>2,'jagdboot'=>2,'zerstoerer'=>3,'kreuzer'=>3,'schlachtschiff'=>4,'bomber'=>3,'transmitterschiff'=>2,'traeger'=>4];

    private Database $portal;
    private array $statsCache = [];

    public function __construct(
        private Database $db,
        private string $slug,
        private array $cfg,
        ?Database $portal = null
    ) {
        $this->portal = $portal ?? Database::portal();
    }

    /**
     * Schickt Flotte $slot von $player zum System $targetSec:$targetSys.
     *
     * @return array{ok:bool, error?:string, eta?:int, target_id?:int, mission?:string}
     */
    public function send(array $player, int $slot, string $mission, int $targetSec, int $targetSys): array
    {
        $db  = $this->db;
        $pid = (int)$player['id'];

        if ($slot < 1 || $slot > 3)                   return $this->fail('Ungültiger Flottenslot.');
        if (!in_array($mission, self::MISSIONS, true)) return $this->fail('Ungültige Mission.');
        $isAttack = $mission === 'attack';

        // Eigener Pause-Status (Urlaubs- oder Löschmodus): keine Flottenbewegungen erlaubt.
        if (self::isPaused($player)) {
            return $this->fail('Im Urlaubs- oder Löschmodus können keine Flotten verschickt werden.');
        }

        // Ziel auflösen
        $target = $db->fetchOne(
            "SELECT p.id, p.points, p.vacation_until, p.vacation_started_at, p.deletion_at
               FROM players p
               JOIN systems sys ON sys.player_id = p.id
               JOIN sectors sec ON sec.id = sys.sector_id
              WHERE sec.number = ? AND sys.system_number = ?",
            [$targetSec, $targetSys]
        );
        if (!$target)                       return $this->fail("Ziel {$targetSec}:{$targetSys} nicht gefunden.");
        if ((int)$target['id'] === $pid)    return $this->fail('Du kannst dich nicht selbst angreifen.');

        // Eigene Allianz und Bündnispartner dürfen nicht angegriffen werden
        if ($isAttack && self::isFriendly($db, $pid, (int)$target['id'])) {
            return $this->fail('Mitglieder deiner Allianz und verbündeter Allianzen können nicht angegriffen werden.');
        }

        // Zwangsurlaub / manueller Urlaub / Löschmodus: Ziel kann nicht angegriffen werden
        if ($isAttack && self::isPaused($target)) {
            return $this->fail('Dieser Spieler ist im Urlaubs- oder Löschmodus und kann nicht angegriffen werden.');
        }

        // Flotte prüfen
        $fleet  = $db->fetchOne("SELECT * FROM fleets WHERE player_id=? AND slot_number=?", [$pid, $slot]);
        $fShips = $fleet ? array_filter(json_decode($fleet['ships_json'] ?? '{}', true) ?: [], fn($q) => (int)$q > 0) : [];
        if (!$fleet || !$fShips)            return $this->fail("Flotte {$slot} ist leer.");
        if ($fleet['status'] !== 'home')    return $this->fail("Flotte {$slot} ist bereits unterwegs.");

        // Punktegrenze prüfen (nur Angriffsmissionen)
        if ($isAttack) {
            $limit     = (float)($this->cfg['attack_point_limit'] ?? 0.4);
            $myPts     = (int)($player['points'] ?? 0);
            $minTarget = (int)floor($myPts * $limit);
            if ($myPts > 0 && (int)$target['points'] < $minTarget) {
                return $this->fail(sprintf(
                    'Ziel ist zu schwach (min. %s Punkte erforderlich, Ziel hat %s Punkte).',
                    number_format($minTarget, 0, ',', '.'),
                    number_format((int)$target['points'], 0, ',', '.')
                ));
            }
        }

        $travelTime = $this->travelTime($player, $fShips, (int)$target['id'], $targetSec, $isAttack);

        $defendTicks = match ($mission) { 'defend1' => 1, 'defend2' => 2, 'defend3' => 3, default => 0 };

        $targetBld = $this->buildingSet((int)$target['id']);

        if ($isAttack) {
            // Scanner-Erkennung beim Ziel (einmalig beim Absenden)
            $detected = 0;
            if (isset($targetBld['neutronenscanner']))   $detected = 1;
            elseif (isset($targetBld['tachyonscanner'])) $detected = mt_rand(1, 100) <= 66 ? 1 : 0;
            elseif (isset($targetBld['weltraumscanner'])) $detected = mt_rand(1, 100) <= 33 ? 1 : 0;

            if ($detected) {
                // getarnte Schiffe (Tarnvorrichtung, Original: Z-Zerstörer) werden nicht gemeldet
                $shipCount = array_sum(\DieEwigen\Models\Techtree::visibleShips((string)$player['race'], $fShips));
                $origin    = $this->originLabel($pid, true);
                $db->insert('messages', [
                    'player_id' => $target['id'],
                    'type'      => 'combat',
                    'subject'   => '⚔ Feindliche Flotte entdeckt',
                    'body'      => "Eine feindliche Flotte von {$origin} wurde entdeckt!\nSchiffe: {$shipCount} | ETA: {$travelTime}",
                    'sent_at'   => date('Y-m-d H:i:s'),
                ]);
                // Warnung per Mail/Push/Discord (nur Warteschlange, Versand im Cron)
                AttackNotify::queueAttack($db, $this->slug, $this->cfg, (int)$target['id'], $origin, $shipCount, $travelTime);
            }
        } else {
            $detected = 1; // Verteidiger immer sichtbar
            $origin   = $this->originLabel($pid, false);
            $db->insert('messages', [
                'player_id' => $target['id'],
                'type'      => 'combat',
                'subject'   => '🛡 Verbündete Flotte entdeckt',
                'body'      => "Eine Verteidigungsflotte von {$origin} wurde entdeckt.\nETA: {$travelTime}",
                'sent_at'   => date('Y-m-d H:i:s'),
            ]);
        }

        $db->execute(
            "UPDATE fleets SET status=?, mission=?, target_player_id=?, arrives_in_ticks=?, ticks_total=?, defend_ticks=?, detected=?
             WHERE player_id=? AND slot_number=?",
            ['outbound', $isAttack ? 'attack' : 'defend', $target['id'], $travelTime, $travelTime,
             $defendTicks ?: null, $detected, $pid, $slot]
        );

        ActionLog::player($this->slug, $pid, 'fleet_send', [
            'slot'             => $slot,
            'mission'          => $mission,
            'target_player_id' => (int)$target['id'],
            'target_coord'     => "{$targetSec}:{$targetSys}",
            'ships_total'      => array_sum(array_map('intval', $fShips)),
            'eta_kt'           => $travelTime,
        ]);

        return ['ok' => true, 'eta' => $travelTime, 'target_id' => (int)$target['id'], 'mission' => $mission];
    }

    /**
     * Reisezeit in KT für die Schiffe $ships von $player zum Ziel.
     * Nah (eigener Sektor) = Basisgeschwindigkeit, ±2 Sektoren = +1, weiter = +2.
     * Basisgeschwindigkeit = langsamstes Schiff; Jäger zählen nicht, solange die
     * Trägerkapazität (stats.capacity) alle aufnimmt. Bei Angriffen +1 KT je
     * Sprungfeldbegrenzer beim Ziel bzw. im Zielsektor.
     */
    public function travelTime(array $player, array $ships, int $targetId, int $targetSec, bool $isAttack): int
    {
        $pid       = (int)$player['id'];
        $mySector  = (int)($this->db->fetchValue(
            "SELECT sec.number FROM systems sys JOIN sectors sec ON sec.id = sys.sector_id WHERE sys.player_id = ?", [$pid]
        ) ?? 0);
        $secDiff   = abs($mySector - $targetSec);
        $stats     = $this->shipStats(array_keys(array_filter($ships, fn($q) => (int)$q > 0)), $player['race'] ?? 'eternal');

        $carrierCap = 0;
        foreach ($ships as $k => $q) {
            if ($q > 0) $carrierCap += (int)$q * (int)($stats[$k]['capacity'] ?? 0);
        }
        $jaeger  = (int)($ships['jaeger'] ?? 0);
        $carried = min($jaeger, $carrierCap);

        $baseSpeed = 0;
        foreach ($ships as $k => $q) {
            if ($q <= 0) continue;
            if ($k === 'jaeger' && $carried >= $q) continue;
            $spd = (int)($stats[$k]['speed'] ?? 0);
            if ($spd === 0) $spd = self::DEFAULT_SPEEDS[$k] ?? 3;
            $baseSpeed = max($baseSpeed, $spd);
        }
        if ($baseSpeed === 0) $baseSpeed = 2;

        $travel = $baseSpeed + ($secDiff === 0 ? 0 : ($secDiff <= 2 ? 1 : 2));

        if ($isAttack) {
            // Sprungfeldbegrenzer beim Ziel: +1 KT, aufgehoben durch Sprungfeldfrequenzmodulator.
            $myRes = array_flip(array_column(
                $this->db->fetchAll("SELECT research_type FROM research WHERE player_id=?", [$pid]), 'research_type'
            ));
            if (isset($this->buildingSet($targetId)['sprungfeldbegrenzer']) && !isset($myRes['sprungfeldfrequenzmodulator'])) {
                $travel++;
            }
            // Sektor-Sprungfeldbegrenzer (Gebäude des Sektorkommandanten im Zielsektor): +1 KT.
            try {
                $commanderId = (int)($this->db->fetchValue("SELECT commander_id FROM sectors WHERE number = ?", [$targetSec]) ?? 0);
                if ($commanderId > 0 && $this->db->fetchOne(
                    "SELECT 1 FROM buildings WHERE player_id = ? AND building_type = 'sektorsprungfeldbegrenzer'", [$commanderId]
                )) {
                    $travel++;
                }
            } catch (\Throwable) {
                // Sektorpolitik noch nicht eingerichtet → ignorieren
            }
        }
        return $travel;
    }

    /**
     * Befreundet = gleiche Allianz oder Allianzen mit angenommenem Bündnis (treaty).
     * Befreundete Spieler dürfen sich nicht angreifen (Losschicken + Prüfung im KT).
     */
    public static function isFriendly(Database $db, int $a, int $b): bool
    {
        try {
            $rows = $db->fetchAll("SELECT player_id, alliance_id FROM alliance_members WHERE player_id IN (?, ?)", [$a, $b]);
            $ally = array_column($rows, 'alliance_id', 'player_id');
            $aa = (int)($ally[$a] ?? 0);
            $ab = (int)($ally[$b] ?? 0);
            if (!$aa || !$ab) return false;
            if ($aa === $ab) return true;
            return (bool)$db->fetchValue(
                "SELECT 1 FROM alliance_diplomacy WHERE type = 'treaty' AND accepted = 1
                   AND ((alliance_id = ? AND target_alliance_id = ?) OR (alliance_id = ? AND target_alliance_id = ?))
                 LIMIT 1",
                [$aa, $ab, $ab, $aa]
            );
        } catch (\Throwable) {
            return false;
        }
    }

    /** Ist ein Spieler im Urlaubs- oder Löschmodus? */
    public static function isPaused(array $p): bool
    {
        return (!empty($p['vacation_until']) && strtotime($p['vacation_until']) > time())
            || !empty($p['vacation_started_at'])
            || !empty($p['deletion_at']);
    }

    /** Schiffswerte inkl. rassenspezifischer Überschreibungen. */
    public function shipStats(array $keys, string $race): array
    {
        return $this->unitStats($keys, $race, 'ships');
    }

    /** Werte von Schiffen oder Verteidigungsanlagen ($category 'ships'|'defenses'), gecacht. */
    public function unitStats(array $keys, string $race, string $category): array
    {
        $out = [];
        $missing = [];
        foreach ($keys as $k) {
            $ck = "$category|$race|$k";
            if (array_key_exists($ck, $this->statsCache)) {
                if ($this->statsCache[$ck] !== null) $out[$k] = $this->statsCache[$ck];
            } else {
                $missing[] = $k;
            }
        }
        if (!$missing) return $out;
        $keys = $missing;
        $ph   = implode(',', array_fill(0, count($keys), '?'));
        $rows = UnitTemplates::overlay($this->portal->fetchAll(
            "SELECT `key`, stats, race_stats FROM techtree_items WHERE category=? AND `key` IN ($ph)",
            [$category, ...array_values($keys)]
        ));
        $out = [];
        foreach ($rows as $r) {
            $s  = json_decode($r['stats']      ?? '{}', true) ?: [];
            $rs = json_decode($r['race_stats'] ?? '{}', true) ?: [];
            if (!empty($rs[$race]) && is_array($rs[$race])) {
                foreach (['hp','attack','emp','speed','capacity','capacity_needed','support_carries','support_needs'] as $f) {
                    if (isset($rs[$race][$f])) $s[$f] = $rs[$race][$f];
                }
            }
            $out[$r['key']] = $s;
            $this->statsCache["$category|$race|{$r['key']}"] = $s;
        }
        foreach ($keys as $k) {
            $this->statsCache["$category|$race|$k"] ??= null;   // unbekannt → nicht erneut abfragen
        }
        return $out;
    }

    private function buildingSet(int $playerId): array
    {
        return array_flip(array_column(
            $this->db->fetchAll("SELECT building_type FROM buildings WHERE player_id=?", [$playerId]), 'building_type'
        ));
    }

    /**
     * Flotte zurückrufen (Spieler über MilitaryController, NPCs über NpcCommander).
     * Noch nicht abgeflogen → sofort daheim; unterwegs → Rückreise = bereits geflogene
     * KT; verteidigend → volle Strecke. Das Ziel erfährt den Rückzug nur, wenn es die
     * Flotte vorher gesehen hat (Angriff entdeckt bzw. Verteidigung angekommen).
     * Rückgabe: ['ok' => bool, 'message' => …] bzw. ['ok' => false, 'error' => …].
     */
    public function recall(int $pid, int $slot): array
    {
        $db    = $this->db;
        $fleet = $db->fetchOne("SELECT * FROM fleets WHERE player_id=? AND slot_number=?", [$pid, $slot]);
        if (!$fleet || !in_array($fleet['status'], ['outbound', 'defending'], true)) {
            return $this->fail("Flotte {$slot} kann nicht zurückgerufen werden.");
        }
        $ticksLeft    = (int)($fleet['arrives_in_ticks'] ?? 0);
        $ticksTotal   = (int)($fleet['ticks_total'] ?? $ticksLeft);
        $prevTargetId = (int)($fleet['target_player_id'] ?? 0);
        $prevMission  = $fleet['mission'] ?? '';
        $prevDetected = (int)($fleet['detected'] ?? 0);
        $prevStatus   = $fleet['status'];

        if ($prevStatus === 'outbound' && $ticksLeft >= $ticksTotal) {
            $db->execute(
                "UPDATE fleets SET status='home', mission=NULL, target_player_id=NULL,
                 arrives_in_ticks=NULL, ticks_total=NULL, defend_ticks=NULL, defend_ticks_remaining=NULL
                 WHERE player_id=? AND slot_number=?",
                [$pid, $slot]
            );
            $msg = "Flotte {$slot} sofort zurückgekehrt (noch nicht abgeflogen).";
        } else {
            $returnTicks = max(1, $prevStatus === 'defending' ? $ticksTotal : $ticksTotal - $ticksLeft);
            $db->execute(
                "UPDATE fleets SET status='returning', mission='return', target_player_id=NULL,
                 arrives_in_ticks=?, defend_ticks=NULL, defend_ticks_remaining=NULL
                 WHERE player_id=? AND slot_number=?",
                [$returnTicks, $pid, $slot]
            );
            $msg = "Flotte {$slot} wurde zurückgerufen (Rückreise: {$returnTicks} KT).";
        }

        if ($prevTargetId > 0 && $prevDetected === 1) {
            $origin   = $this->originLabel($pid, true);
            $isAttack = ($prevMission === 'attack');
            $db->insert('messages', [
                'player_id' => $prevTargetId,
                'type'      => 'combat',
                'subject'   => $isAttack ? '↩ Feindliche Flotte zurückgezogen' : '↩ Verbündete Flotte zurückgezogen',
                'body'      => $isAttack
                    ? ($prevStatus === 'defending'
                        ? "Die feindliche Flotte von {$origin} hat sich zurückgezogen."
                        : "Die feindliche Flotte von {$origin} hat sich vor dem Einschlag zurückgezogen.")
                    : "Die verbündete Flotte von {$origin} hat sich zurückgezogen.",
                'sent_at'   => date('Y-m-d H:i:s'),
            ]);
        }

        ActionLog::player($this->slug, $pid, 'fleet_recall', ['slot' => $slot, 'prev_status' => $prevStatus]);
        return ['ok' => true, 'message' => $msg];
    }

    /** "1:3 (Name)" bei Angriffen, "1:3 Name" bei Verteidigung (wie bisher). */
    private function originLabel(int $pid, bool $parens): string
    {
        $s = $this->db->fetchOne(
            "SELECT sec.number AS sn, sys.system_number AS sys_n, p.player_name
               FROM players p JOIN systems sys ON sys.player_id=p.id JOIN sectors sec ON sec.id=sys.sector_id
              WHERE p.id=?", [$pid]
        );
        if (!$s) return 'unbekannt';
        return $parens ? "{$s['sn']}:{$s['sys_n']} ({$s['player_name']})" : "{$s['sn']}:{$s['sys_n']} {$s['player_name']}";
    }

    private function fail(string $msg): array
    {
        return ['ok' => false, 'error' => $msg];
    }
}
