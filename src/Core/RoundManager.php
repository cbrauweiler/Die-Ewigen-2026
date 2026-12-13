<?php

namespace DieEwigen\Core;

/**
 * RoundManager – Battleround starten und Rundenreset durchführen pro Server.
 *
 * Battleround:
 *   * schaltet alle Gebäude (außer category=sector_buildings) und Forschungen
 *     für jeden berechtigten Spieler frei,
 *   * vergibt eine konfigurierbare Anzahl Ressourcen + Kollektoren,
 *   * holt sämtliche Flotten direkt nach Hause (slots 1–3 leer, slot 0 home),
 *   * läuft ohne Punkte- oder WT-Limit weiter.
 *
 * Rundenreset:
 *   * leert alle spielerbezogenen Inventartabellen (Gebäude, Forschung, Schiffe,
 *     Verteidigung, Sonden, Agenten, Kollektoren, Bau-Queues, Flotten),
 *   * löscht Hyperfunk + Systemnachrichten endgültig (kein Soft-Delete),
 *   * leert tick_log → WT-/KT-Zähler und Rundenalter beginnen bei 0,
 *   * löst Allianzen vollständig auf (members + diplomacy + requests + alliances),
 *   * setzt Sektoren auf Default zurück (Name leer, Kommandanten weg, Punkte 0,
 *     Sektorartefakte entfernt – sie spawnen in der neuen Runde neu),
 *   * setzt Spieler-Stats zurück (Punkte 0, Rang Omega, vacation/deletion-Flags
 *     gelöscht, hyperfunk_banned_until weg) und gibt Startressourcen,
 *   * verschiebt alle Spieler zurück in Sektor 1 (Startsektor).
 *
 * Neue Runde starten (sofort oder geplant über next_round_start_at):
 *   * verschiebt ebenfalls alle Spieler in Sektor 1 und schaltet die Ticks an.
 */
class RoundManager
{
    private Database $portal;

    public function __construct(?Database $portal = null)
    {
        $this->portal = $portal ?? Database::portal();
    }

    // ─── Battleround ─────────────────────────────────────────────────────────

