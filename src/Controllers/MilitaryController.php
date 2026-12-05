<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Database;
use DieEwigen\Core\FleetDispatcher;
use DieEwigen\Models\Techtree;

class MilitaryController extends GameController
{
    public function index(array $params): void
    {
        if (!$this->init($params['slug'])) return;

        $db  = Database::server($this->slug);
        $pid = $this->player['id'];
        $tt  = new Techtree($this->player['race']);

        $buildings = $this->playerModel->buildings($pid);
        $research  = $this->playerModel->research($pid);
        $shipDefs  = $tt->all('ships');
        $hasRaumwerft = isset($buildings['raumwerft']);

        // 4 Flotten: Slot 0 = Heimat, 1-3 = Einsatzflotten
        $fleets = [];
        for ($slot = 0; $slot <= 3; $slot++) {
            $f = $db->fetchOne(
                "SELECT * FROM fleets WHERE player_id = ? AND slot_number = ?",
                [$pid, $slot]
            );
            if (!$f) {
                // Heimatflotte anlegen falls nicht vorhanden
                $db->insert('fleets', [
                    'player_id'   => $pid,
                    'slot_number' => $slot,
                    'ships_json'  => '{}',
                    'status'      => 'home',
                    'mission'     => null,
                ]);
                $f = $db->fetchOne(
                    "SELECT * FROM fleets WHERE player_id = ? AND slot_number = ?",
                    [$pid, $slot]
                );
            }
            $f['ships'] = json_decode($f['ships_json'] ?? '{}', true) ?? [];

            // Zielkoordinaten für unterwegs/verteidigende Flotten nachladen
            $f['target_sector'] = null;
            $f['target_system'] = null;
            $f['target_name']   = null;
            if (!empty($f['target_player_id'])
                && in_array($f['status'], ['outbound', 'defending'], true)) {
                $t = $db->fetchOne(
                    "SELECT sec.number AS target_sector, sys.system_number AS target_system, p.player_name AS target_name
                     FROM players p
                     JOIN systems sys ON sys.player_id = p.id
                     JOIN sectors sec ON sec.id = sys.sector_id
                     WHERE p.id = ?",
                    [$f['target_player_id']]
                );
                if ($t) {
                    $f['target_sector'] = (int)$t['target_sector'];
                    $f['target_system'] = (int)$t['target_system'];
                    $f['target_name']   = $t['target_name'];
                }
            }

            $fleets[$slot] = $f;
        }

        // Alle Schiffe des Spielers (Gesamtbestand)
        $allShipRows = $db->fetchAll(
            "SELECT ship_type, quantity FROM ships WHERE player_id = ?", [$pid]
        );
        $totalShips = array_column($allShipRows, 'quantity', 'ship_type');

        // Alle erforschten Schiffstypen ergänzen (auch wenn 0 Schiffe gebaut)
        foreach ($shipDefs as $key => $def) {
            if ($tt->requirementsMet('ships', $key, $buildings, $research)) {
                if (!isset($totalShips[$key])) $totalShips[$key] = 0;
            }
        }

        // Vorausgefüllte Koordinate aus Sektoransicht
        $targetCoord = $_GET['target'] ?? '';
        [$targetSector, $targetSystem] = array_pad(explode(':', $targetCoord, 2), 2, '');

        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        $this->render('military', [
            'page'          => 'military',
            'tt'            => $tt,
            'shipDefs'      => $shipDefs,
            'fleets'        => $fleets,
            'totalShips'    => $totalShips,
            'buildings'     => $buildings,
            'research'      => $research,
            'hasRaumwerft'  => $hasRaumwerft,
            'targetSector'  => $targetSector,
            'targetSystem'  => $targetSystem,
            'error'         => $error,
            'success'       => $success,
        ]);
    }

