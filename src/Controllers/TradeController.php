<?php
namespace DieEwigen\Controllers;

use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Database;

/**
 * Handel — öffentliches anonymes Schwarzes Brett.
 *
 * Mechanik (siehe CLAUDE.md / Konzept):
 *  - Ressourcen-↔-Ressourcen und Schiff-↔-Ressourcen (Schiffe nur gleiche Rasse)
 *  - Punkte bleiben beim Anbieter bis Trade abgeschlossen ist
 *  - Schiffe werden physisch aus ships abgezogen (nicht zerstörbar während Trade)
 *  - Mindestlaufzeit (anti-Verstecken) + Maximallaufzeit (auto-expire)
 *  - 5% Steuer an Sektorlager (1% mit Sektorhandelszentrum)
 *  - 10% Strafgebühr beim Abbruch
 *  - max. ±5% Abweichung vom Marktwert
 *  - max. 25% der Bestände in Summe aller offenen Anbote
 *  - Voraussetzung: Weltraumhandelsgilde gebaut
 *  - Spieler in Vacation/Hyperfunk-Ban dürfen nicht handeln
 *  - Komplett deaktivierbar via server-config trade_enabled
 */
class TradeController extends GameController
{
    private const RES_KEYS = ['multiplex','dyharra','iradium','eternium'];

    public function index(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $this->ensureSchema();

        $cfg = $this->serverCfg;
        if ((int)($cfg['trade_enabled'] ?? 1) !== 1) {
            $_SESSION['game_error'] = 'Handel ist auf diesem Server deaktiviert.';
            header('Location: ' . url('/game/' . $this->slug . '/overview'));
            exit;
        }

        $page = 'trade';
        $db   = Database::server($this->slug);
        $pid  = $this->player['id'];

        $myOffers = $db->fetchAll(
            "SELECT * FROM trade_offers
             WHERE player_id = ? AND status = 'open'
             ORDER BY created_at DESC",
            [$pid]
        );

        // Anonymes Schwarzes Brett: KEIN Spielername / keine ID des Anbieters
        $marketOffers = $db->fetchAll(
            "SELECT id, offer_type, offer_data, offer_value,
                    want_type, want_data, want_value,
                    restricted_race, created_at, expires_at
             FROM trade_offers
             WHERE player_id != ? AND status = 'open'
             ORDER BY created_at DESC
             LIMIT 200",
            [$pid]
        );

        // Eigene Voraussetzungen
        $buildings = $this->playerModel->buildings($pid);
        $hasGilde  = isset($buildings['weltraumhandelsgilde']);
        $resources = $this->playerModel->resources($pid);
        $ships     = $this->playerModel->ships($pid);

        // Schiff-Definitionen (eigene Rasse) für UI
        $tt = new \DieEwigen\Models\Techtree($this->player['race']);
        $shipDefs   = $tt->all('ships');
        $maxVolPct    = (float)($cfg['trade_max_volume_pct'] ?? 25);
        $playerPoints = (int)($this->player['points'] ?? 0);
        // Ressourcen tragen floor(Σ qty×rate / 100) Punkte bei (wie in recalcAllPoints).
        // offer_value für Ressourcen = Σ qty×rate (ohne /100) → hier normieren.
        $openOffers = $db->fetchAll(
            "SELECT offer_type, offer_value, offer_data FROM trade_offers WHERE player_id = ? AND status = 'open'",
            [$pid]
        );
        $tradeVolumeUsed = 0;
        foreach ($openOffers as $oo) {
            if ($oo['offer_type'] === 'resources') {
                $tradeVolumeUsed += (int)floor((int)$oo['offer_value'] / 100);
            } else {
                foreach (json_decode($oo['offer_data'], true) ?: [] as $sk => $qty) {
                    $tradeVolumeUsed += ($shipDefs[$sk]['score'] ?? 0) * (int)$qty;
                }
            }
        }
        $tradeVolumeLimit = (int)floor($playerPoints * $maxVolPct / 100);

        // Ausstehende Lieferungen
        $pendingDeliveries = $db->fetchAll(
            "SELECT * FROM trade_ship_deliveries
             WHERE player_id = ? AND arrives_at > NOW()
             ORDER BY arrives_at ASC",
            [$pid]
        );

        // Tatsächlicher Steuersatz im eigenen Sektor (ggf. SK-reduziert via Sektorhandelszentrum)
        $myTaxPct = $this->taxPct((int)($this->player['sector_id'] ?? 0));

        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        $this->render('trade', get_defined_vars());
    }

