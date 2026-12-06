<?php
/**
 * DIE EWIGEN – Web-Installer
 *
 * Erstinstallation über den Browser:
 *   1. Voraussetzungen prüfen (PHP-Version, Erweiterungen, Schreibrechte)
 *   2. Datenbank-Verbindung + Portal-URL (wird automatisch erkannt)
 *   3. Portal-DB anlegen/befüllen (portal_schema.sql, techtree_seed.sql)
 *   4. Ersten Super-Admin anlegen
 *   5. config/portal.local.php schreiben, Installer per config/install.lock sperren
 *
 * Alternativ „Bestehende Installation übernehmen“: Datenbank existiert schon
 * (z.B. Umzug auf neuen Server) → nur Konfiguration schreiben.
 *
 * Sicherheit: Sobald config/install.lock existiert, verweigert der Installer
 * jede Ausführung. Für eine Neuinstallation die Lock-Datei manuell löschen.
 *
 * Aufruf: https://<host>/<base_path>/install/web_install.php
 */

declare(strict_types=1);
define('ROOT', dirname(__DIR__));

ini_set('display_errors', '1');
error_reporting(E_ALL);

const MIN_PHP   = '8.1.0';
$lockFile       = ROOT . '/config/install.lock';
$localCfgFile   = ROOT . '/config/portal.local.php';

require_once ROOT . '/src/Core/Database.php';
require_once ROOT . '/src/Core/Migrator.php';
require_once ROOT . '/src/Core/Settings.php';

use DieEwigen\Core\Database;
use DieEwigen\Core\Migrator;
use DieEwigen\Core\Settings;

