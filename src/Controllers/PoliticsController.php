<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Database;

/**
 * PoliticsController – Sektorpolitik
 *
 * Wahl des Sektorkommandanten (SK), Aktionen des SK (Sektor umbenennen,
 * Sektorgebäude bauen, Handelssteuer setzen, Basiskommandanten ernennen) und
 * BK-Aktionen (Sektorraumschiffe bauen, Scannerphalanx-Sonden bauen + abschießen).
 */
class PoliticsController extends GameController
{
    private const RESOURCE_KEYS = ['multiplex','dyharra','iradium','eternium','tronic'];

    // ─── Übersicht / Politik-Seite ────────────────────────────────────────────
    public function index(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page     = 'politics';
        $db       = Database::server($this->slug);
        $portalDb = Database::portal();
        $pid      = $this->player['id'];
        $sectorId = (int)($this->player['sector_id'] ?? 0);

        if ($sectorId <= 0) {
            $error   = 'Du bist keinem Sektor zugeordnet.';
            $success = null;
            $this->render('politics', compact('page','error','success'));
            return;
        }

        $sector = $db->fetchOne("SELECT * FROM sectors WHERE id = ?", [$sectorId]);

        // Politik im Startsektor (Sektor 1) deaktiviert
        if ((int)($sector['number'] ?? 0) === 1) {
            $error   = 'Im Startsektor steht die Politik nicht zur Verfügung.';
            $success = null;
            $this->render('politics', compact('page','error','success'));
            return;
        }

        // Sektormitglieder
        $members = $db->fetchAll(
            "SELECT id, player_name, race, points FROM players
             WHERE sector_id = ? AND COALESCE(is_npc,0) = 0
             ORDER BY points DESC, player_name ASC",
            [$sectorId]
        );

        // Wahlauszählung
        $voteRows = $db->fetchAll(
            "SELECT candidate_player_id, COUNT(*) AS votes
             FROM sector_votes
             WHERE sector_id = ?
             GROUP BY candidate_player_id
             ORDER BY votes DESC, candidate_player_id ASC",
            [$sectorId]
        );
        $tally = [];
        foreach ($voteRows as $r) $tally[(int)$r['candidate_player_id']] = (int)$r['votes'];

        $myVote = (int)($db->fetchValue(
            "SELECT candidate_player_id FROM sector_votes WHERE sector_id = ? AND voter_player_id = ?",
            [$sectorId, $pid]
        ) ?? 0);

        $totalVotes = array_sum($tally);

        // Sektorressourcen
        $stock = ['multiplex'=>0,'dyharra'=>0,'iradium'=>0,'eternium'=>0,'tronic'=>0];
        $stockRow = $db->fetchOne("SELECT * FROM sector_resources WHERE sector_id = ?", [$sectorId]);
        if ($stockRow) {
            foreach ($stock as $k => $_) $stock[$k] = (float)($stockRow[$k] ?? 0);
        }

        // Sektorgebäude (gebaut)
        $built = array_column(
            $db->fetchAll("SELECT building_key FROM sector_buildings WHERE sector_id = ?", [$sectorId]),
            'building_key'
        );
        $builtSet = array_flip($built);

        // Aktive Bauaufträge
        $queueRows = $db->fetchAll(
            "SELECT * FROM sector_build_queue WHERE sector_id = ? ORDER BY id ASC",
            [$sectorId]
        );

        // Techtree-Items für Sektorgebäude
        $sectorBuildings = $portalDb->fetchAll(
            "SELECT `key`, general_name, base_cost, build_ticks, requires
             FROM techtree_items
             WHERE category = 'sector_buildings' AND active = 1
             ORDER BY sort_order, id"
        );
        foreach ($sectorBuildings as &$b) {
            $b['base_cost'] = json_decode($b['base_cost'] ?? '{}', true) ?: [];
            $b['requires']  = json_decode($b['requires']  ?? '[]', true) ?: [];
        }
        unset($b);

        // Bestände Schiffe / Sonden
        $shipQty  = (int)($db->fetchValue("SELECT quantity FROM sector_ships  WHERE sector_id = ?", [$sectorId]) ?? 0);
        $probeQty = (int)($db->fetchValue("SELECT quantity FROM sector_probes WHERE sector_id = ?", [$sectorId]) ?? 0);

        // Letzte 20 Sondenberichte
        $reports = $db->fetchAll(
            "SELECT spr.*, ts.number AS target_number, ts.sector_name AS target_name
             FROM sector_probe_reports spr
             JOIN sectors ts ON ts.id = spr.target_sector_id
             WHERE spr.sector_id = ?
             ORDER BY spr.created_at DESC LIMIT 20",
            [$sectorId]
        );

        // Andere Sektoren (für Sondenziel-Auswahl, Sektorschiff-Ziel)
        // Sektor 1 (Startsektor) ist kein gültiges Ziel — dort gibt es keine Politik.
        $otherSectors = $db->fetchAll(
            "SELECT id, number, sector_name FROM sectors WHERE id != ? AND number != 1 ORDER BY number ASC",
            [$sectorId]
        );

        // Eigene Sektorflotten (outbound + returning) + ankommende Angreifer.
        // try/catch schützt vor alten Servern ohne sector_fleets-Tabelle —
        // die wird beim nächsten WT-Tick automatisch angelegt.
        $ownFleets = $incomingFleets = [];
        try {
            $ownFleets = $db->fetchAll(
                "SELECT sf.*, ts.number AS target_number, ts.sector_name AS target_name
                 FROM sector_fleets sf
                 JOIN sectors ts ON ts.id = sf.target_sector_id
                 WHERE sf.origin_sector_id = ?
                 ORDER BY sf.launched_at DESC",
                [$sectorId]
            );
            $incomingFleets = $db->fetchAll(
                "SELECT sf.*, os.number AS origin_number, os.sector_name AS origin_name
                 FROM sector_fleets sf
                 JOIN sectors os ON os.id = sf.origin_sector_id
                 WHERE sf.target_sector_id = ? AND sf.status = 'outbound'
                 ORDER BY sf.ticks_remaining ASC",
                [$sectorId]
            );
        } catch (\Throwable) {}

        // Sektorartefakte: alle Definitionen + aktuelle Position für die Übersicht.
        // try/catch schützt vor alten Servern ohne sector_artifacts-Tabelle.
        $artifactsOverview = [];
        try {
            $defs = $portalDb->fetchAll(
                "SELECT `key`, general_name, effects FROM techtree_items
                 WHERE category = 'sector_artifacts' AND active = 1
                 ORDER BY sort_order, id"
            );
            if ($defs) {
                $instances = $db->fetchAll(
                    "SELECT sa.artifact_key, s.id AS sector_id, s.number AS sector_number, s.sector_name
                     FROM sector_artifacts sa
                     LEFT JOIN sectors s ON s.id = sa.sector_id"
                );
                $instByKey = array_column($instances, null, 'artifact_key');
                foreach ($defs as $def) {
                    $loc = $instByKey[$def['key']] ?? null;
                    $artifactsOverview[] = [
                        'key'           => $def['key'],
                        'name'          => $def['general_name'],
                        'effects'       => json_decode($def['effects'] ?? '[]', true) ?: [],
                        'sector_number' => $loc['sector_number'] ?? null,
                        'sector_name'   => $loc['sector_name']   ?? null,
                        'sector_id'     => $loc['sector_id']     ?? null,
                        'is_here'       => $loc && (int)$loc['sector_id'] === $sectorId,
                    ];
                }
            }
        } catch (\Throwable) {}

        // Rollen
        $isCommander     = ((int)($sector['commander_id']      ?? 0) === $pid);
        $isBaseCommander = ((int)($sector['base_commander_id'] ?? 0) === $pid);

        // Effektiver Handelssteuersatz (was tatsächlich im Handel greift):
        // - Mit Sektorhandelszentrum: SK-Wert (0–10%, auch 0 ist gültig)
        // - Ohne Sektorhandelszentrum: Server-Default (i.d.R. 5%)
        $effectiveTaxPct = isset($builtSet['sektor_handelszentrum'])
            ? (int)($sector['tax_pct'] ?? 0)
            : (int)($this->serverCfg['trade_tax_pct'] ?? 5);

        // Server-Defaults für Schiffe/Sonden
        $sectorCfg = [
            'ship_cost'   => $this->resourceCostFromConfig('sector_ship_cost_'),
            'ship_wt'     => (int)($this->serverCfg['sector_ship_build_wt']  ?? 8),
            'ship_kt'     => (int)($this->serverCfg['sector_ship_travel_kt'] ?? 12),
            'probe_cost'  => $this->resourceCostFromConfig('sector_probe_cost_'),
            'probe_wt'    => (int)($this->serverCfg['sector_probe_build_wt']  ?? 2),
            'probe_detect'=> (float)($this->serverCfg['sector_probe_detect_chance'] ?? 0.30),
        ];

        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        $this->render('politics', compact(
            'page','sector','members','tally','myVote','totalVotes',
            'stock','built','builtSet','queueRows','sectorBuildings',
            'shipQty','probeQty','reports','otherSectors',
            'ownFleets','incomingFleets','artifactsOverview',
            'isCommander','isBaseCommander','sectorCfg',
            'effectiveTaxPct','error','success'
        ));
    }

