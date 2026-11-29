<?php
/**
 * DIE EWIGEN – Web-Installer
 *
 * Einmalige Grundeinrichtung über den Browser:
 *   1. DB-Verbindung testen (mit Werten aus config/portal.php oder Override im Formular)
 *   2. Portal-DB anlegen + portal_schema.sql + techtree_seed.sql einspielen
 *   3. Ersten Super-Admin-Account anlegen
 *
 * Sicherheitsmechanismus: sobald in der Portal-DB ein Super-Admin existiert,
 * weigert sich dieser Installer auszuführen. Datei nach Abschluss löschen!
 *
 * Aufruf: https://<host>/<base_path>/install/web_install.php
 */

declare(strict_types=1);
define('ROOT', dirname(__DIR__));

ini_set('display_errors', '1');
error_reporting(E_ALL);

$cfgPath = ROOT . '/config/portal.php';
$cfg     = file_exists($cfgPath) ? require $cfgPath : null;

// ─── Hilfsfunktionen ────────────────────────────────────────────────────────
// Self-contained: dieser Installer bringt seinen eigenen SQL-Splitter mit,
// um nicht von src/Core/Database.php auf dem Zielsystem abhängig zu sein
// (alte Versionen ohne splitSql, OPcache, …).

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

/**
 * SQL-Skript in einzelne Statements zerlegen. Berücksichtigt String-Literale
 * und Kommentare (Linienkommentare und Blockkommentare); Semikola darin
 * werden nicht als Trennzeichen behandelt.
 */
function installerSplitSql(string $sql): array
{
    $stmts = []; $buf = ''; $len = strlen($sql); $i = 0; $mode = 0;
    while ($i < $len) {
        $c    = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';
        switch ($mode) {
            case 0:
                if ($c === "'") { $mode = 1; $buf .= $c; $i++; break; }
                if ($c === '"') { $mode = 2; $buf .= $c; $i++; break; }
                if ($c === '`') { $mode = 3; $buf .= $c; $i++; break; }
                if ($c === '-' && $next === '-') { $mode = 4; $buf .= '--'; $i += 2; break; }
                if ($c === '#')                  { $mode = 4; $buf .= '#';  $i++;    break; }
                if ($c === '/' && $next === '*') { $mode = 5; $buf .= '/*'; $i += 2; break; }
                if ($c === ';') { $t = trim($buf); if ($t !== '') $stmts[] = $t; $buf = ''; $i++; break; }
                $buf .= $c; $i++; break;
            case 1:
                if ($c === '\\' && $next !== '') { $buf .= $c . $next; $i += 2; break; }
                if ($c === "'" && $next === "'") { $buf .= "''"; $i += 2; break; }
                if ($c === "'") { $mode = 0; }
                $buf .= $c; $i++; break;
            case 2:
                if ($c === '\\' && $next !== '') { $buf .= $c . $next; $i += 2; break; }
                if ($c === '"' && $next === '"') { $buf .= '""'; $i += 2; break; }
                if ($c === '"') { $mode = 0; }
                $buf .= $c; $i++; break;
            case 3:
                if ($c === '`') { $mode = 0; }
                $buf .= $c; $i++; break;
            case 4:
                if ($c === "\n") { $mode = 0; }
                $buf .= $c; $i++; break;
            case 5:
                if ($c === '*' && $next === '/') { $mode = 0; $buf .= '*/'; $i += 2; break; }
                $buf .= $c; $i++; break;
        }
    }
    $tail = trim($buf);
    if ($tail !== '') $stmts[] = $tail;
    return $stmts;
}

function tryConnect(string $host, int $port, string $user, string $pass, string $charset, ?string $dbName = null): \PDO
{
    $dsn = "mysql:host={$host};port={$port};charset={$charset}";
    if ($dbName !== null) $dsn .= ";dbname={$dbName}";
    return new \PDO($dsn, $user, $pass, [
        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
    ]);
}

