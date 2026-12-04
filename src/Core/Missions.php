<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Missionen (Gebäude „Missionszentrale“).
 *
 * Der Spieler schickt Einheiten (Schiffe der Heimatflotte, Agenten)
 * für eine feste Zahl an WTs los. Solange die Mission läuft, sind die Einheiten
 * weg (nicht in `ships`/`fleets`, zählen aber weiter zu den Punkten). Danach
 * kehren sie – abzüglich Verlusten – zurück, bei Erfolg mit Belohnung.
 * Jede Mission hat pro Spieler eine Abklingzeit.
 *
 * Katalog: Portal-DB `missions` (Admin → Missionen), fehlt er, wird er aus
 * DEFAULTS angelegt. Laufende/abgeschlossene Missionen: Server-DB `player_missions`.
 *
 * Skalierung mit dem Rundenalter (WT): faktor = 1 + scale_pct/100 · log2(1 + WT/scale_wt),
 * gedeckelt bei scale_max. Benötigte Einheiten und Ressourcen-Belohnungen × faktor,
 * seltene Belohnungen (Tronic, Kollektoren, Agenten) × (1 + (faktor−1)/2).
 */
final class Missions
{
    public const RESOURCES   = ['multiplex', 'dyharra', 'iradium', 'eternium'];
    // Sonden werden nicht (mehr) eingesetzt; alte 'probe'-Einträge fallen in cleanList() raus,
    // laufende Missionen mit Sonden geben sie in giveUnits() trotzdem zurück.
    public const UNIT_TYPES  = ['ship' => 'Schiff', 'agent' => 'Agenten'];
    public const REWARD_TYPES = ['resource' => 'Ressource', 'tronic' => 'Tronic', 'collector' => 'Kollektoren', 'agent' => 'Agenten'];
    public const SHIP_KEYS   = ['jaeger', 'jagdboot', 'zerstoerer', 'kreuzer', 'schlachtschiff', 'bomber', 'transmitterschiff', 'traeger'];
    public const BUILDING    = 'missionszentrale';

