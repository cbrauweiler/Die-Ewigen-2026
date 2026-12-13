<?php

namespace DieEwigen\Core;

/**
 * Datenbank-Backups (Portal-DB + alle Server-DBs) ohne mysqldump.
 *
 * Ein Lauf legt `storage/db-backups/<JJJJMMTT-HHMM>/<db>.sql.gz` an: CREATE TABLE + INSERTs in
 * 500er-Blöcken, Zeilen ungepuffert gelesen (wenig Speicher). Danach wird jede Datei geprüft
 * (gzip lesbar, Abschlusszeile vorhanden), optional in ein Kopierziel (z. B. eingebundenes NAS)
 * kopiert und alte Läufe nach `backup_keep` (Anzahl) gelöscht.
 *
 * Einstellungen (portal_settings): backup_enabled (1), backup_time (04:05), backup_keep (14),
 * backup_copy_dir (leer = keine Kopie). Läuft aus cron.php als eigener Prozess (cron/backup.php),
 * damit WT/KT nicht warten. Ergebnis im Tick-Protokoll (Typ „backup“, server_id 0) → Alerts.
 *
 * Wiederherstellen (bewusst nur per Kommandozeile):
 *   gunzip -c storage/db-backups/<lauf>/<db>.sql.gz | mysql -h HOST -u USER -p <db>
 */
final class DbBackup
{
    public const DIR = 'db-backups';
    private const END_MARK = '-- Backup vollständig';

    public static function settings(): array
    {
        return [
            'enabled'  => Settings::get('backup_enabled', '1') === '1',
            'time'     => preg_match('/^\d{2}:\d{2}$/', (string)Settings::get('backup_time', '04:05')) ? Settings::get('backup_time', '04:05') : '04:05',
            'keep'     => max(1, min(90, (int)Settings::get('backup_keep', '14'))),
            'copy_dir' => trim((string)Settings::get('backup_copy_dir', '')),
        ];
    }

    public static function baseDir(): string
    {
        return Updater::storageDir(self::DIR);
    }

    /** Alle Datenbanken: [Anzeigename => db_name] (Portal zuerst). */
    public static function databases(): array
    {
        $cfg = \DieEwigen\Core\Database::portal();
        $out = ['portal' => (string)$cfg->fetchValue('SELECT DATABASE()')];
        foreach ($cfg->fetchAll("SELECT slug, db_name FROM servers ORDER BY id") as $s) {
            $out[$s['slug']] = (string)$s['db_name'];
        }
        return $out;
    }

    /**
     * Ein kompletter Lauf. Gibt ['ok' => bool, 'dir' => Lauf, 'files' => [[db, bytes, tables, rows, ms]], 'errors' => […], 'log' => Text].
     */
    public static function run(): array
    {
        $t0    = microtime(true);
        $stamp = date('Ymd-His');
        $dir   = self::baseDir() . '/' . $stamp;
        $res   = ['ok' => true, 'dir' => $stamp, 'files' => [], 'errors' => [], 'log' => ''];
        $say   = function (string $l) use (&$res) { $res['log'] .= $l . "\n"; echo $l, "\n"; };

        if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
            $res['ok'] = false; $res['errors'][] = "Verzeichnis nicht anlegbar: {$dir}";
            $say('FEHLER: ' . end($res['errors']));
            return $res;
        }
        @file_put_contents(self::baseDir() . '/.htaccess', "Require all denied\n");