    public function create(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $this->ensureSchema();

        $cfg = $this->serverCfg;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        if ((int)($cfg['trade_enabled'] ?? 1) !== 1) {
            $this->fail('Handel ist deaktiviert.');
        }

        // Voraussetzung: Weltraumhandelsgilde
        $buildings = $this->playerModel->buildings($pid);
        if (!isset($buildings['weltraumhandelsgilde'])) {
            $this->fail('Du benötigst die Weltraumhandelsgilde, um zu handeln.');
        }

        // Sanktionen-Check (Phase 4 baut darauf auf)
        $this->checkTradeSanctions($pid);

        $offerType = $_POST['offer_type'] ?? 'resources';
        $wantType  = $_POST['want_type']  ?? 'resources';
        if (!in_array($offerType, ['resources','ships'], true) || !in_array($wantType, ['resources','ships'], true)) {
            $this->fail('Ungültiger Trade-Typ.');
        }
        if ($offerType === 'ships' && $wantType === 'ships') {
            $this->fail('Schiff-gegen-Schiff Trades sind nicht erlaubt.');
        }

        $offer = $offerType === 'resources'
            ? $this->parseResourceInput($_POST['offer'] ?? [])
            : $this->parseShipInput($_POST['offer'] ?? []);
        $want = $wantType === 'resources'
            ? $this->parseResourceInput($_POST['want'] ?? [])
            : $this->parseShipInput($_POST['want'] ?? []);

        if (!$offer) $this->fail('Bitte mindestens einen Posten zum Anbieten wählen.');
        if (!$want)  $this->fail('Bitte mindestens einen Posten als Gegenwert wählen.');

        // Bei R↔R: gleiche Ressource auf beiden Seiten verbieten
        if ($offerType === 'resources' && $wantType === 'resources') {
            foreach ($offer as $r => $_) {
                if (isset($want[$r])) $this->fail('Eine Ressource kann nicht gegen sich selbst gehandelt werden.');
            }
        }

        // Schiff-Definitionen (rassenspezifisch via Anbieter-Rasse) — enthalten Baukosten + Score.
        $tt = new \DieEwigen\Models\Techtree($this->player['race']);
        $shipDefs = $tt->all('ships');

        // Bei Schiffsbeteiligung: nur valide Schiffstypen erlaubt
        if ($offerType === 'ships') {
            foreach ($offer as $sk => $_) {
                if (!isset($shipDefs[$sk])) $this->fail("Unbekannter Schiffstyp: {$sk}.");
            }
        }
        if ($wantType === 'ships') {
            foreach ($want as $sk => $_) {
                if (!isset($shipDefs[$sk])) $this->fail("Unbekannter Schiffstyp: {$sk}.");
            }
        }

        // Marktwerte (in Multiplex-Punkten: Ressource × Rate, Schiff = Σ Baukosten × Rate)
        $offerVal = $this->calcValue($offerType, $offer, $shipDefs);
        $wantVal  = $this->calcValue($wantType,  $want,  $shipDefs);
        $minVal   = (int)($cfg['trade_min_value_pts'] ?? 100);
        if ($offerVal < $minVal || $wantVal < $minVal) {
            $this->fail("Mindest-Tauschwert {$minVal} Punkte je Seite nicht erreicht (Angebot: {$offerVal}, Forderung: {$wantVal}).");
        }

        $maxDev = (float)($cfg['trade_max_deviation_pct'] ?? 5);
        $bigger = max($offerVal, $wantVal);
        $devPct = $bigger > 0 ? abs($offerVal - $wantVal) / $bigger * 100 : 0;
        if ($devPct > $maxDev) {
            $this->fail("Tauschverhältnis weicht um " . number_format($devPct, 1) . "% ab (max. {$maxDev}%).");
        }

        // Bestände prüfen
        $resources = $this->playerModel->resources($pid);
        $ships     = $this->playerModel->ships($pid);
        if ($offerType === 'resources') {
            foreach ($offer as $r => $qty) {
                if ((float)($resources[$r] ?? 0) < $qty) {
                    $this->fail("Nicht genügend {$r}: brauchst {$qty}, hast " . (int)$resources[$r] . ".");
                }
            }
        } else {
            foreach ($offer as $sk => $qty) {
                if ((int)($ships[$sk] ?? 0) < $qty) {
                    $shipName = $tt->name('ships', $sk) ?: $sk;
                    $this->fail("Nicht genügend {$shipName}: brauchst {$qty}, hast " . (int)($ships[$sk] ?? 0) . ".");
                }
            }
        }

        // Volumen-Limit: max. X% der Spielerpunkte dürfen in offenen Trades gebunden sein.
        // Ressourcen-offer_value = Σ qty×rate; Punkte-Beitrag = floor(offer_value / 100)
        // → gleiche Formel wie recalcAllPoints() im WT-Cron.
        $maxVolPct    = (float)($cfg['trade_max_volume_pct'] ?? 25);
        $playerPoints = (int)($this->player['points'] ?? 0);
        $volumeLimit  = (int)floor($playerPoints * $maxVolPct / 100);
        $openOffers   = $db->fetchAll(
            "SELECT offer_type, offer_value, offer_data FROM trade_offers WHERE player_id = ? AND status = 'open'",
            [$pid]
        );
        $currentPts = 0;
        foreach ($openOffers as $oo) {
            if ($oo['offer_type'] === 'resources') {
                $currentPts += (int)floor((int)$oo['offer_value'] / 100);
            } else {
                foreach (json_decode($oo['offer_data'], true) ?: [] as $sk => $qty) {
                    $currentPts += ($shipDefs[$sk]['score'] ?? 0) * (int)$qty;
                }
            }
        }
        if ($offerType === 'ships') {
            $offerPts = 0;
            foreach ($offer as $sk => $qty) {
                $offerPts += ($shipDefs[$sk]['score'] ?? 0) * (int)$qty;
            }
        } else {
            $offerPts = (int)floor($offerVal / 100);
        }
        if ($currentPts + $offerPts > $volumeLimit) {
            $this->fail(
                'Handelsvolumen-Limit überschritten: ' .
                number_format($currentPts,   0, ',', '.') . ' / ' .
                number_format($volumeLimit,  0, ',', '.') . ' Pkt belegt (' .
                $maxVolPct . '% deiner ' . number_format($playerPoints, 0, ',', '.') . ' Punkte). ' .
                'Dieses Angebot beansprucht ' . number_format($offerPts, 0, ',', '.') . ' Pkt.'
            );
        }

        // Rassen-Restriktion bei Schiffsbeteiligung
        $restrictedRace = ($offerType === 'ships' || $wantType === 'ships')
            ? $this->player['race'] : null;

        // Laufzeiten
        $wtMin   = max(1, (int)($cfg['wt_interval'] ?? 60));
        $minUntil = (new \DateTime())->modify('+' . ((int)($cfg['trade_min_duration_wt'] ?? 60) * $wtMin) . ' minutes');
        $expires  = (new \DateTime())->modify('+' . ((int)($cfg['trade_max_duration_wt'] ?? 120) * $wtMin) . ' minutes');

        try {
            $db->beginTransaction();

            // Anbieter-Bestand reduzieren
            if ($offerType === 'resources') {
                $sql  = "UPDATE resources SET ";
                $upd  = [];
                $bind = [];
                foreach ($offer as $r => $qty) {
                    $upd[]  = "{$r} = {$r} - ?";
                    $bind[] = $qty;
                }
                $bind[] = $pid;
                $db->execute($sql . implode(', ', $upd) . " WHERE player_id = ?", $bind);
            } else {
                $this->subtractShipsFrom($pid, $offer);
            }

            $offerId = $db->insert('trade_offers', [
                'player_id'       => $pid,
                'offer_type'      => $offerType,
                'offer_data'      => json_encode($offer),
                'offer_value'     => $offerVal,
                'want_type'       => $wantType,
                'want_data'       => json_encode($want),
                'want_value'      => $wantVal,
                'restricted_race' => $restrictedRace,
                'min_until'       => $minUntil->format('Y-m-d H:i:s'),
                'expires_at'      => $expires->format('Y-m-d H:i:s'),
            ]);

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            $this->fail('Trade konnte nicht erstellt werden: ' . $e->getMessage());
        }

        $this->logEvent((int)$offerId, 'created', $pid, [
            'offer_type' => $offerType, 'offer' => $offer,
            'want_type'  => $wantType,  'want'  => $want,
            'restricted_race' => $restrictedRace,
        ]);
        ActionLog::player($this->slug, $pid, 'trade_create', [
            'offer_id'   => $offerId,
            'offer_type' => $offerType, 'offer_value' => $offerVal,
            'want_type'  => $wantType,  'want_value'  => $wantVal,
        ]);

        $_SESSION['game_success'] = 'Handelsangebot erstellt.';
        header('Location: ' . url('/game/' . $this->slug . '/trade'));
        exit;
    }

