<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Database;

class IntelController extends GameController
{
    // ─── Hauptseite ───────────────────────────────────────────────────────────
    public function index(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page = 'intel';
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        // Gebäude-Voraussetzungen
        $buildings = $this->playerModel->buildings($pid);
        $research  = $this->playerModel->research($pid);
        $hasGeheimdienst      = isset($buildings['geheimdienst']);
        $hasTransmitterfeld   = isset($research['virtuelles_transmitterfeld']) || isset($research['transmitter_technologie']);
        $hasTarnfeld          = isset($research['geheimdienstausbildung']); // Tarnfeld

        // Bestand
        try {
            $probes = (int)($db->fetchValue("SELECT quantity FROM intel_probes WHERE player_id=?", [$pid]) ?? 0);
            $agents = (int)($db->fetchValue("SELECT quantity FROM intel_agents WHERE player_id=?", [$pid]) ?? 0);
        } catch (\Throwable $e) {
            $probes = 0; $agents = 0;
        }

        // Bauwarteschlange (Sonden + Agenten)
        try {
            $buildQueue = $db->fetchAll(
                "SELECT * FROM build_queue WHERE player_id=? AND type IN ('probe','agent') ORDER BY ticks_remaining ASC",
                [$pid]
            );
        } catch (\Throwable $e) {
            $buildQueue = [];
        }

        // Bau-Definitionen für Sonden + Agenten direkt aus dem Techtree.
        // Damit fließen Kosten, Bauzeit und Voraussetzungen aus dem Editor in
        // die UI ein — kein Detour mehr über server_config.
        $techtree    = new \DieEwigen\Models\Techtree($this->player['race']);
        $probeDef    = $techtree->get('intel', 'sonde') ?? [];
        $agentDef    = $techtree->get('intel', 'agent') ?? [];
        $probeMissing = $techtree->missingRequirements('intel', 'sonde', $buildings, $research);
        $agentMissing = $techtree->missingRequirements('intel', 'agent', $buildings, $research);

        // Vorausgefüllte Koordinate (aus Sektoransicht ?target=X:Y oder ?action=probe&target=)
        $targetCoord = trim($_GET['target'] ?? '');
        $action      = $_GET['action'] ?? 'probe';

        // Letzte Missionen — mehr Rohzeilen ziehen, weil die View nach Ziel
        // gruppiert und sonst stark zusammenfaltet.
        try {
            $lastMissions = $db->fetchAll(
                "SELECT m.*, tp.player_name AS target_name,
                        sys.system_number AS target_sys_num, sec.number AS target_sector
                 FROM intel_missions m
                 JOIN players tp ON tp.id = m.target_id
                 JOIN systems sys ON sys.player_id = tp.id
                 JOIN sectors sec ON sec.id = sys.sector_id
                 WHERE m.attacker_id = ?
                 ORDER BY m.executed_at DESC LIMIT 50",
                [$pid]
            );
        } catch (\Throwable $e) {
            $lastMissions = [];
        }

        // Nach Ziel gruppieren — Reihenfolge bleibt nach Letztzugriff sortiert.
        $missionsByTarget = [];
        foreach ($lastMissions as $m) {
            $tid = (int)$m['target_id'];
            if (!isset($missionsByTarget[$tid])) {
                $missionsByTarget[$tid] = [
                    'target_id'      => $tid,
                    'target_name'    => $m['target_name'],
                    'target_sector'  => $m['target_sector'],
                    'target_sys_num' => $m['target_sys_num'],
                    'last_at'        => $m['executed_at'],
                    'missions'       => [],
                ];
            }
            $missionsByTarget[$tid]['missions'][] = $m;
        }

        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        $this->render('intel', get_defined_vars());
    }

