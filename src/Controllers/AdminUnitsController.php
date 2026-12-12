<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Database;
use DieEwigen\Core\UnitTemplates;

/**
 * Admin → Einstellungen → Schiffe & Verteidigung (nur Super-Admin).
 * Vorlagen für Schiffs-/Turmwerte (Core\UnitTemplates), Zuordnung je Server und die
 * Grunddaten der Einheiten (Namen, Beschreibung, Voraussetzungen, aktiv) in techtree_items.
 */
class AdminUnitsController
{
    private Auth     $auth;
    private Database $db;

    public function __construct()
    {
        $this->auth = new Auth();
        $this->db   = Database::portal();
    }

    private function flash(): array
    {
        $e = $_SESSION['admin_error'] ?? null; $s = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        return [$e, $s];
    }

    private function back(string $path, ?string $ok = null, ?string $err = null): never
    {
        if ($ok)  $_SESSION['admin_success'] = $ok;
        if ($err) $_SESSION['admin_error']   = $err;
        header('Location: ' . url($path));
        exit;
    }

    private function units(): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM techtree_items WHERE category IN ('ships','defenses') ORDER BY FIELD(category,'ships','defenses'), sort_order, id");
    }

    private function template(array $params): array
    {
        $tpl = UnitTemplates::get($this->db, (int)($params['id'] ?? 0));
        if (!$tpl) $this->back('/admin/units', null, 'Vorlage nicht gefunden.');
        return $tpl;
    }

    // ── Übersicht ────────────────────────────────────────────────────────────
    public function index(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $templates = UnitTemplates::all($this->db);
        $servers   = $this->db->fetchAll("SELECT id, name, slug, status FROM servers ORDER BY id");
        $assigned  = [];
        foreach ($servers as $s) $assigned[(int)$s['id']] = UnitTemplates::idForServer($this->db, (int)$s['id']);
        $units = $this->units();
        [$error, $success] = $this->flash();
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/units.php';
    }

    /** Server-Zuordnung speichern */
    public function assign(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        UnitTemplates::ensure($this->db);
        $valid = array_map('intval', array_column($this->db->fetchAll("SELECT id FROM unit_templates"), 'id'));
        $n = 0;
        foreach ((array)($_POST['server_tpl'] ?? []) as $sid => $tid) {
            $sid = (int)$sid; $tid = (int)$tid;
            if (!$sid || !in_array($tid, $valid, true)) continue;
            if (!$this->db->fetchValue("SELECT id FROM servers WHERE id = ?", [$sid])) continue;
            $this->db->execute(
                "INSERT INTO server_config (server_id, config_key, config_value) VALUES (?, 'unit_template', ?)
                 ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)", [$sid, (string)$tid]);
            $n++;
        }
        $this->back('/admin/units', $n ? 'Zuordnung gespeichert. Neue Werte gelten ab dem nächsten Seitenaufruf bzw. Tick.' : null);
    }

    // ── Vorlagen ─────────────────────────────────────────────────────────────
    /** Neue eigene Vorlage = Kopie einer bestehenden */
    public function copy(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        $src  = UnitTemplates::get($this->db, (int)($_POST['source'] ?? 0));
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 100);
        if (!$src) $this->back('/admin/units', null, 'Quellvorlage nicht gefunden.');
        if ($name === '') $name = 'Kopie von ' . $src['name'];
        $id = UnitTemplates::create($this->db, $name, 'Kopie von „' . $src['name'] . '“.', $src['data'], $this->auth->accountId());
        $this->back('/admin/units/template/' . $id, 'Eigene Vorlage angelegt – Werte jetzt bearbeitbar.');
    }

    public function show(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $tpl   = $this->template($params);
        $units = $this->units();
        $usedBy = [];
        foreach (UnitTemplates::all($this->db) as $t) if ((int)$t['id'] === (int)$tpl['id']) $usedBy = $t['servers'];
        [$error, $success] = $this->flash();
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/unit_template.php';
    }

    /** Name, Beschreibung, Rasseneigenschaften (nur eigene Vorlagen) */
    public function meta(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        $tpl  = $this->template($params);
        $back = '/admin/units/template/' . $tpl['id'];
        if ($tpl['builtin']) $this->back($back, null, 'Vordefinierte Vorlagen können nicht bearbeitet werden.');
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 100);
        if ($name === '') $this->back($back, null, 'Name fehlt.');
        $data = $tpl['data'];
        foreach (array_keys(UnitTemplates::RACES) as $race) {
            foreach (UnitTemplates::RACE_TRAITS as $tk => [, , $max]) {
                $v = UnitTemplates::num(max(0.0, min((float)$max, (float)str_replace(',', '.', (string)($_POST['trait'][$race][$tk] ?? 0)))));
                if ($v > 0) $data['races'][$race][$tk] = $v; else unset($data['races'][$race][$tk]);
            }
            if (empty($data['races'][$race])) unset($data['races'][$race]);
        }
        $this->db->execute("UPDATE unit_templates SET name = ?, description = ? WHERE id = ? AND builtin IS NULL",
            [$name, trim((string)($_POST['description'] ?? '')), $tpl['id']]);
        UnitTemplates::saveData($this->db, (int)$tpl['id'], $data);
        $this->back($back, 'Vorlage gespeichert.');
    }

    public function delete(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        $tpl = $this->template($params);
        if ($tpl['builtin']) $this->back('/admin/units', null, 'Vordefinierte Vorlagen können nicht gelöscht werden.');
        foreach (UnitTemplates::all($this->db) as $t) {
            if ((int)$t['id'] === (int)$tpl['id'] && $t['servers']) {
                $this->back('/admin/units', null, 'Vorlage wird noch genutzt von: ' . implode(', ', $t['servers']) . '.');
            }
        }
        $this->db->execute("DELETE FROM unit_templates WHERE id = ? AND builtin IS NULL", [$tpl['id']]);
        $this->db->execute("DELETE FROM server_config WHERE config_key = 'unit_template' AND config_value = ?", [(string)$tpl['id']]);
        $this->back('/admin/units', 'Vorlage gelöscht.');
    }

    // ── Werte einer Einheit in einer Vorlage ─────────────────────────────────
    public function unitEdit(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $tpl  = $this->template($params);
        $item = $this->db->fetchOne("SELECT * FROM techtree_items WHERE category IN ('ships','defenses') AND `key` = ?", [(string)($params['key'] ?? '')]);
        if (!$item) $this->back('/admin/units/template/' . $tpl['id'], null, 'Einheit nicht gefunden.');
        $values   = UnitTemplates::unitValues($this->db, $tpl, $item);
        $readonly = (bool)$tpl['builtin'];
        $allUnits = $this->units();
        [$error, $success] = $this->flash();
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/unit_values.php';
    }

    public function unitSave(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        $tpl  = $this->template($params);
        $key  = (string)($params['key'] ?? '');
        $item = $this->db->fetchOne("SELECT * FROM techtree_items WHERE category IN ('ships','defenses') AND `key` = ?", [$key]);
        $back = '/admin/units/template/' . $tpl['id'] . '/unit/' . rawurlencode($key);
        if (!$item) $this->back('/admin/units/template/' . $tpl['id'], null, 'Einheit nicht gefunden.');
        if ($tpl['builtin']) $this->back($back, null, 'Vordefinierte Vorlagen können nicht bearbeitet werden – lege eine Kopie an.');

        $old  = UnitTemplates::unitValues($this->db, $tpl, $item);
        $num  = fn($v) => UnitTemplates::num(max(0.0, (float)str_replace(',', '.', (string)$v)));
        $races = array_keys(UnitTemplates::RACES);

        $raceCosts = []; $raceTicks = [];
        foreach ($races as $race) {
            $rc = [];
            foreach (['multiplex','dyharra','iradium','eternium','tronic'] as $res) {
                $v = (int)($_POST['race_cost_'.$race.'_'.$res] ?? 0);
                if ($v > 0) $rc[$res] = $v;
            }
            if ($rc) $raceCosts[$race] = $rc;
            $t = (int)($_POST['race_ticks_'.$race] ?? 0);
            if ($t > 0) $raceTicks[$race] = $t;
        }
        $baseCost = [];
        if ((int)($_POST['cost_tronic'] ?? 0) > 0) $baseCost['tronic'] = (int)$_POST['cost_tronic'];

        // Kampfwerte je Rasse; Basis-Stats = Ewige (Fallback), nicht gepflegte Felder (score …) bleiben
        $numFields = ['hp', 'attack', 'emp', 'support_carries', 'support_needs'];
        $intFields = ['speed', 'capacity', 'capacity_needed', 'cargo'];
        $raceStats = [];
        foreach ($races as $race) {
            $prev = is_array($old['race_stats'][$race] ?? null) ? $old['race_stats'][$race] : [];
            unset($prev['defense']);
            $rs = [];
            foreach ($numFields as $f) $rs[$f] = $num($_POST['race_stat_'.$race.'_'.$f] ?? 0);
            foreach ($intFields as $f) $rs[$f] = max(0, (int)($_POST['race_stat_'.$race.'_'.$f] ?? 0));
            if ($item['category'] === 'ships') $rs['cloak'] = !empty($_POST['race_stat_'.$race.'_cloak']) ? 1 : 0;
            $raceStats[$race] = array_merge($prev, $rs);
        }
        $stats = is_array($old['stats'] ?? null) ? $old['stats'] : [];
        unset($stats['defense'], $stats['block_targets']);
        foreach (array_merge($numFields, $intFields) as $f) $stats[$f] = $raceStats['eternal'][$f];
        $list = function (string $field): array {
            $out = []; $effs = $_POST[$field . '_eff'] ?? [];
            foreach ($_POST[$field . '_key'] ?? [] as $i => $k) {
                $k = trim((string)$k);
                if ($k === '') continue;
                $out[] = ['key' => $k, 'eff' => round(max(0.0, (float)str_replace(',', '.', (string)($effs[$i] ?? 1))), 4)];
            }
            return $out;
        };
        $stats['targets']     = $list('target');
        $stats['emp_targets'] = $list('emp_target');

        $data = $tpl['data'];
        $data['units'][$key] = [
            'build_ticks' => max(1, (int)($_POST['build_ticks'] ?? $old['build_ticks'] ?? 1)),
            'race_ticks'  => $raceTicks ?: null,
            'base_cost'   => $baseCost,
            'race_costs'  => $raceCosts ?: null,
            'stats'       => $stats,
            'race_stats'  => $raceStats,
        ];
        UnitTemplates::saveData($this->db, (int)$tpl['id'], $data);
        $this->back($back, 'Werte gespeichert.');
    }

    // ── Grunddaten (für alle Vorlagen) ───────────────────────────────────────
    public function baseEdit(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $item = $this->db->fetchOne("SELECT * FROM techtree_items WHERE id = ? AND category IN ('ships','defenses')", [(int)($params['id'] ?? 0)]);
        if (!$item) $this->back('/admin/units', null, 'Einheit nicht gefunden.');
        $allKeys = $this->db->fetchAll("SELECT id, category, `key`, general_name FROM techtree_items ORDER BY category, sort_order");
        [$error, $success] = $this->flash();
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/unit_base.php';
    }

    public function baseSave(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        $id   = (int)($params['id'] ?? 0);
        $item = $this->db->fetchOne("SELECT * FROM techtree_items WHERE id = ? AND category IN ('ships','defenses')", [$id]);
        if (!$item) $this->back('/admin/units', null, 'Einheit nicht gefunden.');
        $name = trim((string)($_POST['general_name'] ?? ''));
        if ($name === '') $this->back('/admin/units/unit/' . $id, null, 'Name fehlt.');
        $raceNames = [];
        foreach (array_keys(UnitTemplates::RACES) as $race) $raceNames[$race] = trim((string)($_POST['race_name_'.$race] ?? '')) ?: $name;
        $requires = [];
        foreach ($_POST['req_type'] ?? [] as $i => $t) {
            $k = trim((string)($_POST['req_key'][$i] ?? ''));
            if (in_array($t, ['building', 'research'], true) && $k !== '') $requires[] = ['type' => $t, 'key' => $k];
        }
        $this->db->update('techtree_items', [
            'general_name' => $name,
            'race_names'   => json_encode($raceNames, JSON_UNESCAPED_UNICODE),
            'description'  => trim((string)($_POST['description'] ?? '')),
            'requires'     => json_encode($requires, JSON_UNESCAPED_UNICODE),
            'sort_order'   => (int)($_POST['sort_order'] ?? 0),
            'active'       => isset($_POST['active']) ? 1 : 0,
        ], 'id = ?', [$id]);
        $this->back('/admin/units/unit/' . $id, 'Grunddaten gespeichert (gelten für alle Vorlagen).');
    }

    public function toggle(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        $this->db->execute("UPDATE techtree_items SET active = 1 - active WHERE id = ? AND category IN ('ships','defenses')", [(int)($params['id'] ?? 0)]);
        $this->back('/admin/units#einheiten');
    }
}
