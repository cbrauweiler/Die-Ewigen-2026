<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Migrator;
use DieEwigen\Core\Settings;
use DieEwigen\Core\Updater;

/**
 * System & Updates (nur Super-Admin)
 *   – Update-Quelle (Git-Repo-URL) konfigurieren
 *   – Releases prüfen und einspielen
 *   – ausstehende DB-Migrationen ausführen
 *   – Backups wiederherstellen, Wartungsmodus beenden
 */
class SystemController
{
    private Auth $auth;

    public function __construct()
    {
        $this->auth = new Auth();
    }

    private function flash(string $type, string $msg): void
    {
        $_SESSION['sys_' . $type] = $msg;
    }

    private function back(): never
    {
        header('Location: ' . url('/admin/system'));
        exit;
    }

    private function guardPost(): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
    }

    // -------------------------------------------------------------------------
    // Übersicht
    // -------------------------------------------------------------------------

    public function index(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $auth = $this->auth;

        $error   = $_SESSION['sys_error']   ?? null;
        $success = $_SESSION['sys_success'] ?? null;
        $log     = $_SESSION['sys_log']     ?? null;
        unset($_SESSION['sys_error'], $_SESSION['sys_success'], $_SESSION['sys_log']);

        try {
            Settings::ensureTable();
        } catch (\Throwable $e) {
            $error ??= 'portal_settings konnte nicht angelegt werden: ' . $e->getMessage();
        }

        $currentVersion = Updater::currentVersion();
        $repoUrl        = Updater::repoUrl();
        $defaultRepoUrl = Updater::defaultRepoUrl();
        $provider       = Updater::provider();
        $hasToken       = Updater::token() !== '';
        $tokenFromCfg   = Updater::tokenFromConfig();

        $repoInfo = null;
        try {
            $repoInfo = Updater::parseRepoUrl($repoUrl, $provider);
        } catch (\Throwable) {}

        $check           = Updater::check(false);
        $release         = $check['release'];
        $updateAvailable = $release && Updater::isNewer($release['tag']);
        $problems        = Updater::preflight();
        $maintenance     = Updater::inMaintenance();
        $backups         = Updater::backups();

        // Ausstehende Migrationen (setzt bei Bestandsinstallationen die Baseline)
        $pending = [];
        $migrationError = null;
        try {
            $pending = Migrator::pendingAll();
        } catch (\Throwable $e) {
            $migrationError = $e->getMessage();
        }
        $invalidMigrations = Migrator::invalidFiles();

        require ROOT . '/src/Views/admin/system.php';
    }

    // -------------------------------------------------------------------------
    // Einstellungen
    // -------------------------------------------------------------------------

    public function saveSettings(array $params): void
    {
        $this->guardPost();

        if (isset($_POST['reset_default'])) {
            Settings::delete('update_repo_url');
            Settings::delete('update_provider');
            Settings::delete('update_cache');
            $this->flash('success', 'Update-Quelle auf Standard zurückgesetzt: ' . Updater::defaultRepoUrl());
            $this->back();
        }

        $url      = trim((string) ($_POST['repo_url'] ?? ''));
        $provider = (string) ($_POST['provider'] ?? 'auto');
        if (!in_array($provider, ['auto', 'github', 'gitea'], true)) $provider = 'auto';

        try {
            Updater::parseRepoUrl($url, $provider);
        } catch (\Throwable $e) {
            $this->flash('error', $e->getMessage());
            $this->back();
        }

        // Default nicht doppelt speichern → spätere Default-Änderungen greifen
        if ($url === Updater::defaultRepoUrl()) {
            Settings::delete('update_repo_url');
        } else {
            Settings::set('update_repo_url', $url);
        }
        Settings::set('update_provider', $provider);

        if (!empty($_POST['token_clear'])) {
            Settings::delete('update_token');
        } elseif (trim((string) ($_POST['token'] ?? '')) !== '') {
            Settings::set('update_token', trim((string) $_POST['token']));
        }

        Settings::delete('update_cache');
        $this->flash('success', 'Update-Einstellungen gespeichert.');
        $this->back();
    }

    // -------------------------------------------------------------------------
    // Prüfen
    // -------------------------------------------------------------------------

    public function check(array $params): void
    {
        $this->guardPost();
        $res = Updater::check(true);
        if ($res['error']) {
            $this->flash('error', 'Prüfung fehlgeschlagen: ' . $res['error']);
        } elseif ($res['release'] && Updater::isNewer($res['release']['tag'])) {
            $this->flash('success', "Neue Version verfügbar: {$res['release']['version']}");
        } else {
            $this->flash('success', 'Die Installation ist aktuell (' . Updater::currentVersion() . ').');
        }
        $this->back();
    }

    // -------------------------------------------------------------------------
    // Update einspielen
    // -------------------------------------------------------------------------

    public function update(array $params): void
    {
        $this->guardPost();
        @set_time_limit(0);
        @ignore_user_abort(true);

        $problems = Updater::preflight();
        if ($problems) {
            $this->flash('error', 'Update nicht möglich: ' . implode(' ', $problems));
            $this->back();
        }

        try {
            // 1. Migrationsstand festhalten, solange noch der alte Code/Dateistand da ist
            Migrator::baselineAll();

            // 2. Release frisch abfragen (nicht dem Cache vertrauen)
            $release = Updater::fetchLatest();
            if (!Updater::isNewer($release['tag'])) {
                $this->flash('success', 'Keine neuere Version verfügbar.');
                $this->back();
            }
            $expected = (string) ($_POST['version'] ?? '');
            if ($expected !== '' && Updater::normalizeVersion($expected) !== $release['version']) {
                $this->flash('error', "Inzwischen ist eine andere Version veröffentlicht ({$release['version']}). Bitte erneut prüfen.");
                $this->back();
            }

            // 3. Download + Einspielen
            $from    = Updater::currentVersion();
            $zipPath = Updater::download($release);
            $result  = Updater::apply($zipPath, $release['tag']);
        } catch (\Throwable $e) {
            $this->flash('error', $e->getMessage());
            $this->back();
        }

        Settings::delete('update_cache');
        Settings::setJson('update_last', [
            'from'    => $from,
            'to'      => $result['version'],
            'at'      => date('c'),
            'by'      => $this->auth->username(),
            'written' => $result['written'],
            'backup'  => $result['backup'],
        ]);

        // 4. Migrationen laufen im nächsten Request mit dem NEUEN Code
        $auth      = $this->auth;
        $pageTitle = 'Update wird abgeschlossen';
        $finalize  = [
            'from'    => $from,
            'to'      => $result['version'],
            'written' => $result['written'],
            'skipped' => $result['skipped'],
            'backup'  => $result['backup'],
        ];
        require ROOT . '/src/Views/admin/system_finalize.php';
    }

    /** Migrationen ausführen + Wartungsmodus beenden (nach Update oder manuell) */
    public function finalize(array $params): void
    {
        $this->guardPost();
        @set_time_limit(0);

        try {
            $res = Migrator::runAll();
        } catch (\Throwable $e) {
            $this->flash('error', 'Migrationen fehlgeschlagen: ' . $e->getMessage()
                . ' – Der Wartungsmodus bleibt aktiv, bis das Problem behoben ist.');
            $this->back();
        }

        $lines = [];
        foreach ($res['applied'] as $db => $names) {
            foreach ($names as $n) $lines[] = "✓ {$db}: {$n}";
        }
        foreach ($res['errors'] as $db => $msg) {
            $lines[] = "✗ {$db}: {$msg}";
        }
        $_SESSION['sys_log'] = $lines;

        if ($res['errors']) {
            $this->flash('error', 'Mindestens eine Migration ist fehlgeschlagen. Der Wartungsmodus bleibt aktiv.');
        } else {
            Updater::setMaintenance(false);
            $count = array_sum(array_map('count', $res['applied']));
            $this->flash('success', 'Abgeschlossen – Version ' . Updater::currentVersion()
                . ($count ? ", {$count} Migration(en) eingespielt." : ', keine Migrationen ausstehend.'));
        }
        $this->back();
    }

    // -------------------------------------------------------------------------
    // Wartung & Backups
    // -------------------------------------------------------------------------

    public function maintenance(array $params): void
    {
        $this->guardPost();
        $on = ($_POST['mode'] ?? '') === 'on';
        Updater::setMaintenance($on, 'Manuell');
        $this->flash('success', $on ? 'Wartungsmodus aktiviert.' : 'Wartungsmodus beendet.');
        $this->back();
    }

    public function restore(array $params): void
    {
        $this->guardPost();
        $path = Updater::backupPath((string) ($_POST['backup'] ?? ''));
        if (!$path) {
            $this->flash('error', 'Backup nicht gefunden.');
            $this->back();
        }
        try {
            Updater::restore($path);
            Settings::delete('update_cache');
            $this->flash('success', 'Backup ' . basename($path) . ' wiederhergestellt. '
                . 'Hinweis: Datenbank-Migrationen werden dabei NICHT zurückgedreht.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Wiederherstellung fehlgeschlagen: ' . $e->getMessage());
        }
        $this->back();
    }
}
