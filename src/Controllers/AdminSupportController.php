<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;
use DieEwigen\Core\Database;
use DieEwigen\Models\Server;

class AdminSupportController
{
    private Auth   $auth;
    private Server $serverModel;

    public function __construct()
    {
        $this->auth        = new Auth();
        $this->serverModel = new Server();
    }

    // ── Server-Auswahl / Dashboard ────────────────────────────────────────────
    public function dashboard(array $params): void
    {
        $this->auth->requireLogin();
        if (!$this->auth->isAdminLevel() && !$this->auth->isAnySupporter()) {
            header('Location: ' . url('/portal')); exit;
        }

        $portal = Database::portal();
        $auth   = $this->auth;

        if ($this->auth->isSuperAdmin()) {
            $servers = $this->serverModel->allForAdmin();
        } else {
            $accountId = $this->auth->accountId();
            $servers   = $portal->fetchAll(
                "SELECT s.* FROM servers s
                 JOIN admin_roles ar ON ar.server_id = s.id AND ar.account_id = ?
                 WHERE ar.role IN ('supporter','server_admin')
                 ORDER BY s.name ASC",
                [$accountId]
            );
        }

        require ROOT . '/src/Views/admin/support_dashboard.php';
    }

    // ── Spielerliste eines Servers ─────────────────────────────────────────────
    public function playerList(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireSupporter($server['id']);

        $db     = Database::named($server['db_name']);
        $search = trim($_GET['q'] ?? '');
        $auth   = $this->auth;

        $where  = "COALESCE(p.is_npc, 0) = 0";
        $args   = [];
        if ($search !== '') {
            $where .= " AND p.player_name LIKE ?";
            $args[] = '%' . $search . '%';
        }

        // Spalten vacation_started_at/deletion_at können auf älteren Servern fehlen –
        // mit COALESCE(NULL) per Subquery wäre overkill, daher tolerant über try/catch.
        try {
            $players = $db->fetchAll(
                "SELECT p.id, p.player_name, p.race, p.points, p.rank_label,
                        p.hyperfunk_banned_until, p.vacation_until,
                        p.vacation_started_at, p.deletion_at,
                        sec.number AS sector_num, sys.system_number
                 FROM players p
                 LEFT JOIN systems sys ON sys.player_id = p.id
                 LEFT JOIN sectors sec ON sec.id = sys.sector_id
                 WHERE {$where}
                 ORDER BY p.player_name ASC",
                $args
            );
        } catch (\Throwable) {
            $players = $db->fetchAll(
                "SELECT p.id, p.player_name, p.race, p.points, p.rank_label,
                        p.hyperfunk_banned_until, p.vacation_until,
                        sec.number AS sector_num, sys.system_number
                 FROM players p
                 LEFT JOIN systems sys ON sys.player_id = p.id
                 LEFT JOIN sectors sec ON sec.id = sys.sector_id
                 WHERE {$where}
                 ORDER BY p.player_name ASC",
                $args
            );
        }

        require ROOT . '/src/Views/admin/support_player_list.php';
    }

