<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Database;

class ResourceController extends GameController
{
    // -------------------------------------------------------------------------
    // Kollektor bauen
    // -------------------------------------------------------------------------
    public function buildCollector(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $cfg = $this->serverCfg;

        // Kollektorfabrik erforderlich
        $buildings = $this->playerModel->buildings($this->player['id']);
        if (!isset($buildings['kollektorfabrik'])) {
            $_SESSION['game_error'] = 'Du benötigst zuerst die Kollektorfabrik um Kollektoren bauen zu können.';
            header('Location: ' . url('/game/' . $this->slug . '/resources'));
            exit;
        }

        $baseCostM   = (float)($cfg['collector_base_cost_m']  ?? 300);
        $baseCostD   = (float)($cfg['collector_base_cost_d']  ?? 300);
        $exponent    = (float)($cfg['collector_cost_exponent'] ?? 1.6);
        $wtSeconds   = (int)($cfg['wt_interval'] ?? 60) * 60;
        $speedFactor = (float)($cfg['speed_factor'] ?? 1.0);

        $count    = $this->playerModel->collectors($this->player['id']);
        $colMax   = (int)($cfg['collector_max'] ?? 0);
        $inQueue = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM build_queue WHERE player_id = ? AND type = 'collector'",
            [$this->player['id']]
        );
        $effectiveCount = $count + $inQueue;

        // Max-Grenze prüfen
        if ($colMax > 0 && $effectiveCount >= $colMax) {
            $_SESSION['game_error'] = "Maximale Kollektor-Anzahl ({$colMax}) erreicht.";
            header('Location: ' . url('/game/' . $this->slug . '/resources'));
            exit;
        }

        $res   = $this->playerModel->resources($this->player['id']);
        $resM  = (float)$res['multiplex'];
        $resD  = (float)$res['dyharra'];

        // Gewünschte Anzahl, aber max. was leistbar ist
        $slotsLeft = $colMax > 0 ? max(0, $colMax - $effectiveCount) : 999;
        $requested = max(1, min($slotsLeft, min(999, (int)($_POST['quantity'] ?? 1))));
        if ($requested < 1) {
            $_SESSION['game_error'] = "Maximale Kollektor-Anzahl ({$colMax}) bereits erreicht.";
            header('Location: ' . url('/game/' . $this->slug . '/resources'));
            exit;
        }
        $toBuild   = 0;
        $totalM    = 0;
        $totalD    = 0;

        for ($i = 0; $i < $requested; $i++) {
            $cm = (int)floor($baseCostM * pow($exponent, $effectiveCount + $i));
            $cd = (int)floor($baseCostD * pow($exponent, $effectiveCount + $i));
            if ($totalM + $cm > $resM || $totalD + $cd > $resD) break;
            $totalM += $cm;
            $totalD += $cd;
            $toBuild++;
        }

        if ($toBuild === 0) {
            $_SESSION['game_error'] = 'Nicht genug Ressourcen für einen Kollektor.';
            header('Location: ' . url('/game/' . $this->slug . '/resources'));
            exit;
        }

        // Ressourcen abziehen
        $db->execute(
            "UPDATE resources SET multiplex = multiplex - ?, dyharra = dyharra - ? WHERE player_id = ?",
            [$totalM, $totalD, $this->player['id']]
        );

        // Tick-basiert: ticks_remaining = Bauzeit in WT
        $buildWt = (int)($cfg['collector_build_wt'] ?? 4);
        $now     = new \DateTime();

        $db->insert('build_queue', [
            'player_id'       => $this->player['id'],
            'type'            => 'collector',
            'item_type'       => 'collector',
            'quantity'        => $toBuild,
            'ticks_total'     => $buildWt,
            'ticks_remaining' => $buildWt,
            'started_at'      => $now->format('Y-m-d H:i:s'),
        ]);

