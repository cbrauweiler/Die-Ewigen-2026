<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Alerts;
use DieEwigen\Core\Auth;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Database;
use DieEwigen\Core\DbBackup;
use DieEwigen\Core\Mailer;
use DieEwigen\Core\Settings;
use DieEwigen\Core\TickLog;

/**
 * Admin → Einstellungen → Backups & Überwachung (nur Super-Admin):
 * Datenbank-Backups (Zeitplan, Aufbewahrung, Kopierziel, „Jetzt sichern“, Download)
 * und Alarmierung (E-Mail, Webhook, Test, Health-Check-URL).
 */
class AdminOpsController
{
    private Auth $auth;

    public function __construct()
    {
        $this->auth = new Auth();
    }

    private function guardPost(): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
    }

    private function back(?string $error = null, ?string $success = null): never
    {
        if ($error !== null)   $_SESSION['ops_error']   = $error;
        if ($success !== null) $_SESSION['ops_success'] = $success;
        header('Location: ' . url('/admin/ops'));
        exit;
    }

    public function index(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $auth = $this->auth;
        $error   = $_SESSION['ops_error']   ?? null;
        $success = $_SESSION['ops_success'] ?? null;
        unset($_SESSION['ops_error'], $_SESSION['ops_success']);

        $portal   = Database::portal();
        TickLog::ensureTables($portal);
        $backup   = DbBackup::settings();
        $runs     = DbBackup::list();
        $lastRuns = $portal->fetchAll(
            "SELECT status, message, started_at, duration_ms FROM tick_runs WHERE server_id = 0 AND type = 'backup' ORDER BY id DESC LIMIT 10"
        );
        $running  = is_file(ROOT . '/cron/backup.lock') && !self::lockFree(ROOT . '/cron/backup.lock');
        $channels = Alerts::channels();
        $rawMails = (string)Settings::get('alert_emails', '');
        $rawHook  = (string)Settings::get('alert_webhook', '');
        $state    = Alerts::state();
        $problems = [];
        try { $problems = Alerts::problems($portal); } catch (\Throwable) {}
        $cronLast = (int)Settings::get('cron_last_run', '0');
        $mailOn   = Mailer::enabled();
        $token    = (string)Settings::get('health_token', '');
        if ($token === '') { $token = bin2hex(random_bytes(16)); Settings::set('health_token', $token); }
        $siteUrl  = rtrim((string)(Settings::get('site_url', '') ?: ''), '/');
        $freeDisk = @disk_free_space(ROOT . '/storage') ?: null;

        require ROOT . '/src/Views/admin/ops.php';
    }

    public function saveBackup(array $params): void
    {
        $this->guardPost();
        $time = trim((string)($_POST['backup_time'] ?? '04:05'));
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) $this->back('Uhrzeit bitte als HH:MM angeben.');
        $copy = trim((string)($_POST['backup_copy_dir'] ?? ''));
        if ($copy !== '' && !is_dir($copy)) $this->back("Kopierziel „{$copy}“ existiert nicht oder ist für PHP nicht sichtbar.");
        if ($copy !== '' && !is_writable($copy)) $this->back("Kopierziel „{$copy}“ ist nicht beschreibbar.");
        Settings::set('backup_enabled', !empty($_POST['backup_enabled']) ? '1' : '0');
        Settings::set('backup_time', $time);
        Settings::set('backup_keep', (string)max(1, min(90, (int)($_POST['backup_keep'] ?? 14))));
        Settings::set('backup_copy_dir', $copy);
        ActionLog::account('admin_backup_settings', (int)$this->auth->accountId());
        $this->back(null, 'Backup-Einstellungen gespeichert.');
    }

    public function backupNow(array $params): void
    {
        $this->guardPost();
        if (is_file(ROOT . '/cron/backup.lock') && !self::lockFree(ROOT . '/cron/backup.lock')) {
            $this->back('Ein Backup läuft bereits.');
        }
        DbBackup::spawn();
        ActionLog::account('admin_backup_now', (int)$this->auth->accountId());
        $this->back(null, 'Backup gestartet – es läuft im Hintergrund. Seite in einigen Sekunden neu laden.');
    }

    public function download(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $path = DbBackup::path((string)($params['run'] ?? ''), (string)($params['file'] ?? ''));
        if (!$path) { http_response_code(404); echo 'Nicht gefunden'; return; }
        ActionLog::account('admin_backup_download', (int)$this->auth->accountId(), ['file' => $params['run'] . '/' . $params['file']]);
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/gzip');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $params['run'] . '_' . basename($path) . '"');
        header('Cache-Control: no-store');
        readfile($path);
        exit;
    }

    public function saveAlerts(array $params): void
    {
        $this->guardPost();
        $mails = array_filter(array_map('trim', preg_split('/[,;\s]+/', (string)($_POST['alert_emails'] ?? ''))));
        foreach ($mails as $m) if (!filter_var($m, FILTER_VALIDATE_EMAIL)) $this->back("Ungültige E-Mail-Adresse: {$m}");
        $hook = trim((string)($_POST['alert_webhook'] ?? ''));
        if ($hook !== '' && !Alerts::validWebhook($hook)) $this->back('Webhook bitte als vollständige https://-Adresse angeben.');
        Settings::set('alert_emails', implode(', ', $mails));
        Settings::set('alert_webhook', $hook);
        if (!empty($_POST['new_token'])) Settings::set('health_token', bin2hex(random_bytes(16)));
        ActionLog::account('admin_alert_settings', (int)$this->auth->accountId());
        $this->back(null, 'Alarmierung gespeichert.');
    }

    public function alertTest(array $params): void
    {
        $this->guardPost();
        $errors = [];
        $sent = Alerts::notify('🧪 Die Ewigen: Testalarm', 'Das ist ein Test der Alarmierung. Wenn du das liest, kommt sie an.', $errors);
        if ($sent === null) $this->back('Kein Kanal eingerichtet – erst E-Mail-Adresse oder Webhook speichern.');
        if ($errors) $this->back('Test teilweise fehlgeschlagen: ' . implode(' · ', $errors));
        $this->back(null, 'Testalarm verschickt.');
    }

    /** true, wenn niemand die Sperrdatei hält. */
    private static function lockFree(string $file): bool
    {
        $fp = @fopen($file, 'c');
        if (!$fp) return true;
        $free = flock($fp, LOCK_EX | LOCK_NB);
        if ($free) flock($fp, LOCK_UN);
        fclose($fp);
        return $free;
    }
}
