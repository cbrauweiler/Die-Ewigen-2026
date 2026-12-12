<?php

namespace DieEwigen\Models;

use DieEwigen\Core\Database;

/**
 * Techtree – lädt Definitionen aus der Portal-DB
 * Kein Level-System: jedes Item wird einmalig gebaut (vorhanden / nicht vorhanden)
 * Rassenspezifische Namen, Kosten und Bauzeiten
 */
class Techtree
{
    private array  $items = [];
    private array  $cats  = [];
    private string $race;

    /** Punkte aus Baukosten: (M·1 + D·2 + I·3 + E·4) / 10. Tronic zählt nicht. */
    public static function calcScore(array $cost): int
    {
        return (int)floor(
            ((int)($cost['multiplex'] ?? 0) * 1
           + (int)($cost['dyharra']   ?? 0) * 2
           + (int)($cost['iradium']   ?? 0) * 3
           + (int)($cost['eternium']  ?? 0) * 4) / 10
        );
    }

    public function __construct(string $race)
    {
        $this->race = $race;
        $this->load();
    }

    // ─── Laden ───────────────────────────────────────────────────────────────

    private function load(): void
    {
        $db   = Database::portal();
        // Kategorien laden
        $catRows = $db->fetchAll("SELECT * FROM techtree_categories WHERE active = 1 ORDER BY type, sort_order");
        foreach ($catRows as $c) {
            $this->cats[$c['type']][$c['key']] = ['label' => $c['label'], 'color' => $c['color'], 'sort' => $c['sort_order']];
        }
        $rows = $db->fetchAll(
            "SELECT * FROM techtree_items WHERE active = 1 ORDER BY category, sort_order, id"
        );
        // Schiffs-/Turmwerte aus der Vorlage des aktuellen Servers (Admin → Schiffe & Verteidigung)
        $rows = \DieEwigen\Core\UnitTemplates::overlay($rows);

        // Felder die per race_stats[race] überschreibbar sind.
        // Stats die nicht in dieser Liste stehen (z.B. targets, emp_targets) bleiben
        // immer aus dem Basis-stats — sie sind nicht rassenspezifisch sinnvoll.
        $raceOverridable = ['hp','attack','emp','speed','capacity','capacity_needed','support_carries','support_needs','cargo'];

        foreach ($rows as $row) {
            $raceNames = json_decode($row['race_names'] ?? '{}', true) ?? [];
            $raceCosts = json_decode($row['race_costs'] ?? '{}', true) ?? [];
            $raceTicks = json_decode($row['race_ticks'] ?? '{}', true) ?? [];
            $baseCost  = json_decode($row['base_cost']  ?? '{}', true) ?? [];
            $raceStats = json_decode($row['race_stats'] ?? '{}', true) ?? [];

            // Rassenspezifische Kosten überschreiben base_cost. base_cost dient als
            // gemeinsamer Default (z.B. Tronic für alle Rassen gleich) — race_costs[race]
            // setzt die rassenspezifischen Werte. Beide werden gemerged, sodass Felder
            // die nur in base_cost stehen (typisch: tronic) erhalten bleiben.
            $myCosts = $baseCost;
            if (!empty($raceCosts[$this->race]) && is_array($raceCosts[$this->race])) {
                $myCosts = array_merge($myCosts, $raceCosts[$this->race]);
            }
            $myTicks = isset($raceTicks[$this->race]) && $raceTicks[$this->race] > 0
                       ? (int)$raceTicks[$this->race]
                       : (int)$row['build_ticks'];
            $myName  = !empty($raceNames[$this->race])
                       ? $raceNames[$this->race]
                       : $row['general_name'];

            // Stats race-aware mergen: Basis-stats + race_stats[race] für die
            // überschreibbaren Felder. So sehen UI-Consumer (Military, Production,
            // Defense) automatisch die Werte ihrer eigenen Rasse.
            $stats = $row['stats'] ? json_decode($row['stats'], true) : null;
            if (is_array($stats) && !empty($raceStats[$this->race]) && is_array($raceStats[$this->race])) {
                $rs = $raceStats[$this->race];
                foreach ($raceOverridable as $f) {
                    if (isset($rs[$f])) $stats[$f] = $rs[$f];
                }
            }

            $this->items[$row['category']][$row['key']] = [
                'id'           => $row['id'],
                'category'     => $row['sub_category'],
                'key'          => $row['key'],
                'general_name' => $row['general_name'],
                'name'         => $myName,           // Rassen-Name
                'race_names'   => $raceNames,
                'race_costs'   => $raceCosts,
                'race_ticks'   => $raceTicks,
                'race_stats'   => $raceStats,
                'base_cost'    => $baseCost,
                'cost'         => $myCosts,          // Kosten dieser Rasse
                'build_ticks'  => $myTicks,          // Bauzeit dieser Rasse
                'effect'       => json_decode($row['effects']  ?? '{}', true) ?? [],
                'requires'     => json_decode($row['requires'] ?? '[]', true) ?? [],
                'description'  => $row['description'] ?? '',
                'score'        => self::calcScore($myCosts),  // aus Kosten dieser Rasse
                'stats'        => $stats,             // Race-merged stats
            ];
        }
    }