    /** Standardkatalog (wird angelegt, wenn die Portal-Tabelle leer ist). */
    public const DEFAULTS = [
        'bergbau_eskorte' => [
            'name' => 'Bergbau-Eskorte', 'icon' => '⛏', 'sort_order' => 10,
            'description' => 'Ein Bergbaukonsortium braucht Geleitschutz durch ein Asteroidenfeld. Bezahlt wird in Rohstoffen.',
            'duration_wt' => 30, 'cooldown_wt' => 90, 'success_pct' => 95, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'units'   => [['type' => 'ship', 'key' => 'jaeger', 'base' => 300], ['type' => 'ship', 'key' => 'jagdboot', 'base' => 60]],
            'rewards' => [['type' => 'resource', 'key' => 'multiplex', 'base' => 30000], ['type' => 'resource', 'key' => 'dyharra', 'base' => 12000]],
        ],
        'konvoischutz' => [
            'name' => 'Konvoischutz', 'icon' => '🛡', 'sort_order' => 20,
            'description' => 'Ein Handelskonvoi durchquert umkämpften Raum. Deine Träger und Jäger halten ihm den Rücken frei.',
            'duration_wt' => 40, 'cooldown_wt' => 120, 'success_pct' => 90, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'units'   => [['type' => 'ship', 'key' => 'kreuzer', 'base' => 15], ['type' => 'ship', 'key' => 'jaeger', 'base' => 250]],
            'rewards' => [['type' => 'resource', 'key' => 'multiplex', 'base' => 20000], ['type' => 'resource', 'key' => 'dyharra', 'base' => 15000],
                          ['type' => 'resource', 'key' => 'iradium', 'base' => 8000], ['type' => 'resource', 'key' => 'eternium', 'base' => 4000]],
        ],
        'piratennest' => [
            'name' => 'Piratennest ausheben', 'icon' => '☠', 'sort_order' => 30,
            'description' => 'Plünderer haben sich in einem Nebel verschanzt. Wer ihr Lager stürmt, behält die Beute – wenn er zurückkommt.',
            'duration_wt' => 50, 'cooldown_wt' => 160, 'success_pct' => 75, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'units'   => [['type' => 'ship', 'key' => 'zerstoerer', 'base' => 40], ['type' => 'ship', 'key' => 'jagdboot', 'base' => 120]],
            'rewards' => [['type' => 'resource', 'key' => 'iradium', 'base' => 20000], ['type' => 'resource', 'key' => 'eternium', 'base' => 10000],
                          ['type' => 'tronic', 'key' => '', 'base' => 1]],
        ],
        'wrackfeld' => [
            'name' => 'Wrackfeld bergen', 'icon' => '♻', 'sort_order' => 40,
            'description' => 'Nach einer alten Raumschlacht treiben Tausende Wracks im All. Transmitter schleppen das Brauchbare heim.',
            'duration_wt' => 60, 'cooldown_wt' => 200, 'success_pct' => 90, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'units'   => [['type' => 'ship', 'key' => 'transmitterschiff', 'base' => 30], ['type' => 'ship', 'key' => 'kreuzer', 'base' => 10]],
            'rewards' => [['type' => 'resource', 'key' => 'multiplex', 'base' => 50000], ['type' => 'resource', 'key' => 'iradium', 'base' => 15000]],
        ],
        'kollektorfelder' => [
            'name' => 'Verwaiste Kollektorfelder', 'icon' => '☀', 'sort_order' => 50,
            'description' => 'Eine aufgegebene Kolonie hat ihre Sonnenkollektoren zurückgelassen. Transmitter können sie einfangen und heimstrahlen.',
            'duration_wt' => 80, 'cooldown_wt' => 400, 'success_pct' => 80, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'units'   => [['type' => 'ship', 'key' => 'transmitterschiff', 'base' => 50], ['type' => 'ship', 'key' => 'zerstoerer', 'base' => 20]],
            'rewards' => [['type' => 'collector', 'key' => '', 'base' => 3]],
        ],
        'tiefenraum' => [
            'name' => 'Tiefenraum-Vermessung', 'icon' => '🔭', 'sort_order' => 60,
            'description' => 'Schnelle Jagdboote vermessen unerforschte Regionen jenseits der Sektorgrenzen – und bringen manchmal Tronic mit.',
            'duration_wt' => 40, 'cooldown_wt' => 160, 'success_pct' => 85, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'units'   => [['type' => 'ship', 'key' => 'jagdboot', 'base' => 80]],
            'rewards' => [['type' => 'tronic', 'key' => '', 'base' => 2], ['type' => 'resource', 'key' => 'eternium', 'base' => 6000]],
        ],
        'gilde_unterwandern' => [
            'name' => 'Unterwanderung der Handelsgilde', 'icon' => '🕵', 'sort_order' => 70,
            'description' => 'Deine Agenten schleusen sich in die Buchhaltung der Handelsgilde ein und zweigen Eternium ab.',
            'duration_wt' => 30, 'cooldown_wt' => 180, 'success_pct' => 70, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'units'   => [['type' => 'agent', 'key' => '', 'base' => 8]],
            'rewards' => [['type' => 'resource', 'key' => 'eternium', 'base' => 15000], ['type' => 'tronic', 'key' => '', 'base' => 1]],
        ],
        'schattennetz' => [
            'name' => 'Anwerbung im Schattennetz', 'icon' => '👤', 'sort_order' => 80,
            'description' => 'Erfahrene Agenten suchen in den Hinterhöfen der Raumhäfen nach neuen Talenten.',
            'duration_wt' => 60, 'cooldown_wt' => 300, 'success_pct' => 80, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'units'   => [['type' => 'agent', 'key' => '', 'base' => 5]],
            'rewards' => [['type' => 'agent', 'key' => '', 'base' => 4]],
        ],
        'machtdemonstration' => [
            'name' => 'Machtdemonstration', 'icon' => '⚔', 'sort_order' => 90,
            'description' => 'Eine Flottenparade an der Grenze schüchtert die Nachbarn ein – sie zahlen Tribut in Tronic und Kollektoren.',
            'duration_wt' => 100, 'cooldown_wt' => 480, 'success_pct' => 85, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 500,
            'units'   => [['type' => 'ship', 'key' => 'schlachtschiff', 'base' => 6], ['type' => 'ship', 'key' => 'kreuzer', 'base' => 20],
                          ['type' => 'ship', 'key' => 'jaeger', 'base' => 400]],
            'rewards' => [['type' => 'tronic', 'key' => '', 'base' => 3], ['type' => 'collector', 'key' => '', 'base' => 2],
                          ['type' => 'resource', 'key' => 'eternium', 'base' => 20000]],
        ],
        'artefaktspur' => [
            'name' => 'Spur eines Artefakts', 'icon' => '✦', 'sort_order' => 100,
            'description' => 'Uralte Signale deuten auf ein Relikt der Vorläufer. Eine schwere Expedition folgt der Spur ins Ungewisse.',
            'duration_wt' => 120, 'cooldown_wt' => 600, 'success_pct' => 60, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 1000,
            'units'   => [['type' => 'ship', 'key' => 'traeger', 'base' => 4], ['type' => 'ship', 'key' => 'bomber', 'base' => 20]],
            'rewards' => [['type' => 'collector', 'key' => '', 'base' => 5], ['type' => 'tronic', 'key' => '', 'base' => 4]],
        ],
    ];