    /**
     * Battleround für einen Server starten.
     *
     * @param int   $serverId
     * @param array $opts {
     *     int    multiplex          Multiplex pro Spieler
     *     int    dyharra            Dyharra pro Spieler
     *     int    iradium            Iradium pro Spieler
     *     int    eternium           Eternium pro Spieler
     *     int    tronic             Tronic pro Spieler
     *     int    collectors         Kollektoren pro Spieler
     *     bool   include_npc        NPCs einbeziehen (default false)
     *     bool   include_sector1    Spieler in Sektor 1 einbeziehen (default false)
     * }
     */
    public function startBattleround(int $serverId, array $opts): void
    {
        $server = $this->portal->fetchOne("SELECT * FROM servers WHERE id = ?", [$serverId]);
        if (!$server) {
            throw new \RuntimeException("Server {$serverId} nicht gefunden.");
        }

        $db = Database::server($server['slug']);

        // Berechtigte Spieler ermitteln (deletion ignorieren, vacation einbeziehen)
        $eligibleIds = $this->collectEligiblePlayers(
            $db,
            (bool)($opts['include_npc']     ?? false),
            (bool)($opts['include_sector1'] ?? false)
        );
        if (empty($eligibleIds)) {
            // Trotzdem Status-Flag setzen — keine Spieler ist ein valider Edge-Case
            $this->portal->execute(
                "UPDATE servers SET battleround_active = 1, battleround_start_at = NULL WHERE id = ?",
                [$serverId]
            );
            return;
        }

        $idsCsv = implode(',', array_map('intval', $eligibleIds));

        // Gebäude- und Forschungs-Keys aus dem Techtree (nur active=1, Sektor-
        // Gebäude haben jetzt eine eigene category und sind hier ausgeschlossen).
        $buildingKeys = array_column(
            $this->portal->fetchAll(
                "SELECT `key` FROM techtree_items WHERE category = 'buildings' AND active = 1"
            ),
            'key'
        );
        $researchKeys = array_column(
            $this->portal->fetchAll(
                "SELECT `key` FROM techtree_items WHERE category = 'research' AND active = 1"
            ),
            'key'
        );

        // Pro Spieler: alle Gebäude + Forschungen auf level=1 setzen.
        // INSERT IGNORE über UNIQUE(player_id, type) sorgt für Idempotenz.
        foreach ($eligibleIds as $pid) {
            foreach ($buildingKeys as $key) {
                $db->execute(
                    "INSERT INTO buildings (player_id, building_type, level) VALUES (?, ?, 1)
                     ON DUPLICATE KEY UPDATE level = 1",
                    [$pid, $key]
                );
            }
            foreach ($researchKeys as $key) {
                $db->execute(
                    "INSERT INTO research (player_id, research_type, level) VALUES (?, ?, 1)
                     ON DUPLICATE KEY UPDATE level = 1",
                    [$pid, $key]
                );
            }
        }

        // Ressourcen + Kollektoren setzen
        $multiplex  = max(0, (int)($opts['multiplex']  ?? 0));
        $dyharra    = max(0, (int)($opts['dyharra']    ?? 0));
        $iradium    = max(0, (int)($opts['iradium']    ?? 0));
        $eternium   = max(0, (int)($opts['eternium']   ?? 0));
        $tronic     = max(0, (int)($opts['tronic']     ?? 0));
        $collectors = max(0, (int)($opts['collectors'] ?? 0));

        foreach ($eligibleIds as $pid) {
            $db->execute(
                "INSERT INTO resources (player_id, multiplex, dyharra, iradium, eternium, tronic)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                     multiplex = VALUES(multiplex), dyharra = VALUES(dyharra),
                     iradium   = VALUES(iradium),   eternium = VALUES(eternium),
                     tronic    = VALUES(tronic)",
                [$pid, $multiplex, $dyharra, $iradium, $eternium, $tronic]
            );
            $db->execute(
                "INSERT INTO collectors (player_id, quantity) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)",
                [$pid, $collectors]
            );
        }

        // Flotten: nur Aufträge zurücksetzen — Schiffe bleiben in den Slots.
        // Effekt: alles wird auf 'home' geschaltet, unterwegs/defending/returning
        // landen sofort wieder zu Hause (mit ihren Schiffen).
        $db->execute(
            "UPDATE fleets
                SET status = 'home', mission = NULL, target_player_id = NULL,
                    arrives_in_ticks = NULL, ticks_total = NULL,
                    defend_ticks = NULL, defend_ticks_remaining = NULL,
                    detected = 0
              WHERE player_id IN ($idsCsv)"
        );

        // Bau-Warteschlangen leeren (sonst werden alte Aufträge fortgesetzt)
        $db->execute("DELETE FROM build_queue WHERE player_id IN ($idsCsv)");

        // Server-Flag setzen, geplanten Start-Timestamp leeren
        $this->portal->execute(
            "UPDATE servers
                SET battleround_active = 1,
                    battleround_start_at = NULL,
                    ticks_enabled = 1
              WHERE id = ?",
            [$serverId]
        );
    }

    // ─── Rundenreset ─────────────────────────────────────────────────────────

