<?php

namespace DieEwigen\Models;

use DieEwigen\Core\Database;

/**
 * Player – Spieler auf einem Server
 */
class Player
{
    private Database $db;
    private string   $slug;

    public const RANKS = [
        'Alpha','Beta','Gamma','Delta','Epsilon','Zeta','Eta','Theta',
        'Iota','Kappa','Lambda','Mu','Nu','Xi','Omikron','Pi',
        'Rho','Sigma','Tau','Ypsilon','Phi','Chi','Psi','Omega'
    ];

    public function __construct(string $serverSlug)
    {
        $this->slug = $serverSlug;
        $this->db   = Database::server($serverSlug);
    }

    // -------------------------------------------------------------------------
    // Lesen
    // -------------------------------------------------------------------------

    public function byAccountId(int $accountId): ?array
    {
        return $this->db->fetchOne(
            "SELECT p.*, p.player_name, sys.sector_id, sys.system_number,
                    sec.number AS sector_number
             FROM players p
             LEFT JOIN systems sys ON sys.player_id = p.id
             LEFT JOIN sectors sec ON sec.id = sys.sector_id
             WHERE p.account_id = ?",
            [$accountId]
        );
    }

    public function byId(int $id): ?array
    {
        return $this->db->fetchOne(
            "SELECT p.*, p.player_name, sys.sector_id
             FROM players p
             LEFT JOIN systems sys ON sys.player_id = p.id
             WHERE p.id = ?",
            [$id]
        );
    }

    public function resources(int $playerId): array
    {
        return $this->db->fetchOne(
            "SELECT * FROM resources WHERE player_id = ?",
            [$playerId]
        ) ?? ['multiplex'=>0,'dyharra'=>0,'iradium'=>0,'eternium'=>0,'tronic'=>0];
    }

    public function collectors(int $playerId): int
    {
        $row = $this->db->fetchOne(
            "SELECT quantity FROM collectors WHERE player_id = ?",
            [$playerId]
        );
        return (int)($row['quantity'] ?? 0);
    }