    // Schiffe zwischen Flotten umverteilen
    public function assignFleets(array $params): void
    {
        if (!$this->init($params['slug'])) return;

        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        // ships[key][slot] = anzahl
        $assignments = $_POST['ships'] ?? [];
        $allShipRows = $db->fetchAll("SELECT ship_type, quantity FROM ships WHERE player_id=?", [$pid]);
        $totalShips  = array_column($allShipRows, 'quantity', 'ship_type');

        // Schiffe die in unterwegs/rückkehrenden Flotten gebunden sind, NICHT änderbar
        // → zählen nicht zum "verfügbaren" Bestand
        $movingFleets = $db->fetchAll(
            "SELECT ships_json, slot_number FROM fleets
             WHERE player_id=? AND status IN ('outbound','returning','mission')",
            [$pid]
        );
        $movingShips = []; // ship_type → anzahl in bewegung
        foreach ($movingFleets as $mf) {
            $ms = json_decode($mf['ships_json'] ?? '{}', true) ?? [];
            foreach ($ms as $k => $q) $movingShips[$k] = ($movingShips[$k] ?? 0) + (int)$q;
        }
        $movingSlots = array_column($movingFleets, 'slot_number'); // welche Slots unterwegs sind

        // Für jeden Schiffstyp: Summe der NICHT-unterwegs Slots <= Bestand minus unterwegs
        $errors = [];
        $newFleets = [0=>[], 1=>[], 2=>[], 3=>[]];

        foreach ($assignments as $shipKey => $slotQtys) {
            $totalAssigned = 0;
            foreach ($slotQtys as $slot => $qty) {
                $slot = (int)$slot;
                if (in_array($slot, $movingSlots)) continue; // unterwegs → überspringen
                $totalAssigned += max(0, (int)$qty);
            }
            $have      = (int)($totalShips[$shipKey] ?? 0);
            $inMotion  = (int)($movingShips[$shipKey] ?? 0);
            $available = $have - $inMotion; // nur stationierte Schiffe sind umverteilbar

            if ($totalAssigned > $available) {
                $shipDef = $db->fetchOne("SELECT general_name FROM techtree_items WHERE \`key\`=?", [$shipKey]);
                $name    = $shipDef['general_name'] ?? $shipKey;
                $errors[] = "Zu viele {$name}: {$totalAssigned} zugewiesen, nur {$available} verfügbar ({$inMotion} unterwegs).";
                continue;
            }
            foreach ($slotQtys as $slot => $qty) {
                $slot = (int)$slot;
                if ($slot < 0 || $slot > 3) continue;
                if (in_array($slot, $movingSlots)) continue; // unterwegs-Slots nicht überschreiben
                $newFleets[$slot][$shipKey] = max(0, (int)$qty);
            }
        }

        if ($errors) {
            $_SESSION['game_error'] = implode(' ', $errors);
            header('Location: ' . url('/game/'.$this->slug.'/military')); exit;
        }

        // Flotten speichern – NUR stationierte Slots (keine outbound/returning)
        for ($slot = 0; $slot <= 3; $slot++) {
            if (in_array($slot, $movingSlots)) continue; // unterwegs → nicht anfassen
            $json = json_encode(array_filter($newFleets[$slot] ?? [], fn($q) => $q > 0));
            $db->execute(
                "UPDATE fleets SET ships_json = ? WHERE player_id = ? AND slot_number = ?",
                [$json, $pid, $slot]
            );
        }

        $_SESSION['game_success'] = 'Flottenaufstellung gespeichert.';
        header('Location: ' . url('/game/'.$this->slug.'/military')); exit;
    }

    // Flotte losschicken (Angriff / Verteidigung)
    public function sendFleet(array $params): void
    {
        if (!$this->init($params['slug'])) return;

        $slot    = (int)($_POST['slot'] ?? 1);
        $mission = $_POST['mission'] ?? 'attack'; // attack | defend1 | defend2 | defend3
        if ($slot < 1 || $slot > 3) { header('Location: ' . url('/game/'.$this->slug.'/military')); exit; }

        // Regeln, Reisezeit, Erkennung, Benachrichtigung: gemeinsam mit den NPCs
        $dispatcher = new FleetDispatcher(Database::server($this->slug), $this->slug, $this->serverCfg);
        $result = $dispatcher->send(
            $this->player, $slot, $mission,
            (int)($_POST['target_sector'] ?? 0), (int)($_POST['target_system'] ?? 0)
        );

        if (!$result['ok']) {
            $_SESSION['game_error'] = $result['error'];
        } else {
            $missionLabels = ['attack'=>'Angriff','defend1'=>'Verteidigung (1 KT)','defend2'=>'Verteidigung (2 KT)','defend3'=>'Verteidigung (3 KT)'];
            $missionLabel  = $missionLabels[$mission] ?? 'Mission';
            $_SESSION['game_success'] = "Flotte {$slot} auf dem Weg zu " . (int)$_POST['target_sector'] . ':' . (int)$_POST['target_system']
                . " ({$missionLabel}, ETA: {$result['eta']}).";
        }
        header('Location: ' . url('/game/'.$this->slug.'/military')); exit;
    }

