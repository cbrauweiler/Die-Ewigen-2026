<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;
use DieEwigen\Core\Database;
use DieEwigen\Core\RoundManager;
use DieEwigen\Models\Server;

class PortalController
{
    private Auth   $auth;
    private Server $serverModel;

    public function __construct()
    {
        $this->auth        = new Auth();
        $this->serverModel = new Server();
    }

    /** Haupt-Dashboard: Serverübersicht */
    public function dashboard(array $params): void
    {
        $this->auth->requireLogin();

        $accountId   = $this->auth->accountId();
        $servers     = $this->serverModel->all();
        $memberships = [];
        $serverStats = [];
        // Pro Server, in dem der Account spielt: Pause-Status (Urlaub/Löschmodus)
        // für den Banner in der Kachel.
        $playerStatus = [];
        // Server mit geplantem Reset, bei dem der eigene Spieler nicht übernommen würde
        $resetWarn = [];
        $rm = null;

        foreach ($servers as $srv) {
            $memberships[$srv['id']] = $this->serverModel->hasMember($srv['id'], $accountId);

            if ($srv['status'] === 'closed') {
                continue;
            }
            try {
                $sdb = Database::named($srv['db_name']);
                $serverStats[$srv['id']] = [
                    'playerCount' => (int) $sdb->fetchValue(
                        "SELECT COUNT(*) FROM players WHERE COALESCE(is_npc, 0) = 0"
                    ),
                    'npcCount'    => (int) $sdb->fetchValue(
                        "SELECT COUNT(*) FROM players WHERE is_npc = 1"
                    ),
                    'playedWt'    => (int) $sdb->fetchValue(
                        "SELECT COUNT(*) FROM tick_log WHERE type='wt'"
                    ),
                    'topPlayers'  => $sdb->fetchAll(
                        "SELECT player_name, points FROM players
                         WHERE COALESCE(is_npc, 0) = 0
                         ORDER BY points DESC, id ASC LIMIT 3"
                    ),
                ];
                // Eigener Player-Status für die Status-Box. Tolerant gegenüber fehlenden Spalten.
                if ($memberships[$srv['id']]) {
                    try {
                        $row = $sdb->fetchOne(
                            "SELECT * FROM players WHERE account_id = ?",
                            [$accountId]
                        );
                        if ($row && (!empty($row['vacation_started_at']) || !empty($row['deletion_at']))) {
                            $playerStatus[$srv['id']] = $row;
                        }
                        if ($row && !empty($srv['battleround_end_at']) && strtotime($srv['battleround_end_at']) > time()) {
                            $rm ??= new RoundManager();
                            $cfg = $rm->serverConfig((int)$srv['id']);
                            $warnDays = (int)($cfg['round_purge_warn_days'] ?? 3);
                            if ($warnDays > 0 && strtotime($srv['battleround_end_at']) - time() <= $warnDays * 86400) {
                                foreach ($rm->purgeCandidates($sdb, $cfg) as $c) {
                                    if ($c['id'] === (int)$row['id'] && $c['reason'] !== 'Löschmodus') {
                                        $resetWarn[$srv['id']] = $srv['battleround_end_at'];
                                    }
                                }
                            }
                        }
                    } catch (\Throwable) {
                        // Spalten fehlen auf altem Server — kein Status
                    }
                }
            } catch (\Throwable $e) {
                // Server-DB nicht erreichbar – Kachel ohne Stats anzeigen
            }
        }

        $account   = $this->auth->account();
        $isAdmin   = $this->auth->isAnyAdmin();
        $auth      = $this->auth;

        require ROOT . '/src/Views/portal/dashboard.php';
    }

    /** Urlaubsmodus aus dem Portal heraus deaktivieren (Mindestlaufzeit 24h). */
    public function cancelVacation(array $params): void
    {
        $this->auth->requireLogin();
        $slug = (string)($params['slug'] ?? '');
        $srv  = $this->serverModel->bySlug($slug);
        if (!$srv) { header('Location: ' . url('/portal')); exit; }

        try {
            $sdb = Database::named($srv['db_name']);
            $row = $sdb->fetchOne(
                "SELECT * FROM players WHERE account_id = ?",
                [$this->auth->accountId()]
            );
            if ($row && !empty($row['vacation_started_at'])) {
                $started = strtotime($row['vacation_started_at']);
                // Urlaub wegen Inaktivität ist sofort beendbar, der manuelle erst nach 24 h
                if (!empty($row['vacation_inactive']) || time() >= $started + 86400) {
                    $sdb->execute(
                        "UPDATE players SET vacation_started_at = NULL, vacation_inactive = 0 WHERE id = ?",
                        [(int)$row['id']]
                    );
                    $_SESSION['portal_success'] = 'Urlaubsmodus deaktiviert.';
                } else {
                    $_SESSION['portal_error'] = 'Urlaubsmodus kann erst ab '
                        . date('d.m.Y H:i', $started + 86400) . ' deaktiviert werden.';
                }
            }
        } catch (\Throwable) {
            $_SESSION['portal_error'] = 'Fehler beim Deaktivieren des Urlaubsmodus.';
        }
        header('Location: ' . url('/portal'));
        exit;
    }

    /** Löschmodus aus dem Portal heraus abbrechen (Mindestlaufzeit 24h). */
    public function cancelDeletion(array $params): void
    {
        $this->auth->requireLogin();
        $slug = (string)($params['slug'] ?? '');
        $srv  = $this->serverModel->bySlug($slug);
        if (!$srv) { header('Location: ' . url('/portal')); exit; }

        try {
            $sdb = Database::named($srv['db_name']);
            $row = $sdb->fetchOne(
                "SELECT id, deletion_at FROM players WHERE account_id = ?",
                [$this->auth->accountId()]
            );
            if ($row && !empty($row['deletion_at'])) {
                $started = strtotime($row['deletion_at']);
                if (time() >= $started + 86400) {
                    $sdb->execute(
                        "UPDATE players SET deletion_at = NULL, deletion_relocated = 0 WHERE id = ?",
                        [(int)$row['id']]
                    );
                    $_SESSION['portal_success'] = 'Löschmodus abgebrochen.';
                } else {
                    $_SESSION['portal_error'] = 'Löschmodus kann erst ab '
                        . date('d.m.Y H:i', $started + 86400) . ' abgebrochen werden.';
                }
            }
        } catch (\Throwable) {
            $_SESSION['portal_error'] = 'Fehler beim Abbrechen des Löschmodus.';
        }
        header('Location: ' . url('/portal'));
        exit;
    }
}