function h(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

// ─── Basis-Pfad & URL automatisch erkennen ──────────────────────────────────
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/install/web_install.php'));
$basePath  = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');
$isHttps   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$detectedUrl = ($isHttps ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $basePath;

// ─── Gesperrt? ──────────────────────────────────────────────────────────────
$locked = is_file($lockFile);

// ─── Hilfsfunktionen ────────────────────────────────────────────────────────

function tryConnect(array $db, ?string $dbName = null): PDO
{
    $dsn = "mysql:host={$db['host']};port={$db['port']};charset=utf8mb4";
    if ($dbName !== null) $dsn .= ";dbname={$dbName}";
    return new PDO($dsn, $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

function hasSuperAdmin(PDO $pdo): bool
{
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM admin_roles WHERE role = 'super_admin'")->fetchColumn() > 0;
    } catch (Throwable) {
        return false;
    }
}

function runSqlFile(PDO $pdo, string $path): int
{
    $sql = file_get_contents($path);
    if ($sql === false) throw new RuntimeException("Datei nicht lesbar: {$path}");
    $stmts = Database::splitSql($sql);
    foreach ($stmts as $stmt) $pdo->exec($stmt);
    return count($stmts);
}

function buildLocalConfig(array $db, array $app, bool $https): string
{
    $cfg = [
        'db'  => [
            'host' => $db['host'],
            'port' => (int) $db['port'],
            'name' => $db['name'],
            'user' => $db['user'],
            'pass' => $db['pass'],
        ],
        'app' => [
            'url'       => $app['url'],
            'base_path' => $app['base_path'],
            'debug'     => $app['debug'],
        ],
        'session' => [
            'secure' => $https,
        ],
    ];
    return "<?php\n"
        . "/**\n"
        . " * DIE EWIGEN – Lokale Konfiguration (NICHT im Repo, siehe .gitignore)\n"
        . " * Erzeugt vom Web-Installer am " . date('d.m.Y H:i') . ".\n"
        . " * Überschreibt die Defaults aus config/portal.php.\n"
        . " */\n\n"
        . 'return ' . var_export($cfg, true) . ";\n";
}

// ─── Voraussetzungen ────────────────────────────────────────────────────────
$checks = [
    ['PHP ≥ ' . MIN_PHP . ' (aktuell ' . PHP_VERSION . ')', version_compare(PHP_VERSION, MIN_PHP, '>='), true],
    ['PDO MySQL (pdo_mysql)',               extension_loaded('pdo_mysql'), true],
    ['mbstring',                            extension_loaded('mbstring'),  false],
    ['config/ beschreibbar',                is_writable(ROOT . '/config'), false],
    ['zip (für Web-Updates)',               class_exists('ZipArchive'),    false],
    ['curl oder allow_url_fopen (Updates)', function_exists('curl_init') || (bool) ini_get('allow_url_fopen'), false],
    ['Hauptverzeichnis beschreibbar (Updates, storage/)', is_writable(ROOT), false],
];
$blocking = array_filter($checks, fn($c) => $c[2] && !$c[1]);

// ─── CSRF (Session nur für den Installer) ───────────────────────────────────
session_name('DE_INSTALLER');
session_start();
$_SESSION['inst_token'] ??= bin2hex(random_bytes(16));

// ─── Formularwerte ──────────────────────────────────────────────────────────
$current = is_file(ROOT . '/config/portal.php') ? require ROOT . '/config/portal.php' : [];

// ─── Selbstsperre für bereits laufende Instanzen ────────────────────────────
// Ist die Instanz schon konfiguriert (portal.local.php oder DE_DB_USER) und
// enthält die konfigurierte DB einen Super-Admin, gilt sie als installiert –
// auch wenn install.lock fehlt (z.B. Deployment per Git statt per Installer).
// Sonst könnte jeder per „übernehmen“ die Konfiguration überschreiben.
if (!$locked && (is_file($localCfgFile) || getenv('DE_DB_USER') !== false) && !empty($current['db']['user'])) {
    try {
        $probe = tryConnect([
            'host' => $current['db']['host'],
            'port' => (int) $current['db']['port'],
            'user' => $current['db']['user'],
            'pass' => $current['db']['pass'],
        ], (string) $current['db']['name']);
        if (hasSuperAdmin($probe)) {
            $locked = true;
            @file_put_contents($lockFile, 'Automatisch gesperrt am ' . date('c') . " (Instanz bereits installiert)\n");
        }
    } catch (Throwable) {
        // DB (noch) nicht erreichbar → Installer bleibt nutzbar
    }
    $probe = null;
}

$input = [
    'db_host'    => (string) ($current['db']['host'] ?? 'localhost'),
    'db_port'    => (string) ($current['db']['port'] ?? 3306),
    'db_name'    => (string) ($current['db']['name'] ?? 'die-ewigen'),
    'db_user'    => (string) ($current['db']['user'] ?? ''),
    'db_pass'    => '',   // nie vorbefüllen (stünde sonst im Seitenquelltext)
    'app_url'    => is_file($localCfgFile) && !empty($current['app']['url']) ? (string) $current['app']['url'] : $detectedUrl,
    'base_path'  => is_file($localCfgFile) ? (string) ($current['app']['base_path'] ?? '') : $basePath,
    'admin_user' => '',
    'admin_mail' => '',
];
foreach (array_keys($input) as $k) {
    if (isset($_POST[$k])) $input[$k] = trim((string) $_POST[$k]);
}
if (isset($_POST['db_pass'])) $input['db_pass'] = (string) $_POST['db_pass'];   // Passwort nicht trimmen
$existingPass = (string) ($current['db']['pass'] ?? '');
$adopt  = !empty($_POST['adopt']);
$debug  = !empty($_POST['debug']);

$errors  = [];
$log     = [];
$step    = 'form';
$manualConfig = null;   // Inhalt, falls config/ nicht beschreibbar

// ─── Installation ausführen ─────────────────────────────────────────────────
if (!$locked && ($_POST['step'] ?? '') === 'install') {

    if (!hash_equals($_SESSION['inst_token'], (string) ($_POST['token'] ?? ''))) {
        $errors[] = 'Sitzung abgelaufen – bitte das Formular erneut absenden.';
    }
    if ($blocking) {
        $errors[] = 'Bitte zuerst die fehlenden Voraussetzungen beheben.';
    }
    if (!preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $input['db_name'])) {
        $errors[] = 'Datenbankname: nur Buchstaben, Zahlen, _ und - (max. 64 Zeichen).';
    }
    if (!filter_var($input['db_port'], FILTER_VALIDATE_INT)) {
        $errors[] = 'Port ist ungültig.';
    }
    if ($input['db_user'] === '') {
        $errors[] = 'Datenbank-Benutzer fehlt.';
    }
    if (!preg_match('#^https?://#i', $input['app_url'])) {
        $errors[] = 'Portal-URL muss mit http:// oder https:// beginnen.';
    }
    $input['app_url']   = rtrim($input['app_url'], '/');
    $input['base_path'] = $input['base_path'] === '' ? '' : '/' . trim($input['base_path'], '/');

    if (!$adopt) {
        if (strlen($input['admin_user']) < 3 || strlen($input['admin_user']) > 32) {
            $errors[] = 'Admin-Benutzername muss 3–32 Zeichen lang sein.';
        }
        if (!filter_var($input['admin_mail'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Admin-E-Mail ist ungültig.';
        }
        $minLen = (int) ($current['password']['min_length'] ?? 8);
        if (strlen((string) ($_POST['admin_pass'] ?? '')) < $minLen) {
            $errors[] = "Admin-Passwort muss mindestens {$minLen} Zeichen lang sein.";
        }
        if ((string) ($_POST['admin_pass'] ?? '') !== (string) ($_POST['admin_pass2'] ?? '')) {
            $errors[] = 'Passwörter stimmen nicht überein.';
        }
    }

    $db = [
        'host' => $input['db_host'],
        'port' => (int) $input['db_port'],
        'name' => $input['db_name'],
        'user' => $input['db_user'],
        // leeres Feld = vorhandenes Passwort aus der Konfiguration
        'pass' => $input['db_pass'] !== '' ? $input['db_pass'] : $existingPass,
    ];

    $pdo = null;
    if (!$errors) {
        // 1. Mit bestehender DB verbinden (üblich bei Hostern: DB vorab angelegt,
        //    User hat kein CREATE DATABASE), sonst anlegen
        try {
            $pdo   = tryConnect($db, $db['name']);
            $log[] = "Datenbank „{$db['name']}“ verbunden.";
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'unknown database') !== false || str_contains($msg, '1049')) {
                try {
                    tryConnect($db)->exec("CREATE DATABASE `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    $pdo   = tryConnect($db, $db['name']);
                    $log[] = "Datenbank „{$db['name']}“ angelegt.";
                } catch (Throwable $e2) {
                    $errors[] = "Datenbank „{$db['name']}“ existiert nicht und kann mit diesem Benutzer nicht angelegt werden. "
                              . 'Bitte leer anlegen (utf8mb4 / utf8mb4_unicode_ci) und erneut absenden. '
                              . 'Server-Meldung: ' . $e2->getMessage();
                }
            } else {
                $errors[] = 'Verbindung fehlgeschlagen: ' . $msg;
            }
        }
    }

    if (!$errors && $pdo) {
        $installed = hasSuperAdmin($pdo);
        if ($installed && !$adopt) {
            $errors[] = 'In dieser Datenbank ist Die Ewigen bereits installiert (Super-Admin vorhanden). '
                      . 'Um sie weiterzuverwenden, „Bestehende Installation übernehmen“ anhaken.';
        } elseif (!$installed && $adopt) {
            $errors[] = 'In dieser Datenbank wurde keine bestehende Installation gefunden – Option „übernehmen“ abwählen.';
        }
    }

    if (!$errors && $pdo) {
        try {
            if (!$adopt) {
                // 2. Schema + Seed
                $log[] = 'Portal-Schema eingespielt (' . runSqlFile($pdo, ROOT . '/install/portal_schema.sql') . ' Statements).';
                $seed  = ROOT . '/install/techtree_seed.sql';
                if (is_file($seed)) {
                    $log[] = 'Techtree eingespielt (' . runSqlFile($pdo, $seed) . ' Statements).';
                }
                Settings::ensureTable($pdo);

                // Schema ist aktuell → vorhandene Portal-Migrationen gelten als eingespielt
                Migrator::markAllApplied($pdo, Migrator::TARGET_PORTAL);
                $log[] = 'Migrationsstand gesetzt (' . count(Migrator::filesFor(Migrator::TARGET_PORTAL)) . ' Portal-Migrationen).';

                // 3. Super-Admin
                $hash = password_hash(
                    (string) $_POST['admin_pass'],
                    $current['password']['algorithm'] ?? PASSWORD_BCRYPT,
                    ['cost' => $current['password']['cost'] ?? 12]
                );
                $pdo->prepare("INSERT INTO accounts (username, email, email_verified_at, password_hash, created_at) VALUES (?, ?, NOW(), ?, NOW())")
                    ->execute([$input['admin_user'], strtolower($input['admin_mail']), $hash]);
                $accountId = (int) $pdo->lastInsertId();
                $pdo->prepare("INSERT INTO admin_roles (account_id, role, granted_at) VALUES (?, 'super_admin', NOW())")
                    ->execute([$accountId]);
                $log[] = "Super-Admin „{$input['admin_user']}“ angelegt.";
            } else {
                Settings::ensureTable($pdo);
                $log[] = 'Bestehende Installation übernommen. Ausstehende Migrationen bitte unter Admin → System & Updates prüfen.';
            }

            // 4. Konfiguration schreiben
            $content = buildLocalConfig(
                $db,
                ['url' => $input['app_url'], 'base_path' => $input['base_path'], 'debug' => $debug],
                str_starts_with(strtolower($input['app_url']), 'https://')
            );
            if (@file_put_contents($localCfgFile, $content) !== false) {
                @chmod($localCfgFile, 0640);
                $log[] = 'config/portal.local.php geschrieben.';
                // 5. Sperren
                if (@file_put_contents($lockFile, 'Installiert am ' . date('c') . "\n") !== false) {
                    $log[] = 'Installer gesperrt (config/install.lock).';
                } else {
                    $errors[] = 'config/install.lock konnte nicht geschrieben werden – bitte manuell anlegen, sonst bleibt der Installer erreichbar!';
                }
            } else {
                $manualConfig = $content;
            }
            $step = 'done';
        } catch (Throwable $e) {
            $errors[] = 'Fehler: ' . $e->getMessage();
        }
    }
}

// ─── HTML ───────────────────────────────────────────────────────────────────
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Die Ewigen – Installation</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <style>
        :root {
            --bg-dark: #0a0e1a; --bg-mid: #131a2e; --border: #1e2d50;
            --text: #e8ecf5; --text-dim: #a8b3c5; --text-muted: #6b7589;
            --accent: #4a9eff; --gold: #f0b429; --green: #2ecc71; --red: #ff5252;
        }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 2rem 1rem; font-family: system-ui, sans-serif;
               background: var(--bg-dark); color: var(--text); line-height: 1.5; }
        .container { max-width: 760px; margin: 0 auto; }
        h1 { color: var(--accent); margin: 0 0 0.5rem; font-size: 1.6rem; }
        h2 { color: var(--gold); font-size: 1.05rem; margin: 0 0 0.75rem; }
        p  { color: var(--text-dim); }
        .card { background: var(--bg-mid); border: 1px solid var(--border);
                border-radius: 6px; padding: 1.25rem 1.5rem; margin: 1rem 0; }
        .field { margin-bottom: 0.875rem; }
        label { display: block; font-size: 0.78rem; color: var(--text-dim);
                text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 0.25rem; }
        .hint { font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem; }
        input[type="text"], input[type="email"], input[type="password"], input[type="number"], input[type="url"] {
            width: 100%; padding: 0.5rem 0.75rem; font-size: 0.92rem; background: var(--bg-dark);
            border: 1px solid var(--border); border-radius: 4px; color: var(--text); font-family: inherit; }
        input:focus { outline: none; border-color: var(--accent); }
        .check { display: flex; gap: 0.5rem; align-items: flex-start; text-transform: none;
                 letter-spacing: 0; font-size: 0.9rem; color: var(--text); }
        .check input { margin-top: 0.3rem; }
        .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; }
        button { background: var(--accent); color: #000; border: none; padding: 0.65rem 1.25rem;
                 font-size: 0.95rem; font-weight: 600; border-radius: 4px; cursor: pointer; }
        button:hover { background: #6db4ff; }
        button:disabled { background: var(--border); color: var(--text-muted); cursor: not-allowed; }
        .alert { padding: 0.75rem 1rem; border-radius: 4px; margin: 0.5rem 0; font-size: 0.9rem; }
        .alert-error   { background: rgba(255,82,82,0.12); border: 1px solid var(--red);   color: var(--red); }
        .alert-success { background: rgba(46,204,113,0.12); border: 1px solid var(--green); color: var(--green); }
        .alert-info    { background: rgba(74,158,255,0.12); border: 1px solid var(--accent); color: var(--accent); }
        code, pre { background: var(--bg-dark); padding: 0.1rem 0.4rem; border-radius: 3px; font-size: 0.85rem; }
        pre { padding: 0.75rem; overflow: auto; border: 1px solid var(--border); }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        td { padding: 0.3rem 0; border-bottom: 1px solid var(--border); }
        td:last-child { text-align: right; white-space: nowrap; }
        .ok { color: var(--green); } .bad { color: var(--red); } .warn { color: var(--gold); }
        a { color: var(--accent); }
    </style>
</head>
<body>
<div class="container">

    <h1>⚙ Die Ewigen – Installation</h1>

<?php if ($locked && $step !== 'done'): ?>

    <div class="alert alert-info">
        <strong>Die Installation ist bereits abgeschlossen.</strong>
        Der Installer ist gesperrt (<code>config/install.lock</code>).
    </div>
    <p>Zum Portal: <a href="<?= h($basePath . '/portal') ?>"><?= h($basePath . '/portal') ?></a></p>
    <p class="hint">Für eine Neuinstallation <code>config/install.lock</code> auf dem Server löschen.</p>

<?php elseif ($step === 'done'): ?>

    <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= h($err) ?></div><?php endforeach; ?>

    <div class="alert alert-success"><strong>✓ Installation abgeschlossen.</strong></div>
    <div class="card">
        <ul style="margin:0; padding-left:1.25rem;">
            <?php foreach ($log as $l): ?><li><?= h($l) ?></li><?php endforeach; ?>
        </ul>
    </div>

    <?php if ($manualConfig !== null): ?>
        <div class="alert alert-error">
            <strong>config/ ist nicht beschreibbar.</strong> Bitte diese Datei als
            <code>config/portal.local.php</code> anlegen und zusätzlich eine leere Datei
            <code>config/install.lock</code>, damit der Installer gesperrt ist:
        </div>
        <pre><?= h($manualConfig) ?></pre>
    <?php endif; ?>

    <div class="card">
        <h2>Nächste Schritte</h2>
        <ol style="margin:0; padding-left:1.25rem; color:var(--text-dim);">
            <li>Im Portal anmelden: <a href="<?= h($input['base_path'] . '/auth/login') ?>"><?= h($input['app_url'] . '/auth/login') ?></a></li>
            <li>Unter <em>Server-Admin → + Neuer Server</em> den ersten Spielserver anlegen.</li>
            <li>Cronjob einrichten (jede Minute):<br>
                <code>* * * * * php <?= h(str_replace('\\', '/', ROOT)) ?>/cron/cron.php</code></li>
            <li>Updates: <em>Server-Admin → System &amp; Updates</em>.</li>
        </ol>
    </div>

<?php else: ?>

    <p>Richtet Datenbank, Konfiguration und den ersten Super-Admin ein.</p>

    <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= h($err) ?></div><?php endforeach; ?>

    <div class="card">
        <h2>1. Voraussetzungen</h2>
        <table>
            <?php foreach ($checks as [$label, $ok, $required]): ?>
            <tr>
                <td><?= h($label) ?><?= $required ? '' : ' <span class="hint">(empfohlen)</span>' ?></td>
                <td class="<?= $ok ? 'ok' : ($required ? 'bad' : 'warn') ?>"><?= $ok ? '✓ OK' : ($required ? '✗ fehlt' : '⚠ fehlt') ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php if (!is_writable(ROOT . '/config')): ?>
            <p class="hint">Ohne Schreibrecht auf <code>config/</code> zeigt der Installer die Konfiguration am Ende zum manuellen Anlegen an.</p>
        <?php endif; ?>
    </div>

    <form method="post" autocomplete="off">
        <input type="hidden" name="step" value="install">
        <input type="hidden" name="token" value="<?= h($_SESSION['inst_token']) ?>">

        <div class="card">
            <h2>2. Datenbank</h2>
            <div class="row-2">
                <div class="field">
                    <label>Host</label>
                    <input type="text" name="db_host" value="<?= h($input['db_host']) ?>" required>
                </div>
                <div class="field">
                    <label>Port</label>
                    <input type="number" name="db_port" value="<?= h($input['db_port']) ?>" required>
                </div>
            </div>
            <div class="field">
                <label>Datenbankname (Portal-DB)</label>
                <input type="text" name="db_name" value="<?= h($input['db_name']) ?>" required>
                <div class="hint">Jeder Spielserver bekommt später eine eigene DB mit denselben Zugangsdaten –
                    der Benutzer braucht daher idealerweise CREATE-Rechte für weitere Datenbanken.</div>
            </div>
            <div class="row-2">
                <div class="field">
                    <label>Benutzer</label>
                    <input type="text" name="db_user" value="<?= h($input['db_user']) ?>" required>
                </div>
                <div class="field">
                    <label>Passwort</label>
                    <input type="password" name="db_pass" autocomplete="new-password"
                           placeholder="<?= $existingPass !== '' ? 'leer = vorhandenes Passwort' : '' ?>">
                </div>
            </div>
            <label class="check">
                <input type="checkbox" name="adopt" value="1" <?= $adopt ? 'checked' : '' ?> onchange="toggleAdmin(this.checked)">
                <span>Bestehende Installation übernehmen – die Datenbank enthält bereits Die Ewigen
                    (z.B. Umzug). Es wird nur die Konfiguration geschrieben, kein Schema und kein Admin.</span>
            </label>
        </div>

        <div class="card">
            <h2>3. Portal</h2>
            <div class="field">
                <label>Portal-URL</label>
                <input type="url" name="app_url" value="<?= h($input['app_url']) ?>" required>
                <div class="hint">Automatisch erkannt: <code><?= h($detectedUrl) ?></code> – ohne abschließenden Slash.</div>
            </div>
            <div class="field">
                <label>Basis-Pfad (Unterordner)</label>
                <input type="text" name="base_path" value="<?= h($input['base_path']) ?>" placeholder="leer = Domain-Wurzel">
                <div class="hint">Automatisch erkannt: <code><?= h($basePath === '' ? '(leer)' : $basePath) ?></code></div>
            </div>
            <label class="check">
                <input type="checkbox" name="debug" value="1" <?= $debug ? 'checked' : '' ?>>
                <span>Debug-Modus (Fehlermeldungen anzeigen) – nur für Entwicklungsumgebungen</span>
            </label>
        </div>

        <div class="card" id="admin-card" style="<?= $adopt ? 'display:none;' : '' ?>">
            <h2>4. Erster Super-Admin</h2>
            <div class="field">
                <label>Benutzername</label>
                <input type="text" name="admin_user" value="<?= h($input['admin_user']) ?>" minlength="3" maxlength="32">
            </div>
            <div class="field">
                <label>E-Mail</label>
                <input type="email" name="admin_mail" value="<?= h($input['admin_mail']) ?>">
            </div>
            <div class="row-2">
                <div class="field">
                    <label>Passwort</label>
                    <input type="password" name="admin_pass" autocomplete="new-password"
                           minlength="<?= (int) ($current['password']['min_length'] ?? 8) ?>">
                </div>
                <div class="field">
                    <label>Passwort wiederholen</label>
                    <input type="password" name="admin_pass2" autocomplete="new-password">
                </div>
            </div>
        </div>

        <button type="submit" <?= $blocking ? 'disabled' : '' ?>>Installation starten</button>
    </form>

    <script>
        function toggleAdmin(adopt) {
            document.getElementById('admin-card').style.display = adopt ? 'none' : '';
        }
    </script>

<?php endif; ?>

</div>
</body>
</html>
