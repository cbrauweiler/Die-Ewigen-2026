<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Database;
use DieEwigen\Models\Techtree;

/**
 * BuildController – Gebäude & Forschung starten
 */
class BuildController extends GameController
{
    private function startBuild(string $category, string $type, string $key): void
    {
        $db       = Database::server($this->slug);
        $pid      = $this->player['id'];
        $techtree = new Techtree($this->player['race']);
        $def      = $techtree->get($category, $key);

        if (!$def) {
            $_SESSION['game_error'] = 'Unbekannter Eintrag.';
            return;
        }

        $buildings = $this->playerModel->buildings($pid);
        $research  = $this->playerModel->research($pid);

        // Voraussetzungen prüfen
        if (!$techtree->requirementsMet($category, $key, $buildings, $research)) {
            $_SESSION['game_error'] = 'Voraussetzungen nicht erfüllt.';
            return;
        }

        // Bereits gebaut?
        $currentLevel = 0; // kein Level-System
        $isBuilt = $techtree->isBuilt($category, $key, $buildings, $research);
        if ($isBuilt) {
            $_SESSION['game_error'] = 'Bereits gebaut.';
            return;
        }

        // Forschungszentrum für Forschungen erforderlich
        if ($category === 'research' && !isset($buildings['forschungszentrum'])) {
            $_SESSION['game_error'] = 'Du benötigst zuerst ein ' . $techtree->name('buildings', 'forschungszentrum') . '.';
            return;
        }

        // Bereits in Warteschlange?
        $inQueue = $db->fetchOne(
            "SELECT id FROM build_queue WHERE player_id = ? AND type = ? AND item_type = ?",
            [$pid, $type, $key]
        );
        if ($inQueue) {
            $_SESSION['game_error'] = 'Bereits in der Warteschlange.';
            return;
        }

        // Nur ein Gebäude / eine Forschung gleichzeitig
        if ($type === 'building' || $type === 'research') {
            $activeOfType = $db->fetchOne(
                "SELECT id, item_type FROM build_queue WHERE player_id = ? AND type = ?",
                [$pid, $type]
            );
            if ($activeOfType) {
                $occupiedName = $techtree->name($category, $activeOfType['item_type']) ?: $activeOfType['item_type'];
                $typeLabel = $type === 'building' ? 'Gebäude' : 'Forschung';
                $_SESSION['game_error'] = "Es läuft bereits ein {$typeLabel}-Auftrag: {$occupiedName}. Bitte warte bis dieser abgeschlossen ist.";
                return;
            }
        }

        // Kosten berechnen & prüfen
        $cost = $techtree->cost($category, $key, $currentLevel, $this->serverCfg);
        $resources = $this->playerModel->resources($pid);

        $sets = [];
        foreach ($cost as $res => $amount) {
            if ((float)($resources[$res] ?? 0) < $amount) {
                $_SESSION['game_error'] = "Nicht genug {$res}. Benötigt: " . number_format($amount) . ".";
                return;
            }
            $sets[] = "`{$res}` = `{$res}` - {$amount}";
        }

        // Ressourcen abziehen
        if (!empty($sets)) {
            $db->execute(
                "UPDATE resources SET " . implode(', ', $sets) . " WHERE player_id = ?",
                [$pid]
            );
        }

        // Bauzeit berechnen
        $ticks = $techtree->buildTicks($category, $key, $this->serverCfg, $buildings, $research);

        // In Warteschlange einreihen
        $db->insert('build_queue', [
            'player_id'       => $pid,
            'type'            => $type,
            'item_type'       => $key,
            'level_target'    => 1,
            'quantity'        => 1,
            'ticks_total'     => $ticks,
            'ticks_remaining' => $ticks,
            'started_at'      => date('Y-m-d H:i:s'),
            'finishes_at'     => date('Y-m-d H:i:s', strtotime("+{$ticks} hours")), // Legacy-Feld
        ]);

        $name = $techtree->name($category, $key);
        $_SESSION['game_success'] = "{$name} gestartet – fertig in {$ticks} WT.";
    }

    public function buildBuilding(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $key = trim($_POST['key'] ?? '');
        $this->startBuild('buildings', 'building', $key);
        header('Location: ' . url('/game/' . $this->slug . '/buildings'));
        exit;
    }

    public function startResearch(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $key = trim($_POST['key'] ?? '');
        $this->startBuild('research', 'research', $key);
        header('Location: ' . url('/game/' . $this->slug . '/research'));
        exit;
    }
}
