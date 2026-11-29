<?php
/**
 * DIE EWIGEN – Portal-Konfiguration (versioniert, enthält KEINE Zugangsdaten)
 *
 * Umgebungsspezifische Werte werden in dieser Reihenfolge darübergelegt:
 *   1. config/portal.local.php   – nicht im Repo, wird vom Web-Installer erzeugt
 *                                   (Vorlage: config/portal.local.example.php)
 *   2. Umgebungsvariablen DE_*   – z.B. für Docker, haben Vorrang
 *
 * Unterstützte Umgebungsvariablen:
 *   DE_DB_HOST, DE_DB_PORT, DE_DB_NAME, DE_DB_USER, DE_DB_PASS,
 *   DE_APP_URL, DE_APP_BASE_PATH, DE_APP_DEBUG, DE_SESSION_SECURE,
 *   DE_UPDATE_REPO_URL, DE_UPDATE_TOKEN
 *
 * Das Ergebnis wird pro Request gecacht – die Datei wird an vielen Stellen
 * per `require` geladen (url(), Database, Auth, Crons).
 */

if (isset($GLOBALS['__DE_PORTAL_CFG'])) {
    return $GLOBALS['__DE_PORTAL_CFG'];
}

// In einer Closure, damit keine Hilfsvariablen in den Scope des Aufrufers leaken
return $GLOBALS['__DE_PORTAL_CFG'] = (static function (): array {

    $cfg = [

        // ---------------------------------------------------------------------
        // Datenbank – Portal DB (Server-DBs nutzen dieselben Zugangsdaten)
        // ---------------------------------------------------------------------
        'db' => [
            'host'    => 'localhost',
            'port'    => 3306,
            'name'    => 'die-ewigen',
            'user'    => '',
            'pass'    => '',
            'charset' => 'utf8mb4',
        ],

        // ---------------------------------------------------------------------
        // Session
        // ---------------------------------------------------------------------
        'session' => [
            'name'     => 'DE_PORTAL',
            'lifetime' => 60 * 60 * 24 * 7,   // 7 Tage in Sekunden
            'secure'   => false,              // true wenn HTTPS
            'httponly' => true,
            'samesite' => 'Lax',
        ],

        // ---------------------------------------------------------------------
        // Allgemein
        // ---------------------------------------------------------------------
        'app' => [
            'name'      => 'Die Ewigen',
            'url'       => '',                 // Keine trailing slash
            'debug'     => false,              // nur lokal true
            'timezone'  => 'Europe/Berlin',
            // Unterordner-Betrieb: z.B. '/Projekte/Die-Ewigen', im DocRoot: ''
            'base_path' => '',
        ],

        // ---------------------------------------------------------------------
        // Passwort-Anforderungen
        // ---------------------------------------------------------------------
        'password' => [
            'min_length' => 8,
            'algorithm'  => PASSWORD_BCRYPT,
            'cost'       => 12,
        ],

        // ---------------------------------------------------------------------
        // Registrierung
        // ---------------------------------------------------------------------
        'registration' => [
            'open'         => true,   // false = niemand kann sich registrieren
            'email_verify' => false,  // true = E-Mail-Bestätigung erforderlich
        ],

        // ---------------------------------------------------------------------
        // Updates (Admin → System & Updates)
        // repo_url ist nur der Default – im Admin-Panel änderbar (z.B. für Forks).
        // token: optional, nötig für private Repos. Besser in portal.local.php.
        // ---------------------------------------------------------------------
        'update' => [
            'repo_url' => 'https://github.com/cbrauweiler/Die-Ewigen-2026',
            'token'    => '',
        ],
    ];

    // ── 1. Lokale Overrides ──────────────────────────────────────────────────
    $localFile = __DIR__ . '/portal.local.php';
    if (is_file($localFile)) {
        $local = require $localFile;
        if (is_array($local)) {
            $cfg = array_replace_recursive($cfg, $local);
        }
    }

    // ── 2. Umgebungsvariablen ────────────────────────────────────────────────
    $toBool = static fn(string $v): bool => in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
    $envMap = [
        'DE_DB_HOST'         => ['db', 'host', 'string'],
        'DE_DB_PORT'         => ['db', 'port', 'int'],
        'DE_DB_NAME'         => ['db', 'name', 'string'],
        'DE_DB_USER'         => ['db', 'user', 'string'],
        'DE_DB_PASS'         => ['db', 'pass', 'string'],
        'DE_APP_URL'         => ['app', 'url', 'string'],
        'DE_APP_BASE_PATH'   => ['app', 'base_path', 'string'],
        'DE_APP_DEBUG'       => ['app', 'debug', 'bool'],
        'DE_SESSION_SECURE'  => ['session', 'secure', 'bool'],
        'DE_UPDATE_REPO_URL' => ['update', 'repo_url', 'string'],
        'DE_UPDATE_TOKEN'    => ['update', 'token', 'string'],
    ];
    foreach ($envMap as $var => [$section, $key, $type]) {
        $val = getenv($var);
        if ($val === false || $val === '') {
            continue;
        }
        $cfg[$section][$key] = match ($type) {
            'int'   => (int) $val,
            'bool'  => $toBool($val),
            default => $val,
        };
    }

    return $cfg;
})();
