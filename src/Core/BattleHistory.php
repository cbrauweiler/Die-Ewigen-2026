<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Kampfarchiv eines Spielers (Statistik → „Kämpfe“): alle Kämpfe der Runde mit eigener Beteiligung,
 * direkt aus `battle_reports` – unabhängig davon, ob die Nachricht zum Kampf gelöscht wurde.
 * EINZIGE Stelle für „war beteiligt“ (auch Zugriff auf /battle-report/{id}).
 *
 * Rolle:  attack = eigener Angriff (auch als Mitangreifer), defense = selbst angegriffen,
 *         assist = als Verbündeter verteidigt.
 * Erfolg: Angriff → Angreifer siegt, Verteidigung/Beistand → Verteidiger hält stand;
 *         beide vernichtet → draw (weder noch).
 */
final class BattleHistory
{
    public const PER_PAGE = 25;
    public const ROLES    = ['attack' => 'Angriff', 'defense' => 'Verteidigung', 'assist' => 'Beistand'];
    public const RESULTS  = ['win' => 'Erfolgreich', 'loss' => 'Gescheitert', 'draw' => 'Beide vernichtet'];

    /** Rolle des Spielers in einem Kampf oder null. $atts/$groups wie in result_json. */
    public static function role(int $pid, int $attackerId, int $defenderId, array $atts, array $groups): ?string
    {
        if ($defenderId === $pid) return 'defense';
        if ($attackerId === $pid) return 'attack';
        foreach ($atts as $a)   if ((int)($a['player_id'] ?? 0) === $pid) return 'attack';
        foreach ($groups as $g) if ((int)($g['player_id'] ?? 0) === $pid) return 'assist';
        return null;
    }

    /** Darf der Spieler diesen Bericht (Zeile aus battle_reports) lesen? */
    public static function canRead(array $report, int $pid): bool
    {
        $d = json_decode((string)$report['result_json'], true) ?: [];
        return self::role($pid, (int)$report['attacker_id'], (int)$report['defender_id'],
            (array)($d['attackers'] ?? []), (array)($d['defender']['groups'] ?? [])) !== null;
    }

    /** Alle Kämpfe des Spielers, neueste zuerst. */
    public static function all(Database $db, int $pid): array
    {
        // Nur die nötigen JSON-Teile (nie den techtree_snapshot). Mitangreifer/Verbündete: grober Textfilter
        // (viel schneller als JSON_CONTAINS, MySQL speichert JSON mit Leerzeichen), genau prüft role().
        $rows = $db->fetchAll(
            "SELECT id, attacker_id, defender_id, winner, happened_at,
                    JSON_EXTRACT(result_json, '$.attackers')            AS att,
                    JSON_EXTRACT(result_json, '$.attacker')             AS att_old,
                    JSON_EXTRACT(result_json, '$.defender.groups')      AS dgroups,
                    JSON_EXTRACT(result_json, '$.defender.lost_points') AS dlost,
                    JSON_EXTRACT(result_json, '$.defender.player_name') AS dname,
                    JSON_EXTRACT(result_json, '$.defender.coord')       AS dcoord
               FROM battle_reports
              WHERE attacker_id = ? OR defender_id = ?
                 OR CAST(result_json AS BINARY) LIKE ? OR CAST(result_json AS BINARY) LIKE ?
              ORDER BY happened_at DESC, id DESC",
            [$pid, $pid, '%"player_id":' . $pid . '%', '%"player_id": ' . $pid . '%']
        );

        $out = [];
        foreach ($rows as $r) {
            $atts = json_decode((string)$r['att'], true) ?: [];
            if (!$atts && is_array($old = json_decode((string)$r['att_old'], true))) {
                $atts = [$old + ['player_id' => (int)$r['attacker_id']]];   // altes Berichtsformat
            }
            $groups = json_decode((string)$r['dgroups'], true) ?: [];
            $role   = self::role($pid, (int)$r['attacker_id'], (int)$r['defender_id'], $atts, $groups);
            if ($role === null) continue;

            $mine = array_filter($atts, fn($a) => (int)($a['player_id'] ?? 0) === $pid);
            $cols = match ($role) {
                'attack'  => (int)array_sum(array_column($mine, 'collectors_stolen')),
                'defense' => -(int)array_sum(array_column($atts, 'collectors_stolen')),
                default   => 0,
            };
            if ($role === 'attack') {
                $vals = array_column($mine, 'lost_points');
                $lost = $vals ? (int)array_sum($vals) : null;
            } else {
                $dl   = json_decode((string)$r['dlost'], true);
                $lost = is_array($dl) ? (int)($dl[$pid] ?? 0) : null;
            }
            $target = ['name' => (string)json_decode((string)$r['dname'], true), 'coord' => (string)json_decode((string)$r['dcoord'], true)];
            $foes   = [];
            foreach ($atts as $a) {
                $foes[(int)($a['player_id'] ?? 0)] ??= ['name' => (string)($a['player_name'] ?? ''), 'coord' => (string)($a['coord'] ?? '')];
            }
            $winSide = $role === 'attack' ? 'attacker' : 'defender';
            $out[] = [
                'id'         => (int)$r['id'],
                'time'       => (string)$r['happened_at'],
                'role'       => $role,
                'result'     => $r['winner'] === $winSide ? 'win' : ($r['winner'] === 'draw' ? 'draw' : 'loss'),
                'foes'       => $role === 'attack' ? [$target] : array_values($foes),
                'helped'     => $role === 'assist' ? $target : null,
                'collectors' => $cols,      // + erbeutet, − verloren
                'lost'       => $lost,      // eigene verlorene Punkte (null = alter Bericht ohne Angabe)
            ];
        }
        return $out;
    }

    /** Zählwerte: je Rolle n/win/loss/draw, dazu Kollektoren erbeutet (stolen) / verloren (taken). */
    public static function summary(array $all): array
    {
        $sum = array_fill_keys(array_keys(self::ROLES), ['n' => 0, 'win' => 0, 'loss' => 0, 'draw' => 0])
             + ['stolen' => 0, 'taken' => 0];
        foreach ($all as $b) {
            $sum[$b['role']]['n']++;
            $sum[$b['role']][$b['result']]++;
            if ($b['collectors'] > 0) $sum['stolen'] += $b['collectors'];
            else                      $sum['taken']  -= $b['collectors'];
        }
        return $sum;
    }

    /** $role/$result = Schlüssel aus ROLES/RESULTS oder 'all', $cols = nur mit Kollektorraub. */
    public static function filter(array $all, string $role, string $result, bool $cols): array
    {
        return array_values(array_filter($all, fn($b) =>
            ($role === 'all' || $b['role'] === $role)
            && ($result === 'all' || $b['result'] === $result)
            && (!$cols || $b['collectors'] !== 0)));
    }
}