    // ─── Sonde abschicken ─────────────────────────────────────────────────────
    public function sendProbe(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $buildings = $this->playerModel->buildings($pid);
        $research  = $this->playerModel->research($pid);
        if (!isset($buildings['geheimdienst'])) {
            $_SESSION['game_error'] = 'Geheimdienst-Gebäude erforderlich.';
            header('Location: ' . url('/game/'.$this->slug.'/intel')); exit;
        }

        $sectorNum = (int)($_POST['target_sector'] ?? $_GET['target_sector'] ?? explode(':', $_GET['target'] ?? '')[0] ?? 0);
        $sysNum    = (int)($_POST['target_system'] ?? $_GET['target_system'] ?? explode(':', $_GET['target'] ?? '')[1] ?? 0);
        $coord = "{$sectorNum}:{$sysNum}";
        $coordQuery = ($sectorNum > 0 && $sysNum > 0) ? '?target=' . urlencode($coord) : '';

        $target = $this->resolveTarget($sectorNum, $sysNum, $db);
        if (!$target) {
            $_SESSION['game_error'] = "Ziel '{$coord}' nicht gefunden.";
            header('Location: ' . url('/game/'.$this->slug.'/intel' . $coordQuery)); exit;
        }
        if ($target['id'] === $pid) {
            $_SESSION['game_error'] = 'Du kannst keine Sonde auf dich selbst schicken.';
            header('Location: ' . url('/game/'.$this->slug.'/intel' . $coordQuery)); exit;
        }

        $probes = (int)($db->fetchValue("SELECT quantity FROM intel_probes WHERE player_id=?", [$pid]) ?? 0);
        if ($probes < 1) {
            $_SESSION['game_error'] = 'Keine Sonden im Bestand.';
            header('Location: ' . url('/game/'.$this->slug.'/intel' . $coordQuery)); exit;
        }

        // Sonde abziehen
        $db->execute("UPDATE intel_probes SET quantity = GREATEST(0, quantity-1) WHERE player_id=?", [$pid]);

        // Daten sammeln
        $report = $this->gatherProbeData($target['id'], $db);
        $this->saveReport($pid, $target['id'], 'probe', $report, $db);

        // Erkennung: Scanner-Gebäude des Ziels bestimmen die Chance.
        // Stärkster vorhandener Scanner zählt (15 / 30 / 45 %).
        $targetBuildings = $db->fetchAll(
            "SELECT building_type FROM buildings WHERE player_id = ?",
            [$target['id']]
        );
        $targetSet    = array_flip(array_column($targetBuildings, 'building_type'));
        $detectChance = match (true) {
            isset($targetSet['neutronenscanner']) => 0.45,
            isset($targetSet['tachyonscanner'])   => 0.30,
            isset($targetSet['weltraumscanner'])  => 0.15,
            default                               => 0.0,
        };

        $detected = $detectChance > 0 && (mt_rand(0, 10000) / 10000) <= $detectChance;
        if ($detected) {
            $myCoords = $db->fetchOne(
                "SELECT sec.number AS sec_num, sys.system_number AS sys_num
                  FROM systems sys JOIN sectors sec ON sec.id=sys.sector_id WHERE sys.player_id=?",
                [$pid]
            );
            $coordStr = $myCoords ? "{$myCoords['sec_num']}:{$myCoords['sys_num']}" : '?:?';
            $this->sendMsg(
                $db,
                $target['id'],
                '🔭 Sonde entdeckt',
                "Eine Sonde aus {$coordStr} wurde in deinem System entdeckt."
            );
        }

        $_SESSION['game_success'] = "Sonde erfolgreich abgeschickt." . ($detected ? " Das Ziel wurde informiert." : "");
        header('Location: ' . url('/game/'.$this->slug.'/intel/report/'.$target['id'].'/probe' . $coordQuery));
        exit;
    }

