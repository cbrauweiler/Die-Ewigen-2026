<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;
use DieEwigen\Models\Server;

class AdminController
{
    private Auth   $auth;
    private Server $serverModel;

    public function __construct()
    {
        $this->auth        = new Auth();
        $this->serverModel = new Server();
    }

    // -------------------------------------------------------------------------
    // Admin-Dashboard
    // -------------------------------------------------------------------------

    public function dashboard(array $params): void
    {
        // Super-Admins sehen alles, Server-Admins nur ihre zugewiesenen Server
        // (die Navigation zeigt „Server-Admin“ beiden Rollen).
        $this->auth->requireAdminLevel();
        $auth    = $this->auth;
        $isSuper = $auth->isSuperAdmin();
        $servers = $this->serverModel->allForAdmin();
        if (!$isSuper) {
            $servers = array_values(array_filter(
                $servers,
                fn($srv) => $auth->isServerAdmin((int)$srv['id'])
            ));
        }

        require ROOT . '/src/Views/admin/dashboard.php';
    }

    // -------------------------------------------------------------------------
    // Server anlegen
    // -------------------------------------------------------------------------

    public function serverCreate(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $error   = $_SESSION['admin_error'] ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $defaults = require ROOT . '/config/server_defaults.php';
        $auth      = $this->auth;

        require ROOT . '/src/Views/admin/server_create.php';
    }

