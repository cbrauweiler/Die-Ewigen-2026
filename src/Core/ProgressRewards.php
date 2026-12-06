<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * ProgressRewards – Fortschrittsbelohnungen (Original de_2.0: Errungenschaften auf der Übersicht).
 *
 * Katalog (Portal-DB `progress_goals`, Admin → Fortschritt): je Ziel eine Kennzahl (METRICS)
 * und Stufen [{target, unlock_wt, type, key, amount}]. Eine Stufe ist ab Rundenalter
 * `unlock_wt` freigeschaltet; erreicht der Spieler den Zielwert, wird die Belohnung beim
 * Aufruf der Übersicht gutgeschrieben (wie im Original) und per Systemnachricht gemeldet.
 *
 * Erreichte Stufen je Spieler: Server-DB `player_progress` (player_id, goal_id, stage).
 * Die Stufe wird nur hochgesetzt, wenn sie noch den alten Wert hat – so gibt es jede
 * Belohnung genau einmal, auch bei parallelen Aufrufen.
 */
final class ProgressRewards
{
    /** Kennzahlen: Label (Admin) und Standardtexte. Werte liefert value(). */
    public const METRICS = [
        'collectors'        => ['label' => 'Kollektoren im Besitz',          'name' => 'Besitze Kollektoren',      'description' => 'Besitze die angegebene Menge von Kollektoren.'],
        'collectors_stolen' => ['label' => 'Erbeutete Kollektoren (Summe)',  'name' => 'Erbeute Kollektoren',      'description' => 'Erbeute die angegebene Menge von Kollektoren im Kampf. Es zählt nicht, ob sie dir wieder gestohlen werden.'],
        'agents'            => ['label' => 'Agenten im Bestand',             'name' => 'Unterhalte Agenten',       'description' => 'Unterhalte die angegebene Menge von Agenten. Durch die Ausbildung von Agenten erhöhst du den Wert.'],
        'probes'            => ['label' => 'Spionagesonden im Bestand',      'name' => 'Lagere Sonden',            'description' => 'Lagere die angegebene Menge von Spionagesonden.'],
        'missions'          => ['label' => 'Erfolgreiche Missionen (Summe)', 'name' => 'Erfülle Missionen',        'description' => 'Erfülle die angegebene Anzahl von Missionen. Dafür brauchst du die Missionszentrale.'],
        'war_artifacts'     => ['label' => 'Kriegsartefakte',                'name' => 'Erhalte Kriegsartefakte',  'description' => 'Erhalte die angegebene Anzahl von Kriegsartefakten. Kriegsartefakte gibt es für verlorene Punkte im Kampf.'],
        'tronic'            => ['label' => 'Tronic im Lager',                'name' => 'Lagere Tronic',            'description' => 'Lagere die angegebene Menge von Tronic für Notfälle. Tronic erhältst du per Zufall, durch Missionen und im Handel.'],
        'points'            => ['label' => 'Punkte',                         'name' => 'Erreiche Punkte',          'description' => 'Erreiche die angegebene Punktzahl.'],
    ];

    public const REWARD_TYPES = Missions::REWARD_TYPES;
    public const RESOURCES    = Missions::RESOURCES;

    private static bool $portalReady = false;
    private static array $serverReady = [];

    // ─── Tabellen & Katalog ──────────────────────────────────────────────────

