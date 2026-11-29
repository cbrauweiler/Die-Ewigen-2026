<?php

namespace DieEwigen\Core;

use RuntimeException;
use ZipArchive;

/**
 * Updater – prüft Releases eines Git-Repos und spielt sie ein.
 *
 * Quellen: GitHub (github.com) und Gitea/Forgejo (alle anderen Hosts, API /api/v1).
 * Die Repo-URL ist im Admin-Panel änderbar (Setting `update_repo_url`), Default
 * kommt aus config/portal.php → update.repo_url. Forks tragen ihr eigenes Repo ein.
 *
 * Ablauf eines Updates (SystemController):
 *   1. preflight()           – Voraussetzungen (Schreibrechte, ZipArchive, kein Git-Checkout)
 *   2. Migrator::baselineAll – Migrationsstand festhalten, BEVOR neue Dateien kommen
 *   3. download()            – Release-ZIP nach storage/updates/
 *   4. apply()               – Wartungsmodus an, Backup der überschriebenen Dateien,
 *                              Dateien schreiben (bei Fehler: Rollback aus Backup)
 *   5. (neuer Request)       – Migrator::runAll() mit dem neuen Code, Wartungsmodus aus
 *
 * Geschützte Pfade (werden nie überschrieben): siehe PROTECTED_*.
 */
class Updater
{
    /** Pfade, die ein Update nie anfasst (Präfixe, relativ zu ROOT) */
    private const PROTECTED_PREFIXES = [
        '.git/', '.github/', '.claude/', 'storage/', 'temp/', 'logs/', 'cron/logs/', 'install/Backup-',
    ];
    /** Einzelne Dateien, die ein Update nie anfasst */
    private const PROTECTED_FILES = [
        'config/portal.local.php', 'config/install.lock', 'cron/cron.lock',
    ];

    private const CACHE_TTL   = 3600;   // Sekunden
    private const KEEP_BACKUPS = 5;

    // -------------------------------------------------------------------------
    // Version & Einstellungen
    // -------------------------------------------------------------------------

    public static function currentVersion(): string
    {
        static $v = null;
        if ($v === null) {
            $raw = @file_get_contents(ROOT . '/VERSION');
            $v   = $raw !== false && trim($raw) !== '' ? trim($raw) : '0.0.0';
        }
        return $v;
    }

    public static function normalizeVersion(string $tag): string
    {
        return ltrim(trim($tag), 'vV');
    }

    public static function isNewer(string $tag, ?string $than = null): bool
    {
        return version_compare(self::normalizeVersion($tag), self::normalizeVersion($than ?? self::currentVersion()), '>');
    }

    public static function defaultRepoUrl(): string
    {
        $cfg = require ROOT . '/config/portal.php';
        return (string) ($cfg['update']['repo_url'] ?? '');
    }

    public static function repoUrl(): string
    {
        return Settings::get('update_repo_url') ?: self::defaultRepoUrl();
    }

    public static function provider(): string
    {
        $p = Settings::get('update_provider', 'auto');
        return in_array($p, ['auto', 'github', 'gitea'], true) ? $p : 'auto';
    }

    /** Token aus Config/Env hat Vorrang vor dem im Admin-Panel gespeicherten */
    public static function token(): string
    {
        $cfg = require ROOT . '/config/portal.php';
        $t   = (string) ($cfg['update']['token'] ?? '');
        return $t !== '' ? $t : (string) Settings::get('update_token', '');
    }

    public static function tokenFromConfig(): bool
    {
        $cfg = require ROOT . '/config/portal.php';
        return (string) ($cfg['update']['token'] ?? '') !== '';
    }

    // -------------------------------------------------------------------------
    // Repo-URL auswerten
    // -------------------------------------------------------------------------

