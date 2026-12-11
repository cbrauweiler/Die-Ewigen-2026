<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Database;
use DieEwigen\Core\Feedback;
use DieEwigen\Core\Polls;

/**
 * Feedback-Formular und Umfragen (Regeln in Core\Feedback und Core\Polls).
 *   GET  /feedback                       Formular + eigene Meldungen   (?server=<slug>&page=<pfad> aus dem Spiel)
 *   POST /feedback                       Meldung abschicken
 *   POST /poll/{id}/vote                 abstimmen (return = Rücksprung, nur lokale Pfade)
 *   GET  /admin/feedback                 Meldungen (Super-Admin: alle, Server-Admin: eigene Server)
 *   POST /admin/feedback/{id}            Status + Antwort
 *   GET  /admin/polls                    Umfragen + Anlegen
 *   POST /admin/polls                    anlegen
 *   POST /admin/polls/{id}/close|delete  beenden / löschen
 */
class CommunityController
{
    private Auth     $auth;
    private Database $db;

    public function __construct()
    {
        $this->auth = new Auth();
        $this->db   = Database::portal();
    }

    // ─── Feedback (Spieler) ──────────────────────────────────────────────────

    public function feedback(array $params): void
    {
        $this->auth->requireLogin();
        $accountId = (int)$this->auth->accountId();
        $servers = $this->db->fetchAll(
            "SELECT s.id, s.name, s.slug FROM server_members sm JOIN servers s ON s.id = sm.server_id
              WHERE sm.account_id = ? ORDER BY s.name", [$accountId]);
        $preServer = 0;
        foreach ($servers as $s) if ($s['slug'] === ($_GET['server'] ?? '')) $preServer = (int)$s['id'];
        $prePage = (string)($_GET['page'] ?? '');
        if (!str_starts_with($prePage, '/')) $prePage = '';
        $old = $_SESSION['feedback_old'] ?? [];
        [$error, $success] = $this->flash('feedback');
        unset($_SESSION['feedback_old']);
        $mine = Feedback::mine($this->db, $accountId);
        $auth = $this->auth;
        $battleBg = true;
        require ROOT . '/src/Views/portal/feedback.php';
    }

    public function feedbackPost(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        $r = Feedback::submit($this->db, (int)$this->auth->accountId(), $_POST);
        if ($r['ok']) {
            $_SESSION['feedback_success'] = 'Danke! Deine Meldung ist angekommen – Antworten siehst du hier unter „Meine Meldungen“.';
        } else {
            $_SESSION['feedback_error'] = $r['error'];
            $_SESSION['feedback_old']   = array_intersect_key($_POST, array_flip(['type', 'subject', 'message', 'server_id', 'page']));
        }
        header('Location: ' . url('/feedback')); exit;
    }

    // ─── Umfragen (Spieler) ──────────────────────────────────────────────────

    public function vote(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        $choices = $_POST['choice'] ?? [];
        $r = Polls::vote($this->db, (int)$this->auth->accountId(), (int)$params['id'], is_array($choices) ? $choices : [$choices]);
        $return = (string)($_POST['return'] ?? '/portal');
        // nur lokale Pfade (kein //host, keine Schemata)
        if (!preg_match('#^/(?!/)[^\s\\\\]*$#', $return)) $return = '/portal';
        $_SESSION['poll_flash'] = $r['ok'] ? ['ok', 'Danke für deine Stimme!'] : ['error', $r['error']];
        header('Location: ' . url($return) . '#poll-' . (int)$params['id']); exit;
    }

    // ─── Admin: Feedback ─────────────────────────────────────────────────────

    public function adminFeedback(array $params): void
    {
        $this->auth->requireAdminLevel();
        $scope   = $this->scope();
        $status  = (string)($_GET['status'] ?? 'active');
        $type    = (string)($_GET['type'] ?? '');
        $items   = Feedback::adminList($this->db, $scope, $status, $type);
        $counts  = Feedback::counts($this->db, $scope);
        [$error, $success] = $this->flash('admin');
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/feedback.php';
    }

    public function adminFeedbackPost(array $params): void
    {
        $this->auth->requireAdminLevel();
        Csrf::verifyOrFail();
        $row = Feedback::find($this->db, (int)$params['id']);
        $scope = $this->scope();
        if (!$row || ($scope !== null && !in_array((int)$row['server_id'], $scope, true))) {
            $_SESSION['admin_error'] = 'Meldung nicht gefunden.';
        } else {
            Feedback::update($this->db, (int)$row['id'], (int)$this->auth->accountId(),
                (string)($_POST['status'] ?? 'open'), (string)($_POST['reply'] ?? ''));
            $_SESSION['admin_success'] = 'Meldung #' . (int)$row['id'] . ' gespeichert.';
        }
        $back = (string)($_POST['back'] ?? '');
        header('Location: ' . url('/admin/feedback' . (str_starts_with($back, '?') ? $back : '')) . '#fb-' . (int)$params['id']); exit;
    }

    // ─── Admin: Umfragen ─────────────────────────────────────────────────────

    public function adminPolls(array $params): void
    {
        $this->auth->requireAdminLevel();
        $scope = $this->scope();
        $polls = Polls::adminList($this->db, $scope);
        $servers = $this->db->fetchAll("SELECT id, name FROM servers ORDER BY name");
        if ($scope !== null) $servers = array_values(array_filter($servers, fn($s) => in_array((int)$s['id'], $scope, true)));
        $old = $_SESSION['poll_old'] ?? [];
        unset($_SESSION['poll_old']);
        [$error, $success] = $this->flash('admin');
        $isSuper = $scope === null;
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/polls.php';
    }

    public function adminPollCreate(array $params): void
    {
        $this->auth->requireAdminLevel();
        Csrf::verifyOrFail();
        $r = Polls::create($this->db, (int)$this->auth->accountId(), $_POST, $this->scope());
        if ($r['ok']) $_SESSION['admin_success'] = 'Umfrage angelegt.';
        else { $_SESSION['admin_error'] = $r['error']; $_SESSION['poll_old'] = $_POST; }
        header('Location: ' . url('/admin/polls')); exit;
    }

    public function adminPollAction(array $params): void
    {
        $this->auth->requireAdminLevel();
        Csrf::verifyOrFail();
        Polls::ensureTables($this->db);
        $id = (int)$params['id'];
        $p = $this->db->fetchOne("SELECT id, server_id FROM polls WHERE id = ?", [$id]);
        $scope = $this->scope();
        if (!$p || ($scope !== null && !in_array((int)$p['server_id'], $scope, true))) {
            $_SESSION['admin_error'] = 'Umfrage nicht gefunden.';
        } elseif (($params['action'] ?? '') === 'delete') {
            $this->db->execute("DELETE FROM polls WHERE id = ?", [$id]);
            $_SESSION['admin_success'] = 'Umfrage gelöscht.';
        } else {
            $this->db->execute("UPDATE polls SET closed_at = ? WHERE id = ? AND closed_at IS NULL", [date('Y-m-d H:i:s'), $id]);
            $_SESSION['admin_success'] = 'Umfrage beendet.';
        }
        header('Location: ' . url('/admin/polls')); exit;
    }

    // ─── Hilfen ──────────────────────────────────────────────────────────────

    /** null = Super-Admin (alles), sonst die Server-IDs, für die der Account Server-Admin ist. */
    private function scope(): ?array
    {
        if ($this->auth->isSuperAdmin()) return null;
        return array_map('intval', array_column($this->db->fetchAll(
            "SELECT server_id FROM admin_roles WHERE account_id = ? AND role = 'server_admin' AND server_id IS NOT NULL",
            [(int)$this->auth->accountId()]), 'server_id'));
    }

    private function flash(string $prefix): array
    {
        $e = $_SESSION[$prefix . '_error'] ?? null;
        $s = $_SESSION[$prefix . '_success'] ?? null;
        unset($_SESSION[$prefix . '_error'], $_SESSION[$prefix . '_success']);
        return [$e, $s];
    }
}
