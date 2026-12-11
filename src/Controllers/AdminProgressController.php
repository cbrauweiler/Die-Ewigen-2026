<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Database;
use DieEwigen\Core\ProgressRewards;

/** Admin → Einstellungen → Errungenschaften: Fortschrittsbelohnungen (Portal-DB `progress_goals`) pflegen. Nur Super-Admin. */
class AdminProgressController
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
        $goals = ProgressRewards::catalog($this->db, false);
        [$error, $success] = $this->flash();
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/progress.php';
    }

    public function edit(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $id = (int)($params['id'] ?? 0);
        $goal = null;
        foreach (ProgressRewards::catalog($this->db, false) as $g) if ((int)$g['id'] === $id) $goal = $g;
        if ($id && !$goal) { header('Location: ' . url('/admin/progress')); exit; }
        $goal ??= [
            'id' => 0, 'metric' => 'collectors', 'name' => '', 'description' => '', 'active' => 1, 'sort_order' => 100,
            'stages' => [['target' => 10, 'unlock_wt' => 0, 'type' => 'resource', 'key' => 'multiplex', 'amount' => 50000]],
        ];
        [$error, $success] = $this->flash();
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/progress_edit.php';
    }

    public function save(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        ProgressRewards::ensureCatalog($this->db);

        $id     = (int)($_POST['id'] ?? 0);
        $metric = (string)($_POST['metric'] ?? '');
        $name   = trim((string)($_POST['name'] ?? ''));
        $back   = url('/admin/progress/' . ($id ?: 'new'));

        if (!isset(ProgressRewards::METRICS[$metric])) {
            $_SESSION['admin_error'] = 'Unbekannte Kennzahl.';
            header('Location: ' . $back); exit;
        }
        if ($name === '') $name = ProgressRewards::METRICS[$metric]['name'];

        $stages = [];
        $targets = (array)($_POST['st_target'] ?? []);
        foreach ($targets as $i => $t) {
            $stages[] = [
                'target'    => (int)$t,
                'unlock_wt' => (int)($_POST['st_unlock'][$i] ?? 0),
                'type'      => (string)($_POST['st_type'][$i] ?? 'resource'),
                'key'       => (string)($_POST['st_key'][$i] ?? ''),
                'amount'    => (int)($_POST['st_amount'][$i] ?? 0),
            ];
        }
        $stages = ProgressRewards::cleanStages($stages);
        if (!$stages) {
            $_SESSION['admin_error'] = 'Mindestens eine Stufe mit Zielwert und Belohnung (> 0) ist nötig.';
            header('Location: ' . $back); exit;
        }

        $data = [
            'metric'      => $metric,
            'name'        => mb_substr($name, 0, 96),
            'description' => trim((string)($_POST['description'] ?? '')),
            'stages'      => json_encode($stages),
            'active'      => isset($_POST['active']) ? 1 : 0,
            'sort_order'  => (int)($_POST['sort_order'] ?? 100),
        ];
        if ($id) {
            $this->db->update('progress_goals', $data, 'id = ?', [$id]);
        } else {
            $id = $this->db->insert('progress_goals', $data);
        }
        $_SESSION['admin_success'] = "Ziel „{$data['name']}“ gespeichert.";
        header('Location: ' . url('/admin/progress/' . $id)); exit;
    }

    public function toggle(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        $this->db->execute("UPDATE progress_goals SET active = 1 - active WHERE id = ?", [(int)$params['id']]);
        header('Location: ' . url('/admin/progress')); exit;
    }

    public function delete(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        $this->db->execute("DELETE FROM progress_goals WHERE id = ?", [(int)$params['id']]);
        $_SESSION['admin_success'] = 'Ziel gelöscht. Bereits gutgeschriebene Belohnungen bleiben erhalten.';
        header('Location: ' . url('/admin/progress')); exit;
    }

    public function defaults(array $params): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
        ProgressRewards::ensureCatalog($this->db);
        $n = ProgressRewards::installDefaults($this->db);
        $_SESSION['admin_success'] = $n ? "{$n} Beispielziel(e) ergänzt." : 'Für alle Beispiel-Kennzahlen gibt es schon ein Ziel.';
        header('Location: ' . url('/admin/progress')); exit;
    }

    private function flash(): array
    {
        $e = $_SESSION['admin_error'] ?? null;
        $s = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        return [$e, $s];
    }
}
