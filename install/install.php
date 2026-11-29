#!/usr/bin/env php
<?php
/**
 * DIE EWIGEN – Installations-Script
 * Aufruf: php install/install.php
 *
 * Legt die Portal-Datenbank an, spielt das Schema ein und
 * erstellt den ersten Super-Admin-Account.
 */

define('ROOT', dirname(__DIR__));
require_once ROOT . '/src/Core/Database.php';

use DieEwigen\Core\Database;

echo "\n";
echo "╔══════════════════════════════════════╗\n";
echo "║       DIE EWIGEN – Installation      ║\n";
echo "╚══════════════════════════════════════╝\n\n";

$cfg    = require ROOT . '/config/portal.php';
$db     = $cfg['db'];
$dbName = $db['name'];

// ─── Verbindung herstellen ────────────────────────────────────────────────────
// Erst direkt mit DB-Namen probieren (Hosting-Admin hat sie ggf. schon angelegt
// und der DB-User darf gar kein CREATE DATABASE). Wenn DB nicht existiert →
// ohne DB-Namen connecten und CREATE versuchen.
$opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
$pdo  = null;
try {
    $pdo = new PDO(
        "mysql:host={$db['host']};port={$db['port']};dbname={$dbName};charset={$db['charset']}",
        $db['user'], $db['pass'], $opts
    );
    echo "✓ Datenbank '$dbName' verbunden (existiert bereits)\n";
} catch (Exception $e) {
    if (stripos($e->getMessage(), 'unknown database') === false && stripos($e->getMessage(), '1049') === false) {
        die("✗ Verbindung fehlgeschlagen: " . $e->getMessage() . "\n");
    }
    // DB existiert nicht – versuche sie anzulegen
    try {
        $admin = new PDO(
            "mysql:host={$db['host']};port={$db['port']};charset={$db['charset']}",
            $db['user'], $db['pass'], $opts
        );
        $admin->exec("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo = new PDO(
            "mysql:host={$db['host']};port={$db['port']};dbname={$dbName};charset={$db['charset']}",
            $db['user'], $db['pass'], $opts
        );
        echo "✓ Datenbank '$dbName' angelegt\n";
    } catch (Exception $e2) {
        echo "✗ DB '{$dbName}' existiert nicht und kann mit dem DB-User nicht angelegt werden.\n";
        echo "  Bitte zuerst manuell anlegen:\n";
        echo "    CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n";
        echo "  Server-Meldung: " . $e2->getMessage() . "\n";
        exit(1);
    }
}

// ─── Schema einspielen ────────────────────────────────────────────────────────
$schema = file_get_contents(ROOT . '/install/portal_schema.sql');
$stmts  = Database::splitSql($schema);
foreach ($stmts as $stmt) {
    $pdo->exec($stmt);
}
echo "✓ Schema eingespielt (" . count($stmts) . " Statements)\n";

// ─── Techtree-Items seeden ────────────────────────────────────────────────────
$seedPath = ROOT . '/install/techtree_seed.sql';
if (file_exists($seedPath)) {
    $sStmts = Database::splitSql(file_get_contents($seedPath));
    foreach ($sStmts as $stmt) {
        $pdo->exec($stmt);
    }
    echo "✓ Techtree-Items eingespielt (" . count($sStmts) . " Statement(s))\n";
} else {
    echo "⚠ techtree_seed.sql nicht gefunden – Techtree muss manuell befüllt werden.\n";
}

// ─── Super-Admin erstellen ────────────────────────────────────────────────────
echo "\n── Super-Admin Account ─────────────────\n";

$username = readline("Benutzername: ");
$email    = readline("E-Mail: ");

// Passwort ohne Echo
echo "Passwort: ";
system('stty -echo');
$password = trim(fgets(STDIN));
system('stty echo');
echo "\n";

if (strlen($username) < 3 || strlen($email) < 5 || strlen($password) < 8) {
    die("✗ Ungültige Eingaben. Benutzername ≥3, Passwort ≥8 Zeichen.\n");
}

$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

$stmt = $pdo->prepare("INSERT INTO accounts (username, email, password_hash, created_at) VALUES (?,?,?,NOW())");
$stmt->execute([$username, $email, $hash]);
$accountId = (int) $pdo->lastInsertId();

$pdo->prepare("INSERT INTO admin_roles (account_id, role, granted_at) VALUES (?, 'super_admin', NOW())")
    ->execute([$accountId]);

echo "\n✓ Super-Admin '$username' erstellt (ID: $accountId)\n";

echo "\n╔══════════════════════════════════════╗\n";
echo "║       Installation abgeschlossen!    ║\n";
echo "╚══════════════════════════════════════╝\n\n";
echo "Nächste Schritte:\n";
echo "  1. config/portal.php anpassen (DB-Zugangsdaten, URL)\n";
echo "  2. Webserver DocumentRoot auf /public/ zeigen lassen\n";
echo "  3. Im Browser öffnen und anmelden\n";
echo "  4. Ersten Server im Admin-Panel anlegen\n\n";