function alreadyInstalled(\PDO $pdo, string $dbName): bool
{
    try {
        $pdo->exec("USE `{$dbName}`");
        $stmt = $pdo->query("SELECT COUNT(*) FROM accounts a
                             JOIN admin_roles r ON r.account_id = a.id
                             WHERE r.role = 'super_admin'");
        return (int)$stmt->fetchColumn() > 0;
    } catch (\Throwable $e) {
        return false;
    }
}

function runSqlFile(\PDO $pdo, string $path): int
{
    $sql = file_get_contents($path);
    if ($sql === false) throw new \RuntimeException("Datei nicht lesbar: {$path}");
    $stmts = installerSplitSql($sql);
    foreach ($stmts as $stmt) {
        $pdo->exec($stmt);
    }
    return count($stmts);
}

// ─── Eingabeparameter ───────────────────────────────────────────────────────
$step    = $_POST['step'] ?? 'form';
$errors  = [];
$success = [];

// Defaults aus config oder leer
$defaults = [
    'db_host'    => $cfg['db']['host']    ?? 'localhost',
    'db_port'    => (string)($cfg['db']['port'] ?? 3306),
    'db_name'    => $cfg['db']['name']    ?? 'die-ewigen',
    'db_user'    => $cfg['db']['user']    ?? 'root',
    'db_pass'    => $cfg['db']['pass']    ?? '',
    'db_charset' => $cfg['db']['charset'] ?? 'utf8mb4',
    'admin_user' => '',
    'admin_mail' => '',
];

$input = $defaults;
foreach ($defaults as $k => $_) {
    if (isset($_POST[$k])) $input[$k] = (string)$_POST[$k];
}

// ─── Installation ausführen ─────────────────────────────────────────────────
if ($step === 'install') {
    // Validierung
    if (strlen($input['admin_user']) < 3 || strlen($input['admin_user']) > 32) {
        $errors[] = 'Admin-Benutzername muss 3–32 Zeichen lang sein.';
    }
    if (!filter_var($input['admin_mail'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Admin-E-Mail ist ungültig.';
    }
    $minLen = $cfg['password']['min_length'] ?? 8;
    if (strlen((string)($_POST['admin_pass'] ?? '')) < $minLen) {
        $errors[] = "Admin-Passwort muss mindestens {$minLen} Zeichen lang sein.";
    }
    if (((string)($_POST['admin_pass'] ?? '')) !== ((string)($_POST['admin_pass2'] ?? ''))) {
        $errors[] = 'Passwörter stimmen nicht überein.';
    }

    if (!$errors) {
        try {
            $dbName = $input['db_name'];
            $pdo    = null;

            // 1. Bestehende DB direkt ansprechen (üblicher Fall: Hosting-Admin
            //    hat die DB bereits angelegt, der DB-User hat nur Rechte auf
            //    diese eine Datenbank, kein CREATE DATABASE).
            try {
                $pdo = tryConnect(
                    $input['db_host'],
                    (int)$input['db_port'],
                    $input['db_user'],
                    $input['db_pass'],
                    $input['db_charset'],
                    $dbName
                );
                $success[] = "Datenbank '{$dbName}' verbunden (existiert bereits).";
            } catch (\Throwable $e) {
                $msg = $e->getMessage();
                // 2. DB existiert nicht → ohne DB-Namen connecten und CREATE versuchen
                if (stripos($msg, 'unknown database') !== false || stripos($msg, '1049') !== false) {
                    try {
                        $admin = tryConnect(
                            $input['db_host'],
                            (int)$input['db_port'],
                            $input['db_user'],
                            $input['db_pass'],
                            $input['db_charset']
                        );
                        $admin->exec("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                        $pdo = tryConnect(
                            $input['db_host'],
                            (int)$input['db_port'],
                            $input['db_user'],
                            $input['db_pass'],
                            $input['db_charset'],
                            $dbName
                        );
                        $success[] = "Datenbank '{$dbName}' angelegt.";
                    } catch (\Throwable $e2) {
                        $errors[] = "Datenbank '{$dbName}' existiert nicht und kann mit dem angegebenen DB-User nicht angelegt werden. "
                                  . "Bitte die Datenbank vorher manuell anlegen (z.B. via phpMyAdmin / Hosting-Panel) – "
                                  . "Charset 'utf8mb4', Collation 'utf8mb4_unicode_ci' – und danach das Formular erneut absenden.";
                        $errors[] = 'Server-Meldung: ' . $e2->getMessage();
                    }
                } else {
                    // Anderer Connection-Fehler (Auth, Port, …)
                    $errors[] = 'Verbindung fehlgeschlagen: ' . $msg;
                }
            }

            // Schon installiert? → abbrechen
            if ($pdo !== null && !$errors) {
                if (alreadyInstalled($pdo, $dbName)) {
                    $errors[] = 'Die Portal-DB ist bereits installiert (mindestens ein Super-Admin existiert). Aus Sicherheitsgründen wurde nichts geändert. Bitte diese Datei löschen.';
                }
            }

            if (!$errors && $pdo !== null) {
                $pdo->exec("USE `{$dbName}`");

                // 2. Schema einspielen
                $schemaCount = runSqlFile($pdo, ROOT . '/install/portal_schema.sql');
                $success[]   = "Schema eingespielt ({$schemaCount} Statements).";

                // 3. Techtree-Items seeden
                $seedPath = ROOT . '/install/techtree_seed.sql';
                if (file_exists($seedPath)) {
                    $seedCount = runSqlFile($pdo, $seedPath);
                    $success[] = "Techtree-Items eingespielt ({$seedCount} Statements).";
                } else {
                    $success[] = '⚠ techtree_seed.sql nicht gefunden – Techtree muss manuell befüllt werden.';
                }

                // 4. Super-Admin anlegen
                $hash = password_hash(
                    (string)$_POST['admin_pass'],
                    $cfg['password']['algorithm'] ?? PASSWORD_BCRYPT,
                    ['cost' => $cfg['password']['cost'] ?? 12]
                );
                $stmt = $pdo->prepare(
                    "INSERT INTO accounts (username, email, password_hash, created_at)
                     VALUES (?, ?, ?, NOW())"
                );
                $stmt->execute([$input['admin_user'], strtolower($input['admin_mail']), $hash]);
                $accountId = (int)$pdo->lastInsertId();

                $pdo->prepare(
                    "INSERT INTO admin_roles (account_id, role, granted_at)
                     VALUES (?, 'super_admin', NOW())"
                )->execute([$accountId]);
                $success[] = "Super-Admin '{$input['admin_user']}' erstellt (ID {$accountId}).";

                // 5. Hinweis: Config aktualisieren falls Override-Werte abweichen
                $configChanged = (
                    $input['db_host']    !== ($cfg['db']['host']    ?? '') ||
                    (int)$input['db_port'] !== (int)($cfg['db']['port'] ?? 0) ||
                    $input['db_name']    !== ($cfg['db']['name']    ?? '') ||
                    $input['db_user']    !== ($cfg['db']['user']    ?? '') ||
                    $input['db_pass']    !== ($cfg['db']['pass']    ?? '')
                );

                $step = 'done';
            }
        } catch (\Throwable $e) {
            $errors[] = 'Fehler: ' . $e->getMessage();
        }
    }
}

// ─── HTML-Ausgabe ───────────────────────────────────────────────────────────
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Die Ewigen – Web-Installer</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root {
            --bg-dark: #0a0e1a; --bg-mid: #131a2e; --border: #1e2d50;
            --text: #e8ecf5; --text-dim: #a8b3c5; --text-muted: #6b7589;
            --accent: #4a9eff; --gold: #f0b429; --green: #2ecc71; --red: #ff5252;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0; padding: 2rem 1rem; font-family: system-ui, sans-serif;
            background: var(--bg-dark); color: var(--text); line-height: 1.5;
        }
        .container {
            max-width: 720px; margin: 0 auto;
        }
        h1 { color: var(--accent); margin: 0 0 0.5rem; font-size: 1.6rem; }
        h2 { color: var(--gold); font-size: 1.05rem; margin: 1.5rem 0 0.5rem; }
        p  { color: var(--text-dim); }
        .card {
            background: var(--bg-mid); border: 1px solid var(--border);
            border-radius: 6px; padding: 1.25rem 1.5rem; margin: 1rem 0;
        }
        .field { margin-bottom: 0.875rem; }
        label  {
            display: block; font-size: 0.78rem; color: var(--text-dim);
            text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 0.25rem;
        }
        input[type="text"], input[type="email"], input[type="password"], input[type="number"] {
            width: 100%; padding: 0.5rem 0.75rem; font-size: 0.92rem;
            background: var(--bg-dark); border: 1px solid var(--border);
            border-radius: 4px; color: var(--text); font-family: inherit;
        }
        input:focus { outline: none; border-color: var(--accent); }
        .row-2 {
            display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem;
        }
        button[type="submit"] {
            background: var(--accent); color: #000; border: none;
            padding: 0.65rem 1.25rem; font-size: 0.95rem; font-weight: 600;
            border-radius: 4px; cursor: pointer;
        }
        button[type="submit"]:hover { background: #6db4ff; }
        .alert {
            padding: 0.75rem 1rem; border-radius: 4px; margin: 0.5rem 0;
            font-size: 0.9rem;
        }
        .alert-error   { background: rgba(255,82,82,0.12); border: 1px solid var(--red);   color: var(--red); }
        .alert-success { background: rgba(46,204,113,0.12); border: 1px solid var(--green); color: var(--green); }
        .alert-info    { background: rgba(74,158,255,0.12); border: 1px solid var(--accent); color: var(--accent); }
        code {
            background: var(--bg-dark); padding: 0.1rem 0.4rem; border-radius: 3px;
            font-size: 0.85rem;
        }
        ul { padding-left: 1.5rem; }
    </style>
</head>
<body>
<div class="container">

    <h1>⚙ Die Ewigen – Web-Installer</h1>

    <?php if (!$cfg): ?>
        <div class="alert alert-error">
            <strong>config/portal.php nicht gefunden.</strong>
            Bitte zuerst die Datei <code>config/portal.php</code> aus der Vorlage anlegen
            und Datenbank-Zugangsdaten eintragen, dann diese Seite neu laden.
        </div>
        </div></body></html>
        <?php exit; ?>
    <?php endif; ?>

    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= h($err) ?></div>
    <?php endforeach; ?>

    <?php if ($step === 'done'): ?>
        <div class="alert alert-success">
            <strong>✓ Installation erfolgreich abgeschlossen.</strong>
        </div>
        <ul>
            <?php foreach ($success as $msg): ?>
            <li><?= h($msg) ?></li>
            <?php endforeach; ?>
        </ul>

        <?php if (!empty($configChanged)): ?>
        <div class="alert alert-info">
            Die im Formular eingetragenen DB-Zugangsdaten weichen von <code>config/portal.php</code> ab.
            Bitte trage die korrekten Werte (vor allem <code>name</code>, <code>user</code>, <code>pass</code>)
            dort ein, damit das Portal die DB findet.
        </div>
        <?php endif; ?>

        <h2>Wichtig: Installer löschen</h2>
        <p>
            Aus Sicherheitsgründen sollte diese Datei jetzt vom Server entfernt werden:
            <br><code>install/web_install.php</code>
        </p>
        <p>
            Anschließend: Browser auf <code><?= h(rtrim((string)($cfg['app']['base_path'] ?? ''), '/') . '/portal') ?></code>
            zeigen und mit dem soeben angelegten Account einloggen.
        </p>

    <?php else: ?>

        <p>
            Dieses Formular spielt Schema + Techtree in die Portal-Datenbank ein und
            erstellt einen ersten Super-Admin. Default-Werte stammen aus
            <code>config/portal.php</code> und können hier überschrieben werden.
        </p>
        <p style="font-size:0.88rem; color:var(--text-muted);">
            <strong>Hinweis:</strong> Wenn der angegebene DB-User <em>kein</em>
            <code>CREATE DATABASE</code>-Recht hat, lege die leere Datenbank vorher
            manuell an (Charset <code>utf8mb4</code>, Collation <code>utf8mb4_unicode_ci</code>)
            – der Installer verbindet sich dann nur und befüllt sie.
        </p>

        <form method="post">
            <input type="hidden" name="step" value="install">

            <div class="card">
                <h2 style="margin-top:0;">Datenbank-Verbindung</h2>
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
                    <label>Datenbankname</label>
                    <input type="text" name="db_name" value="<?= h($input['db_name']) ?>" required>
                </div>
                <div class="row-2">
                    <div class="field">
                        <label>Benutzer</label>
                        <input type="text" name="db_user" value="<?= h($input['db_user']) ?>" required>
                    </div>
                    <div class="field">
                        <label>Passwort</label>
                        <input type="password" name="db_pass" value="<?= h($input['db_pass']) ?>">
                    </div>
                </div>
                <div class="field">
                    <label>Charset</label>
                    <input type="text" name="db_charset" value="<?= h($input['db_charset']) ?>" required>
                </div>
            </div>

            <div class="card">
                <h2 style="margin-top:0;">Erster Super-Admin</h2>
                <div class="field">
                    <label>Benutzername</label>
                    <input type="text" name="admin_user" value="<?= h($input['admin_user']) ?>" required minlength="3" maxlength="32">
                </div>
                <div class="field">
                    <label>E-Mail</label>
                    <input type="email" name="admin_mail" value="<?= h($input['admin_mail']) ?>" required>
                </div>
                <div class="row-2">
                    <div class="field">
                        <label>Passwort</label>
                        <input type="password" name="admin_pass" required minlength="<?= (int)($cfg['password']['min_length'] ?? 8) ?>">
                    </div>
                    <div class="field">
                        <label>Passwort wiederholen</label>
                        <input type="password" name="admin_pass2" required>
                    </div>
                </div>
            </div>

            <button type="submit">Installation starten</button>
        </form>

    <?php endif; ?>

</div>
</body>
</html>
