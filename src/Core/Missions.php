<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Missionen (Gebäude „Missionszentrale“) nach dem Original (de_2.0 `missions.php`).
 *
 * Zwei Arten, beliebig kombinierbar:
 *   * Flottenmission (Katalogfeld `cargo` > 0): der Spieler wählt eine Flotte I–III,
 *     die zu Hause ist. Der GANZE Slot geht auf Mission (fleets.status = 'mission'),
 *     die Schiffe bleiben darin, sind aber gesperrt (kein Angriff, keine Verteidigung,
 *     keine Umverteilung). Die Belohnung skaliert mit dem Frachtraum der Flotte
 *     (Σ Schiffe × Techtree-Stat `cargo`, Original-Frachtschiff 500 / Ishtar 550):
 *     Anteil = min(100 %, Frachtraum ÷ benötigter Frachtraum).
 *   * Agentenmission (`units` mit Agenten): Agenten werden abgezogen und kehren zurück.
 *
 * Dauer und Abklingzeit laufen in KT (`Missions::process` in cron/kt.php).
 * Freischaltung über das Rundenalter bleibt in WT (`min_round_wt`).
 *
 * Katalog: Portal-DB `missions` (Admin → Missionen), fehlt er, wird er aus
 * DEFAULTS angelegt. Laufende/abgeschlossene Missionen: Server-DB `player_missions`.
 *
 * Skalierung mit dem Rundenalter (WT): faktor = 1 + scale_pct/100 · log2(1 + WT/scale_wt),
 * gedeckelt bei scale_max. Agenten, Frachtraum und Ressourcen-Belohnungen × faktor,
 * seltene Belohnungen (Tronic, Kollektoren, Agenten) × (1 + (faktor−1)/2).
 */
final class Missions
{
    public const RESOURCES    = ['multiplex', 'dyharra', 'iradium', 'eternium'];
    // Schiffe stecken seit dem Umbau auf Flottenslots nicht mehr in `units`; alte
    // 'ship'/'probe'-Einträge fallen in cleanList() raus, laufende Altmissionen geben
    // sie in giveUnits() trotzdem zurück.
    public const UNIT_TYPES   = ['agent' => 'Agenten'];
    public const REWARD_TYPES = ['resource' => 'Ressource', 'tronic' => 'Tronic', 'collector' => 'Kollektoren', 'agent' => 'Agenten'];
    public const SHIP_KEYS    = ['jaeger', 'jagdboot', 'zerstoerer', 'kreuzer', 'schlachtschiff', 'bomber', 'transmitterschiff', 'traeger', 'frachter', 'titan'];
    public const BUILDING     = 'missionszentrale';
    public const FLEET_SLOTS  = [1, 2, 3];