    /**
     * Server vollständig zurücksetzen: alle Spieler-Inventare, Nachrichten,
     * Allianzen, Sektor-Daten — frischer Stand wie nach Server-Provisionierung.
     * Spieler-Accounts (= Zuordnung account_id ↔ players-Zeile) bleiben erhalten,
     * sonst könnten sich Mitglieder nicht wieder einloggen.
     */
    public function endRoundAndReset(int $serverId): void
    {
        $server = $this->portal->fetchOne("SELECT * FROM servers WHERE id = ?", [$serverId]);
        if (!$server) {
            throw new \RuntimeException("Server {$serverId} nicht gefunden.");
        }
        $db = Database::server($server['slug']);

        // Ruhmeshalle: Runde festhalten, falls das nicht schon beim Sieg passiert ist
        // (Reset ohne Erhabenen). Ein Fehler hier darf den Reset nie verhindern.
        try {
            RoundRecap::capture($serverId, $db, 'reset', null, $this->portal);
        } catch (\Throwable $e) {
            error_log('[RoundRecap] ' . $e->getMessage());
        }

        // Account-Leichen vorab entfernen: Löschmodus vollziehen, Inaktive nicht übernehmen
        $this->purgeBeforeReset($serverId, $db, $this->serverConfig($serverId));

        // Inventar / Bestände komplett leeren
        $tables = [
            'buildings', 'research', 'ships', 'defenses', 'collectors',
            'build_queue', 'fleets', 'resources',
            'intel_probes', 'intel_agents', 'intel_missions', 'intel_reports', 'intel_probe_history', 'intel_target_status', 'intel_sabotage',
            'battle_reports', 'hyperfunk', 'messages',
            'alliance_diplomacy', 'alliance_requests', 'alliance_members', 'alliances',
            'alliance_projects', 'alliance_history',
            'sector_buildings', 'sector_build_queue',
            'sector_ships', 'sector_probes', 'sector_probe_reports', 'sector_votes',
            'sector_resources', 'sector_fleets',
            'trade_offers', 'trade_ship_deliveries', 'trade_log',
            'erhabener', 'sector_artifacts',
            'npc_profiles',   // NPCs bekommen in jeder Runde eine neue Persönlichkeit
            'player_missions', // laufende Missionen + Abklingzeiten
            'player_progress', // erreichte Stufen der Fortschrittsbelohnungen
            'player_stats', 'player_activity', 'rank_history', // Statistik: Verlauf + Onlinezeiten gelten je Runde
            'bot_checks', 'bot_metrics', // Botschutz-Prüfungen + Messwerte
            'fleet_xp',        // Kommandanten-Erfahrung je Flotte
            'chat_messages',   // Sektor-/Allianz-/Serverchat (Allianzen und Sektoren gibt es danach neu)
            'converters',     // Energieverteilung → Standard 100 % Multiplex (Converters::normalize)
            'tick_log',   // Rundenalter (WT-Zähler) beginnt wieder bei 0 – Siegmodus 'ticks', Artefakte, Tronic-Skalierung
        ];
        foreach ($tables as $t) {
            try { $db->execute("DELETE FROM `{$t}`"); } catch (\Throwable $e) { /* Tabelle ggf. nicht vorhanden */ }
        }

        // Sektoren auf Default zurück (Sektor 1 behält den Default-Namen)
        $db->execute(
            "UPDATE sectors
                SET sector_name = NULL, commander_id = NULL, base_commander_id = NULL,
                    tax_pct = 0, total_points = 0, player_count = 0"
        );
        // Unendlichkeitssphäre: Codes und Abklingzeiten gelten je Runde (Sphärensektoren werden neu gegründet)
        try { $db->execute("UPDATE sectors SET sphere_code = NULL"); } catch (\Throwable) {}
        try { $db->execute("UPDATE players SET sphere_moved_at = NULL"); } catch (\Throwable) {}
        // Sektor 1 wieder als "Start Sektor" benennen (Konvention aus Provisionierung)
        $db->execute(
            "UPDATE sectors SET sector_name = 'Start Sektor' WHERE number = 1"
        );

        // Spieler-Stats reset (Account-Anker bleibt erhalten)
        $db->execute(
            "UPDATE players
                SET points = 0, rank_label = 'Omega',
                    vacation_until = NULL, vacation_started_at = NULL,
                    deletion_at = NULL, deletion_relocated = 0,
                    hyperfunk_banned_until = NULL,
                    war_artifacts = 0, collectors_stolen = 0"
        );

        // Kommandanten-Erfahrung (Flotten + Türme) gilt je Runde
        try { $db->execute("UPDATE players SET defense_xp = 0"); } catch (\Throwable) {}
        try { $db->execute("UPDATE players SET ally_gift_day = NULL"); } catch (\Throwable) {}

        // Für die nächste Runde gewählte Spielernamen/Rassen übernehmen
        $this->applyNextRoundSettings($serverId, $db);

        // Alle Spieler zurück in den Startsektor (Sektor 1)
        $this->moveAllPlayersToStartSector($db);

        // Heimatflotte (slot 0) für jeden Spieler leer neu anlegen — sonst gibt es
        // keine Default-Flotte mehr, die das Military-UI als 'home' erwartet.
        // Startressourcen wie beim Beitritt (server_config → server_defaults)
        $cfg = require ROOT . '/config/server_defaults.php';
        foreach ($this->portal->fetchAll(
            "SELECT config_key, config_value FROM server_config WHERE server_id = ?", [$serverId]
        ) as $r) {
            $cfg[$r['config_key']] = $r['config_value'];
        }
        $start = [
            'multiplex' => (float)($cfg['start_multiplex'] ?? 1000),
            'dyharra'   => (float)($cfg['start_dyharra']   ?? 0),
            'iradium'   => (float)($cfg['start_iradium']   ?? 0),
            'eternium'  => (float)($cfg['start_eternium']  ?? 0),
            'tronic'    => (float)($cfg['start_tronic']    ?? 0),
        ];

        $players = $db->fetchAll("SELECT id FROM players");
        foreach ($players as $p) {
            $db->insert('resources', ['player_id' => $p['id']] + $start);
            $db->insert('collectors', ['player_id' => $p['id'], 'quantity' => 0]);
            try {
                $db->insert('intel_agents', ['player_id' => $p['id'], 'quantity' => 0]);
            } catch (\Throwable) { /* Tabelle ggf. nicht vorhanden */ }

            for ($slot = 0; $slot <= 3; $slot++) {
                $db->insert('fleets', [
                    'player_id'   => $p['id'],
                    'slot_number' => $slot,
                    'ships_json'  => '{}',
                    'status'      => 'home',
                    'mission'     => null,
                ]);
            }
        }

        // Server-Flags zurück: Battleround beendet, Ticks bleiben aus bis zur
        // nächsten Runde (next_round_start_at oder manueller Start).
        $this->portal->execute(
            "UPDATE servers
                SET battleround_active = 0,
                    battleround_start_at = NULL,
                    battleround_end_at = NULL,
                    ticks_enabled = 0
              WHERE id = ?",
            [$serverId]
        );
    }

