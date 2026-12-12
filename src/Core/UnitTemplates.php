<?php

namespace DieEwigen\Core;

/**
 * Vorlagen für Schiffs- und Verteidigungswerte (Admin → Einstellungen → Schiffe & Verteidigung).
 *
 * `techtree_items` hält für Schiffe/Türme nur noch die Grunddaten (Key, Namen, Beschreibung,
 * Voraussetzungen, Reihenfolge, aktiv). Die Werte – Kosten, Bauzeit, Kampfwerte, Ziellisten,
 * Hangar, Fracht, Tarnung – stehen je Vorlage in `unit_templates.data`:
 *   {"units": {key: {build_ticks, race_ticks, base_cost, race_costs, stats, race_stats}},
 *    "races": {rasse: {loss_reduction: %}}}
 * Jeder Server wählt eine Vorlage (server_config `unit_template` = id, leer = Standard).
 *
 * EINZIGE Stelle, an der Werte eines Servers entstehen: Wer Schiffs-/Turmwerte aus
 * `techtree_items` liest, schickt die Zeilen durch `overlay()`, Kampfaufrufe ihre Config durch
 * `combatConfig()`. Den Server setzt `useServer()` (GameController::init, kt/wt/npc je Server,
 * cron.php vor der NPC-KI). Fehler hier brechen nie einen Tick ab – dann gelten die
 * Werte aus techtree_items (= Standard).
 *
 * Vordefinierte Vorlagen (`builtin`) sind schreibgeschützt; eigene Vorlagen entstehen als Kopie.
 */
final class UnitTemplates
{
    public const CATEGORIES = ['ships', 'defenses'];
    public const FIELDS     = ['build_ticks', 'race_ticks', 'base_cost', 'race_costs', 'stats', 'race_stats'];
    public const RACES      = ['eternal' => 'Ewiger', 'ishtar' => 'Ishtar', 'ktharr' => "K'Tharr", 'ztahara' => "Z'tah-ara"];

    /** Rasseneigenschaften je Vorlage: key => [Bezeichnung, Hinweis, max] */
    public const RACE_TRAITS = [
        'loss_reduction' => ['Verluste minimieren (%)',
            'Anteil der zerstörten Schiffe, der gerettet wird. Senkt die Stückverluste und zählt bei der Siegerermittlung (gerettete HP gelten als nicht verloren). Türme ausgenommen.', 90],
    ];

    /** Vordefinierte Vorlagen */
    public const BUILTINS = [
        'standard' => ['Standard',
            'Entspricht dem Kampfscript, das aus DE 2.0 (GitHub) bekannt ist.'],
        'balance'  => ['Optimiert (Empfehlung)',
            "Von Claude per Balance-Simulation ausgetüftelt: Standard mit zwei Änderungen – Ishtar retten 25 % ihrer zerstörten Schiffe (Verluste minimieren), Z'tah-ara-Schiffe haben 8 % weniger HP. Ergebnis gleich teurer Flotten gegen die anderen Rassen: Siegquote Ewige 51 %, Ishtar 47 %, K'Tharr 53 %, Z'tah-ara 49 %, Tausch je ×0,98–1,02 (vorher 53 / 27 / 56 / 65 %)."],
    ];

