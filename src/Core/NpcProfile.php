<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Persönlichkeit und Tagesrhythmus eines NPCs.
 *
 * Pro NPC liegt eine Zeile in `npc_profiles` (Server-DB). Sie wird beim ersten
 * Tick nach dem Spawn bzw. nach einem Rundenreset neu gewürfelt, also hat ein
 * NPC in jeder Runde eine neue Persönlichkeit.
 *
 * - Archetyp: bestimmt Bau-Reihenfolge, Kollektorziel, Verhältnis von
 *   Flotte zu Verteidigung, Flotten-Doktrin und die Aufteilung auf die Slots.
 * - Rhythmus: feste Online-Fenster pro Tag (plus individueller Versatz und
 *   tägliche Schwankung). Nur in diesen Fenstern handelt der NPC und gilt
 *   als online (`players.last_active` wird vom Cron minütlich gesetzt).
 * - Eigenschaften (0–100): Effizienz, Aggression, Hilfsbereitschaft, Risiko.
 *   Aggression/Hilfsbereitschaft/Risiko nutzt die Kampf-KI.
 */
final class NpcProfile
{
    /**
     * Schwierigkeit je Server (npc_difficulty). „normal“ = bisheriges Verhalten.
     * Keine Boni auf Werte oder Ertrag – NPCs spielen nur besser oder schlechter:
     *   spend      Faktor auf den Anteil der Vorräte je Schiffsauftrag
     *   tower_pct  Anteil der Vorräte je Turmauftrag nach dem Mindestbestand (0 = kleine feste Stückzahl)
     *   help_slot1 ab dieser Hilfsbereitschaft verteidigt auch Flotte 1 die Sektornachbarn
     *   help_goal  Verteidiger kommen, bis die Verteidigung dieses Vielfache der Angriffskraft erreicht
     *   grudge     Gewicht früherer Angriffe bei der Zielwahl (Vergeltung)
     *   cooldown   Faktor auf die Abklingzeit zwischen Angriffen
     *   cooldown_grudge  zusätzlicher Faktor, wenn ein Mensch den NPC in den letzten 72 h angegriffen hat
     */
    public const DIFFICULTY = [
        'easy'   => ['label' => 'Leicht', 'spend' => 0.6, 'tower_pct' => 0.0,  'help_slot1' => 80, 'help_goal' => 1.2, 'grudge' => 1, 'cooldown' => 1.5, 'cooldown_grudge' => 1.0],
        'normal' => ['label' => 'Normal', 'spend' => 1.0, 'tower_pct' => 0.0,  'help_slot1' => 60, 'help_goal' => 1.5, 'grudge' => 2, 'cooldown' => 1.0, 'cooldown_grudge' => 1.0],
        'hard'   => ['label' => 'Schwer', 'spend' => 1.8, 'tower_pct' => 0.10, 'help_slot1' => 30, 'help_goal' => 2.2, 'grudge' => 5, 'cooldown' => 1.0, 'cooldown_grudge' => 0.4],
    ];

    public static function difficulty(array $cfg): array
    {
        return self::DIFFICULTY[(string)($cfg['npc_difficulty'] ?? 'normal')] ?? self::DIFFICULTY['normal'];
    }

