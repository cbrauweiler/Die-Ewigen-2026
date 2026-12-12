<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;
use DieEwigen\Core\Database;

class AdminTechtreeController
{
    private Auth     $auth;
    private Database $db;

    public function __construct()
    {
        $this->auth = new Auth();
        $this->db   = Database::portal();
        $this->ensureArtifactCategoryAvailable();
    }

    // Idempotente Auto-Migration: erweitert die ENUMs um 'sector_artifacts' und seedet
    // die zugehörige Kategorie. Wird bei jeder Controller-Instanziierung aufgerufen.
    // ALTER auf existierende Werte ist no-op, daher kein Performance-Problem.
    private function ensureArtifactCategoryAvailable(): void
    {
        try {
            $this->db->execute(
                "ALTER TABLE techtree_items MODIFY COLUMN `category`
                 ENUM('buildings','research','ships','defenses','intel','sector_buildings','sector_artifacts') NOT NULL"
            );
            $this->db->execute(
                "ALTER TABLE techtree_categories MODIFY COLUMN `type`
                 ENUM('buildings','research','ships','defenses','intel','sector_buildings','sector_artifacts') NOT NULL"
            );
            $this->db->execute(
                "INSERT IGNORE INTO techtree_categories (`type`,`key`,`label`,`color`,`sort_order`,`active`)
                 VALUES ('sector_artifacts','general','Allgemein','var(--gold)',1,1)"
            );
        } catch (\Throwable) {
            // ignorieren — der Save-Versuch wird sonst sowieso einen sprechenden Fehler werfen
        }
    }

    // ── Liste ─────────────────────────────────────────────────────────────────
    public function index(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $filter   = $_GET['category'] ?? 'buildings';
        // Schiffe & Verteidigung haben einen eigenen Bereich (Werte-Vorlagen je Server)
        if (in_array($filter, ['ships', 'defenses'], true)) { header('Location: ' . url('/admin/units')); exit; }
        $items    = $this->db->fetchAll(
            "SELECT * FROM techtree_items WHERE category = ? ORDER BY sort_order, id",
            [$filter]
        );
        $allKeys  = $this->db->fetchAll("SELECT id, category, `key`, general_name FROM techtree_items ORDER BY category, sort_order");
        $error    = $_SESSION['admin_error']   ?? null;
        $success  = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $auth = $this->auth;
        $db   = $this->db;
        $filter = $_GET['category'] ?? 'buildings';
        require ROOT . '/src/Views/admin/techtree.php';
    }

    // ── Neu / Bearbeiten ──────────────────────────────────────────────────────
    public function edit(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $id    = isset($params['id']) ? (int)$params['id'] : null;
        $item  = $id ? $this->db->fetchOne("SELECT * FROM techtree_items WHERE id = ?", [$id]) : null;
        if (in_array($item['category'] ?? ($_GET['category'] ?? ''), ['ships', 'defenses'], true)) {
            header('Location: ' . url($item ? '/admin/units/unit/' . $item['id'] : '/admin/units'));
            exit;
        }
        $allKeys = $this->db->fetchAll("SELECT id, category, `key`, general_name FROM techtree_items ORDER BY category, sort_order");
        $error   = $_SESSION['admin_error']   ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/techtree_edit.php';
    }