        foreach (self::databases() as $label => $dbName) {
            $file = $dir . '/' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $dbName) . '.sql.gz';
            try {
                $db = $label === 'portal' ? Database::portal() : Database::named($dbName);
                $st = self::dump($db, $dbName, $file);
                self::verify($file);
                $res['files'][] = ['db' => $dbName] + $st;
                $say(sprintf('[BACKUP] %s: %d Tabellen, %d Zeilen, %s in %d ms', $dbName, $st['tables'], $st['rows'], self::size($st['bytes']), $st['ms']));
            } catch (\Throwable $e) {
                $res['ok'] = false;
                $res['errors'][] = "{$dbName}: " . $e->getMessage();
                $say("FEHLER: {$dbName}: " . $e->getMessage());
                @unlink($file);
            }
        }

        // Kopie ins zweite Ziel (z. B. NAS-Freigabe)
        $copy = self::settings()['copy_dir'];
        if ($copy !== '') {
            try {
                $target = rtrim($copy, '/\\') . '/' . $stamp;
                if (!is_dir($target) && !@mkdir($target, 0775, true) && !is_dir($target)) {
                    throw new \RuntimeException("Kopierziel nicht anlegbar: {$target}");
                }
                foreach (glob($dir . '/*.sql.gz') ?: [] as $f) {
                    if (!@copy($f, $target . '/' . basename($f)) || filesize($f) !== filesize($target . '/' . basename($f))) {
                        throw new \RuntimeException('Kopie fehlgeschlagen: ' . basename($f));
                    }
                }
                self::prune($copy, self::settings()['keep']);
                $say("[BACKUP] Kopie nach {$target}");
            } catch (\Throwable $e) {
                $res['ok'] = false;
                $res['errors'][] = 'Kopie: ' . $e->getMessage();
                $say('FEHLER: Kopie: ' . $e->getMessage());
            }
        }

        self::prune(self::baseDir(), self::settings()['keep']);
        $say(sprintf('[BACKUP] Fertig in %d ms', (int)round((microtime(true) - $t0) * 1000)));
        return $res;
    }

    /** Eine Datenbank als gzip-SQL schreiben. */
    private static function dump(Database $db, string $dbName, string $file): array
    {
        $t0  = microtime(true);
        $pdo = $db->pdo();
        $gz  = gzopen($file, 'wb6');
        if (!$gz) throw new \RuntimeException('Datei nicht beschreibbar');
        $w = function (string $s) use ($gz) {
            if (gzwrite($gz, $s) === false) throw new \RuntimeException('Schreiben fehlgeschlagen (Speicherplatz?)');
        };
        $w("-- Die Ewigen – Datenbank-Backup\n-- Datenbank: {$dbName}\n-- Erstellt: " . date('Y-m-d H:i:s') . "\n\n"
         . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

        $tables = 0; $rows = 0;
        $list = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(\PDO::FETCH_NUM);
        // PHP ≥ 8.4: Pdo\Mysql::…, ältere Versionen nur die (ab 8.5 veraltete) PDO-Konstante
        $bufAttr  = class_exists('Pdo\\Mysql') ? \Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : \PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
        $buffered = $pdo->getAttribute($bufAttr);
        foreach ($list as [$table]) {
            $q = '`' . str_replace('`', '``', $table) . '`';
            $create = $pdo->query("SHOW CREATE TABLE {$q}")->fetch(\PDO::FETCH_NUM)[1];
            $w("DROP TABLE IF EXISTS {$q};\n{$create};\n\n");
            $tables++;

            $pdo->setAttribute($bufAttr, false);
            try {
                $stmt = $pdo->query("SELECT * FROM {$q}");
                $batch = []; $cols = null;
                while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $cols ??= '(' . implode(', ', array_map(fn($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($r))) . ')';
                    $batch[] = '(' . implode(', ', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')';
                    $rows++;
                    if (count($batch) >= 500) { $w("INSERT INTO {$q} {$cols} VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = []; }
                }
                if ($batch) $w("INSERT INTO {$q} {$cols} VALUES\n" . implode(",\n", $batch) . ";\n");
                $stmt->closeCursor();
            } finally {
                $pdo->setAttribute($bufAttr, $buffered);
            }
            $w("\n");
        }
        $w("SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n" . self::END_MARK . " ({$tables} Tabellen, {$rows} Zeilen)\n");
        gzclose($gz);
        return ['bytes' => (int)filesize($file), 'tables' => $tables, 'rows' => $rows, 'ms' => (int)round((microtime(true) - $t0) * 1000)];
    }

    /** Datei vollständig entpackbar und mit Abschlusszeile? */
    public static function verify(string $file): void
    {
        $gz = @gzopen($file, 'rb');
        if (!$gz) throw new \RuntimeException('Prüfung: Datei nicht lesbar');
        $tail = '';
        while (!gzeof($gz)) {
            $chunk = gzread($gz, 1 << 20);
            if ($chunk === false) { gzclose($gz); throw new \RuntimeException('Prüfung: gzip beschädigt'); }
            $tail = substr($tail . $chunk, -300);
        }
        gzclose($gz);
        if (!str_contains($tail, self::END_MARK)) throw new \RuntimeException('Prüfung: Backup unvollständig');
    }

    /** Ältere Läufe als die neuesten $keep löschen. */
    public static function prune(string $base, int $keep): void
    {
        $runs = glob(rtrim($base, '/\\') . '/[0-9]*-[0-9]*', GLOB_ONLYDIR) ?: [];
        rsort($runs);
        foreach (array_slice($runs, $keep) as $old) {
            foreach (glob($old . '/*') ?: [] as $f) @unlink($f);
            @rmdir($old);
        }
    }

    /** Vorhandene Läufe, neuester zuerst: [['name', 'time', 'files' => [[name, size]], 'size']]. */
    public static function list(): array
    {
        $out = [];
        try { $base = self::baseDir(); } catch (\Throwable) { return []; }
        $runs = glob($base . '/[0-9]*-[0-9]*', GLOB_ONLYDIR) ?: [];
        rsort($runs);
        foreach ($runs as $d) {
            $files = [];
            foreach (glob($d . '/*.sql.gz') ?: [] as $f) $files[] = ['name' => basename($f), 'size' => (int)filesize($f)];
            $ts = \DateTime::createFromFormat('Ymd-His', basename($d));
            $out[] = ['name' => basename($d), 'time' => $ts ? $ts->getTimestamp() : (int)filemtime($d),
                      'files' => $files, 'size' => array_sum(array_column($files, 'size'))];
        }
        return $out;
    }

    /** Sicherer Pfad zu einer Backup-Datei (nur Namen aus list()). */
    public static function path(string $run, string $file): ?string
    {
        if (!preg_match('/^\d{8}-\d{4,6}$/', $run) || !preg_match('/^[A-Za-z0-9_.-]+\.sql\.gz$/', $file)) return null;
        $p = self::baseDir() . '/' . $run . '/' . $file;
        return is_file($p) ? $p : null;
    }

    /** Backup als eigener Prozess starten (blockiert cron.php nicht). */
    public static function spawn(): void
    {
        $script = ROOT . '/cron/backup.php';
        if (DIRECTORY_SEPARATOR === '\\') {
            pclose(popen('start /B "" ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' > NUL 2>&1', 'r'));
        } else {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' > /dev/null 2>&1 &');
        }
    }

    public static function size(int $b): string
    {
        return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : number_format($b / 1024, 0, ',', '.') . ' KB';
    }
}
