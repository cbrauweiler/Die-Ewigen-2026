<?php

namespace DieEwigen\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Database – PDO-Wrapper mit Portal- und Server-DB-Unterstützung
 *
 * Verwendung:
 *   $db = Database::portal();           // Portal-DB
 *   $db = Database::server('altair');   // Server-DB "ewigen_server_altair"
 *
 *   $rows = $db->fetchAll("SELECT * FROM accounts WHERE is_banned = ?", [0]);
 *   $row  = $db->fetchOne("SELECT * FROM accounts WHERE id = ?", [$id]);
 *   $id   = $db->insert("accounts", ['username' => 'test', ...]);
 *   $n    = $db->update("accounts", ['last_login' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
 *   $db->execute("DELETE FROM sessions WHERE expires_at < NOW()");
 */
class Database
{
    private PDO $pdo;

    /** Instanz-Cache */
    private static array $instances = [];

    // -------------------------------------------------------------------------
    // Factory-Methoden
    // -------------------------------------------------------------------------

    public static function portal(): self
    {
        if (!isset(self::$instances['portal'])) {
            $cfg = require ROOT . '/config/portal.php';
            self::$instances['portal'] = new self($cfg['db']);
        }
        return self::$instances['portal'];
    }

    public static function server(string $slug): self
    {
        $key = 'server_' . $slug;
        if (!isset(self::$instances[$key])) {
            // DB-Name aus portal_db holen
            $portalDb = self::portal();
            $server   = $portalDb->fetchOne(
                "SELECT db_name FROM servers WHERE slug = ? AND status != 'closed'",
                [$slug]
            );
            if (!$server) {
                throw new RuntimeException("Server '$slug' nicht gefunden oder geschlossen.");
            }

            $cfg         = require ROOT . '/config/portal.php';
            $serverCfg   = $cfg['db'];
            $serverCfg['name'] = $server['db_name'];

            self::$instances[$key] = new self($serverCfg);
        }
        return self::$instances[$key];
    }

    /** Instanz direkt per DB-Name (intern / für Tick-Scripts) */
    public static function named(string $dbName): self
    {
        if (!isset(self::$instances[$dbName])) {
            $cfg       = require ROOT . '/config/portal.php';
            $dbCfg     = $cfg['db'];
            $dbCfg['name'] = $dbName;
            self::$instances[$dbName] = new self($dbCfg);
        }
        return self::$instances[$dbName];
    }

    // -------------------------------------------------------------------------
    // Konstruktor
    // -------------------------------------------------------------------------

    private function __construct(array $cfg)
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'],
            $cfg['port'] ?? 3306,
            $cfg['name'],
            $cfg['charset'] ?? 'utf8mb4'
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $this->pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $options);
        } catch (PDOException $e) {
            // Im Produktivbetrieb: kein Stack-Trace nach außen
            $cfg_debug = require ROOT . '/config/portal.php';
            if ($cfg_debug['app']['debug'] ?? false) {
                throw $e;
            }
            throw new RuntimeException('Datenbankverbindung fehlgeschlagen.');
        }
    }

    // -------------------------------------------------------------------------
    // SQL-Datei in einzelne Statements splitten
    // -------------------------------------------------------------------------

    /**
     * Spaltet einen SQL-Skripttext in einzelne ausführbare Statements.
     *
     * Berücksichtigt:
     *   - Single-quoted Strings (mit Backslash- und doppel-Apostroph-Escape)
     *   - Double-quoted Strings
     *   - Backtick-Identifier
     *   - Linien-Kommentare (--, #)
     *   - Block-Kommentare (Slash-Stern bis Stern-Slash)
     *
     * Ein einfaches explode(';',$sql) reicht nicht, weil Semikola in Strings
     * oder in Kommentaren das Statement zerschneiden würden.
     *
     * @return string[] Liste getrimmter Statements (leere werden gefiltert).
     */
    public static function splitSql(string $sql): array
    {
        $statements = [];
        $buf        = '';
        $len        = strlen($sql);
        $i          = 0;
        // Modi: 0=normal, 1=single-quote, 2=double-quote, 3=backtick,
        //       4=line-comment (--/#), 5=block-comment
        $mode = 0;

        while ($i < $len) {
            $c    = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';

            switch ($mode) {
                case 0: // normal
                    if ($c === "'") { $mode = 1; $buf .= $c; $i++; break; }
                    if ($c === '"') { $mode = 2; $buf .= $c; $i++; break; }
                    if ($c === '`') { $mode = 3; $buf .= $c; $i++; break; }
                    if ($c === '-' && $next === '-') { $mode = 4; $buf .= '--'; $i += 2; break; }
                    if ($c === '#')                  { $mode = 4; $buf .= '#';  $i++;    break; }
                    if ($c === '/' && $next === '*') { $mode = 5; $buf .= '/*'; $i += 2; break; }
                    if ($c === ';') {
                        $stmt = trim($buf);
                        if ($stmt !== '') $statements[] = $stmt;
                        $buf = '';
                        $i++;
                        break;
                    }
                    $buf .= $c; $i++;
                    break;

                case 1: // single-quote
                    if ($c === '\\' && $next !== '') { $buf .= $c . $next; $i += 2; break; }
                    if ($c === "'" && $next === "'") { $buf .= "''"; $i += 2; break; }
                    if ($c === "'") { $mode = 0; }
                    $buf .= $c; $i++;
                    break;

                case 2: // double-quote
                    if ($c === '\\' && $next !== '') { $buf .= $c . $next; $i += 2; break; }
                    if ($c === '"' && $next === '"') { $buf .= '""'; $i += 2; break; }
                    if ($c === '"') { $mode = 0; }
                    $buf .= $c; $i++;
                    break;

                case 3: // backtick
                    if ($c === '`') { $mode = 0; }
                    $buf .= $c; $i++;
                    break;

                case 4: // line-comment until newline
                    if ($c === "\n") { $mode = 0; }
                    $buf .= $c; $i++;
                    break;

                case 5: // block-comment
                    if ($c === '*' && $next === '/') { $mode = 0; $buf .= '*/'; $i += 2; break; }
                    $buf .= $c; $i++;
                    break;
            }
        }

        $tail = trim($buf);
        if ($tail !== '') $statements[] = $tail;
        return $statements;
    }

    // -------------------------------------------------------------------------
    // Query-Methoden
    // -------------------------------------------------------------------------

    /** Alle Zeilen abrufen */
    public function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Erste Zeile abrufen (oder null) */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /** Einzelnen Wert abrufen */
    public function fetchValue(string $sql, array $params = []): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $val = $stmt->fetchColumn();
        return $val !== false ? $val : null;
    }

    /** Statement ausführen (UPDATE, DELETE, etc.) – gibt Anzahl betroffener Zeilen zurück */
    public function execute(string $sql, array $params = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * INSERT – gibt last insert ID zurück
     * @param array<string,mixed> $data
     */
    public function insert(string $table, array $data): int
    {
        $columns      = implode(', ', array_map(fn($c) => "`$c`", array_keys($data)));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = "INSERT INTO `$table` ($columns) VALUES ($placeholders)";
        $this->execute($sql, array_values($data));
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * UPDATE – gibt Anzahl betroffener Zeilen zurück
     * @param array<string,mixed> $data
     */
    public function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $set = implode(', ', array_map(fn($col) => "`{$col}` = ?", array_keys($data)));
        $sql = "UPDATE `$table` SET $set WHERE $where";
        return $this->execute($sql, [...array_values($data), ...$whereParams]);
    }

    /** Transaktion starten */
    public function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    /** Transaktion bestätigen */
    public function commit(): void
    {
        $this->pdo->commit();
    }

    /** Transaktion zurückrollen */
    public function rollback(): void
    {
        $this->pdo->rollBack();
    }

    /** Rohen PDO-Zugriff (für komplexe Fälle) */
    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /** Cache leeren (z.B. nach Tests) */
    public static function clearCache(): void
    {
        self::$instances = [];
    }
}
