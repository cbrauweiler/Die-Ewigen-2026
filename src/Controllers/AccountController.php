<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Auth;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Database;
use DieEwigen\Core\PlayerPurge;

/**
 * Portal → Mein Konto: Benutzername, E-Mail, Passwort ändern und Account löschen.
 * Jede Änderung verlangt das aktuelle Passwort.
 */
class AccountController
{
    private Auth $auth;

    public function __construct()
    {
        $this->auth = new Auth();
    }

    public function show(array $params): void
    {
        $this->auth->requireLogin();
        $account   = $this->auth->account();
        $auth      = $this->auth;
        $isStaff   = $this->auth->isAdminLevel() || $this->auth->isAnySupporter();
        $servers   = $this->memberServers();
        $success   = $_SESSION['account_success'] ?? null;
        $error     = $_SESSION['account_error']   ?? null;
        unset($_SESSION['account_success'], $_SESSION['account_error']);
        require ROOT . '/src/Views/portal/account.php';
    }

    public function update(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        if (!$this->auth->verifyPassword((string)($_POST['current_password'] ?? ''))) {
            $this->back('Das aktuelle Passwort ist falsch.');
        }

        $action = (string)($_POST['action'] ?? '');
        if ($action === 'username') {
            $r = $this->auth->changeUsername((string)($_POST['username'] ?? ''));
            $ok = 'Benutzername geändert.';
        } elseif ($action === 'email') {
            $r = $this->auth->changeEmail((string)($_POST['email'] ?? ''));
            $ok = 'E-Mail-Adresse geändert.';
        } elseif ($action === 'password') {
            $new = (string)($_POST['new_password'] ?? '');
            if ($new !== (string)($_POST['new_password_confirm'] ?? '')) {
                $this->back('Die beiden neuen Passwörter stimmen nicht überein.');
            }
            $r = $this->auth->changePassword($new);
            $ok = 'Passwort geändert. Andere angemeldete Geräte wurden abgemeldet.';
        } else {
            $this->back('Unbekannte Aktion.');
        }
        $r['success'] ? $this->back(null, $ok) : $this->back($r['error'] ?? 'Fehler.');
    }

    /** Account endgültig löschen: Spieler auf allen Servern entfernen, dann den Account selbst. */
    public function delete(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        if ($this->auth->isAdminLevel() || $this->auth->isAnySupporter()) {
            $this->back('Accounts mit Admin- oder Supporterrechten können nicht selbst gelöscht werden. Bitte die Rechte zuerst abgeben.');
        }
        if (!$this->auth->verifyPassword((string)($_POST['current_password'] ?? ''))) {
            $this->back('Das aktuelle Passwort ist falsch.');
        }
        if (trim((string)($_POST['confirm'] ?? '')) !== 'LÖSCHEN') {
            $this->back('Zur Bestätigung bitte LÖSCHEN eintippen.');
        }

        $accountId = (int)$this->auth->accountId();
        $failed = [];
        foreach ($this->memberServers() as $srv) {
            try {
                $sdb = Database::named($srv['db_name']);
                $pid = $sdb->fetchValue("SELECT id FROM players WHERE account_id = ?", [$accountId]);
                if ($pid) {
                    PlayerPurge::purge($sdb, (int)$pid);
                    ActionLog::player($srv['slug'], (int)$pid, 'account_deleted', []);
                }
            } catch (\Throwable $e) {
                $failed[] = $srv['name'];
            }
        }
        if ($failed) {
            $this->back('Löschen auf folgenden Servern fehlgeschlagen: ' . implode(', ', $failed) . '. Der Account bleibt bestehen – bitte später erneut versuchen.');
        }

        ActionLog::account('account_deleted', $accountId);
        // sessions, server_members und admin_roles hängen per ON DELETE CASCADE am Account
        Database::portal()->execute("DELETE FROM accounts WHERE id = ?", [$accountId]);
        $_SESSION = [];
        session_destroy();
        header('Location: ' . url('/auth/login?notice=account_deleted'));
        exit;
    }

    /** Server, auf denen der Account spielt (mit existierender Datenbank). */
    private function memberServers(): array
    {
        return Database::portal()->fetchAll(
            "SELECT s.id, s.name, s.slug, s.db_name FROM server_members sm JOIN servers s ON s.id = sm.server_id
             WHERE sm.account_id = ? ORDER BY s.name",
            [$this->auth->accountId()]
        );
    }

    private function back(?string $error, ?string $success = null): never
    {
        if ($error !== null) $_SESSION['account_error'] = $error;
        if ($success !== null) $_SESSION['account_success'] = $success;
        header('Location: ' . url('/portal/account'));
        exit;
    }
}