    /** Standardkatalog (wird angelegt, wenn die Portal-Tabelle leer ist). */
    public const DEFAULTS = [
        'bergbau_eskorte' => [
            'name' => 'Bergbau-Eskorte', 'icon' => '⛏', 'sort_order' => 10,
            'description' => 'Ein Bergbaukonsortium braucht Frachtraum, um Erz aus einem Asteroidenfeld zu holen. Bezahlt wird in Rohstoffen.',
            'duration_kt' => 8, 'cooldown_kt' => 23, 'success_pct' => 95, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'cargo' => 10000, 'units' => [],
            'rewards' => [['type' => 'resource', 'key' => 'multiplex', 'base' => 30000], ['type' => 'resource', 'key' => 'dyharra', 'base' => 12000]],
        ],
        'konvoischutz' => [
            'name' => 'Konvoi-Fracht', 'icon' => '🛡', 'sort_order' => 20,
            'description' => 'Ein Handelskonvoi sucht zusätzlichen Frachtraum durch umkämpften Raum. Der Lohn wird in allen vier Rohstoffen gezahlt.',
            'duration_kt' => 10, 'cooldown_kt' => 30, 'success_pct' => 90, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'cargo' => 12000, 'units' => [],
            'rewards' => [['type' => 'resource', 'key' => 'multiplex', 'base' => 20000], ['type' => 'resource', 'key' => 'dyharra', 'base' => 15000],
                          ['type' => 'resource', 'key' => 'iradium', 'base' => 8000], ['type' => 'resource', 'key' => 'eternium', 'base' => 4000]],
        ],
        'piratennest' => [
            'name' => 'Piratenbeute bergen', 'icon' => '☠', 'sort_order' => 30,
            'description' => 'Ein Piratennest wurde ausgehoben – wer Frachtraum mitbringt, darf das Lager räumen. Nicht jeder kommt zurück.',
            'duration_kt' => 13, 'cooldown_kt' => 40, 'success_pct' => 75, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'cargo' => 8000, 'units' => [],
            'rewards' => [['type' => 'resource', 'key' => 'iradium', 'base' => 20000], ['type' => 'resource', 'key' => 'eternium', 'base' => 10000],
                          ['type' => 'tronic', 'key' => '', 'base' => 1]],
        ],
        'wrackfeld' => [
            'name' => 'Wrackfeld bergen', 'icon' => '♻', 'sort_order' => 40,
            'description' => 'Nach einer alten Raumschlacht treiben Tausende Wracks im All. Je mehr Frachtraum, desto mehr Brauchbares kommt heim.',
            'duration_kt' => 15, 'cooldown_kt' => 50, 'success_pct' => 90, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'cargo' => 15000, 'units' => [],
            'rewards' => [['type' => 'resource', 'key' => 'multiplex', 'base' => 50000], ['type' => 'resource', 'key' => 'iradium', 'base' => 15000]],
        ],
        'kollektorfelder' => [
            'name' => 'Verwaiste Kollektorfelder', 'icon' => '☀', 'sort_order' => 50,
            'description' => 'Eine aufgegebene Kolonie hat ihre Sonnenkollektoren zurückgelassen. Sie müssen abgebaut und heimgeflogen werden.',
            'duration_kt' => 20, 'cooldown_kt' => 100, 'success_pct' => 80, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'cargo' => 10000, 'units' => [],
            'rewards' => [['type' => 'collector', 'key' => '', 'base' => 3]],
        ],
        'tiefenraum' => [
            'name' => 'Tiefenraum-Handel', 'icon' => '🔭', 'sort_order' => 60,
            'description' => 'Händler jenseits der Sektorgrenzen zahlen in Tronic – wenn man ihnen genug Ware bringt.',
            'duration_kt' => 10, 'cooldown_kt' => 40, 'success_pct' => 85, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'cargo' => 5000, 'units' => [],
            'rewards' => [['type' => 'tronic', 'key' => '', 'base' => 2], ['type' => 'resource', 'key' => 'eternium', 'base' => 6000]],
        ],
        'gilde_unterwandern' => [
            'name' => 'Unterwanderung der Handelsgilde', 'icon' => '🕵', 'sort_order' => 70,
            'description' => 'Deine Agenten schleusen sich in die Buchhaltung der Handelsgilde ein und zweigen Eternium ab.',
            'duration_kt' => 8, 'cooldown_kt' => 45, 'success_pct' => 70, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'cargo' => 0, 'units' => [['type' => 'agent', 'key' => '', 'base' => 8]],
            'rewards' => [['type' => 'resource', 'key' => 'eternium', 'base' => 15000], ['type' => 'tronic', 'key' => '', 'base' => 1]],
        ],
        'schattennetz' => [
            'name' => 'Anwerbung im Schattennetz', 'icon' => '👤', 'sort_order' => 80,
            'description' => 'Erfahrene Agenten suchen in den Hinterhöfen der Raumhäfen nach neuen Talenten.',
            'duration_kt' => 15, 'cooldown_kt' => 75, 'success_pct' => 80, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 0,
            'cargo' => 0, 'units' => [['type' => 'agent', 'key' => '', 'base' => 5]],
            'rewards' => [['type' => 'agent', 'key' => '', 'base' => 4]],
        ],
        'machtdemonstration' => [
            'name' => 'Tributlieferung', 'icon' => '⚔', 'sort_order' => 90,
            'description' => 'Eingeschüchterte Nachbarn zahlen Tribut in Tronic und Kollektoren – abholen muss man ihn selbst.',
            'duration_kt' => 25, 'cooldown_kt' => 120, 'success_pct' => 85, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 500,
            'cargo' => 20000, 'units' => [],
            'rewards' => [['type' => 'tronic', 'key' => '', 'base' => 3], ['type' => 'collector', 'key' => '', 'base' => 2],
                          ['type' => 'resource', 'key' => 'eternium', 'base' => 20000]],
        ],
        'artefaktspur' => [
            'name' => 'Spur eines Artefakts', 'icon' => '✦', 'sort_order' => 100,
            'description' => 'Uralte Signale deuten auf ein Relikt der Vorläufer. Eine schwere Expedition folgt der Spur ins Ungewisse.',
            'duration_kt' => 30, 'cooldown_kt' => 150, 'success_pct' => 60, 'loss_pct' => 0, 'fail_loss_pct' => 0, 'min_round_wt' => 1000,
            'cargo' => 15000, 'units' => [],
            'rewards' => [['type' => 'collector', 'key' => '', 'base' => 5], ['type' => 'tronic', 'key' => '', 'base' => 4]],
        ],
    ];