    // ── Speichern ─────────────────────────────────────────────────────────────
    public function save(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $id = isset($params['id']) ? (int)$params['id'] : null;

        // Basis-Felder
        $key          = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['key'] ?? '')));
        $category     = in_array($_POST['category'] ?? '', ['buildings','research','intel','sector_buildings','sector_artifacts'])
                        ? $_POST['category'] : 'buildings';
        // Schiffe/Türme: Grunddaten unter Admin → Schiffe & Verteidigung, Werte in den Vorlagen
        $existingCat = $id ? (string)$this->db->fetchValue("SELECT category FROM techtree_items WHERE id = ?", [$id]) : '';
        if (in_array($existingCat, ['ships', 'defenses'], true) || in_array($_POST['category'] ?? '', ['ships', 'defenses'], true)) {
            $_SESSION['admin_error'] = 'Schiffe und Verteidigung werden unter „Schiffe & Verteidigung“ bearbeitet.';
            header('Location: ' . url('/admin/units'));
            exit;
        }
        $generalName  = trim($_POST['general_name'] ?? '');
        $subCategory  = trim($_POST['sub_category'] ?? 'general');
        $description  = trim($_POST['description'] ?? '');
        // Artefakte werden nicht gebaut → 0 zulassen, sonst Mindestwert 1
        $buildTicks   = ($_POST['category'] ?? '') === 'sector_artifacts'
                        ? max(0, (int)($_POST['build_ticks'] ?? 0))
                        : max(1, (int)($_POST['build_ticks'] ?? 1));
        $active       = isset($_POST['active']) ? 1 : 0;
        $sortOrder    = (int)($_POST['sort_order'] ?? 0);

        if (!$key || !$generalName) {
            $_SESSION['admin_error'] = 'Key und Name sind Pflichtfelder.';
            header('Location: ' . url('/admin/techtree/' . ($id ? $id.'/edit' : 'new')));
            exit;
        }

        // Rassen-Namen, Kosten und Bauzeiten
        // Tronic: pro Rasse in race_costs (überschreibt), Standard für alle in base_cost (siehe unten).
        $raceNames = [];
        $raceCosts = [];
        $raceTicks = [];
        $costRes   = ['multiplex','dyharra','iradium','eternium','tronic'];
        foreach (['eternal','ishtar','ktharr','ztahara'] as $race) {
            $raceNames[$race] = trim($_POST['race_name_'.$race] ?? $generalName);

            // Kosten: nur wenn mindestens ein Wert > 0
            $rc = [];
            foreach ($costRes as $res) {
                $val = (int)($_POST['race_cost_'.$race.'_'.$res] ?? 0);
                if ($val > 0) $rc[$res] = $val;
            }
            if (!empty($rc)) $raceCosts[$race] = $rc;

            // Bauzeit: nur wenn > 0
            $rt = (int)($_POST['race_ticks_'.$race] ?? 0);
            if ($rt > 0) $raceTicks[$race] = $rt;
        }

        // Allgemeine Kosten (base_cost) — aktuell nur Tronic, gilt für alle Rassen.
        // Wird in Techtree::load() als Default mit race_costs[race] gemerged.
        $baseCost = [];
        $tronic = (int)($_POST['cost_tronic'] ?? 0);
        if ($tronic > 0) $baseCost['tronic'] = $tronic;

        // Effekte
        // Für Artefakte: Array von Objekten {type, ...params} aus fx_*[]
        // Sonst: assoziatives Array (Gebäude-/Schiffs-Boni)
        $effects = [];
        if ($category === 'sector_artifacts') {
            $fxTypes = $_POST['fx_type']     ?? [];
            $fxRes   = $_POST['fx_resource'] ?? [];
            $fxVals  = $_POST['fx_value']    ?? [];
            foreach ($fxTypes as $i => $t) {
                $val = (float)($fxVals[$i] ?? 0);
                if ($val <= 0) continue;
                if ($t === 'bonus_resource') {
                    $res = $fxRes[$i] ?? '';
                    if (!in_array($res, ['multiplex','dyharra','iradium','eternium','tronic'], true)) continue;
                    $effects[] = ['type' => 'bonus_resource', 'resource' => $res, 'amount' => (int)$val];
                } elseif ($t === 'collector_output_pct') {
                    $effects[] = ['type' => 'collector_output_pct', 'pct' => $val];
                } elseif ($t === 'collector_spawn') {
                    $effects[] = ['type' => 'collector_spawn', 'chance' => $val];
                }
            }
        } else {
            $effectKeys = ['attack_bonus','defense_bonus','armor_bonus','drive_bonus',
                           'espionage_bonus','hangar_bonus','energy_ratio','build_bonus',
                           'research_speed','energy_bonus','storage_bonus','intel_bonus',
                           'energy_per_wt'];
            foreach ($effectKeys as $eff) {
                $val = (float)($_POST['effect_'.$eff] ?? 0);
                if ($val != 0) $effects[$eff] = $val;
            }
        }

        // Voraussetzungen
        $requires = [];
        $reqTypes = $_POST['req_type'] ?? [];
        $reqKeys  = $_POST['req_key']  ?? [];
        foreach ($reqTypes as $i => $rType) {
            $rKey = trim($reqKeys[$i] ?? '');
            if ($rType && $rKey) {
                $requires[] = ['type' => $rType, 'key' => $rKey];
            }
        }

        // Kampfwerte: je Rasse (race_stats); die Basis-Stats spiegeln die Ewigen-Werte
        // und dienen als Fallback. Kommazahlen erlaubt (Original: z.B. Laserturm 2,5).
        $stats     = null;
        $raceStats = null;
        if ($category === 'ships' || $category === 'defenses') {
            $numFields = ['hp', 'attack', 'emp', 'support_carries', 'support_needs'];
            $intFields = ['speed', 'capacity', 'capacity_needed', 'cargo'];
            $num = function ($v): int|float {
                $f = max(0.0, (float)str_replace(',', '.', (string)$v));
                return floor($f) == $f ? (int)$f : round($f, 4);
            };
            $raceStats = [];
            foreach (['eternal','ishtar','ktharr','ztahara'] as $race) {
                foreach ($numFields as $f) $raceStats[$race][$f] = $num($_POST['race_stat_'.$race.'_'.$f] ?? 0);
                foreach ($intFields as $f) $raceStats[$race][$f] = max(0, (int)($_POST['race_stat_'.$race.'_'.$f] ?? 0));
                // Tarnvorrichtung (wie Z-Zerstörer im Original): bei Angriffen im Sektorstatus unsichtbar
                if ($category === 'ships') $raceStats[$race]['cloak'] = !empty($_POST['race_stat_'.$race.'_cloak']) ? 1 : 0;
            }
            $stats = $raceStats['eternal'];
        }

        $data = [
            'category'     => $category,
            'key'          => $key,
            'general_name' => $generalName,
            'race_names'   => json_encode($raceNames,  JSON_UNESCAPED_UNICODE),
            'race_costs'   => !empty($raceCosts) ? json_encode($raceCosts, JSON_UNESCAPED_UNICODE) : null,
            'race_ticks'   => !empty($raceTicks) ? json_encode($raceTicks, JSON_UNESCAPED_UNICODE) : null,
            'base_cost'    => json_encode($baseCost,   JSON_UNESCAPED_UNICODE),
            'build_ticks'  => $buildTicks,
            'sub_category' => $subCategory,
            'effects'      => json_encode($effects,    JSON_UNESCAPED_UNICODE),
            'requires'     => json_encode($requires,   JSON_UNESCAPED_UNICODE),
            'description'  => $description,
            'stats'        => (function() use ($stats, $id) {
                if (!$stats) return null;
                // Nicht im Formular gepflegte Felder (z.B. score, cargo) beibehalten
                if ($id) {
                    $db = \DieEwigen\Core\Database::portal();
                    $existing = $db->fetchOne("SELECT stats, race_stats FROM techtree_items WHERE id = ?", [$id]);
                    $exStats  = json_decode($existing['stats'] ?? '', true) ?: [];
                    unset($exStats['defense'], $exStats['block_targets'], $exStats['targets'], $exStats['emp_targets']);
                    $stats = array_merge($exStats, $stats);
                }
                // Ziellisten: [{key, eff}] – eff = Anteil der Rest-Feuerkraft/-EMP am Ziel
                $list = function (string $field): array {
                    $out  = [];
                    $effs = $_POST[$field . '_eff'] ?? [];
                    foreach ($_POST[$field . '_key'] ?? [] as $i => $k) {
                        $k = trim((string)$k);
                        if ($k === '') continue;
                        $e = round(max(0.0, (float)str_replace(',', '.', (string)($effs[$i] ?? 1))), 4);
                        $out[] = ['key' => $k, 'eff' => $e];
                    }
                    return $out;
                };
                $stats['targets']     = $list('target');
                $stats['emp_targets'] = $list('emp_target');
                return json_encode($stats);
            })(),
            'race_stats'   => (function() use ($raceStats, $id) {
                if (!$raceStats) return null;
                // Nicht im Formular gepflegte Felder je Rasse (z.B. score) beibehalten
                if ($id) {
                    $ex = json_decode((string)\DieEwigen\Core\Database::portal()->fetchValue(
                        "SELECT race_stats FROM techtree_items WHERE id = ?", [$id]) ?: '', true) ?: [];
                    foreach ($raceStats as $race => $vals) {
                        $old = is_array($ex[$race] ?? null) ? $ex[$race] : [];
                        unset($old['defense']);
                        $raceStats[$race] = array_merge($old, $vals);
                    }
                }
                return json_encode($raceStats, JSON_UNESCAPED_UNICODE);
            })(),
            'active'       => $active,
            'sort_order'   => $sortOrder,
        ];

        $backCat = $_POST['back_category'] ?? $category;
        if ($id) {
            $this->db->update('techtree_items', $data, 'id = ?', [$id]);
            $_SESSION['admin_success'] = 'Eintrag aktualisiert.';
            // Inline save (from list): redirect to list
            if (isset($_POST['inline'])) {
                header('Location: ' . url('/admin/techtree?category=' . $backCat));
            } else {
                header('Location: ' . url('/admin/techtree/' . $id . '/edit?category=' . $backCat));
            }
        } else {
            if ($this->db->fetchOne("SELECT id FROM techtree_items WHERE category=? AND `key`=?", [$category, $key])) {
                $_SESSION['admin_error'] = "Key '{$key}' existiert bereits in dieser Kategorie.";
                header('Location: ' . url('/admin/techtree/new'));
                exit;
            }
            $newId = $this->db->insert('techtree_items', $data);
            $_SESSION['admin_success'] = 'Eintrag angelegt.';
            header('Location: ' . url('/admin/techtree/' . $newId . '/edit'));
        }
        exit;
    }

    // ── Löschen ───────────────────────────────────────────────────────────────
    public function delete(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $id = (int)$params['id'];
        $this->db->execute("DELETE FROM techtree_items WHERE id = ? AND category NOT IN ('ships','defenses')", [$id]);
        $_SESSION['admin_success'] = 'Eintrag gelöscht.';
        header('Location: ' . url('/admin/techtree'));
        exit;
    }

    // ── Toggle Aktiv ──────────────────────────────────────────────────────────
    public function toggle(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $id   = (int)$params['id'];
        $item = $this->db->fetchOne("SELECT active FROM techtree_items WHERE id = ? AND category NOT IN ('ships','defenses')", [$id]);
        if ($item) {
            $this->db->update('techtree_items', ['active' => $item['active'] ? 0 : 1], 'id = ?', [$id]);
        }
        header('Location: ' . url('/admin/techtree?category=' . ($_GET['category'] ?? 'buildings')));
        exit;
    }
}
