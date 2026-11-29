<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;
use DieEwigen\Core\Database;

class AdminTechtreeCatController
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
        $type = $_GET['type'] ?? 'buildings';
        $cats = $this->db->fetchAll(
            "SELECT * FROM techtree_categories WHERE type = ? ORDER BY sort_order, id",
            [$type]
        );
        $error   = $_SESSION['admin_error']   ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/techtree_cats.php';
    }

    public function save(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $type = $_POST['type'] ?? 'buildings';

        // Alle bestehenden updaten
        $ids     = $_POST['id']    ?? [];
        $keys    = $_POST['key']   ?? [];
        $labels  = $_POST['label'] ?? [];
        $colors  = $_POST['color'] ?? [];
        $sorts   = $_POST['sort']  ?? [];
        $actives = $_POST['active'] ?? [];

        foreach ($ids as $i => $id) {
            $id = (int)$id;
            if (!$id) continue;
            $this->db->update('techtree_categories', [
                'label'      => trim($labels[$i] ?? ''),
                'color'      => trim($colors[$i] ?? 'var(--text-dim)'),
                'sort_order' => (int)($sorts[$i] ?? 0),
                'active'     => isset($actives[$i]) ? 1 : 0,
            ], 'id = ?', [$id]);
        }

        // Neue Kategorie anlegen
        $newKey   = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['new_key']   ?? '')));
        $newLabel = trim($_POST['new_label'] ?? '');
        if ($newKey && $newLabel) {
            $this->db->insert('techtree_categories', [
                'type'       => $type,
                'key'        => $newKey,
                'label'      => $newLabel,
                'color'      => trim($_POST['new_color'] ?? 'var(--text-dim)'),
                'sort_order' => (int)($_POST['new_sort'] ?? 99),
                'active'     => 1,
            ]);
            $_SESSION['admin_success'] = "Kategorie '{$newLabel}' angelegt.";
        } else {
            $_SESSION['admin_success'] = 'Kategorien gespeichert.';
        }

        header('Location: ' . url('/admin/techtree/categories?type=' . $type));
        exit;
    }

    public function delete(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $id   = (int)$params['id'];
        $type = $_GET['type'] ?? 'buildings';
        // Nur löschen wenn keine Items diese Kategorie nutzen
        $inUse = (int)$this->db->fetchValue(
            "SELECT COUNT(*) FROM techtree_items WHERE sub_category = (SELECT `key` FROM techtree_categories WHERE id = ?)",
            [$id]
        );
        if ($inUse > 0) {
            $_SESSION['admin_error'] = "Kategorie wird noch von {$inUse} Einträgen verwendet.";
        } else {
            $this->db->execute("DELETE FROM techtree_categories WHERE id = ?", [$id]);
            $_SESSION['admin_success'] = 'Kategorie gelöscht.';
        }
        header('Location: ' . url('/admin/techtree/categories?type=' . $type));
        exit;
    }
}
