<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Database;
use DieEwigen\Core\Missions;

/** Menüpunkt „Missionen“ (Gebäude Missionszentrale). Regeln in Core\Missions. */
class MissionController extends GameController
{
    public function index(array $params): void
    {
        if (!$this->init($params['slug'])) return;

        $db     = Database::server($this->slug);
        $portal = Database::portal();
        $pid    = (int)$this->player['id'];

        $enabled     = (int)($this->serverCfg['missions_enabled'] ?? 1) === 1;
        $buildings   = $this->playerModel->buildings($pid);
        $hasCenter   = ($buildings[Missions::BUILDING] ?? 0) >= 1;
        $wt          = Missions::roundWt($db);
        $kt          = Missions::roundKt($db);
        $factor      = Missions::factor($wt, $this->serverCfg);
        $catalog     = $enabled ? Missions::catalog($portal) : [];
        $active      = Missions::active($db, $pid);
        $cooldowns   = Missions::cooldowns($db, $pid, $kt);
        $history     = Missions::history($db, $pid, 10);
        $available   = Missions::available($db, $pid);
        $slots       = Missions::fleetSlots($db, $pid, (string)$this->player['race'], $portal);
        $maxActive   = max(1, (int)($this->serverCfg['mission_max_active'] ?? 2));
        $shipName    = Missions::shipNamer($this->player['race']);

        $scaled = [];
        foreach ($catalog as $key => $m) {
            $scaled[$key] = Missions::scaled($m, $factor, $this->serverCfg);
        }

        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        $this->render('missions', [
            'page'        => 'missions',
            'enabled'     => $enabled,
            'hasCenter'   => $hasCenter,
            'wt'          => $wt,
            'kt'          => $kt,
            'slots'       => $slots,
            'factor'      => $factor,
            'catalog'     => $catalog,
            'scaled'      => $scaled,
            'activeList'  => $active,
            'cooldowns'   => $cooldowns,
            'history'     => $history,
            'available'   => $available,
            'maxActive'   => $maxActive,
            'shipName'    => $shipName,
            'ktMinutes'   => max(1, (int)($this->serverCfg['kt_interval'] ?? 12)),
            'missionSabotage' => \DieEwigen\Core\Intel::activeAgainst($db, (int)$pid, $wt)['missions'] ?? 0,
            'missionSabotagePct' => \DieEwigen\Core\Intel::sabotageParams('missions', $this->serverCfg)['effect'],
            'error'       => $error,
            'success'     => $success,
        ]);
    }

    public function start(array $params): void
    {
        if (!$this->init($params['slug'])) return;

        $key = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['mission'] ?? ''));
        try {
            $r = Missions::start(Database::server($this->slug), Database::portal(), $this->player, $key, $this->serverCfg, (int)($_POST['slot'] ?? 0));
        } catch (\Throwable $e) {
            error_log('[Missions] ' . $e->getMessage());
            $r = ['ok' => false, 'error' => 'Die Mission konnte nicht gestartet werden.'];
        }
        if ($r['ok']) {
            $msg = "Mission „{$r['mission']['name']}“ gestartet – Dauer {$r['duration']} KT.";
            if (Missions::isFleetMission($r['mission'])) {
                $msg .= ' ' . Missions::slotName((int)$_POST['slot']) . ' ist unterwegs'
                      . ($r['cargo_pct'] < 100 ? " (Frachtraum reicht für {$r['cargo_pct']} % der Ladung)." : '.');
            }
            $_SESSION['game_success'] = $msg;
        } else {
            $_SESSION['game_error'] = $r['error'];
        }
        header('Location: ' . url('/game/' . $this->slug . '/missions'));
        exit;
    }
}