    // ─── Zugriff ─────────────────────────────────────────────────────────────

    /**
     * Schiffe mit Tarnvorrichtung für diese Rasse (race_stats[rasse].cloak, Techtree-Editor).
     * Original: Z-Zerstörer. Getarnte Schiffe eines Angreifers sieht das Ziel nicht
     * (Sektorstatus, Entdeckungs- und Allianzmeldung) – im Kampf zählen sie normal.
     */
    public function cloakedShips(): array
    {
        $out = [];
        foreach ($this->items['ships'] ?? [] as $key => $it) {
            if (!empty($it['race_stats'][$this->race]['cloak'])) $out[] = $key;
        }
        return $out;
    }

    /** Sichtbarer Teil einer angreifenden Flotte [shipKey → Anzahl] (ohne getarnte Schiffe). */
    public function visibleAttackShips(array $ships): array
    {
        foreach ($this->cloakedShips() as $k) unset($ships[$k]);
        return $ships;
    }

    /** @var array<string, string[]> getarnte Schiffe je Rasse (pro Request gecacht) */
    private static array $cloakCache = [];

    /**
     * Sichtbare Schiffe einer Flotte aus Sicht des Ziels: bei Angriffen ohne getarnte
     * Schiffe der Rasse des Besitzers, bei Verteidigung alles (wie im Original).
     * $ships als Array oder ships_json.
     */
    public static function visibleShips(string $race, array|string|null $ships, bool $isAttack = true): array
    {
        $ships = is_array($ships) ? $ships : (json_decode((string)($ships ?? '{}'), true) ?: []);
        $ships = array_map('intval', $ships);
        if (!$isAttack || $race === '') return $ships;
        $ck = $race . '@' . (int)\DieEwigen\Core\UnitTemplates::currentServer();
        try {
            self::$cloakCache[$ck] ??= (new self($race))->cloakedShips();
        } catch (\Throwable) {
            self::$cloakCache[$ck] = [];
        }
        foreach (self::$cloakCache[$ck] as $k) unset($ships[$k]);
        return $ships;
    }

    public function get(string $category, string $key): ?array
    {
        return $this->items[$category][$key] ?? null;
    }

    /** Kategorien für Gebäude oder Forschung (aus DB) */
    public function categories(string $type): array
    {
        return $this->cats[$type] ?? [];
    }

    public function all(string $category): array
    {
        return $this->items[$category] ?? [];
    }

    /**
     * Alle aktiven Einträge einer Kategorie nach Unterkategorie gruppiert, für die
     * Gebäude-/Forschungsseite: [subKey => ['label', 'color', 'items' => [key => def]]].
     * Reihenfolge und Namen aus techtree_categories; Einträge, deren Unterkategorie dort
     * fehlt oder deaktiviert ist, kommen in eigene Gruppen dahinter – so ist jedes aktive
     * Gebäude sichtbar und baubar, und die Übersicht (zählt alle aktiven) stimmt.
     */
    public function grouped(string $category, array $fallback = []): array
    {
        $groups = [];
        foreach ($this->cats[$category] ?? [] as $k => $c) {
            $groups[$k] = ['label' => $c['label'], 'color' => $fallback[$k]['color'] ?? ($c['color'] ?: 'var(--text-dim)'), 'items' => []];
        }
        foreach ($this->items[$category] ?? [] as $key => $def) {
            $k = (string)($def['category'] ?? '') ?: 'general';
            $groups[$k] ??= [
                'label' => $fallback[$k]['label'] ?? ucfirst($k),
                'color' => $fallback[$k]['color'] ?? 'var(--text-dim)',
                'items' => [],
            ];
            $groups[$k]['items'][$key] = $def;
        }
        return array_filter($groups, fn($g) => $g['items']);
    }

