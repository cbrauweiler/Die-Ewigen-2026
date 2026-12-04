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
        $factor      = Missions::factor($wt, $this->serverCfg);
        $catalog     = $enabled ? Missions::catalog($portal) : [];
        $active      = Missions::active($db, $pid);
        $cooldowns   = Missions::cooldowns($db, $pid, $wt);
        $history     = Missions::history($db, $pid, 10);
        $available   = Missions::available($db, $pid);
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
            'factor'      => $factor,
            'catalog'     => $catalog,
            'scaled'      => $scaled,
            'activeList'  => $active,
            'cooldowns'   => $cooldowns,
            'history'     => $history,
            'available'   => $available,
            'maxActive'   => $maxActive,
            'shipName'    => $shipName,
            'wtMinutes'   => max(1, (int)($this->serverCfg['wt_interval'] ?? 3)),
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
            $r = Missions::start(Database::server($this->slug), Database::portal(), $this->player, $key, $this->serverCfg);
        } catch (\Throwable $e) {
            error_log('[Missions] ' . $e->getMessage());
            $r = ['ok' => false, 'error' => 'Die Mission konnte nicht gestartet werden.'];
        }
        if ($r['ok']) {
            $_SESSION['game_success'] = "Mission „{$r['mission']['name']}“ gestartet – Dauer {$r['mission']['duration_wt']} WT.";
        } else {
            $_SESSION['game_error'] = $r['error'];
        }
        header('Location: ' . url('/game/' . $this->slug . '/missions'));
        exit;
    }
}