    // ─── Stimme abgeben ───────────────────────────────────────────────────────
    public function vote(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db       = Database::server($this->slug);
        $pid      = $this->player['id'];
        $sectorId = (int)($this->player['sector_id'] ?? 0);
        if (!$this->requireNonStartSector($db, $sectorId)) return;
        $candidate = (int)($_POST['candidate_player_id'] ?? 0);

        if ($sectorId <= 0 || $candidate <= 0) {
            $_SESSION['game_error'] = 'Ungültige Stimme.';
            $this->backToPolitics(); return;
        }
        // Kandidat muss im selben Sektor sein
        $valid = $db->fetchValue(
            "SELECT id FROM players WHERE id = ? AND sector_id = ? AND COALESCE(is_npc,0) = 0",
            [$candidate, $sectorId]
        );
        if (!$valid) {
            $_SESSION['game_error'] = 'Kandidat ist nicht in diesem Sektor.';
            $this->backToPolitics(); return;
        }

        $db->execute(
            "INSERT INTO sector_votes (sector_id, voter_player_id, candidate_player_id)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE candidate_player_id = VALUES(candidate_player_id), voted_at = NOW()",
            [$sectorId, $pid, $candidate]
        );

        $this->recomputeCommander($db, $sectorId);

        ActionLog::player($this->slug, $pid, 'sector_vote', [
            'sector_id'           => $sectorId,
            'candidate_player_id' => $candidate,
        ]);
        $_SESSION['game_success'] = 'Stimme abgegeben.';
        $this->backToPolitics('allgemein');
    }