    // ── Spieler-Detailansicht ─────────────────────────────────────────────────
    public function playerView(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireSupporter($server['id']);

        $db  = Database::named($server['db_name']);
        $pid = (int)$params['pid'];

        $player = $db->fetchOne(
            "SELECT p.*, sec.number AS sector_num, sys.system_number
             FROM players p
             LEFT JOIN systems sys ON sys.player_id = p.id
             LEFT JOIN sectors sec ON sec.id = sys.sector_id
             WHERE p.id = ?", [$pid]
        );
        if (!$player) { http_response_code(404); return; }

        // Aktive Sanktionen aus Portal-DB
        $portal    = Database::portal();
        $sanctions = $portal->fetchAll(
            "SELECT s.*, a.username AS by_username
             FROM sanctions s
             LEFT JOIN accounts a ON a.id = s.sanctioned_by
             WHERE s.server_id = ? AND s.player_id = ? AND s.lifted_at IS NULL
               AND (s.ends_at IS NULL OR s.ends_at > NOW())
             ORDER BY s.created_at DESC",
            [$server['id'], $pid]
        );

        // Hyperfunk-Nachrichten (letzte 50 gesendete) – inkl. soft-deleted für Supporter
        $messages = $db->fetchAll(
            "SELECT h.id, h.subject, h.body, h.sent_at, h.folder, h.deleted_at,
                    rp.player_name AS receiver_name
             FROM hyperfunk h
             LEFT JOIN players rp ON rp.id = h.receiver_id
             WHERE h.sender_id = ? AND h.folder NOT IN ('sector','alliance')
             ORDER BY h.sent_at DESC LIMIT 50",
            [$pid]
        );

        // System-Nachrichten (letzte 50 empfangene) – inkl. soft-deleted
        $systemMessages = [];
        try {
            $systemMessages = $db->fetchAll(
                "SELECT id, type, subject, body, sent_at, is_read, deleted_at
                 FROM messages WHERE player_id = ?
                 ORDER BY sent_at DESC LIMIT 50",
                [$pid]
            );
        } catch (\Throwable $e) {
            // Spalte deleted_at noch nicht migriert
        }

        // Login-Historie aus Portal-DB account_log
        $loginHistory = [];
        $accountId    = (int)($player['account_id'] ?? 0);
        if ($accountId > 0) {
            try {
                $loginHistory = $portal->fetchAll(
                    "SELECT action, ip_address, user_agent, created_at
                     FROM account_log
                     WHERE account_id = ? AND action IN ('login','logout')
                     ORDER BY created_at DESC LIMIT 20",
                    [$accountId]
                );
            } catch (\Throwable $e) {
                // account_log noch nicht migriert
            }
        }

        // Aktionsprotokoll (letzte 50 Aktionen des Spielers)
        $actionLog = [];
        try {
            $actionLog = $db->fetchAll(
                "SELECT action, details, ip_address, user_agent, created_at
                 FROM action_log WHERE player_id = ?
                 ORDER BY created_at DESC LIMIT 50",
                [$pid]
            );
        } catch (\Throwable $e) {
            // action_log noch nicht migriert
        }

        // Onlinezeiten (wie Statistikseite) + Botschutz-Analyse
        $config     = $this->serverModel->config($server['id']);
        $botCfg     = \DieEwigen\Core\BotGuard::cfg($config);
        $activity   = [];
        $botMetrics = [];
        $botChecks  = [];
        $longDays   = [];
        try { $activity = \DieEwigen\Core\PlayerStats::activity($db, $pid); } catch (\Throwable) {}
        $botMetrics = \DieEwigen\Core\BotGuard::metrics($db, $pid, 7);
        $botChecks  = \DieEwigen\Core\BotGuard::checks($db, $pid, 30);
        if ($botCfg['hours'] > 0) $longDays = \DieEwigen\Core\BotGuard::longDays($db, $pid, $botCfg['hours']);

        $error   = $_SESSION['admin_error']   ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $auth = $this->auth;

        require ROOT . '/src/Views/admin/support_player.php';
    }

    // ── Sanktion ausstellen ────────────────────────────────────────────────────
    public function sanctionPost(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireSupporter($server['id']);

        $db     = Database::named($server['db_name']);
        $portal = Database::portal();
        $pid    = (int)$params['pid'];

        $player = $db->fetchOne("SELECT * FROM players WHERE id = ?", [$pid]);
        if (!$player) { http_response_code(404); return; }

        $type     = $_POST['type']     ?? '';
        $reason   = trim($_POST['reason'] ?? '');
        $duration = max(1, (int)($_POST['duration'] ?? 24));
        $unit     = $_POST['unit'] ?? 'hours';

        if (!in_array($type, ['hyperfunk_ban', 'vacation'])) {
            $_SESSION['admin_error'] = 'Unbekannter Sanktionstyp.';
            header('Location: ' . url("/admin/support/{$server['id']}/player/{$pid}")); exit;
        }

        // Endzeitpunkt berechnen
        $interval = match($unit) {
            'days'  => $duration * 24 * 3600,
            'weeks' => $duration * 7 * 24 * 3600,
            default => $duration * 3600,
        };
        $endsAt = date('Y-m-d H:i:s', time() + $interval);

        // Sanktion in Portal-DB speichern
        $accountId = $this->auth->accountId();

        $portal->insert('sanctions', [
            'account_id'    => (int)($player['account_id'] ?? 0),
            'server_id'     => $server['id'],
            'player_id'     => $pid,
            'sanctioned_by' => $accountId,
            'type'          => $type,
            'reason'        => $reason,
            'starts_at'     => date('Y-m-d H:i:s'),
            'ends_at'       => $endsAt,
        ]);

        // Sanktions-Flag direkt am Spieler setzen
        if ($type === 'hyperfunk_ban') {
            $db->execute(
                "UPDATE players SET hyperfunk_banned_until = ? WHERE id = ?",
                [$endsAt, $pid]
            );
        } elseif ($type === 'vacation') {
            $db->execute(
                "UPDATE players SET vacation_until = ? WHERE id = ?",
                [$endsAt, $pid]
            );
            // Flotten des Spielers zurückrufen (ausgehende)
            $db->execute(
                "UPDATE fleets SET status='returning', mission='return',
                      target_player_id=NULL, arrives_in_ticks=GREATEST(1, ticks_total - arrives_in_ticks)
                 WHERE player_id = ? AND status = 'outbound'",
                [$pid]
            );
            // Eingehende Flotten anderer Spieler zurückrufen
            $db->execute(
                "UPDATE fleets SET status='returning', mission='return',
                      target_player_id=NULL, arrives_in_ticks=GREATEST(1, ticks_total - arrives_in_ticks)
                 WHERE target_player_id = ? AND status = 'outbound'",
                [$pid]
            );
        }

        $unitLabel = match($unit) {
            'days'  => 'Tag(e)',
            'weeks' => 'Woche(n)',
            default => 'Stunde(n)',
        };
        $_SESSION['admin_success'] = "Sanktion gesetzt: {$type} für {$duration} {$unitLabel} bis " . date('d.m.Y H:i', strtotime($endsAt)) . '.';
        header('Location: ' . url("/admin/support/{$server['id']}/player/{$pid}")); exit;
    }