    // ─── Agenten abschicken ───────────────────────────────────────────────────
    public function sendAgents(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $buildings = $this->playerModel->buildings($pid);
        if (!isset($buildings['geheimdienst'])) {
            $_SESSION['game_error'] = 'Geheimdienst-Gebäude erforderlich.';
            header('Location: ' . url('/game/'.$this->slug.'/intel')); exit;
        }

        $sectorNum = (int)($_POST['target_sector'] ?? 0);
        $sysNum    = (int)($_POST['target_system']  ?? 0);
        $coord   = "{$sectorNum}:{$sysNum}";
        $coordQuery = ($sectorNum > 0 && $sysNum > 0) ? '?target=' . urlencode($coord) : '';
        $mission = $_POST['mission'] ?? 'technology';
        $count   = max(1, (int)($_POST['agent_count'] ?? 1));
        $validMissions = ['messages','technology','fleet','alliance','systemstatus'];
        if (!in_array($mission, $validMissions)) $mission = 'technology';

        $target = $this->resolveTarget($sectorNum, $sysNum, $db);
        if (!$target) {
            $_SESSION['game_error'] = "Ziel '{$coord}' nicht gefunden.";
            header('Location: ' . url('/game/'.$this->slug.'/intel' . $coordQuery)); exit;
        }

        $myAgents  = (int)($db->fetchValue("SELECT quantity FROM intel_agents WHERE player_id=?", [$pid]) ?? 0);
        $count     = min($count, $myAgents);
        if ($count < 1) {
            $_SESSION['game_error'] = 'Keine Agenten im Bestand.';
            header('Location: ' . url('/game/'.$this->slug.'/intel' . $coordQuery)); exit;
        }

        $targetAgents = (int)($db->fetchValue("SELECT quantity FROM intel_agents WHERE player_id=?", [$target['id']]) ?? 0);
        $successMax   = (float)($this->serverCfg['agent_success_max'] ?? 0.90);
        $successBase  = round(1.0 - $successMax, 4); // Umkehrwert
        $lossRate     = (float)($this->serverCfg['agent_loss_on_fail'] ?? 0.10);
        $convertRate  = (float)($this->serverCfg['agent_convert_rate'] ?? 0.20);

        // Erfolgswahrscheinlichkeit
        $successRate = $count > $targetAgents ? $successMax : $successBase;
        $success     = (mt_rand(0, 10000) / 10000) <= $successRate;

        $agentsLost = 0;
        if ($success) {
            // Agenten werden eingesetzt aber kehren zurück - kein Abzug bei Erfolg
            // Daten sammeln & speichern
            $report = $this->gatherAgentData($mission, $target['id'], $db, $pid);
            $this->saveReport($pid, $target['id'], $mission, $report, $db);
            // Ziel NICHT informieren bei Erfolg
        } else {
            // Misserfolg: Agenten verlieren
            $agentsLost = max(1, (int)ceil($count * $lossRate));
            $db->execute("UPDATE intel_agents SET quantity = GREATEST(0, quantity-?) WHERE player_id=?", [$agentsLost, $pid]);
            // Konvertierung
            $converted = max(0, (int)floor($agentsLost * $convertRate));
            if ($converted > 0) {
                $db->execute(
                    "INSERT INTO intel_agents (player_id, quantity) VALUES (?,?) ON DUPLICATE KEY UPDATE quantity=quantity+?",
                    [$target['id'], $converted, $converted]
                );
            }
            // Ziel informieren
            $mySector = $db->fetchValue(
                "SELECT sec.number FROM systems sys JOIN sectors sec ON sec.id=sys.sector_id WHERE sys.player_id=?",
                [$pid]
            );
            $msg = "Ein feindlicher Agenteneinsatz aus Sektor {$mySector} wurde enttarnt. " .
                   "{$agentsLost} Agent(en) wurden gefangen genommen" .
                   ($converted > 0 ? " und {$converted} davon konvertiert." : ".");
            $this->sendMsg($db, $target['id'], 'Agenteneinsatz enttarnt', $msg);
        }

        // Protokoll
        $db->insert('intel_missions', [
            'attacker_id' => $pid,
            'target_id'   => $target['id'],
            'mission'     => $mission,
            'agents_sent' => $count,
            'success'     => $success ? 1 : 0,
            'agents_lost' => $agentsLost,
            'executed_at' => date('Y-m-d H:i:s'),
        ]);

        if ($success) {
            $_SESSION['game_success'] = "Agentenmission erfolgreich.";
            header('Location: ' . url('/game/'.$this->slug.'/intel/report/'.$target['id'].'/'.$mission . $coordQuery));
        } else {
            $_SESSION['game_error'] = "Agentenmission fehlgeschlagen. {$agentsLost} Agent(en) verloren.";
            header('Location: ' . url('/game/'.$this->slug.'/intel' . $coordQuery));
        }
        exit;
    }