    // ─── Sektor umbenennen (SK) ───────────────────────────────────────────────
    public function rename(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db = Database::server($this->slug);
        $sectorId = (int)($this->player['sector_id'] ?? 0);
        if (!$this->requireNonStartSector($db, $sectorId)) return;
        if (!$this->requireCommander($db, $sectorId)) return;

        $name = trim($_POST['sector_name'] ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 64) {
            $_SESSION['game_error'] = 'Sektorname muss 2–64 Zeichen lang sein.';
            $this->backToPolitics(); return;
        }
        $db->execute("UPDATE sectors SET sector_name = ? WHERE id = ?", [$name, $sectorId]);
        ActionLog::player($this->slug, $this->player['id'], 'sector_rename', [
            'sector_id' => $sectorId, 'new_name' => $name,
        ]);
        $_SESSION['game_success'] = 'Sektorname aktualisiert.';
        $this->backToPolitics('kommandant');
    }

    // ─── Sphärensektor: neuen Beitrittscode erzeugen (SK) ─────────────────────
    public function sphereCode(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        \DieEwigen\Core\Csrf::verifyOrFail();
        $db = Database::server($this->slug);
        $sectorId = (int)($this->player['sector_id'] ?? 0);
        if (!$this->requireNonStartSector($db, $sectorId)) return;
        if (!$this->requireCommander($db, $sectorId)) return;
        $code = \DieEwigen\Core\Sphere::regenerateCode($db, $this->serverCfg, $sectorId);
        if ($code === null) {
            $_SESSION['game_error'] = 'Dieser Sektor ist kein Sphärensektor.';
        } else {
            ActionLog::player($this->slug, $this->player['id'], 'sphere_code_new', ['sector_id' => $sectorId]);
            $_SESSION['game_success'] = 'Neuer Beitrittscode: ' . \DieEwigen\Core\Sphere::formatCode($code);
        }
        $this->backToPolitics();
    }