    public function serverCreatePost(array $params): void
    {
        $this->auth->requireSuperAdmin();

        $rawName = trim($_POST['name'] ?? '');
        // Slug aus Servername generieren: Kleinbuchstaben, nur a-z0-9, Leerzeichen → _
        $autoSlug = preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8','ASCII//TRANSLIT', $rawName)));
        $autoSlug = trim($autoSlug, '_');

        $data = [
            'slug'          => $autoSlug,
            'name'          => $rawName,
            'db_name'       => trim($_POST['db_name'] ?? ''),
            'galaxy_name'   => $_POST['galaxy_name']  ?? '',
            'type'          => $_POST['type']         ?? 'production',
            'status'        => $_POST['status']       ?? 'active',
            'visible'       => isset($_POST['visible'])       ? 1 : 0,
            'ticks_enabled' => isset($_POST['ticks_enabled']) ? 1 : 0,
            'registration'  => $_POST['registration'] ?? 'open',
        ];

        // Config-Werte aus POST sammeln
        $defaults = require ROOT . '/config/server_defaults.php';
        $config   = [];
        foreach (array_keys($defaults) as $key) {
            if (isset($_POST['cfg_' . $key])) {
                $config[$key] = $_POST['cfg_' . $key];
            }
        }

        [$config] = \DieEwigen\Core\ServerLimits::clamp($config);
        $result = $this->serverModel->create($data, $config);

        if ($result['success']) {
            $_SESSION['admin_success'] = "Server '{$data['name']}' erfolgreich angelegt.";
            header('Location: ' . url('/admin'));
        } else {
            $_SESSION['admin_error'] = $result['error'];
            header('Location: ' . url('/admin/server/create'));
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // Spieler-Landing (Server-Auswahl)
    // -------------------------------------------------------------------------

    public function playerLanding(array $params): void
    {
        $this->auth->requireAdminLevel();
        $portal = \DieEwigen\Core\Database::portal();
        $auth   = $this->auth;

        if ($this->auth->isSuperAdmin()) {
            $servers = $this->serverModel->allForAdmin();
        } else {
            $accountId = $this->auth->accountId();
            $servers   = $portal->fetchAll(
                "SELECT s.* FROM servers s
                 JOIN admin_roles ar ON ar.server_id = s.id AND ar.account_id = ?
                 WHERE ar.role IN ('super_admin','server_admin')
                 ORDER BY s.name ASC",
                [$accountId]
            );
        }

        require ROOT . '/src/Views/admin/players_landing.php';
    }

    // -------------------------------------------------------------------------
    // Spielerverwaltung
    // -------------------------------------------------------------------------

    public function serverPlayers(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireServerAdmin($server['id']);

        $db = \DieEwigen\Core\Database::named($server['db_name']);
        $players = $db->fetchAll(
            "SELECT p.id, p.player_name, p.race, p.points, p.rank_label,
                    sec.number AS sector_num, sys.system_number
             FROM players p
             LEFT JOIN systems sys ON sys.player_id = p.id
             LEFT JOIN sectors sec ON sec.id = sys.sector_id
             WHERE COALESCE(p.is_npc, 0) = 0
             ORDER BY p.player_name ASC"
        );

        $error   = $_SESSION['admin_error']   ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/server_players.php';
    }

    public function tradeAudit(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireServerAdmin($server['id']);

        $db = \DieEwigen\Core\Database::named($server['db_name']);

        $filterPid = isset($_GET['pid']) ? (int)$_GET['pid'] : 0;
        $filterEvt = $_GET['event'] ?? '';

        $where = []; $bind = [];
        if ($filterPid > 0) {
            $where[] = "(o.player_id = ? OR o.accepted_by = ? OR l.actor_id = ?)";
            $bind[] = $filterPid; $bind[] = $filterPid; $bind[] = $filterPid;
        }
        if (in_array($filterEvt, ['created','accepted','cancelled','expired','tax_paid','penalty_paid'], true)) {
            $where[] = "l.event = ?"; $bind[] = $filterEvt;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $logs = [];
        try {
            $logs = $db->fetchAll(
                "SELECT l.*, o.offer_type, o.offer_data, o.offer_value,
                        o.want_type, o.want_data, o.want_value,
                        o.player_id AS seller_id, o.accepted_by AS buyer_id,
                        o.status AS offer_status, o.restricted_race,
                        ps.player_name AS seller_name,
                        pb.player_name AS buyer_name,
                        pa.player_name AS actor_name
                 FROM trade_log l
                 LEFT JOIN trade_offers o ON o.id  = l.offer_id
                 LEFT JOIN players ps     ON ps.id = o.player_id
                 LEFT JOIN players pb     ON pb.id = o.accepted_by
                 LEFT JOIN players pa     ON pa.id = l.actor_id
                 {$whereSql}
                 ORDER BY l.created_at DESC
                 LIMIT 500",
                $bind
            );
        } catch (\Throwable $e) {
            // trade_log existiert evtl. noch nicht
        }

        $playerOpts = $db->fetchAll(
            "SELECT id, player_name FROM players WHERE COALESCE(is_npc,0)=0 ORDER BY player_name"
        );

        $error   = $_SESSION['admin_error']   ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/trade_audit.php';
    }

    public function serverPlayerEdit(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireServerAdmin($server['id']);

        $db     = \DieEwigen\Core\Database::named($server['db_name']);
        $portal = \DieEwigen\Core\Database::portal();
        $pid    = (int)$params['pid'];

        $player = $db->fetchOne(
            "SELECT p.*, sec.number AS sector_num, sys.system_number
             FROM players p
             LEFT JOIN systems sys ON sys.player_id = p.id
             LEFT JOIN sectors sec ON sec.id = sys.sector_id
             WHERE p.id = ?", [$pid]
        );
        if (!$player) { http_response_code(404); return; }

        $resources  = $db->fetchOne("SELECT * FROM resources WHERE player_id=?", [$pid]) ?? [];
        $collectors = (int)($db->fetchValue("SELECT COALESCE(quantity,0) FROM collectors WHERE player_id=?", [$pid]) ?? 0);
        $agents     = (int)($db->fetchValue("SELECT quantity FROM intel_agents WHERE player_id=?", [$pid]) ?? 0);
        $probes     = (int)($db->fetchValue("SELECT quantity FROM intel_probes WHERE player_id=?", [$pid]) ?? 0);

        $race         = $player['race'];
        $loadCategory = function (string $cat) use ($portal, $race): array {
            $rows = $portal->fetchAll(
                "SELECT `key`, general_name, race_names FROM techtree_items
                 WHERE category=? AND active=1 ORDER BY sort_order",
                [$cat]
            );
            foreach ($rows as &$row) {
                $names = json_decode($row['race_names'] ?? '{}', true) ?: [];
                $row['general_name'] = !empty($names[$race]) ? $names[$race] : $row['general_name'];
                unset($row['race_names']);
            }
            return $rows;
        };
        $ttShips     = $loadCategory('ships');
        $ttDefenses  = $loadCategory('defenses');
        // Sektorgebäude haben jetzt eine eigene Kategorie und tauchen hier
        // nicht mehr auf — Spieler können sie ohnehin nicht bauen.
        $ttBuildings = $loadCategory('buildings');
        $ttResearch  = $loadCategory('research');

        $ships     = array_column($db->fetchAll("SELECT ship_type,     quantity FROM ships     WHERE player_id=?", [$pid]), 'quantity',  'ship_type');
        $defenses  = array_column($db->fetchAll("SELECT defense_type,  quantity FROM defenses  WHERE player_id=?", [$pid]), 'quantity',  'defense_type');
        $buildings = array_column($db->fetchAll("SELECT building_type, level    FROM buildings WHERE player_id=?", [$pid]), 'level',     'building_type');
        $research  = array_column($db->fetchAll("SELECT research_type, level    FROM research  WHERE player_id=?", [$pid]), 'level',     'research_type');

        $fleets = $db->fetchAll(
            "SELECT f.*, tp.player_name AS target_name,
                    sec_t.number AS target_sector, sys_t.system_number AS target_system
             FROM fleets f
             LEFT JOIN players tp ON tp.id = f.target_player_id
             LEFT JOIN systems sys_t ON sys_t.player_id = tp.id
             LEFT JOIN sectors sec_t ON sec_t.id = sys_t.sector_id
             WHERE f.player_id=? ORDER BY f.slot_number", [$pid]
        );

        $error   = $_SESSION['admin_error']   ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/server_player_edit.php';
    }

    public function serverPlayerSave(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireServerAdmin($server['id']);

        $db      = \DieEwigen\Core\Database::named($server['db_name']);
        $pid     = (int)$params['pid'];
        $section = $_POST['section'] ?? '';

        if (!$db->fetchOne("SELECT id FROM players WHERE id=?", [$pid])) {
            http_response_code(404); return;
        }

        switch ($section) {
            case 'overview':
                $races = ['eternal','ishtar','ktharr','ztahara'];
                $race  = in_array($_POST['race'] ?? '', $races) ? $_POST['race'] : 'eternal';
                $db->update('players', [
                    'player_name' => mb_substr(trim($_POST['player_name'] ?? ''), 0, 32),
                    'race'        => $race,
                    'rank_label'  => mb_substr(trim($_POST['rank_label'] ?? ''), 0, 64),
                    'points'      => max(0, (int)($_POST['points'] ?? 0)),
                ], 'id=?', [$pid]);
                break;

            case 'resources':
                $db->execute(
                    "INSERT INTO resources (player_id, multiplex, dyharra, iradium, eternium, tronic)
                     VALUES (?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE
                         multiplex=VALUES(multiplex), dyharra=VALUES(dyharra),
                         iradium=VALUES(iradium),     eternium=VALUES(eternium), tronic=VALUES(tronic)",
                    [$pid,
                     max(0, (float)($_POST['multiplex'] ?? 0)),
                     max(0, (float)($_POST['dyharra']   ?? 0)),
                     max(0, (float)($_POST['iradium']   ?? 0)),
                     max(0, (float)($_POST['eternium']  ?? 0)),
                     max(0, (int)  ($_POST['tronic']    ?? 0)),
                    ]
                );
                $db->execute(
                    "INSERT INTO collectors (player_id, quantity) VALUES (?,?)
                     ON DUPLICATE KEY UPDATE quantity=VALUES(quantity)",
                    [$pid, max(0, (int)($_POST['collectors'] ?? 0))]
                );
                // Geheimdienst-Bestand (Agenten auf Mission sind darin nicht enthalten)
                foreach (['agents' => 'intel_agents', 'probes' => 'intel_probes'] as $field => $table) {
                    if (!isset($_POST[$field])) continue;
                    $db->execute(
                        "INSERT INTO {$table} (player_id, quantity) VALUES (?,?)
                         ON DUPLICATE KEY UPDATE quantity=VALUES(quantity)",
                        [$pid, max(0, (int)$_POST[$field])]
                    );
                }
                if (isset($_POST['war_artifacts'])) {
                    try {
                        $db->execute("UPDATE players SET war_artifacts = ? WHERE id = ?", [max(0, (int)$_POST['war_artifacts']), $pid]);
                    } catch (\Throwable $e) {
                        $_SESSION['admin_error'] = 'Kriegsartefakte nicht gespeichert – Migration 2026-12-13_war_artifacts fehlt.';
                    }
                }
                break;

            case 'ships':
            case 'defenses':
                $table = $section === 'ships' ? 'ships' : 'defenses';
                $col   = $section === 'ships' ? 'ship_type' : 'defense_type';
                foreach (($_POST[$section] ?? []) as $type => $qty) {
                    $type = preg_replace('/[^a-z0-9_]/', '', (string)$type);
                    $qty  = max(0, (int)$qty);
                    if (!$type) continue;
                    if ($qty > 0) {
                        $db->execute(
                            "INSERT INTO {$table} (player_id, {$col}, quantity) VALUES (?,?,?)
                             ON DUPLICATE KEY UPDATE quantity=VALUES(quantity)",
                            [$pid, $type, $qty]
                        );
                    } else {
                        $db->execute("DELETE FROM {$table} WHERE player_id=? AND {$col}=?", [$pid, $type]);
                    }
                }
                // Schiffe auch den Flotten zuordnen (Differenz → Heimatflotte), sonst
                // zählen sie nur im Bestand und tauchen im Militär nicht auf
                if ($section === 'ships') \DieEwigen\Core\FleetSync::reconcile($db, $pid);
                break;

            case 'buildings':
            case 'research':
                $table = $section;
                $col   = $section === 'buildings' ? 'building_type' : 'research_type';
                // Sektorgebäude-Keys nicht für Spieler zulassen (gehören dem Sektor).
                $sectorKeys = [];
                if ($section === 'buildings') {
                    $sectorKeys = array_column(\DieEwigen\Core\Database::portal()->fetchAll(
                        "SELECT `key` FROM techtree_items WHERE category='sector_buildings'"
                    ), 'key');
                    $sectorKeys = array_flip($sectorKeys);
                }
                foreach (($_POST[$section] ?? []) as $type => $level) {
                    $type  = preg_replace('/[^a-z0-9_]/', '', (string)$type);
                    $level = max(0, (int)$level);
                    if (!$type) continue;
                    if ($section === 'buildings' && isset($sectorKeys[$type])) continue;
                    if ($level > 0) {
                        $db->execute(
                            "INSERT INTO {$table} (player_id, {$col}, level) VALUES (?,?,?)
                             ON DUPLICATE KEY UPDATE level=VALUES(level)",
                            [$pid, $type, $level]
                        );
                    } else {
                        $db->execute("DELETE FROM {$table} WHERE player_id=? AND {$col}=?", [$pid, $type]);
                    }
                }
                break;
        }

        $_SESSION['admin_success'] = 'Gespeichert.';
        header('Location: ' . url("/admin/server/{$server['id']}/player/{$pid}?tab={$section}")); exit;
    }

    /**
     * Massenaktion: Ressourcen/Kollektoren addieren, Gebäude/Forschungen
     * gesamt freischalten. Wirkt auf alle echten Spieler (keine NPCs).
     */
    public function serverPlayersBulk(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireServerAdmin($server['id']);

        $db     = \DieEwigen\Core\Database::named($server['db_name']);
        $portal = \DieEwigen\Core\Database::portal();

        $playerIds = array_column(
            $db->fetchAll("SELECT id FROM players WHERE COALESCE(is_npc,0)=0"),
            'id'
        );
        if (empty($playerIds)) {
            $_SESSION['admin_error'] = 'Keine Spieler vorhanden.';
            header('Location: ' . url("/admin/server/{$server['id']}/players")); exit;
        }

        $colAdd = max(0, (int)($_POST['add_collectors'] ?? 0));
        $resAdd = [
            'multiplex' => max(0, (float)($_POST['add_multiplex'] ?? 0)),
            'dyharra'   => max(0, (float)($_POST['add_dyharra']   ?? 0)),
            'iradium'   => max(0, (float)($_POST['add_iradium']   ?? 0)),
            'eternium'  => max(0, (float)($_POST['add_eternium']  ?? 0)),
            'tronic'    => max(0, (int)  ($_POST['add_tronic']    ?? 0)),
        ];
        $resSum          = array_sum($resAdd);
        $unlockBuildings = !empty($_POST['unlock_buildings']);
        $unlockResearch  = !empty($_POST['unlock_research']);

        if ($colAdd === 0 && $resSum == 0 && !$unlockBuildings && !$unlockResearch) {
            $_SESSION['admin_error'] = 'Nichts ausgewählt.';
            header('Location: ' . url("/admin/server/{$server['id']}/players")); exit;
        }

        // Sektorgebäude gehören dem Sektor, nicht dem Spieler → nur 'buildings'.
        $bldKeys = $unlockBuildings ? array_column($portal->fetchAll(
            "SELECT `key` FROM techtree_items WHERE category='buildings' AND active=1"
        ), 'key') : [];
        $resKeys = $unlockResearch ? array_column($portal->fetchAll(
            "SELECT `key` FROM techtree_items WHERE category='research' AND active=1"
        ), 'key') : [];

        $db->beginTransaction();
        try {
            foreach ($playerIds as $pid) {
                if ($colAdd > 0) {
                    $db->execute(
                        "INSERT INTO collectors (player_id, quantity) VALUES (?, ?)
                         ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)",
                        [$pid, $colAdd]
                    );
                }
                if ($resSum > 0) {
                    $db->execute(
                        "INSERT INTO resources (player_id, multiplex, dyharra, iradium, eternium, tronic)
                         VALUES (?,?,?,?,?,?)
                         ON DUPLICATE KEY UPDATE
                            multiplex = multiplex + VALUES(multiplex),
                            dyharra   = dyharra   + VALUES(dyharra),
                            iradium   = iradium   + VALUES(iradium),
                            eternium  = eternium  + VALUES(eternium),
                            tronic    = tronic    + VALUES(tronic)",
                        [$pid, $resAdd['multiplex'], $resAdd['dyharra'],
                               $resAdd['iradium'],   $resAdd['eternium'], $resAdd['tronic']]
                    );
                }
                foreach ($bldKeys as $key) {
                    $db->execute(
                        "INSERT INTO buildings (player_id, building_type, level) VALUES (?, ?, 1)
                         ON DUPLICATE KEY UPDATE level = GREATEST(level, 1)",
                        [$pid, $key]
                    );
                }
                foreach ($resKeys as $key) {
                    $db->execute(
                        "INSERT INTO research (player_id, research_type, level) VALUES (?, ?, 1)
                         ON DUPLICATE KEY UPDATE level = GREATEST(level, 1)",
                        [$pid, $key]
                    );
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            $_SESSION['admin_error'] = 'Fehler: ' . $e->getMessage();
            header('Location: ' . url("/admin/server/{$server['id']}/players")); exit;
        }

        $bits = [];
        if ($colAdd > 0)      $bits[] = "+{$colAdd} Kollektoren";
        if ($resSum > 0)      $bits[] = 'Ressourcen +';
        if ($unlockBuildings) $bits[] = count($bldKeys) . ' Gebäude freigeschaltet';
        if ($unlockResearch)  $bits[] = count($resKeys) . ' Forschungen freigeschaltet';
        $_SESSION['admin_success'] = implode(', ', $bits) . ' für ' . count($playerIds) . ' Spieler.';
        header('Location: ' . url("/admin/server/{$server['id']}/players")); exit;
    }

    // -------------------------------------------------------------------------
    // Sektoradministration
    // -------------------------------------------------------------------------

    public function sectorLanding(array $params): void
    {
        $this->auth->requireAdminLevel();
        $portal = \DieEwigen\Core\Database::portal();
        $auth   = $this->auth;

        if ($this->auth->isSuperAdmin()) {
            $servers = $this->serverModel->allForAdmin();
        } else {
            $accountId = $this->auth->accountId();
            $servers   = $portal->fetchAll(
                "SELECT s.* FROM servers s
                 JOIN admin_roles ar ON ar.server_id = s.id AND ar.account_id = ?
                 WHERE ar.role IN ('super_admin','server_admin')
                 ORDER BY s.name ASC",
                [$accountId]
            );
        }

        require ROOT . '/src/Views/admin/sectors_landing.php';
    }

    public function serverSectors(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireServerAdmin($server['id']);

        $db = \DieEwigen\Core\Database::named($server['db_name']);
        $sectors = $db->fetchAll(
            "SELECT s.*,
                    pc.player_name AS commander_name,
                    pb.player_name AS bk_name,
                    (SELECT COUNT(*) FROM sector_buildings sb WHERE sb.sector_id = s.id) AS building_count
             FROM sectors s
             LEFT JOIN players pc ON pc.id = s.commander_id
             LEFT JOIN players pb ON pb.id = s.base_commander_id
             ORDER BY s.number ASC"
        );

        $error   = $_SESSION['admin_error']   ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/server_sectors.php';
    }

    public function serverSectorEdit(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireServerAdmin($server['id']);

        $db     = \DieEwigen\Core\Database::named($server['db_name']);
        $portal = \DieEwigen\Core\Database::portal();
        $sid    = (int)$params['sid'];

        $sector = $db->fetchOne("SELECT * FROM sectors WHERE id = ?", [$sid]);
        if (!$sector) { http_response_code(404); return; }

        $resources = $db->fetchOne("SELECT * FROM sector_resources WHERE sector_id = ?", [$sid])
                     ?? ['multiplex'=>0,'dyharra'=>0,'iradium'=>0,'eternium'=>0,'tronic'=>0];

        $built = array_flip(array_column(
            $db->fetchAll("SELECT building_key FROM sector_buildings WHERE sector_id = ?", [$sid]),
            'building_key'
        ));

        $sectorBuildings = $portal->fetchAll(
            "SELECT `key`, general_name FROM techtree_items
             WHERE category='sector_buildings' AND active=1
             ORDER BY sort_order"
        );

        // Spielerliste des Sektors für SK-/BK-Auswahl
        $sectorPlayers = $db->fetchAll(
            "SELECT id, player_name FROM players
             WHERE sector_id = ? AND COALESCE(is_npc,0)=0
             ORDER BY player_name ASC",
            [$sid]
        );

        $error   = $_SESSION['admin_error']   ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/server_sector_edit.php';
    }

    public function serverSectorSave(array $params): void
    {
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireServerAdmin($server['id']);

        $db     = \DieEwigen\Core\Database::named($server['db_name']);
        $portal = \DieEwigen\Core\Database::portal();
        $sid    = (int)$params['sid'];
        $section = $_POST['section'] ?? '';

        if (!$db->fetchOne("SELECT id FROM sectors WHERE id = ?", [$sid])) {
            http_response_code(404); return;
        }

        switch ($section) {
            case 'overview':
                $name = mb_substr(trim($_POST['sector_name'] ?? ''), 0, 64);
                $tax  = max(0, min(10, (int)($_POST['tax_pct'] ?? 0)));
                $sk   = (int)($_POST['commander_id'] ?? 0)      ?: null;
                $bk   = (int)($_POST['base_commander_id'] ?? 0) ?: null;
                // SK und BK müssen Spieler im Sektor sein, sonst wird auf NULL gesetzt.
                foreach (['sk' => &$sk, 'bk' => &$bk] as $_ => &$cand) {
                    if ($cand !== null) {
                        $exists = $db->fetchValue(
                            "SELECT 1 FROM players WHERE id = ? AND sector_id = ?",
                            [$cand, $sid]
                        );
                        if (!$exists) $cand = null;
                    }
                }
                unset($cand);
                $db->update('sectors', [
                    'sector_name'       => $name !== '' ? $name : null,
                    'tax_pct'           => $tax,
                    'commander_id'      => $sk,
                    'base_commander_id' => $bk,
                ], 'id = ?', [$sid]);
                break;

            case 'buildings':
                $valid = array_flip(array_column($portal->fetchAll(
                    "SELECT `key` FROM techtree_items
                     WHERE category='sector_buildings' AND active=1"
                ), 'key'));
                foreach (($_POST['buildings'] ?? []) as $key => $built) {
                    $key = preg_replace('/[^a-z0-9_]/', '', (string)$key);
                    if (!$key || !isset($valid[$key])) continue;
                    if ((int)$built === 1) {
                        $db->execute(
                            "INSERT IGNORE INTO sector_buildings (sector_id, building_key) VALUES (?, ?)",
                            [$sid, $key]
                        );
                    } else {
                        $db->execute(
                            "DELETE FROM sector_buildings WHERE sector_id = ? AND building_key = ?",
                            [$sid, $key]
                        );
                    }
                }
                break;

            case 'resources':
                $db->execute(
                    "INSERT INTO sector_resources (sector_id, multiplex, dyharra, iradium, eternium, tronic)
                     VALUES (?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE
                         multiplex=VALUES(multiplex), dyharra=VALUES(dyharra),
                         iradium=VALUES(iradium),     eternium=VALUES(eternium), tronic=VALUES(tronic)",
                    [$sid,
                     max(0, (float)($_POST['multiplex'] ?? 0)),
                     max(0, (float)($_POST['dyharra']   ?? 0)),
                     max(0, (float)($_POST['iradium']   ?? 0)),
                     max(0, (float)($_POST['eternium']  ?? 0)),
                     max(0, (int)  ($_POST['tronic']    ?? 0)),
                    ]
                );
                break;
        }

        $_SESSION['admin_success'] = 'Gespeichert.';
        header('Location: ' . url("/admin/server/{$server['id']}/sector/{$sid}?tab={$section}")); exit;
    }

    // -------------------------------------------------------------------------
    // Server bearbeiten
    // -------------------------------------------------------------------------

    /** Server → Log: Protokoll der Cron-Läufe (WT/KT/NPC/Umzug), filterbar, plus Lücken in der Tick-Folge. */
    /** Botschutz: „Auffällige Spieler“ (Regeln in Core\BotGuard). */
    public function serverBots(array $params): void
    {
        $server = $this->serverModel->byId((int) $params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireServerAdmin($server['id']);
        $config = $this->serverModel->config($server['id']);
        $sdb    = \DieEwigen\Core\Database::named($server['db_name']);
        $days   = max(1, min(60, (int)($_GET['days'] ?? 14)));
        $rows   = \DieEwigen\Core\BotGuard::overview($sdb, $config, $days);
        $botCfg = \DieEwigen\Core\BotGuard::cfg($config);
        $flash  = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_success']);
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/server_bots.php';
    }

    /** Botschutz: Prüfung von Hand auslösen oder offene Prüfung aufheben. */
    public function serverBotsPost(array $params): void
    {
        $server = $this->serverModel->byId((int) $params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireServerAdmin($server['id']);
        \DieEwigen\Core\Csrf::verifyOrFail();
        $sdb = \DieEwigen\Core\Database::named($server['db_name']);
        \DieEwigen\Core\BotGuard::ensureTable($sdb);
        $pid = (int)($_POST['player_id'] ?? 0);
        if ($pid > 0 && ($_POST['do'] ?? '') === 'challenge') {
            \DieEwigen\Core\BotGuard::challenge($sdb, $pid, 'admin', 'von ' . ($this->auth->username() ?? 'Admin'));
            $_SESSION['admin_success'] = 'Prüfung ausgelöst – erscheint beim nächsten Seitenaufruf des Spielers.';
        } elseif ($pid > 0 && ($_POST['do'] ?? '') === 'dismiss') {
            \DieEwigen\Core\BotGuard::dismiss($sdb, $pid);
            $_SESSION['admin_success'] = 'Offene Prüfung aufgehoben.';
        }
        header('Location: ' . url('/admin/server/' . $server['id'] . '/bots')); exit;
    }

    public function serverLogs(array $params): void
    {
        $server = $this->serverModel->byId((int) $params['id']);
        if (!$server) { http_response_code(404); return; }
        $this->auth->requireServerAdmin($server['id']);

        $portal = \DieEwigen\Core\Database::portal();
        \DieEwigen\Core\TickLog::ensureTables($portal);
        $config = $this->serverModel->config($server['id']);

        $f = [
            'type'   => array_key_exists($_GET['type'] ?? '', \DieEwigen\Core\TickLog::TYPES) ? $_GET['type'] : '',
            'status' => $_GET['status'] ?? '',
            'from'   => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : '',
            'to'     => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : '',
            'q'      => trim((string)($_GET['q'] ?? '')),
        ];
        if ($f['status'] !== 'problems' && !array_key_exists($f['status'], \DieEwigen\Core\TickLog::STATUS)) $f['status'] = '';

        $where = ['server_id IN (?, 0)'];
        $args  = [$server['id']];
        if ($f['type'] !== '')   { $where[] = 'type = ?'; $args[] = $f['type']; }
        if ($f['status'] === 'problems') $where[] = "status IN ('warning','error','skipped')";
        elseif ($f['status'] !== '') { $where[] = 'status = ?'; $args[] = $f['status']; }
        if ($f['from'] !== '')   { $where[] = 'started_at >= ?'; $args[] = $f['from'] . ' 00:00:00'; }
        if ($f['to'] !== '')     { $where[] = 'started_at <= ?'; $args[] = $f['to'] . ' 23:59:59'; }
        if ($f['q'] !== '')      { $where[] = '(message LIKE ? OR output LIKE ?)'; $args[] = '%' . $f['q'] . '%'; $args[] = '%' . $f['q'] . '%'; }
        $sqlWhere = implode(' AND ', $where);

        $perPage = 50;
        $total   = (int)$portal->fetchValue("SELECT COUNT(*) FROM tick_runs WHERE {$sqlWhere}", $args);
        $pages   = max(1, (int)ceil($total / $perPage));
        $page    = min($pages, max(1, (int)($_GET['page'] ?? 1)));
        $runs    = $portal->fetchAll(
            "SELECT * FROM tick_runs WHERE {$sqlWhere} ORDER BY started_at DESC, id DESC LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage),
            $args
        );

        // Kennzahlen der letzten 24 h
        $since = date('Y-m-d H:i:s', time() - 86400);
        $stats = [];
        foreach ($portal->fetchAll(
            "SELECT type, status, COUNT(*) AS n, MAX(started_at) AS last FROM tick_runs
             WHERE server_id IN (?, 0) AND started_at >= ? GROUP BY type, status", [$server['id'], $since]) as $r) {
            $stats[$r['type']][$r['status']] = (int)$r['n'];
            $stats[$r['type']]['last'] = max($stats[$r['type']]['last'] ?? '', $r['last']);
        }

        // Lücken in der Tick-Folge (Server-DB tick_log): Abstand > 1,5 × Intervall
        $gaps = [];
        try {
            $sdb = \DieEwigen\Core\Database::named($server['db_name']);
            foreach (['wt' => (int)($config['wt_interval'] ?? 60), 'kt' => (int)($config['kt_interval'] ?? 3)] as $t => $iv) {
                $prev = null;
                foreach ($sdb->fetchAll(
                    "SELECT tick_number, executed_at FROM tick_log WHERE type = ? AND executed_at >= ? ORDER BY executed_at, id",
                    [$t, $since]) as $row) {
                    $ts = strtotime($row['executed_at']);
                    if ($prev !== null && $ts - $prev['ts'] > max(1, $iv) * 60 * 1.5) {
                        $gaps[] = ['type' => $t, 'from' => $prev['at'], 'to' => $row['executed_at'], 'tick' => (int)$row['tick_number'],
                                   'minutes' => (int)round(($ts - $prev['ts']) / 60), 'missed' => max(1, (int)round(($ts - $prev['ts']) / 60 / max(1, $iv)) - 1)];
                    }
                    $prev = ['ts' => $ts, 'at' => $row['executed_at']];
                }
            }
            usort($gaps, fn($a, $b) => strcmp($b['to'], $a['to']));
        } catch (\Throwable) {
        }

        $auth = $this->auth;
        require ROOT . '/src/Views/admin/server_logs.php';
    }

    public function serverEdit(array $params): void
    {
        $server = $this->serverModel->byId((int) $params['id']);
        if (!$server) { http_response_code(404); return; }

        $this->auth->requireServerAdmin($server['id']);

        $config  = $this->serverModel->config($server['id']);
        $error   = $_SESSION['admin_error'] ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $defaults = require ROOT . '/config/server_defaults.php';

        $auth      = $this->auth;

        // Vorschau: wer beim nächsten Rundenreset nicht übernommen wird
        $purgePreview = [];
        try {
            $rm = new \DieEwigen\Core\RoundManager();
            $purgePreview = $rm->purgeCandidates(\DieEwigen\Core\Database::named($server['db_name']), $rm->serverConfig((int)$server['id']));
        } catch (\Throwable) {}

        require ROOT . '/src/Views/admin/server_edit.php';
    }

    public function serverEditPost(array $params): void
    {
        $server = $this->serverModel->byId((int) $params['id']);
        if (!$server) { http_response_code(404); return; }

        $this->auth->requireServerAdmin($server['id']);

        // Meta-Daten
        $this->serverModel->updateMeta($server['id'], [
            'name'          => $_POST['name']         ?? $server['name'],
            'galaxy_name'   => $_POST['galaxy_name']  ?? $server['galaxy_name'],
            'type'          => $_POST['type']         ?? $server['type'],
            'status'        => $_POST['status']       ?? $server['status'],
            'visible'       => isset($_POST['visible'])       ? 1 : 0,
            'ticks_enabled' => isset($_POST['ticks_enabled']) ? 1 : 0,
            'registration'  => $_POST['registration'] ?? $server['registration'],
        ]);

        // Config
        $defaults = require ROOT . '/config/server_defaults.php';
        $config   = [];
        foreach (array_keys($defaults) as $key) {
            if (isset($_POST['cfg_' . $key])) {
                $config[$key] = $_POST['cfg_' . $key];
            }
        }
        [$config, $limitNotes] = \DieEwigen\Core\ServerLimits::clamp($config, $this->serverModel->config($server['id']));
        $this->serverModel->updateConfig($server['id'], $config);

        $_SESSION['admin_success'] = 'Server aktualisiert.' . ($limitNotes ? ' ' . implode(' ', $limitNotes) : '');
        header('Location: ' . url('/admin/server/' . $server['id'] . '/edit'));
        exit;
    }

    // -------------------------------------------------------------------------
    // Server-Reihenfolge (Drag & Drop im Dashboard, je Typ getrennt)
    // -------------------------------------------------------------------------

    public function serverOrder(array $params): void
    {
        $this->auth->requireSuperAdmin();
        \DieEwigen\Core\Csrf::verifyOrFail();
        header('Content-Type: application/json; charset=utf-8');
        $type = (string)($_POST['type'] ?? '');
        $ids  = array_map('intval', explode(',', (string)($_POST['ids'] ?? '')));
        if (!in_array($type, ['production', 'dev'], true) || !$this->serverModel->saveOrder($type, $ids)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Reihenfolge ungültig – bitte Seite neu laden.']);
            return;
        }
        echo json_encode(['ok' => true]);
    }

    // -------------------------------------------------------------------------
    // Server-Feld per Klick umschalten
    // -------------------------------------------------------------------------

    public function serverToggle(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $server = $this->serverModel->byId((int)$params['id']);
        if (!$server) { http_response_code(404); return; }

        switch ($params['field'] ?? '') {
            case 'status':
                $next = match($server['status']) {
                    'active'      => 'maintenance',
                    'maintenance' => 'closed',
                    default       => 'active',
                };
                $this->serverModel->updateMeta($server['id'], ['status' => $next]);
                break;
            case 'registration':
                $next = match($server['registration']) {
                    'open'   => 'invite',
                    'invite' => 'closed',
                    default  => 'open',
                };
                $this->serverModel->updateMeta($server['id'], ['registration' => $next]);
                break;
            case 'ticks':
                $this->serverModel->updateMeta($server['id'], [
                    'ticks_enabled' => ($server['ticks_enabled'] ?? 1) ? 0 : 1,
                ]);
                break;
        }
        header('Location: ' . url('/admin')); exit;
    }

    // -------------------------------------------------------------------------
    // Server löschen
    // -------------------------------------------------------------------------

    public function serverDelete(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $result = $this->serverModel->delete((int)$params['id']);
        if ($result['success']) {
            $_SESSION['admin_success'] = 'Server wurde gelöscht.';
        } else {
            $_SESSION['admin_error'] = $result['error'];
        }
        header('Location: ' . url('/admin')); exit;
    }

    // -------------------------------------------------------------------------
    // DEV-Server Reset
    // -------------------------------------------------------------------------

    public function serverReset(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $result = $this->serverModel->reset((int) $params['id']);
        if ($result['success']) {
            $_SESSION['admin_success'] = 'Server wurde zurückgesetzt.';
        } else {
            $_SESSION['admin_error'] = $result['error'];
        }
        header('Location: ' . url('/admin'));
        exit;
    }

    // -------------------------------------------------------------------------
    // Admin-Rollen verwalten (Super-Admin only)
    // -------------------------------------------------------------------------

    public function admins(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $db      = \DieEwigen\Core\Database::portal();
        $admins  = $db->fetchAll(
            "SELECT ar.*, a.username, s.name AS server_name
             FROM admin_roles ar
             JOIN accounts a ON a.id = ar.account_id
             LEFT JOIN servers s ON s.id = ar.server_id
             ORDER BY ar.role, a.username"
        );
        $servers = $this->serverModel->all(true);
        $error   = $_SESSION['admin_error'] ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);
        $auth      = $this->auth;

        require ROOT . '/src/Views/admin/admins.php';
    }

    /** Benutzernamen-Vorschläge für „Rolle vergeben“ (JSON, max. 10; Präfix zuerst). */
    public function adminSuggest(array $params): void
    {
        $this->auth->requireSuperAdmin();
        session_write_close();
        $q = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 32));
        $names = [];
        if ($q !== '') {
            $like = addcslashes($q, '\\%_');
            $names = array_column(\DieEwigen\Core\Database::portal()->fetchAll(
                "SELECT username FROM accounts WHERE username LIKE ?
                 ORDER BY (username LIKE ?) DESC, username LIMIT 10",
                ['%' . $like . '%', $like . '%']
            ), 'username');
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['names' => $names], JSON_UNESCAPED_UNICODE);
    }

    public function adminGrantPost(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $db        = \DieEwigen\Core\Database::portal();
        $username  = trim($_POST['username'] ?? '');
        $role      = $_POST['role'] ?? '';
        $serverId  = !empty($_POST['server_id']) ? (int) $_POST['server_id'] : null;

        $validRoles = ['super_admin', 'server_admin', 'supporter'];
        if (!in_array($role, $validRoles)) {
            $_SESSION['admin_error'] = 'Ungültige Rolle.';
        } elseif (in_array($role, ['server_admin', 'supporter']) && !$serverId) {
            $_SESSION['admin_error'] = 'Server-Auswahl erforderlich.';
        } else {
            $account = $db->fetchOne("SELECT id FROM accounts WHERE username = ?", [$username]);
            if (!$account) {
                $_SESSION['admin_error'] = "Benutzer '$username' nicht gefunden.";
            } else {
                $db->insert('admin_roles', [
                    'account_id' => $account['id'],
                    'role'       => $role,
                    'server_id'  => $serverId,
                    'granted_by' => $this->auth->accountId(),
                    'granted_at' => date('Y-m-d H:i:s'),
                ]);
                $_SESSION['admin_success'] = "Rolle vergeben.";
            }
        }
        header('Location: ' . url('/admin/admins'));
        exit;
    }

    public function adminRevokePost(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $db = \DieEwigen\Core\Database::portal();
        $db->execute("DELETE FROM admin_roles WHERE id = ?", [(int) $params['id']]);
        $_SESSION['admin_success'] = 'Rolle entzogen.';
        header('Location: ' . url('/admin/admins'));
        exit;
    }

    public function combatSimulator(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $auth = $this->auth;
        require ROOT . '/src/Views/admin/combat_simulator.php';
    }

    // -------------------------------------------------------------------------
    // Kristallpalast-Ankündigungen
    // -------------------------------------------------------------------------

    public function announcements(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $db = \DieEwigen\Core\Database::portal();

        $announcements = $db->fetchAll(
            "SELECT a.*, ac.username AS author, s.name AS server_name
             FROM announcements a
             LEFT JOIN accounts ac ON ac.id = a.account_id
             LEFT JOIN servers s ON s.id = a.server_id
             ORDER BY a.is_pinned DESC, a.created_at DESC"
        );
        $servers = $db->fetchAll("SELECT id, name FROM servers ORDER BY name ASC");

        $editItem = null;
        if (!empty($params['id'])) {
            $editItem = $db->fetchOne("SELECT * FROM announcements WHERE id=?", [(int)$params['id']]);
        }

        $error   = $_SESSION['admin_error']   ?? null;
        $success = $_SESSION['admin_success'] ?? null;
        unset($_SESSION['admin_error'], $_SESSION['admin_success']);

        $auth = $this->auth;
        require ROOT . '/src/Views/admin/announcements.php';
    }

    public function announcementSave(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $db = \DieEwigen\Core\Database::portal();

        $id       = (int)($_POST['id'] ?? 0);
        $rawSrv   = $_POST['server_id'] ?? '';
        $serverId = ($rawSrv === '' || $rawSrv === '0') ? null : (int)$rawSrv;
        $subject  = mb_substr(trim($_POST['subject'] ?? ''), 0, 255);
        $body     = trim($_POST['body'] ?? '');
        $isPinned = isset($_POST['is_pinned']) ? 1 : 0;

        if ($subject === '' || $body === '') {
            $_SESSION['admin_error'] = 'Betreff und Text sind Pflichtfelder.';
            $back = $id > 0 ? url('/admin/announcements/'.$id.'/edit') : url('/admin/announcements');
            header('Location: ' . $back); exit;
        }

        if ($id > 0) {
            $db->update('announcements', [
                'server_id' => $serverId,
                'subject'   => $subject,
                'body'      => $body,
                'is_pinned' => $isPinned,
            ], 'id = ?', [$id]);
            $_SESSION['admin_success'] = 'Ankündigung aktualisiert.';
        } else {
            $db->insert('announcements', [
                'server_id'  => $serverId,
                'account_id' => $_SESSION['account_id'] ?? null,
                'subject'    => $subject,
                'body'       => $body,
                'is_pinned'  => $isPinned,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $_SESSION['admin_success'] = 'Ankündigung erstellt.';
        }

        header('Location: ' . url('/admin/announcements')); exit;
    }

    public function announcementDelete(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $db = \DieEwigen\Core\Database::portal();
        $db->execute("DELETE FROM announcements WHERE id=?", [(int)$params['id']]);
        $_SESSION['admin_success'] = 'Ankündigung gelöscht.';
        header('Location: ' . url('/admin/announcements')); exit;
    }

    // -------------------------------------------------------------------------
    // Battleround / Rundenreset (pro Server)
    // -------------------------------------------------------------------------

    /** Battleround sofort starten — Werte aus dem Form, sticky in server_config. */
    public function battleroundStart(array $params): void
    {
        $serverId = (int)$params['id'];
        $this->auth->requireServerAdmin($serverId);

        $opts = [
            'multiplex'       => max(0, (int)($_POST['multiplex']  ?? 0)),
            'dyharra'         => max(0, (int)($_POST['dyharra']    ?? 0)),
            'iradium'         => max(0, (int)($_POST['iradium']    ?? 0)),
            'eternium'        => max(0, (int)($_POST['eternium']   ?? 0)),
            'tronic'          => max(0, (int)($_POST['tronic']     ?? 0)),
            'collectors'      => max(0, (int)($_POST['collectors'] ?? 0)),
            'include_npc'     => isset($_POST['include_npc']),
            'include_sector1' => isset($_POST['include_sector1']),
        ];

        // Sticky in server_config schreiben — der Cron-Auto-Trigger liest hier.
        $portal = \DieEwigen\Core\Database::portal();
        $cfgMap = [
            'battleround_multiplex'       => $opts['multiplex'],
            'battleround_dyharra'         => $opts['dyharra'],
            'battleround_iradium'         => $opts['iradium'],
            'battleround_eternium'        => $opts['eternium'],
            'battleround_tronic'          => $opts['tronic'],
            'battleround_collectors'      => $opts['collectors'],
            'battleround_include_npc'     => $opts['include_npc']     ? 1 : 0,
            'battleround_include_sector1' => $opts['include_sector1'] ? 1 : 0,
        ];
        foreach ($cfgMap as $key => $val) {
            $portal->execute(
                "INSERT INTO server_config (server_id, config_key, config_value)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)",
                [$serverId, $key, (string)$val]
            );
        }

        try {
            (new \DieEwigen\Core\RoundManager())->startBattleround($serverId, $opts);
            $_SESSION['admin_success'] = 'Battleround gestartet.';
        } catch (\Throwable $e) {
            $_SESSION['admin_error'] = 'Battleround-Start fehlgeschlagen: '.$e->getMessage();
        }
        header('Location: ' . url('/admin/server/'.$serverId.'/edit')); exit;
    }

    /**
     * Battleround-Zeitplan abbrechen (Start/Ende löschen, kein Reset).
     * Ein geplanter Rundenstart (Tab „Allgemein“) bleibt bestehen.
     */
    public function battleroundCancel(array $params): void
    {
        $serverId = (int)$params['id'];
        $this->auth->requireServerAdmin($serverId);
        \DieEwigen\Core\Database::portal()->execute(
            "UPDATE servers
                SET battleround_start_at = NULL,
                    battleround_end_at = NULL
              WHERE id = ?",
            [$serverId]
        );
        $_SESSION['admin_success'] = 'Battleround-Zeitplan abgebrochen.';
        header('Location: ' . url('/admin/server/'.$serverId.'/edit#tab-battleround')); exit;
    }

    /** Battleround-Zeitplan setzen (Battleround-Ende + Auto-Reset, Auto-After-Hours). */
    public function battleroundSchedule(array $params): void
    {
        $serverId = (int)$params['id'];
        $this->auth->requireServerAdmin($serverId);
        $server   = $this->serverModel->byId($serverId);
        if (!$server) { http_response_code(404); return; }

        $endAt   = self::parseDateTime($_POST['battleround_end_at'] ?? '');
        $hours   = (int)($_POST['auto_battleround_hours_after_end'] ?? 0);
        $hours   = $hours > 0 ? $hours : null;
        $nextAt  = $server['next_round_start_at'] ?? null;

        // Geplante neue Runde muss min. 1h nach Battleround-Ende liegen
        if ($endAt && $nextAt && strtotime($nextAt) < strtotime($endAt) + 3600) {
            $_SESSION['admin_error'] = 'Battleround-Ende muss mindestens eine Stunde vor dem geplanten Start der neuen Runde liegen ('
                . date('d.m.Y H:i', strtotime($nextAt)) . ' – Tab „Allgemein“).';
            header('Location: ' . url('/admin/server/'.$serverId.'/edit#tab-battleround')); exit;
        }

        \DieEwigen\Core\Database::portal()->execute(
            "UPDATE servers
                SET battleround_end_at = ?,
                    auto_battleround_hours_after_end = ?
              WHERE id = ?",
            [$endAt, $hours, $serverId]
        );
        $_SESSION['admin_success'] = 'Battleround-Zeitplan gespeichert.';
        header('Location: ' . url('/admin/server/'.$serverId.'/edit#tab-battleround')); exit;
    }

    /** Start der neuen Runde planen (oder Plan entfernen). Der Cron startet sie zum Zeitpunkt. */
    public function roundSchedule(array $params): void
    {
        $serverId = (int)$params['id'];
        $this->auth->requireServerAdmin($serverId);
        $server   = $this->serverModel->byId($serverId);
        if (!$server) { http_response_code(404); return; }
        $back = url('/admin/server/'.$serverId.'/edit#tab-general');

        if (isset($_POST['clear'])) {
            \DieEwigen\Core\Database::portal()->execute(
                "UPDATE servers SET next_round_start_at = NULL WHERE id = ?", [$serverId]
            );
            $_SESSION['admin_success'] = 'Geplanter Rundenstart entfernt.';
            header('Location: ' . $back); exit;
        }

        $nextAt = self::parseDateTime($_POST['next_round_start_at'] ?? '');
        if (!$nextAt) {
            $_SESSION['admin_error'] = 'Bitte Datum und Uhrzeit für den Rundenstart angeben.';
            header('Location: ' . $back); exit;
        }
        if (strtotime($nextAt) <= time()) {
            $_SESSION['admin_error'] = 'Der Rundenstart muss in der Zukunft liegen – für sofort „Neue Runde jetzt starten“ verwenden.';
            header('Location: ' . $back); exit;
        }
        $endAt = $server['battleround_end_at'] ?? null;
        if ($endAt && strtotime($nextAt) < strtotime($endAt) + 3600) {
            $_SESSION['admin_error'] = 'Der Rundenstart muss mindestens eine Stunde nach dem geplanten Battleround-Ende ('
                . date('d.m.Y H:i', strtotime($endAt)) . ') liegen.';
            header('Location: ' . $back); exit;
        }

        \DieEwigen\Core\Database::portal()->execute(
            "UPDATE servers SET next_round_start_at = ? WHERE id = ?", [$nextAt, $serverId]
        );
        $_SESSION['admin_success'] = 'Rundenstart geplant für ' . date('d.m.Y H:i', strtotime($nextAt)) . '.';
        header('Location: ' . $back); exit;
    }

    /** Rundenreset jetzt durchführen — Slug-Confirm Pflicht. */
    public function roundResetNow(array $params): void
    {
        $serverId = (int)$params['id'];
        $this->auth->requireServerAdmin($serverId);
        $server   = $this->serverModel->byId($serverId);
        if (!$server) { http_response_code(404); return; }

        $confirm = trim($_POST['confirm_slug'] ?? '');
        if ($confirm !== $server['slug']) {
            $_SESSION['admin_error'] = 'Bestätigung fehlerhaft — Server-Slug exakt eintippen.';
            header('Location: ' . url('/admin/server/'.$serverId.'/edit#tab-general')); exit;
        }

        try {
            (new \DieEwigen\Core\RoundManager())->endRoundAndReset($serverId);
            $_SESSION['admin_success'] = 'Rundenreset durchgeführt — alle Spieler in Sektor 1 zurückgesetzt.';
        } catch (\Throwable $e) {
            $_SESSION['admin_error'] = 'Rundenreset fehlgeschlagen: '.$e->getMessage();
        }
        header('Location: ' . url('/admin/server/'.$serverId.'/edit#tab-general')); exit;
    }

    /** Neue Runde direkt starten (Ticks an, kein automatischer Zeitplan). */
    public function roundStartNow(array $params): void
    {
        $serverId = (int)$params['id'];
        $this->auth->requireServerAdmin($serverId);
        try {
            (new \DieEwigen\Core\RoundManager())->startNewRound($serverId);
            $_SESSION['admin_success'] = 'Neue Runde gestartet — alle Spieler in Sektor 1, Ticks laufen.';
        } catch (\Throwable $e) {
            $_SESSION['admin_error'] = 'Start fehlgeschlagen: '.$e->getMessage();
        }
        header('Location: ' . url('/admin/server/'.$serverId.'/edit#tab-general')); exit;
    }

    /** datetime-local Input → MySQL DATETIME oder NULL. */
    private static function parseDateTime(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') return null;
        $ts = strtotime($raw);
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }
}