    public static function ensureCatalog(Database $portal): void
    {
        if (self::$portalReady) return;
        try {
            $portal->execute("CREATE TABLE IF NOT EXISTS `progress_goals` (
                `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `metric`      VARCHAR(32)  NOT NULL,
                `name`        VARCHAR(96)  NOT NULL,
                `description` TEXT         NULL,
                `stages`      TEXT         NOT NULL,
                `active`      TINYINT(1)   NOT NULL DEFAULT 1,
                `sort_order`  INT          NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable) {
        }
        try {
            if ((int)$portal->fetchValue("SELECT COUNT(*) FROM progress_goals") === 0) {
                self::installDefaults($portal);
            }
            self::$portalReady = true;
        } catch (\Throwable) {
        }
    }

    public static function ensureServerTable(Database $db): void
    {
        $key = spl_object_id($db);
        if (isset(self::$serverReady[$key])) return;
        try {
            $db->execute("CREATE TABLE IF NOT EXISTS `player_progress` (
                `player_id` INT UNSIGNED NOT NULL,
                `goal_id`   INT UNSIGNED NOT NULL,
                `stage`     INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`player_id`, `goal_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable) {
        }
        self::$serverReady[$key] = true;
    }

    /**
     * Beispielziele analog zum Original: Stufen alle 1.000 WT freigeschaltet,
     * Belohnung steigt linear mit der Stufe (Original: Multiplex).
     */
    public static function defaults(): array
    {
        $gen = function (int $stages, int $step, int $reward, string $res = 'multiplex', int $unlockStep = 1000): array {
            $out = [];
            for ($i = 0; $i < $stages; $i++) {
                $out[] = ['target' => $step * ($i + 1), 'unlock_wt' => $unlockStep * $i,
                          'type' => 'resource', 'key' => $res, 'amount' => $reward * ($i + 1)];
            }
            return $out;
        };
        return [
            ['metric' => 'collectors',        'sort_order' => 10, 'stages' => $gen(10, 20,   60000)],
            ['metric' => 'collectors_stolen', 'sort_order' => 20, 'stages' => $gen(10, 25,   60000)],
            ['metric' => 'agents',            'sort_order' => 30, 'stages' => $gen(10, 1000, 60000)],
            ['metric' => 'probes',            'sort_order' => 40, 'stages' => $gen(10, 10,   2000)],
            ['metric' => 'missions',          'sort_order' => 50, 'stages' => $gen(10, 5,    16000)],
            ['metric' => 'war_artifacts',     'sort_order' => 60, 'stages' => $gen(10, 20,   60000)],
            ['metric' => 'tronic',            'sort_order' => 70, 'stages' => $gen(10, 10,   20000)],
        ];
    }

    /** Fehlende Beispielziele anlegen (je Kennzahl nur, wenn es noch keins gibt). */
    public static function installDefaults(Database $portal): int
    {
        $n = 0;
        foreach (self::defaults() as $g) {
            if ($portal->fetchValue("SELECT COUNT(*) FROM progress_goals WHERE metric = ?", [$g['metric']])) continue;
            $portal->insert('progress_goals', [
                'metric'      => $g['metric'],
                'name'        => self::METRICS[$g['metric']]['name'],
                'description' => self::METRICS[$g['metric']]['description'],
                'stages'      => json_encode($g['stages']),
                'active'      => 1,
                'sort_order'  => $g['sort_order'],
            ]);
            $n++;
        }
        return $n;
    }

    /** Ziele aus dem Katalog, Stufen dekodiert und nach Zielwert sortiert. */
    public static function catalog(Database $portal, bool $onlyActive = true): array
    {
        self::ensureCatalog($portal);
        try {
            $rows = $portal->fetchAll(
                "SELECT * FROM progress_goals" . ($onlyActive ? " WHERE active = 1" : "") . " ORDER BY sort_order, id"
            );
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            if ($onlyActive && !isset(self::METRICS[$r['metric']])) continue;
            $r['stages'] = self::cleanStages(json_decode($r['stages'] ?? '[]', true));
            $out[] = $r;
        }
        return $out;
    }

    /** Nur gültige Stufen (Zielwert > 0, Belohnung > 0, bekannter Typ), aufsteigend nach Zielwert. */
    public static function cleanStages(mixed $list): array
    {
        if (!is_array($list)) return [];
        $out = [];
        foreach ($list as $s) {
            if (!is_array($s)) continue;
            $type   = (string)($s['type'] ?? 'resource');
            $key    = (string)($s['key'] ?? '');
            $target = (int)($s['target'] ?? 0);
            $amount = (int)($s['amount'] ?? 0);
            if ($target <= 0 || $amount <= 0 || !isset(self::REWARD_TYPES[$type])) continue;
            if ($type === 'resource' && !in_array($key, self::RESOURCES, true)) continue;
            if ($type !== 'resource') $key = '';
            $out[] = ['target' => $target, 'unlock_wt' => max(0, (int)($s['unlock_wt'] ?? 0)),
                      'type' => $type, 'key' => $key, 'amount' => $amount];
        }
        usort($out, fn($a, $b) => $a['target'] <=> $b['target']);
        return $out;
    }

    // ─── Kennzahlen ──────────────────────────────────────────────────────────

    public static function value(Database $db, int $pid, string $metric): int
    {
        try {
            return (int)(match ($metric) {
                'collectors'        => $db->fetchValue("SELECT quantity FROM collectors WHERE player_id = ?", [$pid]),
                'collectors_stolen' => $db->fetchValue("SELECT collectors_stolen FROM players WHERE id = ?", [$pid]),
                'agents'            => $db->fetchValue("SELECT quantity FROM intel_agents WHERE player_id = ?", [$pid]),
                'probes'            => $db->fetchValue("SELECT quantity FROM intel_probes WHERE player_id = ?", [$pid]),
                'missions'          => $db->fetchValue("SELECT COUNT(*) FROM player_missions WHERE player_id = ? AND status = 'success'", [$pid]),
                'war_artifacts'     => $db->fetchValue("SELECT war_artifacts FROM players WHERE id = ?", [$pid]),
                'tronic'            => $db->fetchValue("SELECT FLOOR(tronic) FROM resources WHERE player_id = ?", [$pid]),
                'points'            => $db->fetchValue("SELECT points FROM players WHERE id = ?", [$pid]),
                default             => 0,
            } ?? 0);
        } catch (\Throwable) {
            return 0;
        }
    }

    // ─── Auswerten & Gutschreiben ────────────────────────────────────────────

    /**
     * Ziele des Spielers auswerten, neu erreichte (freigeschaltete) Stufen gutschreiben
     * und die Anzeigedaten liefern:
     * [{id, name, description, value, stage, unlocked, total, next, pct, stages:[…+state]}]
     */
    public static function evaluate(Database $db, Database $portal, int $pid): array
    {
        $goals = self::catalog($portal);
        if (!$goals) return [];
        self::ensureServerTable($db);
        $wt = Missions::roundWt($db);

        $have = [];
        try {
            foreach ($db->fetchAll("SELECT goal_id, stage FROM player_progress WHERE player_id = ?", [$pid]) as $r) {
                $have[(int)$r['goal_id']] = (int)$r['stage'];
            }
        } catch (\Throwable) {
        }

        $out = [];
        foreach ($goals as $g) {
            $gid    = (int)$g['id'];
            $stages = $g['stages'];
            if (!$stages) continue;
            $total    = count($stages);
            // Freigeschaltet bis zur ersten noch gesperrten Stufe (Stufen sind aufsteigend)
            $unlocked = 0;
            foreach ($stages as $s) { if ($s['unlock_wt'] > $wt) break; $unlocked++; }
            $value = self::value($db, $pid, (string)$g['metric']);
            $old   = min($have[$gid] ?? 0, $total);
            $new   = $old;
            while ($new < $unlocked && $value >= $stages[$new]['target']) $new++;

            $credited = false;
            if ($new > $old) {
                $db->beginTransaction();
                try {
                    if (self::advance($db, $pid, $gid, $old, $new)) {
                        self::grant($db, $pid, $g, array_slice($stages, $old, $new - $old, true));
                        $credited = true;
                    } else {
                        $new = $old;
                    }
                    $db->commit();
                } catch (\Throwable) {
                    $db->rollback();
                    $new = $old;
                }
            }

            $cap  = $unlocked > 0 ? $stages[$unlocked - 1]['target'] : 0;
            $next = $stages[$new] ?? null;
            foreach ($stages as $i => &$s) {
                $s['state'] = $i < $new ? 'done' : ($i < $unlocked ? 'open' : 'locked');
            }
            unset($s);
            $out[] = [
                'id' => $gid, 'name' => $g['name'], 'description' => (string)$g['description'],
                'metric' => $g['metric'], 'value' => $value, 'stage' => $new, 'unlocked' => $unlocked,
                'total' => $total, 'cap' => $cap, 'next' => $next, 'credited' => $credited,
                'pct' => $cap > 0 ? min(100, round($value * 100 / $cap, 1)) : 0,
                'stages' => $stages,
            ];
        }
        return $out;
    }

    /** Stufe atomar von $old auf $new setzen. true = dieser Aufruf hat gewonnen. */
    private static function advance(Database $db, int $pid, int $gid, int $old, int $new): bool
    {
        try {
            $db->execute("INSERT IGNORE INTO player_progress (player_id, goal_id, stage) VALUES (?, ?, 0)", [$pid, $gid]);
            $st = $db->pdo()->prepare("UPDATE player_progress SET stage = ? WHERE player_id = ? AND goal_id = ? AND stage = ?");
            $st->execute([$new, $pid, $gid, $old]);
            return $st->rowCount() === 1;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function grant(Database $db, int $pid, array $goal, array $stages): void
    {
        $lines = [];
        foreach ($stages as $i => $s) {
            $q = (int)$s['amount'];
            try {
                switch ($s['type']) {
                    case 'resource':
                        $db->execute("UPDATE resources SET `{$s['key']}` = `{$s['key']}` + ? WHERE player_id = ?", [$q, $pid]);
                        break;
                    case 'tronic':
                        $db->execute("UPDATE resources SET tronic = tronic + ? WHERE player_id = ?", [$q, $pid]);
                        break;
                    case 'collector':
                        $db->execute("INSERT INTO collectors (player_id, quantity) VALUES (?, ?) ON DUPLICATE KEY UPDATE quantity = quantity + ?", [$pid, $q, $q]);
                        break;
                    case 'agent':
                        $db->execute("INSERT INTO intel_agents (player_id, quantity) VALUES (?, ?) ON DUPLICATE KEY UPDATE quantity = quantity + ?", [$pid, $q, $q]);
                        break;
                }
            } catch (\Throwable) {
                continue;
            }
            $lines[] = 'Stufe ' . ($i + 1) . ' (' . number_format($s['target'], 0, ',', '.') . '): '
                     . number_format($q, 0, ',', '.') . ' ' . self::rewardLabel($s);
        }
        if (!$lines) return;
        try {
            $db->insert('messages', [
                'player_id' => $pid,
                'type'      => 'system',
                'subject'   => mb_substr('🏆 Fortschrittsbelohnung: ' . $goal['name'], 0, 128),
                'body'      => "Du hast im Ziel „{$goal['name']}“ eine neue Stufe erreicht.\n\nGutgeschrieben:\n" . implode("\n", $lines),
                'is_read'   => 0,
                'sent_at'   => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
        }
    }

    public static function rewardLabel(array $s): string
    {
        return match ($s['type']) {
            'resource'  => ucfirst($s['key']),
            'tronic'    => 'Tronic',
            'collector' => 'Kollektoren',
            'agent'     => 'Agenten',
            default     => $s['type'],
        };
    }
}