    public const DDL = "CREATE TABLE IF NOT EXISTS `unit_templates` (
                `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `builtin`     VARCHAR(32) NULL DEFAULT NULL,
                `name`        VARCHAR(100) NOT NULL,
                `description` TEXT NULL,
                `data`        LONGTEXT NOT NULL,
                `created_by`  INT UNSIGNED NULL DEFAULT NULL,
                `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_builtin` (`builtin`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    private static ?int  $serverId = null;
    private static array $forServer = [];   // serverId => ?array (Vorlage)
    private static array $byId      = [];   // id => ?array
    private static bool  $ensured   = false;

    // ─── Server-Kontext ─────────────────────────────────────────────────────

    public static function useServer(?int $serverId): void
    {
        self::$serverId = $serverId ?: null;
    }

    public static function currentServer(): ?int
    {
        return self::$serverId;
    }

    /** Vorlage eines Servers (gecacht), null = keine Überlagerung */
    public static function forServer(?int $serverId = null): ?array
    {
        $serverId ??= self::$serverId;
        if (!$serverId) return null;
        if (array_key_exists($serverId, self::$forServer)) return self::$forServer[$serverId];
        try {
            $db = Database::portal();
            self::ensure($db);
            self::$forServer[$serverId] = self::get($db, self::idForServer($db, $serverId));
        } catch (\Throwable) {
            self::$forServer[$serverId] = null;
        }
        return self::$forServer[$serverId];
    }

    /** Vorlagen-ID eines Servers (server_config `unit_template`, sonst Standard) */
    public static function idForServer(Database $db, int $serverId): int
    {
        $id = (int)$db->fetchValue(
            "SELECT config_value FROM server_config WHERE server_id = ? AND config_key = 'unit_template'", [$serverId]);
        if ($id && $db->fetchValue("SELECT id FROM unit_templates WHERE id = ?", [$id])) return $id;
        return (int)$db->fetchValue("SELECT id FROM unit_templates WHERE builtin = 'standard'");
    }

    // ─── Anwenden ───────────────────────────────────────────────────────────

    /**
     * Überlagert techtree_items-Zeilen (Schiffe/Türme) mit den Werten der Server-Vorlage.
     * Felder werden nur ersetzt, wenn die Zeile sie enthält (JSON-Strings wie in der DB).
     * Zeilen ohne `category` (Abfragen mit Kategorie im WHERE) werden über den Key zugeordnet.
     */
    public static function overlay(array $rows, ?int $serverId = null): array
    {
        $tpl = self::forServer($serverId);
        return $tpl ? self::apply($rows, $tpl) : $rows;
    }

    public static function apply(array $rows, array $tpl): array
    {
        $units = $tpl['data']['units'] ?? [];
        if (!$units) return $rows;
        foreach ($rows as &$row) {
            $key = (string)($row['key'] ?? '');
            if (!isset($units[$key])) continue;
            if (isset($row['category']) && !in_array($row['category'], self::CATEGORIES, true)) continue;
            foreach (self::FIELDS as $f) {
                if (!array_key_exists($f, $row)) continue;
                $v = $units[$key][$f] ?? null;
                $row[$f] = $f === 'build_ticks' ? (int)($v ?? $row[$f]) : ($v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE));
            }
        }
        unset($row);
        return $rows;
    }

    /** Ergänzt die Kampf-Config um die Rasseneigenschaften der Vorlage */
    public static function combatConfig(array $cfg, ?int $serverId = null, ?array $tpl = null): array
    {
        $tpl ??= self::forServer($serverId);
        $red = [];
        foreach ($tpl['data']['races'] ?? [] as $race => $traits) {
            $v = (float)($traits['loss_reduction'] ?? 0);
            if ($v > 0) $red[$race] = $v;
        }
        $cfg['race_loss_reduction'] = $red;
        return $cfg;
    }

    // ─── Verwaltung ─────────────────────────────────────────────────────────

    public static function ensure(Database $db): void
    {
        if (self::$ensured) return;
        self::$ensured = true;
        // Erst lesen, nur bei fehlender Tabelle DDL (CREATE … committet sonst laufende Transaktionen)
        try {
            $rows = $db->fetchAll("SELECT builtin, name, description FROM unit_templates WHERE builtin IS NOT NULL");
        } catch (\Throwable) {
            $db->execute(self::DDL);
            $rows = [];
        }
        $have = array_column($rows, 'builtin');
        // Name/Beschreibung vordefinierter Vorlagen folgen dem Code
        foreach ($rows as $r) {
            [$name, $desc] = self::BUILTINS[$r['builtin']] ?? [null, null];
            if ($name !== null && ($r['name'] !== $name || $r['description'] !== $desc)) {
                $db->execute("UPDATE unit_templates SET name = ?, description = ? WHERE builtin = ?", [$name, $desc, $r['builtin']]);
            }
        }
        if (count($have) === count(self::BUILTINS)) return;
        // Standard = Werte des bisherigen Techtrees; Ausgewogen = Standard + Empfehlung
        $standard = in_array('standard', $have, true)
            ? (self::get($db, (int)$db->fetchValue("SELECT id FROM unit_templates WHERE builtin = 'standard'"))['data'] ?? self::snapshot($db))
            : self::snapshot($db);
        $data = ['standard' => $standard, 'balance' => self::balanceFrom($standard)];
        foreach (self::BUILTINS as $key => [$name, $desc]) {
            if (in_array($key, $have, true)) continue;
            $db->execute(
                "INSERT IGNORE INTO unit_templates (builtin, name, description, data) VALUES (?, ?, ?, ?)",
                [$key, $name, $desc, json_encode($data[$key], JSON_UNESCAPED_UNICODE)]
            );
        }
    }

    /** Werte aller Schiffe/Türme aus techtree_items */
    public static function snapshot(Database $db): array
    {
        $units = [];
        foreach ($db->fetchAll("SELECT * FROM techtree_items WHERE category IN ('ships','defenses') ORDER BY category, sort_order, id") as $r) {
            $units[$r['key']] = self::rowValues($r);
        }
        return ['units' => $units, 'races' => []];
    }

    public static function rowValues(array $r): array
    {
        $j = fn($v) => $v === null || $v === '' ? null : json_decode((string)$v, true);
        return [
            'build_ticks' => (int)($r['build_ticks'] ?? 1),
            'race_ticks'  => $j($r['race_ticks'] ?? null),
            'base_cost'   => $j($r['base_cost'] ?? null) ?? [],
            'race_costs'  => $j($r['race_costs'] ?? null),
            'stats'       => $j($r['stats'] ?? null) ?? [],
            'race_stats'  => $j($r['race_stats'] ?? null) ?? [],
        ];
    }

    /** Empfohlene Anpassungen (Balance-Simulation 12.12.2026) */
    public static function balanceFrom(array $data): array
    {
        $data['races']['ishtar']['loss_reduction'] = 25;
        foreach ($data['units'] as $key => &$u) {
            $hp = (float)($u['race_stats']['ztahara']['hp'] ?? $u['stats']['hp'] ?? 0);
            if ($hp <= 0 || self::categoryOf($key) !== 'ships') continue;
            $u['race_stats']['ztahara']['hp'] = self::num($hp * 0.92);
        }
        unset($u);
        return $data;
    }

    private static function categoryOf(string $key): string
    {
        return in_array($key, CombatEngine::TOWER_CLASSES, true) ? 'defenses' : 'ships';
    }

    public static function num(float $v): int|float
    {
        $v = round($v, 4);
        return floor($v) == $v ? (int)$v : $v;
    }

    /** Alle Vorlagen mit Servern, die sie nutzen */
    public static function all(Database $db): array
    {
        self::ensure($db);
        $rows = $db->fetchAll("SELECT id, builtin, name, description, created_at, updated_at FROM unit_templates
                               ORDER BY builtin IS NULL, FIELD(builtin, 'standard', 'balance'), name");
        $std  = (int)$db->fetchValue("SELECT id FROM unit_templates WHERE builtin = 'standard'");
        $use  = [];
        foreach ($db->fetchAll("SELECT id, name FROM servers ORDER BY id") as $s) {
            $use[self::idForServer($db, (int)$s['id']) ?: $std][] = $s['name'];
        }
        foreach ($rows as &$r) $r['servers'] = $use[(int)$r['id']] ?? [];
        unset($r);
        return $rows;
    }

    public static function get(Database $db, int $id): ?array
    {
        if (!$id) return null;
        if (array_key_exists($id, self::$byId)) return self::$byId[$id];
        $r = $db->fetchOne("SELECT * FROM unit_templates WHERE id = ?", [$id]);
        if ($r) {
            $r['data'] = json_decode((string)$r['data'], true) ?: ['units' => [], 'races' => []];
            $r['data']['units'] ??= [];
            $r['data']['races'] ??= [];
        }
        return self::$byId[$id] = $r ?: null;
    }

    public static function create(Database $db, string $name, string $description, array $data, ?int $by): int
    {
        self::ensure($db);
        return $db->insert('unit_templates', [
            'name' => $name, 'description' => $description,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'created_by' => $by,
        ]);
    }

    /** Speichert Daten einer EIGENEN Vorlage (vordefinierte bleiben unverändert) */
    public static function saveData(Database $db, int $id, array $data): bool
    {
        $ok = $db->execute("UPDATE unit_templates SET data = ? WHERE id = ? AND builtin IS NULL",
            [json_encode($data, JSON_UNESCAPED_UNICODE), $id]) > 0;
        unset(self::$byId[$id]);
        self::$forServer = [];
        return $ok;
    }

    /** Werte einer Einheit in der Vorlage, fehlt sie dort: aus techtree_items */
    public static function unitValues(Database $db, array $tpl, array $item): array
    {
        return $tpl['data']['units'][$item['key']] ?? self::rowValues($item);
    }
}
