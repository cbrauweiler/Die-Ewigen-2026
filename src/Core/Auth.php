<?php

namespace DieEwigen\Core;

/**
 * Auth – Registrierung, Login, Session, Rollen
 */
class Auth
{
    private Database $db;
    private array    $cfg;

    public function __construct()
    {
        $this->db  = Database::portal();
        $this->cfg = require ROOT . '/config/portal.php';
        $this->startSession();
    }

    // -------------------------------------------------------------------------
    // Session
    // -------------------------------------------------------------------------

    private function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $s = $this->cfg['session'];

        // DB-basierter Session-Handler: Lebensdauer wird durch expires_at in der
        // sessions-Tabelle gesteuert, nicht durch PHP's gc_maxlifetime (Default 24 min).
        $handler = new DbSessionHandler($this->db, (int)$s['lifetime']);
        session_set_save_handler($handler, true);

        // gc_maxlifetime auf cookie_lifetime ziehen, damit PHP nicht selber löscht
        // bevor unser Handler dran ist. Strict-Mode verhindert Session-Fixation.
        ini_set('session.gc_maxlifetime',  (string)$s['lifetime']);
        ini_set('session.gc_probability',  '1');
        ini_set('session.gc_divisor',      '100');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.lazy_write',      '1');

        session_name($s['name']);
        session_set_cookie_params([
            'lifetime' => $s['lifetime'],
            'path'     => '/',
            'secure'   => $s['secure'],
            'httponly' => $s['httponly'],
            'samesite' => $s['samesite'],
        ]);
        session_start();
    }

    // -------------------------------------------------------------------------
    // Registrierung
    // -------------------------------------------------------------------------

    /**
     * Neuen Account anlegen.
     * @return array{success: bool, error?: string, account_id?: int}
     */
    public function register(string $username, string $email, string $password): array
    {
        // Registrierung offen?
        if (!($this->cfg['registration']['open'] ?? true)) {
            return ['success' => false, 'error' => 'Registrierung ist derzeit geschlossen.'];
        }

        // Validierung
        $username = trim($username);
        $email    = strtolower(trim($email));

        if (strlen($username) < 3 || strlen($username) > 32) {
            return ['success' => false, 'error' => 'Benutzername muss 3–32 Zeichen lang sein.'];
        }
        if (!preg_match('/^[a-zA-Z0-9_\-äöüÄÖÜ]+$/', $username)) {
            return ['success' => false, 'error' => 'Benutzername enthält ungültige Zeichen.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Ungültige E-Mail-Adresse.'];
        }
        $minLen = $this->cfg['password']['min_length'] ?? 8;
        if (strlen($password) < $minLen) {
            return ['success' => false, 'error' => "Passwort muss mindestens $minLen Zeichen lang sein."];
        }

        // Duplikat-Check
        if ($this->db->fetchOne("SELECT id FROM accounts WHERE username = ?", [$username])) {
            return ['success' => false, 'error' => 'Benutzername bereits vergeben.'];
        }
        if ($this->db->fetchOne("SELECT id FROM accounts WHERE email = ?", [$email])) {
            return ['success' => false, 'error' => 'E-Mail-Adresse bereits registriert.'];
        }

        // Account anlegen
        $hash = password_hash($password, $this->cfg['password']['algorithm'], [
            'cost' => $this->cfg['password']['cost'],
        ]);

        $accountId = $this->db->insert('accounts', [
            'username'      => $username,
            'email'         => $email,
            'password_hash' => $hash,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        return ['success' => true, 'account_id' => $accountId];
    }

    // -------------------------------------------------------------------------
    // Login / Logout
    // -------------------------------------------------------------------------

    /**
     * @return array{success: bool, error?: string}
     */
    public function login(string $usernameOrEmail, string $password): array
    {
        $usernameOrEmail = trim($usernameOrEmail);

        $account = $this->db->fetchOne(
            "SELECT * FROM accounts WHERE username = ? OR email = ? LIMIT 1",
            [$usernameOrEmail, strtolower($usernameOrEmail)]
        );

        if (!$account || !password_verify($password, $account['password_hash'])) {
            return ['success' => false, 'error' => 'Ungültige Anmeldedaten.'];
        }

        if ($account['is_banned']) {
            $reason = $account['ban_reason'] ?? 'Kein Grund angegeben.';
            return ['success' => false, 'error' => "Account gesperrt: $reason"];
        }

        // Session setzen — neue ID, dann account_id/username eintragen.
        // Der DbSessionHandler schreibt den Datensatz inkl. account_id, ip, ua,
        // expires_at automatisch beim session_write_close am Script-Ende.
        session_regenerate_id(true);
        $_SESSION['account_id'] = $account['id'];
        $_SESSION['username']   = $account['username'];

        // last_login aktualisieren
        $this->db->update('accounts', ['last_login' => date('Y-m-d H:i:s')], 'id = ?', [$account['id']]);

        ActionLog::account('login', (int)$account['id']);

        return ['success' => true];
    }

    public function logout(): void
    {
        $accountId = $this->accountId();
        if ($accountId) {
            ActionLog::account('logout', $accountId);
        }
        $_SESSION = [];
        // session_destroy() ruft DbSessionHandler::destroy() und löscht die Zeile.
        session_destroy();
    }

    // -------------------------------------------------------------------------
    // Prüfungen
    // -------------------------------------------------------------------------

    public function isLoggedIn(): bool
    {
        return !empty($_SESSION['account_id']);
    }

    public function accountId(): ?int
    {
        return $_SESSION['account_id'] ?? null;
    }

    public function username(): ?string
    {
        return $_SESSION['username'] ?? null;
    }

    /** Aktuellen Account aus DB laden */
    public function account(): ?array
    {
        if (!$this->isLoggedIn()) {
            return null;
        }
        return $this->db->fetchOne(
            "SELECT id, username, email, created_at, last_login FROM accounts WHERE id = ?",
            [$this->accountId()]
        );
    }

    // -------------------------------------------------------------------------
    // Account-Daten ändern (Portal → Mein Konto)
    // -------------------------------------------------------------------------

    /** Passwort des eingeloggten Accounts prüfen. */
    public function verifyPassword(string $password): bool
    {
        $row = $this->db->fetchOne("SELECT password_hash FROM accounts WHERE id = ?", [$this->accountId()]);
        return $row && password_verify($password, $row['password_hash']);
    }

    /** @return array{success: bool, error?: string} */
    public function changeUsername(string $username): array
    {
        $username = trim($username);
        if (strlen($username) < 3 || strlen($username) > 32) {
            return ['success' => false, 'error' => 'Benutzername muss 3–32 Zeichen lang sein.'];
        }
        if (!preg_match('/^[a-zA-Z0-9_\-äöüÄÖÜ]+$/', $username)) {
            return ['success' => false, 'error' => 'Benutzername enthält ungültige Zeichen.'];
        }
        if ($this->db->fetchOne("SELECT id FROM accounts WHERE username = ? AND id <> ?", [$username, $this->accountId()])) {
            return ['success' => false, 'error' => 'Benutzername bereits vergeben.'];
        }
        $this->db->update('accounts', ['username' => $username], 'id = ?', [$this->accountId()]);
        $_SESSION['username'] = $username;
        ActionLog::account('change_username', (int)$this->accountId(), ['username' => $username]);
        return ['success' => true];
    }

    /** @return array{success: bool, error?: string} */
    public function changeEmail(string $email): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Ungültige E-Mail-Adresse.'];
        }
        if ($this->db->fetchOne("SELECT id FROM accounts WHERE email = ? AND id <> ?", [$email, $this->accountId()])) {
            return ['success' => false, 'error' => 'E-Mail-Adresse bereits registriert.'];
        }
        $this->db->update('accounts', ['email' => $email], 'id = ?', [$this->accountId()]);
        ActionLog::account('change_email', (int)$this->accountId());
        return ['success' => true];
    }

    /** Neues Passwort setzen; alle anderen Sitzungen des Accounts werden beendet. */
    public function changePassword(string $password): array
    {
        $minLen = $this->cfg['password']['min_length'] ?? 8;
        if (strlen($password) < $minLen) {
            return ['success' => false, 'error' => "Passwort muss mindestens $minLen Zeichen lang sein."];
        }
        $hash = password_hash($password, $this->cfg['password']['algorithm'], ['cost' => $this->cfg['password']['cost']]);
        $this->db->update('accounts', ['password_hash' => $hash], 'id = ?', [$this->accountId()]);
        session_regenerate_id(true);
        try {
            $this->db->execute("DELETE FROM sessions WHERE account_id = ? AND id <> ?", [$this->accountId(), session_id()]);
        } catch (\Throwable) {}
        ActionLog::account('change_password', (int)$this->accountId());
        return ['success' => true];
    }

    // -------------------------------------------------------------------------
    // Rollen
    // -------------------------------------------------------------------------

    public function isSuperAdmin(?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ? AND role = 'super_admin'",
            [$id]
        );
    }

    public function isServerAdmin(int $serverId, ?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        if ($this->isSuperAdmin($id)) return true;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ? AND role = 'server_admin' AND server_id = ?",
            [$id, $serverId]
        );
    }

    public function isAnyAdmin(?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ?",
            [$id]
        );
    }

    /** Super-Admin oder Server-Admin (kein Supporter) */
    public function isAdminLevel(?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ? AND role IN ('super_admin','server_admin')",
            [$id]
        );
    }

    /** Hat mindestens eine Supporter-Rolle (oder ist Super-Admin) */
    public function isAnySupporter(?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        if ($this->isSuperAdmin($id)) return true;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ? AND role = 'supporter'",
            [$id]
        );
    }

    public function isSupporter(int $serverId, ?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        if ($this->isSuperAdmin($id)) return true;
        if ($this->isServerAdmin($serverId, $id)) return true;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ? AND role = 'supporter' AND server_id = ?",
            [$id, $serverId]
        );
    }

    /** Alle Server-IDs für die der Account eine Supporter-Rolle hat */
    public function supporterServerIds(?int $accountId = null): array
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return [];
        $rows = $this->db->fetchAll(
            "SELECT server_id FROM admin_roles WHERE account_id = ? AND role = 'supporter' AND server_id IS NOT NULL",
            [$id]
        );
        return array_column($rows, 'server_id');
    }

    // -------------------------------------------------------------------------
    // Guards (Redirect bei fehlender Berechtigung)
    // -------------------------------------------------------------------------

    public function requireLogin(): void
    {
        if (!$this->isLoggedIn()) {
            header('Location: ' . url('/auth/login'));
            exit;
        }
    }

    public function requireSuperAdmin(): void
    {
        $this->requireLogin();
        if (!$this->isSuperAdmin()) {
            header('Location: ' . url('/portal'));
            exit;
        }
    }

    public function requireServerAdmin(int $serverId): void
    {
        $this->requireLogin();
        if (!$this->isServerAdmin($serverId)) {
            header('Location: ' . url('/portal'));
            exit;
        }
    }

    public function requireSupporter(int $serverId): void
    {
        $this->requireLogin();
        if (!$this->isSupporter($serverId)) {
            header('Location: ' . url('/portal'));
            exit;
        }
    }

    public function requireAdminLevel(): void
    {
        $this->requireLogin();
        if (!$this->isAdminLevel()) {
            header('Location: ' . url('/portal'));
            exit;
        }
    }
}
