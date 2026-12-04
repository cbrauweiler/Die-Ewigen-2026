<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Database;
use DieEwigen\Models\Techtree;

class ProductionController extends GameController
{
    public function index(array $params): void
    {
        if (!$this->init($params['slug'])) return;

        $db       = Database::server($this->slug);
        $pid      = $this->player['id'];
        $tt       = new Techtree($this->player['race']);

        $buildings = $this->playerModel->buildings($pid);
        $research  = $this->playerModel->research($pid);
        $resources = $this->playerModel->resources($pid);

        $hasRaumwerft = isset($buildings['raumwerft']);

        // Schiffs-Definitionen aus Techtree
        $shipDefs = $tt->all('ships');

        // Aktuelle Schiffe in Heimatflotte
        $homeFleet = $db->fetchOne(
            "SELECT * FROM fleets WHERE player_id = ? AND slot_number = 0",
            [$pid]
        );
        $homeShips = $homeFleet ? (json_decode($homeFleet['ships_json'] ?? '{}', true) ?? []) : [];

        // Gesamte Schiffe aller Flotten
        $allShips = $db->fetchAll(
            "SELECT ship_type, SUM(quantity) as total FROM ships WHERE player_id = ? GROUP BY ship_type",
            [$pid]
        );
        $shipCounts = array_column($allShips, 'total', 'ship_type');

        // Aktive Bauwarteschlange (ships)
        $buildQueue = $db->fetchAll(
            "SELECT * FROM build_queue WHERE player_id = ? AND type = 'ship' ORDER BY started_at ASC",
            [$pid]
        );

        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        // Explizit übergeben damit gameVars() nicht überschreibt
        $this->render('production', [
            'page'         => 'production',
            'tt'           => $tt,
            'hasRaumwerft' => $hasRaumwerft,
            'shipDefs'     => $shipDefs,
            'homeShips'    => $homeShips,
            'shipCounts'   => $shipCounts,
            'buildQueue'   => $buildQueue,
            'buildings'    => $buildings,
            'research'     => $research,
            'resources'    => $resources,
            'error'        => $error,
            'success'      => $success,
            'shipyardSabotage' => \DieEwigen\Core\Intel::activeAgainst($db, (int)$pid, \DieEwigen\Core\Missions::roundWt($db))['shipyard'] ?? 0,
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

        if (!isset($buildings['raumwerft'])) {
            $_SESSION['game_error'] = 'Raumwerft erforderlich.';
            header('Location: ' . url('/game/'.$this->slug.'/production')); exit;
        }

        // Geheimdienst-Sabotage: Raumwerft produktionsunfähig
        $sab = \DieEwigen\Core\Intel::activeAgainst($db, $pid, \DieEwigen\Core\Missions::roundWt($db));
        if (isset($sab['shipyard'])) {
            $_SESSION['game_error'] = "Die Raumwerft wurde sabotiert und ist noch {$sab['shipyard']} WT produktionsunfähig.";
            header('Location: ' . url('/game/'.$this->slug.'/production')); exit;
        }

        $qtyMap    = $_POST['qty'] ?? [];
        $resources = $this->playerModel->resources($pid);
        $totalCost = [];
        $orders    = [];

        // Alle Zeilen validieren und Gesamtkosten berechnen
        foreach ($qtyMap as $key => $qty) {
            $qty = (int)$qty;
            if ($qty <= 0) continue;
            $qty = min(999999, $qty);

            $def = $tt->get('ships', $key);
            if (!$def) continue;
            if (!$tt->requirementsMet('ships', $key, $buildings, $research)) continue;

            foreach ($def['cost'] as $res => $baseAmount) {
                $totalCost[$res] = ($totalCost[$res] ?? 0) + $baseAmount * $qty;
            }
            $orders[$key] = ['qty' => $qty, 'def' => $def];
        }

        if (empty($orders)) {
            $_SESSION['game_error'] = 'Keine Einheiten ausgewählt.';
            header('Location: ' . url('/game/'.$this->slug.'/production')); exit;
        }

        // Gesamtkosten prüfen
        foreach ($totalCost as $res => $amount) {
            if ((float)($resources[$res] ?? 0) < $amount) {
                $_SESSION['game_error'] = "Nicht genug ".ucfirst($res)." für die gewählten Einheiten.";
                header('Location: ' . url('/game/'.$this->slug.'/production')); exit;
            }
        }

        // Ressourcen abziehen
        $sets   = implode(', ', array_map(fn($r) => "`{$r}` = `{$r}` - ?", array_keys($totalCost)));
        $db->execute("UPDATE resources SET {$sets} WHERE player_id = ?", [...array_values($totalCost), $pid]);

        // Aufträge einreihen
        $built = [];
        foreach ($orders as $key => ['qty' => $qty, 'def' => $def]) {
            $ticks = $tt->buildTicks('ships', $key, $this->serverCfg, $buildings, $research);
            $db->insert('build_queue', [
                'player_id'       => $pid,
                'type'            => 'ship',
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
        header('Location: ' . url('/game/'.$this->slug.'/production')); exit;
    }
}