    /**
     * @return array{type:string, api:string, owner:string, repo:string, web:string, host:string}
     */
    public static function parseRepoUrl(string $url, string $provider = 'auto'): array
    {
        $url = trim($url);
        if ($url === '') {
            throw new RuntimeException('Keine Repository-URL hinterlegt.');
        }
        // SSH-Form git@host:owner/repo.git → https://host/owner/repo
        if (preg_match('#^[\w.-]+@([\w.-]+):(.+)$#', $url, $m)) {
            $url = 'https://' . $m[1] . '/' . $m[2];
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            throw new RuntimeException('Ungültige Repository-URL (erwartet z.B. https://github.com/owner/repo).');
        }
        $scheme   = strtolower($parts['scheme']);
        $host     = strtolower($parts['host']);
        $hostPort = $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $path     = preg_replace('#\.git$#', '', trim($parts['path'] ?? '', '/'));
        $segments = array_values(array_filter(explode('/', $path), 'strlen'));
        if (count($segments) < 2) {
            throw new RuntimeException('Repository-URL muss Besitzer und Repository enthalten (…/owner/repo).');
        }
        [$owner, $repo] = array_slice($segments, -2);
        $subPath = implode('/', array_slice($segments, 0, -2));
        $base    = "{$scheme}://{$hostPort}" . ($subPath !== '' ? '/' . $subPath : '');

        $type = $provider;
        if ($type === 'auto') {
            $type = in_array($host, ['github.com', 'www.github.com'], true) ? 'github' : 'gitea';
        }

        $api = $type === 'github'
            ? ($host === 'github.com' || $host === 'www.github.com'
                ? "https://api.github.com/repos/{$owner}/{$repo}"
                : "{$base}/api/v3/repos/{$owner}/{$repo}")          // GitHub Enterprise
            : "{$base}/api/v1/repos/{$owner}/{$repo}";

        return [
            'type'  => $type,
            'api'   => $api,
            'owner' => $owner,
            'repo'  => $repo,
            'web'   => "{$base}/{$owner}/{$repo}",
            'host'  => $host,
        ];
    }

    // -------------------------------------------------------------------------
    // Release prüfen
    // -------------------------------------------------------------------------

    /**
     * Neuestes (nicht-Pre-)Release holen und normalisieren.
     * @return array{tag:string, version:string, name:string, notes:string, published_at:?string,
     *               html_url:string, download_url:string, download_accept:string, asset:?string}
     */
    public static function fetchLatest(?string $repoUrl = null, ?string $provider = null, ?string $token = null): array
    {
        $repo  = self::parseRepoUrl($repoUrl ?? self::repoUrl(), $provider ?? self::provider());
        $token ??= self::token();

        [$status, $body] = self::http($repo['api'] . '/releases/latest', 'application/json', $repo['type'], $token);

        if ($status === 404) {
            throw new RuntimeException(
                'Kein veröffentlichtes Release gefunden (HTTP 404). Entweder hat das Repository noch kein Release, '
                . 'oder es ist privat und es fehlt ein Zugriffstoken.'
            );
        }
        if ($status === 401 || $status === 403) {
            throw new RuntimeException("Zugriff verweigert (HTTP {$status}) – Token ungültig, ohne Leserechte oder API-Ratelimit erreicht.");
        }
        if ($status !== 200) {
            throw new RuntimeException("Unerwartete Antwort der Release-API (HTTP {$status}).");
        }
        $rel = json_decode($body, true);
        if (!is_array($rel) || empty($rel['tag_name'])) {
            throw new RuntimeException('Antwort der Release-API ist ungültig.');
        }

        $tag = (string) $rel['tag_name'];

        // Bevorzugt: ZIP-Asset am Release (z.B. vom Release-Workflow gebaut)
        // (die-ewigen-*.zip bevorzugt, sonst das erste ZIP)
        $asset = null;
        foreach ($rel['assets'] ?? [] as $a) {
            $n = strtolower((string) ($a['name'] ?? ''));
            if (!str_ends_with($n, '.zip')) continue;
            if (str_starts_with($n, 'die-ewigen')) { $asset = $a; break; }
            $asset ??= $a;
        }

        if ($asset) {
            if ($repo['type'] === 'github' && $token !== '' && !empty($asset['url'])) {
                $dl = (string) $asset['url'];               // API-URL, funktioniert auch bei privaten Repos
                $accept = 'application/octet-stream';
            } else {
                $dl = (string) $asset['browser_download_url'];
                $accept = 'application/octet-stream';
            }
        } else {
            $dl = $repo['type'] === 'github'
                ? $repo['api'] . '/zipball/' . rawurlencode($tag)
                : $repo['api'] . '/archive/' . rawurlencode($tag) . '.zip';
            $accept = '*/*';
        }

        return [
            'tag'             => $tag,
            'version'         => self::normalizeVersion($tag),
            'name'            => (string) ($rel['name'] ?: $tag),
            'notes'           => (string) ($rel['body'] ?? ''),
            'published_at'    => $rel['published_at'] ?? null,
            'html_url'        => (string) ($rel['html_url'] ?? $repo['web']),
            'download_url'    => $dl,
            'download_accept' => $accept,
            'asset'           => $asset['name'] ?? null,
        ];
    }

