<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Database;
use DieEwigen\Core\Intel;
use DieEwigen\Core\Missions;

/**
 * Geheimdienst nach dem Original (de_2.0 secret.php) – Regeln in Core\Intel.
 */
class IntelController extends GameController
{
    // ─── Hauptseite ───────────────────────────────────────────────────────────
    public function index(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page = 'intel';
        $db   = Database::server($this->slug);
        $pid  = (int)$this->player['id'];
        Intel::ensureTables($db);

        $buildings       = $this->playerModel->buildings($pid);
        $research        = $this->playerModel->research($pid);
        $hasGeheimdienst = isset($buildings['geheimdienst']);
        $wt              = Missions::roundWt($db);

        $probes = (int)($db->fetchValue("SELECT quantity FROM intel_probes WHERE player_id=?", [$pid]) ?? 0);
        $agents = (int)($db->fetchValue("SELECT quantity FROM intel_agents WHERE player_id=?", [$pid]) ?? 0);
        $agentsOnMission = 0;
        foreach (Missions::active($db, $pid) as $am) {
            foreach (json_decode($am['units_json'] ?? '[]', true) ?: [] as $u) {
                if (($u['type'] ?? '') === 'agent') $agentsOnMission += (int)($u['qty'] ?? 0);
            }
        }

        $buildQueue = $db->fetchAll(
            "SELECT * FROM build_queue WHERE player_id=? AND type IN ('probe','agent') ORDER BY ticks_remaining ASC", [$pid]
        );

        $techtree     = new \DieEwigen\Models\Techtree($this->player['race']);
        $probeDef     = $techtree->get('intel', 'sonde') ?? [];
        $agentDef     = $techtree->get('intel', 'agent') ?? [];
        $probeMissing = $techtree->missingRequirements('intel', 'sonde', $buildings, $research);
        $agentMissing = $techtree->missingRequirements('intel', 'agent', $buildings, $research);

        // Vorbelegung aus Sektoransicht (?target=X:Y&action=probe|agent) bzw. nach einem Einsatz
        $targetCoord = trim($_GET['target'] ?? '');
        $action      = $_GET['action'] ?? '';
        // Agenteneinsatz: immer alle Agenten und „Nachrichten“ vorbelegt (kein Merken des letzten Auftrags)
        $lastMission = 'messages';
        $lastCount   = $agents;

        // Letzte Einsätze wie im Original: die letzten 5 Ziele (Koordinaten + Name)
        $log = $db->fetchAll(
            "SELECT m.target_id, MAX(m.executed_at) AS last_at, tp.player_name AS target_name,
                    sys.system_number AS target_sys, sec.number AS target_sector
             FROM intel_missions m
             JOIN players tp ON tp.id = m.target_id
             JOIN systems sys ON sys.player_id = tp.id
             JOIN sectors sec ON sec.id = sys.sector_id
             WHERE m.attacker_id = ?
             GROUP BY m.target_id, tp.player_name, sys.system_number, sec.number
             ORDER BY last_at DESC LIMIT 5",
            [$pid]
        );
        $recentTargets = array_map(fn($m) => [
            'id' => (int)$m['target_id'], 'name' => $m['target_name'],
            'sector' => (int)$m['target_sector'], 'system' => (int)$m['target_sys'],
        ], $log);

        // Berichte oben auf der Seite (wie im Original direkt über den Formularen):
        //   ?bericht=<typ>&ziel=<id>  → Karte des Berichts (nach Sonde/Agenteneinsatz)
        //   ?dossier=<id>             → Geheimdienstinformationen über das Ziel
        //   ?ziel=<id>                → nur die Links zum Ziel (nach gescheitertem Einsatz/Sabotage)
        $shownTarget = null; $shownReport = null; $shownType = null; $dossier = null; $probeHistory = []; $status = 0;
        $zielId = (int)($_GET['dossier'] ?? $_GET['ziel'] ?? 0);
        if ($zielId > 0) {
            $shownTarget = $db->fetchOne(
                "SELECT p.id, p.player_name, p.race, sys.system_number, sec.number AS sector_number
                 FROM players p JOIN systems sys ON sys.player_id = p.id JOIN sectors sec ON sec.id = sys.sector_id WHERE p.id = ?",
                [$zielId]
            );
        }
        if ($shownTarget) {
            $tid = (int)$shownTarget['id'];
            $targetCoord = $targetCoord !== '' ? $targetCoord : $shownTarget['sector_number'] . ':' . $shownTarget['system_number'];
            $reports = [];
            foreach ($db->fetchAll("SELECT type, data, gathered_at FROM intel_reports WHERE owner_id = ? AND target_id = ?", [$pid, $tid]) as $r) {
                $reports[$r['type']] = ['data' => json_decode($r['data'], true) ?: [], 'at' => $r['gathered_at']];
            }
            $knownRace = null;
            foreach ($reports as $r) { if (!empty($r['data']['race'])) { $knownRace = $r['data']['race']; break; } }
            $probeHistory = $db->fetchAll(
                "SELECT wt, data, gathered_at FROM intel_probe_history WHERE owner_id = ? AND target_id = ? ORDER BY gathered_at DESC, id DESC LIMIT 2",
                [$pid, $tid]
            );
            if (isset($_GET['dossier'])) {
                $dossier = $reports;
                $status  = (int)($db->fetchValue("SELECT status FROM intel_target_status WHERE owner_id = ? AND target_id = ?", [$pid, $tid]) ?? 0);
            } else {
                $type = (string)($_GET['bericht'] ?? '');
                if (isset($reports[$type])) { $shownType = $type; $shownReport = $reports[$type]; }
            }
        }

        // Sabotagen, die gerade gegen mich laufen
        $againstMe = Intel::activeAgainst($db, $pid, $wt);

        $missionInfo = [];
        foreach (Intel::MISSIONS as $k => $_) $missionInfo[$k] = Intel::missionInfo($k, $this->serverCfg);

        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        $this->render('intel', get_defined_vars());
    }