    // ─── Rundenende (Sieg) ───────────────────────────────────────────────────

    /**
     * Runde ist gewonnen (Erhabener hat die Haltedauer erreicht): Ticks aus, Sieger markieren,
     * alle benachrichtigen, Ruhmeshalle festhalten, ggf. Auto-Battleround einplanen.
     * EINZIGE Stelle für das Rundenende – aufgerufen aus cron/kt.php (Countdown in KT).
     */
    public function finishRound(int $serverId, Database $db, int $winnerPid): void
    {
        $winner = $db->fetchOne("SELECT id, player_name FROM players WHERE id = ?", [$winnerPid]);
        $name   = $winner['player_name'] ?? 'Unbekannt';

        $db->execute("UPDATE erhabener SET active = 0 WHERE active = 1");
        $db->execute("UPDATE players SET rank_label = '🏆 Der Erhabene' WHERE id = ?", [$winnerPid]);
        $this->portal->execute("UPDATE servers SET ticks_enabled = 0 WHERE id = ?", [$serverId]);

        $recapId = null;
        try {
            $recapId = RoundRecap::capture($serverId, $db, 'erhabener', $winnerPid, $this->portal);
        } catch (\Throwable $e) {
            error_log('[RoundRecap] ' . $e->getMessage());
        }
        $link = $recapId ? "\n\nDer Rückblick auf die Runde steht in der Ruhmeshalle im Portal." : '';

        $now  = date('Y-m-d H:i:s');
        $rows = [];
        foreach ($db->fetchAll("SELECT id FROM players WHERE is_npc = 0") as $p) {
            $me = (int)$p['id'] === $winnerPid;
            $rows[] = [(int)$p['id'], 'erhabener',
                $me ? '🏆 RUNDENENDE – SIEG!' : '🏆 RUNDENENDE',
                ($me ? "Du hast die Runde gewonnen! Glückwunsch, Erhabener." : "{$name} hat die Runde als Erhabener gewonnen!") . $link,
                $now];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            $db->execute("INSERT INTO messages (player_id, type, subject, body, sent_at) VALUES "
                . implode(',', array_fill(0, count($chunk), '(?,?,?,?,?)')), array_merge(...$chunk));
        }

        // Auto-Battleround: Startzeit einplanen, der Master-Cron startet sie dann
        $autoHrs = (int)($this->portal->fetchValue(
            "SELECT auto_battleround_hours_after_end FROM servers WHERE id = ?", [$serverId]) ?? 0);
        if ($autoHrs > 0) {
            $this->portal->execute("UPDATE servers SET battleround_start_at = ? WHERE id = ?",
                [date('Y-m-d H:i:s', time() + $autoHrs * 3600), $serverId]);
        }
    }