    /**
     * Gecachte Prüfung (Setting `update_cache`).
     * @return array{checked_at:int, repo:string, current:string, release:?array, error:?string}
     */
    public static function check(bool $force = false): array
    {
        $cache = Settings::getJson('update_cache');
        $valid = $cache
            && ($cache['repo'] ?? '') === self::repoUrl()
            && ($cache['current'] ?? '') === self::currentVersion()
            && time() - (int) ($cache['checked_at'] ?? 0) < self::CACHE_TTL;

        if ($valid && !$force) {
            return $cache;
        }

        $result = [
            'checked_at' => time(),
            'repo'       => self::repoUrl(),
            'current'    => self::currentVersion(),
            'release'    => null,
            'error'      => null,
        ];
        try {
            $result['release'] = self::fetchLatest();
        } catch (\Throwable $e) {
            $result['error'] = $e->getMessage();
        }
        try {
            Settings::setJson('update_cache', $result);
        } catch (\Throwable) {}
        return $result;
    }

    /** Nur aus dem Cache – ohne Netzwerkzugriff (für Badges im Admin-Dashboard) */
    public static function cachedAvailableVersion(): ?string
    {
        $cache = Settings::getJson('update_cache');
        if (!$cache || empty($cache['release']['tag'])) return null;
        if (($cache['current'] ?? '') !== self::currentVersion()) return null;
        return self::isNewer($cache['release']['tag']) ? $cache['release']['version'] : null;
    }

    // -------------------------------------------------------------------------
    // Voraussetzungen
    // -------------------------------------------------------------------------

    /** @return string[] blockierende Probleme (leer = Update möglich) */
    public static function preflight(): array
    {
        $problems = [];
        if (is_dir(ROOT . '/.git')) {
            $problems[] = 'Diese Installation ist ein Git-Checkout (.git vorhanden). Bitte per „git pull“ aktualisieren – '
                        . 'der Web-Updater würde den Arbeitsstand überschreiben.';
        }
        if (!class_exists(ZipArchive::class)) {
            $problems[] = 'PHP-Erweiterung „zip“ (ZipArchive) fehlt.';
        }
        if (!function_exists('curl_init') && !ini_get('allow_url_fopen')) {
            $problems[] = 'Weder PHP-Erweiterung „curl“ noch allow_url_fopen verfügbar – kein Download möglich.';
        }
        foreach (['', 'src', 'src/Core', 'config', 'install', 'assets', 'cron'] as $dir) {
            $p = ROOT . ($dir === '' ? '' : '/' . $dir);
            if (is_dir($p) && !is_writable($p)) {
                $problems[] = "Verzeichnis nicht beschreibbar: /{$dir}";
            }
        }
        try {
            self::storageDir('updates');
        } catch (\Throwable $e) {
            $problems[] = $e->getMessage();
        }
        return $problems;
    }

    // -------------------------------------------------------------------------
    // Wartungsmodus
    // -------------------------------------------------------------------------

    public static function maintenanceFile(): string
    {
        return ROOT . '/storage/maintenance.flag';
    }

    public static function inMaintenance(): bool
    {
        return is_file(self::maintenanceFile());
    }

