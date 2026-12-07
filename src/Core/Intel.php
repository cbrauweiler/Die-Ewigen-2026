<?php
declare(strict_types=1);

namespace DieEwigen\Core;

use DieEwigen\Models\Techtree;

/**
 * Geheimdienst nach dem Original (de_2.0 secret.php).
 *
 * Sonden: Einweg, Bericht über Punkte, Schiffe, Türme, Bau, Kollektoren, Rasse,
 *   Rohstoffe (+ Differenz zum letzten eigenen Bericht). Entdeckung über die
 *   Scanner des Ziels (15/30/45 %), das Ziel erfährt nur den Sektor.
 *
 * Agenten: Erfolgschance = eigene / Ziel-Agenten × (100 + Rassenmodifikator) %,
 *   max. 98 %, Ziel ohne Agenten → 98 %. Spionage kostet bei Erfolg nichts,
 *   Sabotage 1–2 %, Misserfolg je Einsatzart 1–10 % (mind. 1, höchstens so viele,
 *   wie das Ziel Agenten hat). Das Ziel erfährt nur gescheiterte Einsätze
 *   (mit geschätzter Spanne) und gelungene Sabotagen.
 *   Transmitterstrecke: gleicher Sektor → beide Planetare Börse, sonst beide
 *   Weltraumhandelsgilde.
 */
final class Intel
{
    /** Einsatzarten (Reihenfolge = Auswahlliste). fail/win = Verlust-Spanne in % der eingesetzten Agenten. */
    public const MISSIONS = [
        'messages' => [
            'label' => 'Nachrichten', 'icon' => '✉', 'fail' => [2, 6],
            'desc'  => 'Die Agenten versuchen an die Nachrichten des Ziels zu gelangen. Gelöschte Nachrichten sind verloren, Warnungen über anfliegende fremde Flotten sieht man nie.',
        ],
        'fleet' => [
            'label' => 'Flottenaufstellung', 'icon' => '🚀', 'fail' => [2, 6],
            'desc'  => 'Übersicht über die Flottenstärke: Schiffe je Flotte (Heimat, I–III) mit Punktewert.',
        ],
        'fleetorders' => [
            'label' => 'Flottenaufträge', 'icon' => '🧭', 'fail' => [2, 6],
            'desc'  => 'Übersicht über die Aufträge der Flotten I–III. Zielkoordinaten sieht man nur bei Verteidigungseinsätzen.',
        ],
        'defense' => [
            'label' => 'Verteidigungsanlagen', 'icon' => '🛡', 'fail' => [2, 6],
            'desc'  => 'Übersicht über die Verteidigungsanlagen des Ziels mit Punktewert.',
        ],
        'technology' => [
            'label' => 'Entwicklungen', 'icon' => '🔬', 'fail' => [1, 4],
            'desc'  => 'Die Agenten finden heraus, welche Gebäude und Forschungen das Ziel besitzt.',
        ],
        'alliance' => [
            'label' => 'Allianz', 'icon' => '⚑', 'fail' => [2, 6],
            'desc'  => 'Die Agenten finden heraus, in welcher Allianz sich das Ziel befindet.',
        ],
        'systemstatus' => [
            'label' => 'Systemstatus', 'icon' => '📡', 'fail' => [4, 10],
            'desc'  => 'Übersicht über die (vom Ziel entdeckten) angreifenden Schiffe mit einer Reisezeit von 1 und 2 KT.',
        ],
        'sab_collector' => [
            'label' => 'Sabotage: Kollektoren', 'icon' => '⚡', 'fail' => [2, 4], 'win' => [1, 2], 'sabotage' => 'collector',
            'desc'  => 'Stört den Energiefluss der Kollektoren und senkt deren Ertrag.',
        ],
        'sab_shipyard' => [
            'label' => 'Sabotage: Raumwerft', 'icon' => '🔧', 'fail' => [2, 4], 'win' => [1, 2], 'sabotage' => 'shipyard',
            'desc'  => 'Legt die Raumwerft lahm: In dieser Zeit können keine neuen Schiffe in Auftrag gegeben werden.',
        ],
        'sab_missions' => [
            'label' => 'Sabotage: Missionssystem', 'icon' => '🛰', 'fail' => [2, 4], 'win' => [1, 2], 'sabotage' => 'missions',
            'desc'  => 'Stört das Missionssystem: Neu gestartete Missionen dauern länger.',
        ],
    ];