    // ─── Bericht anzeigen ─────────────────────────────────────────────────────
    public function report(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db     = Database::server($this->slug);
        $pid    = $this->player['id'];
        $tid    = (int)$params['target'];
        $type   = $params['type'] ?? 'probe';

        $report = $db->fetchOne(
            "SELECT * FROM intel_reports WHERE owner_id=? AND target_id=? AND type=?",
            [$pid, $tid, $type]
        );
        if (!$report) {
            $_SESSION['game_error'] = 'Kein Bericht vorhanden.';
            header('Location: ' . url('/game/'.$this->slug.'/intel')); exit;
        }
        $data = json_decode($report['data'], true);
        $targetInfo = $db->fetchOne(
            "SELECT p.*, p.player_name AS system_name, sys.system_number, sec.number AS sector_number
             FROM players p JOIN systems sys ON sys.player_id=p.id JOIN sectors sec ON sec.id=sys.sector_id
             WHERE p.id=?", [$tid]
        );

        // Session-Flashes konsumieren, damit die Erfolgsmeldung nach Sonde/Agent
        // direkt auf dem Bericht erscheint (statt erst beim nächsten /intel-Aufruf).
        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        // Koordinate für den Zurück-Link weitergeben.
        $targetCoord = trim($_GET['target'] ?? '');

        $this->render('intel_report', get_defined_vars());
    }

    // ─── Bauen ────────────────────────────────────────────────────────────────
    public function build(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db   = Database::server($this->slug);
        $pid  = $this->player['id'];
        $type = $_POST['type'] ?? 'probe'; // probe|agent
        $maxQty = $type === 'agent' ? 999999 : 9999;
        $qty  = max(1, min($maxQty, (int)($_POST['quantity'] ?? 1)));

        // Voraussetzungen + Kosten + Bauzeit kommen jetzt aus dem Techtree
        // (category='intel'). Sonden = key 'sonde', Agenten = key 'agent'.
        $itemKey  = $type === 'agent' ? 'agent' : 'sonde';
        $techtree = new \DieEwigen\Models\Techtree($this->player['race']);
        $def      = $techtree->get('intel', $itemKey);
        if (!$def) {
            $_SESSION['game_error'] = 'Eintrag im Techtree nicht gefunden.';
            header('Location: ' . url('/game/'.$this->slug.'/intel')); exit;
        }

        $buildings = $this->playerModel->buildings($pid);
        $research  = $this->playerModel->research($pid);
        if (!$techtree->requirementsMet('intel', $itemKey, $buildings, $research)) {
            $missing = $techtree->missingRequirements('intel', $itemKey, $buildings, $research);
            $names   = array_map(fn($m) => $m['name'], $missing);
            $_SESSION['game_error'] = 'Voraussetzungen fehlen: ' . implode(', ', $names);
            header('Location: ' . url('/game/'.$this->slug.'/intel')); exit;
        }

        $unitCost = $def['cost'] ?? [];
        $ticks    = max(1, (int)$def['build_ticks']);
        $costs    = [];
        foreach ($unitCost as $r => $v) {
            $total = (int)$v * $qty;
            if ($total > 0) $costs[$r] = $total;
        }

        $res = $this->playerModel->resources($pid);
        foreach ($costs as $r => $amount) {
            if ((float)($res[$r] ?? 0) < $amount) {
                $_SESSION['game_error'] = "Nicht genug {$r}.";
                header('Location: ' . url('/game/'.$this->slug.'/intel')); exit;
            }
        }

        if (!empty($costs)) {
            $sets = implode(', ', array_map(fn($r) => "`{$r}` = `{$r}` - ?", array_keys($costs)));
            $db->execute("UPDATE resources SET {$sets} WHERE player_id=?", [...array_values($costs), $pid]);
        }

        $db->insert('build_queue', [
            'player_id'       => $pid,
            'type'            => $type,
            'item_type'       => $type,
            'quantity'        => $qty,
            'ticks_total'     => $ticks,
            'ticks_remaining' => $ticks,
            'started_at'      => date('Y-m-d H:i:s'),
            'finishes_at'     => date('Y-m-d H:i:s', strtotime("+{$ticks} hours")),
        ]);

        $label = $type === 'probe' ? 'Sonde(n)' : 'Agent(en)';
        $_SESSION['game_success'] = "{$qty} {$label} in Produktion – fertig in {$ticks} WT.";
        header('Location: ' . url('/game/'.$this->slug.'/intel')); exit;
    }

