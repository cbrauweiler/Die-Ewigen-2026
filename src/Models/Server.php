<?php

namespace DieEwigen\Models;

use DieEwigen\Core\Database;
use RuntimeException;

/**
 * Server – Verwaltung von Spielservern
 */
class Server
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::portal();
    }

    // -------------------------------------------------------------------------
    // Lesen
    // -------------------------------------------------------------------------

    public function all(bool $includeHidden = false): array
    {
        $where = $includeHidden ? '' : "WHERE visible = 1";
        return $this->db->fetchAll(
            "SELECT * FROM servers $where ORDER BY (type = 'production') DESC, sort_order ASC, name ASC"
        );
    }

    public function allForAdmin(): array
    {
        return $this->db->fetchAll(
            "SELECT s.*,
                    (SELECT COUNT(*) FROM server_members sm WHERE sm.server_id = s.id) AS player_count
             FROM servers s
             ORDER BY (type = 'production') DESC, sort_order ASC, name ASC"
        );
    }

    public function byId(int $id): ?array
    {
        return $this->db->fetchOne("SELECT * FROM servers WHERE id = ?", [$id]);
    }

    public function bySlug(string $slug): ?array
    {
        return $this->db->fetchOne("SELECT * FROM servers WHERE slug = ?", [$slug]);
    }

    /** Konfiguration als Key-Value-Array */
    public function config(int $serverId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT config_key, config_value FROM server_config WHERE server_id = ?",
            [$serverId]
        );
        $cfg = [];
        foreach ($rows as $row) {
            $cfg[$row['config_key']] = $row['config_value'];
        }
        return $cfg;
    }

    /** Einen einzelnen Config-Wert lesen */
    public function configValue(int $serverId, string $key, mixed $default = null): mixed
    {
        $val = $this->db->fetchValue(
            "SELECT config_value FROM server_config WHERE server_id = ? AND config_key = ?",
            [$serverId, $key]
        );
        return $val ?? $default;
    }

    /** Spielmitgliedschaft prüfen */
    public function hasMember(int $serverId, int $accountId): bool
    {
        return (bool) $this->db->fetchOne(
            "SELECT id FROM server_members WHERE server_id = ? AND account_id = ?",
            [$serverId, $accountId]
        );
    }

    // -------------------------------------------------------------------------
    // Erstellen
    // -------------------------------------------------------------------------

    /**
     * Neuen Server anlegen (inkl. Datenbank + Schema).
     *
     * @param array $data   Felder aus dem Admin-Formular
     * @param array $config Überschreibungen für server_defaults
     * @return array{success: bool, error?: string, server_id?: int}
     */
    public function create(array $data, array $config = []): array
    {
        // Validierung
        $slug = strtolower(trim($data['slug'] ?? ''));
        if (!preg_match('/^[a-z0-9\-_]{2,32}$/', $slug)) {
            return ['success' => false, 'error' => 'URL-Kürzel (aus Servername): nur Kleinbuchstaben, Zahlen, Bindestriche/Unterstriche (2–32 Zeichen).'];
        }
        if ($this->bySlug($slug)) {
            return ['success' => false, 'error' => "URL-Kürzel '$slug' ist bereits vergeben (Servername zu ähnlich zu einem bestehenden Server)."];
        }

        $name       = trim($data['name'] ?? '');
        $galaxyName = trim($data['galaxy_name'] ?? $name);
        $type       = in_array($data['type'] ?? '', ['production', 'dev']) ? $data['type'] : 'production';

        // DB-Name aus Eingabe übernehmen; Fallback wenn leer: aus Slug ableiten
        $dbName = trim($data['db_name'] ?? '');
        if ($dbName === '') {
            $dbName = preg_replace('/[^a-z0-9]/', '_', $slug);
        }
        if (!preg_match('/^[A-Za-z0-9_]{2,64}$/', $dbName)) {
            return ['success' => false, 'error' => 'Datenbankname: nur Buchstaben, Zahlen, Unterstriche (2–64 Zeichen).'];
        }
        // DB-Name darf nicht doppelt vorkommen (eigene Tabelle, da Unique-Constraint)
        if ($this->db->fetchOne("SELECT id FROM servers WHERE db_name = ?", [$dbName])) {
            return ['success' => false, 'error' => "Datenbankname '$dbName' ist bereits einem anderen Server zugeordnet."];
        }

        if (strlen($name) < 2) {
            return ['success' => false, 'error' => 'Servername zu kurz.'];
        }

        // WICHTIG: provisionDatabase() verwendet DDL (CREATE DATABASE, USE) –
        // diese Statements beenden in MySQL implizit jede offene Transaktion.
        // Daher: erst DB anlegen, dann Portal-Einträge in Transaktion schreiben.

        // 1. Server-Datenbank anlegen + Schema einspielen (vor der Transaktion!)
        try {
            $this->provisionDatabase($dbName);
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Datenbankfehler: ' . $e->getMessage()];
        }

        // 2. Portal-Einträge in Transaktion schreiben
        $this->db->beginTransaction();
        try {
            $serverId = $this->db->insert('servers', [
                'slug'         => $slug,
                'name'         => $name,
                'galaxy_name'  => $galaxyName,
                'type'         => $type,
                'status'       => $data['status'] ?? 'active',
                'db_name'      => $dbName,
                'visible'      => (int) ($data['visible'] ?? 1),
                // ans Ende seiner Gruppe (Produktiv/Dev) – Reihenfolge per Drag & Drop in Admin → Server
                'sort_order'   => (int)($this->db->fetchValue("SELECT COALESCE(MAX(sort_order), 0) FROM servers WHERE type = ?", [$type]) ?? 0) + 10,
                'registration' => $data['registration'] ?? 'open',
                'created_at'   => date('Y-m-d H:i:s'),
            ]);

            // Konfiguration speichern (Defaults + Überschreibungen)
            $defaults = require ROOT . '/config/server_defaults.php';
            $merged   = array_merge($defaults, $config);
            foreach ($merged as $key => $value) {
                $this->db->insert('server_config', [
                    'server_id'    => $serverId,
                    'config_key'   => $key,
                    'config_value' => (string) $value,
                ]);
            }

            $this->db->commit();
            return ['success' => true, 'server_id' => $serverId];

        } catch (\Throwable $e) {
            $this->db->rollback();
            // Server-DB wurde bereits angelegt – aufräumen
            try {
                Database::portal()->pdo()->exec("DROP DATABASE IF EXISTS `$dbName`");
            } catch (\Throwable) {}
            return ['success' => false, 'error' => 'Fehler beim Anlegen: ' . $e->getMessage()];
        }
    }

    // -------------------------------------------------------------------------
    // Aktualisieren
    // -------------------------------------------------------------------------

    public function updateConfig(int $serverId, array $config): void
    {
        foreach ($config as $key => $value) {
            $existing = $this->db->fetchOne(
                "SELECT id FROM server_config WHERE server_id = ? AND config_key = ?",
                [$serverId, $key]
            );
            if ($existing) {
                $this->db->update('server_config', ['config_value' => (string) $value],
                    'server_id = ? AND config_key = ?', [$serverId, $key]);
            } else {
                $this->db->insert('server_config', [
                    'server_id'    => $serverId,
                    'config_key'   => $key,
                    'config_value' => (string) $value,
                ]);
            }
        }
    }

    public function updateMeta(int $serverId, array $data): void
    {
        $allowed = ['name', 'galaxy_name', 'type', 'status', 'visible', 'registration', 'max_players', 'ticks_enabled'];
        $update  = array_intersect_key($data, array_flip($allowed));
        if ($update) {
            $this->db->update('servers', $update, 'id = ?', [$serverId]);
        }
    }

    // -------------------------------------------------------------------------
    // Reset (DEV-Server)
    // -------------------------------------------------------------------------

    public function reset(int $serverId): array
    {
        $server = $this->byId($serverId);
        if (!$server) {
            return ['success' => false, 'error' => 'Server nicht gefunden.'];
        }
        if ($server['type'] !== 'dev') {
            return ['success' => false, 'error' => 'Nur DEV-Server können zurückgesetzt werden.'];
        }

        try {
            $pdo = Database::portal()->pdo();
            $dbName = $server['db_name'];
            $pdo->exec("DROP DATABASE IF EXISTS `$dbName`");
            $this->db->execute("DELETE FROM server_members WHERE server_id = ?", [$serverId]);
            $this->provisionDatabase($dbName);
            return ['success' => true];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    // -------------------------------------------------------------------------
    // Datenbank anlegen + Schema einspielen
    // -------------------------------------------------------------------------

    private function provisionDatabase(string $dbName): void
    {
        $pdo = Database::portal()->pdo();

        // 1. Datenbank ggf. anlegen. Auf Hosting-Setups mit eingeschränkten
        //    Rechten muss der Hosting-Admin sie vorab leer anlegen – dann
        //    überspringen wir CREATE und nutzen sie direkt.
        $exists = (bool) $pdo->query(
            "SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = "
            . $pdo->quote($dbName)
        )->fetchColumn();

        if (!$exists) {
            try {
                $pdo->exec("CREATE DATABASE `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            } catch (\Throwable $e) {
                throw new RuntimeException(
                    "Datenbank '{$dbName}' existiert nicht und konnte nicht angelegt werden. "
                    . "Hosting-Admin: bitte leere Datenbank '{$dbName}' anlegen "
                    . "(Charset utf8mb4, Collation utf8mb4_unicode_ci) und Server-Anlage erneut versuchen. "
                    . "Server-Meldung: " . $e->getMessage()
                );
            }
        }

        // 2. Schema einspielen
        $schema = file_get_contents(ROOT . '/install/server_schema.sql');
        if (!$schema) {
            throw new RuntimeException('server_schema.sql nicht gefunden.');
        }

        $pdo->exec("USE `$dbName`");
        foreach (Database::splitSql($schema) as $stmt) {
            $pdo->exec($stmt);
        }

        // Schema ist aktuell → alle vorhandenen Server-Migrationen als eingespielt markieren
        \DieEwigen\Core\Migrator::markAllApplied($pdo, \DieEwigen\Core\Migrator::TARGET_SERVER);

        // Zurück zur Portal-DB wechseln
        $portalCfg = require ROOT . '/config/portal.php';
        $pdo->exec("USE `{$portalCfg['db']['name']}`");
    }

    // -------------------------------------------------------------------------
    // Server löschen
    // -------------------------------------------------------------------------

    public function delete(int $serverId): array
    {
        $server = $this->byId($serverId);
        if (!$server) {
            return ['success' => false, 'error' => 'Server nicht gefunden.'];
        }
        try {
            $pdo    = Database::portal()->pdo();
            $dbName = $server['db_name'];
            $pdo->exec("DROP DATABASE IF EXISTS `{$dbName}`");
            $this->db->execute("DELETE FROM server_members WHERE server_id = ?", [$serverId]);
            $this->db->execute("DELETE FROM server_config  WHERE server_id = ?", [$serverId]);
            $this->db->execute("DELETE FROM admin_roles    WHERE server_id = ?", [$serverId]);
            $this->db->execute("DELETE FROM servers        WHERE id = ?",        [$serverId]);
            return ['success' => true];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    // -------------------------------------------------------------------------
    // Spieler-Mitgliedschaft
    // -------------------------------------------------------------------------

    public function addMember(int $serverId, int $accountId): void
    {
        if (!$this->hasMember($serverId, $accountId)) {
            $this->db->insert('server_members', [
                'server_id'  => $serverId,
                'account_id' => $accountId,
                'joined_at'  => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * Neue Reihenfolge innerhalb EINES Typs speichern (Admin → Server, Drag & Drop).
     * $ids = alle Server-IDs des Typs in gewünschter Reihenfolge; fremde/fehlende IDs → false.
     */
    public function saveOrder(string $type, array $ids): bool
    {
        $ids = array_values(array_map('intval', $ids));
        $have = array_map('intval', array_column(
            $this->db->fetchAll("SELECT id FROM servers WHERE type = ?", [$type]), 'id'));
        if (!$ids || count($ids) !== count(array_unique($ids)) || array_diff($ids, $have) || array_diff($have, $ids)) {
            return false;
        }
        $this->db->beginTransaction();
        try {
            foreach ($ids as $i => $id) {
                $this->db->execute("UPDATE servers SET sort_order = ? WHERE id = ?", [($i + 1) * 10, $id]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
        return true;
    }
}
