<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Database;

use DieEwigen\Core\Auth;
use DieEwigen\Models\Server;
use DieEwigen\Models\Player;

/**
 * GameController – Basis für alle Spielseiten
 * Alle game/* Routen laufen durch diesen Controller.
 */
class GameController
{
    protected Auth   $auth;
    protected Server $serverModel;
    protected array  $server;
    protected array  $serverCfg;
    protected array  $raceConfig;
    protected Player $playerModel;
    protected array  $player;
    protected string $slug;

    public function __construct()
    {
        $this->auth        = new Auth();
        $this->serverModel = new Server();
    }

    /**
     * Gemeinsame Initialisierung: Auth prüfen, Server laden, Spieler laden
     */
    protected function init(string $slug): bool
    {
        $this->auth->requireLogin();

        $this->slug   = $slug;
        $this->server = $this->serverModel->bySlug($slug) ?? [];

        if (!$this->server || $this->server['status'] === 'closed') {
            $this->error404();
            return false;
        }

        $this->serverCfg  = $this->serverModel->config($this->server['id']);
        $allRaces         = require ROOT . '/config/races.php';
        $this->playerModel = new Player($slug);

        $player = $this->playerModel->byAccountId($this->auth->accountId());
        if (!$player) {
            // Spieler hat noch keinen Account auf diesem Server → Join
            header('Location: ' . url('/game/' . $slug . '/join'));
            exit;
        }

        $this->player    = $player;
        $this->raceConfig = $allRaces[$player['race']] ?? $allRaces['eternal'];

        // Auto-Migration: einmal pro PHP-Prozess die optionalen Spalten sicherstellen.
        $this->ensurePlayerColumns($slug);

        // Pause-Sperre: bei aktivem Urlaubs- oder Löschmodus darf der Server nicht
        // betreten werden. Abbrechen geht ausschließlich über die Server-Kachel im Portal.
        // Urlaub wegen Inaktivität (vom WT gesetzt) endet sofort, sobald der Spieler den Server betritt
        if (!empty($player['vacation_started_at']) && !empty($player['vacation_inactive']) && empty($player['deletion_at'])) {
            try {
                \DieEwigen\Core\Database::server($slug)->execute(
                    "UPDATE players SET vacation_started_at = NULL, vacation_inactive = 0 WHERE id = ?", [$player['id']]
                );
                $player['vacation_started_at'] = null;
                $player['vacation_inactive']   = 0;
                $this->player = $player;
                $_SESSION['game_success'] = 'Willkommen zurück! Der Urlaubsmodus wegen Inaktivität wurde beendet. '
                    . 'Dein System liegt jetzt in Sektor 1.';
            } catch (\Throwable) {}
        }
        $isPaused = !empty($player['vacation_started_at']) || !empty($player['deletion_at']);
        if ($isPaused) {
            $_SESSION['portal_error'] = !empty($player['deletion_at'])
                ? 'Server gesperrt: Löschmodus aktiv. Abbrechen über die Server-Kachel im Portal.'
                : 'Server gesperrt: Urlaubsmodus aktiv. Abbrechen über die Server-Kachel im Portal.';
            header('Location: ' . url('/portal'));
            exit;
        }

        // Online-Tracking: last_active bei jedem Request setzen.
        try {
            \DieEwigen\Core\Database::server($slug)->execute(
                "UPDATE players SET last_active = NOW() WHERE id = ?",
                [$player['id']]
            );
        } catch (\Throwable) {}

        return true;
    }

    /** Eingehende und ausgehende Angriffsflotten zurückrufen, sobald der Spieler
     *  in einen pausierten Modus (Urlaub/Löschmodus) wechselt. Identisches
     *  Pattern wie beim Support-Sanktionen-Vacation. */
    private function recallFleetsForPause(\DieEwigen\Core\Database $db, int $pid): void
    {
        try {
            $db->execute(
                "UPDATE fleets SET status='returning', mission='return',
                        target_player_id=NULL,
                        arrives_in_ticks=GREATEST(1, ticks_total - arrives_in_ticks)
                 WHERE player_id = ? AND status = 'outbound'",
                [$pid]
            );
            $db->execute(
                "UPDATE fleets SET status='returning', mission='return',
                        target_player_id=NULL,
                        arrives_in_ticks=GREATEST(1, ticks_total - arrives_in_ticks)
                 WHERE target_player_id = ? AND status = 'outbound'",
                [$pid]
            );
        } catch (\Throwable) {}
    }

    /** Stellt sicher, dass optionale Spalten in players existieren. Cached pro Slug. */
    private static array $migratedSlugs = [];
    private function ensurePlayerColumns(string $slug): void
    {
        if (isset(self::$migratedSlugs[$slug])) return;
        self::$migratedSlugs[$slug] = true;
        $db = \DieEwigen\Core\Database::server($slug);
        $statements = [
            "ALTER TABLE players ADD COLUMN IF NOT EXISTS last_active DATETIME DEFAULT NULL",
            "ALTER TABLE players ADD COLUMN IF NOT EXISTS vacation_until DATETIME DEFAULT NULL",
            "ALTER TABLE players ADD COLUMN IF NOT EXISTS vacation_started_at DATETIME DEFAULT NULL",
            "ALTER TABLE players ADD COLUMN IF NOT EXISTS deletion_at DATETIME DEFAULT NULL",
            "ALTER TABLE players ADD COLUMN IF NOT EXISTS deletion_relocated TINYINT(1) NOT NULL DEFAULT 0",
            "ALTER TABLE players ADD COLUMN IF NOT EXISTS vacation_inactive TINYINT(1) NOT NULL DEFAULT 0",
        ];
        foreach ($statements as $sql) {
            try { $db->execute($sql); } catch (\Throwable) {}
        }
    }

    // -------------------------------------------------------------------------
    // Join (Beitritt zu Server)
    // -------------------------------------------------------------------------