    // Flotte zurückrufen
    public function recallFleet(array $params): void
    {
        if (!$this->init($params['slug'])) return;

        $db   = Database::server($this->slug);
        $pid  = $this->player['id'];
        $slot = (int)($params['slot'] ?? 1);

        $fleet = $db->fetchOne("SELECT * FROM fleets WHERE player_id=? AND slot_number=?", [$pid, $slot]);
        if ($fleet && in_array($fleet['status'], ['outbound', 'defending'])) {
            $ticksLeft  = (int)($fleet['arrives_in_ticks'] ?? 0);
            $ticksTotal = (int)($fleet['ticks_total'] ?? $ticksLeft);

            // Vor dem UPDATE merken — die Spalten werden gleich genullt.
            $prevTargetId = (int)($fleet['target_player_id'] ?? 0);
            $prevMission  = $fleet['mission'] ?? '';
            $prevDetected = (int)($fleet['detected'] ?? 0);
            $prevStatus   = $fleet['status'];

            if ($fleet['status'] === 'outbound' && $ticksLeft >= $ticksTotal) {
                // Noch kein KT geflogen → sofort zurück
                $db->execute(
                    "UPDATE fleets SET status='home', mission=NULL, target_player_id=NULL,
                     arrives_in_ticks=NULL, ticks_total=NULL, defend_ticks=NULL, defend_ticks_remaining=NULL
                     WHERE player_id=? AND slot_number=?",
                    [$pid, $slot]
                );
                $_SESSION['game_success'] = "Flotte {$slot} sofort zurückgekehrt (noch nicht abgeflogen).";
            } else {
                // Rückreisezeit = bereits zurückgelegte Strecke (outbound) oder volle Distanz (defending)
                $returnTicks = ($prevStatus === 'defending')
                    ? $ticksTotal
                    : ($ticksTotal - $ticksLeft);
                if ($returnTicks < 1) $returnTicks = 1;

                $db->execute(
                    "UPDATE fleets SET status='returning', mission='return', target_player_id=NULL,
                     arrives_in_ticks=?, defend_ticks=NULL, defend_ticks_remaining=NULL
                     WHERE player_id=? AND slot_number=?",
                    [$returnTicks, $pid, $slot]
                );
                $_SESSION['game_success'] = "Flotte {$slot} wurde zurückgerufen (Rückreise: {$returnTicks} KT).";
            }

            // Ziel benachrichtigen — nur wenn der Anflug ursprünglich sichtbar
            // war (Angriff: scanner-detected=1; Defend: immer detected=1).
            // Verteidigende Flotten waren bereits am Ziel angekommen ("Verstärkung
            // angekommen"-Nachricht), Angreifer waren erkannt — beide Seiten sollen
            // sehen, dass der Anflug abgebrochen wurde.
            if ($prevTargetId > 0 && $prevDetected === 1) {
                $mySys = $db->fetchOne(
                    "SELECT sec.number AS sn, sys.system_number AS sys_n, p.player_name
                     FROM players p JOIN systems sys ON sys.player_id = p.id
                     JOIN sectors sec ON sec.id = sys.sector_id
                     WHERE p.id = ?",
                    [$pid]
                );
                $origin = $mySys
                    ? "{$mySys['sn']}:{$mySys['sys_n']} ({$mySys['player_name']})"
                    : 'unbekannter Herkunft';
                $isAttack = ($prevMission === 'attack');
                $subject  = $isAttack
                    ? '↩ Feindliche Flotte zurückgezogen'
                    : '↩ Verbündete Flotte zurückgezogen';
                $body = $isAttack
                    ? ($prevStatus === 'defending'
                        ? "Die feindliche Flotte von {$origin} hat sich zurückgezogen."
                        : "Die feindliche Flotte von {$origin} hat sich vor dem Einschlag zurückgezogen.")
                    : ($prevStatus === 'defending'
                        ? "Die verbündete Flotte von {$origin} hat sich zurückgezogen."
                        : "Die verbündete Flotte von {$origin} hat sich zurückgezogen.");
                $db->insert('messages', [
                    'player_id' => $prevTargetId,
                    'type'      => 'combat',
                    'subject'   => $subject,
                    'body'      => $body,
                    'sent_at'   => date('Y-m-d H:i:s'),
                ]);
            }

            ActionLog::player($this->slug, $pid, 'fleet_recall', [
                'slot'        => $slot,
                'prev_status' => $prevStatus,
            ]);
        } else {
            $_SESSION['game_error'] = "Flotte {$slot} kann nicht zurückgerufen werden.";
        }
        header('Location: ' . url('/game/'.$this->slug.'/military')); exit;
    }
}