    public static function setMaintenance(bool $on, string $reason = 'Update'): void
    {
        if ($on) {
            self::storageDir();
            file_put_contents(self::maintenanceFile(), $reason . ' seit ' . date('Y-m-d H:i:s'));
        } elseif (is_file(self::maintenanceFile())) {
            @unlink(self::maintenanceFile());
        }
    }

    // -------------------------------------------------------------------------
    // Download & Einspielen
    // -------------------------------------------------------------------------

    /** Release-ZIP herunterladen, gibt lokalen Pfad zurück */
    public static function download(array $release): string
    {
        $repo   = self::parseRepoUrl(self::repoUrl(), self::provider());
        $safe   = preg_replace('/[^A-Za-z0-9._-]/', '_', $release['tag']);
        $target = self::storageDir('updates') . "/release-{$safe}.zip";

        [$status] = self::http($release['download_url'], $release['download_accept'], $repo['type'], self::token(), $target);
        if ($status !== 200) {
            @unlink($target);
            throw new RuntimeException("Download fehlgeschlagen (HTTP {$status}).");
        }
        $zip = new ZipArchive();
        if ($zip->open($target) !== true) {
            @unlink($target);
            throw new RuntimeException('Heruntergeladene Datei ist kein gültiges ZIP-Archiv.');
        }
        $zip->close();
        return $target;
    }