    private static bool $portalReady = false;
    private static array $serverReady = [];

    // ─── Tabellen ────────────────────────────────────────────────────────────

    /** Portal-Katalog anlegen und bei Bedarf mit DEFAULTS füllen. */
    public static function ensureCatalog(Database $portal): void
    {
        if (self::$portalReady) return;
        try {
            $portal->execute("CREATE TABLE IF NOT EXISTS `missions` (
                `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `key`           VARCHAR(48)  NOT NULL,
                `name`          VARCHAR(96)  NOT NULL,
                `icon`          VARCHAR(16)  NOT NULL DEFAULT '◎',
                `description`   TEXT         NULL,
                `duration_wt`   INT UNSIGNED NOT NULL DEFAULT 40,
                `cooldown_wt`   INT UNSIGNED NOT NULL DEFAULT 120,
                `success_pct`   TINYINT UNSIGNED NOT NULL DEFAULT 90,
                `loss_pct`      TINYINT UNSIGNED NOT NULL DEFAULT 5,
                `fail_loss_pct` TINYINT UNSIGNED NOT NULL DEFAULT 30,
                `min_round_wt`  INT UNSIGNED NOT NULL DEFAULT 0,
                `units`         TEXT         NOT NULL,
                `rewards`       TEXT         NOT NULL,
                `active`        TINYINT(1)   NOT NULL DEFAULT 1,
                `sort_order`    INT          NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_mission_key` (`key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable) {
            // z.B. SQLite in Tests – Tabelle wird dort vorher angelegt
        }
        try {
            if ((int)$portal->fetchValue("SELECT COUNT(*) FROM missions") === 0) {
                self::installDefaults($portal);
            }
            self::$portalReady = true;
        } catch (\Throwable) {
        }
    }

    /** Fehlende Standardmissionen anlegen (bestehende bleiben unverändert). Gibt die Anzahl zurück. */
    public static function installDefaults(Database $portal): int
    {
        $n = 0;
        foreach (self::DEFAULTS as $key => $m) {
            if ($portal->fetchValue("SELECT COUNT(*) FROM missions WHERE `key` = ?", [$key])) continue;
            $portal->insert('missions', [
                'key'           => $key,
                'name'          => $m['name'],
                'icon'          => $m['icon'],
                'description'   => $m['description'],
                'duration_wt'   => $m['duration_wt'],
                'cooldown_wt'   => $m['cooldown_wt'],
                'success_pct'   => $m['success_pct'],
                'loss_pct'      => $m['loss_pct'],
                'fail_loss_pct' => $m['fail_loss_pct'],
                'min_round_wt'  => $m['min_round_wt'],
                'units'         => json_encode($m['units']),
                'rewards'       => json_encode($m['rewards']),
                'active'        => 1,
                'sort_order'    => $m['sort_order'],
            ]);
            $n++;
        }
        return $n;
    }

    public static function ensureServerTable(Database $db): void
    {
        $key = spl_object_id($db);
        if (isset(self::$serverReady[$key])) return;
        try {
            $db->execute("CREATE TABLE IF NOT EXISTS `player_missions` (
                `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `player_id`         INT UNSIGNED NOT NULL,
                `mission_key`       VARCHAR(48)  NOT NULL,
                `mission_name`      VARCHAR(96)  NOT NULL,
                `status`            VARCHAR(10)  NOT NULL DEFAULT 'active',
                `units_json`        TEXT         NOT NULL,
                `rewards_json`      TEXT         NOT NULL,
                `result_json`       TEXT         NULL,
                `factor`            DECIMAL(6,2) NOT NULL DEFAULT 1.00,
                `success_pct`       TINYINT UNSIGNED NOT NULL DEFAULT 90,
                `loss_pct`          TINYINT UNSIGNED NOT NULL DEFAULT 5,
                `fail_loss_pct`     TINYINT UNSIGNED NOT NULL DEFAULT 30,
                `cooldown_wt`       INT UNSIGNED NOT NULL DEFAULT 0,
                `ticks_total`       INT UNSIGNED NOT NULL,
                `ticks_remaining`   INT UNSIGNED NOT NULL,
                `started_wt`        INT UNSIGNED NOT NULL DEFAULT 0,
                `finished_wt`       INT UNSIGNED NULL,
                `cooldown_until_wt` INT UNSIGNED NULL,
                `started_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `finished_at`       DATETIME     NULL,
                PRIMARY KEY (`id`),
                KEY `idx_pm_player` (`player_id`, `status`),
                KEY `idx_pm_key` (`player_id`, `mission_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable) {
        }
        self::$serverReady[$key] = true;
    }

    // ─── Katalog & Skalierung ────────────────────────────────────────────────

    /** Missionen aus dem Katalog, JSON-Felder dekodiert, nach sort_order. */
    public static function catalog(Database $portal, bool $onlyActive = true): array
    {
        self::ensureCatalog($portal);
        $rows = $portal->fetchAll(
            "SELECT * FROM missions" . ($onlyActive ? " WHERE active = 1" : "") . " ORDER BY sort_order, id"
        );
        $out = [];
        foreach ($rows as $r) {
            $r['units']   = self::cleanList(json_decode($r['units'] ?? '[]', true), true);
            $r['rewards'] = self::cleanList(json_decode($r['rewards'] ?? '[]', true), false);
            $out[$r['key']] = $r;
        }
        return $out;
    }

    /** Nur gültige Einträge (bekannte Typen/Schlüssel, Basis > 0). */
    public static function cleanList(mixed $list, bool $units): array
    {
        if (!is_array($list)) return [];
        $types = $units ? self::UNIT_TYPES : self::REWARD_TYPES;
        $out = [];
        foreach ($list as $e) {
            if (!is_array($e)) continue;
            $type = (string)($e['type'] ?? '');
            $key  = (string)($e['key'] ?? '');
            $base = (float)($e['base'] ?? 0);
            if (!isset($types[$type]) || $base <= 0) continue;
            if ($type === 'ship' && !in_array($key, self::SHIP_KEYS, true)) continue;
            if ($type === 'resource' && !in_array($key, self::RESOURCES, true)) continue;
            if (!in_array($type, ['ship', 'resource'], true)) $key = '';
            $out[] = ['type' => $type, 'key' => $key, 'base' => $base];
        }
        return $out;
    }

    /** Aktueller WT der Runde (Rundenalter). */
    public static function roundWt(Database $db): int
    {
        return (int)($db->fetchValue("SELECT COALESCE(MAX(tick_number),0) FROM tick_log WHERE type='wt'") ?? 0);
    }

    public static function factor(int $wt, array $cfg): float
    {
        $scaleWt  = max(1, (int)($cfg['mission_scale_wt'] ?? 500));
        $scalePct = max(0.0, (float)($cfg['mission_scale_pct'] ?? 100));
        $max      = max(1.0, (float)($cfg['mission_scale_max'] ?? 8));
        $f = 1 + ($scalePct / 100) * log(1 + max(0, $wt) / $scaleWt, 2);
        return round(min($max, max(1.0, $f)), 2);
    }

    /** Benötigte Einheiten und Belohnungen einer Mission beim gegebenen Faktor. */
    public static function scaled(array $mission, float $factor, array $cfg): array
    {
        $rewardPct = max(0.0, (float)($cfg['mission_reward_pct'] ?? 100)) / 100;
        $rareF     = 1 + ($factor - 1) / 2;
        $units = [];
        foreach ($mission['units'] as $u) {
            $units[] = ['qty' => self::nice($u['base'] * $factor)] + $u;
        }
        $rewards = [];
        foreach ($mission['rewards'] as $r) {
            $f   = $r['type'] === 'resource' ? $factor : $rareF;
            $qty = $r['type'] === 'resource' ? self::nice($r['base'] * $f * $rewardPct) : (int)max(1, round($r['base'] * $f * $rewardPct));
            if ($rewardPct <= 0) $qty = 0;
            $rewards[] = ['qty' => $qty] + $r;
        }
        return ['units' => $units, 'rewards' => $rewards];
    }

    /** Auf zwei gültige Stellen runden (1234 → 1200), kleine Zahlen exakt aufrunden. */
    public static function nice(float $x): int
    {
        if ($x <= 0) return 0;
        if ($x < 100) return (int)ceil($x);
        $mag = 10 ** (floor(log10($x)) - 1);
        return (int)(round($x / $mag) * $mag);
    }

    // ─── Spielerzustand ──────────────────────────────────────────────────────

    /**
     * Verfügbare Einheiten: NUR Schiffe der Heimatflotte (Slot 0) – Schiffe in Flotten 1–3
     * zählen nicht – und Agenten (`intel_agents`). Agenten auf Mission sind dort bereits
     * abgezogen und stehen auch für Spionage/Abwehr nicht zur Verfügung, bis sie zurück sind.
     */
    public static function available(Database $db, int $pid): array
    {
        $home = $db->fetchValue("SELECT ships_json FROM fleets WHERE player_id = ? AND slot_number = 0", [$pid]);
        $ships = array_map('intval', json_decode((string)($home ?? '{}'), true) ?: []);
        return [
            'ship'  => $ships,
            'agent' => (int)($db->fetchValue("SELECT quantity FROM intel_agents WHERE player_id = ?", [$pid]) ?? 0),
            'probe' => (int)($db->fetchValue("SELECT quantity FROM intel_probes WHERE player_id = ?", [$pid]) ?? 0),
        ];
    }

    public static function haveOf(array $avail, array $unit): int
    {
        return $unit['type'] === 'ship' ? (int)($avail['ship'][$unit['key']] ?? 0) : (int)($avail[$unit['type']] ?? 0);
    }

    /** Laufende Missionen des Spielers. */
    public static function active(Database $db, int $pid): array
    {
        self::ensureServerTable($db);
        return $db->fetchAll(
            "SELECT * FROM player_missions WHERE player_id = ? AND status = 'active' ORDER BY ticks_remaining, id",
            [$pid]
        );
    }

    /** Abklingzeiten: mission_key → WT, ab dem sie wieder startbar ist (nur wenn > aktueller WT). */
    public static function cooldowns(Database $db, int $pid, int $wt): array
    {
        self::ensureServerTable($db);
        $rows = $db->fetchAll(
            "SELECT mission_key, MAX(cooldown_until_wt) AS until_wt FROM player_missions
             WHERE player_id = ? AND status <> 'active' GROUP BY mission_key",
            [$pid]
        );
        $out = [];
        foreach ($rows as $r) {
            if ((int)$r['until_wt'] > $wt) $out[$r['mission_key']] = (int)$r['until_wt'];
        }
        return $out;
    }

    public static function history(Database $db, int $pid, int $limit = 10): array
    {
        self::ensureServerTable($db);
        return $db->fetchAll(
            "SELECT * FROM player_missions WHERE player_id = ? AND status <> 'active'
             ORDER BY finished_wt DESC, id DESC LIMIT " . max(1, $limit),
            [$pid]
        );
    }

    // ─── Mission starten ─────────────────────────────────────────────────────

    /** @return array{ok:bool, error?:string, mission?:array} */
    public static function start(Database $db, Database $portal, array $player, string $key, array $cfg): array
    {
        $pid = (int)$player['id'];
        self::ensureServerTable($db);

        if ((int)($cfg['missions_enabled'] ?? 1) !== 1) return ['ok' => false, 'error' => 'Missionen sind auf diesem Server deaktiviert.'];
        if (!$db->fetchValue("SELECT COUNT(*) FROM buildings WHERE player_id = ? AND building_type = ? AND level >= 1", [$pid, self::BUILDING])) {
            return ['ok' => false, 'error' => 'Dafür brauchst du die Missionszentrale.'];
        }
        $catalog = self::catalog($portal);
        $m = $catalog[$key] ?? null;
        if (!$m || !$m['units']) return ['ok' => false, 'error' => 'Unbekannte Mission.'];

        $wt = self::roundWt($db);
        if ($wt < (int)$m['min_round_wt']) {
            return ['ok' => false, 'error' => "Diese Mission ist erst ab WT {$m['min_round_wt']} verfügbar."];
        }
        $active = self::active($db, $pid);
        foreach ($active as $a) {
            if ($a['mission_key'] === $key) return ['ok' => false, 'error' => 'Diese Mission läuft bereits.'];
        }
        $maxActive = max(1, (int)($cfg['mission_max_active'] ?? 2));
        if (count($active) >= $maxActive) {
            return ['ok' => false, 'error' => "Die Missionszentrale koordiniert höchstens {$maxActive} Missionen gleichzeitig."];
        }
        $cd = self::cooldowns($db, $pid, $wt);
        if (isset($cd[$key])) {
            return ['ok' => false, 'error' => 'Abklingzeit: wieder verfügbar in ' . ($cd[$key] - $wt) . ' WT.'];
        }

        $factor = self::factor($wt, $cfg);
        $s      = self::scaled($m, $factor, $cfg);

        // Geheimdienst-Sabotage „Missionssystem“: neue Missionen dauern länger (Original +10 %)
        $duration = max(1, (int)$m['duration_wt']);
        if (Intel::isSabotaged($db, $pid, 'missions', $wt)) {
            $duration = (int)ceil($duration * (1 + Intel::sabotageParams('missions', $cfg)['effect'] / 100));
        }

        $db->beginTransaction();
        try {
            // Verfügbarkeit erst in der Transaktion prüfen (Doppelklick)
            $avail = self::available($db, $pid);
            foreach ($s['units'] as $u) {
                if (self::haveOf($avail, $u) < $u['qty']) {
                    $db->rollback();
                    return ['ok' => false, 'error' => 'Nicht genug Einheiten für diese Mission.'];
                }
            }
            self::takeUnits($db, $pid, $s['units'], $avail);
            $db->insert('player_missions', [
                'player_id'       => $pid,
                'mission_key'     => $key,
                'mission_name'    => mb_substr($m['name'], 0, 96),
                'status'          => 'active',
                'units_json'      => json_encode($s['units']),
                'rewards_json'    => json_encode($s['rewards']),
                'factor'          => $factor,
                'success_pct'     => (int)$m['success_pct'],
                'loss_pct'        => (int)$m['loss_pct'],
                'fail_loss_pct'   => (int)$m['fail_loss_pct'],
                'cooldown_wt'     => (int)$m['cooldown_wt'],
                'ticks_total'     => $duration,
                'ticks_remaining' => $duration,
                'started_wt'      => $wt,
                'started_at'      => date('Y-m-d H:i:s'),
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
        return ['ok' => true, 'mission' => $m];
    }

    private static function takeUnits(Database $db, int $pid, array $units, array $avail): void
    {
        $home = $avail['ship'];
        $shipsChanged = false;
        foreach ($units as $u) {
            $q = (int)$u['qty'];
            if ($q <= 0) continue;
            if ($u['type'] === 'ship') {
                $home[$u['key']] = max(0, (int)($home[$u['key']] ?? 0) - $q);
                $db->execute(
                    "UPDATE ships SET quantity = CASE WHEN quantity > ? THEN quantity - ? ELSE 0 END WHERE player_id = ? AND ship_type = ?",
                    [$q, $q, $pid, $u['key']]
                );
                $shipsChanged = true;
            } elseif ($u['type'] === 'agent') {
                $db->execute("UPDATE intel_agents SET quantity = quantity - ? WHERE player_id = ?", [$q, $pid]);
            } elseif ($u['type'] === 'probe') {
                $db->execute("UPDATE intel_probes SET quantity = quantity - ? WHERE player_id = ?", [$q, $pid]);
            }
        }
        if ($shipsChanged) {
            $db->execute(
                "UPDATE fleets SET ships_json = ? WHERE player_id = ? AND slot_number = 0",
                [json_encode(array_filter($home, fn($v) => $v > 0) ?: new \stdClass()), $pid]
            );
        }
    }

    // ─── WT: Missionen abschließen ───────────────────────────────────────────

    /**
     * Läuft im WT: Restdauer runterzählen, fertige Missionen auswerten.
     * $rand liefert eine Zahl in [0,1) (für Tests austauschbar).
     * @return int Anzahl abgeschlossener Missionen
     */
    public static function process(Database $db, array $cfg, ?callable $rand = null): int
    {
        self::ensureServerTable($db);
        $rand ??= fn() => mt_rand() / (mt_getrandmax() + 1);

        $db->execute("UPDATE player_missions SET ticks_remaining = ticks_remaining - 1 WHERE status = 'active' AND ticks_remaining > 0");
        $done = $db->fetchAll("SELECT * FROM player_missions WHERE status = 'active' AND ticks_remaining <= 0 ORDER BY id");
        if (!$done) return 0;

        $wt = self::roundWt($db);
        $collectorMax = (int)($cfg['collector_max'] ?? 0);
        foreach ($done as $pm) {
            $pid     = (int)$pm['player_id'];
            $units   = json_decode($pm['units_json'] ?? '[]', true) ?: [];
            $rewards = json_decode($pm['rewards_json'] ?? '[]', true) ?: [];
            $success = $rand() * 100 < (int)$pm['success_pct'];
            $lossPct = (int)($success ? $pm['loss_pct'] : $pm['fail_loss_pct']);

            // Verluste würfeln (±50 % um den Sollwert), Rest kehrt heim
            $returned = [];
            $lost     = [];
            foreach ($units as $u) {
                $q = (int)($u['qty'] ?? 0);
                $l = $lossPct > 0 ? (int)floor($q * $lossPct / 100 * (0.5 + $rand())) : 0;
                $l = min($q, max(0, $l));
                $returned[] = ['qty' => $q - $l] + $u;
                $lost[]     = ['qty' => $l] + $u;
            }

            $db->beginTransaction();
            try {
                self::giveUnits($db, $pid, $returned);
                $granted = [];
                if ($success) {
                    $granted = self::grantRewards($db, $pid, $rewards, $collectorMax);
                }
                $db->execute(
                    "UPDATE player_missions SET status = ?, result_json = ?, finished_wt = ?, cooldown_until_wt = ?, finished_at = ?
                     WHERE id = ?",
                    [
                        $success ? 'success' : 'failed',
                        json_encode(['returned' => $returned, 'lost' => $lost, 'granted' => $granted]),
                        $wt, $wt + (int)$pm['cooldown_wt'], date('Y-m-d H:i:s'), (int)$pm['id'],
                    ]
                );
                self::message($db, $pid, $pm, $success, $returned, $lost, $granted);
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollback();
                echo "[WT]  Mission #{$pm['id']} fehlgeschlagen: {$e->getMessage()}\n";
            }
        }
        return count($done);
    }

    private static function giveUnits(Database $db, int $pid, array $units): void
    {
        $home = null;
        foreach ($units as $u) {
            $q = (int)($u['qty'] ?? 0);
            if ($q <= 0) continue;
            if ($u['type'] === 'ship') {
                if ($db->fetchValue("SELECT COUNT(*) FROM ships WHERE player_id = ? AND ship_type = ?", [$pid, $u['key']])) {
                    $db->execute("UPDATE ships SET quantity = quantity + ? WHERE player_id = ? AND ship_type = ?", [$q, $pid, $u['key']]);
                } else {
                    $db->insert('ships', ['player_id' => $pid, 'ship_type' => $u['key'], 'quantity' => $q]);
                }
                $home ??= array_map('intval', json_decode((string)($db->fetchValue(
                    "SELECT ships_json FROM fleets WHERE player_id = ? AND slot_number = 0", [$pid]
                ) ?? '{}'), true) ?: []);
                $home[$u['key']] = ($home[$u['key']] ?? 0) + $q;
            } elseif ($u['type'] === 'agent' || $u['type'] === 'probe') {
                self::addCounter($db, $u['type'] === 'agent' ? 'intel_agents' : 'intel_probes', $pid, $q);
            }
        }
        if ($home !== null) {
            $json = json_encode($home);
            if ($db->fetchValue("SELECT COUNT(*) FROM fleets WHERE player_id = ? AND slot_number = 0", [$pid])) {
                $db->execute("UPDATE fleets SET ships_json = ? WHERE player_id = ? AND slot_number = 0", [$json, $pid]);
            } else {
                $db->insert('fleets', ['player_id' => $pid, 'slot_number' => 0, 'status' => 'home', 'ships_json' => $json]);
            }
        }
    }

    private static function addCounter(Database $db, string $table, int $pid, int $q): void
    {
        if ($db->fetchValue("SELECT COUNT(*) FROM `{$table}` WHERE player_id = ?", [$pid])) {
            $db->execute("UPDATE `{$table}` SET quantity = quantity + ? WHERE player_id = ?", [$q, $pid]);
        } else {
            $db->insert($table, ['player_id' => $pid, 'quantity' => $q]);
        }
    }

    private static function grantRewards(Database $db, int $pid, array $rewards, int $collectorMax): array
    {
        $granted = [];
        foreach ($rewards as $r) {
            $q = (int)($r['qty'] ?? 0);
            if ($q <= 0) continue;
            switch ($r['type']) {
                case 'resource':
                    if (!in_array($r['key'], self::RESOURCES, true)) continue 2;
                    $db->execute("UPDATE resources SET `{$r['key']}` = `{$r['key']}` + ? WHERE player_id = ?", [$q, $pid]);
                    break;
                case 'tronic':
                    $db->execute("UPDATE resources SET tronic = tronic + ? WHERE player_id = ?", [$q, $pid]);
                    break;
                case 'collector':
                    if ($collectorMax > 0) {
                        $have = (int)($db->fetchValue("SELECT quantity FROM collectors WHERE player_id = ?", [$pid]) ?? 0);
                        $q = max(0, min($q, $collectorMax - $have));
                        if ($q <= 0) { $granted[] = ['qty' => 0, 'capped' => true] + $r; continue 2; }
                    }
                    self::addCounter($db, 'collectors', $pid, $q);
                    break;
                case 'agent':
                    self::addCounter($db, 'intel_agents', $pid, $q);
                    break;
                default:
                    continue 2;
            }
            $granted[] = ['qty' => $q] + $r;
        }
        return $granted;
    }

    // ─── Texte ───────────────────────────────────────────────────────────────

    public static function label(array $e, ?callable $shipName = null): string
    {
        return match ($e['type']) {
            'ship'      => $shipName ? $shipName($e['key']) : $e['key'],
            'agent'     => 'Agenten',
            'probe'     => 'Spionagesonden',
            'resource'  => ucfirst($e['key']),
            'tronic'    => 'Tronic',
            'collector' => 'Kollektoren',
            default     => $e['type'],
        };
    }

    public static function listText(array $list, ?callable $shipName = null): string
    {
        $parts = [];
        foreach ($list as $e) {
            if ((int)($e['qty'] ?? 0) > 0) $parts[] = number_format((int)$e['qty'], 0, ',', '.') . ' ' . self::label($e, $shipName);
        }
        return $parts ? implode(', ', $parts) : 'nichts';
    }

    private static function message(Database $db, int $pid, array $pm, bool $success, array $returned, array $lost, array $granted): void
    {
        $race = (string)($db->fetchValue("SELECT race FROM players WHERE id = ?", [$pid]) ?? 'eternal');
        $shipName = self::shipNamer($race);
        $name = $pm['mission_name'];
        $body = $success
            ? "Die Mission „{$name}“ war erfolgreich.\n\nBelohnung: " . self::listText($granted, $shipName)
            : "Die Mission „{$name}“ ist gescheitert – es gibt keine Belohnung.";
        if (array_filter($granted, fn($g) => !empty($g['capped']))) {
            $body .= "\n(Kollektor-Obergrenze erreicht – keine weiteren Kollektoren.)";
        }
        $body .= "\n\nZurückgekehrt: " . self::listText($returned, $shipName)
               . "\nVerloren: " . self::listText($lost, $shipName)
               . "\n\nAbklingzeit: {$pm['cooldown_wt']} WT.";
        $db->insert('messages', [
            'player_id' => $pid,
            'type'      => 'system',
            'subject'   => mb_substr(($success ? '🛰 Mission erfolgreich: ' : '🛰 Mission gescheitert: ') . $name, 0, 128),
            'body'      => $body,
            'is_read'   => 0,
            'sent_at'   => date('Y-m-d H:i:s'),
        ]);
    }

    /** Liefert fn(shipKey) → rassenspezifischer Schiffsname (fällt auf den Schlüssel zurück). */
    public static function shipNamer(string $race): callable
    {
        static $cache = [];
        if (!isset($cache[$race])) {
            $names = [];
            try {
                $tt = new \DieEwigen\Models\Techtree($race);
                foreach (self::SHIP_KEYS as $k) $names[$k] = $tt->name('ships', $k);
            } catch (\Throwable) {
            }
            $cache[$race] = $names;
        }
        $names = $cache[$race];
        return fn(string $k) => $names[$k] ?? $k;
    }

    // ─── Punkte ──────────────────────────────────────────────────────────────

    /** Schiffe auf laufenden Missionen: [player_id][ship_type] = qty (zählen weiter zu den Punkten). */
    public static function shipsOnMission(Database $db): array
    {
        $out = [];
        try {
            foreach ($db->fetchAll("SELECT player_id, units_json FROM player_missions WHERE status = 'active'") as $r) {
                foreach (json_decode($r['units_json'] ?? '[]', true) ?: [] as $u) {
                    if (($u['type'] ?? '') !== 'ship') continue;
                    $out[(int)$r['player_id']][$u['key']] = ($out[(int)$r['player_id']][$u['key']] ?? 0) + (int)($u['qty'] ?? 0);
                }
            }
        } catch (\Throwable) {
            // Tabelle noch nicht vorhanden
        }
        return $out;
    }
}
