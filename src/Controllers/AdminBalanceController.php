<?php
declare(strict_types=1);

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;
use DieEwigen\Core\BalanceStats;
use DieEwigen\Core\Database;

/**
 * Tools → Balance: Auswertung echter Kämpfe je Server (Core\BalanceStats).
 * Super-Admin: alle Server, Server-Admin: seine Server.
 *   GET /admin/balance?server=<id>&days=<0|7|30>&who=<all|human|npc>&refresh=1
 */
class AdminBalanceController
{
    private Auth $auth;

    public function __construct()
    {
        $this->auth = new Auth();
    }

    public function index(array $params): void
    {
        $this->auth->requireAdminLevel();
        $portal = Database::portal();
        $servers = $this->auth->isSuperAdmin()
            ? $portal->fetchAll("SELECT id, name, slug, db_name, status FROM servers WHERE status != 'closed' ORDER BY (type = 'production') DESC, sort_order, name")
            : $portal->fetchAll(
                "SELECT DISTINCT s.id, s.name, s.slug, s.db_name, s.status FROM servers s
                   JOIN admin_roles ar ON ar.server_id = s.id AND ar.account_id = ?
                  WHERE ar.role IN ('super_admin','server_admin') AND s.status != 'closed' ORDER BY s.name",
                [(int)$this->auth->accountId()]);
        if (!$servers) {
            http_response_code(403);
            exit('Kein Server zugewiesen.');
        }
        $byId   = array_column($servers, null, 'id');
        $server = $byId[(int)($_GET['server'] ?? 0)] ?? $servers[0];
        $this->auth->requireServerAdmin((int)$server['id']);
        $days   = in_array((int)($_GET['days'] ?? 0), [0, 7, 30], true) ? (int)($_GET['days'] ?? 0) : 0;

        $who    = is_string($_GET['who'] ?? null) && isset(BalanceStats::WHO[$_GET['who']]) ? $_GET['who'] : 'all';

        $error = null; $stats = null;
        try {
            $stats = BalanceStats::get(Database::named($server['db_name']), (int)$server['id'], $days, !empty($_GET['refresh']), $who);
        } catch (\Throwable $e) {
            $error = 'Auswertung fehlgeschlagen: ' . $e->getMessage();
        }
        $names = BalanceStats::unitNames();
        $races = require ROOT . '/config/races.php';
        $auth  = $this->auth;
        require ROOT . '/src/Views/admin/balance.php';
    }
}