    public function join(array $params): void
    {
        $this->auth->requireLogin();
        $slug   = $params['slug'];
        $server = $this->serverModel->bySlug($slug);

        if (!$server) { $this->error404(); return; }

        $cfg     = $this->serverModel->config($server['id']);
        $allRaces = require ROOT . '/config/races.php';

        // Schon Mitglied?
        $playerModel = new Player($slug);
        if ($playerModel->byAccountId($this->auth->accountId())) {
            header('Location: ' . url('/game/' . $slug));
            exit;
        }

        $error = $_SESSION['game_error'] ?? null;
        unset($_SESSION['game_error']);

        $this->render('join', get_defined_vars());
    }

    public function joinPost(array $params): void
    {
        $this->auth->requireLogin();
        $slug   = $params['slug'];
        $server = $this->serverModel->bySlug($slug);
        if (!$server) { $this->error404(); return; }

        $cfg        = $this->serverModel->config($server['id']);
        $allRaces   = require ROOT . '/config/races.php';
        $race       = $_POST['race'] ?? '';
        $systemName = trim($_POST['system_name'] ?? '');

        if (!isset($allRaces[$race])) {
            $_SESSION['game_error'] = 'Bitte wähle eine gültige Rasse.';
            header('Location: ' . url('/game/' . $slug . '/join'));
            exit;
        }
        if (strlen($systemName) < 2 || strlen($systemName) > 48) {
            $_SESSION['game_error'] = 'Systemname: 2–48 Zeichen.';
            header('Location: ' . url('/game/' . $slug . '/join'));
            exit;
        }

        // Sektor 1 finden (Startsektor)
        $db = \DieEwigen\Core\Database::server($slug);

        // Name darf nicht doppelt vorkommen
        $nameExists = $db->fetchValue(
            "SELECT COUNT(*) FROM players WHERE LOWER(player_name) = LOWER(?)",
            [$systemName]
        );
        if ($nameExists) {
            $_SESSION['game_error'] = 'Dieser Systemname ist bereits vergeben. Bitte wähle einen anderen.';
            header('Location: ' . url('/game/' . $slug . '/join'));
            exit;
        }
        // Alle Sektoren idempotent anlegen. Sektor 1 = "Start Sektor" zählt
        // nicht zur Maximalanzahl an Spielsektoren, daher wird er zusätzlich
        // angelegt (Gesamtsektoren = sector_count + 1).
        $sectorCount = (int)($cfg['sector_count'] ?? 5);
        for ($i = 1; $i <= $sectorCount + 1; $i++) {
            $db->execute(
                "INSERT IGNORE INTO sectors (number, player_count, sector_name)
                 VALUES (?, 0, ?)",
                [$i, $i === 1 ? 'Start Sektor' : null]
            );
        }
        $sector = $db->fetchOne("SELECT * FROM sectors WHERE number = 1");

        // Sektor 1 (Startsektor) hat keine Systembegrenzung – beliebig viele Spieler dürfen joinen.

        $startRes = [
            'multiplex' => (float)($cfg['start_multiplex'] ?? 1000),
            'dyharra'   => (float)($cfg['start_dyharra']   ?? 500),
            'iradium'   => (float)($cfg['start_iradium']   ?? 250),
            'eternium'  => (float)($cfg['start_eternium']  ?? 100),
            'tronic'    => (float)($cfg['start_tronic']    ?? 0),
        ];

        try {
            $playerModel = new Player($slug);
            $playerModel->create(
                $this->auth->accountId(),
                $race,
                $systemName,
                $sector['id'],
                $startRes
            );
            // Portal: server_members
            $this->serverModel->addMember($server['id'], $this->auth->accountId());
        } catch (\Throwable $e) {
            $_SESSION['game_error'] = 'Fehler: ' . $e->getMessage();
            header('Location: ' . url('/game/' . $slug . '/join'));
            exit;
        }

        header('Location: ' . url('/game/' . $slug));
        exit;
    }

    // -------------------------------------------------------------------------
    // Spielseiten
    // -------------------------------------------------------------------------

    public function overview(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page = 'overview';
        $resources   = $this->playerModel->resources($this->player['id']);
        $collectors  = $this->playerModel->collectors($this->player['id']);
        $buildQueue  = $this->playerModel->buildQueue($this->player['id']);
        $allPlayers  = $this->playerModel->allPlayersRanked();
        $total       = count($allPlayers);
        // Rang aus DB (wird per WT gesetzt)
        $myRank      = $this->player['rank_label'] ?? 'Omega';
        // Gespielte Ticks aus tick_log
        $serverDb = \DieEwigen\Core\Database::server($this->slug);
        $playedWt = (int)($serverDb->fetchValue("SELECT COUNT(*) FROM tick_log WHERE type='wt'") ?? 0);
        $playedKt = (int)($serverDb->fetchValue("SELECT COUNT(*) FROM tick_log WHERE type='kt'") ?? 0);

        $this->render('overview', get_defined_vars());
    }