    public function accept(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $this->ensureSchema();

        $cfg = $this->serverCfg;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];
        $oid = (int)($params['id'] ?? 0);

        if ((int)($cfg['trade_enabled'] ?? 1) !== 1) {
            $this->fail('Handel ist deaktiviert.');
        }
        $buildings = $this->playerModel->buildings($pid);
        if (!isset($buildings['weltraumhandelsgilde'])) {
            $this->fail('Du benötigst die Weltraumhandelsgilde, um zu handeln.');
        }
        $this->checkTradeSanctions($pid);

        $offer = $db->fetchOne("SELECT * FROM trade_offers WHERE id = ? FOR UPDATE", [$oid]);
        if (!$offer || $offer['status'] !== 'open') $this->fail('Anbot nicht verfügbar.');
        if ((int)$offer['player_id'] === $pid)     $this->fail('Eigene Anbote können nicht angenommen werden.');
        if (strtotime($offer['expires_at']) < time()) $this->fail('Anbot ist abgelaufen.');

        // Rassen-Restriktion bei Schiffsbeteiligung
        if (!empty($offer['restricted_race']) && $this->player['race'] !== $offer['restricted_race']) {
            $this->fail('Schiffshandel ist nur zwischen gleicher Rasse möglich.');
        }

        $offerData = json_decode($offer['offer_data'], true) ?: [];
        $wantData  = json_decode($offer['want_data'],  true) ?: [];
        $offerType = $offer['offer_type'];
        $wantType  = $offer['want_type'];

        $taxPct    = $this->taxPct((int)($this->player['sector_id'] ?? 0));
        $taxFactor = $taxPct / 100;

        // Käufer-Bestand prüfen: was er geben muss
        $resources = $this->playerModel->resources($pid);
        $ships     = $this->playerModel->ships($pid);
        if ($wantType === 'resources') {
            // Käufer zahlt want_data + Steuer
            foreach ($wantData as $r => $qty) {
                $needed = $qty * (1 + $taxFactor);
                if ((float)($resources[$r] ?? 0) < $needed) {
                    $this->fail("Nicht genügend {$r}: brauchst " . (int)ceil($needed) . " (inkl. {$taxPct}% Steuer), hast " . (int)$resources[$r] . ".");
                }
            }
        } else {
            // Käufer gibt Schiffe (keine Steuer auf Schiffe)
            $tt = new \DieEwigen\Models\Techtree($this->player['race']);
            foreach ($wantData as $sk => $qty) {
                if ((int)($ships[$sk] ?? 0) < $qty) {
                    $name = $tt->name('ships', $sk) ?: $sk;
                    $this->fail("Nicht genügend {$name}: brauchst {$qty}, hast " . (int)($ships[$sk] ?? 0) . ".");
                }
            }
        }