    // ─── Sonde ────────────────────────────────────────────────────────────────
    public function sendProbe(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = (int)$this->player['id'];
        Intel::ensureTables($db);

        [$target, $coordQuery] = $this->targetFromRequest($db, 'probe');

        $buildings = $this->playerModel->buildings($pid);
        if (!isset($buildings['geheimdienst'])) $this->fail('Geheimdienst-Gebäude erforderlich.', $coordQuery);
        $probes = (int)($db->fetchValue("SELECT quantity FROM intel_probes WHERE player_id=?", [$pid]) ?? 0);
        if ($probes < 1) $this->fail('Keine Sonden vorhanden.', $coordQuery);

        $db->execute("UPDATE intel_probes SET quantity = GREATEST(0, quantity - 1) WHERE player_id = ?", [$pid]);

        $data = Intel::probeData($db, (int)$target['id']);
        Intel::storeProbe($db, $pid, (int)$target['id'], $data, Missions::roundWt($db));
        $db->insert('intel_missions', [
            'attacker_id' => $pid, 'target_id' => (int)$target['id'], 'mission' => 'probe',
            'agents_sent' => 0, 'success' => 1, 'agents_lost' => 0, 'executed_at' => date('Y-m-d H:i:s'),
        ]);

        // Entdeckung über die Scanner des Ziels (stärkster zählt): 15 / 30 / 45 %
        $tb = array_flip(array_column($db->fetchAll("SELECT building_type FROM buildings WHERE player_id = ?", [(int)$target['id']]), 'building_type'));
        $chance = isset($tb['neutronenscanner']) ? 45 : (isset($tb['tachyonscanner']) ? 30 : (isset($tb['weltraumscanner']) ? 15 : 0));
        $detected = $chance > 0 && mt_rand(1, 100) <= $chance;
        if ($detected) {
            $this->sendMsg($db, (int)$target['id'], '🔭 Sonde entdeckt',
                'Die Scanner haben eine Sonde aus Sektor ' . Intel::sectorOf($db, $pid) . ' entdeckt.');
        }

        if ($detected) $_SESSION['game_error'] = 'Die Sonde wurde von den Scannern des Ziels entdeckt.';
        header('Location: ' . url('/game/' . $this->slug . '/intel?bericht=probe&ziel=' . (int)$target['id']));
        exit;
    }

