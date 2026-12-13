<?php
declare(strict_types=1);

namespace DieEwigen\Controllers;

use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Auth;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Database;

/**
 * Ruhmeshalle (Portal): beendete Runden aller Server, Rundenrückblick, eigene Platzierungen.
 * Daten schreibt Core\RoundRecap beim Rundenende.
 *
 *   GET  /ruhmeshalle              Übersicht (?server=<id>)
 *   GET  /ruhmeshalle/{id}         Rückblick einer Runde
 *   POST /ruhmeshalle/{id}/delete  Eintrag löschen (Super-Admin, z. B. Testrunden)
 */
class HallOfFameController
{
    private Auth $auth;
    private Database $db;

    public function __construct()
    {
        $this->auth = new Auth();
        $this->db   = Database::portal();
    }

    public function index(array $params): void
    {
        $this->auth->requireLogin();
        $auth     = $this->auth;
        $serverId = (int)($_GET['server'] ?? 0);
        $rounds = $mine = $servers = [];
        $missing = false;
        try {
            $rounds = $this->db->fetchAll(
                "SELECT id, server_id, server_name, round_no, started_at, ended_at, end_reason, wt_count, player_count,
                        winner_name, winner_race, data
                   FROM round_history " . ($serverId ? "WHERE server_id = ? " : "") . "ORDER BY ended_at DESC LIMIT 100",
                $serverId ? [$serverId] : []);
            $mine = $this->db->fetchAll(
                "SELECT rr.round_id, rr.player_name, rr.race, rr.rank_no, rr.points, rr.is_winner,
                        rh.server_name, rh.round_no, rh.ended_at, rh.player_count
                   FROM round_results rr JOIN round_history rh ON rh.id = rr.round_id
                  WHERE rr.account_id = ? ORDER BY rh.ended_at DESC", [(int)$this->auth->accountId()]);
            $servers = $this->db->fetchAll(
                "SELECT server_id AS id, MAX(server_name) AS name, COUNT(*) AS n FROM round_history GROUP BY server_id ORDER BY name");
        } catch (\Throwable) {
            $missing = true; // Migration noch nicht eingespielt
        }
        $error = $_SESSION['hof_error'] ?? null;
        unset($_SESSION['hof_error']);
        $battleBg = true;
        require ROOT . '/src/Views/portal/hall_of_fame.php';
    }

    public function show(array $params): void
    {
        $this->auth->requireLogin();
        $auth  = $this->auth;
        $round = $this->db->fetchOne("SELECT * FROM round_history WHERE id = ?", [(int)($params['id'] ?? 0)]);
        if (!$round) {
            $_SESSION['hof_error'] = 'Diese Runde gibt es nicht (mehr).';
            header('Location: ' . url('/ruhmeshalle'));
            exit;
        }
        $data = json_decode((string)$round['data'], true) ?: [];
        $me   = $this->db->fetchOne("SELECT * FROM round_results WHERE round_id = ? AND account_id = ?",
            [(int)$round['id'], (int)$this->auth->accountId()]);
        $isSuper = $this->auth->isSuperAdmin();
        $battleBg = true;
        require ROOT . '/src/Views/portal/hall_of_fame_round.php';
    }

    public function delete(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        if (!$this->auth->isSuperAdmin()) {
            http_response_code(403);
            exit('Keine Berechtigung.');
        }
        $id = (int)($params['id'] ?? 0);
        $r  = $this->db->fetchOne("SELECT server_name, round_no FROM round_history WHERE id = ?", [$id]);
        if ($r) {
            $this->db->execute("DELETE FROM round_history WHERE id = ?", [$id]);
            ActionLog::account('hof_delete', (int)$this->auth->accountId(), ['round_id' => $id] + $r);
        }
        header('Location: ' . url('/ruhmeshalle'));
        exit;
    }
}