    // ─── Hilfsmethoden ────────────────────────────────────────────────────────

    private function resolveTarget(int $sectorNum, int $sysNum, Database $db): ?array
    {
        return $db->fetchOne(
            "SELECT p.*, sys.system_number, sys.sector_id
             FROM players p
             JOIN systems sys ON sys.player_id = p.id
             JOIN sectors sec ON sec.id = sys.sector_id
             WHERE sec.number = ? AND sys.system_number = ?",
            [$sectorNum, $sysNum]
        );
    }

    private function gatherProbeData(int $tid, Database $db): array
    {
        $p       = $db->fetchOne("SELECT * FROM players WHERE id=?", [$tid]);
        $res     = $db->fetchOne("SELECT * FROM resources WHERE player_id=?", [$tid]);
        $ships   = $db->fetchAll("SELECT ship_type, quantity FROM ships WHERE player_id=?", [$tid]);
        $defs    = $db->fetchAll("SELECT defense_type, quantity FROM defenses WHERE player_id=?", [$tid]);
        $cols    = (int)($db->fetchValue("SELECT COALESCE(quantity,0) FROM collectors WHERE player_id=?", [$tid]) ?? 0);
        $inBuild = (int)($db->fetchValue(
            "SELECT COALESCE(SUM(quantity),0) FROM build_queue WHERE player_id=? AND type IN ('ship','defense')", [$tid]
        ) ?? 0);
        $bldCount = (int)($db->fetchValue("SELECT COUNT(*) FROM buildings WHERE player_id=?", [$tid]) ?? 0);
        $resCount = (int)($db->fetchValue("SELECT COUNT(*) FROM research WHERE player_id=?", [$tid]) ?? 0);
        $portal  = Database::portal();
        $account = $portal->fetchOne("SELECT username FROM accounts WHERE id=?", [$p['account_id']]);

        $lastActive   = $p['last_active'] ?? null;
        $onlineRecent = $lastActive !== null
            && (time() - strtotime($lastActive)) <= 12 * 3600;

        return [
            'username'      => $p['player_name'] ?: ($account['username'] ?? '—'),
            'race'          => $p['race'],
            'points'        => $p['points'],
            'online_recent' => $onlineRecent,
            'collectors'    => $cols,
            'buildings'   => $bldCount,
            'research'    => $resCount,
            'resources'   => [
                'multiplex' => round((float)($res['multiplex'] ?? 0)),
                'dyharra'   => round((float)($res['dyharra']   ?? 0)),
                'iradium'   => round((float)($res['iradium']   ?? 0)),
                'eternium'  => round((float)($res['eternium']  ?? 0)),
                'tronic'    => round((float)($res['tronic']    ?? 0)),
            ],
            'ships_total' => array_sum(array_column($ships, 'quantity')),
            'defenses'    => array_map(fn($d) => ['type'=>$d['defense_type'],'qty'=>$d['quantity']], $defs),
            'in_build'    => $inBuild,
        ];
    }