    /** Rassenmodifikator Angreifer → Ziel in Prozentpunkten (Original, ohne DX61a23). */
    public const RACE_MOD = [
        'eternal' => ['eternal' => 0,  'ishtar' => 5,  'ktharr' => 0,  'ztahara' => -5],
        'ishtar'  => ['eternal' => -5, 'ishtar' => 0,  'ktharr' => -5, 'ztahara' => -10],
        'ktharr'  => ['eternal' => 0,  'ishtar' => 5,  'ktharr' => 0,  'ztahara' => -5],
        'ztahara' => ['eternal' => 5,  'ishtar' => 10, 'ktharr' => 5,  'ztahara' => 0],
    ];

    public const STATUS = [0 => 'neutral', 1 => 'freundlich', 2 => 'feindlich'];

    public const SHIP_CLASSES = ['jaeger' => 'Jäger', 'jagdboot' => 'Jagdboot', 'zerstoerer' => 'Zerstörer', 'kreuzer' => 'Kreuzer',
        'schlachtschiff' => 'Schlachtschiff', 'bomber' => 'Bomber', 'transmitterschiff' => 'Transmitter', 'traeger' => 'Träger',
        'frachter' => 'Frachter', 'titan' => 'Titan'];

    private static array $ready = [];

    // ─── Tabellen ────────────────────────────────────────────────────────────