        $sectorId     = (int)($this->player['sector_id'] ?? 0);
        $sellerId     = (int)$offer['player_id'];
        $sellerSector = (int)$db->fetchValue("SELECT sector_id FROM players WHERE id=?", [$sellerId]);

        try {
            $db->beginTransaction();

            // ── Käufer-Seite: was er gibt + was er bekommt ──────────────────
            if ($wantType === 'resources') {
                // Käufer zahlt want_data + Steuer
                $upd  = [];
                $bind = [];
                foreach ($wantData as $r => $qty) {
                    $upd[]  = "{$r} = {$r} - ?";
                    $bind[] = $qty * (1 + $taxFactor);
                }
                if ($offerType === 'resources') {
                    // Käufer bekommt offer_data abzgl. Steuer auf offer_data
                    foreach ($offerData as $r => $qty) {
                        $upd[]  = "{$r} = {$r} + ?";
                        $bind[] = $qty * (1 - $taxFactor);
                    }
                }
                $bind[] = $pid;
                $db->execute("UPDATE resources SET " . implode(', ', $upd) . " WHERE player_id = ?", $bind);
            } else {
                // Käufer gibt Schiffe sofort (kein Cooldown)
                $this->subtractShipsFrom($pid, $wantData);
                if ($offerType === 'resources') {
                    // Käufer bekommt nur Ressourcen abzgl. Steuer
                    $upd  = [];
                    $bind = [];
                    foreach ($offerData as $r => $qty) {
                        $upd[]  = "{$r} = {$r} + ?";
                        $bind[] = $qty * (1 - $taxFactor);
                    }
                    $bind[] = $pid;
                    $db->execute("UPDATE resources SET " . implode(', ', $upd) . " WHERE player_id = ?", $bind);
                }
            }
            // Käufer bekommt Schiffe bei offer=ships → mit Lieferzeit
            if ($offerType === 'ships') {
                $this->scheduleShipDelivery($pid, $offerData, (int)$oid, (string)$offer['restricted_race']);
            }

            // ── Anbieter-Seite: was er bekommt ──────────────────────────────
            if ($wantType === 'resources') {
                // Anbieter bekommt want_data abzgl. Steuer
                $upd  = [];
                $bind = [];
                foreach ($wantData as $r => $qty) {
                    $upd[]  = "{$r} = {$r} + ?";
                    $bind[] = $qty * (1 - $taxFactor);
                }
                $bind[] = $sellerId;
                $db->execute("UPDATE resources SET " . implode(', ', $upd) . " WHERE player_id = ?", $bind);
            } else {
                // Anbieter bekommt Schiffe vom Käufer → mit Lieferzeit
                $this->scheduleShipDelivery($sellerId, $wantData, (int)$oid, (string)$offer['restricted_race']);
            }

            // ── Steuer ans Sektorlager (pro Seite, nur Ressourcen) ──────────
            $taxFromBuyer  = [];
            $taxFromSeller = [];
            if ($wantType === 'resources') {
                foreach ($wantData as $r => $qty) $taxFromBuyer[$r] = $qty * $taxFactor;
            }
            if ($offerType === 'resources') {
                foreach ($offerData as $r => $qty) $taxFromSeller[$r] = $qty * $taxFactor;
            }
            if ($taxFromBuyer)  $this->addToSectorStock($sectorId,     $taxFromBuyer);
            if ($taxFromSeller) $this->addToSectorStock($sellerSector, $taxFromSeller);

            $db->execute(
                "UPDATE trade_offers SET status='completed', completed_at=NOW(), accepted_by=? WHERE id=?",
                [$pid, $oid]
            );

            $this->notifyTradeComplete(
                $sellerId, $pid,
                $offerType, $offerData,
                $wantType,  $wantData,
                (string)($offer['restricted_race'] ?? ''),
                $taxPct
            );

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            $this->fail('Trade konnte nicht abgeschlossen werden: ' . $e->getMessage());
        }

        $this->logEvent($oid, 'accepted', $pid, ['buyer'=>$pid]);
        $this->logEvent($oid, 'tax_paid', null, [
            'tax_pct'         => $taxPct,
            'buyer_sector'    => $sectorId,    'tax_from_buyer'  => $taxFromBuyer,
            'seller_sector'   => $sellerSector,'tax_from_seller' => $taxFromSeller,
        ]);
        ActionLog::player($this->slug, $pid,      'trade_accept', ['offer_id'=>$oid]);
        ActionLog::player($this->slug, $sellerId, 'trade_sold',   ['offer_id'=>$oid]);