    // ─── Handelssteuer setzen (SK, benötigt Sektorhandelszentrum) ─────────────
    public function setTax(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db = Database::server($this->slug);
        $sectorId = (int)($this->player['sector_id'] ?? 0);
        if (!$this->requireNonStartSector($db, $sectorId)) return;
        if (!$this->requireCommander($db, $sectorId)) return;

        if (!$this->sectorHasBuilding($db, $sectorId, 'sektor_handelszentrum')) {
            $_SESSION['game_error'] = 'Sektorhandelszentrum ist nicht gebaut.';
            $this->backToPolitics(); return;
        }
        $tax = max(0, min(10, (int)($_POST['tax_pct'] ?? 0)));
        $db->execute("UPDATE sectors SET tax_pct = ? WHERE id = ?", [$tax, $sectorId]);
        ActionLog::player($this->slug, $this->player['id'], 'sector_tax', [
            'sector_id' => $sectorId, 'tax_pct' => $tax,
        ]);
        $_SESSION['game_success'] = "Handelssteuer auf {$tax}% gesetzt.";
        $this->backToPolitics('kommandant');
    }

    // ─── Basiskommandanten ernennen (SK) ──────────────────────────────────────
    public function appointBk(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db = Database::server($this->slug);
        $sectorId = (int)($this->player['sector_id'] ?? 0);
        if (!$this->requireNonStartSector($db, $sectorId)) return;
        if (!$this->requireCommander($db, $sectorId)) return;

        $bkRaw = $_POST['base_commander_id'] ?? '';
        $bk    = $bkRaw === '' ? null : (int)$bkRaw;

        if ($bk !== null) {
            $valid = $db->fetchValue(
                "SELECT id FROM players WHERE id = ? AND sector_id = ? AND COALESCE(is_npc,0) = 0",
                [$bk, $sectorId]
            );
            if (!$valid) {
                $_SESSION['game_error'] = 'Kandidat ist nicht in diesem Sektor.';
                $this->backToPolitics(); return;
            }
        }

        $db->execute("UPDATE sectors SET base_commander_id = ? WHERE id = ?", [$bk, $sectorId]);
        ActionLog::player($this->slug, $this->player['id'], 'sector_appoint_bk', [
            'sector_id'         => $sectorId,
            'base_commander_id' => $bk,
        ]);
        $_SESSION['game_success'] = $bk ? 'Basiskommandant ernannt.' : 'Basiskommandant zurückgezogen.';
        $this->backToPolitics('kommandant');
    }

