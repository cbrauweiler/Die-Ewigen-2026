<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Database;
use DieEwigen\Core\Missions;

/** Admin → Missionen: Missionskatalog (Portal-DB `missions`) pflegen. Nur Super-Admin. */
class AdminMissionController
{
    private Auth     $auth;
    private Database $db;

    public function __construct()
    {
        $this->auth = new Auth();
        $this->db   = Database::portal();
    }

    public function index(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $missions = Missions::catalog($this->db, false);
        [$error, $success] = $this->flash();
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/missions.php';
    }

    public function edit(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $id = (int)($params['id'] ?? 0);
        $catalog = Missions::catalog($this->db, false);
        $mission = null;
        foreach ($catalog as $m) if ((int)$m['id'] === $id) $mission = $m;
        if ($id && !$mission) { header('Location: ' . url('/admin/missions')); exit; }
        $mission ??= [
            'id' => 0, 'key' => '', 'name' => '', 'icon' => '✪', 'description' => '',
            'duration_kt' => 10, 'cooldown_kt' => 30, 'success_pct' => 85, 'loss_pct' => 0, 'fail_loss_pct' => 0,
            'min_round_wt' => 0, 'active' => 1, 'sort_order' => 100, 'cargo' => 10000,
            'units' => [],
            'rewards' => [['type' => 'resource', 'key' => 'multiplex', 'base' => 20000]],
        ];
        [$error, $success] = $this->flash();
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/mission_edit.php';
    }

    public function save(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        Missions::ensureCatalog($this->db);

        $id   = (int)($_POST['id'] ?? 0);
        $key  = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string)($_POST['key'] ?? ''))));
        $name = trim((string)($_POST['name'] ?? ''));
        $back = url('/admin/missions/' . ($id ?: 'new'));

        if ($name === '' || (!$id && $key === '')) {
            $_SESSION['admin_error'] = 'Name und Schlüssel sind Pflicht.';
            header('Location: ' . $back); exit;
        }
        $units   = Missions::cleanList($this->rows('unit'), true);
        $rewards = Missions::cleanList($this->rows('reward'), false);
        $cargo   = max(0, (int)($_POST['cargo'] ?? 0));
        if ((!$units && $cargo <= 0) || !$rewards) {
            $_SESSION['admin_error'] = 'Nötig sind Frachtraum oder Agenten als Einsatz und mindestens eine Belohnung (jeweils > 0).';
            header('Location: ' . $back); exit;
        }

        $pct  = fn(string $f, int $d) => max(0, min(100, (int)($_POST[$f] ?? $d)));
        $data = [
            'name'          => mb_substr($name, 0, 96),
            'icon'          => mb_substr(trim((string)($_POST['icon'] ?? '✪')) ?: '✪', 0, 8),
            'description'   => trim((string)($_POST['description'] ?? '')),
            'duration_kt'   => max(1, (int)($_POST['duration_kt'] ?? 10)),
            'cooldown_kt'   => max(0, (int)($_POST['cooldown_kt'] ?? 30)),
            'cargo'         => $cargo,
            'success_pct'   => $pct('success_pct', 85),
            'loss_pct'      => $pct('loss_pct', 0),
            'fail_loss_pct' => $pct('fail_loss_pct', 0),
            'min_round_wt'  => max(0, (int)($_POST['min_round_wt'] ?? 0)),
            'units'         => json_encode($units),
            'rewards'       => json_encode($rewards),
            'active'        => isset($_POST['active']) ? 1 : 0,
            'sort_order'    => (int)($_POST['sort_order'] ?? 100),
        ];

        if ($id) {
            $this->db->update('missions', $data, 'id = ?', [$id]);
        } else {
            if ($this->db->fetchValue("SELECT COUNT(*) FROM missions WHERE `key` = ?", [$key])) {
                $_SESSION['admin_error'] = "Der Schlüssel „{$key}“ ist schon vergeben.";
                header('Location: ' . $back); exit;
            }
            $id = $this->db->insert('missions', $data + ['key' => $key]);
        }
        $_SESSION['admin_success'] = "Mission „{$name}“ gespeichert.";
        header('Location: ' . url('/admin/missions/' . $id)); exit;
    }

    public function toggle(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        $this->db->execute("UPDATE missions SET active = 1 - active WHERE id = ?", [(int)$params['id']]);
        header('Location: ' . url('/admin/missions')); exit;
    }

    public function delete(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        $this->db->execute("DELETE FROM missions WHERE id = ?", [(int)$params['id']]);
        $_SESSION['admin_success'] = 'Mission gelöscht. Laufende Missionen dieser Art werden noch normal abgeschlossen.';
        header('Location: ' . url('/admin/missions')); exit;
    }

    public function defaults(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        Missions::ensureCatalog($this->db);
        $n = Missions::installDefaults($this->db);
        $_SESSION['admin_success'] = $n ? "{$n} Standardmission(en) ergänzt." : 'Alle Standardmissionen sind bereits vorhanden.';
        header('Location: ' . url('/admin/missions')); exit;
    }

    /** Formularzeilen unit_type[] / unit_key[] / unit_base[] → Liste. */
    private function rows(string $prefix): array
    {
        $types = (array)($_POST[$prefix . '_type'] ?? []);
        $keys  = (array)($_POST[$prefix . '_key']  ?? []);
        $bases = (array)($_POST[$prefix . '_base'] ?? []);
        $out = [];
        foreach ($types as $i => $t) {
            $out[] = ['type' => (string)$t, 'key' => (string)($keys[$i] ?? ''), 'base' => (float)str_replace(',', '.', (string)($bases[$i] ?? 0))];
        }
        return $out;
    }

    private function flash(): array
    {
        $e = $_SESSION['admin_error'] ?? null;
        $s = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        return [$e, $s];
    }
}