        $_SESSION['game_success'] = 'Handel abgeschlossen.';
        header('Location: ' . url('/game/' . $this->slug . '/trade'));
        exit;
    }

    public function cancel(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $this->ensureSchema();

        $cfg = $this->serverCfg;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];
        $oid = (int)($params['id'] ?? 0);

        $offer = $db->fetchOne("SELECT * FROM trade_offers WHERE id = ? FOR UPDATE", [$oid]);
        if (!$offer || $offer['status'] !== 'open') $this->fail('Anbot nicht verfügbar.');
        if ((int)$offer['player_id'] !== $pid)      $this->fail('Nur eigene Anbote können storniert werden.');

        // Mindestlaufzeit-Schutz: vor min_until kein Abbruch
        if (strtotime($offer['min_until']) > time()) {
            $rem = strtotime($offer['min_until']) - time();
            $mins = (int)ceil($rem / 60);
            $this->fail("Anbot kann erst nach Mindestlaufzeit storniert werden (noch ~{$mins} Min).");
        }

        $offerData = json_decode($offer['offer_data'], true) ?: [];
        $offerType = $offer['offer_type'];
        $sectorId  = (int)($this->player['sector_id'] ?? 0);

        $penaltyPct    = (float)($cfg['trade_cancel_penalty_pct'] ?? 10);
        $penaltyFactor = $penaltyPct / 100;

        try {
            $db->beginTransaction();

            if ($offerType === 'resources') {
                // (1 - penalty) zurück an Anbieter, Rest ans Sektorlager
                $upd  = [];
                $bind = [];
                $penalty = [];
                foreach ($offerData as $r => $qty) {
                    $upd[]       = "{$r} = {$r} + ?";
                    $bind[]      = $qty * (1 - $penaltyFactor);
                    $penalty[$r] = $qty * $penaltyFactor;
                }
                $bind[] = $pid;
                $db->execute("UPDATE resources SET " . implode(', ', $upd) . " WHERE player_id = ?", $bind);
                $this->addToSectorStock($sectorId, $penalty);
                $this->logEvent($oid, 'penalty_paid', $pid, ['penalty'=>$penalty, 'pct'=>$penaltyPct]);
            } else {
                // Schiffe gehen 100% sofort zurück (keine Schiff-Strafgebühr)
                $this->addShipsTo($pid, $offerData);
            }

            $db->execute(
                "UPDATE trade_offers SET status='cancelled', completed_at=NOW() WHERE id=?",
                [$oid]
            );

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            $this->fail('Stornierung fehlgeschlagen: ' . $e->getMessage());
        }

        $this->logEvent($oid, 'cancelled', $pid);
        ActionLog::player($this->slug, $pid, 'trade_cancel', ['offer_id'=>$oid]);

        $msg = $offerType === 'resources'
            ? 'Anbot storniert (Strafgebühr ' . $penaltyPct . '% ans Sektorlager).'
            : 'Anbot storniert. Schiffe wurden zurückgebucht.';
        $_SESSION['game_success'] = $msg;
        header('Location: ' . url('/game/' . $this->slug . '/trade'));
        exit;
    }

    // -------------------------------------------------------------------------
    // Hilfsmethoden
    // -------------------------------------------------------------------------

    private function fail(string $msg): never
    {
        $_SESSION['game_error'] = $msg;
        header('Location: ' . url('/game/' . $this->slug . '/trade'));
        exit;
    }

    /** POST-Daten {multiplex:'1000', dyharra:'500'} → ['multiplex'=>1000,'dyharra'=>500] */
    private function parseResourceInput(array $raw): array
    {
        $out = [];
        foreach (self::RES_KEYS as $r) {
            $v = (int)($raw[$r] ?? 0);
            if ($v > 0) $out[$r] = $v;
        }
        return $out;
    }

    /** Bereits in offenen Anboten reservierte Ressourcen, summiert pro Schlüssel. */
    private function reservedResources(int $pid): array
    {
        $rows = Database::server($this->slug)->fetchAll(
            "SELECT offer_data FROM trade_offers
             WHERE player_id = ? AND status = 'open' AND offer_type = 'resources'",
            [$pid]
        );
        $sum = ['multiplex'=>0,'dyharra'=>0,'iradium'=>0,'eternium'=>0];
        foreach ($rows as $r) {
            $data = json_decode($r['offer_data'], true) ?: [];
            foreach ($data as $k => $v) $sum[$k] = ($sum[$k] ?? 0) + (int)$v;
        }
        return $sum;
    }

    /** Bereits in offenen Anboten reservierte Schiffe, summiert pro Schiffstyp. */
    private function reservedShips(int $pid): array
    {
        $rows = Database::server($this->slug)->fetchAll(
            "SELECT offer_data FROM trade_offers
             WHERE player_id = ? AND status = 'open' AND offer_type = 'ships'",
            [$pid]
        );
        $sum = [];
        foreach ($rows as $r) {
            $data = json_decode($r['offer_data'], true) ?: [];
            foreach ($data as $sk => $v) $sum[$sk] = ($sum[$sk] ?? 0) + (int)$v;
        }
        return $sum;
    }

    /** POST {jaeger:'100',bomber:'20'} → ['jaeger'=>100,'bomber'=>20] */
    private function parseShipInput(array $raw): array
    {
        $out = [];
        foreach ($raw as $k => $v) {
            $v = (int)$v;
            if ($v > 0) $out[(string)$k] = $v;
        }
        return $out;
    }

    /** Schiffe aus ships abziehen (transaktional); wirft bei zu wenig Bestand. */
    private function subtractShipsFrom(int $pid, array $shipMap): void
    {
        $db = Database::server($this->slug);
        foreach ($shipMap as $sk => $qty) {
            $qty = (int)$qty;
            if ($qty <= 0) continue;
            $affected = $db->execute(
                "UPDATE ships SET quantity = quantity - ?
                 WHERE player_id = ? AND ship_type = ? AND quantity >= ?",
                [$qty, $pid, $sk, $qty]
            );
            if ($affected === 0) {
                throw new \RuntimeException("Nicht genügend Schiffe: {$sk}");
            }
        }
        // Heimflotte (slot 0) synchronisieren damit die UI keine gehandelten Schiffe zeigt
        $fleet = $db->fetchOne(
            "SELECT id, ships_json FROM fleets WHERE player_id = ? AND slot_number = 0",
            [$pid]
        );
        if ($fleet) {
            $fShips = json_decode($fleet['ships_json'] ?: '{}', true) ?: [];
            foreach ($shipMap as $sk => $qty) {
                $qty = (int)$qty;
                if ($qty <= 0) continue;
                if (isset($fShips[$sk])) {
                    $fShips[$sk] = max(0, $fShips[$sk] - $qty);
                    if ($fShips[$sk] === 0) unset($fShips[$sk]);
                }
            }
            $db->execute("UPDATE fleets SET ships_json = ? WHERE id = ?",
                [json_encode($fShips), $fleet['id']]);
        }
    }

    /** Schiffe in ships einbuchen (UPSERT). */
    private function addShipsTo(int $pid, array $shipMap): void
    {
        $db = Database::server($this->slug);
        foreach ($shipMap as $sk => $qty) {
            $qty = (int)$qty;
            if ($qty <= 0) continue;
            $db->execute(
                "INSERT INTO ships (player_id, ship_type, quantity) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)",
                [$pid, $sk, $qty]
            );
        }
        // Heimflotte (slot 0) synchronisieren
        $fleet = $db->fetchOne(
            "SELECT id, ships_json FROM fleets WHERE player_id = ? AND slot_number = 0",
            [$pid]
        );
        if ($fleet) {
            $fShips = json_decode($fleet['ships_json'] ?: '{}', true) ?: [];
            foreach ($shipMap as $sk => $qty) {
                $qty = (int)$qty;
                if ($qty <= 0) continue;
                $fShips[$sk] = ($fShips[$sk] ?? 0) + $qty;
            }
            $db->execute("UPDATE fleets SET ships_json = ? WHERE id = ?",
                [json_encode($fShips), $fleet['id']]);
        }
    }

    /**
     * Schiffslieferung mit Cooldown anlegen.
     * Lieferzeit = max(build_ticks der enthaltenen Schiffe) × delivery-Faktor (half|equal|double)
     */
    private function scheduleShipDelivery(int $playerId, array $shipMap, int $offerId, string $race): void
    {
        if (!$shipMap) return;
        $tt   = new \DieEwigen\Models\Techtree($race ?: $this->player['race']);
        $defs = $tt->all('ships');
        $maxBuildWt = 0;
        foreach ($shipMap as $sk => $qty) {
            if ((int)$qty <= 0) continue;
            $bw = (int)($defs[$sk]['build_ticks'] ?? 0);
            if ($bw > $maxBuildWt) $maxBuildWt = $bw;
        }
        $deliveryWt = $this->shipDeliveryWt($maxBuildWt);
        $wtMin      = max(1, (int)($this->serverCfg['wt_interval'] ?? 60));
        $arrives    = (new \DateTime())->modify('+' . ($deliveryWt * $wtMin) . ' minutes');

        $db = Database::server($this->slug);
        foreach ($shipMap as $sk => $qty) {
            $qty = (int)$qty;
            if ($qty <= 0) continue;
            $db->insert('trade_ship_deliveries', [
                'player_id'  => $playerId,
                'ship_type'  => $sk,
                'quantity'   => $qty,
                'arrives_at' => $arrives->format('Y-m-d H:i:s'),
                'from_offer' => $offerId,
            ]);
        }
    }

    /**
     * Vacation oder aktive Sanktion (z.B. hyperfunk_ban) blockieren den Handel.
     * Wirft fail() bei Verstoß.
     */
    private function checkTradeSanctions(int $pid): void
    {
        if ($this->playerModel->isOnVacation($pid)) {
            $this->fail('Im Urlaubsmodus kann nicht gehandelt werden.');
        }
        // Aktive Sanktionen aus Portal-DB
        try {
            $portalDb  = Database::portal();
            $accountId = (int)($this->player['account_id'] ?? 0);
            $serverId  = (int)($this->server['id'] ?? 0);
            if ($accountId > 0 && $serverId > 0) {
                $row = $portalDb->fetchOne(
                    "SELECT type FROM sanctions
                     WHERE account_id = ? AND server_id = ?
                       AND lifted_at IS NULL
                       AND (ends_at IS NULL OR ends_at > NOW())
                     LIMIT 1",
                    [$accountId, $serverId]
                );
                if ($row) {
                    $this->fail('Eine aktive Sanktion (' . $row['type'] . ') verhindert den Handel.');
                }
            }
        } catch (\Throwable $e) {
            // sanctions-Tabelle fehlt evtl. — Sanktionssystem ist optional
        }
    }

    /** Resource-/Schiff-Map als plain-text Liste, z.B. "1.000 Multiplex, 50 Jäger". */
    private function formatTradeItems(string $type, array $data, string $race): string
    {
        $resLbls = ['multiplex'=>'Multiplex','dyharra'=>'Dyharra','iradium'=>'Iradium','eternium'=>'Eternium'];
        $parts = [];
        if ($type === 'resources') {
            foreach (self::RES_KEYS as $r) {
                $qty = (int)($data[$r] ?? 0);
                if ($qty <= 0) continue;
                $parts[] = number_format($qty, 0, ',', '.') . ' ' . $resLbls[$r];
            }
        } else {
            $tt = new \DieEwigen\Models\Techtree($race ?: $this->player['race']);
            foreach ($data as $sk => $qty) {
                $qty = (int)$qty;
                if ($qty <= 0) continue;
                $parts[] = number_format($qty, 0, ',', '.') . ' ' . $tt->name('ships', $sk);
            }
        }
        return $parts ? implode(', ', $parts) : '—';
    }

    /** Liefer-WT für eine Schiffsmenge (max build_ticks × delivery-Faktor). */
    private function shipDeliveryWtFor(array $shipMap, string $race): int
    {
        $tt   = new \DieEwigen\Models\Techtree($race ?: $this->player['race']);
        $defs = $tt->all('ships');
        $maxBuild = 0;
        foreach ($shipMap as $sk => $qty) {
            if ((int)$qty <= 0) continue;
            $maxBuild = max($maxBuild, (int)($defs[$sk]['build_ticks'] ?? 0));
        }
        return $this->shipDeliveryWt($maxBuild);
    }

    /** Systemmeldung an Anbieter und Käufer bei erfolgreichem Abschluss. */
    private function notifyTradeComplete(
        int $sellerId, int $buyerId,
        string $offerType, array $offerData,
        string $wantType,  array $wantData,
        string $race, float $taxPct
    ): void {
        $offerStr = $this->formatTradeItems($offerType, $offerData, $race);
        $wantStr  = $this->formatTradeItems($wantType,  $wantData,  $race);

        $sellerDelivery = $wantType  === 'ships' ? "\nLieferung: " . $this->shipDeliveryWtFor($wantData,  $race) . ' WT' : '';
        $buyerDelivery  = $offerType === 'ships' ? "\nLieferung: " . $this->shipDeliveryWtFor($offerData, $race) . ' WT' : '';
        $taxNote = ($offerType === 'resources' || $wantType === 'resources')
            ? "\nSteuer: " . rtrim(rtrim(number_format($taxPct, 1, ',', ''), '0'), ',') . '%'
            : '';

        $db  = Database::server($this->slug);
        $now = date('Y-m-d H:i:s');

        $db->insert('messages', [
            'player_id' => $sellerId,
            'type'      => 'system',
            'subject'   => '⇄ Handel abgeschlossen',
            'body'      => "Dein Handelsangebot wurde angenommen.\n\n"
                         . "Abgegeben: {$offerStr}\n"
                         . "Erhalten: {$wantStr}"
                         . $sellerDelivery . $taxNote,
            'sent_at'   => $now,
        ]);
        $db->insert('messages', [
            'player_id' => $buyerId,
            'type'      => 'system',
            'subject'   => '⇄ Handel abgeschlossen',
            'body'      => "Du hast ein Handelsangebot angenommen.\n\n"
                         . "Abgegeben: {$wantStr}\n"
                         . "Erhalten: {$offerStr}"
                         . $buyerDelivery . $taxNote,
            'sent_at'   => $now,
        ]);
    }

    /** Ressourcen ins Sektorlager einbuchen (Steuer / Strafgebühr). */
    private function addToSectorStock(int $sectorId, array $resources): void
    {
        if ($sectorId <= 0) return;
        $allKeys = ['multiplex','dyharra','iradium','eternium','tronic'];
        $vals = [];
        foreach ($allKeys as $k) $vals[$k] = (float)($resources[$k] ?? 0);
        if (array_sum($vals) <= 0) return;

        Database::server($this->slug)->execute(
            "INSERT INTO sector_resources (sector_id, multiplex, dyharra, iradium, eternium, tronic)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                multiplex = multiplex + VALUES(multiplex),
                dyharra   = dyharra   + VALUES(dyharra),
                iradium   = iradium   + VALUES(iradium),
                eternium  = eternium  + VALUES(eternium),
                tronic    = tronic    + VALUES(tronic)",
            [$sectorId, $vals['multiplex'], $vals['dyharra'], $vals['iradium'], $vals['eternium'], $vals['tronic']]
        );
    }

    // -------------------------------------------------------------------------
    // Auto-Migration: ältere Server haben ggf. das alte trade_offers-Schema.
    // Wir droppen es einmalig (Stub-View, keine produktiven Daten) und legen
    // die neue Struktur + Zusatztabellen an.
    // -------------------------------------------------------------------------
    private function ensureSchema(): void
    {
        $db = Database::server($this->slug);
        try {
            // Existiert die neue Spalte?
            $row = $db->fetchOne("SHOW COLUMNS FROM trade_offers LIKE 'offer_type'");
            if (!$row) {
                // Altes Stub-Schema → droppen (keine produktiven Daten in Phase 0)
                $db->execute("DROP TABLE trade_offers");
            }
        } catch (\Throwable $e) {
            // Tabelle existiert nicht → wird gleich angelegt
        }

        $db->execute("
            CREATE TABLE IF NOT EXISTS `trade_offers` (
                `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `player_id`       INT UNSIGNED NOT NULL,
                `offer_type`      ENUM('resources','ships') NOT NULL,
                `offer_data`      JSON NOT NULL,
                `offer_value`     BIGINT UNSIGNED NOT NULL,
                `want_type`       ENUM('resources','ships') NOT NULL,
                `want_data`       JSON NOT NULL,
                `want_value`      BIGINT UNSIGNED NOT NULL,
                `restricted_race` ENUM('eternal','ishtar','ktharr','ztahara') DEFAULT NULL,
                `status`          ENUM('open','completed','cancelled','expired') NOT NULL DEFAULT 'open',
                `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `min_until`       DATETIME     NOT NULL,
                `expires_at`      DATETIME     NOT NULL,
                `completed_at`    DATETIME     DEFAULT NULL,
                `accepted_by`     INT UNSIGNED DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_player_status` (`player_id`, `status`),
                KEY `idx_status_expires` (`status`, `expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->execute("
            CREATE TABLE IF NOT EXISTS `trade_ship_deliveries` (
                `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `player_id`    INT UNSIGNED NOT NULL,
                `ship_type`    VARCHAR(64)  NOT NULL,
                `quantity`     INT UNSIGNED NOT NULL,
                `arrives_at`   DATETIME     NOT NULL,
                `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `from_offer`   INT UNSIGNED DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_player_arrives` (`player_id`, `arrives_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->execute("
            CREATE TABLE IF NOT EXISTS `trade_log` (
                `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `offer_id`   INT UNSIGNED NOT NULL,
                `event`      VARCHAR(32)  NOT NULL,
                `actor_id`   INT UNSIGNED DEFAULT NULL,
                `data_json`  JSON         DEFAULT NULL,
                `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_offer` (`offer_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    // -------------------------------------------------------------------------
    // Marktwert-Berechnung (alles in Multiplex-äquivalenten Punkten)
    // resources: Σ menge × trade_value_<res>
    // ships:     Σ menge × (Σ baukosten[res] × trade_value_<res>)  — rassenspezifisch
    // -------------------------------------------------------------------------
    protected function calcValue(string $type, array $data, array $shipDefs): int
    {
        $rates = $this->resTradeRates();
        $sum   = 0;
        if ($type === 'resources') {
            foreach (self::RES_KEYS as $r) {
                $qty = (int)($data[$r] ?? 0);
                if ($qty <= 0) continue;
                $sum += $qty * $rates[$r];
            }
        } else { // ships
            foreach ($data as $shipKey => $qty) {
                $qty = (int)$qty;
                if ($qty <= 0) continue;
                $def = $shipDefs[$shipKey] ?? null;
                if (!$def) continue;
                $sum += $qty * $this->shipTradeValue($def, $rates);
            }
        }
        return $sum;
    }

    /**
     * Punkte je Ressource (1 Multiplex = 1 Punkt). Defaults 1/2/3/4 entsprechen
     * `config/server_defaults.php`; sie greifen, wenn der Server-Config-Wert
     * fehlt oder ≤ 0 ist (z.B. ältere Installationen ohne trade_value_* Seed).
     */
    protected function resTradeRates(): array
    {
        $defaults = ['multiplex' => 1, 'dyharra' => 2, 'iradium' => 3, 'eternium' => 4];
        $cfg = $this->serverCfg;
        $out = [];
        foreach (self::RES_KEYS as $r) {
            $v = (int)($cfg['trade_value_' . $r] ?? 0);
            $out[$r] = $v > 0 ? $v : $defaults[$r];
        }
        return $out;
    }

    /** Punkte-Wert eines Schiffes = Σ Baukosten × Ressourcen-Rate (rassenspezifisch). */
    protected function shipTradeValue(array $shipDef, ?array $rates = null): int
    {
        $rates = $rates ?? $this->resTradeRates();
        $cost  = $shipDef['cost'] ?? [];
        $sum   = 0;
        foreach (self::RES_KEYS as $r) {
            $sum += (int)($cost[$r] ?? 0) * $rates[$r];
        }
        return $sum;
    }

    // Lieferzeit für ein Schiff in WT, basierend auf trade_ship_delivery_mode
    // build_wt × {0.5 | 1.0 | 2.0}
    protected function shipDeliveryWt(int $buildWt): int
    {
        $mode = (string)($this->serverCfg['trade_ship_delivery_mode'] ?? 'half');
        return match ($mode) {
            'equal'  => max(1, $buildWt),
            'double' => max(1, $buildWt * 2),
            default  => max(1, (int)floor($buildWt / 2)),
        };
    }

    /**
     * Steuersatz für einen Sektor.
     * - Hat der Sektor `sektor_handelszentrum` gebaut, gilt der vom SK gesetzte
     *   `sectors.tax_pct` (0–10 %; auch 0 ist gültig — explizite Steuerbefreiung).
     * - Sonst der Server-Default `trade_tax_pct` (i.d.R. 5%).
     */
    protected function taxPct(int $sectorId): float
    {
        $defaultTax = (float)($this->serverCfg['trade_tax_pct'] ?? 5);
        if ($sectorId <= 0) return $defaultTax;

        try {
            $row = Database::server($this->slug)->fetchOne(
                "SELECT s.tax_pct,
                        (SELECT 1 FROM sector_buildings sb
                         WHERE sb.sector_id = s.id AND sb.building_key = 'sektor_handelszentrum'
                         LIMIT 1) AS has_center
                 FROM sectors s WHERE s.id = ?",
                [$sectorId]
            );
            if ($row && (int)$row['has_center'] === 1) {
                return (float)$row['tax_pct'];
            }
        } catch (\Throwable $e) {
            // sector_buildings/sectors.tax_pct fehlen evtl. — Default greift
        }
        return $defaultTax;
    }

    protected function logEvent(int $offerId, string $event, ?int $actorId = null, ?array $data = null): void
    {
        Database::server($this->slug)->insert('trade_log', [
            'offer_id'  => $offerId,
            'event'     => $event,
            'actor_id'  => $actorId,
            'data_json' => $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }
}