        $msg = $toBuild === $requested
            ? "{$toBuild} Kollektor(en) im Bau – fertig in {$buildWt} WT."
            : "Ressourcen reichten für {$toBuild} von {$requested} Kollektoren – fertig in {$buildWt} WT.";
        $_SESSION['game_success'] = $msg;
        header('Location: ' . url('/game/' . $this->slug . '/resources'));
        exit;
    }

    // -------------------------------------------------------------------------
    // Wandler-Einstellungen speichern
    // -------------------------------------------------------------------------
    public function saveConverters(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db = Database::server($this->slug);
        $pid = $this->player['id'];

        $resources = ['multiplex', 'dyharra', 'iradium', 'eternium'];
        $total = 0;
        $entries = [];

        // Wandler-Typ aus Gebäude bestimmen (nicht aus POST)
        $bld  = $this->playerModel->buildings($this->player['id']);
        $type = ($bld['converter_adv'] ?? 0) >= 1 ? 'advanced' : 'standard';

        foreach ($resources as $res) {
            $pct   = min(100, max(0, (int)($_POST['pct_'.$res] ?? 0)));
            $share = round($pct / 100, 4);
            $total += $pct;
            $entries[$res] = ['share' => $share, 'type' => $type];
        }

        if ($total > 100) {
            $_SESSION['game_error'] = "Die Summe der Prozentwerte darf 100% nicht überschreiten (aktuell: {$total}%).";
            header('Location: ' . url('/game/' . $this->slug . '/resources'));
            exit;
        }

        // Bestehende Wandler löschen und neu anlegen
        $db->execute("DELETE FROM converters WHERE player_id = ?", [$pid]);

        foreach ($entries as $res => $e) {
            if ($e['share'] > 0) {
                $db->insert('converters', [
                    'player_id'       => $pid,
                    'type'            => $e['type'],
                    'active_resource' => $res,
                    'energy_share'    => $e['share'],
                ]);
            }
        }

        $_SESSION['game_success'] = 'Energieverteilung gespeichert.';
        header('Location: ' . url('/game/' . $this->slug . '/resources'));
        exit;
    }

    // -------------------------------------------------------------------------
    // Ressourcen ans Sektor-Lager spenden
    // -------------------------------------------------------------------------
    public function donateToSector(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        // Voraussetzung: Planetarer Markt (planetare_boerse)
        $buildings = $this->playerModel->buildings($pid);
        if (!isset($buildings['planetare_boerse'])) {
            $_SESSION['game_error'] = 'Du benötigst die Planetare Börse, um an den Sektor zu spenden.';
            header('Location: ' . url('/game/' . $this->slug . '/resources')); exit;
        }

        $sectorId = (int)($this->player['sector_id'] ?? 0);
        if ($sectorId <= 0) {
            $_SESSION['game_error'] = 'Kein Sektor zugeordnet.';
            header('Location: ' . url('/game/' . $this->slug . '/resources')); exit;
        }

        $resKeys = ['multiplex','dyharra','iradium','eternium','tronic'];
        $res     = $this->playerModel->resources($pid);

        $donate = [];
        $anyPositive = false;
        foreach ($resKeys as $k) {
            $raw = str_replace(',', '.', (string)($_POST[$k] ?? '0'));
            $val = max(0.0, (float)$raw);
            $have = (float)($res[$k] ?? 0);
            // Tronic ist ganzzahlig
            if ($k === 'tronic') $val = (float)(int)$val;
            // Auf Bestand begrenzen
            if ($val > $have) $val = $have;
            $donate[$k] = $val;
            if ($val > 0) $anyPositive = true;
        }

        if (!$anyPositive) {
            $_SESSION['game_error'] = 'Keine Spendenmenge angegeben.';
            header('Location: ' . url('/game/' . $this->slug . '/resources')); exit;
        }

        try {
            $db->beginTransaction();

            // Spieler-Ressourcen abziehen
            $db->execute(
                "UPDATE resources
                 SET multiplex = multiplex - ?, dyharra = dyharra - ?, iradium = iradium - ?,
                     eternium = eternium - ?, tronic = tronic - ?
                 WHERE player_id = ?",
                [$donate['multiplex'], $donate['dyharra'], $donate['iradium'],
                 $donate['eternium'], $donate['tronic'], $pid]
            );

            // Sektor-Lager aufstocken (Upsert)
            $db->execute(
                "INSERT INTO sector_resources (sector_id, multiplex, dyharra, iradium, eternium, tronic)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    multiplex = multiplex + VALUES(multiplex),
                    dyharra   = dyharra   + VALUES(dyharra),
                    iradium   = iradium   + VALUES(iradium),
                    eternium  = eternium  + VALUES(eternium),
                    tronic    = tronic    + VALUES(tronic)",
                [$sectorId, $donate['multiplex'], $donate['dyharra'], $donate['iradium'],
                 $donate['eternium'], $donate['tronic']]
            );

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            $_SESSION['game_error'] = 'Spende fehlgeschlagen: ' . $e->getMessage();
            header('Location: ' . url('/game/' . $this->slug . '/resources')); exit;
        }

        ActionLog::player($this->slug, $pid, 'sector_donate', array_merge(
            ['sector_id' => $sectorId],
            array_filter($donate, fn($v) => $v > 0)
        ));

        $parts = [];
        foreach ($donate as $k => $v) {
            if ($v > 0) $parts[] = number_format($v, $k === 'tronic' ? 0 : 2) . ' ' . ucfirst($k);
        }
        $donationLine = implode(', ', $parts);

        // Basiskommandant über Spende informieren (nicht den Spender selbst).
        $bkId = (int)($db->fetchValue(
            "SELECT base_commander_id FROM sectors WHERE id = ?",
            [$sectorId]
        ) ?? 0);
        if ($bkId > 0 && $bkId !== $pid) {
            $donorName = (string)($this->player['player_name'] ?? '—');
            $db->insert('messages', [
                'player_id' => $bkId,
                'type'      => 'sector',
                'subject'   => '⊞ Spende ans Sektorlager',
                'body'      => "{$donorName} hat an den Sektor gespendet:\n{$donationLine}",
                'sent_at'   => date('Y-m-d H:i:s'),
            ]);
        }

        $_SESSION['game_success'] = 'An den Sektor gespendet: ' . $donationLine . '.';
        header('Location: ' . url('/game/' . $this->slug . '/resources')); exit;
    }
}
