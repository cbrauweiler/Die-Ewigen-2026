<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Ruhmeshalle: Rückblick jeder beendeten Runde.
 *
 * capture() hält den Stand einer Runde in der Portal-DB fest (`round_history` + `round_results`),
 * bevor er verloren geht:
 *  - beim Sieg des Erhabenen (RoundManager::finishRound, end_reason 'erhabener') – also VOR einer
 *    Battleround, die Punkte und Bestände noch verändert,
 *  - sonst beim Rundenreset (end_reason 'reset'), falls die Runde noch nicht festgehalten wurde.
 * Eine Runde = Server + Zeitpunkt des ersten Ticks (tick_log), daher nie doppelt.
 *
 * Gespeichert werden nur Spielinformationen, die in der Runde ohnehin öffentlich waren
 * (Rangliste, Allianzen, Sektoren) plus Rekorde aus den Kampfberichten.
 */
final class RoundRecap
{
    public const TOP_PLAYERS = 25;

    /** @return int|null id des neuen Eintrags, null wenn nichts festzuhalten war */
    public static function capture(int $serverId, Database $db, string $reason, ?int $winnerPid = null,
                                   ?Database $portal = null): ?int
    {
        $portal ??= Database::portal();
        $server = $portal->fetchOne("SELECT id, name FROM servers WHERE id = ?", [$serverId]);
        if (!$server) return null;

        $startedAt = $db->fetchValue("SELECT MIN(executed_at) FROM tick_log");
        if (!$startedAt) return null; // keine Runde gelaufen
        if ($portal->fetchValue("SELECT id FROM round_history WHERE server_id = ? AND started_at = ?", [$serverId, $startedAt])) {
            return null; // schon festgehalten (z. B. Sieg → Battleround → Reset)
        }
        $wtCount = (int)$db->fetchValue("SELECT COUNT(*) FROM tick_log WHERE type = 'wt'");

        // ── Spieler ─────────────────────────────────────────────────────────
        $alliances = [];
        try {
            foreach ($db->fetchAll("SELECT am.player_id, a.id, a.tag, a.name FROM alliance_members am
                                     JOIN alliances a ON a.id = am.alliance_id") as $r) {
                $alliances[(int)$r['player_id']] = $r;
            }
        } catch (\Throwable) {}

        $players = $db->fetchAll(
            "SELECT p.id, p.account_id, p.player_name, p.race, p.points, p.is_npc, p.war_artifacts, p.collectors_stolen,
                    COALESCE(c.quantity, 0) AS collectors, sec.number AS sn, sys.system_number AS sys_n,
                    sec.sector_name
               FROM players p
               LEFT JOIN collectors c ON c.player_id = p.id
               LEFT JOIN systems sys ON sys.player_id = p.id
               LEFT JOIN sectors sec ON sec.id = sys.sector_id
              ORDER BY p.points DESC, p.id ASC");
        if (!$players) return null;

        if ($winnerPid === null && $reason !== 'reset') $winnerPid = (int)$players[0]['id'];
        $byId = [];
        $rank = 0;
        foreach ($players as &$p) {
            $p['rank']  = ++$rank;
            $p['ally']  = $alliances[(int)$p['id']]['tag'] ?? null;
            $byId[(int)$p['id']] = $p;
        }
        unset($p);
        $pub = fn(array $p) => [
            'name' => $p['player_name'], 'race' => $p['race'], 'npc' => (int)$p['is_npc'] === 1,
            'ally' => $p['ally'], 'coord' => $p['sn'] !== null ? "{$p['sn']}:{$p['sys_n']}" : null,
        ];

        $top = [];
        foreach (array_slice($players, 0, self::TOP_PLAYERS) as $p) {
            $top[] = $pub($p) + ['rank' => $p['rank'], 'points' => (int)$p['points'], 'collectors' => (int)$p['collectors']];
        }

        // ── Allianzen + Sektoren ────────────────────────────────────────────
        $ally = [];
        foreach ($players as $p) {
            $a = $alliances[(int)$p['id']] ?? null;
            if (!$a) continue;
            $k = (int)$a['id'];
            $ally[$k] ??= ['tag' => $a['tag'], 'name' => $a['name'], 'points' => 0, 'members' => 0, 'collectors' => 0];
            $ally[$k]['points']     += (int)$p['points'];
            $ally[$k]['members']    += 1;
            $ally[$k]['collectors'] += (int)$p['collectors'];
        }
        usort($ally, fn($a, $b) => $b['points'] <=> $a['points']);

        $sectors = [];
        foreach ($players as $p) {
            if ($p['sn'] === null || (int)$p['sn'] === 1) continue; // Startsektor zählt nicht
            $k = (int)$p['sn'];
            $sectors[$k] ??= ['number' => $k, 'name' => $p['sector_name'], 'points' => 0, 'members' => 0];
            $sectors[$k]['points']  += (int)$p['points'];
            $sectors[$k]['members'] += 1;
        }
        usort($sectors, fn($a, $b) => $b['points'] <=> $a['points']);

        // ── Kämpfe (in Blöcken, nur die nötigen JSON-Teile) ─────────────────
        $battles = 0; $stolenTotal = 0; $destroyed = 0;
        $atkWins = []; $defWins = []; $biggest = null;
        $lastId = 0;
        while (true) {
            $rows = $db->fetchAll(
                "SELECT id, winner, defender_id, happened_at,
                        JSON_EXTRACT(result_json, '$.attackers')            AS att,
                        JSON_EXTRACT(result_json, '$.defender.lost_points') AS dl,
                        JSON_EXTRACT(result_json, '$.defender.player_name') AS dn
                   FROM battle_reports WHERE id > ? ORDER BY id LIMIT 500", [$lastId]);
            if (!$rows) break;
            foreach ($rows as $r) {
                $lastId = (int)$r['id'];
                $battles++;
                $att  = json_decode((string)$r['att'], true) ?: [];
                $lost = array_sum(array_map('intval', (array)(json_decode((string)$r['dl'], true) ?: [])));
                $names = [];
                foreach ($att as $a) {
                    $lost        += (int)($a['lost_points'] ?? 0);
                    $stolenTotal += (int)($a['collectors_stolen'] ?? 0);
                    $names[]      = (string)($a['player_name'] ?? '?');
                    if ($r['winner'] === 'attacker') {
                        $pid = (int)($a['player_id'] ?? 0);
                        $atkWins[$pid] = ($atkWins[$pid] ?? 0) + 1;
                    }
                }
                if ($r['winner'] === 'defender' && $r['defender_id']) {
                    $defWins[(int)$r['defender_id']] = ($defWins[(int)$r['defender_id']] ?? 0) + 1;
                }
                $destroyed += $lost;
                if (!$biggest || $lost > $biggest['points']) {
                    $biggest = ['points' => $lost, 'attackers' => array_values(array_unique($names)),
                                'defender' => (string)(json_decode((string)$r['dn'], true) ?? '?'),
                                'winner' => $r['winner'], 'at' => $r['happened_at']];
                }
            }
        }

        // ── Rekorde ─────────────────────────────────────────────────────────
        $best = function (callable $val) use ($players): ?array {
            $b = null; $bv = 0;
            foreach ($players as $p) { $v = (int)$val($p); if ($v > $bv) { $bv = $v; $b = $p; } }
            return $b ? ['p' => $b, 'v' => $bv] : null;
        };
        $fromMap = function (array $map) use ($byId): ?array {
            if (!$map) return null;
            arsort($map);
            $pid = (int)array_key_first($map);
            return isset($byId[$pid]) ? ['p' => $byId[$pid], 'v' => (int)$map[$pid]] : null;
        };
        $records = [];
        foreach ([
            'collectors' => [$best(fn($p) => $p['collectors']),        '🛰', 'Kollektorbaron',      'Kollektoren'],
            'stolen'     => [$best(fn($p) => $p['collectors_stolen']), '🏴', 'Kollektorräuber',     'erbeutete Kollektoren'],
            'artifacts'  => [$best(fn($p) => $p['war_artifacts']),     '⚔', 'Kriegsherr',          'Kriegsartefakte'],
            'attacker'   => [$fromMap($atkWins),                        '🗡', 'Gefürchtetster Angreifer', 'gewonnene Angriffe'],
            'defender'   => [$fromMap($defWins),                        '🛡', 'Fels in der Brandung', 'abgewehrte Angriffe'],
        ] as $k => [$r, $icon, $title, $unit]) {
            if ($r) $records[$k] = ['icon' => $icon, 'title' => $title, 'unit' => $unit, 'value' => $r['v']] + $pub($r['p']);
        }

        $winner = $winnerPid ? ($byId[$winnerPid] ?? null) : null;
        $humans = array_filter($players, fn($p) => (int)$p['is_npc'] === 0);
        $raceCount = array_count_values(array_column($humans, 'race'));

        $data = [
            'top'       => $top,
            'alliances' => array_slice($ally, 0, 10),
            'sectors'   => array_slice($sectors, 0, 5),
            'records'   => $records,
            'biggest_battle' => $biggest && $biggest['points'] > 0 ? $biggest : null,
            'totals'    => [
                'players'    => count($humans),
                'npcs'       => count($players) - count($humans),
                'battles'    => $battles,
                'stolen'     => $stolenTotal,
                'destroyed'  => $destroyed,
                'collectors' => array_sum(array_map(fn($p) => (int)$p['collectors'], $players)),
                'points'     => array_sum(array_map(fn($p) => (int)$p['points'], $players)),
                'races'      => $raceCount,
            ],
            'winner' => $winner ? $pub($winner) + ['points' => (int)$winner['points'], 'collectors' => (int)$winner['collectors']] : null,
        ];

        $portal->beginTransaction();
        try {
            $roundNo = (int)$portal->fetchValue("SELECT COUNT(*) FROM round_history WHERE server_id = ?", [$serverId]) + 1;
            $id = $portal->insert('round_history', [
                'server_id'    => $serverId,
                'server_name'  => $server['name'],
                'round_no'     => $roundNo,
                'started_at'   => $startedAt,
                'ended_at'     => date('Y-m-d H:i:s'),
                'end_reason'   => $reason,
                'wt_count'     => $wtCount,
                'player_count' => count($humans),
                'winner_name'  => $winner['player_name'] ?? null,
                'winner_race'  => $winner['race'] ?? null,
                'winner_account_id' => $winner && (int)$winner['is_npc'] === 0 ? (int)$winner['account_id'] : null,
                'data'         => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            // Platzierungen aller Menschen (für „Deine Runden“); Accounts, die es nicht mehr gibt → NULL
            $known = array_flip(array_map('intval', array_column(
                $portal->fetchAll("SELECT id FROM accounts WHERE id IN (" . (implode(',', array_map(fn($p) => (int)$p['account_id'], $humans)) ?: '0') . ")"), 'id')));
            foreach (array_chunk($humans, 200) as $chunk) {
                $vals = []; $args = [];
                foreach ($chunk as $p) {
                    $vals[] = '(?,?,?,?,?,?,?,?,?)';
                    array_push($args, $id, isset($known[(int)$p['account_id']]) ? (int)$p['account_id'] : null,
                        mb_substr((string)$p['player_name'], 0, 32), (string)$p['race'], $p['rank'], (int)$p['points'],
                        (int)$p['collectors'], $p['ally'], (int)$p['id'] === (int)$winnerPid ? 1 : 0);
                }
                $portal->execute("INSERT INTO round_results (round_id, account_id, player_name, race, rank_no, points, collectors, alliance_tag, is_winner)
                                  VALUES " . implode(',', $vals), $args);
            }
            $portal->commit();
        } catch (\Throwable $e) {
            $portal->rollback();
            throw $e;
        }
        return $id;
    }
}