    /**
     * order: Reihenfolge der optionalen Bauschritte pro aktivem Tick
     *        (Kerninfrastruktur und Notkollektoren laufen immer zuerst).
     * collector_factor: Faktor aufs Kollektor-Normziel.
     * ship_queue / def_queue: Anteil der erlaubten parallelen Aufträge.
     * military_gate: Schiffe erst ab diesem Anteil des Kollektorziels.
     * fleet_split: Anteil der Schiffe in Slot 1 (Angriff) und Slot 2 (Verteidigung),
     *              Rest bleibt in der Heimatflotte (Slot 0).
     */
    public const ARCHETYPES = [
        'oekonom' => [
            'label' => 'Ökonom', 'desc' => 'Baut erst die Wirtschaft aus, Militär kommt spät.',
            'order' => ['collectors', 'expand', 'techtree', 'ships', 'defense'],
            'collector_factor' => 1.5, 'ship_queue' => 0.6, 'def_queue' => 0.5, 'military_gate' => 0.6,
            'doctrine' => 'balanced', 'fleet_split' => [1 => 0.35, 2 => 0.45],
            'traits' => ['aggression' => 25, 'helpfulness' => 50, 'risk' => 30],
        ],
        'turtle' => [
            'label' => 'Bunker', 'desc' => 'Verteidigung und Schilde zuerst, kaum Angriffe.',
            'order' => ['defense', 'expand', 'collectors', 'ships', 'techtree'],
            'collector_factor' => 1.0, 'ship_queue' => 0.5, 'def_queue' => 1.0, 'military_gate' => 0.0,
            'doctrine' => 'defensive', 'fleet_split' => [1 => 0.2, 2 => 0.6],
            'traits' => ['aggression' => 10, 'helpfulness' => 70, 'risk' => 20],
        ],
        'raider' => [
            'label' => 'Raider', 'desc' => 'Früh viele Schiffe, wenig Verteidigung.',
            'order' => ['ships', 'collectors', 'expand', 'techtree', 'defense'],
            'collector_factor' => 0.8, 'ship_queue' => 1.0, 'def_queue' => 0.3, 'military_gate' => 0.0,
            'doctrine' => 'swarm', 'fleet_split' => [1 => 0.7, 2 => 0.2],
            'traits' => ['aggression' => 85, 'helpfulness' => 40, 'risk' => 70],
        ],
        'stratege' => [
            'label' => 'Stratege', 'desc' => 'Forschung zuerst, später schwere Schiffe.',
            'order' => ['techtree', 'expand', 'collectors', 'ships', 'defense'],
            'collector_factor' => 1.0, 'ship_queue' => 0.8, 'def_queue' => 0.6, 'military_gate' => 0.3,
            'doctrine' => 'heavy', 'fleet_split' => [1 => 0.5, 2 => 0.3],
            'traits' => ['aggression' => 50, 'helpfulness' => 55, 'risk' => 45],
        ],
        'soeldner' => [
            'label' => 'Söldner', 'desc' => 'Ausgewogen, steht seinem Sektor bereitwillig bei.',
            'order' => ['collectors', 'ships', 'expand', 'defense', 'techtree'],
            'collector_factor' => 1.0, 'ship_queue' => 0.9, 'def_queue' => 0.5, 'military_gate' => 0.2,
            'doctrine' => 'balanced', 'fleet_split' => [1 => 0.3, 2 => 0.6],
            'traits' => ['aggression' => 55, 'helpfulness' => 90, 'risk' => 55],
        ],
    ];

    /**
     * Flotten-Doktrinen als Anteile am Flotten*wert* (Ressourcen), nicht an der
     * Stückzahl. Jäger werden zusätzlich durch die Trägerkapazität begrenzt.
     */
    public const DOCTRINES = [
        'balanced'  => ['jaeger' => 0.12, 'jagdboot' => 0.15, 'zerstoerer' => 0.25, 'kreuzer' => 0.30, 'schlachtschiff' => 0.15, 'transmitterschiff' => 0.03],
        'defensive' => ['jaeger' => 0.08, 'jagdboot' => 0.32, 'zerstoerer' => 0.30, 'kreuzer' => 0.25, 'schlachtschiff' => 0.05],
        'swarm'     => ['jaeger' => 0.25, 'jagdboot' => 0.20, 'zerstoerer' => 0.15, 'kreuzer' => 0.32, 'transmitterschiff' => 0.08],
        'heavy'     => ['jaeger' => 0.10, 'zerstoerer' => 0.15, 'kreuzer' => 0.30, 'schlachtschiff' => 0.43, 'transmitterschiff' => 0.02],
    ];