    // ─── Account-Leichen vor dem Reset ───────────────────────────────────────

    /** server_config dieses Servers über den Defaults. */
    public function serverConfig(int $serverId): array
    {
        $cfg = require ROOT . '/config/server_defaults.php';
        foreach ($this->portal->fetchAll(
            "SELECT config_key, config_value FROM server_config WHERE server_id = ?", [$serverId]
        ) as $r) {
            $cfg[$r['config_key']] = $r['config_value'];
        }
        return $cfg;
    }

    /**
     * Spieler, die beim Rundenreset nicht in die neue Runde übernommen werden:
     *   * Löschmodus aktiv (selbst beantragt) → wird vollzogen
     *   * Inaktivitäts-Urlaub oder seit round_purge_inactive_days Tagen nicht im Spiel
     * Nie: NPCs und Spieler im selbst gewählten Urlaubsmodus.
     * @return array<int, array{id:int, account_id:int, player_name:string, last_active:?string, reason:string}>
     */
    public function purgeCandidates(Database $db, array $cfg): array
    {
        $days = (int)($cfg['round_purge_inactive_days'] ?? 30);
        try {
            $rows = $db->fetchAll(
                "SELECT id, account_id, player_name, COALESCE(last_active, created_at) AS last_active,
                        deletion_at, vacation_inactive
                 FROM players
                 WHERE COALESCE(is_npc, 0) = 0
                   AND (
                        deletion_at IS NOT NULL
                     OR (? > 0 AND (vacation_started_at IS NULL OR vacation_inactive = 1)
                               AND (vacation_inactive = 1 OR COALESCE(last_active, created_at) < (NOW() - INTERVAL ? DAY)))
                   )
                 ORDER BY player_name",
                [$days, max(1, $days)]
            );
        } catch (\Throwable) {
            return []; // Spalten fehlen auf altem Server
        }
        return array_map(fn($r) => [
            'id' => (int)$r['id'], 'account_id' => (int)$r['account_id'], 'player_name' => $r['player_name'],
            'last_active' => $r['last_active'],
            'reason' => !empty($r['deletion_at']) ? 'Löschmodus' : (!empty($r['vacation_inactive']) ? 'Inaktivitäts-Urlaub' : 'inaktiv'),
        ], $rows);
    }

    /** Kandidaten endgültig entfernen (Spieler + Servermitgliedschaft; der Portal-Account bleibt). */
    public function purgeBeforeReset(int $serverId, Database $db, array $cfg): int
    {
        $n = 0;
        foreach ($this->purgeCandidates($db, $cfg) as $c) {
            PlayerPurge::purge($db, $c['id']);
            try {
                $this->portal->execute(
                    "DELETE FROM server_members WHERE server_id = ? AND account_id = ?", [$serverId, $c['account_id']]
                );
            } catch (\Throwable) {}
            $n++;
        }
        return $n;
    }