    // ─── Sektorgebäude bauen (SK) ─────────────────────────────────────────────
    public function buildSectorBuilding(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db       = Database::server($this->slug);
        $portalDb = Database::portal();
        $sectorId = (int)($this->player['sector_id'] ?? 0);
        if (!$this->requireNonStartSector($db, $sectorId)) return;
        if (!$this->requireCommander($db, $sectorId)) return;

        $key = trim($_POST['building_key'] ?? '');
        if (!str_starts_with($key, 'sektor_')) {
            $_SESSION['game_error'] = 'Ungültiges Sektorgebäude.';
            $this->backToPolitics('kommandant'); return;
        }

        // Bereits gebaut?
        $alreadyBuilt = (bool)$db->fetchOne(
            "SELECT 1 FROM sector_buildings WHERE sector_id = ? AND building_key = ?",
            [$sectorId, $key]
        );
        if ($alreadyBuilt) {
            $_SESSION['game_error'] = 'Dieses Sektorgebäude ist bereits gebaut.';
            $this->backToPolitics('kommandant'); return;
        }

        // Bereits ein Gebäude im Bau?
        $activeBuild = (bool)$db->fetchOne(
            "SELECT 1 FROM sector_build_queue WHERE sector_id = ? AND type = 'building'",
            [$sectorId]
        );
        if ($activeBuild) {
            $_SESSION['game_error'] = 'Es wird bereits ein Sektorgebäude gebaut.';
            $this->backToPolitics('kommandant'); return;
        }

        // Techtree-Eintrag
        $item = $portalDb->fetchOne(
            "SELECT base_cost, build_ticks, requires FROM techtree_items
             WHERE category = 'sector_buildings' AND `key` = ? AND active = 1",
            [$key]
        );
        if (!$item) {
            $_SESSION['game_error'] = 'Sektorgebäude unbekannt.';
            $this->backToPolitics('kommandant'); return;
        }
        $cost     = json_decode($item['base_cost'] ?? '{}', true) ?: [];
        $reqs     = json_decode($item['requires']  ?? '[]', true) ?: [];
        $buildWt  = max(1, (int)$item['build_ticks']);

        // Voraussetzungen prüfen (nur sektor_*-Building-Reqs werden hier erfüllt)
        foreach ($reqs as $req) {
            if (($req['type'] ?? '') !== 'building') continue;
            $reqKey = $req['key'] ?? '';
            if (!str_starts_with($reqKey, 'sektor_')) continue;
            $have = (bool)$db->fetchOne(
                "SELECT 1 FROM sector_buildings WHERE sector_id = ? AND building_key = ?",
                [$sectorId, $reqKey]
            );
            if (!$have) {
                $_SESSION['game_error'] = "Voraussetzung fehlt: {$reqKey}.";
                $this->backToPolitics('kommandant'); return;
            }
        }

        // Sektorlager-Bestand prüfen + abziehen
        if (!$this->deductFromSectorStock($db, $sectorId, $cost)) {
            $_SESSION['game_error'] = 'Sektorlager-Bestand reicht nicht aus.';
            $this->backToPolitics('kommandant'); return;
        }

        $db->insert('sector_build_queue', [
            'sector_id'       => $sectorId,
            'type'            => 'building',
            'item_key'        => $key,
            'quantity'        => 1,
            'ticks_total'     => $buildWt,
            'ticks_remaining' => $buildWt,
            'started_by'      => $this->player['id'],
            'started_at'      => date('Y-m-d H:i:s'),
        ]);

        ActionLog::player($this->slug, $this->player['id'], 'sector_build_start', [
            'sector_id' => $sectorId, 'building_key' => $key, 'wt' => $buildWt,
        ]);
        $_SESSION['game_success'] = "Bau gestartet: {$key} ({$buildWt} WT).";
        $this->backToPolitics('kommandant');
    }

    // ─── Sektorraumschiffe bauen (BK) ─────────────────────────────────────────
    public function buildSectorShips(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db = Database::server($this->slug);
        $sectorId = (int)($this->player['sector_id'] ?? 0);
        if (!$this->requireNonStartSector($db, $sectorId)) return;
        if (!$this->requireBaseCommander($db, $sectorId)) return;
        if (!$this->sectorHasBuilding($db, $sectorId, 'sektor_raumwerft')) {
            $_SESSION['game_error'] = 'Sektorraumwerft ist nicht gebaut.';
            $this->backToPolitics('basis'); return;
        }
        $qty = max(1, min(999, (int)($_POST['quantity'] ?? 1)));
        $cost = $this->resourceCostFromConfig('sector_ship_cost_', $qty);
        if (!$this->deductFromSectorStock($db, $sectorId, $cost)) {
            $_SESSION['game_error'] = 'Sektorlager-Bestand reicht nicht aus.';
            $this->backToPolitics('basis'); return;
        }

        $wt = max(1, (int)($this->serverCfg['sector_ship_build_wt'] ?? 8));
        $db->insert('sector_build_queue', [
            'sector_id'       => $sectorId,
            'type'            => 'ship',
            'quantity'        => $qty,
            'ticks_total'     => $wt,
            'ticks_remaining' => $wt,
            'started_by'      => $this->player['id'],
            'started_at'      => date('Y-m-d H:i:s'),
        ]);
        ActionLog::player($this->slug, $this->player['id'], 'sector_ship_build', [
            'sector_id' => $sectorId, 'quantity' => $qty, 'wt' => $wt,
        ]);
        $_SESSION['game_success'] = "{$qty} Sektorraumschiff(e) im Bau ({$wt} WT).";
        $this->backToPolitics('basis');
    }