    private static bool $portalReady = false;
    private static array $serverReady = [];
    /** race → [shipKey → Frachtraum je Schiff] */
    private static array $cargoCache = [];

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
                `duration_kt`   INT UNSIGNED NOT NULL DEFAULT 10,
                `cooldown_kt`   INT UNSIGNED NOT NULL DEFAULT 30,
                `success_pct`   TINYINT UNSIGNED NOT NULL DEFAULT 90,
                `loss_pct`      TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `fail_loss_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `min_round_wt`  INT UNSIGNED NOT NULL DEFAULT 0,
                `cargo`         INT UNSIGNED NOT NULL DEFAULT 0,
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
                'duration_kt'   => $m['duration_kt'],
                'cooldown_kt'   => $m['cooldown_kt'],
                'success_pct'   => $m['success_pct'],
                'loss_pct'      => $m['loss_pct'],
                'fail_loss_pct' => $m['fail_loss_pct'],
                'min_round_wt'  => $m['min_round_wt'],
                'cargo'         => $m['cargo'],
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
                `fleet_slot`        TINYINT UNSIGNED NULL,
                `cargo_pct`         TINYINT UNSIGNED NOT NULL DEFAULT 100,
                `units_json`        TEXT         NOT NULL,
                `rewards_json`      TEXT         NOT NULL,
                `result_json`       TEXT         NULL,
                `factor`            DECIMAL(6,2) NOT NULL DEFAULT 1.00,
                `success_pct`       TINYINT UNSIGNED NOT NULL DEFAULT 90,
                `loss_pct`          TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `fail_loss_pct`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `cooldown_kt`       INT UNSIGNED NOT NULL DEFAULT 0,
                `ticks_total`       INT UNSIGNED NOT NULL,
                `ticks_remaining`   INT UNSIGNED NOT NULL,
                `started_wt`        INT UNSIGNED NOT NULL DEFAULT 0,
                `finished_wt`       INT UNSIGNED NULL,
                `started_kt`        INT UNSIGNED NOT NULL DEFAULT 0,
                `finished_kt`       INT UNSIGNED NULL,
                `cooldown_until_kt` INT UNSIGNED NULL,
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
            $r['cargo']   = (int)($r['cargo'] ?? 0);
            $out[$r['key']] = $r;
        }
        return $out;
    }

    /** Flottenmission? (braucht eine Flotte I–III mit Frachtraum) */
    public static function isFleetMission(array $m): bool
    {
        return (int)($m['cargo'] ?? 0) > 0;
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
            if ($type === 'resource' && !in_array($key, self::RESOURCES, true)) continue;
            if ($type !== 'resource') $key = '';
            $out[] = ['type' => $type, 'key' => $key, 'base' => $base];
        }
        return $out;
    }

    /** Aktueller WT der Runde (Rundenalter). */
    public static function roundWt(Database $db): int
    {
        return (int)($db->fetchValue("SELECT COALESCE(MAX(tick_number),0) FROM tick_log WHERE type='wt'") ?? 0);
    }

    /** Aktueller KT der Runde (Takt für Missionsdauer und Abklingzeit). */
    public static function roundKt(Database $db): int
    {
        return (int)($db->fetchValue("SELECT COALESCE(MAX(tick_number),0) FROM tick_log WHERE type='kt'") ?? 0);
    }

    public static function factor(int $wt, array $cfg): float
    {
        $scaleWt  = max(1, (int)($cfg['mission_scale_wt'] ?? 500));
        $scalePct = max(0.0, (float)($cfg['mission_scale_pct'] ?? 100));
        $max      = max(1.0, (float)($cfg['mission_scale_max'] ?? 8));
        $f = 1 + ($scalePct / 100) * log(1 + max(0, $wt) / $scaleWt, 2);
        return round(min($max, max(1.0, $f)), 2);
    }

    /**
     * Benötigte Agenten, benötigter Frachtraum und Belohnungen beim gegebenen Faktor.
     * $cargoPct (1–100) kürzt die Belohnungen bei zu wenig Frachtraum.
     */
    public static function scaled(array $mission, float $factor, array $cfg, int $cargoPct = 100): array
    {
        $rewardPct = max(0.0, (float)($cfg['mission_reward_pct'] ?? 100)) / 100;
        $fill      = max(0, min(100, $cargoPct)) / 100;
        $rareF     = 1 + ($factor - 1) / 2;
        $units = [];
        foreach ($mission['units'] as $u) {
            $units[] = ['qty' => self::nice($u['base'] * $factor)] + $u;
        }
        $rewards = [];
        foreach ($mission['rewards'] as $r) {
            if ($r['type'] === 'resource') {
                $qty = (int)ceil(self::nice($r['base'] * $factor * $rewardPct) * $fill);
            } else {
                $full = (int)max(1, round($r['base'] * $rareF * $rewardPct));
                $qty  = $fill >= 1 ? $full : (int)round($full * $fill);
            }
            if ($rewardPct <= 0) $qty = 0;
            $rewards[] = ['qty' => $qty] + $r;
        }
        $cargo = self::isFleetMission($mission) ? self::nice($mission['cargo'] * $factor) : 0;
        return ['units' => $units, 'rewards' => $rewards, 'cargo' => $cargo];
    }

    /** Auf zwei gültige Stellen runden (1234 → 1200), kleine Zahlen exakt aufrunden. */
    public static function nice(float $x): int
    {
        if ($x <= 0) return 0;
        if ($x < 100) return (int)ceil($x);
        $mag = 10 ** (floor(log10($x)) - 1);
        return (int)(round($x / $mag) * $mag);
    }

    /** Anteil (1–100) der Belohnung bei gegebenem Frachtraum (Original: Frachtraum × 100 ÷ benötigt, max. 100). */
    public static function cargoPct(int $have, int $need): int
    {
        if ($need <= 0) return 100;
        if ($have <= 0) return 0;
        return (int)max(1, min(100, floor($have * 100 / $need)));
    }

    // ─── Frachtraum ──────────────────────────────────────────────────────────

    /** Frachtraum je Schiff für eine Rasse (Techtree-Stat `cargo`, race_stats überschreiben). */
    public static function cargoPerShip(string $race, ?Database $portal = null): array
    {
        if (isset(self::$cargoCache[$race])) return self::$cargoCache[$race];
        $out = [];
        try {
            $portal ??= Database::portal();
            foreach ($portal->fetchAll(
                "SELECT `key`, stats, race_stats FROM techtree_items WHERE category = 'ships' AND active = 1"
            ) as $r) {
                $st = json_decode($r['stats'] ?? '{}', true) ?: [];
                $rs = json_decode($r['race_stats'] ?? '{}', true) ?: [];
                $c  = $rs[$race]['cargo'] ?? $st['cargo'] ?? 0;
                if ((int)$c > 0) $out[$r['key']] = (int)$c;
            }
        } catch (\Throwable) {
        }
        return self::$cargoCache[$race] = $out;
    }

    /** Frachtraum einer Schiffsliste [shipKey → Anzahl]. */
    public static function cargoOf(array $ships, array $cargoPerShip): int
    {
        $sum = 0;
        foreach ($ships as $k => $q) $sum += max(0, (int)$q) * (int)($cargoPerShip[$k] ?? 0);
        return $sum;
    }

    // ─── Spielerzustand ──────────────────────────────────────────────────────

    /** Agenten im Bestand (Agenten auf Mission sind dort bereits abgezogen). */
    public static function available(Database $db, int $pid): array
    {
        return [
            'agent' => (int)($db->fetchValue("SELECT quantity FROM intel_agents WHERE player_id = ?", [$pid]) ?? 0),
        ];
    }

    public static function haveOf(array $avail, array $unit): int
    {
        return (int)($avail[$unit['type']] ?? 0);
    }

    /**
     * Flotten I–III mit Status, Schiffen und Frachtraum:
     * [slot → ['status', 'ships', 'size', 'cargo', 'free' (zu Hause, nicht leer)]]
     */
    public static function fleetSlots(Database $db, int $pid, string $race, ?Database $portal = null): array
    {
        $per = self::cargoPerShip($race, $portal);
        $out = [];
        foreach (self::FLEET_SLOTS as $slot) {
            $out[$slot] = ['status' => 'home', 'ships' => [], 'size' => 0, 'cargo' => 0, 'free' => false, 'ticks' => null];
        }
        foreach ($db->fetchAll(
            "SELECT slot_number, status, ships_json, arrives_in_ticks FROM fleets WHERE player_id = ? AND slot_number BETWEEN 1 AND 3",
            [$pid]
        ) as $f) {
            $ships = array_filter(array_map('intval', json_decode((string)($f['ships_json'] ?? '{}'), true) ?: []), fn($q) => $q > 0);
            $out[(int)$f['slot_number']] = [
                'status' => $f['status'],
                'ships'  => $ships,
                'size'   => array_sum($ships),
                'cargo'  => self::cargoOf($ships, $per),
                'free'   => $f['status'] === 'home' && $ships,
                'ticks'  => $f['arrives_in_ticks'] !== null ? (int)$f['arrives_in_ticks'] : null,
            ];
        }
        return $out;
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

    /** Abklingzeiten: mission_key → KT, ab dem sie wieder startbar ist (nur wenn > aktueller KT). */
    public static function cooldowns(Database $db, int $pid, int $kt): array
    {
        self::ensureServerTable($db);
        $rows = $db->fetchAll(
            "SELECT mission_key, MAX(cooldown_until_kt) AS until_kt FROM player_missions
             WHERE player_id = ? AND status <> 'active' GROUP BY mission_key",
            [$pid]
        );
        $out = [];
        foreach ($rows as $r) {
            if ((int)$r['until_kt'] > $kt) $out[$r['mission_key']] = (int)$r['until_kt'];
        }
        return $out;
    }

    public static function history(Database $db, int $pid, int $limit = 10): array
    {
        self::ensureServerTable($db);
        return $db->fetchAll(
            "SELECT * FROM player_missions WHERE player_id = ? AND status <> 'active'
             ORDER BY finished_at DESC, id DESC LIMIT " . max(1, $limit),
            [$pid]
        );
    }

    // ─── Mission starten ─────────────────────────────────────────────────────

    /** @return array{ok:bool, error?:string, mission?:array, cargo_pct?:int} */
    public static function start(Database $db, Database $portal, array $player, string $key, array $cfg, int $slot = 0): array
    {
        $pid  = (int)$player['id'];
        $race = (string)($player['race'] ?? 'eternal');
        self::ensureServerTable($db);

        if ((int)($cfg['missions_enabled'] ?? 1) !== 1) return ['ok' => false, 'error' => 'Missionen sind auf diesem Server deaktiviert.'];
        if (!$db->fetchValue("SELECT COUNT(*) FROM buildings WHERE player_id = ? AND building_type = ? AND level >= 1", [$pid, self::BUILDING])) {
            return ['ok' => false, 'error' => 'Dafür brauchst du die Missionszentrale.'];
        }
        $catalog = self::catalog($portal);
        $m = $catalog[$key] ?? null;
        if (!$m || (!$m['units'] && !self::isFleetMission($m))) return ['ok' => false, 'error' => 'Unbekannte Mission.'];
        $fleetMission = self::isFleetMission($m);
        if ($fleetMission && !in_array($slot, self::FLEET_SLOTS, true)) {
            return ['ok' => false, 'error' => 'Bitte eine Flotte (I–III) für die Mission wählen.'];
        }

        $wt = self::roundWt($db);
        $kt = self::roundKt($db);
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
        $cd = self::cooldowns($db, $pid, $kt);
        if (isset($cd[$key])) {
            return ['ok' => false, 'error' => 'Abklingzeit: wieder verfügbar in ' . ($cd[$key] - $kt) . ' KT.'];
        }

        $factor = self::factor($wt, $cfg);

        // Geheimdienst-Sabotage „Missionssystem“: neue Missionen dauern länger (Original +10 %)
        $duration = max(1, (int)$m['duration_kt']);
        if (Intel::isSabotaged($db, $pid, 'missions', $wt)) {
            $duration = (int)ceil($duration * (1 + Intel::sabotageParams('missions', $cfg)['effect'] / 100));
        }

        $db->beginTransaction();
        try {
            // Verfügbarkeit erst in der Transaktion prüfen (Doppelklick)
            $cargoPct  = 100;
            $slotShips = [];
            if ($fleetMission) {
                $f = $db->fetchOne(
                    "SELECT id, status, ships_json FROM fleets WHERE player_id = ? AND slot_number = ? FOR UPDATE", [$pid, $slot]
                );
                $slotShips = array_filter(array_map('intval', json_decode((string)($f['ships_json'] ?? '{}'), true) ?: []), fn($q) => $q > 0);
                if (!$f || $f['status'] !== 'home') {
                    $db->rollback();
                    return ['ok' => false, 'error' => 'Diese Flotte ist nicht zu Hause.'];
                }
                $need = self::scaled($m, $factor, $cfg)['cargo'];
                $have = self::cargoOf($slotShips, self::cargoPerShip($race, $portal));
                if ($have <= 0) {
                    $db->rollback();
                    return ['ok' => false, 'error' => 'Diese Flotte hat keinen Frachtraum – dafür braucht es Frachtschiffe.'];
                }
                $cargoPct = self::cargoPct($have, $need);
            }
            $s = self::scaled($m, $factor, $cfg, $cargoPct);

            $avail = self::available($db, $pid);
            foreach ($s['units'] as $u) {
                if (self::haveOf($avail, $u) < $u['qty']) {
                    $db->rollback();
                    return ['ok' => false, 'error' => 'Nicht genug Agenten für diese Mission.'];
                }
            }
            foreach ($s['units'] as $u) {
                if ($u['type'] === 'agent' && (int)$u['qty'] > 0) {
                    $db->execute("UPDATE intel_agents SET quantity = quantity - ? WHERE player_id = ?", [(int)$u['qty'], $pid]);
                }
            }
            if ($fleetMission) {
                // Ganzer Slot geht auf Mission; die Schiffe bleiben in fleets/ships (Punkte zählen weiter)
                $db->execute(
                    "UPDATE fleets SET status = 'mission', mission = NULL, target_player_id = NULL,
                            arrives_in_ticks = ?, ticks_total = ? WHERE player_id = ? AND slot_number = ?",
                    [$duration, $duration, $pid, $slot]
                );
            }
            $db->insert('player_missions', [
                'player_id'       => $pid,
                'mission_key'     => $key,
                'mission_name'    => mb_substr($m['name'], 0, 96),
                'status'          => 'active',
                'fleet_slot'      => $fleetMission ? $slot : null,
                'cargo_pct'       => $cargoPct,
                'units_json'      => json_encode($s['units']),
                'rewards_json'    => json_encode($s['rewards']),
                'factor'          => $factor,
                'success_pct'     => (int)$m['success_pct'],
                'loss_pct'        => (int)$m['loss_pct'],
                'fail_loss_pct'   => (int)$m['fail_loss_pct'],
                'cooldown_kt'     => (int)$m['cooldown_kt'],
                'ticks_total'     => $duration,
                'ticks_remaining' => $duration,
                'started_wt'      => $wt,
                'started_kt'      => $kt,
                'started_at'      => date('Y-m-d H:i:s'),
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
        return ['ok' => true, 'mission' => $m, 'cargo_pct' => $cargoPct, 'duration' => $duration];
    }

    // ─── KT: Missionen abschließen ───────────────────────────────────────────

    /**
     * Läuft im KT: Restdauer runterzählen, fertige Missionen auswerten.
     * $rand liefert eine Zahl in [0,1) (für Tests austauschbar).
     * @return int Anzahl abgeschlossener Missionen
     */
    public static function process(Database $db, array $cfg, ?callable $rand = null): int
    {
        self::ensureServerTable($db);
        $rand ??= fn() => mt_rand() / (mt_getrandmax() + 1);

        $db->execute("UPDATE player_missions SET ticks_remaining = ticks_remaining - 1 WHERE status = 'active' AND ticks_remaining > 0");
        // Restzeit in der Flotte spiegeln (Militär, Allianzflotten)
        foreach ($db->fetchAll("SELECT player_id, fleet_slot, ticks_remaining FROM player_missions WHERE status = 'active' AND fleet_slot IS NOT NULL") as $r) {
            $db->execute(
                "UPDATE fleets SET arrives_in_ticks = ? WHERE player_id = ? AND slot_number = ? AND status = 'mission'",
                [(int)$r['ticks_remaining'], (int)$r['player_id'], (int)$r['fleet_slot']]
            );
        }

        $done = $db->fetchAll("SELECT * FROM player_missions WHERE status = 'active' AND ticks_remaining <= 0 ORDER BY id");
        $wt = self::roundWt($db);
        $kt = self::roundKt($db);
        $collectorMax = (int)($cfg['collector_max'] ?? 0);
        foreach ($done as $pm) {
            $pid     = (int)$pm['player_id'];
            $slot    = $pm['fleet_slot'] !== null ? (int)$pm['fleet_slot'] : null;
            $units   = json_decode($pm['units_json'] ?? '[]', true) ?: [];
            $rewards = json_decode($pm['rewards_json'] ?? '[]', true) ?: [];
            $success = $rand() * 100 < (int)$pm['success_pct'];
            $lossPct = (int)($success ? $pm['loss_pct'] : $pm['fail_loss_pct']);
            $loss    = fn(int $q): int => $lossPct > 0 ? min($q, max(0, (int)floor($q * $lossPct / 100 * (0.5 + $rand())))) : 0;

            $db->beginTransaction();
            try {
                // Agenten (und Schiffe alter Missionen aus der Heimatflotte) kehren zurück
                $returned = [];
                $lost     = [];
                foreach ($units as $u) {
                    $q = (int)($u['qty'] ?? 0);
                    $l = $loss($q);
                    $returned[] = ['qty' => $q - $l] + $u;
                    $lost[]     = ['qty' => $l] + $u;
                }
                self::giveUnits($db, $pid, $returned);

                // Flottenslot freigeben, Verluste aus Slot + Gesamtbestand abziehen
                if ($slot !== null) {
                    $f = $db->fetchOne("SELECT ships_json FROM fleets WHERE player_id = ? AND slot_number = ?", [$pid, $slot]);
                    $ships = array_map('intval', json_decode((string)($f['ships_json'] ?? '{}'), true) ?: []);
                    foreach ($ships as $k => $q) {
                        $l = $loss($q);
                        if ($l <= 0) continue;
                        $ships[$k] = $q - $l;
                        $lost[] = ['type' => 'ship', 'key' => $k, 'qty' => $l];
                        $db->execute(
                            "UPDATE ships SET quantity = CASE WHEN quantity > ? THEN quantity - ? ELSE 0 END WHERE player_id = ? AND ship_type = ?",
                            [$l, $l, $pid, $k]
                        );
                    }
                    $ships = array_filter($ships, fn($q) => $q > 0);
                    $db->execute(
                        "UPDATE fleets SET status = 'home', mission = NULL, target_player_id = NULL, arrives_in_ticks = NULL,
                                ticks_total = NULL, ships_json = ? WHERE player_id = ? AND slot_number = ?",
                        [json_encode($ships ?: new \stdClass()), $pid, $slot]
                    );
                }

                $granted = $success ? self::grantRewards($db, $pid, $rewards, $collectorMax) : [];
                $db->execute(
                    "UPDATE player_missions SET status = ?, result_json = ?, finished_wt = ?, finished_kt = ?, cooldown_until_kt = ?, finished_at = ?
                     WHERE id = ?",
                    [
                        $success ? 'success' : 'failed',
                        json_encode(['returned' => $returned, 'lost' => $lost, 'granted' => $granted]),
                        $wt, $kt, $kt + (int)$pm['cooldown_kt'], date('Y-m-d H:i:s'), (int)$pm['id'],
                    ]
                );
                self::message($db, $pid, $pm, $success, $lost, $granted);
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollback();
                echo "[KT]  Mission #{$pm['id']} fehlgeschlagen: {$e->getMessage()}\n";
            }
        }

        // Verwaiste Missionsflotten (z.B. Mission gelöscht) wieder freigeben
        try {
            $db->execute(
                "UPDATE fleets f SET f.status = 'home', f.arrives_in_ticks = NULL, f.ticks_total = NULL
                 WHERE f.status = 'mission' AND NOT EXISTS (
                     SELECT 1 FROM player_missions pm WHERE pm.player_id = f.player_id
                       AND pm.fleet_slot = f.slot_number AND pm.status = 'active')"
            );
        } catch (\Throwable) {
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
                // nur Altmissionen (vor dem Umbau aus der Heimatflotte entnommen)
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

    public static function slotName(int $slot): string
    {
        return 'Flotte ' . (['', 'I', 'II', 'III'][$slot] ?? (string)$slot);
    }

    private static function message(Database $db, int $pid, array $pm, bool $success, array $lost, array $granted): void
    {
        $race = (string)($db->fetchValue("SELECT race FROM players WHERE id = ?", [$pid]) ?? 'eternal');
        $shipName = self::shipNamer($race);
        $name = $pm['mission_name'];
        $body = $success
            ? "Die Mission „{$name}“ war erfolgreich.\n\nBelohnung: " . self::listText($granted, $shipName)
            : "Die Mission „{$name}“ ist gescheitert – es gibt keine Belohnung.";
        if ($success && (int)($pm['cargo_pct'] ?? 100) < 100) {
            $body .= "\n(Frachtraum reichte für {$pm['cargo_pct']} % der Ladung.)";
        }
        if (array_filter($granted, fn($g) => !empty($g['capped']))) {
            $body .= "\n(Kollektor-Obergrenze erreicht – keine weiteren Kollektoren.)";
        }
        if ($pm['fleet_slot'] !== null) {
            $body .= "\n\n" . self::slotName((int)$pm['fleet_slot']) . ' ist wieder zu Hause.';
        }
        if (array_filter($lost, fn($l) => (int)($l['qty'] ?? 0) > 0)) {
            $body .= "\nVerloren: " . self::listText($lost, $shipName);
        }
        $body .= "\n\nAbklingzeit: {$pm['cooldown_kt']} KT.";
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

    /**
     * Schiffe laufender ALTmissionen (vor dem Umbau aus der Heimatflotte entnommen):
     * [player_id][ship_type] = qty. Flottenmissionen bleiben in fleets/ships und zählen ohnehin.
     */
    public static function shipsOnMission(Database $db): array
    {
        $out = [];
        try {
            foreach ($db->fetchAll("SELECT player_id, units_json FROM player_missions WHERE status = 'active' AND fleet_slot IS NULL") as $r) {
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