    /**
     * Inhalt eines Release-ZIPs prüfen.
     * @return array{prefix:string, files:array<int,array{index:int, path:string}>, version:string}
     */
    public static function inspect(string $zipPath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('ZIP-Archiv kann nicht geöffnet werden.');
        }

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[$i] = str_replace('\\', '/', (string) $zip->getNameIndex($i));
        }

        // Gemeinsamen Wurzelordner erkennen (GitHub: owner-repo-sha/, Gitea: repo/)
        $prefix = '';
        $first  = null;
        foreach ($names as $n) {
            $seg = explode('/', $n, 2)[0];
            if ($first === null) $first = $seg;
            if ($seg !== $first || !str_contains($n, '/')) { $first = null; break; }
        }
        if ($first !== null && $first !== '') {
            $prefix = $first . '/';
        }

        $files = [];
        foreach ($names as $i => $n) {
            if (str_ends_with($n, '/')) continue;                       // Verzeichnis
            $rel = $prefix !== '' ? substr($n, strlen($prefix)) : $n;
            if ($rel === '' || $rel === false) continue;
            // Zip-Slip & Co. abwehren
            if (str_starts_with($rel, '/') || str_contains($rel, ':') || preg_match('#(^|/)\.\.(/|$)#', $rel)) {
                $zip->close();
                throw new RuntimeException("Unzulässiger Pfad im Archiv: {$rel}");
            }
            $files[] = ['index' => $i, 'path' => $rel];
        }

        $paths = array_column($files, 'path');
        foreach (['index.php', 'VERSION', 'src/Core/Updater.php'] as $required) {
            if (!in_array($required, $paths, true)) {
                $zip->close();
                throw new RuntimeException("Archiv sieht nicht nach Die Ewigen aus ({$required} fehlt).");
            }
        }
        $versionIdx = $files[array_search('VERSION', $paths, true)]['index'];
        $version    = trim((string) $zip->getFromIndex($versionIdx));
        $zip->close();

        return ['prefix' => $prefix, 'files' => $files, 'version' => $version];
    }

    public static function isProtected(string $rel): bool
    {
        if (in_array($rel, self::PROTECTED_FILES, true)) return true;
        foreach (self::PROTECTED_PREFIXES as $p) {
            if (str_starts_with($rel, $p)) return true;
        }
        return false;
    }

    /**
     * Release-ZIP einspielen. Schaltet den Wartungsmodus an (bleibt an, bis
     * finalize die Migrationen gelaufen hat). Bei Fehler Rollback + Wartung aus.
     *
     * @return array{written:int, skipped:int, backup:string, version:string}
     */
    public static function apply(string $zipPath, string $expectedVersion): array
    {
        @set_time_limit(0);
        $info = self::inspect($zipPath);
        if (self::normalizeVersion($info['version']) !== self::normalizeVersion($expectedVersion)) {
            throw new RuntimeException(
                "VERSION im Paket ({$info['version']}) passt nicht zum Release-Tag ({$expectedVersion}). "
                . 'Bitte VERSION-Datei vor dem Taggen anpassen.'
            );
        }

        $toWrite = array_values(array_filter($info['files'], fn($f) => !self::isProtected($f['path'])));
        $skipped = count($info['files']) - count($toWrite);

        self::setMaintenance(true, 'Update auf ' . $info['version']);

        // Backup aller Dateien, die überschrieben werden
        $backupPath = self::storageDir('backups') . '/backup-' . self::currentVersion() . '-' . date('Ymd-His') . '.zip';
        $backup = new ZipArchive();
        if ($backup->open($backupPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            self::setMaintenance(false);
            throw new RuntimeException('Backup-Archiv kann nicht angelegt werden.');
        }
        $newFiles = [];
        foreach ($toWrite as $f) {
            $local = ROOT . '/' . $f['path'];
            if (is_file($local)) {
                $backup->addFile($local, $f['path']);
            } else {
                $newFiles[] = $f['path'];
            }
        }
        $backup->addFromString('.backup-manifest.json', json_encode([
            'version'   => self::currentVersion(),
            'created'   => date('c'),
            'new_files' => $newFiles,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        if (!$backup->close()) {
            self::setMaintenance(false);
            throw new RuntimeException('Backup-Archiv konnte nicht geschrieben werden.');
        }

        // Dateien schreiben
        $zip = new ZipArchive();
        $zip->open($zipPath);
        $written = 0;
        try {
            foreach ($toWrite as $f) {
                $data = $zip->getFromIndex($f['index']);
                if ($data === false) {
                    throw new RuntimeException("Datei im Archiv nicht lesbar: {$f['path']}");
                }
                self::writeFile(ROOT . '/' . $f['path'], $data);
                $written++;
            }
        } catch (\Throwable $e) {
            $zip->close();
            $restoreMsg = '';
            try {
                self::restore($backupPath);
                $restoreMsg = ' Der vorherige Stand wurde aus dem Backup wiederhergestellt.';
            } catch (\Throwable $re) {
                $restoreMsg = ' ACHTUNG: Wiederherstellung fehlgeschlagen (' . $re->getMessage() . '). Backup: ' . $backupPath;
            }
            self::setMaintenance(false);
            throw new RuntimeException('Update abgebrochen: ' . $e->getMessage() . $restoreMsg, 0, $e);
        }
        $zip->close();

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        @unlink($zipPath);
        self::pruneBackups();

        return ['written' => $written, 'skipped' => $skipped, 'backup' => basename($backupPath), 'version' => $info['version']];
    }

    /** Backup-ZIP zurückspielen (überschreibt Dateien, entfernt neu hinzugekommene) */
    public static function restore(string $backupPath): void
    {
        $zip = new ZipArchive();
        if ($zip->open($backupPath) !== true) {
            throw new RuntimeException('Backup nicht lesbar.');
        }
        $manifest = json_decode((string) $zip->getFromName('.backup-manifest.json'), true) ?: [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if ($name === '.backup-manifest.json' || str_ends_with($name, '/') || self::isProtected($name)
                || preg_match('#(^|/)\.\.(/|$)#', $name)) {
                continue;
            }
            self::writeFile(ROOT . '/' . $name, (string) $zip->getFromIndex($i));
        }
        $zip->close();
        foreach ($manifest['new_files'] ?? [] as $rel) {
            if (!self::isProtected($rel) && !preg_match('#(^|/)\.\.(/|$)#', $rel) && is_file(ROOT . '/' . $rel)) {
                @unlink(ROOT . '/' . $rel);
            }
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    /** @return array<int, array{name:string, size:int, mtime:int}> neueste zuerst */
    public static function backups(): array
    {
        $dir = ROOT . '/storage/backups';
        $out = [];
        foreach (glob($dir . '/backup-*.zip') ?: [] as $p) {
            $out[] = ['name' => basename($p), 'size' => (int) filesize($p), 'mtime' => (int) filemtime($p)];
        }
        usort($out, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
        return $out;
    }

    public static function backupPath(string $name): ?string
    {
        if (!preg_match('/^backup-[A-Za-z0-9._-]+\.zip$/', $name)) return null;
        $p = ROOT . '/storage/backups/' . $name;
        return is_file($p) ? $p : null;
    }

    // -------------------------------------------------------------------------
    // Hilfsfunktionen
    // -------------------------------------------------------------------------

    private static function pruneBackups(): void
    {
        foreach (array_slice(self::backups(), self::KEEP_BACKUPS) as $b) {
            @unlink(ROOT . '/storage/backups/' . $b['name']);
        }
    }

    private static function writeFile(string $path, string $data): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Verzeichnis kann nicht angelegt werden: {$dir}");
        }
        $tmp = $path . '.upd-' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $data) === false) {
            throw new RuntimeException('Datei nicht beschreibbar: ' . substr($path, strlen(ROOT) + 1));
        }
        if (!@rename($tmp, $path)) {
            // Fallback (z.B. Dateisysteme ohne atomares Überschreiben)
            @unlink($tmp);
            if (@file_put_contents($path, $data) === false) {
                throw new RuntimeException('Datei nicht beschreibbar: ' . substr($path, strlen(ROOT) + 1));
            }
        }
    }

    /** storage/<sub> sicherstellen (inkl. Zugriffssperre) */
    public static function storageDir(string $sub = ''): string
    {
        $base = ROOT . '/storage';
        $dir  = $sub !== '' ? $base . '/' . $sub : $base;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Verzeichnis storage/ kann nicht angelegt werden – Schreibrechte prüfen.');
        }
        if (!is_file($base . '/.htaccess')) {
            @file_put_contents($base . '/.htaccess', "Require all denied\n");
        }
        if (!is_writable($dir)) {
            throw new RuntimeException("Verzeichnis nicht beschreibbar: storage/{$sub}");
        }
        return $dir;
    }

    /**
     * HTTP-GET. Mit $sinkFile wird der Body in die Datei geschrieben.
     * @return array{0:int, 1:string} [Status, Body]
     */
    private static function http(string $url, string $accept, string $type, string $token, ?string $sinkFile = null): array
    {
        $headers = [
            'Accept: ' . $accept,
            'User-Agent: DieEwigen-Updater/' . self::currentVersion(),
        ];
        if ($type === 'github') {
            $headers[] = 'X-GitHub-Api-Version: 2022-11-28';
        }
        if ($token !== '') {
            $headers[] = 'Authorization: ' . ($type === 'github' ? 'Bearer ' : 'token ') . $token;
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $fh = null;
            $opts = [
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_FOLLOWLOCATION => true,      // Authorization wird bei Host-Wechsel nicht weitergereicht
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => $sinkFile ? 300 : 20,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ];
            if ($sinkFile) {
                $fh = fopen($sinkFile, 'wb');
                if (!$fh) throw new RuntimeException('Download-Ziel nicht beschreibbar.');
                $opts[CURLOPT_FILE] = $fh;
            } else {
                $opts[CURLOPT_RETURNTRANSFER] = true;
            }
            curl_setopt_array($ch, $opts);
            $body   = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err    = curl_error($ch);
            if ($fh) fclose($fh);
            if ($body === false) {
                throw new RuntimeException('Verbindung fehlgeschlagen: ' . $err);
            }
            return [$status, $sinkFile ? '' : (string) $body];
        }

        // Fallback ohne curl
        $ctx = stream_context_create(['http' => [
            'method'          => 'GET',
            'header'          => implode("\r\n", $headers),
            'ignore_errors'   => true,
            'follow_location' => 1,
            'max_redirects'   => 5,
            'timeout'         => $sinkFile ? 300 : 20,
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            throw new RuntimeException('Verbindung fehlgeschlagen: ' . (error_get_last()['message'] ?? 'unbekannt'));
        }
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $status = (int) $m[1];   // letzter = nach Redirects
        }
        if ($sinkFile) {
            file_put_contents($sinkFile, $body);
            return [$status, ''];
        }
        return [$status, $body];
    }
}
