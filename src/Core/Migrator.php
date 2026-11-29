<?php

namespace DieEwigen\Core;

use PDO;
use RuntimeException;

/**
 * Migrator – spielt SQL-Migrationen aus install/migrations/ ein.
 *
 * Konvention:
 *   - Dateiname: YYYY-MM-DD_beschreibung.sql (wird alphabetisch sortiert ausgeführt)
 *   - Pflicht-Kopfzeile:  -- @target: portal   (Portal-DB)
 *                    oder -- @target: server   (jede Server-DB)
 *
 * Jede Datenbank führt ihre eigene Tabelle `schema_migrations`.
 *
 * Baseline: Wird die Tabelle in einer DB neu angelegt (Bestandsinstallation
 * aus der Zeit vor dem Migrator, frische Installation, neuer Server), gelten
 * alle zu diesem Zeitpunkt vorhandenen Migrationen als eingespielt – das
 * Schema (portal_schema.sql / server_schema.sql) ist ja bereits aktuell.
 * Deshalb ruft der Updater baselineAll() auf, BEVOR neue Dateien entpackt werden.
 */
class Migrator
{
    public const TARGET_PORTAL = 'portal';
    public const TARGET_SERVER = 'server';

    public static function dir(): string
    {
        return ROOT . '/install/migrations';
    }

    /**
     * Alle Migrationsdateien.
     * @return array<string, ?string> Dateiname => Ziel ('portal'|'server'|null bei fehlendem Marker)
     */
    public static function files(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/*.sql') ?: [] as $path) {
            $head = (string) file_get_contents($path, false, null, 0, 4096);
            $target = null;
            if (preg_match('/^--\s*@target:\s*(portal|server)\b/mi', $head, $m)) {
                $target = strtolower($m[1]);
            }
            $out[basename($path)] = $target;
        }
        ksort($out, SORT_STRING);
        return $out;
    }

    /** @return string[] Migrationen eines Ziels */
    public static function filesFor(string $target): array
    {
        return array_keys(array_filter(self::files(), fn($t) => $t === $target));
    }

    /** @return string[] Dateien ohne gültigen @target-Marker */
    public static function invalidFiles(): array
    {
        return array_keys(array_filter(self::files(), fn($t) => $t === null));
    }

    // -------------------------------------------------------------------------
    // Pro Datenbank (PDO zeigt auf die gewünschte DB)
    // -------------------------------------------------------------------------

    private static function tableExists(PDO $pdo): bool
    {
        return (bool) $pdo->query(
            "SELECT 1 FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations'"
        )->fetchColumn();
    }

    private static function createTable(PDO $pdo): void
    {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `schema_migrations` (
                `migration`  VARCHAR(191) NOT NULL,
                `applied_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `baseline`   TINYINT(1)   NOT NULL DEFAULT 0,
                PRIMARY KEY (`migration`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    /**
     * Tabelle sicherstellen; bei Neuanlage Baseline setzen.
     * @return bool true wenn Tabelle neu angelegt (= Baseline gesetzt) wurde
     */
    public static function ensureTable(PDO $pdo, string $target): bool
    {
        if (self::tableExists($pdo)) {
            return false;
        }
        self::createTable($pdo);
        self::markAllApplied($pdo, $target);
        return true;
    }

    /** Alle vorhandenen Migrationen eines Ziels als eingespielt markieren. */
    public static function markAllApplied(PDO $pdo, string $target): void
    {
        self::createTable($pdo);
        $stmt = $pdo->prepare("INSERT IGNORE INTO schema_migrations (migration, baseline) VALUES (?, 1)");
        foreach (self::filesFor($target) as $name) {
            $stmt->execute([$name]);
        }
    }

    /** @return string[] */
    public static function applied(PDO $pdo): array
    {
        if (!self::tableExists($pdo)) return [];
        return $pdo->query("SELECT migration FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return string[] ausstehende Migrationen (setzt ensureTable() voraus) */
    public static function pending(PDO $pdo, string $target): array
    {
        $applied = array_flip(self::applied($pdo));
        return array_values(array_filter(self::filesFor($target), fn($n) => !isset($applied[$n])));
    }

    /**
     * Ausstehende Migrationen einspielen. Bricht beim ersten Fehler ab.
     * @return string[] eingespielte Migrationen
     */
    public static function apply(PDO $pdo, string $target): array
    {
        self::ensureTable($pdo, $target);
        $done = [];
        foreach (self::pending($pdo, $target) as $name) {
            $sql = file_get_contents(self::dir() . '/' . $name);
            if ($sql === false) {
                throw new RuntimeException("Migration nicht lesbar: {$name}");
            }
            try {
                foreach (Database::splitSql($sql) as $stmt) {
                    $pdo->exec($stmt);
                }
            } catch (\Throwable $e) {
                throw new RuntimeException("Migration {$name} fehlgeschlagen: " . $e->getMessage(), 0, $e);
            }
            $pdo->prepare("INSERT INTO schema_migrations (migration) VALUES (?)")->execute([$name]);
            $done[] = $name;
        }
        return $done;
    }

    // -------------------------------------------------------------------------
    // Alle Datenbanken (Portal + jede existierende Server-DB)
    // -------------------------------------------------------------------------

    /** @return string[] DB-Namen aller Server, deren Datenbank existiert */
    public static function serverDatabases(): array
    {
        // Abgleich in PHP statt JOIN – vermeidet Collation-Konflikte mit information_schema
        $pdo      = Database::portal()->pdo();
        $servers  = $pdo->query("SELECT db_name FROM servers ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        $existing = array_flip($pdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA")->fetchAll(PDO::FETCH_COLUMN));
        return array_values(array_filter($servers, fn($db) => isset($existing[$db])));
    }

    /** Baseline für alle DBs setzen, die noch keine schema_migrations haben. */
    public static function baselineAll(): void
    {
        self::ensureTable(Database::portal()->pdo(), self::TARGET_PORTAL);
        foreach (self::serverDatabases() as $db) {
            self::ensureTable(Database::named($db)->pdo(), self::TARGET_SERVER);
        }
    }

    /**
     * Ausstehende Migrationen pro DB.
     * @return array<string, string[]> 'portal' bzw. Server-DB-Name => Migrationen
     */
    public static function pendingAll(): array
    {
        self::baselineAll();
        $out = ['portal' => self::pending(Database::portal()->pdo(), self::TARGET_PORTAL)];
        foreach (self::serverDatabases() as $db) {
            $out[$db] = self::pending(Database::named($db)->pdo(), self::TARGET_SERVER);
        }
        return array_filter($out);
    }

    /**
     * Alle ausstehenden Migrationen einspielen (Portal zuerst).
     * @return array{applied: array<string,string[]>, errors: array<string,string>}
     */
    public static function runAll(): array
    {
        $applied = [];
        $errors  = [];

        try {
            $done = self::apply(Database::portal()->pdo(), self::TARGET_PORTAL);
            if ($done) $applied['portal'] = $done;
        } catch (\Throwable $e) {
            // Server-DBs nicht anfassen, wenn die Portal-DB hängt
            return ['applied' => $applied, 'errors' => ['portal' => $e->getMessage()]];
        }

        foreach (self::serverDatabases() as $db) {
            try {
                $done = self::apply(Database::named($db)->pdo(), self::TARGET_SERVER);
                if ($done) $applied[$db] = $done;
            } catch (\Throwable $e) {
                $errors[$db] = $e->getMessage();
            }
        }

        return ['applied' => $applied, 'errors' => $errors];
    }
}