    private function gatherAgentData(string $mission, int $tid, Database $db, int $ownerId = 0): array
    {
        switch ($mission) {
            case 'messages':
                // Alle nicht gelöschten Systemmeldungen des Ziels aus den letzten 24 h.
                // Fremde "Feindliche Flotte"-Alarme werden ausgeblendet — eigene
                // (Spy-Angriffe, sofern entdeckt) bleiben sichtbar, da sie den
                // Spy-Spieler-Namen im Body referenzieren.
                $myName = $ownerId
                    ? (string)$db->fetchValue("SELECT player_name FROM players WHERE id=?", [$ownerId])
                    : '';
                $msgs = $db->fetchAll(
                    "SELECT subject, body, type, sent_at FROM messages
                     WHERE player_id = ?
                       AND deleted_at IS NULL
                       AND sent_at >= NOW() - INTERVAL 24 HOUR
                     ORDER BY sent_at DESC",
                    [$tid]
                );
                $filtered = [];
                foreach ($msgs as $m) {
                    $isAttackAlert = str_contains($m['subject'], 'Feindliche Flotte')
                                  || str_starts_with($m['subject'], '⚔');
                    if ($isAttackAlert) {
                        // Nur einblenden wenn es um den eigenen (Spy-)Angriff geht
                        if (!$myName || !str_contains($m['body'], $myName)) continue;
                    }
                    // Body wird im Bericht nicht angezeigt
                    unset($m['body']);
                    $filtered[] = $m;
                }
                return ['messages' => $filtered];

            case 'technology':
                $blds = $db->fetchAll("SELECT building_type FROM buildings WHERE player_id=?", [$tid]);
                $res  = $db->fetchAll("SELECT research_type FROM research WHERE player_id=?", [$tid]);
                return ['buildings' => array_column($blds,'building_type'), 'research' => array_column($res,'research_type')];

            case 'fleet':
                // Heimatflotte (slot 0) und Flotten 1–3
                $fleets = $db->fetchAll(
                    "SELECT slot_number, status, ships_json FROM fleets
                     WHERE player_id = ? AND slot_number BETWEEN 0 AND 3
                     ORDER BY slot_number",
                    [$tid]
                );
                return ['fleets' => $fleets];

            case 'alliance':
                $am = $db->fetchOne("SELECT alliance_id FROM alliance_members WHERE player_id=?", [$tid]);
                if (!$am) return ['alliance' => null];
                $ally = $db->fetchOne("SELECT name, tag FROM alliances WHERE id=?", [$am['alliance_id']]);
                return ['alliance' => $ally];

            case 'systemstatus':
                // Aufträge der eigenen Flotten 1–3 mit ETA — kein Ziel preisgeben
                $fleets = $db->fetchAll(
                    "SELECT slot_number, status, mission, arrives_in_ticks, ticks_total
                     FROM fleets
                     WHERE player_id = ?
                       AND slot_number BETWEEN 1 AND 3
                       AND status IN ('outbound','returning','defending')
                     ORDER BY slot_number",
                    [$tid]
                );
                return ['fleets' => $fleets];

            default:
                return [];
        }
    }

    private function saveReport(int $ownerId, int $targetId, string $type, array $data, Database $db): void
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $db->execute(
            "INSERT INTO intel_reports (owner_id, target_id, type, data, gathered_at)
             VALUES (?,?,?,?,NOW())
             ON DUPLICATE KEY UPDATE data=VALUES(data), gathered_at=NOW()",
            [$ownerId, $targetId, $type, $json]
        );
    }

    private function sendMsg(Database $db, int $playerId, string $subject, string $body): void
    {
        $db->insert('messages', [
            'player_id' => $playerId,
            'type'      => 'intel',
            'subject'   => $subject,
            'body'      => $body,
            'sent_at'   => date('Y-m-d H:i:s'),
        ]);
    }
}