    /**
     * Vorwarnung vor einem geplanten Reset (battleround_end_at): Systemnachricht an jeden
     * Kandidaten, der nicht im Löschmodus ist – einmal je geplantem Reset-Termin.
     */
    public function warnPurgeCandidates(array $server, Database $db, array $cfg): int
    {
        $warnDays = (int)($cfg['round_purge_warn_days'] ?? 3);
        $resetAt  = $server['battleround_end_at'] ?? null;
        if ($warnDays <= 0 || !$resetAt || strtotime($resetAt) - time() > $warnDays * 86400) return 0;

        $subject = 'Rundenneustart am ' . date('d.m.Y H:i', strtotime($resetAt));
        $n = 0;
        foreach ($this->purgeCandidates($db, $cfg) as $c) {
            if ($c['reason'] === 'Löschmodus') continue;
            if ($db->fetchValue("SELECT id FROM messages WHERE player_id = ? AND subject = ? LIMIT 1", [$c['id'], $subject])) continue;
            $db->insert('messages', [
                'player_id' => $c['id'], 'type' => 'system', 'subject' => $subject,
                'body' => 'Dein Spieler war längere Zeit nicht aktiv und wird beim Rundenneustart nicht in die neue Runde übernommen. '
                        . 'Betritt den Server vor dem ' . date('d.m.Y H:i', strtotime($resetAt)) . ', damit er erhalten bleibt. '
                        . 'Danach kannst du jederzeit wieder neu beitreten.',
                'sent_at' => date('Y-m-d H:i:s'),
            ]);
            $n++;
        }
        return $n;
    }

    // ─── Neue Runde starten ──────────────────────────────────────────────────

    /**
     * Setzt alle Spieler in Sektor 1 zurück, schaltet `ticks_enabled = 1` und
     * räumt `next_round_start_at` weg. Wird manuell oder per Zeitplan (Cron) ausgelöst.
     * Üblicherweise wurde vorher endRoundAndReset() aufgerufen.
     */
    public function startNewRound(int $serverId): void
    {
        $server = $this->portal->fetchOne("SELECT * FROM servers WHERE id = ?", [$serverId]);
        if (!$server) {
            throw new \RuntimeException("Server {$serverId} nicht gefunden.");
        }
        $db = Database::server($server['slug']);

        // Namens-/Rassenwahl, die nach dem Reset (Pause bis Rundenstart) gespeichert
        // wurde, noch übernehmen – aber nur, solange die Runde frisch ist (kein WT
        // gelaufen), sonst passten Gebäude/Forschung nicht mehr zur Rasse.
        $fresh = false;
        try { $fresh = (int)$db->fetchValue("SELECT COUNT(*) FROM tick_log") === 0; } catch (\Throwable) {}
        if ($fresh) {
            $this->applyNextRoundSettings($serverId, $db);
        }

        $this->moveAllPlayersToStartSector($db);

        $this->portal->execute(
            "UPDATE servers
                SET ticks_enabled = 1,
                    next_round_start_at = NULL,
                    battleround_active = 0
              WHERE id = ?",
            [$serverId]
        );
    }

    // ─── Einstellungen für die nächste Runde ─────────────────────────────────

    /**
     * Übernimmt die in den Optionen gewählten Werte für die nächste Runde
     * (`server_members.next_player_name` / `next_race`, Portal-DB) in die
     * `players`-Zeilen und leert sie danach. Ein Name, der schon von einem
     * anderen Spieler belegt ist (case-insensitive, nach allen Umbenennungen),
     * wird übersprungen – der Spieler behält dann seinen alten Namen.
     *
     * @return int Anzahl geänderter Spieler
     */
    public function applyNextRoundSettings(int $serverId, Database $db): int
    {
        try {
            $wishes = $this->portal->fetchAll(
                "SELECT account_id, next_player_name, next_race
                   FROM server_members
                  WHERE server_id = ?
                    AND (next_player_name IS NOT NULL OR next_race IS NOT NULL)",
                [$serverId]
            );
        } catch (\Throwable) {
            return 0;   // Spalten fehlen (alte Portal-DB)
        }
        if (!$wishes) return 0;

        $races   = require ROOT . '/config/races.php';
        $players = [];   // account_id => ['id', 'player_name', 'race']
        foreach ($db->fetchAll("SELECT id, account_id, player_name, race FROM players") as $p) {
            $players[(int)$p['account_id']] = $p;
        }
        // Belegte Namen (lowercase) => player_id
        $taken = [];
        foreach ($players as $p) {
            $taken[mb_strtolower($p['player_name'])] = (int)$p['id'];
        }

        $changed = 0;
        foreach ($wishes as $w) {
            $p = $players[(int)$w['account_id']] ?? null;
            if (!$p) continue;
            $set = [];

            $race = (string)($w['next_race'] ?? '');
            if ($race !== '' && isset($races[$race]) && $race !== $p['race']) {
                $set['race'] = $race;
            }

            $name = trim((string)($w['next_player_name'] ?? ''));
            $len  = mb_strlen($name);
            if ($name !== '' && $name !== $p['player_name'] && $len >= 2 && $len <= 32) {
                $key   = mb_strtolower($name);
                $owner = $taken[$key] ?? null;
                if ($owner === null || $owner === (int)$p['id']) {
                    unset($taken[mb_strtolower($p['player_name'])]);
                    $taken[$key] = (int)$p['id'];
                    $set['player_name'] = $name;
                }
            }

            if ($set) {
                $cols = implode(', ', array_map(fn($c) => "`{$c}` = ?", array_keys($set)));
                $db->execute("UPDATE players SET {$cols} WHERE id = ?", [...array_values($set), $p['id']]);
                $changed++;
            }
        }

        $this->portal->execute(
            "UPDATE server_members SET next_player_name = NULL, next_race = NULL WHERE server_id = ?",
            [$serverId]
        );
        return $changed;
    }