    // ─── Agenteneinsatz ───────────────────────────────────────────────────────
    public function sendAgents(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = (int)$this->player['id'];
        $cfg = $this->serverCfg;
        Intel::ensureTables($db);

        $mission = (string)($_POST['mission'] ?? '');
        if (!isset(Intel::MISSIONS[$mission])) $mission = 'messages';
        $def = Intel::MISSIONS[$mission];

        [$target, $coordQuery] = $this->targetFromRequest($db, 'agent');
        $tid = (int)$target['id'];

        $buildings = $this->playerModel->buildings($pid);
        $research  = $this->playerModel->research($pid);
        $tt = new \DieEwigen\Models\Techtree($this->player['race']);
        if (!isset($buildings['geheimdienst'])) $this->fail('Geheimdienst-Gebäude erforderlich.', $coordQuery);
        if (!$tt->requirementsMet('intel', 'agent', $buildings, $research)) $this->fail('Dir fehlt die Ausbildung für Agenteneinsätze.', $coordQuery);

        $myAgents = (int)($db->fetchValue("SELECT quantity FROM intel_agents WHERE player_id=?", [$pid]) ?? 0);
        $count    = min(max(0, (int)($_POST['agent_count'] ?? 0)), $myAgents);
        if ($count < 1) $this->fail('Keine Agenten für den Einsatz verfügbar.', $coordQuery);

        // Transmitterstrecke: gleicher Sektor → beide Planetare Börse, sonst beide Weltraumhandelsgilde
        $mySector = Intel::sectorOf($db, $pid);
        $tSector  = Intel::sectorOf($db, $tid);
        $need     = $mySector === $tSector ? 'planetare_boerse' : 'weltraumhandelsgilde';
        $tBld     = array_flip(array_column($db->fetchAll("SELECT building_type FROM buildings WHERE player_id = ?", [$tid]), 'building_type'));
        if (!isset($buildings[$need]) || !isset($tBld[$need])) {
            $this->fail('Keine Transmitterverbindung zum Ziel: ' . $tt->name('buildings', $need) . ' wird bei dir und beim Ziel benötigt.', $coordQuery);
        }

        // Sabotage: erlaubt? Ziel vorhanden? Abklingzeit?
        $wt   = Missions::roundWt($db);
        $kind = $def['sabotage'] ?? null;
        if ($kind) {
            if ($why = Intel::sabotageBlocked($db, $this->player, $target, $mySector, $tSector)) $this->fail($why, $coordQuery);
            if ($kind === 'shipyard' && !isset($tBld['raumwerft'])) $this->fail('Das Ziel besitzt keine Raumwerft.', $coordQuery);
            if ($kind === 'missions' && !isset($tBld[Missions::BUILDING])) $this->fail('Das Ziel besitzt keine Missionszentrale.', $coordQuery);
            if ($ready = Intel::sabotageReadyAt($db, $tid, $kind, $wt, $cfg)) {
                $this->fail('Diese Sabotage ist gegen dieses Ziel erst ab WT ' . $ready . ' wieder möglich (noch ' . ($ready - $wt) . ' WT).', $coordQuery);
            }
        }

        $targetAgents = (int)($db->fetchValue("SELECT quantity FROM intel_agents WHERE player_id=?", [$tid]) ?? 0);
        $chance  = Intel::successChance($count, $targetAgents, (string)$this->player['race'], (string)$target['race'], $cfg);
        $success = $chance >= mt_rand(1, 100);

        $lost = $success
            ? (isset($def['win']) ? Intel::losses($count, $def['win'], $targetAgents, false) : 0)
            : Intel::losses($count, $def['fail'], $targetAgents, true);

        $db->beginTransaction();
        try {
            if ($lost > 0) {
                $db->execute("UPDATE intel_agents SET quantity = GREATEST(0, quantity - ?) WHERE player_id = ?", [$lost, $pid]);
            }
            if ($success) {
                if ($kind) {
                    $p = Intel::sabotageParams($kind, $cfg);
                    $db->insert('intel_sabotage', [
                        'target_id' => $tid, 'attacker_id' => $pid, 'kind' => $kind,
                        'started_wt' => $wt, 'until_wt' => $wt + $p['duration'], 'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    $what = ['collector' => 'bei der Kollektorenergiegewinnung', 'shipyard' => 'an der Raumwerft', 'missions' => 'am Missionssystem'][$kind];
                    $this->sendMsg($db, $tid, '🕵 Sabotage',
                        "Ein Agenteneinsatz hat für Schäden {$what} gesorgt. Mehr Informationen sind im Geheimdienst abrufbar.");
                } else {
                    Intel::saveReport($db, $pid, $tid, $mission, Intel::agentData($db, $mission, $tid, $pid));
                }
            } else {
                [$lo, $hi] = Intel::estimateRange($lost, $def['fail']);
                $me = $this->player['player_name'] . ' (' . Intel::coordOf($db, $pid) . ')';
                $this->sendMsg($db, $tid, '🕵 Agenteneinsatz enttarnt',
                    "Ein Geheimdiensteinsatz von {$me} wurde entdeckt und {$lost} " . ($lost === 1 ? 'Agent wurde' : 'Agenten wurden') .
                    " enttarnt. Vermutlich waren zwischen " . number_format($lo, 0, ',', '.') . ' und ' . number_format($hi, 0, ',', '.') . ' Agenten im Einsatz.');
            }
            $db->insert('intel_missions', [
                'attacker_id' => $pid, 'target_id' => $tid, 'mission' => $mission, 'agents_sent' => $count,
                'success' => $success ? 1 : 0, 'agents_lost' => $lost, 'executed_at' => date('Y-m-d H:i:s'),
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }

        if (!$success) {
            $_SESSION['game_error'] = "Der Einsatz „{$def['label']}“ ist gescheitert. {$lost} " . ($lost === 1 ? 'Agent wurde' : 'Agenten wurden') . ' enttarnt.';
            header('Location: ' . url('/game/' . $this->slug . '/intel?ziel=' . $tid)); exit;
        }
        if ($kind) {
            $_SESSION['game_success'] = "Sabotage erfolgreich: " . Intel::effectText($kind, $cfg) . ' für ' . Intel::sabotageParams($kind, $cfg)['duration'] .
                ' WT.' . ($lost > 0 ? " Agentenverluste: {$lost}." : '');
            header('Location: ' . url('/game/' . $this->slug . '/intel?ziel=' . $tid)); exit;
        }
        header('Location: ' . url('/game/' . $this->slug . '/intel?bericht=' . $mission . '&ziel=' . $tid));
        exit;
    }

    // ─── Dossier eines Ziels (alte URL) ───────────────────────────────────────
    public function target(array $params): void
    {
        header('Location: ' . url('/game/' . $params['slug'] . '/intel?dossier=' . (int)($params['target'] ?? 0)));
        exit;
    }

    /** Alte Bericht-URL → Dossier. */
    public function report(array $params): void
    {
        $type = preg_replace('/[^a-z_]/', '', (string)($params['type'] ?? ''));
        header('Location: ' . url('/game/' . $params['slug'] . '/intel?bericht=' . $type . '&ziel=' . (int)$params['target']));
        exit;
    }

    /** Spielerstatus (neutral/freundlich/feindlich) für ein Ziel setzen. */
    public function setStatus(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = (int)$this->player['id'];
        $tid = (int)($_POST['target_id'] ?? 0);
        $st  = (int)($_POST['status'] ?? 0);
        Intel::ensureTables($db);
        if ($tid > 0 && isset(Intel::STATUS[$st])) {
            $db->execute(
                "INSERT INTO intel_target_status (owner_id, target_id, status) VALUES (?,?,?) ON DUPLICATE KEY UPDATE status = VALUES(status)",
                [$pid, $tid, $st]
            );
                    }
        header('Location: ' . url('/game/' . $this->slug . '/intel?dossier=' . $tid)); exit;
    }

    /** Zielnotiz speichern (leer = löschen). */
    public function saveNote(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        \DieEwigen\Core\Csrf::verifyOrFail();
        $db  = Database::server($this->slug);
        $tid = (int)($_POST['target_id'] ?? 0);
        if ($tid > 0 && $tid !== (int)$this->player['id']
            && $db->fetchValue("SELECT 1 FROM players WHERE id = ?", [$tid])) {
            \DieEwigen\Core\PlayerNotes::save($db, (int)$this->player['id'], $tid, (string)($_POST['note'] ?? ''));
            $_SESSION['game_toast'] = 'Notiz gespeichert.';
        }
        header('Location: ' . url('/game/' . $this->slug . '/intel?dossier=' . $tid . '#notiz')); exit;
    }

    // ─── Bauen ────────────────────────────────────────────────────────────────
    public function build(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = (int)$this->player['id'];

        // Wie im Original ein Formular für beide Einheiten (qty_probe / qty_agent); alte Form type+quantity bleibt gültig
        $wanted = [
            'probe' => (int)($_POST['qty_probe'] ?? 0),
            'agent' => (int)($_POST['qty_agent'] ?? 0),
        ];
        if (isset($_POST['type'])) $wanted[($_POST['type'] === 'agent') ? 'agent' : 'probe'] = (int)($_POST['quantity'] ?? 0);
        $wanted = array_filter(array_map(fn($q) => max(0, min(999999, $q)), $wanted));
        if (!$wanted) $this->fail('Bitte eine Anzahl eingeben.');

        $techtree  = new \DieEwigen\Models\Techtree($this->player['race']);
        $buildings = $this->playerModel->buildings($pid);
        $research  = $this->playerModel->research($pid);
        $res       = $this->playerModel->resources($pid);
        $done = []; $short = [];

        $db->beginTransaction();
        try {
            foreach ($wanted as $type => $qty) {
                $itemKey = $type === 'agent' ? 'agent' : 'sonde';
                $label   = $type === 'agent' ? 'Agenten' : 'Sonden';
                $def     = $techtree->get('intel', $itemKey);
                if (!$def || !$techtree->requirementsMet('intel', $itemKey, $buildings, $research)) {
                    $short[] = "{$label}: Voraussetzungen fehlen";
                    continue;
                }
                // Wie im Original: so viele bauen, wie die Rohstoffe reichen
                $unitCost = array_filter(array_map('intval', $def['cost'] ?? []));
                $afford   = $qty;
                foreach ($unitCost as $r => $v) $afford = min($afford, (int)floor((float)($res[$r] ?? 0) / $v));
                if ($afford < 1) { $short[] = "{$label}: nicht genug Rohstoffe"; continue; }

                $ticks = max(1, (int)$def['build_ticks']);
                if ($unitCost) {
                    $sets = implode(', ', array_map(fn($r) => "`{$r}` = `{$r}` - ?", array_keys($unitCost)));
                    $db->execute("UPDATE resources SET {$sets} WHERE player_id=?", [...array_map(fn($v) => $v * $afford, array_values($unitCost)), $pid]);
                    foreach ($unitCost as $r => $v) $res[$r] = (float)($res[$r] ?? 0) - $v * $afford;
                }
                $db->insert('build_queue', [
                    'player_id' => $pid, 'type' => $type, 'item_type' => $type, 'quantity' => $afford,
                    'ticks_total' => $ticks, 'ticks_remaining' => $ticks, 'started_at' => date('Y-m-d H:i:s'),
                    'finishes_at' => date('Y-m-d H:i:s', strtotime("+{$ticks} hours")),
                ]);
                $done[] = number_format($afford, 0, ',', '.') . ' ' . $label . ($afford < $qty ? ' (Rohstoffe reichten nicht für ' . number_format($qty, 0, ',', '.') . ')' : '') . " – fertig in {$ticks} WT";
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }

        if ($done)  $_SESSION['game_success'] = 'In Auftrag gegeben: ' . implode(', ', $done) . '.';
        if ($short) $_SESSION['game_error']   = implode('. ', $short) . '.';
        header('Location: ' . url('/game/' . $this->slug . '/intel#bau')); exit;
    }

    // ─── Hilfsmethoden ────────────────────────────────────────────────────────

    /** Ziel aus dem Formular lesen und prüfen (Sektor 1, eigenes System). */
    private function targetFromRequest(Database $db, string $action): array
    {
        $sectorNum  = (int)($_POST['target_sector'] ?? 0);
        $sysNum     = (int)($_POST['target_system'] ?? 0);
        $coordQuery = ($sectorNum > 0 && $sysNum > 0) ? '?action=' . $action . '&target=' . urlencode("{$sectorNum}:{$sysNum}") : '';

        $target = $db->fetchOne(
            "SELECT p.*, sys.system_number, sys.sector_id FROM players p
             JOIN systems sys ON sys.player_id = p.id JOIN sectors sec ON sec.id = sys.sector_id
             WHERE sec.number = ? AND sys.system_number = ?",
            [$sectorNum, $sysNum]
        );
        if (!$target) $this->fail("Ziel {$sectorNum}:{$sysNum} nicht gefunden.", $coordQuery);
        if ((int)$target['id'] === (int)$this->player['id']) $this->fail('Das eigene System kann nicht ausspioniert werden.', $coordQuery);
        if ((int)($this->serverCfg['intel_block_sector1'] ?? 1) === 1
            && ($sectorNum === 1 || Intel::sectorOf($db, (int)$this->player['id']) === 1)) {
            $this->fail('Sektor 1 ist für den Geheimdienst gesperrt – weder von dort noch dorthin sind Einsätze möglich.', $coordQuery);
        }
        return [$target, $coordQuery];
    }

    private function fail(string $msg, string $coordQuery = ''): never
    {
        $_SESSION['game_error'] = $msg;
        header('Location: ' . url('/game/' . $this->slug . '/intel' . $coordQuery));
        exit;
    }

    private function sendMsg(Database $db, int $playerId, string $subject, string $body): void
    {
        $db->insert('messages', [
            'player_id' => $playerId, 'type' => 'intel', 'subject' => $subject, 'body' => $body, 'sent_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