    /** Rassen-Name für diesen Eintrag */
    public function name(string $category, string $key): string
    {
        return $this->items[$category][$key]['name'] ?? $key;
    }

    // ─── Kosten ──────────────────────────────────────────────────────────────

    /** Kosten für diese Rasse (kein Level-Faktor – einmaliger Bau) */
    public function cost(string $category, string $key, int $currentLevel = 0, array $serverCfg = []): array
    {
        if ($category === 'buildings' && $key === 'collector') {
            return \DieEwigen\Core\CollectorCost::single($currentLevel, $serverCfg);
        }
        return $this->items[$category][$key]['cost'] ?? [];
    }

    // ─── Bauzeit ─────────────────────────────────────────────────────────────

    public function buildTicks(string $category, string $key, array $serverCfg = [], array $playerBuildings = [], array $playerResearch = []): int
    {
        $base  = $this->items[$category][$key]['build_ticks'] ?? 1;
        $speed = (float)($serverCfg['speed_factor'] ?? 1.0);
        return max(1, (int)ceil($base / $speed));
    }

    // ─── Voraussetzungen ─────────────────────────────────────────────────────

    public function requirementsMet(string $category, string $key, array $buildings, array $research): bool
    {
        $def = $this->items[$category][$key] ?? null;
        if (!$def) return false;
        foreach ($def['requires'] as $req) {
            $have = match($req['type']) {
                'building' => isset($buildings[$req['key']]) ? 1 : 0,
                'research' => isset($research[$req['key']]) ? 1 : 0,
                default    => 0,
            };
            if ($have < 1) return false;
        }
        return true;
    }

    public function missingRequirements(string $category, string $key, array $buildings, array $research): array
    {
        $def     = $this->items[$category][$key] ?? null;
        $missing = [];
        if (!$def) return $missing;
        foreach ($def['requires'] as $req) {
            $have = match($req['type']) {
                'building' => isset($buildings[$req['key']]) ? 1 : 0,
                'research' => isset($research[$req['key']]) ? 1 : 0,
                default    => 0,
            };
            if ($have < 1) {
                // Rassen-Namen der Voraussetzung nachschlagen
                $reqCat  = $req['type'] === 'building' ? 'buildings' : 'research';
                $reqName = $this->items[$reqCat][$req['key']]['name'] ?? $req['key'];
                $missing[] = [
                    'type' => $req['type'],
                    'key'  => $req['key'],
                    'name' => $reqName,   // ← Rassen-Name, nicht Key
                    'have' => $have,
                ];
            }
        }
        return $missing;
    }

    // ─── Ist gebaut? ─────────────────────────────────────────────────────────

    /** Im No-Level-System: vorhanden wenn in buildings/research-Array als key existiert */
    public function isBuilt(string $category, string $key, array $buildings, array $research): bool
    {
        return match($category) {
            'buildings' => isset($buildings[$key]),
            'research'  => isset($research[$key]),
            default     => false,
        };
    }

    // ─── Effekte ─────────────────────────────────────────────────────────────

    public function playerEffects(array $buildings, array $research): array
    {
        $effects = array_fill_keys([
            'energy_bonus','build_bonus','research_speed','storage_bonus',
            'defense_bonus','attack_bonus','armor_bonus','drive_bonus',
            'espionage_bonus','hangar_bonus','energy_ratio','intel_bonus',
        ], 0);

        foreach (['buildings' => $buildings, 'research' => $research] as $cat => $built) {
            foreach (array_keys($built) as $key) {
                $def = $this->items[$cat][$key] ?? null;
                if (!$def) continue;
                foreach ($def['effect'] as $eff => $val) {
                    if (array_key_exists($eff, $effects)) $effects[$eff] += $val;
                }
            }
        }
        return $effects;
    }
}