    public function hyperfunk(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page = 'hyperfunk';
        $db   = \DieEwigen\Core\Database::server($this->slug);
        // Alle Spieler im eigenen Sektor für Sektornachricht
        $sectorPlayers = $this->playerModel->sectorPlayers($this->player['sector_id']);
        $error   = $_SESSION['game_error'] ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);
        $this->render('hyperfunk', get_defined_vars());
    }

    public function hyperfunkPost(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db   = \DieEwigen\Core\Database::server($this->slug);
        $type = $_POST['type'] ?? 'player'; // 'player' | 'sector'
        $body = trim($_POST['body'] ?? '');
        $subject = trim($_POST['subject'] ?? 'Hyperfunk');

        if (strlen($body) < 1) {
            $_SESSION['game_error'] = 'Nachricht darf nicht leer sein.';
            header('Location: ' . url('/game/' . $this->slug . '/hyperfunk'));
            exit;
        }

        if ($type === 'sector') {
            // An alle Spieler im Sektor
            $sectorPlayers = $this->playerModel->sectorPlayers($this->player['sector_id']);
            foreach ($sectorPlayers as $sp) {
                if ($sp['id'] === $this->player['id']) continue;
                $db->insert('messages', [
                    'sender_id'   => $this->player['id'],
                    'receiver_id' => $sp['id'],
                    'subject'     => '[Sektor] ' . $subject,
                    'body'        => $body,
                    'sent_at'     => date('Y-m-d H:i:s'),
                ]);
            }
            $_SESSION['game_success'] = 'Sektornachricht gesendet.';
        } else {
            $targetName = trim($_POST['target'] ?? '');
            $target = $db->fetchOne(
                "SELECT p.id FROM players p
                 JOIN systems sys ON sys.player_id = p.id
                 WHERE p.player_name = ? OR p.id = ?",
                [$targetName, (int)$targetName]
            );
            if (!$target) {
                $_SESSION['game_error'] = 'Spieler nicht gefunden.';
                header('Location: ' . url('/game/' . $this->slug . '/hyperfunk'));
                exit;
            }
            $db->insert('messages', [
                'sender_id'   => $this->player['id'],
                'receiver_id' => $target['id'],
                'subject'     => $subject,
                'body'        => $body,
                'sent_at'     => date('Y-m-d H:i:s'),
            ]);
            $_SESSION['game_success'] = 'Nachricht gesendet.';
        }
        header('Location: ' . url('/game/' . $this->slug . '/hyperfunk'));
        exit;
    }

    public function messages(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page = 'messages';
        $this->render('messages', get_defined_vars());
    }

    public function messagesDeleteAll(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db = \DieEwigen\Core\Database::server($this->slug);
        $db->execute(
            "UPDATE messages SET deleted_at = NOW()
             WHERE player_id = ? AND deleted_at IS NULL",
            [$this->player['id']]
        );
        header('Location: ' . url('/game/' . $this->slug . '/messages'));
        exit;
    }

    public function buildings(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page      = 'buildings';
        $buildings = $this->playerModel->buildings($this->player['id']);
        $research  = $this->playerModel->research($this->player['id']);
        $queue     = $this->playerModel->buildQueue($this->player['id']);
        $error     = $_SESSION['game_error']   ?? null;
        $success   = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);
        $this->render('buildings', get_defined_vars());
    }

    public function research(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page      = 'research';
        $buildings = $this->playerModel->buildings($this->player['id']);
        $research  = $this->playerModel->research($this->player['id']);
        $queue     = $this->playerModel->buildQueue($this->player['id']);
        $error     = $_SESSION['game_error']   ?? null;
        $success   = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);
        $this->render('research', get_defined_vars());
    }

    public function resources(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page       = 'resources';
        $db         = \DieEwigen\Core\Database::server($this->slug);
        $buildings  = $this->playerModel->buildings($this->player['id']);
        // Energieverteilung nach den Regeln bereinigen, bevor sie angezeigt wird
        \DieEwigen\Core\Converters::normalize($db, (int)$this->player['id'], $buildings);
        $converters = $this->playerModel->converters($this->player['id']);
        $queue      = $this->playerModel->buildQueue($this->player['id']);
        $research   = $this->playerModel->research($this->player['id']);

        // Sektor-Ressourcenlager (für Sektorgebäude)
        $sectorInfo  = null;
        $sectorStock = ['multiplex'=>0,'dyharra'=>0,'iradium'=>0,'eternium'=>0,'tronic'=>0];
        $sectorId    = (int)($this->player['sector_id'] ?? 0);
        if ($sectorId > 0) {
            $sectorInfo = $db->fetchOne(
                "SELECT id, number, sector_name, commander_id FROM sectors WHERE id = ?",
                [$sectorId]
            );
            try {
                $row = $db->fetchOne("SELECT * FROM sector_resources WHERE sector_id = ?", [$sectorId]);
                if ($row) {
                    foreach ($sectorStock as $k => $_) $sectorStock[$k] = (float)($row[$k] ?? 0);
                }
            } catch (\Throwable $e) {
                // Tabelle noch nicht migriert
                $sectorInfo = null;
            }
        }

        // Sektorartefakte im eigenen Sektor – Effekte für die Ertragsanzeige
        $artifactEffects = [
            'bonus_resource'   => ['multiplex'=>0,'dyharra'=>0,'iradium'=>0,'eternium'=>0,'tronic'=>0],
            'collector_pct'    => 0.0,
            'collector_spawn'  => 0.0,
            'items'            => [], // [['name'=>..., 'effects'=>[...]], ...]
        ];
        if ($sectorId > 0 && !empty($this->serverCfg['artifact_enabled'])) {
            try {
                $arts = $db->fetchAll(
                    "SELECT sa.artifact_key FROM sector_artifacts sa WHERE sa.sector_id = ?",
                    [$sectorId]
                );
                if ($arts) {
                    $keys = array_column($arts, 'artifact_key');
                    $ph   = implode(',', array_fill(0, count($keys), '?'));
                    $defs = \DieEwigen\Core\Database::portal()->fetchAll(
                        "SELECT `key`, general_name, effects FROM techtree_items
                         WHERE category='sector_artifacts' AND active=1 AND `key` IN ({$ph})",
                        $keys
                    );
                    foreach ($defs as $def) {
                        $eff = json_decode($def['effects'] ?? '[]', true) ?: [];
                        $artifactEffects['items'][] = [
                            'name'    => $def['general_name'],
                            'effects' => $eff,
                        ];
                        foreach ($eff as $e) {
                            $type = $e['type'] ?? '';
                            if ($type === 'bonus_resource') {
                                $r = $e['resource'] ?? '';
                                $a = (int)($e['amount'] ?? 0);
                                if (isset($artifactEffects['bonus_resource'][$r]) && $a > 0) {
                                    $artifactEffects['bonus_resource'][$r] += $a;
                                }
                            } elseif ($type === 'collector_output_pct') {
                                $artifactEffects['collector_pct'] += (float)($e['pct'] ?? 0);
                            } elseif ($type === 'collector_spawn') {
                                $artifactEffects['collector_spawn'] += (float)($e['chance'] ?? 0);
                            }
                        }
                    }
                }
            } catch (\Throwable) {}
        }

        $error      = $_SESSION['game_error']   ?? null;
        $success    = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);
        $this->render('resources', get_defined_vars());
    }

    public function trade(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page      = 'trade';
        $db        = \DieEwigen\Core\Database::server($this->slug);
        $resources = $this->playerModel->resources($this->player['id']);
        $myOffers  = $db->fetchAll(
            "SELECT * FROM trade_offers WHERE player_id = ? AND expires_at > NOW() ORDER BY created_at DESC",
            [$this->player['id']]
        );
        $allOffers = $db->fetchAll(
            "SELECT t.*, p.player_name AS seller_system
             FROM trade_offers t
             JOIN players p ON p.id = t.player_id
             JOIN systems sys ON sys.player_id = p.id
             WHERE t.player_id != ? AND t.expires_at > NOW()
             ORDER BY t.created_at DESC",
            [$this->player['id']]
        );
        $error   = $_SESSION['game_error'] ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);
        $this->render('trade', get_defined_vars());
    }

    public function production(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page      = 'production';
        $buildings = $this->playerModel->buildings($this->player['id']);
        $research  = $this->playerModel->research($this->player['id']);
        $resources = $this->playerModel->resources($this->player['id']);
        $ships     = $this->playerModel->ships($this->player['id']);
        $queue     = $this->playerModel->buildQueue($this->player['id']);
        $techtree  = require ROOT . '/config/techtree.php';
        $this->render('production', get_defined_vars());
    }

    public function defense(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page      = 'defense';
        $buildings = $this->playerModel->buildings($this->player['id']);
        $resources = $this->playerModel->resources($this->player['id']);
        $defenses  = $this->playerModel->defenses($this->player['id']);
        $queue     = $this->playerModel->buildQueue($this->player['id']);
        $this->render('defense', get_defined_vars());
    }

    public function military(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page    = 'military';
        $fleets  = $this->playerModel->fleets($this->player['id']);
        $ships   = $this->playerModel->ships($this->player['id']);
        $db      = \DieEwigen\Core\Database::server($this->slug);
        $sectors = $db->fetchAll("SELECT * FROM sectors ORDER BY number");
        $error   = $_SESSION['game_error'] ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);
        $this->render('military', get_defined_vars());
    }

    public function intel(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page    = 'intel';
        $db      = \DieEwigen\Core\Database::server($this->slug);
        $agents  = $this->playerModel->agents($this->player['id']);
        $resources = $this->playerModel->resources($this->player['id']);
        $missions = $db->fetchAll(
            "SELECT im.*, p.player_name AS target_system
             FROM intel_missions im
             LEFT JOIN players tp ON tp.id = im.target_player_id
             LEFT JOIN systems sys ON sys.player_id = tp.id
             WHERE im.player_id = ? AND im.status = 'en_route'
             ORDER BY im.arrives_at ASC",
            [$this->player['id']]
        );
        $probes = $db->fetchAll(
            "SELECT ip.*, p.player_name AS target_system
             FROM intel_probes ip
             LEFT JOIN players tp ON tp.id = ip.target_player_id
             LEFT JOIN systems sys ON sys.player_id = tp.id
             WHERE ip.player_id = ? AND ip.status = 'flying'
             ORDER BY ip.arrives_at ASC",
            [$this->player['id']]
        );
        $queue   = $this->playerModel->buildQueue($this->player['id']);
        $error   = $_SESSION['game_error'] ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);
        $this->render('intel', get_defined_vars());
    }

    public function sector(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page    = 'sector';
        $db      = \DieEwigen\Core\Database::server($this->slug);
        $sectors = $db->fetchAll("SELECT * FROM sectors ORDER BY number");
        // Sektornummer: aus URL-Param, GET ?nr=, oder eigener Sektor
        $sectorNum  = $params['sector'] ?? ($_GET['nr'] ?? null);
        $viewSector = $sectorNum !== null
            ? $db->fetchOne("SELECT * FROM sectors WHERE number = ?", [(int)$sectorNum])
            : $db->fetchOne("SELECT * FROM sectors WHERE id = ?", [$this->player['sector_id']]);
        $allPlayers = $this->playerModel->allPlayersRanked();
        $total      = count($allPlayers);
        $sectorPlayers = $viewSector
            ? $this->playerModel->sectorPlayers($viewSector['id'])
            : [];
        $this->render('sector', get_defined_vars());
    }

    public function sectorStatus(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page = 'sectorstatus';
        $db   = \DieEwigen\Core\Database::server($this->slug);
        $pid  = $this->player['id'];

        // Meine Koordinaten
        $mySys = $db->fetchOne(
            "SELECT sec.number AS sector_num, sys.system_number FROM systems sys
             JOIN sectors sec ON sec.id = sys.sector_id WHERE sys.player_id = ?",
            [$pid]
        );

        // Eingehende Flotten auf mein System
        $incoming = $db->fetchAll(
            "SELECT f.*,
                    p.player_name AS origin_name, p.race AS origin_race,
                    sec_o.number AS origin_sector, sys_o.system_number AS origin_system,
                    am.alliance_id, a.tag AS alliance_tag,
                    tp.player_name AS target_name,
                    sec_t.number AS target_sector, sys_t.system_number AS target_system
             FROM fleets f
             JOIN players p ON p.id = f.player_id
             JOIN systems sys_o ON sys_o.player_id = p.id
             JOIN sectors sec_o ON sec_o.id = sys_o.sector_id
             LEFT JOIN players tp ON tp.id = f.target_player_id
             LEFT JOIN systems sys_t ON sys_t.player_id = tp.id
             LEFT JOIN sectors sec_t ON sec_t.id = sys_t.sector_id
             LEFT JOIN alliance_members am ON am.player_id = p.id
             LEFT JOIN alliances a ON a.id = am.alliance_id
             WHERE f.target_player_id = ? AND f.status IN ('outbound','defending')
             ORDER BY f.arrives_in_ticks ASC",
            [$pid]
        );

        // Aufgeklärte Gegner aus Intel-Reports
        $probeReports = [];
        if (!empty($incoming)) {
            $attackerIds = array_unique(array_column($incoming, 'player_id'));
            $ph = implode(',', array_fill(0, count($attackerIds), '?'));
            $reports = $db->fetchAll(
                "SELECT target_id, data FROM intel_reports WHERE owner_id=? AND target_id IN ({$ph})",
                array_merge([$pid], $attackerIds)
            );
            foreach ($reports as $r) {
                $d = json_decode($r['data'], true);
                if (!empty($d['race'])) $probeReports[$r['target_id']] = $d['race'];
            }
        }

        // Ausgehende Flotten des Spielers
        $outgoing = $db->fetchAll(
            "SELECT f.*,
                    tp.player_name AS target_name, tp.race AS target_race,
                    sec_t.number AS target_sector, sys_t.system_number AS target_system,
                    am.alliance_id AS target_alliance_id, a.tag AS target_alliance_tag,
                    sec_o.number AS origin_sector, sys_o.system_number AS origin_system
             FROM fleets f
             LEFT JOIN players tp ON tp.id = f.target_player_id
             LEFT JOIN systems sys_t ON sys_t.player_id = tp.id
             LEFT JOIN sectors sec_t ON sec_t.id = sys_t.sector_id
             LEFT JOIN alliance_members am ON am.player_id = tp.id
             LEFT JOIN alliances a ON a.id = am.alliance_id
             LEFT JOIN players op ON op.id = f.player_id
             LEFT JOIN systems sys_o ON sys_o.player_id = op.id
             LEFT JOIN sectors sec_o ON sec_o.id = sys_o.sector_id
             WHERE f.player_id = ? AND f.status IN ('outbound','defending','returning')
             ORDER BY f.arrives_in_ticks ASC",
            [$pid]
        );
        // Rückreisezeit = ticks_total (Hinflugzeit), arrives_in_ticks = verbleibend

        // Eingehende Flotten: nur detected=1 zeigen + alle auf Spieler im eigenen Sektor
        // Meinen Sektor ermitteln
        $mySectorId = $this->player['sector_id'];

        // Eingehende an mich: nur detected
        // Eingehende an Sektorkollegen: nur detected (Ziel hat entdeckt, ich sehe es auch)
        $incoming = $db->fetchAll(
            "SELECT f.*,
                    p.player_name AS origin_name, p.race AS origin_race,
                    sec_o.number AS origin_sector, sys_o.system_number AS origin_system,
                    am.alliance_id, a.tag AS alliance_tag,
                    tp.player_name AS target_name, ta.tag AS target_alliance_tag,
                    sec_t.number AS target_sector, sys_t.system_number AS target_system
             FROM fleets f
             JOIN players p ON p.id = f.player_id
             JOIN systems sys_o ON sys_o.player_id = p.id
             JOIN sectors sec_o ON sec_o.id = sys_o.sector_id
             JOIN players tp ON tp.id = f.target_player_id
             JOIN systems sys_t ON sys_t.player_id = tp.id
             JOIN sectors sec_t ON sec_t.id = sys_t.sector_id
             LEFT JOIN alliance_members am ON am.player_id = p.id
             LEFT JOIN alliances a ON a.id = am.alliance_id
             LEFT JOIN alliance_members tam ON tam.player_id = tp.id
             LEFT JOIN alliances ta ON ta.id = tam.alliance_id
             WHERE tp.sector_id = ? AND f.status IN ('outbound','defending')
               AND f.detected = 1
             ORDER BY f.arrives_in_ticks ASC",
            [$mySectorId]
        );

        $detectRate = 0; // für Anzeige in View
        $myResearch = $db->fetchAll("SELECT research_type FROM research WHERE player_id=?", [$pid]);
        $myResSet   = array_flip(array_column($myResearch, 'research_type'));
        if (isset($myResSet['neutronenscanner']))    $detectRate = 1.00;
        elseif (isset($myResSet['tachyonscanner']))  $detectRate = 0.66;
        elseif (isset($myResSet['weltraumscanner'])) $detectRate = 0.33;

        $allRaces = require ROOT . '/config/races.php';

        // Sektorflotten: ein-/ausgehend für den eigenen Sektor.
        // try/catch schützt ältere Server ohne sector_fleets-Tabelle.
        $sectorFleetsIncoming = $sectorFleetsOutgoing = [];
        try {
            $sectorFleetsIncoming = $db->fetchAll(
                "SELECT sf.*,
                        os.number AS origin_number, os.sector_name AS origin_name,
                        ts.number AS target_number, ts.sector_name AS target_name
                 FROM sector_fleets sf
                 JOIN sectors os ON os.id = sf.origin_sector_id
                 JOIN sectors ts ON ts.id = sf.target_sector_id
                 WHERE sf.target_sector_id = ? AND sf.status = 'outbound'
                 ORDER BY sf.ticks_remaining ASC",
                [$mySectorId]
            );
            $sectorFleetsOutgoing = $db->fetchAll(
                "SELECT sf.*,
                        os.number AS origin_number, os.sector_name AS origin_name,
                        ts.number AS target_number, ts.sector_name AS target_name
                 FROM sector_fleets sf
                 JOIN sectors os ON os.id = sf.origin_sector_id
                 JOIN sectors ts ON ts.id = sf.target_sector_id
                 WHERE sf.origin_sector_id = ?
                 ORDER BY sf.launched_at DESC",
                [$mySectorId]
            );
        } catch (\Throwable) {}

        $this->render('sector_status', get_defined_vars());
    }

    public function politics(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page = 'politics';
        $this->render('politics', get_defined_vars());
    }

    public function options(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page    = 'options';
        $allRaces = require ROOT . '/config/races.php';
        $error   = $_SESSION['game_error'] ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);
        $this->render('options', get_defined_vars());
    }

    public function optionsPost(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $action = $_POST['action'] ?? '';
        $db     = \DieEwigen\Core\Database::server($this->slug);

        if ($action === 'save_appbar') {
            \DieEwigen\Core\Csrf::verifyOrFail();
            // Gegen alle möglichen Menüpunkte prüfen; beim Anzeigen filtert die Leiste,
            // was auf dem Server gerade verfügbar ist (Handel, Missionen, Politik, Chat)
            $catalog  = \DieEwigen\Core\AppBar::allKeys();
            $items    = array_map('strval', (array)($_POST['appbar'] ?? []));
            \DieEwigen\Core\AppBar::save((int)$this->auth->accountId(), $items, $catalog);
            $_SESSION['game_success'] = 'Mobile Navigation gespeichert.';
        } elseif ($action === 'save_options') {
            $hideBlocked = isset($_POST['option_hide_blocked']) ? 1 : 0;
            $hideBuilt   = isset($_POST['option_hide_built'])   ? 1 : 0;
            $energyUi    = ($_POST['option_energy_ui'] ?? 'modern') === 'classic' ? 'classic' : 'modern';
            try {
                $db->execute(
                    "UPDATE players SET option_hide_blocked = ?, option_hide_built = ?, option_energy_ui = ? WHERE id = ?",
                    [$hideBlocked, $hideBuilt, $energyUi, $this->player['id']]
                );
            } catch (\Throwable $e) {
                // Auto-Migration: Spalten fehlen auf älteren Servern
                $db->execute("ALTER TABLE players ADD COLUMN IF NOT EXISTS option_energy_ui VARCHAR(16) NOT NULL DEFAULT 'modern'");
                $db->execute("ALTER TABLE players ADD COLUMN IF NOT EXISTS option_hide_built TINYINT(1) NOT NULL DEFAULT 0");
                $db->execute(
                    "UPDATE players SET option_hide_blocked = ?, option_hide_built = ?, option_energy_ui = ? WHERE id = ?",
                    [$hideBlocked, $hideBuilt, $energyUi, $this->player['id']]
                );
            }
            $_SESSION['game_success'] = 'Optionen gespeichert.';
        } elseif ($action === 'save_next_round') {
            $nextName = trim($_POST['next_player_name'] ?? '');
            $nextRace = trim($_POST['next_race'] ?? '');
            $validRaces = ['eternal','ishtar','ktharr','ztahara'];
            if (!in_array($nextRace, $validRaces)) $nextRace = $this->player['race'];
            if ($nextName === '') $nextName = $this->player['player_name'];
            $portalDb = \DieEwigen\Core\Database::portal();
            $len = mb_strlen($nextName);
            if ($len < 2 || $len > 32) {
                $_SESSION['game_error'] = 'Spielername für die nächste Runde: 2–32 Zeichen.';
                header('Location: ' . url('/game/' . $this->slug . '/options'));
                exit;
            }
            // Name darf weder aktuell noch für die nächste Runde von jemand anderem belegt sein
            if (mb_strtolower($nextName) !== mb_strtolower($this->player['player_name'])) {
                $takenNow = (int)$db->fetchValue(
                    "SELECT COUNT(*) FROM players WHERE LOWER(player_name) = LOWER(?) AND id <> ?",
                    [$nextName, $this->player['id']]
                );
                $takenNext = 0;
                try {
                    $takenNext = (int)$portalDb->fetchValue(
                        "SELECT COUNT(*) FROM server_members
                          WHERE server_id = ? AND account_id <> ? AND LOWER(next_player_name) = LOWER(?)",
                        [$this->server['id'], $this->auth->accountId(), $nextName]
                    );
                } catch (\Throwable) {}
                if ($takenNow || $takenNext) {
                    $_SESSION['game_error'] = 'Dieser Spielername ist bereits vergeben. Bitte wähle einen anderen.';
                    header('Location: ' . url('/game/' . $this->slug . '/options'));
                    exit;
                }
            }
            try {
                $portalDb->execute(
                    "UPDATE server_members SET next_player_name=?, next_race=?
                     WHERE server_id=? AND account_id=?",
                    [$nextName, $nextRace, $this->server['id'], $this->auth->accountId()]
                );
                \DieEwigen\Core\ActionLog::player($this->slug, $this->player['id'], 'next_round_set', [
                    'next_player_name' => $nextName,
                    'next_race'        => $nextRace,
                ]);
                $_SESSION['game_success'] = 'Einstellungen für nächste Runde gespeichert.';
            } catch (\Throwable $e) {
                $_SESSION['game_error'] = 'Fehler: Spalten fehlen (next_round_columns.sql einspielen).';
            }
        } elseif ($action === 'vacation') {
            // Manueller Urlaubsmodus aktivieren (unbefristet, frühestens nach 1 Tag deaktivierbar).
            // Bei aktivem Löschmodus blocken.
            if (!empty($this->player['deletion_at'])) {
                $_SESSION['game_error'] = 'Urlaubsmodus ist im Löschmodus nicht verfügbar.';
            } else {
                $this->playerModel->startManualVacation($this->player['id']);
                $this->recallFleetsForPause($db, $this->player['id']);
                // Nach Aktivierung sofort ausloggen — der Account ist pausiert.
                $this->auth->logout();
                header('Location: ' . url('/auth/login?notice=vacation_on'));
                exit;
            }
        } elseif ($action === 'vacation_off') {
            $status = $this->playerModel->canEndManualVacation($this->player['id']);
            if (!$status['active']) {
                $_SESSION['game_error'] = 'Urlaubsmodus ist nicht aktiv.';
            } elseif (!$status['can_end']) {
                $_SESSION['game_error'] = 'Urlaubsmodus kann erst ab '
                    . date('d.m.Y H:i', strtotime($status['ends_at'])) . ' deaktiviert werden.';
            } else {
                $this->playerModel->endManualVacation($this->player['id']);
                $_SESSION['game_success'] = 'Urlaubsmodus deaktiviert.';
            }
        } elseif ($action === 'deletion_on') {
            // Löschmodus aktivieren. Implizit wird ein etwaig manuell aktivierter
            // Urlaub beendet (Löschmodus übernimmt die Pausierung).
            try {
                $db->execute(
                    "UPDATE players SET deletion_at = NOW(), deletion_relocated = 0,
                            vacation_started_at = NULL WHERE id = ?",
                    [$this->player['id']]
                );
                $this->recallFleetsForPause($db, $this->player['id']);
                \DieEwigen\Core\ActionLog::player($this->slug, $this->player['id'], 'deletion_request', []);
                // Nach Aktivierung sofort ausloggen — der Account ist pausiert.
                $this->auth->logout();
                header('Location: ' . url('/auth/login?notice=deletion_on'));
                exit;
            } catch (\Throwable $e) {
                $_SESSION['game_error'] = 'Spalte deletion_at fehlt – bitte Migration ausführen.';
            }
        } elseif ($action === 'deletion_off') {
            // Löschmodus erst nach 24h Mindestlaufzeit abbrechbar.
            try {
                $row = $db->fetchOne(
                    "SELECT deletion_at FROM players WHERE id = ?",
                    [$this->player['id']]
                );
                if (!$row || empty($row['deletion_at'])) {
                    $_SESSION['game_error'] = 'Löschmodus ist nicht aktiv.';
                } elseif (time() < strtotime($row['deletion_at']) + 86400) {
                    $_SESSION['game_error'] = 'Löschmodus kann erst ab '
                        . date('d.m.Y H:i', strtotime($row['deletion_at']) + 86400)
                        . ' abgebrochen werden.';
                } else {
                    $db->execute(
                        "UPDATE players SET deletion_at = NULL, deletion_relocated = 0 WHERE id = ?",
                        [$this->player['id']]
                    );
                    \DieEwigen\Core\ActionLog::player($this->slug, $this->player['id'], 'deletion_cancel', []);
                    $_SESSION['game_success'] = 'Löschmodus abgebrochen.';
                }
            } catch (\Throwable $e) {
                $_SESSION['game_error'] = 'Fehler beim Abbrechen.';
            }
        } elseif ($action === 'rename') {
            $newName = trim($_POST['system_name'] ?? '');
            if (strlen($newName) >= 2 && strlen($newName) <= 48) {
                $db->execute(
                    "UPDATE systems SET name = ? WHERE player_id = ?",
                    [$newName, $this->player['id']]
                );
                $_SESSION['game_success'] = 'Systemname geändert.';
            } else {
                $_SESSION['game_error'] = 'Ungültiger Systemname.';
            }
        } elseif ($action === 'password') {
            $portalDb = \DieEwigen\Core\Database::portal();
            $pw = $_POST['password'] ?? '';
            if (strlen($pw) >= 8) {
                $hash = password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);
                $portalDb->execute(
                    "UPDATE accounts SET password_hash = ? WHERE id = ?",
                    [$hash, $this->auth->accountId()]
                );
                $_SESSION['game_success'] = 'Passwort geändert.';
            } else {
                $_SESSION['game_error'] = 'Passwort muss mindestens 8 Zeichen haben.';
            }
        }

        header('Location: ' . url('/game/' . $this->slug . '/options'));
        exit;
    }

    // -------------------------------------------------------------------------
    // Hilfsmethoden
    // -------------------------------------------------------------------------


    public function sectorRename(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db         = \DieEwigen\Core\Database::server($this->slug);
        $sectorNum  = (int)$params['sector'];
        $sector     = $db->fetchOne("SELECT * FROM sectors WHERE number = ?", [$sectorNum]);

        // Nur eigener Sektor
        if (!$sector || $sector['id'] !== (int)$this->player['sector_id']) {
            header('Location: ' . url('/game/' . $this->slug . '/sector/' . $sectorNum));
            exit;
        }

        $newName = trim($_POST['sector_name'] ?? '');
        if (strlen($newName) >= 2 && strlen($newName) <= 64) {
            $db->execute(
                "UPDATE sectors SET sector_name = ? WHERE id = ?",
                [$newName, $sector['id']]
            );
        }
        header('Location: ' . url('/game/' . $this->slug . '/sector/' . $sectorNum));
        exit;
    }

    public function ranking(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = \DieEwigen\Core\Database::server($this->slug);
        $tab = $params['tab'] ?? 'players';
        if (!in_array($tab, ['players','sectors','alliances'])) $tab = 'players';

        // Spieler-Rangliste
        $rankOrder = implode("','", \DieEwigen\Models\Player::RANKS);
        $playerRanking = $db->fetchAll(
            "SELECT p.id, p.player_name, p.points, p.race, p.rank_label,
                    COALESCE(c.quantity, 0) AS collectors,
                    COALESCE(sec.number, '?') AS sector_num,
                    COALESCE(sys.system_number, '?') AS system_num
             FROM players p
             LEFT JOIN collectors c ON c.player_id = p.id
             LEFT JOIN systems sys ON sys.player_id = p.id
             LEFT JOIN sectors sec ON sec.id = sys.sector_id
             ORDER BY FIELD(p.rank_label, '{$rankOrder}') ASC, p.points DESC, p.player_name ASC
             LIMIT 100"
        );

        // Sektor-Rangliste (Sektor 1 = Startsektor ausschließen)
        $sectorRanking = $db->fetchAll(
            "SELECT sec.id, sec.number, sec.sector_name AS sector_name,
                    SUM(p.points) AS total_points,
                    ROUND(AVG(p.points)) AS avg_points,
                    COUNT(p.id) AS member_count,
                    SUM(COALESCE(c.quantity,0)) AS total_collectors,
                    ROUND(AVG(COALESCE(c.quantity,0))) AS avg_collectors
             FROM sectors sec
             JOIN players p ON p.sector_id = sec.id
             LEFT JOIN collectors c ON c.player_id = p.id
             WHERE sec.number > 1
             GROUP BY sec.id
             ORDER BY total_points DESC
             LIMIT 100"
        );

        // Allianz-Rangliste
        $allianceRanking = $db->fetchAll(
            "SELECT a.id, a.tag, a.name AS alliance_name,
                    COUNT(am.player_id) AS member_count,
                    SUM(p.points) AS total_points,
                    ROUND(AVG(p.points)) AS avg_points,
                    SUM(COALESCE(c.quantity,0)) AS total_collectors,
                    ROUND(AVG(COALESCE(c.quantity,0))) AS avg_collectors
             FROM alliances a
             JOIN alliance_members am ON am.alliance_id = a.id
             JOIN players p ON p.id = am.player_id
             LEFT JOIN collectors c ON c.player_id = p.id
             GROUP BY a.id
             ORDER BY total_points DESC
             LIMIT 100"
        );

        $page = 'ranking';
        $this->render('ranking', get_defined_vars());
    }

    protected function error404(): void
    {
        http_response_code(404);
        require ROOT . '/src/Views/404.php';
    }

    /**
     * Gemeinsame Game-Variablen als lokale Variablen extrahieren.
     * Muss in jeder Action VOR dem require aufgerufen werden.
     * Gibt alle Controller-Properties als lokale Vars zurück die dann
     * per extract() in den Scope kommen.
     */
    protected function gameVars(): array
    {
        // Persistent vars needed on every page (res-bar, info-bar)
        $resources     = $this->playerModel->resources($this->player['id']);
        $collectors    = $this->playerModel->collectors($this->player['id']);
        $allPlayers    = $this->playerModel->allPlayersRanked();
        $total         = count($allPlayers);
        $myRank = $this->player['rank_label'] ?? 'Omega';
        $db = \DieEwigen\Core\Database::server($this->slug);
        $lastWt = $db->fetchOne("SELECT executed_at FROM tick_log WHERE type='wt' ORDER BY id DESC LIMIT 1");
        $lastKt = $db->fetchOne("SELECT executed_at FROM tick_log WHERE type='kt' ORDER BY id DESC LIMIT 1");
        $incomingFleets = $db->fetchAll(
            "SELECT f.*, f.mission, p.player_name AS attacker_system
             FROM fleets f
             JOIN players p ON p.id = f.player_id
             WHERE f.target_player_id = ?
               AND f.status IN ('outbound','defending')
               AND f.detected = 1
             ORDER BY f.arrives_in_ticks ASC",
            [$this->player['id']]
        );

        // Hyperfunk = Spieler-zu-Spieler (sender_id NOT NULL, folder=inbox)
        // Hyperfunk = echte Spielernachrichten
        $unreadHyperfunk = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM hyperfunk WHERE receiver_id = ? AND is_read = 0 AND deleted_at IS NULL",
            [$this->player['id']]
        );
        // Nachrichten = nur Systemmeldungen
        $unreadMessages = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM messages WHERE player_id = ? AND is_read = 0 AND deleted_at IS NULL",
            [$this->player['id']]
        );

        // Spielername (ingame) - aus players.player_name
        $playerName = $this->player['player_name'] ?: '—';

        // Erhabener ermitteln
        $erhabenerRow = null;
        try {
            $erhabenerRow = Database::server($this->slug)->fetchOne(
                "SELECT player_id, wts_remaining FROM erhabener WHERE active=1 ORDER BY id DESC LIMIT 1"
            );
        } catch (\Throwable $e) {}
        $erhabenerId       = $erhabenerRow ? (int)$erhabenerRow['player_id']    : null;
        $erhabenerRemaining = $erhabenerRow ? (int)$erhabenerRow['wts_remaining'] : null;

        return [
            'erhabenerId'        => $erhabenerId,
            'erhabenerRemaining' => $erhabenerRemaining,
            'playerName'  => $playerName,
            'slug'           => $this->slug,
            'server'         => $this->server,
            'serverCfg'      => $this->serverCfg,
            'player'         => $this->player,
            'playerModel'    => $this->playerModel,
            'raceConfig'     => $this->raceConfig,
            'auth'           => $this->auth,
            // Persistent header vars
            'resources'      => $resources,
            'collectors'     => $collectors,
            'allPlayers'     => $allPlayers,
            'total'          => $total,
            'myRank'         => $myRank,
            'lastWt'         => $lastWt,
            'lastKt'         => $lastKt,
            'incomingFleets'  => $incomingFleets,
            'unreadHyperfunk' => $unreadHyperfunk,
            'unreadMessages'  => $unreadMessages,
        ];
    }

    protected function render(string $view, array $vars = []): void
    {
        unset($vars['this'], $vars['params'], $vars['view']);
        // gameVars() nur aufrufen wenn playerModel initialisiert ist
        $gameVars = isset($this->playerModel) ? $this->gameVars() : [];
        $allVars  = array_merge($gameVars, $vars);
        extract($allVars, EXTR_SKIP);
        require ROOT . '/src/Views/game/' . $view . '.php';
    }
    public function battleReport(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $id  = (int)($params['id'] ?? 0);
        $db  = \DieEwigen\Core\Database::server($this->slug);
        $report = $db->fetchOne("SELECT * FROM battle_reports WHERE id=?", [$id]);
        if (!$report) { http_response_code(404); echo "Nicht gefunden."; return; }
        $myPid = $this->player['id'];
        if ($report['attacker_id'] != $myPid && $report['defender_id'] != $myPid) {
            http_response_code(403); echo "Kein Zugriff."; return;
        }
        $result    = json_decode($report['result_json'], true);
        $vars      = $this->gameVars();
        $pageTitle = 'Kampfbericht';
        $slug      = $this->slug;
        foreach ($vars as $k => $v) $$k = $v;
        require ROOT . '/src/Views/game/battle_report.php';
    }
}