    // ── Sanktion aufheben ─────────────────────────────────────────────────────
    public function liftSanction(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireSupporter($server['id']);

        $portal     = Database::portal();
        $db         = Database::named($server['db_name']);
        $pid        = (int)$params['pid'];
        $sanctionId = (int)$params['sid'];

        $sanction = $portal->fetchOne(
            "SELECT * FROM sanctions WHERE id = ? AND server_id = ? AND player_id = ?",
            [$sanctionId, $server['id'], $pid]
        );
        if (!$sanction) { http_response_code(404); return; }

        $portal->execute(
            "UPDATE sanctions SET lifted_at = NOW() WHERE id = ?",
            [$sanctionId]
        );

        // Flag direkt am Spieler entfernen
        if ($sanction['type'] === 'hyperfunk_ban') {
            $db->execute("UPDATE players SET hyperfunk_banned_until = NULL WHERE id = ?", [$pid]);
        } elseif ($sanction['type'] === 'vacation') {
            $db->execute("UPDATE players SET vacation_until = NULL WHERE id = ?", [$pid]);
        }

        $_SESSION['admin_success'] = 'Sanktion aufgehoben.';
        header('Location: ' . url("/admin/support/{$server['id']}/player/{$pid}")); exit;
    }

    /**
     * Manuell aktivierten Urlaubs- oder Löschmodus eines Spielers beenden.
     * Umgeht die normale 24h-Mindestlaufzeit (Supporter-Privileg).
     */
    public function clearPause(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireSupporter($server['id']);

        $db   = Database::named($server['db_name']);
        $pid  = (int)$params['pid'];
        $kind = $_POST['kind'] ?? '';

        $player = $db->fetchOne("SELECT id, vacation_started_at, deletion_at FROM players WHERE id = ?", [$pid]);
        if (!$player) { http_response_code(404); return; }

        if ($kind === 'vacation') {
            if (empty($player['vacation_started_at'])) {
                $_SESSION['admin_error'] = 'Spieler ist nicht im manuellen Urlaubsmodus.';
            } else {
                $db->execute(
                    "UPDATE players SET vacation_started_at = NULL WHERE id = ?", [$pid]
                );
                \DieEwigen\Core\ActionLog::player(
                    $server['slug'] ?? '', $pid, 'support_clear_vacation',
                    ['by_account_id' => $this->auth->accountId()]
                );
                $_SESSION['admin_success'] = 'Urlaubsmodus durch Supporter beendet.';
            }
        } elseif ($kind === 'deletion') {
            if (empty($player['deletion_at'])) {
                $_SESSION['admin_error'] = 'Spieler ist nicht im Löschmodus.';
            } else {
                $db->execute(
                    "UPDATE players SET deletion_at = NULL, deletion_relocated = 0 WHERE id = ?", [$pid]
                );
                \DieEwigen\Core\ActionLog::player(
                    $server['slug'] ?? '', $pid, 'support_clear_deletion',
                    ['by_account_id' => $this->auth->accountId()]
                );
                $_SESSION['admin_success'] = 'Löschmodus durch Supporter abgebrochen.';
            }
        } else {
            $_SESSION['admin_error'] = 'Unbekannter Modus.';
        }

        header('Location: ' . url("/admin/support/{$server['id']}/player/{$pid}")); exit;
    }
}
