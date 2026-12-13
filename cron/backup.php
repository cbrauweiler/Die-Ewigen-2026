<?php
/**
 * Datenbank-Backup (Core\DbBackup) als eigener Prozess.
 * Startet cron.php täglich zur eingestellten Zeit bzw. Admin → Backups & Überwachung („Jetzt sichern“).
 * Manuell: php cron/backup.php
 */
define('ROOT', dirname(__DIR__));
$portalCfg = require ROOT . '/config/portal.php';
date_default_timezone_set($portalCfg['app']['timezone'] ?? 'Europe/Berlin');

spl_autoload_register(function (string $class): void {
    if (!str_starts_with($class, 'DieEwigen\\')) return;
    $file = ROOT . '/src/' . str_replace('\\', '/', substr($class, strlen('DieEwigen\\'))) . '.php';
    if (is_file($file)) require $file;
});
use DieEwigen\Core\Alerts;
use DieEwigen\Core\Database;
use DieEwigen\Core\DbBackup;
use DieEwigen\Core\TickLog;

@set_time_limit(0);
$lock = fopen(ROOT . '/cron/backup.lock', 'w');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    echo "[BACKUP] Läuft bereits – übersprungen.\n";
    exit(0);
}

$started = date('Y-m-d H:i:s');
$t0 = microtime(true);
try {
    $res = DbBackup::run();
} catch (\Throwable $e) {
    $res = ['ok' => false, 'files' => [], 'errors' => [$e->getMessage()], 'log' => 'FEHLER: ' . $e->getMessage() . "\n"];
    echo $res['log'];
}
$ms = (int)round((microtime(true) - $t0) * 1000);

$portal = Database::portal();
$msg = $res['ok']
    ? count($res['files']) . ' Datenbanken gesichert (' . DbBackup::size((int)array_sum(array_column($res['files'], 'bytes'))) . ')'
    : 'Backup fehlgeschlagen: ' . implode(' · ', $res['errors']);
TickLog::write($portal, 0, 'backup', $res['ok'] ? 'ok' : 'error', $started, $ms, null, $msg, $res['log']);

try {
    Alerts::evaluate($portal);
} catch (\Throwable $e) {
    echo "[BACKUP] Alarmprüfung FEHLER: " . $e->getMessage() . "\n";
}
exit($res['ok'] ? 0 : 1);
