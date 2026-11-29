<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Database;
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
             WHERE player_id=? AND status IN ('outbound','returning')",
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

        $db   = Database::server($this->slug);
        $pid  = $this->player['id'];
        $slot = (int)($_POST['slot'] ?? 1);
        if ($slot < 1 || $slot > 3) { header('Location: ' . url('/game/'.$this->slug.'/military')); exit; }

        $mission = $_POST['mission'] ?? 'attack'; // attack | defend1 | defend2 | defend3
        $targetSec   = (int)($_POST['target_sector'] ?? 0);
        $targetSys   = (int)($_POST['target_system']  ?? 0);
        $buildings   = $this->playerModel->buildings($pid);

        // Eigener Pause-Status (Urlaubs- oder Löschmodus): keine Flottenbewegungen erlaubt.
        if (!empty($this->player['vacation_started_at'])
            || !empty($this->player['deletion_at'])
            || (!empty($this->player['vacation_until']) && strtotime($this->player['vacation_until']) > time())
        ) {
            $_SESSION['game_error'] = 'Im Urlaubs- oder Löschmodus können keine Flotten verschickt werden.';
            header('Location: ' . url('/game/'.$this->slug.'/military')); exit;
        }

        // Ziel auflösen
        $target = $db->fetchOne(
            "SELECT p.id, p.points FROM players p
             JOIN systems sys ON sys.player_id = p.id
             JOIN sectors sec ON sec.id = sys.sector_id
             WHERE sec.number = ? AND sys.system_number = ?",
            [$targetSec, $targetSys]
        );

        if (!$target) {
            $_SESSION['game_error'] = "Ziel {$targetSec}:{$targetSys} nicht gefunden.";
            header('Location: ' . url('/game/'.$this->slug.'/military')); exit;
        }
        if ($target['id'] === $pid) {
            $_SESSION['game_error'] = 'Du kannst dich nicht selbst angreifen.';
            header('Location: ' . url('/game/'.$this->slug.'/military')); exit;
        }

        // Zwangsurlaub / manueller Urlaub / Löschmodus: Ziel kann nicht angegriffen werden
        if (str_starts_with($mission, 'attack')) {
            $tStatus = $db->fetchOne(
                "SELECT vacation_until, vacation_started_at, deletion_at FROM players WHERE id = ?",
                [$target['id']]
            ) ?: [];
            $isPaused =
                (!empty($tStatus['vacation_until']) && strtotime($tStatus['vacation_until']) > time())
                || !empty($tStatus['vacation_started_at'])
                || !empty($tStatus['deletion_at']);
            if ($isPaused) {
                $_SESSION['game_error'] = 'Dieser Spieler ist im Urlaubs- oder Löschmodus und kann nicht angegriffen werden.';
                header('Location: ' . url('/game/'.$this->slug.'/military')); exit;
            }
        }

        // Flotte prüfen
        $fleet = $db->fetchOne("SELECT * FROM fleets WHERE player_id=? AND slot_number=?", [$pid, $slot]);
        if (!$fleet || empty(json_decode($fleet['ships_json'], true))) {
            $_SESSION['game_error'] = 'Flotte '.($slot).' ist leer.';
            header('Location: ' . url('/game/'.$this->slug.'/military')); exit;
        }
        if ($fleet['status'] !== 'home') {
            $_SESSION['game_error'] = 'Flotte '.($slot).' ist bereits unterwegs.';
            header('Location: ' . url('/game/'.$this->slug.'/military')); exit;
        }

        // Eigenen Sektor ermitteln
        $mySystem = $db->fetchOne(
            "SELECT sys.system_number, sec.number AS sector_number
             FROM systems sys JOIN sectors sec ON sec.id=sys.sector_id WHERE sys.player_id=?", [$pid]
        );
        $mySectorNum = (int)$mySystem['sector_number'];

        // Reisezeit nach Sektor-Distanz:
        // Nah        (eigener Sektor)        = baseSpeed
        // Benachbart (±2 Sektoren um eigen)  = baseSpeed + 1
        // Entfernt   (alles darüber hinaus)  = baseSpeed + 2
        $secDiff = abs($mySectorNum - $targetSec);

        // Punktegrenze prüfen (nur Angriffsmissionen)
        if (str_starts_with($mission, 'attack')) {
            $attackLimit  = (float)($this->serverCfg['attack_point_limit'] ?? 0.4);
            $myPts        = (int)($this->player['points'] ?? 0);
            $minTargetPts = (int)floor($myPts * $attackLimit);
            $targetPts    = (int)$target['points'];
            if ($myPts > 0 && $targetPts < $minTargetPts) {
                $_SESSION['game_error'] = sprintf(
                    'Ziel ist zu schwach (min. %s Punkte erforderlich, Ziel hat %s Punkte).',
                    number_format($minTargetPts, 0, ',', '.'),
                    number_format($targetPts, 0, ',', '.')
                );
                header('Location: ' . url('/game/'.$this->slug.'/military')); exit;
            }
        }

        if ($secDiff === 0) {
            $distCategory = 'near';
        } elseif ($secDiff <= 2) {
            $distCategory = 'adjacent';
        } else {
            $distCategory = 'far';
        }

        // Flottengeschwindigkeit: langsamstes Schiff (gleiche Logik wie Anzeige im Militärmenü)
        $fleet       = $db->fetchOne("SELECT ships_json FROM fleets WHERE player_id=? AND slot_number=?", [$pid, $slot]);
        $fShips      = json_decode($fleet['ships_json'] ?? '{}', true) ?? [];
        $defaultSpds = ['jaeger'=>2,'jagdboot'=>2,'zerstoerer'=>3,'kreuzer'=>3,'schlachtschiff'=>4,'bomber'=>3,'transmitterschiff'=>2,'traeger'=>4];
        $portalDb    = \DieEwigen\Core\Database::portal();

        // Stats aller eingesetzten Schiffstypen einmalig laden — race_stats mergen,
        // damit capacity/speed/support rassenspezifisch greift.
        $shipStats = [];
        $shipKeys  = array_keys(array_filter($fShips, fn($q) => (int)$q > 0));
        if ($shipKeys) {
            $ph   = implode(',', array_fill(0, count($shipKeys), '?'));
            $rows = $portalDb->fetchAll(
                "SELECT `key`, stats, race_stats FROM techtree_items WHERE category='ships' AND `key` IN ($ph)",
                $shipKeys
            );
            $myRace = $this->player['race'] ?? 'eternal';
            $overridable = ['hp','attack','defense','speed','capacity','capacity_needed','support_carries','support_needs'];
            foreach ($rows as $r) {
                $s  = json_decode($r['stats']      ?? '{}', true) ?: [];
                $rs = json_decode($r['race_stats'] ?? '{}', true) ?: [];
                if (!empty($rs[$myRace]) && is_array($rs[$myRace])) {
                    foreach ($overridable as $f) {
                        if (isset($rs[$myRace][$f])) $s[$f] = $rs[$myRace][$f];
                    }
                }
                $shipStats[$r['key']] = $s;
            }
        }

        // Trägerkapazität aus stats.capacity (Kreuzer 20, Schlachter 30, Träger 50, …)
        $carrierCap = 0;
        foreach ($fShips as $skey => $qty) {
            if ($qty <= 0) continue;
            $cap = (int)($shipStats[$skey]['capacity'] ?? 0);
            if ($cap > 0) $carrierCap += (int)$qty * $cap;
        }
        $jaegerCnt = (int)($fShips['jaeger'] ?? 0);
        $carriedJ  = min($jaegerCnt, $carrierCap);

        $baseSpeed = 0;
        foreach ($fShips as $skey => $qty) {
            if ($qty <= 0) continue;
            if ($skey === 'jaeger' && $carriedJ >= $qty) continue;
            $spd = (int)($shipStats[$skey]['speed'] ?? 0);
            if ($spd === 0) $spd = $defaultSpds[$skey] ?? 3;
            if ($spd > $baseSpeed) $baseSpeed = $spd;
        }
        if ($baseSpeed === 0) $baseSpeed = 2;

        $travelTime = match($distCategory) {
            'near'     => $baseSpeed,
            'adjacent' => $baseSpeed + 1,
            default    => $baseSpeed + 2,
        };

        $dbMission = str_starts_with($mission, 'defend') ? 'defend' : 'attack';
        $isAttack  = ($dbMission === 'attack');

        $myResSet = array_flip(array_column(
            $db->fetchAll("SELECT research_type FROM research WHERE player_id=?", [$pid]),
            'research_type'
        ));
        $targetBldSet = array_flip(array_column(
            $db->fetchAll("SELECT building_type FROM buildings WHERE player_id=?", [$target['id']]),
            'building_type'
        ));

        if ($isAttack) {
            // Sprungfeldbegrenzer beim Ziel: +1 KT.
            // Sprungfeldfrequenzmodulator beim Angreifer hebt diesen wieder auf.
            if (isset($targetBldSet['sprungfeldbegrenzer'])
                && !isset($myResSet['sprungfeldfrequenzmodulator'])) {
                $travelTime++;
            }
            // Sektor-Sprungfeldbegrenzer (Sektorkommandanten-Gebäude im Zielsektor): +1 KT.
            // Wird nicht durch den Modulator aufgehoben.
            try {
                $commanderId = (int) ($db->fetchValue(
                    "SELECT commander_id FROM sectors WHERE number = ?", [$targetSec]
                ) ?? 0);
                if ($commanderId > 0) {
                    $hasSectorLimiter = (bool) $db->fetchOne(
                        "SELECT 1 FROM buildings
                         WHERE player_id = ? AND building_type = 'sektorsprungfeldbegrenzer'",
                        [$commanderId]
                    );
                    if ($hasSectorLimiter) $travelTime++;
                }
            } catch (\Throwable $e) {
                // Sektorpolitik (commander_id / Sektorgebäude) noch nicht eingerichtet → ignorieren
            }
        }

        // Verteidigungsdauer aus Mission ableiten
        $defendTicks = match($mission) {
            'defend1' => 1,
            'defend2' => 2,
            'defend3' => 3,
            default   => 0,
        };

        // Scanner-Erkennung beim Ziel (einmalig beim Absenden)
        $detected = 0;
        if ($isAttack) {
            if (isset($targetBldSet['neutronenscanner'])) {
                $detected = 1; // 100%
            } elseif (isset($targetBldSet['tachyonscanner'])) {
                $detected = mt_rand(1,100) <= 66 ? 1 : 0;
            } elseif (isset($targetBldSet['weltraumscanner'])) {
                $detected = mt_rand(1,100) <= 33 ? 1 : 0;
            }

            // Systemnachricht bei Erkennung
            if ($detected) {
                $mySys = $db->fetchOne(
                    "SELECT sec.number AS sn, sys.system_number AS sys_n, p.player_name
                     FROM players p JOIN systems sys ON sys.player_id=p.id JOIN sectors sec ON sec.id=sys.sector_id
                     WHERE p.id=?", [$pid]
                );
                $origin = "{$mySys['sn']}:{$mySys['sys_n']} ({$mySys['player_name']})";
                $shipCount = array_sum(array_map('intval', $fShips));
                $db->insert('messages', [
                    'player_id' => $target['id'],
                    'type'      => 'combat',
                    'subject'   => '⚔ Feindliche Flotte entdeckt',
                    'body'      => "Eine feindliche Flotte von {$origin} wurde entdeckt!\nSchiffe: {$shipCount} | ETA: {$travelTime}",
                    'sent_at'   => date('Y-m-d H:i:s'),
                ]);
            }
        } else {
            $detected = 1; // Verteidiger immer sichtbar
            // Systemnachricht für verteidigende Flotte
            $mySys = $db->fetchOne(
                "SELECT sec.number AS sn, sys.system_number AS sys_n, p.player_name
                 FROM players p JOIN systems sys ON sys.player_id=p.id JOIN sectors sec ON sec.id=sys.sector_id
                 WHERE p.id=?", [$pid]
            );
            $origin = "{$mySys['sn']}:{$mySys['sys_n']} {$mySys['player_name']}";
            $db->insert('messages', [
                'player_id' => $target['id'],
                'type'      => 'combat',
                'subject'   => '🛡 Verbündete Flotte entdeckt',
                'body'      => "Eine Verteidigungsflotte von {$origin} wurde entdeckt.\nETA: {$travelTime}",
                'sent_at'   => date('Y-m-d H:i:s'),
            ]);
        }

        $db->execute(
            "UPDATE fleets SET status=?, mission=?, target_player_id=?, arrives_in_ticks=?, ticks_total=?, defend_ticks=?, detected=?
             WHERE player_id=? AND slot_number=?",
            ['outbound', $dbMission, $target['id'], $travelTime, $travelTime, $defendTicks ?: null, $detected, $pid, $slot]
        );

        $shipCount = array_sum(array_map('intval', $fShips));
        ActionLog::player($this->slug, $pid, 'fleet_send', [
            'slot'             => $slot,
            'mission'          => $mission,
            'target_player_id' => (int)$target['id'],
            'target_coord'     => "{$targetSec}:{$targetSys}",
            'ships_total'      => $shipCount,
            'eta_kt'           => $travelTime,
        ]);

        $missionLabels = ['attack'=>'Angriff','defend1'=>'Verteidigung (1 KT)','defend2'=>'Verteidigung (2 KT)','defend3'=>'Verteidigung (3 KT)'];
        $missionLabel = $missionLabels[$mission] ?? 'Mission';
        $_SESSION['game_success'] = "Flotte {$slot} auf dem Weg zu {$targetSec}:{$targetSys} ({$missionLabel}, ETA: {$travelTime}).";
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