    /** Neue Tabellen bei Bedarf anlegen (Migration 2026-12-06_intel_original.sql macht dasselbe). */
    public static function ensureTables(Database $db): void
    {
        $k = spl_object_id($db);
        if (isset(self::$ready[$k])) return;
        try {
            $db->execute("CREATE TABLE IF NOT EXISTS `intel_probe_history` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `owner_id` INT UNSIGNED NOT NULL, `target_id` INT UNSIGNED NOT NULL,
                `wt` INT UNSIGNED NOT NULL DEFAULT 0, `data` JSON NOT NULL, `gathered_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`), KEY `idx_iph` (`owner_id`, `target_id`, `gathered_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $db->execute("CREATE TABLE IF NOT EXISTS `intel_target_status` (
                `owner_id` INT UNSIGNED NOT NULL, `target_id` INT UNSIGNED NOT NULL, `status` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`owner_id`, `target_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $db->execute("CREATE TABLE IF NOT EXISTS `intel_sabotage` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `target_id` INT UNSIGNED NOT NULL, `attacker_id` INT UNSIGNED NOT NULL,
                `kind` VARCHAR(16) NOT NULL, `started_wt` INT UNSIGNED NOT NULL, `until_wt` INT UNSIGNED NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`), KEY `idx_sab_target` (`target_id`, `kind`, `until_wt`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable) {
        }
        self::$ready[$k] = true;
    }

    // ─── Regeln ──────────────────────────────────────────────────────────────

    /** Erfolgschance in % (ganzzahlig gewürfelt wird 1..100, Erfolg bei chance >= wurf). */
    public static function successChance(int $sent, int $targetAgents, string $myRace, string $targetRace, array $cfg = []): float
    {
        $cap = (float)($cfg['intel_success_cap'] ?? 98);
        if ($targetAgents <= 0) return $cap;
        $mod = self::RACE_MOD[$myRace][$targetRace] ?? 0;
        return min($cap, $sent / $targetAgents * (100 + $mod));
    }

    /** Verluste: floor(eingesetzt/100 × zufällig[min..max]), höchstens so viele wie das Ziel Agenten hat. */
    public static function losses(int $sent, array $range, int $targetAgents, bool $failed, ?callable $rand = null): int
    {
        $rand ??= fn(int $a, int $b) => mt_rand($a, $b);
        $l = (int)($sent / 100 * $rand($range[0], $range[1]));
        $l = min($l, $targetAgents);
        if ($failed && $l <= 0) $l = 1;
        return max(0, min($sent, $l));
    }

    /** Geschätzte Spanne der eingesetzten Agenten für die Nachricht ans Ziel (Original). */
    public static function estimateRange(int $lost, array $failRange): array
    {
        return [(int)ceil($lost * 100 / max(1, $failRange[1])), (int)floor(($lost + 1) * 100 / max(1, $failRange[0]))];
    }

    /** Sabotage-Parameter: Dauer, Abklingzeit pro Ziel, Wirkung. */
    public static function sabotageParams(string $kind, array $cfg): array
    {
        return match ($kind) {
            'collector' => ['duration' => (int)($cfg['sab_collector_duration'] ?? 20), 'cooldown' => (int)($cfg['sab_collector_cooldown'] ?? 96),
                            'effect' => (float)($cfg['sab_collector_malus'] ?? 6)],
            'shipyard'  => ['duration' => (int)($cfg['sab_shipyard_duration'] ?? 12), 'cooldown' => (int)($cfg['sab_shipyard_cooldown'] ?? 96),
                            'effect' => 0.0],
            'missions'  => ['duration' => (int)($cfg['sab_missions_duration'] ?? 20), 'cooldown' => (int)($cfg['sab_missions_cooldown'] ?? 96),
                            'effect' => (float)($cfg['sab_missions_pct'] ?? 10)],
            default     => ['duration' => 0, 'cooldown' => 0, 'effect' => 0.0],
        };
    }

    public static function effectText(string $kind, array $cfg): string
    {
        $p = self::sabotageParams($kind, $cfg);
        return match ($kind) {
            'collector' => 'Energie −' . self::num($p['effect']) . ' pro Kollektor',
            'shipyard'  => 'Raumwerft produktionsunfähig',
            'missions'  => 'Neue Missionen dauern +' . self::num($p['effect']) . ' %',
            default     => '',
        };
    }

    /** Beschreibung + Verluste + Sabotagewerte einer Einsatzart (für die Auswahlhilfe). */
    public static function missionInfo(string $key, array $cfg): array
    {
        $m = self::MISSIONS[$key];
        $info = ['desc' => $m['desc'], 'fail' => $m['fail'][0] . '–' . $m['fail'][1] . ' %',
                 'win' => isset($m['win']) ? $m['win'][0] . '–' . $m['win'][1] . ' %' : 'keine'];
        if (!empty($m['sabotage'])) {
            $p = self::sabotageParams($m['sabotage'], $cfg);
            $info += ['effect' => self::effectText($m['sabotage'], $cfg), 'duration' => $p['duration'], 'cooldown' => $p['cooldown']];
        }
        return $info;
    }

    // ─── Sabotage-Zustand ────────────────────────────────────────────────────

    /** Laufende Sabotagen gegen einen Spieler: kind → verbleibende WT. */
    public static function activeAgainst(Database $db, int $pid, int $wt): array
    {
        self::ensureTables($db);
        $out = [];
        foreach ($db->fetchAll("SELECT kind, MAX(until_wt) AS u FROM intel_sabotage WHERE target_id = ? AND until_wt > ? GROUP BY kind", [$pid, $wt]) as $r) {
            $out[$r['kind']] = (int)$r['u'] - $wt;
        }
        return $out;
    }

    /** Alle laufenden Sabotagen (für den WT): [player_id][kind] = true. */
    public static function activeAll(Database $db, int $wt): array
    {
        self::ensureTables($db);
        $out = [];
        try {
            foreach ($db->fetchAll("SELECT DISTINCT target_id, kind FROM intel_sabotage WHERE until_wt > ?", [$wt]) as $r) {
                $out[(int)$r['target_id']][$r['kind']] = true;
            }
        } catch (\Throwable) {
        }
        return $out;
    }

    public static function isSabotaged(Database $db, int $pid, string $kind, int $wt): bool
    {
        return isset(self::activeAgainst($db, $pid, $wt)[$kind]);
    }

    /** WT, ab dem diese Sabotage gegen das Ziel wieder möglich ist (null = jetzt). */
    public static function sabotageReadyAt(Database $db, int $targetId, string $kind, int $wt, array $cfg): ?int
    {
        self::ensureTables($db);
        $last = $db->fetchValue("SELECT MAX(started_wt) FROM intel_sabotage WHERE target_id = ? AND kind = ?", [$targetId, $kind]);
        if ($last === null || $last === false) return null;
        $ready = (int)$last + self::sabotageParams($kind, $cfg)['cooldown'];
        return $wt >= $ready ? null : $ready;
    }

    /** Darf der Spieler das Ziel sabotieren? Gibt null oder den Grund zurück. */
    public static function sabotageBlocked(Database $db, array $me, array $target, int $mySector, int $targetSector): ?string
    {
        if ($mySector === $targetSector) return 'Ziele im eigenen Sektor können nicht sabotiert werden.';
        $myAlly = $db->fetchValue("SELECT alliance_id FROM alliance_members WHERE player_id = ?", [(int)$me['id']]);
        $tAlly  = $db->fetchValue("SELECT alliance_id FROM alliance_members WHERE player_id = ?", [(int)$target['id']]);
        if ($myAlly && $tAlly) {
            if ((int)$myAlly === (int)$tAlly) return 'Mitglieder der eigenen Allianz können nicht sabotiert werden.';
            $treaty = $db->fetchValue(
                "SELECT COUNT(*) FROM alliance_diplomacy WHERE type = 'treaty' AND accepted = 1
                 AND ((alliance_id = ? AND target_alliance_id = ?) OR (alliance_id = ? AND target_alliance_id = ?))",
                [(int)$myAlly, (int)$tAlly, (int)$tAlly, (int)$myAlly]
            );
            if ((int)$treaty > 0) return 'Bündnispartner können nicht sabotiert werden.';
        }
        return null;
    }

    // ─── Berichte ────────────────────────────────────────────────────────────

    /** Sondendaten wie im Original. */
    public static function probeData(Database $db, int $tid): array
    {
        $p   = $db->fetchOne("SELECT * FROM players WHERE id = ?", [$tid]) ?: [];
        $res = $db->fetchOne("SELECT * FROM resources WHERE player_id = ?", [$tid]) ?: [];
        $ships = 0;
        foreach ($db->fetchAll("SELECT ships_json FROM fleets WHERE player_id = ?", [$tid]) as $f) {
            $ships += array_sum(array_map('intval', json_decode((string)$f['ships_json'], true) ?: []));
        }
        $online = !empty($p['last_active']) && (time() - strtotime((string)$p['last_active'])) <= 12 * 3600;
        return [
            'username'      => $p['player_name'] ?? '—',
            'race'          => $p['race'] ?? null,
            'online_recent' => $online,
            'points'        => (int)($p['points'] ?? 0),
            'ships'         => $ships,
            'defense'       => (int)($db->fetchValue("SELECT COALESCE(SUM(quantity),0) FROM defenses WHERE player_id = ?", [$tid]) ?? 0),
            'in_build'      => (int)($db->fetchValue(
                "SELECT COALESCE(SUM(quantity),0) FROM build_queue WHERE player_id = ? AND type NOT IN ('building','research')", [$tid]
            ) ?? 0),
            'collectors'    => (int)($db->fetchValue("SELECT COALESCE(quantity,0) FROM collectors WHERE player_id = ?", [$tid]) ?? 0),
            'resources'     => [
                'multiplex' => (int)round((float)($res['multiplex'] ?? 0)),
                'dyharra'   => (int)round((float)($res['dyharra'] ?? 0)),
                'iradium'   => (int)round((float)($res['iradium'] ?? 0)),
                'eternium'  => (int)round((float)($res['eternium'] ?? 0)),
                'tronic'    => (int)round((float)($res['tronic'] ?? 0)),
            ],
        ];
    }

    /** Sondenbericht speichern (aktueller Stand + Verlauf, je Ziel die letzten 10). */
    public static function storeProbe(Database $db, int $ownerId, int $targetId, array $data, int $wt): void
    {
        self::ensureTables($db);
        self::saveReport($db, $ownerId, $targetId, 'probe', $data);
        $db->insert('intel_probe_history', [
            'owner_id' => $ownerId, 'target_id' => $targetId, 'wt' => $wt,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'gathered_at' => date('Y-m-d H:i:s'),
        ]);
        $old = $db->fetchAll(
            "SELECT id FROM intel_probe_history WHERE owner_id = ? AND target_id = ? ORDER BY gathered_at DESC, id DESC LIMIT 10, 1000",
            [$ownerId, $targetId]
        );
        foreach ($old as $o) $db->execute("DELETE FROM intel_probe_history WHERE id = ?", [(int)$o['id']]);
    }

    /** Agentenbericht je Einsatzart. Jeder Bericht enthält die Rasse (die kennt man nach einem Einsatz). */
    public static function agentData(Database $db, string $mission, int $tid, int $spyId): array
    {
        $race = (string)$db->fetchValue("SELECT race FROM players WHERE id = ?", [$tid]);
        $data = ['race' => $race];
        switch ($mission) {
            case 'messages':
                $spyCoord = self::coordOf($db, $spyId);
                $msgs = $db->fetchAll(
                    "SELECT subject, body, type, sent_at FROM messages
                     WHERE player_id = ? AND deleted_at IS NULL ORDER BY sent_at DESC LIMIT 60",
                    [$tid]
                );
                $out = [];
                foreach ($msgs as $m) {
                    // Rückzüge („↩ … zurückgezogen“) sind immer sichtbar – das Ziel bekommt sie nur, wenn die
                    // Flotte vorher entdeckt war (MilitaryController::recallFleet prüft fleets.detected)
                    $subj  = (string)$m['subject'];
                    $alert = !str_starts_with($subj, '↩')
                          && (str_contains($subj, 'Feindliche Flotte') || str_starts_with($subj, '⚔'));
                    // Anflug-Warnungen nur, wenn sie das eigene System betreffen (Original: typ 51)
                    if ($alert && ($spyCoord === '' || !str_contains((string)$m['body'], $spyCoord))) continue;
                    $out[] = [
                        'subject' => $m['subject'], 'type' => $m['type'], 'sent_at' => $m['sent_at'],
                        'body'    => mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$m['body']))), 0, 400),
                    ];
                }
                $data['messages'] = $out;
                break;

            case 'fleet':
                $data['fleets'] = [];
                foreach ($db->fetchAll(
                    "SELECT slot_number, status, ships_json FROM fleets WHERE player_id = ? AND slot_number BETWEEN 0 AND 3 ORDER BY slot_number", [$tid]
                ) as $f) {
                    $data['fleets'][(int)$f['slot_number']] = array_filter(array_map('intval', json_decode((string)$f['ships_json'], true) ?: []));
                }
                break;

            case 'fleetorders':
                $data['orders'] = [];
                foreach ($db->fetchAll(
                    "SELECT f.slot_number, f.status, f.mission, f.arrives_in_ticks, f.defend_ticks_remaining,
                            sec.number AS t_sec, sys.system_number AS t_sys
                     FROM fleets f
                     LEFT JOIN systems sys ON sys.player_id = f.target_player_id
                     LEFT JOIN sectors sec ON sec.id = sys.sector_id
                     WHERE f.player_id = ? AND f.slot_number BETWEEN 1 AND 3 ORDER BY f.slot_number", [$tid]
                ) as $f) {
                    $data['orders'][(int)$f['slot_number']] = self::orderText($f);
                }
                break;

            case 'defense':
                $data['defenses'] = [];
                foreach ($db->fetchAll("SELECT defense_type, quantity FROM defenses WHERE player_id = ?", [$tid]) as $d) {
                    $data['defenses'][$d['defense_type']] = (int)$d['quantity'];
                }
                break;

            case 'technology':
                $data['buildings'] = array_column($db->fetchAll("SELECT building_type FROM buildings WHERE player_id = ?", [$tid]), 'building_type');
                $data['research']  = array_column($db->fetchAll("SELECT research_type FROM research WHERE player_id = ?", [$tid]), 'research_type');
                break;

            case 'alliance':
                $ally = $db->fetchOne(
                    "SELECT a.name, a.tag FROM alliance_members am JOIN alliances a ON a.id = am.alliance_id WHERE am.player_id = ?", [$tid]
                );
                $data['alliance'] = $ally ?: null;
                break;

            case 'systemstatus':
                $eta = [1 => 0, 2 => 0];
                foreach ($db->fetchAll(
                    "SELECT f.ships_json, f.arrives_in_ticks, p.race FROM fleets f JOIN players p ON p.id = f.player_id
                     WHERE f.target_player_id = ? AND f.mission = 'attack' AND f.status = 'outbound' AND f.detected = 1
                       AND f.arrives_in_ticks IN (1, 2)", [$tid]
                ) as $f) {
                    // getarnte Schiffe (Tarnvorrichtung) sind auch hier unsichtbar
                    $eta[(int)$f['arrives_in_ticks']] += array_sum(\DieEwigen\Models\Techtree::visibleShips((string)$f['race'], $f['ships_json']));
                }
                $data['incoming'] = $eta;
                break;
        }
        return $data;
    }

    /** Auftragstext einer Flotte wie im Original (Angriffsziele bleiben verborgen). */
    public static function orderText(array $f): string
    {
        $t   = (int)($f['arrives_in_ticks'] ?? 0);
        $tgt = !empty($f['t_sec']) ? $f['t_sec'] . ':' . $f['t_sys'] : '?';
        return match (true) {
            ($f['status'] ?? 'home') === 'home'                                  => 'Systemverteidigung',
            $f['status'] === 'returning'                                         => "Rückflug, Reisezeit {$t} KT",
            $f['status'] === 'mission'                                           => "Mission, noch {$t} KT",
            $f['status'] === 'defending'                                         => "Verteidigt {$tgt}, noch " . (int)($f['defend_ticks_remaining'] ?? 0) . ' KT',
            $f['status'] === 'outbound' && ($f['mission'] ?? '') === 'defend'    => "Verteidigung {$tgt}, Reisezeit {$t} KT",
            $f['status'] === 'outbound'                                          => "Angriff, Reisezeit {$t} KT",
            default                                                              => '—',
        };
    }

    public static function saveReport(Database $db, int $ownerId, int $targetId, string $type, array $data): void
    {
        $db->execute(
            "INSERT INTO intel_reports (owner_id, target_id, type, data, gathered_at) VALUES (?,?,?,?,NOW())
             ON DUPLICATE KEY UPDATE data = VALUES(data), gathered_at = NOW()",
            [$ownerId, $targetId, $type, json_encode($data, JSON_UNESCAPED_UNICODE)]
        );
    }

    /** Punktewert einer Einheitenliste (Techtree-Score × Anzahl, Rasse des Ziels). */
    public static function unitPoints(Techtree $tt, string $category, array $units): int
    {
        $sum = 0;
        foreach ($units as $k => $q) {
            $def = $tt->get($category, (string)$k);
            if ($def) $sum += Techtree::calcScore($def['cost'] ?? []) * (int)$q;
        }
        return $sum;
    }

    // ─── Hilfen ──────────────────────────────────────────────────────────────

    public static function coordOf(Database $db, int $pid): string
    {
        $r = $db->fetchOne(
            "SELECT sec.number AS s, sys.system_number AS y FROM systems sys JOIN sectors sec ON sec.id = sys.sector_id WHERE sys.player_id = ?", [$pid]
        );
        return $r ? $r['s'] . ':' . $r['y'] : '';
    }

    public static function sectorOf(Database $db, int $pid): int
    {
        return (int)($db->fetchValue(
            "SELECT sec.number FROM systems sys JOIN sectors sec ON sec.id = sys.sector_id WHERE sys.player_id = ?", [$pid]
        ) ?? 0);
    }

    public static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    }
}