    // ─── Sektor-Sonden bauen (BK) ─────────────────────────────────────────────
    public function buildSectorProbes(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db = Database::server($this->slug);
        $sectorId = (int)($this->player['sector_id'] ?? 0);
        if (!$this->requireNonStartSector($db, $sectorId)) return;
        if (!$this->requireBaseCommander($db, $sectorId)) return;
        if (!$this->sectorHasBuilding($db, $sectorId, 'sektor_scannerphalanx')) {
            $_SESSION['game_error'] = 'Scannerphalanx ist nicht gebaut.';
            $this->backToPolitics('basis'); return;
        }
        $qty = max(1, min(99, (int)($_POST['quantity'] ?? 1)));
        $cost = $this->resourceCostFromConfig('sector_probe_cost_', $qty);
        if (!$this->deductFromSectorStock($db, $sectorId, $cost)) {
            $_SESSION['game_error'] = 'Sektorlager-Bestand reicht nicht aus.';
            $this->backToPolitics('basis'); return;
        }
        $wt = max(1, (int)($this->serverCfg['sector_probe_build_wt'] ?? 2));
        $db->insert('sector_build_queue', [
            'sector_id'       => $sectorId,
            'type'            => 'probe',
            'quantity'        => $qty,
            'ticks_total'     => $wt,
            'ticks_remaining' => $wt,
            'started_by'      => $this->player['id'],
            'started_at'      => date('Y-m-d H:i:s'),
        ]);
        ActionLog::player($this->slug, $this->player['id'], 'sector_probe_build', [
            'sector_id' => $sectorId, 'quantity' => $qty, 'wt' => $wt,
        ]);
        $_SESSION['game_success'] = "{$qty} Sektor-Sonde(n) im Bau ({$wt} WT).";
        $this->backToPolitics('basis');
    }

    // ─── Sektor-Sonde abschießen (BK) – sofortiger Bericht ────────────────────
    public function launchSectorProbe(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db = Database::server($this->slug);
        $sectorId = (int)($this->player['sector_id'] ?? 0);
        if (!$this->requireNonStartSector($db, $sectorId)) return;
        if (!$this->requireBaseCommander($db, $sectorId)) return;
        if (!$this->sectorHasBuilding($db, $sectorId, 'sektor_scannerphalanx')) {
            $_SESSION['game_error'] = 'Scannerphalanx ist nicht gebaut.';
            $this->backToPolitics('basis'); return;
        }
        $targetId = (int)($_POST['target_sector_id'] ?? 0);
        $target   = $db->fetchOne("SELECT id, number FROM sectors WHERE id = ? AND id != ?",
            [$targetId, $sectorId]);
        if (!$target) {
            $_SESSION['game_error'] = 'Ziel-Sektor nicht gefunden.';
            $this->backToPolitics('basis'); return;
        }

        $available = (int)($db->fetchValue("SELECT quantity FROM sector_probes WHERE sector_id = ?", [$sectorId]) ?? 0);
        if ($available < 1) {
            $_SESSION['game_error'] = 'Keine Sektor-Sonden verfügbar.';
            $this->backToPolitics('basis'); return;
        }

        // Sonde verbrauchen
        $db->execute("UPDATE sector_probes SET quantity = quantity - 1 WHERE sector_id = ?", [$sectorId]);

        // Daten erfassen
        $tgtRes = $db->fetchOne("SELECT * FROM sector_resources WHERE sector_id = ?", [$targetId]) ?: [];
        $resources = [];
        foreach (self::RESOURCE_KEYS as $k) $resources[$k] = (float)($tgtRes[$k] ?? 0);

        $tgtShips = (int)($db->fetchValue("SELECT quantity FROM sector_ships WHERE sector_id = ?", [$targetId]) ?? 0);
        $tgtBlds  = array_column(
            $db->fetchAll("SELECT building_key FROM sector_buildings WHERE sector_id = ?", [$targetId]),
            'building_key'
        );

        // Detection
        $detectChance = (float)($this->serverCfg['sector_probe_detect_chance'] ?? 0.30);
        $detected     = (mt_rand(1, 1000) / 1000) <= $detectChance ? 1 : 0;

        $db->insert('sector_probe_reports', [
            'sector_id'        => $sectorId,
            'target_sector_id' => $targetId,
            'target_resources' => json_encode($resources, JSON_UNESCAPED_UNICODE),
            'target_ships'     => $tgtShips,
            'target_buildings' => json_encode($tgtBlds,  JSON_UNESCAPED_UNICODE),
            'detected'         => $detected,
            'launched_by'      => $this->player['id'],
            'created_at'       => date('Y-m-d H:i:s'),
        ]);

        // Bei Detection: Nachricht an SK + BK des Zielsektors
        if ($detected) {
            $tgtSector = $db->fetchOne("SELECT commander_id, base_commander_id, number FROM sectors WHERE id = ?", [$targetId]);
            $mySector  = $db->fetchOne("SELECT number FROM sectors WHERE id = ?", [$sectorId]);
            $body = "Eine Sektor-Sonde aus Sektor {$mySector['number']} hat unseren Sektor ausgespäht.";
            foreach (['commander_id', 'base_commander_id'] as $key) {
                $rid = (int)($tgtSector[$key] ?? 0);
                if ($rid > 0) {
                    $db->insert('messages', [
                        'player_id' => $rid,
                        'type'      => 'intel',
                        'subject'   => '◎ Sektor-Sonde entdeckt',
                        'body'      => $body,
                        'sent_at'   => date('Y-m-d H:i:s'),
                    ]);
                }
            }
        }

        ActionLog::player($this->slug, $this->player['id'], 'sector_probe_launch', [
            'sector_id' => $sectorId, 'target_sector_id' => $targetId, 'detected' => $detected,
        ]);
        $_SESSION['game_success'] = 'Sonde gestartet – Bericht erstellt.';
        $this->backToPolitics('basis');
    }