    // ─── Startsektor ─────────────────────────────────────────────────────────

    /**
     * Alle Spieler (inkl. NPCs) in Sektor 1 verschieben und dort fortlaufend
     * nummerieren (Reihenfolge = Beitrittsreihenfolge). Sektor-Zähler werden
     * neu gesetzt, offene Umzugs-Markierungen entfernt. Leere Platzhalter-
     * Systeme werden gelöscht (npc.php legt sie bei Bedarf neu an).
     *
     * @return int Anzahl verschobener Spieler
     */
    public function moveAllPlayersToStartSector(Database $db): int
    {
        $startId = (int)($db->fetchValue("SELECT id FROM sectors WHERE number = 1") ?? 0);
        if ($startId === 0) {
            throw new \RuntimeException('Startsektor (Sektor 1) nicht gefunden.');
        }

        $db->execute("DELETE FROM systems WHERE player_id IS NULL");

        $players = $db->fetchAll(
            "SELECT p.id, sys.id AS system_id
               FROM players p
               LEFT JOIN systems sys ON sys.player_id = p.id
              ORDER BY p.id ASC"
        );

        $num = 0;
        foreach ($players as $p) {
            $num++;
            if ($p['system_id'] !== null) {
                $db->execute(
                    "UPDATE systems SET sector_id = ?, system_number = ? WHERE id = ?",
                    [$startId, $num, $p['system_id']]
                );
            } else {
                $db->insert('systems', [
                    'sector_id'     => $startId,
                    'system_number' => $num,
                    'player_id'     => $p['id'],
                    'joined_at'     => date('Y-m-d H:i:s'),
                ]);
            }
        }

        $db->execute("UPDATE players SET sector_id = ?, relocation_pending = 0", [$startId]);
        $db->execute("UPDATE sectors SET player_count = 0 WHERE id <> ?", [$startId]);
        $db->execute("UPDATE sectors SET player_count = ? WHERE id = ?", [$num, $startId]);

        return $num;
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    /**
     * Liste der Spieler-IDs, die für die Battleround in Frage kommen.
     * Spieler im Löschmodus sind immer ausgeschlossen, vacation ist immer drin.
     */
    private function collectEligiblePlayers(Database $db, bool $includeNpc, bool $includeSector1): array
    {
        $sql    = "SELECT p.id FROM players p WHERE p.deletion_at IS NULL";
        $params = [];
        if (!$includeNpc) {
            $sql .= " AND COALESCE(p.is_npc, 0) = 0";
        }
        if (!$includeSector1) {
            // Spieler in Sektor 1 ausschließen (über sectors.number = 1)
            $sql .= " AND p.sector_id NOT IN (SELECT id FROM sectors WHERE number = 1)";
        }
        $rows = $db->fetchAll($sql, $params);
        return array_column($rows, 'id');
    }
}