    /** Online-Fenster: [Startminute des Tages, Dauer in Minuten]. */
    public const RHYTHMS = [
        'feierabend'  => ['label' => 'Feierabendspieler',  'sessions' => [[12 * 60 + 30, 30], [18 * 60, 180]]],
        'frueh'       => ['label' => 'Frühaufsteher',      'sessions' => [[6 * 60, 60], [12 * 60, 30], [19 * 60, 90]]],
        'nachteule'   => ['label' => 'Nachteule',          'sessions' => [[14 * 60, 45], [21 * 60 + 30, 240]]],
        'vielspieler' => ['label' => 'Vielspieler',        'sessions' => [[7 * 60, 60], [12 * 60, 60], [17 * 60, 120], [21 * 60, 90]]],
        'gelegenheit' => ['label' => 'Gelegenheitsspieler', 'sessions' => [[19 * 60 + 30, 90]]],
        'schicht'     => ['label' => 'Schichtarbeiter',    'sessions' => [[9 * 60, 45], [15 * 60, 60], [23 * 60, 120]]],
    ];

    // ─── Tabelle ─────────────────────────────────────────────────────────────

    public static function ensureTable(Database $db): void
    {
        static $done = [];
        $id = spl_object_id($db);
        if (isset($done[$id])) return;
        $done[$id] = true;
        // Fehler hier nicht werfen: fehlt die Tabelle wirklich, meldet sich das
        // folgende SELECT mit einer klaren Fehlermeldung.
        try { $db->execute(
            "CREATE TABLE IF NOT EXISTS `npc_profiles` (
                `player_id`   INT UNSIGNED     NOT NULL,
                `archetype`   VARCHAR(16)      NOT NULL,
                `rhythm`      VARCHAR(16)      NOT NULL,
                `offset_min`  SMALLINT         NOT NULL DEFAULT 0,
                `skip_pct`    TINYINT UNSIGNED NOT NULL DEFAULT 10,
                `efficiency`  TINYINT UNSIGNED NOT NULL DEFAULT 80,
                `aggression`  TINYINT UNSIGNED NOT NULL DEFAULT 50,
                `helpfulness` TINYINT UNSIGNED NOT NULL DEFAULT 50,
                `risk`        TINYINT UNSIGNED NOT NULL DEFAULT 50,
                `last_attack_at` DATETIME      DEFAULT NULL,
                `created_at`  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`player_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ); } catch (\Throwable) {}
        // Spalte aus Paket C (Tabelle kann aus Paket A schon ohne sie existieren)
        try { $db->execute("ALTER TABLE `npc_profiles` ADD COLUMN IF NOT EXISTS `last_attack_at` DATETIME DEFAULT NULL"); }
        catch (\Throwable) {}
    }

    /**
     * Profile aller NPCs (player_id => Profil). Fehlende werden gewürfelt und
     * gespeichert, verwaiste Profile gelöscht.
     */
    public static function all(Database $db): array
    {
        self::ensureTable($db);
        $profiles = [];
        foreach ($db->fetchAll("SELECT * FROM npc_profiles") as $row) {
            $profiles[(int)$row['player_id']] = $row;
        }
        $npcIds = array_map('intval', array_column(
            $db->fetchAll("SELECT id FROM players WHERE is_npc = 1"), 'id'
        ));

        foreach ($npcIds as $pid) {
            if (!isset($profiles[$pid])) {
                $profiles[$pid] = self::generate($pid);
                $db->insert('npc_profiles', $profiles[$pid]);
            }
        }
        $orphans = array_diff(array_keys($profiles), $npcIds);
        foreach ($orphans as $pid) {
            $db->execute("DELETE FROM npc_profiles WHERE player_id = ?", [$pid]);
            unset($profiles[$pid]);
        }
        return $profiles;
    }

    /** Neues Zufallsprofil (noch nicht gespeichert). */
    public static function generate(int $playerId): array
    {
        $archetype = array_rand(self::ARCHETYPES);
        $traits    = self::ARCHETYPES[$archetype]['traits'];
        $jitter    = fn(int $v) => max(0, min(100, $v + random_int(-15, 15)));

        return [
            'player_id'   => $playerId,
            'archetype'   => $archetype,
            'rhythm'      => array_rand(self::RHYTHMS),
            'offset_min'  => random_int(-60, 60),
            'skip_pct'    => random_int(3, 15),
            'efficiency'  => random_int(60, 100),
            'aggression'  => $jitter($traits['aggression']),
            'helpfulness' => $jitter($traits['helpfulness']),
            'risk'        => $jitter($traits['risk']),
        ];
    }

    public static function archetype(array $profile): array
    {
        return self::ARCHETYPES[$profile['archetype'] ?? ''] ?? self::ARCHETYPES['soeldner'];
    }

    // ─── Tagesrhythmus ───────────────────────────────────────────────────────

    /**
     * Online-Fenster eines Kalendertags als [[startTs, endTs], …].
     * Deterministisch pro NPC und Tag: Startzeiten schwanken um ±20 min,
     * Dauern um 70–130 %, an manchen Tagen (skip_pct) ist der NPC gar nicht da.
     * $activity skaliert die Dauern (100 = normal).
     */
    public static function sessionsForDay(array $profile, string $ymd, int $activity = 100): array
    {
        $pid = (int)$profile['player_id'];
        if (self::roll($pid, "skip:$ymd") * 100 < (int)$profile['skip_pct']) {
            return [];
        }
        $rhythm   = self::RHYTHMS[$profile['rhythm'] ?? ''] ?? self::RHYTHMS['feierabend'];
        $midnight = strtotime($ymd . ' 00:00:00');
        $scale    = max(0.1, $activity / 100);

        $out = [];
        foreach ($rhythm['sessions'] as $i => [$startMin, $durMin]) {
            $start = $startMin + (int)$profile['offset_min']
                   + (int)round((self::roll($pid, "start:$ymd:$i") - 0.5) * 40);
            $dur   = (int)round($durMin * (0.7 + self::roll($pid, "dur:$ymd:$i") * 0.6) * $scale);
            if ($dur <= 0) continue;
            $out[] = [$midnight + $start * 60, $midnight + ($start + $dur) * 60];
        }
        return $out;
    }

    /** War der NPC im Zeitraum [$from, $to] (Unix-Zeit) irgendwann online? */
    public static function onlineBetween(array $profile, int $from, int $to, int $activity = 100): bool
    {
        // Vortag mitprüfen: Fenster können über Mitternacht laufen (Nachteule)
        for ($d = strtotime(date('Y-m-d', $from)) - 86400; $d <= $to; $d += 86400) {
            foreach (self::sessionsForDay($profile, date('Y-m-d', $d), $activity) as [$s, $e]) {
                if ($s <= $to && $e >= $from) return true;
            }
        }
        return false;
    }

    public static function isOnline(array $profile, int $ts, int $activity = 100): bool
    {
        return self::onlineBetween($profile, $ts, $ts, $activity);
    }

    /**
     * Setzt `last_active` für alle gerade online NPCs (vom Master-Cron minütlich).
     * Ist der Tagesrhythmus abgeschaltet, gelten alle NPCs als online.
     */
    public static function touchOnline(Database $db, array $cfg): int
    {
        $now      = time();
        $schedule = (int)($cfg['npc_schedule'] ?? 1) === 1;
        $activity = (int)($cfg['npc_activity'] ?? 100);

        $ids = [];
        foreach (self::all($db) as $pid => $p) {
            if (!$schedule || self::isOnline($p, $now, $activity)) $ids[] = (int)$pid;
        }
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $db->execute("UPDATE players SET last_active = NOW() WHERE id IN ($ph)", $ids);
        }
        return count($ids);
    }

    /** Deterministischer Zufallswert in [0, 1) für (NPC, Schlüssel). */
    public static function roll(int $pid, string $key): float
    {
        return (hexdec(substr(md5($pid . ':' . $key), 0, 8)) % 100000) / 100000.0;
    }
}