    public function buildings(int $playerId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT building_type, level FROM buildings WHERE player_id = ?",
            [$playerId]
        );
        $result = [];
        foreach ($rows as $r) {
            $result[$r['building_type']] = (int)$r['level'];
        }
        return $result;
    }

    public function research(int $playerId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT research_type, level FROM research WHERE player_id = ?",
            [$playerId]
        );
        $result = [];
        foreach ($rows as $r) {
            $result[$r['research_type']] = (int)$r['level'];
        }
        return $result;
    }

    public function ships(int $playerId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT ship_type, quantity FROM ships WHERE player_id = ?",
            [$playerId]
        );
        $result = [];
        foreach ($rows as $r) {
            $result[$r['ship_type']] = (int)$r['quantity'];
        }
        return $result;
    }

    public function defenses(int $playerId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT defense_type, quantity FROM defenses WHERE player_id = ?",
            [$playerId]
        );
        $result = [];
        foreach ($rows as $r) {
            $result[$r['defense_type']] = (int)$r['quantity'];
        }
        return $result;
    }

    public function fleets(int $playerId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM fleets WHERE player_id = ? ORDER BY slot_number",
            [$playerId]
        );
    }

    public function converters(int $playerId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM converters WHERE player_id = ?",
            [$playerId]
        );
    }

    public function agents(int $playerId): int
    {
        $row = $this->db->fetchOne(
            "SELECT quantity FROM intel_agents WHERE player_id = ?",
            [$playerId]
        );
        return (int)($row['quantity'] ?? 0);
    }

    public function buildQueue(int $playerId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM build_queue WHERE player_id = ? ORDER BY finishes_at ASC",
            [$playerId]
        );
    }

    public function unreadMessages(int $playerId): int
    {
        return (int)$this->db->fetchValue(
            "SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0",
            [$playerId]
        );
    }

    public function alliance(int $playerId): ?array
    {
        return $this->db->fetchOne(
            "SELECT a.*, am.role FROM alliances a
             JOIN alliance_members am ON am.alliance_id = a.id
             WHERE am.player_id = ?",
            [$playerId]
        );
    }

    // -------------------------------------------------------------------------
    // Sektor-Rangliste
    // -------------------------------------------------------------------------

    public function sectorPlayers(int $sectorId): array
    {
        return $this->db->fetchAll(
            "SELECT p.*, p.player_name,
                    sys.system_number,
                    sys.sector_id,
                    COALESCE(c.quantity,0) AS collector_count
             FROM players p
             JOIN systems sys ON sys.player_id = p.id
             LEFT JOIN collectors c ON c.player_id = p.id
             WHERE sys.sector_id = ?
             ORDER BY sys.system_number ASC",
            [$sectorId]
        );
    }

    /** Koordinate als String: "Sektor:System-Nummer" */
    public static function coord(int $sectorNumber, int $systemNumber): string
    {
        return $sectorNumber . ':' . $systemNumber;
    }

    public function allPlayersRanked(): array
    {
        return $this->db->fetchAll(
            "SELECT p.*, p.player_name, sys.sector_id,
                    sys.system_number,
                    sec.number AS sector_number,
                    COALESCE(c.quantity,0) AS collector_count
             FROM players p
             JOIN systems sys ON sys.player_id = p.id
             JOIN sectors sec ON sec.id = sys.sector_id
             LEFT JOIN collectors c ON c.player_id = p.id
             ORDER BY p.points DESC"
        );
    }

    /**
     * Rang berechnen: gleichmäßig über alle 24 Stufen verteilt
     * Platz 1 von 100 → Alpha, letzter → Omega
     */
    public static function calcRank(int $position, int $total): string
    {
        if ($total <= 0) return self::RANKS[23];
        $idx = (int)floor(($position - 1) / $total * 24);
        $idx = max(0, min(23, $idx));
        return self::RANKS[$idx];
    }

    // -------------------------------------------------------------------------
    // Erstellen (Beitritt zu Server)
    // -------------------------------------------------------------------------

    public function create(int $accountId, string $race, string $systemName, int $sectorId, array $startResources): int
    {
        $this->db->beginTransaction();
        try {
            // Spieler anlegen
            $playerId = $this->db->insert('players', [
                'account_id'  => $accountId,
                'player_name' => $systemName,
                'race'        => $race,
                'points'      => 0,
                'created_at'  => date('Y-m-d H:i:s'),
            ]);

            // System-Nummer: nächste freie Nummer im Sektor
            $nextNum = (int)$this->db->fetchValue(
                "SELECT COALESCE(MAX(system_number), 0) + 1 FROM systems WHERE sector_id = ?",
                [$sectorId]
            );
            $this->db->insert('systems', [
                'sector_id'     => $sectorId,
                'system_number' => $nextNum,
                'player_id'     => $playerId,
                'joined_at'     => date('Y-m-d H:i:s'),
            ]);

            // Koordinaten-Cache setzen
            $sectorNum = (int)($this->db->fetchValue("SELECT number FROM sectors WHERE id=?", [$sectorId]) ?? 0);
            $this->db->execute(
                "UPDATE players SET sector_id=? WHERE id=?",
                [$sectorId, $playerId]
            );

            // Sektor-Zähler erhöhen
            $this->db->execute(
                "UPDATE sectors SET player_count = player_count + 1 WHERE id = ?",
                [$sectorId]
            );

            // Startressourcen
            $this->db->insert('resources', [
                'player_id' => $playerId,
                'multiplex' => $startResources['multiplex'] ?? 0,
                'dyharra'   => $startResources['dyharra']   ?? 0,
                'iradium'   => $startResources['iradium']   ?? 0,
                'eternium'  => $startResources['eternium']  ?? 0,
                'tronic'    => $startResources['tronic']    ?? 0,
            ]);

            // Kollektoren-Eintrag (leer)
            $this->db->insert('collectors', [
                'player_id' => $playerId,
                'quantity'  => 0,
            ]);

            // Agenten-Eintrag (leer)
            $this->db->insert('intel_agents', [
                'player_id' => $playerId,
                'quantity'  => 0,
            ]);

            // 4 Flottenslots anlegen (0 = Heimat, 1-3 = beweglich)
            for ($slot = 0; $slot <= 3; $slot++) {
                $this->db->insert('fleets', [
                    'player_id'   => $playerId,
                    'slot_number' => $slot,
                    'status'      => 'home',
                    'ships_json'  => '{}',
                ]);
            }

            $this->db->commit();
            return $playerId;

        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    // -------------------------------------------------------------------------
    // Urlaubsmodus
    // -------------------------------------------------------------------------

    /** Befristeter Urlaub (z.B. von Sanktionen), legacy-API. */
    public function setVacation(int $playerId, ?int $days): void
    {
        $until = $days ? date('Y-m-d H:i:s', strtotime("+{$days} days")) : null;
        try {
            $this->db->execute(
                "UPDATE players SET vacation_until = ? WHERE id = ?",
                [$until, $playerId]
            );
        } catch (\Throwable) {
            // Spalte noch nicht vorhanden – Migration ausführen
        }
    }

    /** Spielergesteuerter, unbefristeter Urlaub (Mindestlaufzeit 1 Tag). */
    public function startManualVacation(int $playerId): void
    {
        try {
            $this->db->execute(
                "UPDATE players SET vacation_started_at = NOW(), vacation_inactive = 0 WHERE id = ?",
                [$playerId]
            );
        } catch (\Throwable) {}
    }

    /** Beendet den manuell gestarteten Urlaub. Der Aufrufer muss sicherstellen,
     *  dass die Mindestlaufzeit erreicht ist (siehe canEndManualVacation()). */
    public function endManualVacation(int $playerId): void
    {
        try {
            $this->db->execute(
                "UPDATE players SET vacation_started_at = NULL, vacation_inactive = 0 WHERE id = ?",
                [$playerId]
            );
        } catch (\Throwable) {}
    }

    public function isOnVacation(int $playerId): bool
    {
        try {
            $row = $this->db->fetchOne(
                "SELECT vacation_until, vacation_started_at FROM players WHERE id = ?",
                [$playerId]
            );
        } catch (\Throwable) {
            return false; // Spalten existieren noch nicht (vor Migration)
        }
        if (!$row) return false;
        if (!empty($row['vacation_until']) && strtotime($row['vacation_until']) > time()) return true;
        if (!empty($row['vacation_started_at'])) return true;
        return false;
    }

    /**
     * Manueller Urlaub ist frühestens 24h nach Aktivierung deaktivierbar.
     * Liefert auch den Zeitpunkt zurück, ab dem deaktiviert werden kann.
     */
    public function canEndManualVacation(int $playerId): array
    {
        $row = $this->db->fetchOne(
            "SELECT vacation_started_at FROM players WHERE id = ?",
            [$playerId]
        );
        if (!$row || empty($row['vacation_started_at'])) {
            return ['active' => false, 'can_end' => false, 'ends_at' => null];
        }
        $started = strtotime($row['vacation_started_at']);
        $endable = $started + 86400;
        return [
            'active'  => true,
            'can_end' => time() >= $endable,
            'ends_at' => date('Y-m-d H:i:s', $endable),
            'started_at' => $row['vacation_started_at'],
        ];
    }

    // -------------------------------------------------------------------------
    // Punkte aktualisieren
    // -------------------------------------------------------------------------

    public function recalcPoints(int $playerId, array $serverCfg): void
    {
        $buildings  = $this->buildings($playerId);
        $research   = $this->research($playerId);
        $ships      = $this->ships($playerId);
        $collectors = $this->collectors($playerId);
        $agents     = $this->agents($playerId);

        $points = 0;

        // Gebäude: Summe aller Level
        foreach ($buildings as $level) {
            $points += $level * 10;
        }
        // Forschung: Summe aller Level
        foreach ($research as $level) {
            $points += $level * 15;
        }
        // Schiffe: Summe
        foreach ($ships as $qty) {
            $points += $qty * 5;
        }
        // Kollektoren
        $points += $collectors * (int)($serverCfg['points_per_collector'] ?? 10);
        // Agenten (bis Cap)
        $cap = (int)($serverCfg['points_agent_cap'] ?? 50000);
        $ppa = (int)($serverCfg['points_per_agent'] ?? 1);
        $points += min($agents, $cap) * $ppa;

        $this->db->execute(
            "UPDATE players SET points = ? WHERE id = ?",
            [$points, $playerId]
        );
    }
}