    // ─── Sektorschiffe abschicken (BK) ────────────────────────────────────────
    public function sendSectorShips(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db = Database::server($this->slug);
        $sectorId = (int)($this->player['sector_id'] ?? 0);
        if (!$this->requireNonStartSector($db, $sectorId)) return;
        if (!$this->requireBaseCommander($db, $sectorId)) return;

        $targetId = (int)($_POST['target_sector_id'] ?? 0);
        $qty      = max(1, (int)($_POST['quantity'] ?? 0));

        $target = $db->fetchOne(
            "SELECT id, number, sector_name, base_commander_id FROM sectors WHERE id = ? AND id != ? AND number != 1",
            [$targetId, $sectorId]
        );
        if (!$target) {
            $_SESSION['game_error'] = 'Ziel-Sektor nicht gültig.';
            $this->backToPolitics('basis'); return;
        }

        $available = (int)($db->fetchValue("SELECT quantity FROM sector_ships WHERE sector_id = ?", [$sectorId]) ?? 0);
        if ($qty > $available) {
            $_SESSION['game_error'] = "Nur {$available} Sektorraumschiff(e) verfügbar.";
            $this->backToPolitics('basis'); return;
        }

        $travelKt = max(1, (int)($this->serverCfg['sector_ship_travel_kt'] ?? 12));

        $db->execute(
            "UPDATE sector_ships SET quantity = quantity - ? WHERE sector_id = ?",
            [$qty, $sectorId]
        );
        $db->insert('sector_fleets', [
            'origin_sector_id' => $sectorId,
            'target_sector_id' => $targetId,
            'quantity'         => $qty,
            'status'           => 'outbound',
            'ticks_remaining'  => $travelKt,
            'ticks_total'      => $travelKt,
            'launched_by'      => $this->player['id'],
            'launched_at'      => date('Y-m-d H:i:s'),
        ]);

        ActionLog::player($this->slug, $this->player['id'], 'sector_fleet_send', [
            'sector_id'        => $sectorId,
            'target_sector_id' => $targetId,
            'quantity'         => $qty,
            'travel_kt'        => $travelKt,
        ]);

        // BK des Zielsektors über anfliegende Sektorflotte informieren
        $targetBk = (int)($target['base_commander_id'] ?? 0);
        if ($targetBk > 0) {
            $origin = $db->fetchOne(
                "SELECT number, sector_name FROM sectors WHERE id = ?", [$sectorId]
            );
            $originLabel = $origin
                ? 'Sektor '.(int)$origin['number'].(!empty($origin['sector_name']) ? ' ('.$origin['sector_name'].')' : '')
                : 'einem unbekannten Sektor';
            $db->insert('messages', [
                'player_id' => $targetBk,
                'type'      => 'sector',
                'subject'   => '⚠ Anfliegende Sektorflotte',
                'body'      => "Eine feindliche Sektorflotte von {$originLabel} ist im Anflug.\n"
                              ."Schiffe: {$qty} | ETA: {$travelKt} KT",
                'sent_at'   => date('Y-m-d H:i:s'),
            ]);
        }

        $_SESSION['game_success'] = "{$qty} Sektorraumschiff(e) unterwegs nach Sektor {$target['number']} ({$travelKt} KT).";
        $this->backToPolitics('basis');
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function backToPolitics(string $tab = 'allgemein'): void
    {
        $q = in_array($tab, ['allgemein','kommandant','basis'], true) ? "?tab={$tab}" : '';
        header('Location: ' . url('/game/'.$this->slug.'/politics' . $q));
        exit;
    }

    /**
     * Berechnet den aktuellen SK aus den Stimmen (einfache Mehrheit der
     * Abgegebenen). Bei Gleichstand: niedrigste player_id gewinnt (deterministisch).
     */
    private function recomputeCommander(Database $db, int $sectorId): void
    {
        $top = $db->fetchOne(
            "SELECT candidate_player_id, COUNT(*) AS votes
             FROM sector_votes WHERE sector_id = ?
             GROUP BY candidate_player_id
             ORDER BY votes DESC, candidate_player_id ASC
             LIMIT 1",
            [$sectorId]
        );
        $newCommander = $top ? (int)$top['candidate_player_id'] : null;
        $db->execute("UPDATE sectors SET commander_id = ? WHERE id = ?", [$newCommander, $sectorId]);
    }

    private function requireNonStartSector(Database $db, int $sectorId): bool
    {
        $num = (int)($db->fetchValue("SELECT number FROM sectors WHERE id = ?", [$sectorId]) ?? 0);
        if ($num === 1) {
            $_SESSION['game_error'] = 'Im Startsektor steht die Politik nicht zur Verfügung.';
            $this->backToPolitics();
            return false;
        }
        return true;
    }

    private function requireCommander(Database $db, int $sectorId): bool
    {
        $cid = (int)($db->fetchValue("SELECT commander_id FROM sectors WHERE id = ?", [$sectorId]) ?? 0);
        if ($cid !== $this->player['id']) {
            $_SESSION['game_error'] = 'Nur der Sektorkommandant darf diese Aktion ausführen.';
            $this->backToPolitics();
            return false;
        }
        return true;
    }

    private function requireBaseCommander(Database $db, int $sectorId): bool
    {
        $bk = (int)($db->fetchValue("SELECT base_commander_id FROM sectors WHERE id = ?", [$sectorId]) ?? 0);
        if ($bk !== $this->player['id']) {
            $_SESSION['game_error'] = 'Nur der Basiskommandant darf diese Aktion ausführen.';
            $this->backToPolitics();
            return false;
        }
        return true;
    }

    private function sectorHasBuilding(Database $db, int $sectorId, string $key): bool
    {
        return (bool)$db->fetchOne(
            "SELECT 1 FROM sector_buildings WHERE sector_id = ? AND building_key = ?",
            [$sectorId, $key]
        );
    }

    /** Erzeugt ein cost-Array aus Defaults (sector_ship_cost_*, sector_probe_cost_*). */
    private function resourceCostFromConfig(string $prefix, int $multiplier = 1): array
    {
        $cost = [];
        foreach (self::RESOURCE_KEYS as $k) {
            $v = (float)($this->serverCfg[$prefix . $k] ?? 0);
            if ($v > 0) $cost[$k] = $v * $multiplier;
        }
        return $cost;
    }

    /**
     * Prüft Bestand und zieht die Kosten in einer Transaktion ab.
     * Erwartet $cost als ['multiplex' => float, …].
     */
    private function deductFromSectorStock(Database $db, int $sectorId, array $cost): bool
    {
        $row = $db->fetchOne("SELECT * FROM sector_resources WHERE sector_id = ?", [$sectorId]);
        if (!$row) {
            // Lager existiert noch nicht → Bestand ist 0
            foreach ($cost as $v) if ($v > 0) return false;
            return true;
        }
        foreach ($cost as $k => $v) {
            if ((float)($row[$k] ?? 0) < (float)$v) return false;
        }
        // Werte vorhanden – abziehen
        $db->execute(
            "UPDATE sector_resources
             SET multiplex = multiplex - ?, dyharra = dyharra - ?,
                 iradium = iradium - ?, eternium = eternium - ?, tronic = tronic - ?
             WHERE sector_id = ?",
            [
                (float)($cost['multiplex'] ?? 0),
                (float)($cost['dyharra']   ?? 0),
                (float)($cost['iradium']   ?? 0),
                (float)($cost['eternium']  ?? 0),
                (float)($cost['tronic']    ?? 0),
                $sectorId,
            ]
        );
        return true;
    }
}
