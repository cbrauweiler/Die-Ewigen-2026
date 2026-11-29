<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Database;
use DieEwigen\Models\Techtree;

class DefenseController extends GameController
{
    public function index(array $params): void
    {
        if (!$this->init($params['slug'])) return;

        $db  = Database::server($this->slug);
        $pid = $this->player['id'];
        $tt  = new Techtree($this->player['race']);

        $buildings = $this->playerModel->buildings($pid);
        $research  = $this->playerModel->research($pid);
        $resources = $this->playerModel->resources($pid);

        $hasVerteidigungszentrum = isset($buildings['verteidigungszentrum']);

        $defenseDefs = $tt->all('defenses');

        $allDefenses = $db->fetchAll(
            "SELECT defense_type, quantity FROM defenses WHERE player_id = ?", [$pid]
        );
        $defenseCounts = array_column($allDefenses, 'quantity', 'defense_type');

        $buildQueue = $db->fetchAll(
            "SELECT * FROM build_queue WHERE player_id = ? AND type = 'defense' ORDER BY started_at ASC",
            [$pid]
        );

        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        $this->render('defense', [
            'page'                    => 'defense',
            'tt'                      => $tt,
            'hasVerteidigungszentrum' => $hasVerteidigungszentrum,
            'defenseDefs'             => $defenseDefs,
            'defenseCounts'           => $defenseCounts,
            'buildQueue'              => $buildQueue,
            'buildings'               => $buildings,
            'research'                => $research,
            'resources'               => $resources,
            'error'                   => $error,
            'success'                 => $success,
        ]);
    }

    public function build(array $params): void
    {
        if (!$this->init($params['slug'])) return;

        $db  = Database::server($this->slug);
        $pid = $this->player['id'];
        $tt  = new Techtree($this->player['race']);

        $buildings = $this->playerModel->buildings($pid);
        $research  = $this->playerModel->research($pid);

        if (!isset($buildings['verteidigungszentrum'])) {
            $_SESSION['game_error'] = 'Verteidigungszentrum erforderlich.';
            header('Location: ' . url('/game/'.$this->slug.'/defense')); exit;
        }

        $qtyMap    = $_POST['qty'] ?? [];
        $resources = $this->playerModel->resources($pid);
        $totalCost = [];
        $orders    = [];

        foreach ($qtyMap as $key => $qty) {
            $qty = (int)$qty;
            if ($qty <= 0) continue;
            $qty = min(999999, $qty);

            $def = $tt->get('defenses', $key);
            if (!$def) continue;
            if (!$tt->requirementsMet('defenses', $key, $buildings, $research)) continue;

            foreach ($def['cost'] as $res => $baseAmount) {
                $totalCost[$res] = ($totalCost[$res] ?? 0) + $baseAmount * $qty;
            }
            $orders[$key] = ['qty' => $qty, 'def' => $def];
        }

        if (empty($orders)) {
            $_SESSION['game_error'] = 'Keine Einheiten ausgewählt.';
            header('Location: ' . url('/game/'.$this->slug.'/defense')); exit;
        }

        foreach ($totalCost as $res => $amount) {
            if ((float)($resources[$res] ?? 0) < $amount) {
                $_SESSION['game_error'] = "Nicht genug ".ucfirst($res)." für die gewählten Einheiten.";
                header('Location: ' . url('/game/'.$this->slug.'/defense')); exit;
            }
        }

        $sets = implode(', ', array_map(fn($r) => "`{$r}` = `{$r}` - ?", array_keys($totalCost)));
        $db->execute("UPDATE resources SET {$sets} WHERE player_id = ?", [...array_values($totalCost), $pid]);

        $built = [];
        foreach ($orders as $key => ['qty' => $qty, 'def' => $def]) {
            $ticks = $tt->buildTicks('defenses', $key, $this->serverCfg, $buildings, $research);
            $db->insert('build_queue', [
                'player_id'       => $pid,
                'type'            => 'defense',
                'item_type'       => $key,
                'level_target'    => 1,
                'quantity'        => $qty,
                'ticks_total'     => $ticks,
                'ticks_remaining' => $ticks,
                'started_at'      => date('Y-m-d H:i:s'),
                'finishes_at'     => date('Y-m-d H:i:s', strtotime("+{$ticks} hours")),
            ]);
            $built[] = "{$qty}× {$def['name']}";
        }

        $_SESSION['game_success'] = 'In Produktion: ' . implode(', ', $built);
        header('Location: ' . url('/game/'.$this->slug.'/defense')); exit;
    }
}
